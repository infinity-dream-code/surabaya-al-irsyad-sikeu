<?php

namespace App\Http\Controllers\Admin\Keuangan;

use App\Http\Controllers\Controller;
use App\Models\mst_kelas;
use App\Models\mst_tagihan;
use App\Models\mst_thn_aka;
use App\Models\scctbill;
use App\Models\scctbill_detail;
use App\Models\scctcust;
use App\Models\ValidationMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class HapusTagihanController extends Controller
{
    public function __construct()
    {
        $this->title = 'Hapus Tagihan Siswa';
        $this->datasUrl = route('admin.keuangan.hapus-tagihan.get-data');
        $this->columnsUrl = route('admin.keuangan.hapus-tagihan.get-column');
    }

    public function index()
    {
        $data['title'] = $this->title;
        $data['columnsUrl'] = $this->columnsUrl;
        $data['datasUrl'] = $this->datasUrl;
        $data['post'] = mst_tagihan::select(['tagihan'])->get();
        $data['thn_aka'] = mst_thn_aka::select(['thn_aka'])->where('thn_aka', '!=', null)->get();
        $data['kelas'] = mst_kelas::get();

        return view('admin.keuangan.hapus_tagihan', $data);
    }

    public function getColumn()
    {
        return [
            ['data' => 'AA', 'name' => 'no', 'columnType' => 'row', 'duplicate' => false],
            ['data' => 'nocust', 'name' => 'NIS', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'nmcust', 'name' => 'NAMA', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'CODE02', 'name' => 'Unit', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'DESC02', 'name' => 'Kelas', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'BILLNM', 'name' => 'Nama Tagihan', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'nominal', 'name' => 'Nominal', 'searchable' => false, 'orderable' => true, 'columnType' => 'currency', 'className' => 'text-end', 'duplicate' => false],
            ['data' => 'BTA', 'name' => 'Tahun AKA', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
        ];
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
        $columnName = 'scctbill.FUrutan';
        $columnSortOrder = 'asc';

        $order = $request->get('order', []);
        $columns = $request->get('columns', []);
        if (!empty($order) && is_array($columns)) {
            $columnIndex = (int) ($order[0]['column'] ?? 0);
            $requested = $columns[$columnIndex]['data'] ?? null;
            $sortable = [
                'nocust' => 'scctcust.NOCUST',
                'nmcust' => 'scctcust.NMCUST',
                'CODE02' => 'scctcust.CODE02',
                'DESC02' => 'scctcust.DESC02',
                'BILLNM' => 'scctbill.BILLNM',
                'nominal' => 'scctbill.BILLAM',
                'BTA' => 'scctbill.BTA',
                'AA' => 'scctbill.AA',
            ];
            if ($requested && isset($sortable[$requested])) {
                $columnName = $sortable[$requested];
                $columnSortOrder = strtolower((string) ($order[0]['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
            }
        }

        $filters = [];
        $filterQuery = null;

        $filter = $request->input('filter');
        if (is_array($filter)) {
            foreach ($filter as $key => $val) {
                if (is_array($val)) {
                    $val = array_values(array_filter($val, fn ($v) => $v !== null && $v !== '' && strtolower((string) $v) !== 'all'));
                    if (empty($val)) {
                        continue;
                    }
                } else {
                    if ($val === null || $val === '' || strtolower((string) $val) === 'all') {
                        continue;
                    }
                }

                $colName = match ($key) {
                    'tanggal-pembuatan' => 'scctbill.FTGLTagihan',
                    'tahun_akademik' => 'scctbill.BTA',
                    'post' => 'scctbill.BILLNM',
                    'kelas' => 'scctcust.DESC02',
                    'siswa' => 'scctcust.NMCUST',
                    'angkatan' => 'scctcust.DESC04',
                    default => null
                };

                if ($key === 'tanggal-pembuatan' && is_string($val)) {
                    if (preg_match('/^\d{2}-\d{2}-\d{4} [-\/~] \d{2}-\d{2}-\d{4}$/', $val)) {
                        $val = preg_replace('/[-\/~]/', '-', $val);
                        [$startDate, $endDate] = explode(' - ', $val);
                        $startDate = Carbon::createFromFormat('d-m-Y', $startDate)->startOfDay();
                        $endDate = Carbon::createFromFormat('d-m-Y', $endDate)->endOfDay();
                        if ($startDate && $endDate && $colName) {
                            $filters[] = [$colName, $startDate, $endDate, 'whereBetween'];
                        }
                    }
                } elseif ($key === 'siswa') {
                    $raw = is_array($val) ? (string) ($val[0] ?? '') : (string) $val;
                    if ($raw === '') {
                        continue;
                    }
                    if (is_numeric($raw)) {
                        $filters[] = ['scctcust.NOCUST', 'like', '%' . $raw . '%'];
                    } else {
                        $filters[] = ['scctcust.NMCUST', 'like', '%' . $raw . '%'];
                    }
                } elseif ($colName) {
                    if (is_array($val)) {
                        $filters[] = [$colName, 'in', $val];
                    } else {
                        $filters[] = [$colName, '=', $val];
                    }
                }
            }

            if (!empty($filters)) {
                $filterQuery = function ($query) use ($filters) {
                    foreach ($filters as $filter) {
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
                };
            }
        }

        $whereAny = [
            'scctcust.NMCUST',
            'scctcust.NOCUST',
        ];

        $detailSum = scctbill_detail::query()
            ->select([
                'CUSTID',
                'BILLCD',
                DB::raw('COALESCE(SUM(BILLAM), 0) AS nominal_detail'),
            ])
            ->groupBy('CUSTID', 'BILLCD');

        $select = array_unique(array_merge($whereAny, [
            'scctbill.AA',
            'scctbill.BILLNM',
            'scctbill.BILLAM',
            'scctbill.BILLCD',
            'scctbill.PAIDST',
            'scctbill.PAIDDT',
            'scctbill.BTA',
            'scctbill.FIDBANK',
            'scctbill.FUrutan',
            'scctcust.CODE02',
            'scctcust.DESC02',
            'scctcust.CUSTID',
            'scctcust.NOCUST',
            'scctcust.NMCUST',
        ]));

        $query = scctbill::leftJoin('scctcust', 'scctcust.CUSTID', 'scctbill.CUSTID')
            ->leftJoinSub($detailSum, 'bill_detail', function ($join) {
                $join->on('bill_detail.CUSTID', '=', 'scctbill.CUSTID')
                    ->on('bill_detail.BILLCD', '=', 'scctbill.BILLCD');
            })
            ->where('scctbill.PAIDST', 0)
            ->where('scctbill.FSTSBolehBayar', 1)
            ->where('scctcust.STCUST', 1)
            ->when($searchValue !== '', function ($query) use ($whereAny, $searchValue) {
                $query->where(function ($q) use ($whereAny, $searchValue) {
                    $sanitizeSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $searchValue);
                    foreach ($whereAny as $column) {
                        $q->orWhere($column, 'like', '%' . $sanitizeSearch . '%');
                    }
                });
            })
            ->where(function ($query) use ($filterQuery) {
                if ($filterQuery) {
                    $filterQuery($query);
                }
            });

        $totalRecords = Cache::remember('total_tagihan_count', 600, function () {
            return scctbill::where('scctbill.FSTSBolehBayar', 1)
                ->where('scctbill.PAIDST', 0)
                ->count();
        });

        $totalRecordswithFilter = (clone $query)->count();

        $records = (clone $query)->orderBy($columnName, $columnSortOrder)
            ->orderBy('scctbill.AA', 'asc')
            ->select($select)
            ->addSelect(DB::raw('COALESCE(NULLIF(bill_detail.nominal_detail, 0), scctbill.BILLAM) AS nominal'))
            ->skip($start)
            ->take($rowperpage)
            ->get()
            ->map(function ($item) {
                $item->delete = true;
                $item->item_id = $item->AA;
                $item->nocust = $item->NOCUST;
                $item->nmcust = $item->NMCUST;
                $item->billam = $item->nominal;
                return $item;
            })->toArray();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $totalRecords ?? 0,
            'recordsFiltered' => $totalRecordswithFilter ?? 0,
            'data' => $records ?? [],
        ]);
    }

    public function destroy($id, Request $request)
    {
        $tagihan = scctbill::where('AA', $id)
            ->where('FSTSBolehBayar', '=', 1)
            ->where('PAIDST', '=', 0)
            ->first();
        if (!$tagihan) return response()->json(['message' => 'Tagihan tidak ditemukan!'], 422);

        $siswa = scctcust::where('CUSTID', $request->input('user_id'))->first();
        if (!$siswa) return response()->json(['message' => 'Siswa tidak ditemukan!'], 422);

        try {
            DB::beginTransaction();
            $tagihan->update([
                'FSTSBolehBayar' => 0
            ]);
            DB::commit();
            return response()->json(['message' => 'Tagihan dihapus!'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Gagal Menghapus Tagihan!'], 422);
        }
    }

    public function bulkDestroy(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'AA' => ['required', 'array'],
            ],
            ValidationMessage::messages(),
            ValidationMessage::attributes()
        );

        if ($validator->fails()) {
            $message = $validator->errors()->first();
            if ($validator->errors()->count() > 1) {
                $message = "{$message} Dan beberapa error lainnya untuk update";
            }

            return response()->json(
                [
                    "message" => $message,
                    "errors" => $validator->errors(),
                ],
                422
            );
        }

        try {
            DB::beginTransaction();
            $tagihan = scctbill::whereIn('AA', $request->AA)->update(['FSTSBolehBayar' => 0]);
            DB::commit();
            return response()->json(['message' => 'Tagihan dihapus!'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Gagal Menghapus Tagihan!'], 422);
        }
    }
}
