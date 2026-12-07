<?php

namespace App\Http\Controllers\Admin\Keuangan\Saldo;

use App\Http\Controllers\Controller;
use App\Models\mst_kelas;
use App\Models\mst_sekolah;
use App\Models\mst_thn_aka;
use App\Models\scctcust;
use App\Models\sccttran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery\Exception;

class SaldoVirtualAccountController extends Controller
{
    public ?string $sekolah = null;
    public string $datasUrl = '';
    public string $detailDatasUrl = '';
    public string $columnsUrl = '';
    private string $title = "Saldo";
    private string $mainTitle = 'Saldo Virtual Account';
    private string $dataTitle = 'Saldo Virtual Account';
    private string $showTitle = 'Detail Saldo  Virtual Account';
    private string $cacheKey = 'saldo_virtual_account';

    private array $allowedFilters = [
        'kelas' => 'scctcust.DESC02',
        'sekolah' => 'scctcust.CODE02',
        'siswa' => 'scctcust.nmcust',
        'angkatan' => 'scctcust.DESC04',
    ];

    private function resolveScopedSchoolCodes(): array
    {
        if (blank($this->sekolah)) {
            return [];
        }

        $unit = trim((string) $this->sekolah);
        return mst_sekolah::query()
            ->where(function ($q) use ($unit) {
                $q->whereRaw('TRIM(CAST(CODE01 AS CHAR)) = ?', [$unit])
                    ->orWhereRaw('TRIM(CAST(CODE02 AS CHAR)) = ?', [$unit])
                    ->orWhereRaw('UPPER(TRIM(DESC01)) = UPPER(?)', [$unit]);
            })
            ->pluck('CODE01')
            ->map(fn($code) => trim((string) $code))
            ->filter(fn($code) => $code !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function resolveUnitCodesForSekolahFilter(string $sekolahCode): array
    {
        $trimmed = trim($sekolahCode);
        if ($trimmed === '') {
            return [];
        }

        return mst_sekolah::query()
            ->where(function ($q) use ($trimmed) {
                $q->whereRaw('TRIM(CAST(CODE01 AS CHAR)) = ?', [$trimmed])
                    ->orWhereRaw('TRIM(CAST(CODE02 AS CHAR)) = ?', [$trimmed]);
            })
            ->get()
            ->flatMap(fn($row) => [trim((string) $row->CODE01), trim((string) $row->CODE02)])
            ->filter(fn($code) => $code !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function scopedUnitCodes(): array
    {
        if (blank($this->sekolah)) {
            return [];
        }

        $schoolCodes = $this->resolveScopedSchoolCodes();
        if (empty($schoolCodes)) {
            return $this->resolveUnitCodesForSekolahFilter((string) $this->sekolah);
        }

        return collect($schoolCodes)
            ->flatMap(fn($code) => $this->resolveUnitCodesForSekolahFilter($code))
            ->filter(fn($code) => $code !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function applyFilterQuery($query, array $filters): void
    {
        foreach ($filters as $filter) {
            if (($filter[0] ?? null) === 'whereRaw') {
                $query->whereRaw($filter[1], $filter[2] ?? []);
                continue;
            }
            if (($filter[0] ?? null) === '_sekolah') {
                $codes = $filter[2] ?? [];
                if (!empty($codes)) {
                    $query->where(function ($q) use ($codes) {
                        foreach ($codes as $code) {
                            $q->orWhereRaw('TRIM(CAST(scctcust.CODE02 AS CHAR)) = ?', [$code]);
                        }
                    });
                }
                continue;
            }
            if (count($filter) === 3) {
                if (($filter[1] ?? null) === 'in' && is_array($filter[2] ?? null)) {
                    $query->whereIn($filter[0], $filter[2]);
                } else {
                    $query->where($filter[0], $filter[1], $filter[2]);
                }
            } elseif (count($filter) === 4) {
                if ($filter[3] == 'whereBetween') {
                    $query->whereBetween($filter[0], [$filter[1], $filter[2]]);
                } else {
                    $query->{$filter[3]}($filter[0], $filter[1], $filter[2]);
                }
            }
        }
    }

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (Auth::check()) {
                $this->sekolah = Auth::user()->sekolah;
            }
            return $next($request);
        });

        $this->title = 'Keuangan';
        $this->mainTitle = 'Saldo';
        $this->dataTitle = 'Saldo Virtual Account';
        $this->showTitle = 'Detail Saldo  Virtual Account';


        $this->datasUrl = route('admin.keuangan.saldo.saldo-virtual-account.get-data');
        $this->detailDatasUrl = '';
        $this->columnsUrl = route('admin.keuangan.saldo.saldo-virtual-account.get-column');
    }

    public function index()
    {
        $schoolCodes = $this->resolveScopedSchoolCodes();

        $data['thn_aka'] = mst_thn_aka::getMstThnAkaAttributes();
        $data['sekolah'] = mst_sekolah::select(['CODE01', 'DESC01'])
            ->when(!empty($schoolCodes), function ($query) use ($schoolCodes) {
                $query->whereIn('CODE01', $schoolCodes);
            })
            ->orderBy('DESC01')
            ->get();
        $data['kelas'] = mst_kelas::query()
            ->when(!empty($schoolCodes), function ($query) use ($schoolCodes) {
                $query->whereIn('kelompok', $schoolCodes);
            })
            ->orderByRaw("CASE WHEN jenjang REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, jenjang")
            ->orderByRaw("CASE WHEN kelas REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, kelas")
            ->get();
        $data['title'] = $this->title;
        $data['mainTitle'] = $this->mainTitle;
        $data['dataTitle'] = $this->dataTitle;
        //        $data['showTitle'] = $this->showTitle;
        $data['columnsUrl'] = route('admin.keuangan.saldo.saldo-virtual-account.get-column');
        $data['datasUrl'] = route('admin.keuangan.saldo.saldo-virtual-account.get-data');

        return view('admin.keuangan.saldo.saldo_virtual_account.index', $data);
    }

    public function show($id)
    {
        try {
            $data['title'] = $this->title;
            $data['mainTitle'] = $this->mainTitle;
            $data['dataTitle'] = $this->dataTitle;
            $data['showTitle'] = $this->showTitle;
            $data['indexUrl'] = route('admin.keuangan.saldo.saldo-virtual-account.index');
            $data['columnsUrl'] = route('admin.keuangan.saldo.saldo-virtual-account.transaksi.get-column');
            $data['datasUrl'] = route('admin.keuangan.saldo.saldo-virtual-account.transaksi.get-data', ['CUSTID' => $id]);

            $data['siswa'] = scctcust::find($id);

            if ($data['siswa']) {
                if ($data['siswa']->NOCUST && $data['siswa']->NOCUST != '-') {
                    $NOVA = scctcust::showVA($data['siswa']->NOCUST);
                } else {
                    $NOVA = scctcust::showVA($data['siswa']->NUM2ND);
                }
                $data['siswa']->NOVA = $NOVA;

                $data['totalKredit'] = sccttran::where('CUSTID', $id)->sum('KREDIT');
                $data['totalDebet'] = sccttran::where('CUSTID', $id)->sum('DEBET');
//                $data['siswa']-> = $NOVA;
            } else {
                throw new Exception('Siswa tidak ditemukan');
            }

            return view('admin.keuangan.saldo.saldo_virtual_account.show', $data);
        } catch (\Exception $e) {
            return redirect()->route('admin.keuangan.saldo.saldo-virtual-account.index')->with('error', 'Siswa tidak ditemukan!');
        }
    }

    public function getColumn(Request $request)
    {
        return [
            ['data' => null, 'name' => 'no', 'columnType' => 'row', 'exportable' => true],
            ['data' => 'NOCUST', 'name' => 'NIS', 'searchable' => true, 'orderable' => true, 'exportable' => true],
            ['data' => 'NOVA', 'name' => 'NO VA', 'exportable' => true],
            ['data' => 'NMCUST', 'name' => 'NAMA', 'searchable' => true, 'orderable' => true, 'exportable' => true],
            ['data' => 'NUM2ND', 'name' => 'No Pendaftaran', 'searchable' => true, 'orderable' => true, 'exportable' => true],
            ['data' => 'CODE02', 'name' => 'Unit', 'searchable' => true, 'orderable' => true, 'exportable' => true],
            ['data' => 'DESC02', 'name' => 'Kelas', 'searchable' => true, 'orderable' => true, 'exportable' => true],
            ['data' => 'DESC03', 'name' => 'Jenjang', 'searchable' => true, 'orderable' => true, 'exportable' => true],
            ['data' => 'DESC04', 'name' => 'Angkatan', 'searchable' => true, 'orderable' => true, 'exportable' => true],
            ['data' => 'saldo', 'name' => 'Saldo', 'orderable' => true, 'columnType' => 'currency', 'className' => 'text-end', 'exportable' => true],
            [
                'data' => 'print',
                'name' => '',
                'columnType' => 'button',
                'className' => 'text-center',
                'button' => 'link',
                'buttonLink' => route('admin.keuangan.saldo.saldo-virtual-account.show', ':id'),
                'buttonText' => 'Detail Transaksi',
                'noCaption' => true,
                'buttonClass' => 'btn btn-sm btn-primary btn-icon btn-print-tagihan',
                'buttonIcon' => 'ri-profile-line',
                'exportable' => false,
            ],
        ];
    }

    public function getData(Request $request)
    {
        $filters = [];
        $filterQuery = null;

        $draw = $request->get('draw');
        $start = $request->get("start");
        $rowperpage = $request->get("length");

        $columnName_arr = $request->get('columns');
        $search_arr = $request->get('search');

        $defaultColumn = 'scctcust.NOCUST';
        $defaultOrder = 'asc';

        if ($request->has('order') && !empty($request->get('order'))) {
            $columnIndex_arr = $request->get('order');
            $columnIndex = $columnIndex_arr[0]['column'] ?? 0;
            $columnSortOrder = $columnIndex_arr[0]['dir'] ?? $defaultOrder;
            $columnName = $columnName_arr[$columnIndex]['data'] ?? $defaultColumn;
        } else {
            $columnName = $defaultColumn;
            $columnSortOrder = $defaultOrder;
        }

        $searchValue = $search_arr['value'] ?? '';

        if (!$columnName || $columnName == 'no') {
            $columnName = $defaultColumn;
            $columnSortOrder = $defaultOrder;
        }

        if ($columnName === 'saldo') {
            $columnName = DB::raw('(COALESCE(trx.kredit, 0) - COALESCE(trx.debet, 0))');
        } elseif (!str_contains($columnName, '.')) {
            $columnName = 'scctcust.' . $columnName;
        }

        $filter = $request->input('filter');
        if ($filter) {
            foreach ($filter as $key => $val) {
                if (strtolower($val) != 'all' && $val !== null && $val !== '') {
                    $colName = match ($key) {
                        'kelas' => 'scctcust.DESC02',
                        'sekolah' => 'scctcust.CODE02',
                        'siswa' => 'scctcust.nmcust',
                        'angkatan' => 'scctcust.DESC04',
                        'saldo_positif' => '_saldo_positif',
                        default => null
                    };
                    if ($key == 'siswa') {
                        $val = is_numeric($val) ? $val : '%' . $val . '%';
                        $colName = is_numeric($val) ? 'scctcust.NOCUST' : $colName;
                        ($colName) && $filters[] = [$colName, 'like', $val];
                    } else if ($key == 'kelas') {
                        $filters[] = ['scctcust.CODE03', '=', $val];
                    } else if ($key === 'sekolah') {
                        $unitCodes = $this->resolveUnitCodesForSekolahFilter((string) $val);
                        if (!empty($unitCodes)) {
                            $filters[] = ['_sekolah', 'in', $unitCodes];
                        }
                    } else if ($key == 'saldo_positif') {
                        if ((string) $val === '1') {
                            $filters[] = ['whereRaw', '(COALESCE(trx.kredit, 0) - COALESCE(trx.debet, 0)) > 0', []];
                        }
                    } else {
                        ($colName) && $filters[] = [$colName, '=', $val];
                    }
                }
            }

            $scopedCodes = $this->scopedUnitCodes();
            if (!empty($scopedCodes)) {
                $filters[] = ['_sekolah', 'in', $scopedCodes];
            }

            if (!empty($filters)) {
                $filterQuery = fn($query) => $this->applyFilterQuery($query, $filters);
            }
        } else {
            $scopedCodes = $this->scopedUnitCodes();
            if (!empty($scopedCodes)) {
                $filters[] = ['_sekolah', 'in', $scopedCodes];
                $filterQuery = fn($query) => $this->applyFilterQuery($query, $filters);
            }
        }

        $whereAny = [
            'scctcust.NMCUST',
            'scctcust.NOCUST',
            'scctcust.NUM2ND',
        ];

        $select = array_unique(array_merge($whereAny, [
            'scctcust.CODE02',
            'scctcust.DESC02',
            'scctcust.DESC03',
            'scctcust.CUSTID',
            'scctcust.DESC04',
        ]));

        $saldoAgg = sccttran::query()
            ->select([
                'CUSTID',
                DB::raw('COALESCE(SUM(KREDIT), 0) AS kredit'),
                DB::raw('COALESCE(SUM(DEBET), 0) AS debet'),
            ])
            ->groupBy('CUSTID');

        $query = scctcust::query()
            ->leftJoinSub($saldoAgg, 'trx', function ($join) {
                $join->on('trx.CUSTID', '=', 'scctcust.CUSTID');
            });

        if ($filterQuery) {
            $query->where(function ($q) use ($filterQuery) {
                $filterQuery($q);
            });
        }

        if (!blank($searchValue)) {
            $query->where(function ($q) use ($whereAny, $searchValue) {
                $sanitizeSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $searchValue);
                foreach ($whereAny as $column) {
                    $q->orWhere($column, 'like', '%' . $sanitizeSearch . '%');
                }
            });
        }

        $scopedCodesForCount = $this->scopedUnitCodes();
        $totalRecords = Cache::remember('scctcust_total_count_' . md5(json_encode($scopedCodesForCount)), 600, function () use ($scopedCodesForCount) {
            return scctcust::when(!empty($scopedCodesForCount), function ($query) use ($scopedCodesForCount) {
                $query->where(function ($q) use ($scopedCodesForCount) {
                    foreach ($scopedCodesForCount as $code) {
                        $q->orWhereRaw('TRIM(CAST(CODE02 AS CHAR)) = ?', [$code]);
                    }
                });
            })->count('CUSTID');
        });

        $totalRecordswithFilter = (clone $query)->count('scctcust.CUSTID');

        $records = (clone $query)
            ->select($select)
            ->addSelect([
                DB::raw('COALESCE(trx.kredit, 0) AS kredit'),
                DB::raw('COALESCE(trx.debet, 0) AS debet'),
                DB::raw('(COALESCE(trx.kredit, 0) - COALESCE(trx.debet, 0)) AS saldo'),
            ])
            ->orderBy($columnName, $columnSortOrder)
            ->skip($start)
            ->take($rowperpage)
            ->get()
            ->map(function ($item) {
                $item->item_id = $item->CUSTID;
                $item->print = true;
                if ($item->NOCUST && $item->NOCUST != '-') {
                    $NOVA = scctcust::showVA($item->NOCUST);
                } else {
                    $NOVA = scctcust::showVA($item->NUM2ND);
                }
                $item->NOVA = $NOVA;
                unset($item->CUSTID);
                return $item;
            })->toArray();

        $response = array(
            "draw" => intval($draw),
            "recordsTotal" => $totalRecords,
            "recordsFiltered" => $totalRecordswithFilter,
            "data" => $records,
        );
        return response()->json($response);
    }

    public function getColumnTran()
    {
        return [
            ['data' => null, 'columnType' => 'row', 'name' => 'No', 'duplicate' => false],
            ['data' => 'METODE', 'name' => 'Metode', 'orderable' => true, 'duplicate' => false],
            ['data' => 'TRXDATE', 'name' => 'Tanggal Transaksi', 'orderable' => true, 'columnType' => 'timestamp', 'duplicate' => false],
            ['data' => 'KETERANGAN', 'name' => 'Keterangan', 'orderable' => true, 'searchable' => true, 'duplicate' => false],
            ['data' => 'DEBET', 'name' => 'Debet', 'orderable' => true, 'className' => 'dt-right', 'columnType' => 'currency', 'duplicate' => false],
            ['data' => 'KREDIT', 'name' => 'Kredit', 'orderable' => true, 'className' => 'dt-right', 'columnType' => 'currency', 'duplicate' => false],
        ];
    }

    public function getDataTran(Request $request)
    {
        $custid = $request->CUSTID;
        $filters = [];
        $filterQuery = null;

        $draw = $request->get('draw');
        $start = $request->get("start");
        $rowperpage = $request->get("length");

        $columnName_arr = $request->get('columns');
        $search_arr = $request->get('search');

        $defaultColumn = 'sccttran.TRXDATE';
        $defaultOrder = 'desc';

        if ($request->has('order') && !empty($request->get('order'))) {
            $columnIndex_arr = $request->get('order');
            $columnIndex = $columnIndex_arr[0]['column'] ?? 0;
            $columnSortOrder = $columnIndex_arr[0]['dir'] ?? $defaultOrder;
            $columnName = $columnName_arr[$columnIndex]['data'] ?? $defaultColumn;
        } else {
            $columnName = $defaultColumn;
            $columnSortOrder = $defaultOrder;
        }

        $searchValue = $search_arr['value'] ?? '';

        if (!$columnName || $columnName == 'no') {
            $columnName = $defaultColumn;
            $columnSortOrder = $defaultOrder;
        }

        if ($columnName === 'KETERANGAN' || $columnName === 'sccttran.KETERANGAN') {
            $columnName = 'scctbill.BILLNM';
        } elseif (!str_contains($columnName, '.')) {
            $columnName = 'sccttran.' . $columnName;
        }

        $filter = $request->input('filter');
        if ($filter) {
            foreach ($filter as $key => $val) {
                if (strtolower($val) != 'all' && $val !== null && $val !== '') {
                    $colName = match ($key) {
                        'status' => 'scctbill.PAIDST',
                        'jenis' => 'scctbill.cicil',
                        'kelas' => 'mst_siswas.id_kelas',
                        'tahun_akademik' => 'mst_siswas.id_thn_aka',
                        default => null
                    };
                    ($colName) && $filters[] = [$colName, '=', $val];
                }
            };
        }

        ($custid) && $filters[] = ['sccttran.CUSTID', '=', $custid];
        if (!empty($filters)) {
            $filterQuery = function ($query) use ($filters) {
                foreach ($filters as $filter) {
                    if (count($filter) === 3) {
                        $query->where($filter[0], $filter[1], $filter[2]);
                    } elseif (count($filter) === 4) {
                        $query->{$filter[3]}($filter[0], $filter[1], $filter[2]);
                    }
                }
            };
        }

        $whereAny = [
            'scctcust.NMCUST',
            'scctcust.NOCUST',
            'scctcust.NUM2ND',
            'sccttran.METODE',
        ];

        // FROM SALDO: NOREFF = BILLCD; FROM INVOICE (H2H): NOREFF = TRANSNO invoice
        $billNmSub = "COALESCE(
            (SELECT BILLNM FROM scctbill WHERE scctbill.BILLCD = sccttran.NOREFF ORDER BY scctbill.AA DESC LIMIT 1),
            (SELECT GROUP_CONCAT(DISTINCT BILLNM ORDER BY scctbill.AA SEPARATOR ', ')
             FROM scctbill
             WHERE scctbill.TRANSNO = sccttran.NOREFF
               AND scctbill.CUSTID = sccttran.CUSTID),
            (SELECT GROUP_CONCAT(DISTINCT BILLNM ORDER BY scctbill.AA SEPARATOR ', ')
             FROM scctbill
             WHERE scctbill.TRANSNO = sccttran.TRANSNO
               AND scctbill.CUSTID = sccttran.CUSTID
               AND sccttran.TRANSNO IS NOT NULL
               AND TRIM(sccttran.TRANSNO) <> '')
        )";

        $select = [
            'sccttran.METODE',
            'sccttran.TRXDATE',
            'sccttran.NOREFF',
            'sccttran.FIDBANK',
            'sccttran.KDCHANNEL',
            'sccttran.DEBET',
            'sccttran.KREDIT',
            'sccttran.REFFBANK',
            'sccttran.TRANSNO',
            DB::raw($billNmSub . ' as BILLNM'),
        ];

        if ($columnName === 'scctbill.BILLNM') {
            $columnName = DB::raw($billNmSub);
        }

        $query = sccttran::query()
            ->leftJoin('scctcust', 'scctcust.CUSTID', 'sccttran.CUSTID')
            ->where(function ($query) use ($filterQuery) {
                if ($filterQuery) {
                    $filterQuery($query);
                }
            });

        if ($searchValue !== '') {
            $query->where(function ($q) use ($whereAny, $searchValue, $billNmSub) {
                foreach ($whereAny as $col) {
                    $q->orWhere($col, 'like', '%' . $searchValue . '%');
                }
                $q->orWhereRaw($billNmSub . ' like ?', ['%' . $searchValue . '%']);
            });
        }

        // Total records
        $totalRecords = sccttran::select('count(sccttran.*) as allcount')->count();
        $totalRecordswithFilter = (clone $query)->count();

        $records = $query->orderBy($columnName, $columnSortOrder)
            ->select($select)
            ->skip($start)
            ->take($rowperpage)
            ->get()
            ->map(function ($item) {
                unset($item->id);
                $billnm = trim((string) ($item->BILLNM ?? ''));
                $metode = strtoupper(trim((string) ($item->METODE ?? '')));

                if ($billnm !== '') {
                    $item->KETERANGAN = $billnm;
                } elseif (str_contains($metode, 'TOP UP') || $metode === 'TOPUP') {
                    $item->KETERANGAN = 'Top Up Saldo';
                } elseif (str_contains($metode, 'JURNAL')) {
                    $item->KETERANGAN = 'Jurnal Saldo';
                } elseif (str_contains($metode, 'CUT_OFF') || str_contains($metode, 'CUT OFF')) {
                    $item->KETERANGAN = 'Cut Off';
                } elseif (str_contains($metode, 'REVERSAL')) {
                    $item->KETERANGAN = 'Reversal';
                } else {
                    $item->KETERANGAN = '-';
                }

                return $item;
            })->toArray();

        if ($custid) {
            // Jangan cache: setelah reversal/manual bayar total harus langsung sama dengan header
            $totalKredit = sccttran::where('CUSTID', $custid)->sum('KREDIT');
            $totalDebet = sccttran::where('CUSTID', $custid)->sum('DEBET');
        }

        $response = array(
            "draw" => intval($draw),
            "recordsTotal" => $totalRecords,
            "recordsFiltered" => $totalRecordswithFilter,
            "data" => $records,
        );


        if ($custid) {
            $response['totals'] = [
                'kredit' => ['location' => 5, 'value' => $totalKredit, 'columnType' => 'currency'],
                'debet' => ['location' => 4, 'value' => $totalDebet, 'columnType' => 'currency'],
            ];
        }
        return response()->json($response);
    }

    public function getSaldo(Request $request)
    {
        if ($request->siswa) {
//            return scctcust::where('CUSTID', $request->siswa)->firstOrFail();
            $saldo = sccttran::selectRaw(
                'COALESCE(SUM(KREDIT), 0) - COALESCE(SUM(DEBET), 0) as saldo'
            )->where('CUSTID', $request->siswa)
                ->groupBy('CUSTID')
                ->first();

            return $saldo->saldo ?? 0;
        } else {
            return 0;
        }
    }
}
