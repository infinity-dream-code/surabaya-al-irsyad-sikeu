<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\scctbill;
use App\Support\UnitScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        $monthsDaily = [
            'January' => 'Jan',
            'February' => 'Feb',
            'March' => 'Mar',
            'April' => 'Apr',
            'May' => 'Mei',
            'June' => 'Jun',
            'July' => 'Jul',
            'August' => 'Ags',
            'September' => 'Sep',
            'October' => 'Okt',
            'November' => 'Nov',
            'December' => 'Des'
        ];

        $today = Carbon::now();
        $scoped = UnitScope::isScoped();

        $taighanDibayarQuery = Scctbill::select([
                DB::raw('DATE(scctbill.PAIDDT) as date'),
                DB::raw('COUNT(*) as count')
            ])
            ->when($scoped, fn ($q) => $q->leftJoin('scctcust', 'scctcust.CUSTID', 'scctbill.CUSTID'))
            ->where('scctbill.PAIDDT', '>=', Carbon::now()->subDays(7))
            ->where('scctbill.FSTSBolehBayar', 1);
        UnitScope::applyCustScope($taighanDibayarQuery);
        $taighanDibayar = $taighanDibayarQuery
            ->groupBy(DB::raw('DATE(scctbill.PAIDDT)'))
            ->orderBy('date', 'ASC')
            ->get();

        $hasilTagihanDibayar = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $today->copy()->subDays($i)->format('Y-m-d');
            $hasilTagihanDibayar[$date] = 0;
        }
        foreach ($taighanDibayar as $count) {
            $hasilTagihanDibayar[$count->date] = $count->count;
        }
        $chartTagihanDibayar = collect($hasilTagihanDibayar)->map(function ($count, $date) use ($monthsDaily) {
            return [
                'date' => $this->formatDateIndonesian($date, $monthsDaily),
                'count' => $count
            ];
        })->values();

        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $tahunQuery = Scctbill::query()
            ->when($scoped, fn ($q) => $q->leftJoin('scctcust', 'scctcust.CUSTID', 'scctbill.CUSTID'))
            ->where('scctbill.PAIDST', 1)
            ->where('scctbill.FSTSBolehBayar', 1)
            ->whereNotNull('scctbill.PAIDDT')
            ->selectRaw('YEAR(scctbill.PAIDDT) as tahun')
            ->distinct();
        UnitScope::applyCustScope($tahunQuery);
        $tahunTersedia = $tahunQuery
            ->orderBy('tahun', 'desc')
            ->pluck('tahun')
            ->filter()
            ->map(fn ($tahun) => (int) $tahun)
            ->values()
            ->toArray();

        $tahunDipilih = (int) $request->query('tahun', Carbon::now()->year);
        if (!in_array($tahunDipilih, $tahunTersedia, true)) {
            $tahunDipilih = $tahunTersedia[0] ?? Carbon::now()->year;
        }

        $bulananQuery = Scctbill::select([
                DB::raw('MONTH(scctbill.PAIDDT) as bulan'),
                DB::raw('COUNT(*) as count'),
            ])
            ->when($scoped, fn ($q) => $q->leftJoin('scctcust', 'scctcust.CUSTID', 'scctbill.CUSTID'))
            ->whereYear('scctbill.PAIDDT', $tahunDipilih)
            ->where('scctbill.PAIDST', 1)
            ->where('scctbill.FSTSBolehBayar', 1)
            ->whereNotNull('scctbill.PAIDDT');
        UnitScope::applyCustScope($bulananQuery);
        $tagihanDibayarBulanan = $bulananQuery
            ->groupBy(DB::raw('MONTH(scctbill.PAIDDT)'))
            ->orderBy('bulan', 'ASC')
            ->get()
            ->keyBy('bulan');

        $chartTagihanDibayarBulanan = collect($months)
            ->map(function ($namaBulan, $nomorBulan) use ($tagihanDibayarBulanan) {
                return [
                    'date' => $namaBulan,
                    'count' => (int) ($tagihanDibayarBulanan[$nomorBulan]->count ?? 0),
                ];
            })
            ->values();

        $data['chartTagihanDibayar'] = $chartTagihanDibayar;
        $data['chartTagihanDibayarBulanan'] = $chartTagihanDibayarBulanan;
        $data['tahun_tahun'] = $tahunTersedia;
        $data['tahun_dipilih'] = $tahunDipilih;
        $recentQuery = scctbill::leftJoin('scctcust', 'scctcust.CUSTID', 'scctbill.CUSTID')
            ->select([
                'scctbill.AA',
                'scctbill.BILLNM',
                'scctbill.BILLAM',
                'scctbill.PAIDST',
                'scctbill.PAIDDT',
                'scctbill.BTA',
                'scctbill.FIDBANK',
                'scctbill.FUrutan',
                'scctcust.nmcust as nama',
                'scctcust.nocust',
                'scctcust.CODE02',
                'scctcust.DESC02',
                'scctcust.DESC04',
            ])->where('scctbill.PAIDST', 1)
            ->where('scctbill.FSTSBolehBayar', 1)
            ->where('scctcust.STCUST', 1);
        UnitScope::applyCustScope($recentQuery);
        $data['tagihan_baru_dibayar'] = $recentQuery->orderBy('PAIDDT', 'desc')->take(5)->get();

        $belumQuery = scctbill::query()
            ->when($scoped, fn ($q) => $q->leftJoin('scctcust', 'scctcust.CUSTID', 'scctbill.CUSTID'))
            ->where('scctbill.PAIDST', 0);
        UnitScope::applyCustScope($belumQuery);
        $lunasQuery = scctbill::query()
            ->when($scoped, fn ($q) => $q->leftJoin('scctcust', 'scctcust.CUSTID', 'scctbill.CUSTID'))
            ->where('scctbill.PAIDST', 1);
        UnitScope::applyCustScope($lunasQuery);
        $data['jumlah_tagihan_belum_dibayar'] = $belumQuery->count('scctbill.AA') ?: 0;
        $data['jumlah_tagihan_dibayar'] = $lunasQuery->count('scctbill.AA') ?: 0;

        return view('admin.index', $data);
    }

    function formatDateIndonesian($date, $months)
    {
        $carbonDate = Carbon::parse($date);
        $day = $carbonDate->day;
        $monthName = $carbonDate->format('F');
        $monthIndonesian = $months[$monthName] ?? $monthName;

        return $monthIndonesian . ' ' . $day;
    }
}
