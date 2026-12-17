<?php

namespace App\Http\Controllers\Admin\Keuangan\TagihanSiswa;

use App\Http\Controllers\Controller;
use App\Models\mst_kelas;
use App\Models\mst_sekolah;
use App\Models\mst_tagihan;
use App\Models\mst_thn_aka;
use App\Models\scctbill;
use App\Models\scctcust;
use App\Support\UnitScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TunggakanSiswaController extends Controller
{
    public ?string $sekolah = null;

    private string $title = 'Keuangan';
    private string $mainTitle = 'Tagihan Siswa';
    private string $dataTitle = 'Tunggakan Siswa';

    /** Urutan grup sekolah di cetak rekap */
    private array $sekolahOrder = ['PG - TK', 'SD', 'SMP', 'SMA', 'SMK'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (Auth::check()) {
                $this->sekolah = Auth::user()->sekolah ?? null;
            }
            return $next($request);
        });
    }

    public function index()
    {
        $data['title'] = $this->title;
        $data['mainTitle'] = $this->mainTitle;
        $data['dataTitle'] = $this->dataTitle;
        $data['columnsUrl'] = route('admin.keuangan.tagihan-siswa.tunggakan-siswa.get-column');
        $data['datasUrl'] = route('admin.keuangan.tagihan-siswa.tunggakan-siswa.get-data');
        $data['post'] = mst_tagihan::select(['tagihan'])->orderBy('tagihan')->get();
        $data['thn_aka'] = mst_thn_aka::select(['thn_aka'])
            ->whereNotNull('thn_aka')
            ->orderBy('thn_aka', 'desc')
            ->get();
        $kelasQuery = mst_kelas::query();
        UnitScope::applyKelasScope($kelasQuery);
        $data['kelas'] = $kelasQuery
            ->orderByRaw("CASE WHEN kelas REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, kelas")
            ->get();

        $sekolahQuery = mst_sekolah::query()->select(['CODE01', 'DESC01'])->orderBy('DESC01');
        $schoolCodes = UnitScope::schoolCodes();
        if (!empty($schoolCodes)) {
            $sekolahQuery->where(function ($q) use ($schoolCodes) {
                foreach ($schoolCodes as $code) {
                    $q->orWhereRaw('TRIM(CAST(CODE01 AS CHAR)) = ?', [$code]);
                }
            });
        }
        $data['sekolahList'] = $sekolahQuery->get();

        return view('admin.keuangan.tagihan_siswa.tunggakan_siswa.index', $data);
    }

    public function getColumn()
    {
        return [
            ['data' => null, 'columnType' => 'row', 'name' => 'No', 'duplicate' => false],
            ['data' => 'NOCUST', 'name' => 'NIS', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'NMCUST', 'name' => 'Nama', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'CODE02', 'name' => 'Unit', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'KELAS', 'name' => 'Kelas', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'BILLNM', 'name' => 'Nama Tagihan', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'BILLAM', 'name' => 'Tunggakan', 'orderable' => true, 'columnType' => 'currency', 'className' => 'text-end', 'duplicate' => false],
            ['data' => 'BTA', 'name' => 'Tahun AKA', 'orderable' => true, 'duplicate' => false],
            ['data' => 'FTGLTagihan', 'name' => 'Tgl Tagihan', 'orderable' => true, 'columnType' => 'timestamp', 'duplicate' => false],
            ['data' => 'KATEGORI', 'name' => 'Kategori', 'orderable' => false, 'duplicate' => false],
        ];
    }

    public function getData(Request $request)
    {
        $draw = (int) $request->get('draw');
        $start = (int) $request->get('start', 0);
        $length = (int) $request->get('length', 10);
        $searchValue = trim((string) data_get($request->get('search'), 'value', ''));

        $query = $this->buildTunggakanQuery($request);

        if ($searchValue !== '') {
            $safe = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $searchValue);
            $query->where(function ($q) use ($safe) {
                $q->where('scctcust.NOCUST', 'like', '%' . $safe . '%')
                    ->orWhere('scctcust.NMCUST', 'like', '%' . $safe . '%')
                    ->orWhere('scctbill.BILLNM', 'like', '%' . $safe . '%')
                    ->orWhere('scctcust.CODE02', 'like', '%' . $safe . '%');
            });
        }

        $totalRecords = (clone $query)->count();
        $totalFiltered = $totalRecords;

        $orderCol = 'scctcust.NMCUST';
        $orderDir = 'asc';
        $order = $request->get('order', []);
        $columns = $request->get('columns', []);
        if (!empty($order)) {
            $idx = (int) ($order[0]['column'] ?? 0);
            $dataKey = $columns[$idx]['data'] ?? null;
            $map = [
                'NOCUST' => 'scctcust.NOCUST',
                'NMCUST' => 'scctcust.NMCUST',
                'CODE02' => 'scctcust.CODE02',
                'BILLNM' => 'scctbill.BILLNM',
                'BILLAM' => 'scctbill.BILLAM',
                'BTA' => 'scctbill.BTA',
                'FTGLTagihan' => 'scctbill.FTGLTagihan',
            ];
            if ($dataKey && isset($map[$dataKey])) {
                $orderCol = $map[$dataKey];
                $orderDir = strtolower($order[0]['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            }
        }

        $rows = (clone $query)
            ->orderBy($orderCol, $orderDir)
            ->orderBy('scctbill.AA', 'asc')
            ->skip($start)
            ->take($length > 0 ? $length : 10)
            ->get()
            ->map(function ($item) {
                return [
                    'NOCUST' => $item->NOCUST,
                    'NMCUST' => $item->NMCUST,
                    'CODE02' => $item->CODE02,
                    'KELAS' => trim(($item->DESC02 ?? '') . ' ' . ($item->DESC03 ?? '')),
                    'BILLNM' => $item->BILLNM,
                    'BILLAM' => $item->BILLAM,
                    'BTA' => $item->BTA,
                    'FTGLTagihan' => $item->FTGLTagihan,
                    'KATEGORI' => $this->labelKategori($this->billCategory($item->BILLNM)),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $totalFiltered,
            'data' => $rows,
        ]);
    }

    public function getTotal(Request $request)
    {
        $total = (float) $this->buildTunggakanQuery($request)->sum('scctbill.BILLAM');

        return response()->json([
            'totalTunggakan' => $total,
            'totals' => [
                'tunggakan' => ['location' => 6, 'value' => $total, 'columnType' => 'currency'],
            ],
        ]);
    }

    public function cetak(Request $request)
    {
        ini_set('max_execution_time', 300);

        $tahunAka = trim((string) $request->input('filter.tahun_akademik', ''));
        if ($tahunAka === '' || strtolower($tahunAka) === 'all') {
            $tahunAka = '';
        }

        [$dari, $sampai, $modeTanggal] = $this->resolveTanggalFilter($request);
        $sampai = $sampai ?? now()->endOfDay();

        $rows = $this->buildTunggakanQuery($request)
            ->select([
                'scctbill.CUSTID',
                'scctbill.BILLNM',
                'scctbill.BILLAM',
                'scctcust.CODE02',
                'scctcust.DESC04',
            ])
            ->get();

        $groups = [];
        foreach ($this->sekolahOrder as $name) {
            $groups[$name] = [
                'sekolah' => $name,
                'jumlah_siswa' => 0,
                'siswa_nunggak_spp' => 0,
                'spp' => 0,
                'pmb' => 0,
                'daftar_ulang' => 0,
                'jumlah' => 0,
                '_siswa_spp' => [],
            ];
        }

        // Jumlah siswa aktif per grup
        $siswaQuery = scctcust::query()->where('STCUST', 1);
        UnitScope::applyCustScope($siswaQuery);
        if ($sekolah = $this->filterValue($request, 'sekolah')) {
            $siswaQuery->where(function ($q) use ($sekolah) {
                $q->whereRaw('TRIM(CAST(CODE01 AS CHAR)) = ?', [$sekolah])
                    ->orWhereRaw('UPPER(TRIM(DESC01)) = UPPER(?)', [$sekolah])
                    ->orWhereRaw('UPPER(TRIM(CODE02)) = UPPER(?)', [$sekolah]);
            });
        }
        if ($angkatan = $this->filterValue($request, 'angkatan')) {
            $siswaQuery->where('DESC04', $angkatan);
        }
        if ($kelas = $this->filterValue($request, 'kelas')) {
            $parts = preg_split('/~~|,/', $kelas);
            if (count($parts) === 3) {
                $siswaQuery->where('CODE02', $parts[0])
                    ->where('DESC02', $parts[1])
                    ->where('DESC03', $parts[2]);
            }
        }
        $siswaAktif = $siswaQuery->get(['CUSTID', 'CODE02']);
        foreach ($siswaAktif as $s) {
            $g = $this->mapSekolahGroup($s->CODE02);
            if (!isset($groups[$g])) {
                $groups[$g] = [
                    'sekolah' => $g,
                    'jumlah_siswa' => 0,
                    'siswa_nunggak_spp' => 0,
                    'spp' => 0,
                    'pmb' => 0,
                    'daftar_ulang' => 0,
                    'jumlah' => 0,
                    '_siswa_spp' => [],
                ];
            }
            $groups[$g]['jumlah_siswa']++;
        }

        foreach ($rows as $bill) {
            $g = $this->mapSekolahGroup($bill->CODE02);
            if (!isset($groups[$g])) {
                $groups[$g] = [
                    'sekolah' => $g,
                    'jumlah_siswa' => 0,
                    'siswa_nunggak_spp' => 0,
                    'spp' => 0,
                    'pmb' => 0,
                    'daftar_ulang' => 0,
                    'jumlah' => 0,
                    '_siswa_spp' => [],
                ];
            }

            $amount = (float) $bill->BILLAM;
            $cat = $this->billCategory($bill->BILLNM);

            if ($cat === 'SPP') {
                $groups[$g]['spp'] += $amount;
                $groups[$g]['_siswa_spp'][$bill->CUSTID] = true;
            } elseif ($cat === 'PMB') {
                $groups[$g]['pmb'] += $amount;
            } elseif ($cat === 'DAFTAR_ULANG') {
                $groups[$g]['daftar_ulang'] += $amount;
            }

            if (in_array($cat, ['SPP', 'PMB', 'DAFTAR_ULANG'], true)) {
                $groups[$g]['jumlah'] += $amount;
            }
        }

        foreach ($groups as &$g) {
            $g['siswa_nunggak_spp'] = count($g['_siswa_spp']);
            unset($g['_siswa_spp']);
        }
        unset($g);

        // Urutkan: fixed order dulu, sisanya di belakang
        $ordered = [];
        foreach ($this->sekolahOrder as $name) {
            if (isset($groups[$name])) {
                $ordered[] = $groups[$name];
                unset($groups[$name]);
            }
        }
        foreach ($groups as $extra) {
            $ordered[] = $extra;
        }

        $totals = [
            'jumlah_siswa' => array_sum(array_column($ordered, 'jumlah_siswa')),
            'siswa_nunggak_spp' => array_sum(array_column($ordered, 'siswa_nunggak_spp')),
            'spp' => array_sum(array_column($ordered, 'spp')),
            'pmb' => array_sum(array_column($ordered, 'pmb')),
            'daftar_ulang' => array_sum(array_column($ordered, 'daftar_ulang')),
            'jumlah' => array_sum(array_column($ordered, 'jumlah')),
        ];

        if ($totals['jumlah'] <= 0 && $rows->isEmpty()) {
            return response()->json(['message' => 'Data tunggakan kosong'], 422);
        }

        $labelTanggal = $modeTanggal === 'range' && $dari
            ? mb_strtoupper($dari->copy()->locale('id')->isoFormat('D MMMM YYYY')
                . ' s/d '
                . $sampai->copy()->locale('id')->isoFormat('D MMMM YYYY'))
            : mb_strtoupper($sampai->copy()->locale('id')->isoFormat('D MMMM YYYY'));

        $pdf = Pdf::loadView('cetak.tunggakan-siswa', [
            'rows' => $ordered,
            'totals' => $totals,
            'tahunAka' => $tahunAka !== '' ? $tahunAka : '-',
            'sampaiTanggal' => $labelTanggal,
            'labelPeriode' => $modeTanggal === 'range' ? 'PERIODE' : 'SAMPAI TANGGAL',
            'tanggalSurat' => $sampai->copy()->locale('id')->isoFormat('D MMMM YYYY'),
            'domisili' => config('app.domisili', 'SURABAYA'),
            'instansi' => config('app.nama_instansi', 'Al Irsyad Surabaya'),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('tunggakan-siswa.pdf');
    }

    private function buildTunggakanQuery(Request $request)
    {
        [$dari, $sampai, $modeTanggal] = $this->resolveTanggalFilter($request);

        $query = scctbill::query()
            ->leftJoin('scctcust', 'scctcust.CUSTID', '=', 'scctbill.CUSTID')
            ->where('scctbill.FSTSBolehBayar', 1)
            ->where('scctcust.STCUST', 1)
            ->where(function ($q) use ($sampai) {
                // Belum lunas, atau lunas setelah tanggal cutoff (snapshot per tanggal)
                $q->where('scctbill.PAIDST', 0);
                if ($sampai) {
                    $q->orWhere(function ($inner) use ($sampai) {
                        $inner->where('scctbill.PAIDST', 1)
                            ->whereNotNull('scctbill.PAIDDT')
                            ->where('scctbill.PAIDDT', '>', $sampai);
                    });
                }
            })
            ->select([
                'scctbill.AA',
                'scctbill.CUSTID',
                'scctbill.BILLNM',
                'scctbill.BILLAM',
                'scctbill.BTA',
                'scctbill.FTGLTagihan',
                'scctbill.PAIDST',
                'scctbill.PAIDDT',
                'scctcust.NOCUST',
                'scctcust.NMCUST',
                'scctcust.CODE02',
                'scctcust.DESC02',
                'scctcust.DESC03',
                'scctcust.DESC04',
            ]);

        if ($modeTanggal === 'range' && $dari && $sampai) {
            $query->whereBetween('scctbill.FTGLTagihan', [$dari->copy()->startOfDay(), $sampai]);
        } elseif ($sampai) {
            $query->where(function ($q) use ($sampai) {
                $q->whereNull('scctbill.FTGLTagihan')
                    ->orWhere('scctbill.FTGLTagihan', '<=', $sampai);
            });
        }

        UnitScope::applyCustScope($query);

        if ($sekolah = $this->filterValue($request, 'sekolah')) {
            $query->where(function ($q) use ($sekolah) {
                $q->whereRaw('TRIM(CAST(scctcust.CODE01 AS CHAR)) = ?', [$sekolah])
                    ->orWhereRaw('UPPER(TRIM(scctcust.DESC01)) = UPPER(?)', [$sekolah])
                    ->orWhereRaw('UPPER(TRIM(scctcust.CODE02)) = UPPER(?)', [$sekolah]);
            });
        }

        if ($tahun = $this->filterValue($request, 'tahun_akademik')) {
            $normalized = str_replace([' ', '-'], ['', '/'], $tahun);
            $query->whereRaw(
                '(REPLACE(REPLACE(TRIM(scctbill.BTA), " ", ""), "-", "/") = ?)',
                [$normalized]
            );
        }

        if ($angkatan = $this->filterValue($request, 'angkatan')) {
            $query->where('scctcust.DESC04', $angkatan);
        }

        if ($kelas = $this->filterValue($request, 'kelas')) {
            $parts = preg_split('/~~|,/', $kelas);
            if (count($parts) === 3) {
                $query->where('scctcust.CODE02', $parts[0])
                    ->where('scctcust.DESC02', $parts[1])
                    ->where('scctcust.DESC03', $parts[2]);
            }
        }

        if ($siswa = $this->filterValue($request, 'siswa')) {
            if (is_numeric($siswa)) {
                $query->where('scctcust.NOCUST', 'like', '%' . $siswa . '%');
            } else {
                $query->where('scctcust.NMCUST', 'like', '%' . $siswa . '%');
            }
        }

        $posts = $request->input('filter.post', []);
        if (!is_array($posts) && !blank($posts)) {
            $posts = [$posts];
        }
        if (is_array($posts)) {
            $posts = array_values(array_filter($posts, fn ($v) => !blank($v) && strtolower((string) $v) !== 'all'));
            if (!empty($posts)) {
                $query->whereIn('scctbill.BILLNM', $posts);
            }
        }

        return $query;
    }

    private function filterValue(Request $request, string $key): ?string
    {
        $val = $request->input('filter.' . $key);
        if ($val === null || $val === '' || strtolower((string) $val) === 'all') {
            return null;
        }

        return trim((string) $val);
    }

    /**
     * @return array{0:?Carbon,1:?Carbon,2:string} [dari, sampai, mode]
     */
    private function resolveTanggalFilter(Request $request): array
    {
        $mode = strtolower(trim((string) $request->input('filter.mode_tanggal', 'tunggal')));
        if ($mode !== 'range') {
            $mode = 'tunggal';
        }

        $sampai = $this->parseTanggal($request->input('filter.sampai_tanggal'), false);
        $dari = $mode === 'range'
            ? $this->parseTanggal($request->input('filter.dari_tanggal'), true)
            : null;

        if ($dari && $sampai && $dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai->copy()->startOfDay(), $dari->copy()->endOfDay()];
        }

        return [$dari, $sampai, $mode];
    }

    private function parseTanggal($raw, bool $startOfDay = false): ?Carbon
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }

        foreach (['d-m-Y', 'd/m/Y', 'Y-m-d'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $raw);
                return $startOfDay ? $dt->startOfDay() : $dt->endOfDay();
            } catch (\Throwable $e) {
                // try next
            }
        }

        try {
            $dt = Carbon::parse($raw);
            return $startOfDay ? $dt->startOfDay() : $dt->endOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function mapSekolahGroup(?string $code02): string
    {
        $u = mb_strtoupper(trim((string) $code02));
        if ($u === '') {
            return 'LAINNYA';
        }
        if (str_contains($u, 'SMK')) {
            return 'SMK';
        }
        if (str_contains($u, 'SMA') || preg_match('/\bMA\b/', $u)) {
            return 'SMA';
        }
        if (str_contains($u, 'SMP') || str_contains($u, 'MTS') || str_contains($u, 'MTs')) {
            return 'SMP';
        }
        if (preg_match('/\bSD\b/', $u) || preg_match('/\bMI\b/', $u)) {
            return 'SD';
        }
        if (str_contains($u, 'TK') || str_contains($u, 'PG') || str_contains($u, 'PAUD') || str_contains($u, 'KB')) {
            return 'PG - TK';
        }

        return $u;
    }

    private function billCategory(?string $billnm): string
    {
        $n = mb_strtoupper(trim((string) $billnm));
        if ($n === '') {
            return 'LAINNYA';
        }
        if (str_contains($n, 'PMB') || str_contains($n, 'PENERIMAAN MURID')) {
            return 'PMB';
        }
        if (str_contains($n, 'DAFTAR ULANG') || str_contains($n, 'DAFTARULANG') || preg_match('/(^|[^A-Z0-9])DU([^A-Z0-9]|$)/', $n)) {
            return 'DAFTAR_ULANG';
        }
        if (str_contains($n, 'SPP') || str_contains($n, 'BULAN')) {
            return 'SPP';
        }

        return 'LAINNYA';
    }

    private function labelKategori(string $cat): string
    {
        return match ($cat) {
            'SPP' => 'SPP',
            'PMB' => 'PMB',
            'DAFTAR_ULANG' => 'Daftar Ulang',
            default => 'Lainnya',
        };
    }
}
