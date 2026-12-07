<?php

namespace App\Http\Controllers\Admin\Keuangan\KirimWa;

use App\Http\Controllers\Controller;
use App\Models\mst_kelas;
use App\Models\mst_thn_aka;
use App\Models\scctbill;
use App\Models\scctcust;
use App\Support\WhatsappHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotifikasiWhatsappTagihanController extends Controller
{
    public ?string $sekolah = null;
    private string $title = 'Keuangan';
    private string $mainTitle = 'Kirim WA';
    private string $dataTitle = 'Notif WA Tagihan';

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
        $data['columnsUrl'] = route('admin.keuangan.kirim-wa.notif-wa-tagihan.get-column');
        $data['datasUrl'] = route('admin.keuangan.kirim-wa.notif-wa-tagihan.get-data');

        return view('admin.keuangan.kirim_wa.notifikasi_whatsapp_tagihan.index', $data);
    }

    public function getColumn()
    {
        return [
            ['data' => 'AA', 'name' => 'no', 'columnType' => 'row', 'duplicate' => false],
            ['data' => 'nis', 'name' => 'NIS', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'nama', 'name' => 'NAMA', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'NO_WA', 'name' => 'Nomor WhatsApp', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            [
                'data' => 'PAIDST',
                'name' => 'Status',
                'orderable' => true,
                'columnType' => 'boolean',
                'trueVal' => 'Dibayar',
                'falseVal' => 'Belum Dibayar',
                'duplicate' => false,
            ],
            ['data' => 'BTA', 'name' => 'Tahun AKA', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'BILLNM', 'name' => 'Nama Tagihan', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            [
                'data' => 'BILLAM',
                'name' => 'Tagihan',
                'searchable' => true,
                'orderable' => true,
                'columnType' => 'currency',
                'className' => 'text-end',
                'duplicate' => false,
            ],
            ['data' => 'FUrutan', 'name' => 'Urutan', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
        ];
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

    public function getData(Request $request)
    {
        $draw = (int) $request->get('draw', 1);
        $start = max(0, (int) $request->get('start', 0));
        $rowperpage = (int) $request->get('length', 10);
        if ($rowperpage < 1) {
            $rowperpage = 10;
        }

        $searchValue = trim((string) data_get($request->get('search'), 'value', ''));
        $columnName = 'scctbill.AA';
        $columnSortOrder = 'desc';
        $order = $request->get('order', []);
        $columns = $request->get('columns', []);
        if (!empty($order)) {
            $idx = $order[0]['column'] ?? null;
            $requested = ($idx !== null && isset($columns[$idx]['data'])) ? $columns[$idx]['data'] : null;
            $map = [
                'nis' => 'scctcust.NOCUST',
                'nama' => 'scctcust.NMCUST',
                'NO_WA' => 'scctcust.NO_WA',
                'PAIDST' => 'scctbill.PAIDST',
                'BTA' => 'scctbill.BTA',
                'BILLNM' => 'scctbill.BILLNM',
                'BILLAM' => 'scctbill.BILLAM',
                'FUrutan' => 'scctbill.FUrutan',
                'AA' => 'scctbill.AA',
            ];
            if ($requested && isset($map[$requested])) {
                $columnName = $map[$requested];
                $columnSortOrder = strtolower($order[0]['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
            }
        }

        $groupBy = ((string) $request->status_tagihan === '2') ? 'scctcust.NOCUST' : 'scctbill.AA';
        if ($groupBy === 'scctcust.NOCUST') {
            $columnName = 'scctbill.FUrutan';
            $columnSortOrder = 'asc';
        }

        $filters = [];
        $filter = $request->input('filter', []);
        if (is_array($filter)) {
            foreach ($filter as $key => $val) {
                if ($val === null || $val === '' || strtolower((string) $val) === 'all') {
                    continue;
                }
                if ($key === 'tahun_akademik') {
                    $filters[] = ['scctbill.BTA', '=', $val];
                } elseif ($key === 'cari_siswa') {
                    if (is_numeric($val)) {
                        $filters[] = ['scctcust.NOCUST', 'LIKE', '%' . $val . '%'];
                    } else {
                        $filters[] = ['scctcust.NMCUST', 'LIKE', '%' . $val . '%'];
                    }
                }
            }
        }

        if ($request->filled('unit') && $request->unit !== 'Semua') {
            $parts = explode('-', (string) $request->unit, 2);
            $jenjang = $parts[0] ?? null;
            $unit = $parts[1] ?? null;
            if ($jenjang !== null && $jenjang !== '') {
                $filters[] = ['scctcust.DESC02', '=', $jenjang];
            }
            if ($unit !== null && $unit !== '') {
                $filters[] = ['scctcust.CODE02', '=', $unit];
            }
            if ($request->filled('kelas')) {
                $filters[] = ['scctcust.DESC03', '=', $request->kelas];
            }
        }

        if ($this->sekolah !== null) {
            $filters[] = ['scctcust.CODE02', '=', $this->sekolah];
        }

        if (count($filters) < 1) {
            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
            ]);
        }

        $applyFilters = function ($query) use ($filters) {
            foreach ($filters as $filter) {
                $query->where($filter[0], $filter[1], $filter[2]);
            }
        };

        $base = scctbill::query()
            ->leftJoin('scctcust', 'scctcust.CUSTID', '=', 'scctbill.CUSTID')
            ->where('scctbill.PAIDST', 0)
            ->where('scctbill.FSTSBolehBayar', 1)
            ->where('scctcust.STCUST', 1)
            ->where(function ($q) use ($applyFilters) {
                $applyFilters($q);
            })
            ->when($searchValue !== '', function ($q) use ($searchValue) {
                $sanitize = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $searchValue);
                $q->where(function ($inner) use ($sanitize) {
                    foreach (['scctcust.NMCUST', 'scctcust.NOCUST', 'scctcust.NO_WA', 'scctbill.BILLNM'] as $col) {
                        $inner->orWhere($col, 'like', '%' . $sanitize . '%');
                    }
                });
            });

        $totalFiltered = (clone $base)->distinct('scctbill.AA')->count('scctbill.AA');

        $records = (clone $base)
            ->select([
                'scctbill.AA',
                'scctbill.BILLNM',
                'scctbill.BILLAM',
                'scctbill.PAIDST',
                'scctbill.BTA',
                'scctbill.FUrutan',
                'scctbill.CUSTID',
                'scctcust.NMCUST as nama',
                'scctcust.NOCUST as nis',
                'scctcust.NO_WA',
            ])
            ->orderBy($columnName, $columnSortOrder)
            ->groupBy($groupBy)
            ->skip($start)
            ->take($rowperpage)
            ->get()
            ->map(function ($item, $index) use ($start) {
                return [
                    'AA' => $item->AA,
                    'item_id' => $item->AA,
                    'id' => $item->AA,
                    'no' => $start + $index + 1,
                    'nis' => $item->nis,
                    'nama' => $item->nama,
                    'NO_WA' => $item->NO_WA,
                    'PAIDST' => $item->PAIDST,
                    'BTA' => $item->BTA,
                    'BILLNM' => $item->BILLNM,
                    'BILLAM' => $item->BILLAM,
                    'FUrutan' => $item->FUrutan,
                    'CUSTID' => $item->CUSTID,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $totalFiltered,
            'recordsFiltered' => $totalFiltered,
            'data' => $records,
        ]);
    }

    public function sendWa(Request $request)
    {
        $tagihan = $request->input('tagihan');
        if (!is_array($tagihan) || empty($tagihan)) {
            return response()->json(['message' => 'Tidak ada data yang dipilih'], 422);
        }

        $custIds = array_keys($tagihan);
        if (count($custIds) > 100) {
            return response()->json(['message' => 'Jumlah siswa tidak boleh lebih dari 100'], 422);
        }

        $siswas = scctcust::query()
            ->whereIn('CUSTID', $custIds)
            ->when($this->sekolah, fn ($q) => $q->where('CODE02', $this->sekolah))
            ->select([
                'CUSTID', 'NO_WA', 'NMCUST', 'NOCUST', 'GENUS',
                'CODE02', 'DESC02', 'DESC03',
            ])
            ->get();

        $items = [];
        $skipped = 0;

        foreach ($siswas as $siswa) {
            $aaList = (array) ($tagihan[$siswa->CUSTID] ?? []);
            if (empty($aaList)) {
                continue;
            }

            $bills = scctbill::query()
                ->where('CUSTID', $siswa->CUSTID)
                ->whereIn('AA', $aaList)
                ->where('PAIDST', 0)
                ->where('FSTSBolehBayar', 1)
                ->get(['AA', 'BILLNM', 'BILLAM']);

            if ($bills->isEmpty()) {
                continue;
            }

            $rincian = "\n";
            foreach ($bills as $bill) {
                $rincian .= '- ' . $bill->BILLNM . ': Rp *' . number_format((int) $bill->BILLAM, 0, ',', '.') . "*\n";
            }
            $jumlah = 'Rp *' . number_format((int) $bills->sum('BILLAM'), 0, ',', '.') . '*';
            $nis = (string) ($siswa->NOCUST ?? '');
            $kelas = trim(($siswa->DESC02 ?? '') . ' ' . ($siswa->DESC03 ?? ''));
            $message = WhatsappHelper::composeTagihanMessage([
                'nama_siswa' => (string) ($siswa->NMCUST ?? ''),
                'ortu' => (string) ($siswa->GENUS ?? ''),
                'nis' => $nis,
                'no_va' => $nis !== '' ? scctcust::showVA($nis) : '',
                'no_wa' => (string) ($siswa->NO_WA ?? ''),
                'unit' => (string) ($siswa->CODE02 ?? ''),
                'kelas' => $kelas,
                'jumlah_tagihan' => $jumlah,
                'rincian' => $rincian,
            ]);

            $waUrl = WhatsappHelper::waMeUrl($siswa->NO_WA, $message);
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
            return response()->json(['message' => 'Tidak ada nomor WA valid pada data terpilih'], 422);
        }

        return response()->json([
            'message' => count($items) . ' pesan siap dibuka di WhatsApp' . ($skipped ? " ({$skipped} dilewati tanpa NO WA)" : ''),
            'items' => $items,
            'skipped' => $skipped,
        ]);
    }
}
