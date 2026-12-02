<?php

namespace App\Http\Controllers\Admin\Keuangan\PenerimaanSiswa;

use App\Http\Controllers\Controller;
use App\Support\PerNisMatrixPdf;
use App\Models\mst_kelas;
use App\Models\mst_tagihan;
use App\Models\mst_thn_aka;
use App\Models\mst_sekolah;
use App\Models\u_akun;
use App\Models\scctbill;
use App\Models\scctbill_detail;
use App\Models\scctcust;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RekapPenerimaanController extends Controller
{
    public ?string $sekolah = null;
    private string $title = "Data Penerimaan";
    private string $mainTitle = 'Rekap Penerimaan';
    private string $dataTitle = 'Rekap Penerimaan';
    private array $allowedFilters = [
        'tanggal-pembuatan' => 'scctbill.FTGLTagihan',
        'periode_mulai' => 'scctbill.BILLAC_start',
        'periode_akhir' => 'scctbill.BILLAC_end',
        'tahun_akademik' => 'scctbill.BTA',
        'post' => 'scctbill_detail.KodePost',
        'nama_tagihan' => 'scctbill.BILLNM',
        'bank' => 'scctbill.FIDBANK',
        'kelas' => 'scctcust.DESC02',
        'sekolah' => 'scctcust.CODE02',
        'siswa' => 'scctcust.nmcust',
        'custid' => 'scctcust.CUSTID',
    ];
    private string $cacheKey = 'rekap_penerimaan';

    public function __construct()
    {
        $key = Str::slug($this->cacheKey) . '_cache_version';

        Cache::add($key, 1);
        $this->middleware(function ($request, $next) {
            if (Auth::check()) {
                $user = Auth::user();
                $this->sekolah = $user->sekolah;
            }
            return $next($request);
        });
    }

    private function parseDateRange(string $value): ?array
    {
        $value = trim($value);
        if (!preg_match('/^(\d{2}-\d{2}-\d{4})\s*(?:~|-)\s*(\d{2}-\d{2}-\d{4})$/', $value, $matches)) {
            return null;
        }

        try {
            $startDate = Carbon::createFromFormat('d-m-Y', $matches[1])->startOfDay();
            $endDate = Carbon::createFromFormat('d-m-Y', $matches[2])->endOfDay();
        } catch (\Throwable $e) {
            return null;
        }

        if ($startDate->gt($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        return [$startDate, $endDate];
    }

    private function applyUnitScope($query, string $table = 'scctcust'): void
    {
        if (blank($this->sekolah)) {
            return;
        }

        $unit = trim((string) $this->sekolah);
        $query->where(function ($q) use ($table, $unit) {
            $q->where($table . '.CODE01', $unit)
                ->orWhere($table . '.CODE02', $unit)
                ->orWhereRaw('UPPER(TRIM(' . $table . '.DESC01)) = UPPER(?)', [$unit]);
        });
    }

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

    public function getColumn()
    {
        return [
            ['data' => null, 'name' => 'no', 'columnType' => 'row', 'duplicate' => false],
            ['data' => 'BILLAC', 'name' => 'Periode', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'CODE02', 'name' => 'Unit', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'DESC02', 'name' => 'Kelas', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'DESC03', 'name' => 'Kelompok', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'DESC04', 'name' => 'Angkatan', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'KodePost', 'name' => 'Kode', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'NamaAkun', 'name' => 'Nama post', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'BILLAM', 'name' => 'Tagihan', 'searchable' => true, 'orderable' => true, 'columnType' => 'currency', 'classname' => 'text-end', 'exportable' => true, 'duplicate' => false],
            ['data' => 'METODE_BAYAR', 'name' => 'Metode', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'NOCUST', 'name' => 'NIS', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'NOVA', 'name' => 'NO VA', 'exportable' => true, 'duplicate' => false],
            ['data' => 'NMCUST', 'name' => 'NAMA', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'BILLNM', 'name' => 'Nama Tagihan', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'PAIDDT', 'name' => 'Tanggal Transaksi', 'columnType' => 'timestamp', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'BTA', 'name' => 'Tahun AKA', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
            ['data' => 'FUrutan', 'name' => 'Urutan', 'searchable' => true, 'orderable' => true, 'exportable' => true, 'duplicate' => false],
        ];
    }

    public function index()
    {
        $schoolCodes = $this->resolveScopedSchoolCodes();

        $data['title'] = $this->title;
        $data['mainTitle'] = $this->mainTitle;
        $data['columnsUrl'] = route('admin.keuangan.penerimaan-siswa.rekap-penerimaan.get-column');
        $data['datasUrl'] = route('admin.keuangan.penerimaan-siswa.rekap-penerimaan.get-data');
        $data['post'] = u_akun::select(['KodeAkun', 'NamaAkun'])->orderBy('KodeAkun')->get();
        $data['nama_tagihan'] = mst_tagihan::select(['tagihan'])->whereNotNull('tagihan')->orderBy('urut')->get();
        $data['thn_aka'] = mst_thn_aka::select(['thn_aka'])->where('thn_aka', '!=', null)->get();
        $data['kelas'] = mst_kelas::query()
            ->when(!empty($schoolCodes), function ($query) use ($schoolCodes) {
                $query->whereIn('kelompok', $schoolCodes);
            })
            ->orderByRaw("CASE WHEN jenjang REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, jenjang")
            ->orderByRaw("CASE WHEN kelas REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, kelas")
            ->get();
        $data['unit'] = mst_sekolah::when(!empty($schoolCodes), function ($query) use ($schoolCodes) {
            $query->whereIn('CODE01', $schoolCodes);
        })->get();
        $data['bank'] = (new scctbill())->metodeBayar;

        return view('admin.keuangan.penerimaan_siswa.rekap_penerimaan', $data);
    }

    public function cetakKartuSiswa(Request $request)
    {
        if (!$request['custid']) return response()->json(['error' => 'siswa tidak ditemukan']);
        $request['draw'] = 2;
        $request['start'] = 0;
        $request['length'] = "poll";

        $siswa = scctcust::where('custid', $request['custid'])
            ->where(function ($query) {
                $this->applyUnitScope($query);
            })
            ->first();
        if (!$siswa) return response()->json(['error' => 'siswa tidak ditemukan']);

        $request->merge([
            'filter' => array_merge($request->input('filter', []), [
                'custid' => $request['custid']
            ])
        ]);

        $filter = $request;
        $tagihans = $this->getData($filter);

        try {
            $tagihans = json_decode(json_encode($tagihans), true);
            $tagihans = $tagihans['original']['data'];
            if (!$tagihans) return response()->json(['message' => 'Tagihan Tidak Ditemukan'], 422);
//            dd($tagihans, $siswa);
            $pdf = Pdf::loadView('cetak.kartu-siswa', ['tagihans' => $tagihans, 'siswa' => $siswa]);
            return $pdf->download('kartu-siswa.pdf');
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Tagihan Tidak Ditemukan', 'error' => $e], 422);
        }
    }

    public function cetakPerNis(Request $request)
    {
        $filter = $request->input('filter', []);
        if ($request->filled('custid')) {
            $filter['custid'] = $request->input('custid');
        }

        $request->merge([
            'filter' => $filter,
            'draw' => 2,
            'start' => 0,
            'length' => 'poll',
        ]);

        $records = $this->getData($request);
        $records = json_decode(json_encode($records), true);
        $records = $records['original']['data'] ?? [];
        if (empty($records)) {
            return response()->json(['message' => 'Data penerimaan tidak ditemukan'], 422);
        }

        $postColCount = PerNisMatrixPdf::countPostColumns($records);
        $paper = PerNisMatrixPdf::paperSize($postColCount);
        $orientation = PerNisMatrixPdf::paperOrientation($postColCount);

        $pdf = Pdf::loadView('cetak.per-nis-matrix', [
            'tagihans' => $records,
            'reportTitle' => 'REKAP PENERIMAAN - CETAK PER NIS',
            'useNamaAkunHeader' => true,
        ])
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isPhpEnabled' => true,
                'dpi' => 96,
                'defaultFont' => 'DejaVu Serif',
            ]);

        if (is_array($paper)) {
            $pdf->setPaper($paper);
        } else {
            $pdf->setPaper($paper, $orientation);
        }

        return $pdf->download('rekap-penerimaan-per-nis.pdf');
    }

    public function getData(Request $request)
    {
        $metodeBayarMap = (new scctbill())->metodeBayar ?? [];
        $draw = $request->get('draw');
        if (true) {

            $start = $request->get("start");
            $rowperpage = $request->get("length");

            $columnIndex_arr = $request->get('order', []);
            $columnName_arr = $request->get('columns', []);
            $order_arr = $request->get('order', []);
            $search_arr = $request->get('search', []);
            $searchValue = $search_arr['value'] ?? '';

            $columnName = 'scctcust.NMCUST';
            $columnSortOrder = 'ASC';

            if (!empty($order_arr)) {
                $columnIndex = $columnIndex_arr[0]['column'] ?? null;
                if ($columnIndex !== null && !empty($columnName_arr[$columnIndex]['data']) && $columnName_arr[$columnIndex]['data'] !== 'no') {
                    $columnName = $columnName_arr[$columnIndex]['data'];
                    $columnSortOrder = $order_arr[0]['dir'] ?? 'desc';
                }
            }

            $filters = [];
            $filterQuery = null;

            $filter = $request->input('filter', []);
            if ($filter) {
                foreach ($filter as $key => $val) {
                    if (is_array($val) || strtolower($val) != 'all' && $val !== null && $val !== '') {
                        $colName = match ($key) {
                            'dari_tanggal', 'sampai_tanggal' => 'scctbill.FTGLTagihan',
                            'tanggal-transaksi' => 'scctbill.PAIDDT',
                            'periode_mulai', 'periode_akhir' => 'scctbill.BILLAC',
                            'tahun_akademik' => 'scctbill.BTA',
                            'post' => 'scctbill_detail.KodePost',
                            'nama_tagihan' => 'scctbill.BILLNM',
                            'bank' => 'scctbill.FIDBANK',
                            'unit' => 'scctcust.CODE02',
                            'kelas' => 'scctcust.DESC02',
                            'siswa' => 'scctcust.nocust',
                            'custid' => 'scctbill.CUSTID',
                            default => null
                        };
                        if ($key == 'tanggal-transaksi') {
                            $dateRange = $this->parseDateRange((string) $val);
                            if ($dateRange) {
                                [$startDate, $endDate] = $dateRange;
                                ($colName) && $filters[] = [$colName, $startDate, $endDate, 'whereBetween'];
                            }
                        } elseif (in_array($key, ['periode_mulai', 'periode_akhir'])) {
                            $periodeVal = preg_replace('/[^0-9]/', '', (string) $val);
                            if (!preg_match('/^\d{6}$/', (string) $periodeVal)) {
                                continue;
                            }
                            if ($colName) {
                                $operator = $key === 'periode_mulai' ? '>=' : '<=';
                                $filters[] = [$colName, $operator, (string) $periodeVal];
                            }
                        } else if ($key == 'kelas') {
                            $kelasValues = is_array($val) ? $val : [$val];
                            $kelasPairs = [];
                            foreach ($kelasValues as $kelasValue) {
                                $kelasPart = explode("~", (string) $kelasValue);
                                if (count($kelasPart) == 3) {
                                    $kelasPairs[] = [
                                        'CODE01' => $kelasPart[0],
                                        'DESC02' => $kelasPart[1],
                                        'CODE03' => $kelasPart[2],
                                    ];
                                }
                            }
                            if (!empty($kelasPairs)) {
                                $filters[] = ['_kelas_multi', '=', $kelasPairs];
                            }
                        } else if ($key == 'post') {
                            $array = array_filter($val, function ($value) {
                                return $value !== 'all';
                            });
                            if (count($array) > 0) {
                                ($colName) && $filters[] = [$colName, 'in', $array];
                            }
                        } elseif ($key == 'siswa') {
                            $val = '%' . $val . '%';
                            ($colName) && $filters[] = [$colName, 'like', $val];
                        } elseif ($key == 'nama_tagihan') {
                            if (is_array($val)) {
                                $array = array_values(array_filter($val, fn($item) => !is_null($item) && $item !== '' && strtolower((string) $item) !== 'all'));
                                if (!empty($array)) {
                                    ($colName) && $filters[] = [$colName, 'in', $array];
                                }
                            } else {
                                $val = '%' . trim((string) $val) . '%';
                                ($colName) && $filters[] = [$colName, 'like', $val];
                            }
                        } else if ($key === 'unit') {
                            $filters[] = ['_sekolah', '=', $val];
                        } else {
                            ($colName) && $filters[] = [$colName, '=', $val];
                        }
                    }
                };

                if (!empty($filters)) {
                    $filterQuery = function ($query) use ($filters) {
                        foreach ($filters as $filter) {
                            if (($filter[0] ?? null) === '_sekolah') {
                                $value = $filter[2] ?? null;
                                if (!blank($value)) {
                                    $query->where(function ($q) use ($value) {
                                        $q->whereRaw('TRIM(CAST(scctcust.CODE02 AS CHAR)) = ?', [trim((string) $value)]);
                                    });
                                }
                                continue;
                            }
                            if (($filter[0] ?? null) === '_kelas_multi') {
                                $kelasPairs = $filter[2] ?? [];
                                if (!empty($kelasPairs)) {
                                    $query->where(function ($q) use ($kelasPairs) {
                                        foreach ($kelasPairs as $kelasPair) {
                                            $q->orWhere(function ($kelasQuery) use ($kelasPair) {
                                                $kelasQuery->where('scctcust.CODE02', '=', $kelasPair['CODE01'])
                                                    ->where('scctcust.DESC02', '=', $kelasPair['DESC02'])
                                                    ->where('scctcust.CODE03', '=', $kelasPair['CODE03']);
                                            });
                                        }
                                    });
                                }
                                continue;
                            }
                            switch (count($filter)) {
                                case 3:
                                    $filter[1] === 'in'
                                        ? $query->whereIn($filter[0], $filter[2])
                                        : $query->where($filter[0], $filter[1], $filter[2]);
                                    break;

                                case 4:
                                    $filter[3] === 'whereBetween'
                                        ? $query->whereBetween($filter[0], [$filter[1], $filter[2]])
                                        : $query->{$filter[3]}($filter[0], $filter[1], $filter[2]);
                                    break;
                            }
                        }
                    };
                }
            }

            $whereAny = [
                'scctcust.NMCUST',
                'scctcust.NOCUST',
            ];

            $select = array_unique(array_merge($whereAny, [
                'scctbill.AA',
                'scctbill.BILLNM',
                'scctbill.BILLAC',
                'scctbill_detail.BILLAM as BILLAM',
                'scctbill.PAIDST',
                'scctbill.BILLCD',
                'scctbill.PAIDDT',
                'scctbill.BTA',
                'scctbill.CUSTID',
                'scctbill.FIDBANK',
                'scctbill.FUrutan',
                'scctcust.DESC01',
                'scctcust.CODE02',
                'scctcust.DESC02',
                'scctcust.DESC03',
                'scctcust.DESC04',
                'scctcust.NUM2ND',
                'scctbill_detail.KodePost',
                'u_akun.KodeAkun',
                'u_akun.NamaAkun',
            ]));

            $query = scctbill_detail::join('scctbill', function ($join) {
                    $join->on('scctbill.BILLCD', '=', 'scctbill_detail.BILLCD')
                        ->on('scctbill.CUSTID', '=', 'scctbill_detail.CUSTID');
                })
                ->leftJoin('scctcust', 'scctcust.CUSTID', '=', 'scctbill.CUSTID')
                ->leftJoin('u_akun', 'u_akun.KodeAkun', 'scctbill_detail.KodePost')
                ->where('scctbill.PAIDST', 1)
                ->where('scctbill.FSTSBolehBayar', 1)
                ->whereNotNull('scctbill_detail.KodePost')
                ->where('scctcust.STCUST', 1)
                ->whereNotNull('scctbill.PAIDDT')
                ->when(!blank($searchValue), function ($query) use ($whereAny, $searchValue) {
                $query->where(function ($q) use ($whereAny, $searchValue) {
                    $sanitizeSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $searchValue);
                    foreach ($whereAny as $column) {
                        $q->orWhere($column, 'like', '%' .$sanitizeSearch . '%');
                    }
                });
            })
                ->where(function ($query) use ($filterQuery) {
                    if ($filterQuery) {
                        $filterQuery($query);
                    }
                });

            $this->applyUnitScope($query);

            $unitCache = blank($this->sekolah) ? 'all' : md5((string) $this->sekolah);
            $totalRecords = Cache::remember(
                "{$this->cacheKey}:total_all_data:{$unitCache}",
                now()->addMinutes(10),
                function () {
                    $baseQuery = scctbill_detail::join('scctbill', function ($join) {
                        $join->on('scctbill.BILLCD', '=', 'scctbill_detail.BILLCD')
                            ->on('scctbill.CUSTID', '=', 'scctbill_detail.CUSTID');
                    })
                        ->leftJoin('scctcust', 'scctcust.CUSTID', '=', 'scctbill.CUSTID')
                        ->where('scctbill.PAIDST', 1)
                        ->where('scctbill.FSTSBolehBayar', 1)
                        ->whereNotNull('scctbill_detail.KodePost')
                        ->whereNotNull('scctbill.PAIDDT')
                        ->where('scctcust.STCUST', 1);

                    $this->applyUnitScope($baseQuery);

                    return $baseQuery->count();
                }
            );

            $totalRecordswithFilter = (clone $query)
                ->count();

            $rowperpage = $rowperpage == "poll" ? $totalRecords : $rowperpage;
            $records = (clone $query)
                ->orderByRaw("CASE WHEN scctcust.NOCUST IS NULL OR TRIM(CAST(scctcust.NOCUST AS CHAR)) = '' OR scctcust.NOCUST = '-' THEN 1 ELSE 0 END ASC")
                ->orderBy('scctcust.NOCUST', 'asc')
                ->orderBy('scctbill.FUrutan', 'asc')
                ->orderBy($columnName, $columnSortOrder)
                ->select($select)
                ->skip($start)
                ->take($rowperpage)
                ->get();

            if ($request->get("length") != "poll") {
                $records = $records->map(function ($item, $index) use ($metodeBayarMap) {
                    $item->item_id = $item['AA'];
                    $item->CUSTID = $item['CUSTID'];
                    $item->METODE_BAYAR = $metodeBayarMap[$item->FIDBANK] ?? ($item->FIDBANK ?? '-');
                    $item->NOVA = ($item->NOCUST && $item->NOCUST != '-') ? scctcust::showVA($item->NOCUST) : null;
                    if (!$item->NOCUST || $item->NOCUST == '-') $item->NOCUST = null;
                    if (!$item->NUM2ND || $item->NUM2ND == '-') $item->NUM2ND = null;
                    return $item;
                });
            } else {
                $records = $records->map(function ($item) use ($metodeBayarMap) {
                    $item->METODE_BAYAR = $metodeBayarMap[$item->FIDBANK] ?? ($item->FIDBANK ?? '-');
                    return $item;
                });
            }

            $records->toArray();
        }

        $response = array(
            "draw" => intval($draw),
            "recordsTotal" => $totalRecords ?? 0,
            "recordsFiltered" => $totalRecordswithFilter ?? 0,
            "data" => $records ?? [],
        );
        return response()->json($response);
    }

    public function cetakRekapPenerimaan(Request $request)
    {
        $filters = [];
        $filterQuery = null;
        $filter_scctbill = [];
        $post = false;
        $kelas = [];
        $unit = false;
        $tanggalMulai = null;
        $tanggalSelesai = null;
        $filter = $request->input('filter');
        if ($filter) {
            foreach ($filter as $key => $val) {
                if (is_array($val) || strtolower($val) != 'all' && $val !== null && $val !== '') {
                    $colName = match ($key) {
                        'dari_tanggal', 'sampai_tanggal' => 'scctbill.FTGLTagihan',
                        'tanggal-transaksi' => 'scctbill.PAIDDT',
                        'periode_mulai', 'periode_akhir' => 'scctbill.BILLAC',
                        'tahun_akademik' => 'scctbill.BTA',
                        'post' => 'scctbill_detail.KodePost',
                        'nama_tagihan' => 'scctbill.BILLNM',
                        'bank' => 'scctbill.FIDBANK',
                        'unit' => 'scctcust.CODE02',
                        'kelas' => 'scctcust.DESC02',
                        'siswa' => 'scctcust.nocust',
                        'custid' => 'scctbill.CUSTID',
                        default => null
                    };

                    if ($key == 'tanggal-transaksi') {
                        $dateRange = $this->parseDateRange((string) $val);
                        if ($dateRange) {
                            [$startDate, $endDate] = $dateRange;
                            $tanggalMulai = $startDate->isoFormat('dddd, D MMMM YYYY');
                            $tanggalSelesai = $endDate->isoFormat('dddd, D MMMM YYYY');
                            ($colName) && $filters[] = [$colName, $startDate, $endDate, 'whereBetween'];
                        }
                    } elseif (in_array($key, ['periode_mulai', 'periode_akhir'])) {
                        $periodeVal = preg_replace('/[^0-9]/', '', (string) $val);
                        if (!preg_match('/^\d{6}$/', (string) $periodeVal)) {
                            continue;
                        }
                        if ($colName) {
                            $operator = $key === 'periode_mulai' ? '>=' : '<=';
                            $filters[] = [$colName, $operator, (string) $periodeVal];
                        }
                    } else if ($key == 'kelas') {
                        $kelasValues = is_array($val) ? $val : [$val];
                        $kelas = $kelasValues;
                        $kelasPairs = [];
                        foreach ($kelasValues as $kelasValue) {
                            $kelasPart = explode("~", (string) $kelasValue);
                            if (count($kelasPart) == 3) {
                                $kelasPairs[] = [
                                    'CODE01' => $kelasPart[0],
                                    'DESC02' => $kelasPart[1],
                                    'CODE03' => $kelasPart[2],
                                ];
                            }
                        }
                        if (!empty($kelasPairs)) {
                            $filters[] = ['_kelas_multi', '=', $kelasPairs];
                        }
                    } else if ($key == 'post') {
                        $array = array_filter($val, function ($value) {
                            return $value !== 'all';
                        });
                        if (count($array) > 0) {
                            ($colName) && $filters[] = [$colName, 'in', $array];
                        }
                        $post = $array;
                    }else if($key === 'unit'){
                        $unit = mst_sekolah::where('CODE01', $val)
                            ->orWhere('CODE02', $val)
                            ->orWhere('DESC01', $val)
                            ->first();
                        $filters[] = ['_sekolah', '=', $val];
                    } elseif ($key === 'nama_tagihan') {
                        if (is_array($val)) {
                            $array = array_values(array_filter($val, fn($item) => !is_null($item) && $item !== '' && strtolower((string) $item) !== 'all'));
                            if (!empty($array)) {
                                ($colName) && $filters[] = [$colName, 'in', $array];
                            }
                        } else {
                            $val = '%' . trim((string) $val) . '%';
                            ($colName) && $filters[] = [$colName, 'like', $val];
                        }
                    } else if ($key == 'siswa') {
                        $val = '%' . $val . '%';
                        ($colName) && $filters[] = [$colName, 'like', $val];
                    } else {
                        ($colName) && $filters[] = [$colName, '=', $val];
                    }
                }
            };
        }

        $filter_main = [];

        foreach ($filters as $item) {
            if (($item[0] ?? null) === '_sekolah' || str_contains($item[0], "scctbill")) {
                $filter_scctbill[] = $item;
            } else {
                $filter_main[] = $item;
            }
        }

        try {
            $records = scctbill_detail::query()
                ->from('scctbill_detail as a')
                ->join('scctbill', function ($join) {
                    $join->on('scctbill.BILLCD', '=', 'a.BILLCD')
                        ->on('scctbill.CUSTID', '=', 'a.CUSTID');
                })
                ->join('scctcust', 'scctcust.CUSTID', '=', 'scctbill.CUSTID')
                ->leftJoin((new u_akun())->getTable() . ' as u_akun', 'u_akun.KodeAkun', '=', 'a.KodePost')
                ->where('scctbill.PAIDST', 1)
                ->where('scctbill.FSTSBolehBayar', 1)
                ->whereNotNull('scctbill.PAIDDT')
                ->where('scctcust.STCUST', 1)
                ->where(function ($query) use ($filter_scctbill) {
                    foreach ($filter_scctbill as $filter) {
                        if (($filter[0] ?? null) === '_sekolah') {
                            $value = $filter[2] ?? null;
                            if (!blank($value)) {
                                $query->where(function ($q) use ($value) {
                                    $q->whereRaw('TRIM(CAST(scctcust.CODE02 AS CHAR)) = ?', [trim((string) $value)]);
                                });
                            }
                            continue;
                        }
                        switch (count($filter)) {
                            case 3:
                                $filter[1] === 'in'
                                    ? $query->whereIn($filter[0], $filter[2])
                                    : $query->where($filter[0], $filter[1], $filter[2]);
                                break;
                            case 4:
                                $filter[3] === 'whereBetween'
                                    ? $query->whereBetween($filter[0], [$filter[1], $filter[2]])
                                    : $query->{$filter[3]}($filter[0], $filter[1], $filter[2]);
                                break;
                        }
                    }
                })
                ->where(function ($query) use ($filter_main) {
                    foreach ($filter_main as $filter) {
                        if (($filter[0] ?? null) === '_kelas_multi') {
                            $kelasPairs = $filter[2] ?? [];
                            if (!empty($kelasPairs)) {
                                $query->where(function ($q) use ($kelasPairs) {
                                    foreach ($kelasPairs as $kelasPair) {
                                        $q->orWhere(function ($kelasQuery) use ($kelasPair) {
                                            $kelasQuery->where('scctcust.CODE02', '=', $kelasPair['CODE01'])
                                                ->where('scctcust.DESC02', '=', $kelasPair['DESC02'])
                                                ->where('scctcust.CODE03', '=', $kelasPair['CODE03']);
                                        });
                                    }
                                });
                            }
                            continue;
                        }
                        switch (count($filter)) {
                            case 3:
                                $filter[1] === 'in'
                                    ? $query->whereIn($filter[0], $filter[2])
                                    : $query->where($filter[0], $filter[1], $filter[2]);
                                break;
                            case 4:
                                $filter[3] === 'whereBetween'
                                    ? $query->whereBetween($filter[0], [$filter[1], $filter[2]])
                                    : $query->{$filter[3]}($filter[0], $filter[1], $filter[2]);
                                break;
                        }
                    }
                })
                ->where(function ($query) {
                    $this->applyUnitScope($query);
                })
                ->select([
                    'scctbill.BTA',
                    'a.KodePost',
                    'scctbill.BILLNM',
                    DB::raw('COALESCE(u_akun.NamaAkun, scctbill.BILLNM) as NamaAkun'),
                    'scctcust.CODE02',
                    'scctcust.DESC03',
                    DB::raw('NULL as GetWisma'),
                    DB::raw('SUM(a.BILLAM) as BILLAM'),
                ])
                ->groupBy([
                    'scctbill.BTA',
                    'a.KodePost',
                    'u_akun.NamaAkun',
                    'scctbill.BILLNM',
                    'scctcust.CODE02',
                    'scctcust.DESC03',
                ])
                ->orderBy('scctbill.BTA')
                ->orderBy('a.KodePost')
                ->get();

            if ($records->isEmpty()) throw new \Exception('Gagal mengambil data tagihan');

            return response()->json([
                    'tagihans' => $records,
                    'kelas' => $kelas,
                    'unit' => $unit,
                    'tanggalMulai' => $tanggalMulai,
                    'tanggalSelesai' => $tanggalSelesai,
                ], 200);

            $customPaper = [0, 0, 935.43, 595.28];

            $pdf = Pdf::loadView('cetak.rekap-penerimaan',
                [
                    'tagihans' => $records,
                    'mstTagihan' => $mstTagihan,
                    'kelas' => $kelas,
                    'unit' => $unit,
                    'tanggalMulai' => $tanggalMulai,
                    'tanggalSelesai' => $tanggalSelesai,
                ])
                ->setOptions([
                    'isHtml5ParserEnabled' => true,
                    'isPhpEnabled' => true,
//                        'dpi' => 96,
                ])
//                    ->setPaper('a4', 'landscape');
                ->setPaper($customPaper);

            return $pdf->download('rekap-penerimaan.pdf');
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Tidak dapat mencetak rekap penerimaan!<br> *Silahkan hubungi administrator', 'error' => $e], 422);
        }
    }
}
