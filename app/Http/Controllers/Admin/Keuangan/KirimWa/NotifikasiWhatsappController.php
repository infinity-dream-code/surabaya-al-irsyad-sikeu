<?php

namespace App\Http\Controllers\Admin\Keuangan\KirimWa;

use App\Http\Controllers\Controller;
use App\Models\mst_kelas;
use App\Models\mst_thn_aka;
use App\Models\scctcust;
use App\Support\WhatsappHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotifikasiWhatsappController extends Controller
{
    public ?string $sekolah = null;
    private string $title = 'Keuangan';
    private string $mainTitle = 'Kirim WA';
    private string $dataTitle = 'Notif WA';

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (Auth::check()) {
                $this->sekolah = Auth::user()->sekolah;
            }
            return $next($request);
        });
    }

    public function index()
    {
        $data['title'] = $this->title;
        $data['mainTitle'] = $this->mainTitle;
        $data['dataTitle'] = $this->dataTitle;
        $data['thn_aka'] = mst_thn_aka::select(['thn_aka'])
            ->whereNotNull('thn_aka')
            ->orderBy('thn_aka', 'desc')
            ->get();
        $data['kelas'] = mst_kelas::select('jenjang', 'unit')
            ->when($this->sekolah, fn ($q) => $q->where('unit', $this->sekolah))
            ->distinct()
            ->orderBy('unit')
            ->get();

        return view('admin.keuangan.kirim_wa.notifikasi_whatsapp.index', $data);
    }

    public function getKelas(Request $request)
    {
        $jenjang = $request->input('jenjang');
        $unit = $request->input('unit');

        $kelas = mst_kelas::query()
            ->when($jenjang, fn ($q) => $q->where('jenjang', $jenjang))
            ->when($unit, fn ($q) => $q->where('unit', $unit))
            ->when($this->sekolah, fn ($q) => $q->where('unit', $this->sekolah))
            ->orderBy('kelas')
            ->get(['kelas', 'jenjang', 'unit']);

        return response()->json($kelas);
    }

    public function getSiswa(Request $request)
    {
        $kelas = null;
        $unit = null;
        $jenjang = null;
        if ($request->filled('unit') && $request->unit !== 'Semua') {
            $parts = explode('-', (string) $request->unit, 2);
            $jenjang = $parts[0] ?? null;
            $unit = $parts[1] ?? null;
            $kelas = $request->kelas;
        }

        $thnAka = $request->angkatan !== 'all' ? ($request->angkatan ?? null) : null;
        $nis = null;
        $nama = null;
        if ($request->filled('cari_siswa')) {
            if (is_numeric($request->cari_siswa)) {
                $nis = '%' . $request->cari_siswa . '%';
            } else {
                $nama = '%' . $request->cari_siswa . '%';
            }
        }

        if ($request->per === 'siswa') {
            $kelas = null;
            $thnAka = null;
        } elseif ($request->per === 'kelas') {
            $nis = null;
            $nama = null;
        }

        $siswa = scctcust::query()
            ->whereNotNull('CUSTID')
            ->where('STCUST', 1)
            ->when($this->sekolah, fn ($q) => $q->where('CODE02', $this->sekolah))
            ->when($kelas, fn ($q) => $q->where('DESC03', 'like', $kelas))
            ->when($jenjang, fn ($q) => $q->where('DESC02', 'like', $jenjang))
            ->when($unit, fn ($q) => $q->where('CODE02', 'like', $unit))
            ->when($thnAka, fn ($q) => $q->where('DESC04', 'like', $thnAka))
            ->when($nis, fn ($q) => $q->where('NOCUST', 'like', $nis))
            ->when($nama, fn ($q) => $q->where('NMCUST', 'like', $nama))
            ->select([
                'CUSTID as id',
                'NMCUST as nama',
                'CODE02 as unit',
                'DESC02 as jenjang',
                'DESC03 as kelompok',
                'DESC04 as thn_aka',
                'NO_WA as nowa',
                'NOCUST as nis',
            ])
            ->orderBy('NOCUST')
            ->get()
            ->map(function ($item) {
                $item->kelas = trim(($item->jenjang ?? '') . ' ' . ($item->kelompok ?? ''));
                $item->angkatan = $item->thn_aka;
                return $item;
            });

        return response()->json(['data' => $siswa]);
    }

    public function sendWa(Request $request)
    {
        $pesan = strip_tags((string) $request->input('pesan', ''));
        $pesan = str_replace("'", '', $pesan);
        if (trim($pesan) === '') {
            return response()->json(['message' => 'Pesan wajib diisi'], 422);
        }

        $per = $request->input('per');
        $query = scctcust::query()
            ->select(['CUSTID', 'NMCUST', 'NOCUST', 'NO_WA'])
            ->where('STCUST', 1)
            ->when($this->sekolah, fn ($q) => $q->where('CODE02', $this->sekolah));

        switch ($per) {
            case 'id_thn_aka':
                $query->when(
                    $request->id_thn_aka && $request->id_thn_aka !== 'all',
                    fn ($q) => $q->where('DESC04', $request->id_thn_aka)
                );
                break;
            case 'kelas':
                $parts = explode('-', (string) $request->unit, 2);
                $jenjang = $parts[0] ?? null;
                $unit = $parts[1] ?? null;
                $kelas = $request->kelas;
                $selected = $request->input('siswa', []);
                if (!$jenjang || !$unit || !$kelas || empty($selected)) {
                    return response()->json(['message' => 'Pilih kelas dan siswa terlebih dahulu'], 422);
                }
                $query->where('DESC02', $jenjang)
                    ->where('CODE02', $unit)
                    ->where('DESC03', $kelas)
                    ->whereIn('NOCUST', (array) $selected);
                break;
            case 'siswa':
                $selected = $request->input('siswa', []);
                if (empty($selected)) {
                    return response()->json(['message' => 'Pilih siswa terlebih dahulu'], 422);
                }
                $query->whereIn('NOCUST', (array) $selected);
                break;
            default:
                return response()->json(['message' => 'Filter Kirim Ke tidak valid'], 422);
        }

        $siswas = $query->get();
        if ($siswas->isEmpty()) {
            return response()->json(['message' => 'Tidak ada siswa yang cocok'], 422);
        }
        if ($siswas->count() > 100) {
            return response()->json(['message' => 'Jumlah siswa tidak boleh lebih dari 100'], 422);
        }

        $items = [];
        $skipped = 0;
        foreach ($siswas as $siswa) {
            $waUrl = WhatsappHelper::waMeUrl($siswa->NO_WA, $pesan);
            if (!$waUrl) {
                $skipped++;
                continue;
            }
            $items[] = [
                'CUSTID' => $siswa->CUSTID,
                'NOCUST' => $siswa->NOCUST,
                'NMCUST' => $siswa->NMCUST,
                'NO_WA' => $siswa->NO_WA,
                'wa_url' => $waUrl,
            ];
        }

        if (empty($items)) {
            return response()->json(['message' => 'Tidak ada nomor WA valid pada siswa terpilih'], 422);
        }

        return response()->json([
            'message' => count($items) . ' pesan siap dibuka di WhatsApp' . ($skipped ? " ({$skipped} dilewati tanpa NO WA)" : ''),
            'items' => $items,
            'skipped' => $skipped,
        ]);
    }
}
