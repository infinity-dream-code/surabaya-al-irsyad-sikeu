<?php

namespace App\Http\Controllers\Admin\Keuangan\TagihanSiswa;

use App\Http\Controllers\Controller;
use App\Models\mst_kelas;
use App\Models\mst_tagihan;
use App\Models\mst_thn_aka;
use App\Models\scctbill;
use App\Models\scctbill_detail;
use App\Models\scctcust;
use App\Models\u_akun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CopyTagihanController extends Controller
{
    public string $title = "Keuangan";
    public string $mainTitle = "Tagihan Siswa";
    public string $dataTitle = "Copy Tagihan";

    private ?string $unitScope = null;

    private const MONTH_MAP = [
        'JANUARI' => '01',
        'FEBRUARI' => '02',
        'MARET' => '03',
        'APRIL' => '04',
        'MEI' => '05',
        'JUNI' => '06',
        'JULI' => '07',
        'AGUSTUS' => '08',
        'SEPTEMBER' => '09',
        'OKTOBER' => '10',
        'NOVEMBER' => '11',
        'DESEMBER' => '12',
    ];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (Auth::check()) {
                $this->unitScope = Auth::user()->unit ?? null;
            }
            return $next($request);
        });
    }

    public function index()
    {
        $data['title'] = $this->title;
        $data['mainTitle'] = $this->mainTitle;
        $data['dataTitle'] = $this->dataTitle;
        $data['thn_aka'] = mst_thn_aka::getMstThnAkaAttributes();
        $data['kelas'] = mst_kelas::query()
            ->when($this->unitScope, fn ($q) => $q->where('unit', $this->unitScope))
            ->orderByRaw("CASE WHEN unit LIKE '%SD%' THEN 1 WHEN unit LIKE '%SMP%' THEN 2 WHEN unit LIKE '%SMA%' THEN 3 ELSE 4 END")
            ->orderByRaw("CASE WHEN jenjang REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, jenjang")
            ->orderByRaw("CASE WHEN kelas REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, kelas")
            ->get();
        $data['tagihan'] = mst_tagihan::select(['urut', 'tagihan', 'kode'])
            ->orderBy('tagihan')
            ->get();

        return view('admin.keuangan.tagihan_siswa.copy_tagihan.index', $data);
    }

    public function preview(Request $request)
    {
        $validator = $this->validateInput($request);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $tagihanLamaNm = $this->resolveTagihanName($request->tagihan_lama);
        $tagihanBaruNm = $this->resolveTagihanName($request->tagihan_baru);
        $mode = $this->resolveMode($request);

        if ($mode === 'pecah' && !$this->isDuOrPmb($tagihanLamaNm)) {
            return response()->json([
                'message' => 'Mode Pecah Tagihan hanya untuk DU atau PMB. Tagihan Lama saat ini: ' . ($tagihanLamaNm ?: '-'),
            ], 422);
        }

        $newBillac = $this->computeBillac($request->thn_aka, $tagihanBaruNm, $request->input('bulan'), $mode);
        if (!$newBillac) {
            return response()->json([
                'message' => 'Tidak dapat menentukan periode (BILLAC). Pilih "Bulan Periode" secara manual karena nama Tagihan Baru tidak mengandung nama bulan.',
            ], 422);
        }

        $rows = $this->collectBillsWithSiswa($request, $tagihanLamaNm);
        if ($mode === 'pecah') {
            $list = $this->expandPecahPreview($rows, $tagihanBaruNm);
        } else {
            $list = $rows->map(function ($r) {
                return [
                    'nis' => $r->NOCUST,
                    'nama' => $r->NMCUST,
                    'kelas' => trim(($r->DESC02 ?? '') . ' ' . ($r->DESC03 ?? '')),
                    'nama_tagihan' => $r->BILLNM,
                    'item' => '-',
                    'billam' => (int) $r->BILLAM,
                    'bta' => $r->BTA,
                    'paidst' => (int) $r->PAIDST,
                ];
            })->values();
        }

        return response()->json([
            'mode' => $mode,
            'tagihan_lama' => $tagihanLamaNm,
            'tagihan_baru' => $tagihanBaruNm,
            'periode_baru' => $newBillac,
            'total_siswa' => $list->pluck('nis')->unique()->count(),
            'total_tagihan' => $list->count(),
            'total_nominal' => (int) $list->sum('billam'),
            'rows' => $list,
        ]);
    }

    public function copy(Request $request)
    {
        $validator = $this->validateInput($request);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $tagihanLamaNm = $this->resolveTagihanName($request->tagihan_lama);
        $tagihanBaruNm = $this->resolveTagihanName($request->tagihan_baru);
        $mode = $this->resolveMode($request);

        if ($mode === 'pecah' && !$this->isDuOrPmb($tagihanLamaNm)) {
            return response()->json([
                'message' => 'Mode Pecah Tagihan hanya untuk DU atau PMB. Tagihan Lama saat ini: ' . ($tagihanLamaNm ?: '-'),
            ], 422);
        }

        $newBillac = $this->computeBillac($request->thn_aka, $tagihanBaruNm, $request->input('bulan'), $mode);
        if (!$newBillac) {
            return response()->json([
                'message' => 'Tidak dapat menentukan periode (BILLAC). Pilih "Bulan Periode" secara manual karena nama Tagihan Baru tidak mengandung nama bulan.',
            ], 422);
        }

        $bills = $this->collectBills($request, $tagihanLamaNm);
        if ($bills->isEmpty()) {
            return response()->json(['message' => 'Tidak ada tagihan yang cocok untuk disalin.'], 422);
        }

        $copied = 0;
        $skipped = 0;

        try {
            DB::beginTransaction();

            if ($mode === 'pecah') {
                [$copied, $skipped] = $this->executePecah($bills, $tagihanBaruNm, $newBillac, $request->thn_aka);
            } else {
                [$copied, $skipped] = $this->executeCopy($bills, $tagihanBaruNm, $newBillac, $request->thn_aka);
            }

            DB::commit();
            Cache::increment(Str::slug('data_tagihan') . '_cache_version');

            $label = $mode === 'pecah' ? 'Pecah tagihan' : 'Copy tagihan';
            return response()->json([
                'message' => "{$label} selesai. Berhasil: {$copied}" . ($skipped > 0 ? ", dilewati (sudah ada): {$skipped}" : '') . '.',
                'mode' => $mode,
                'copied' => $copied,
                'skipped' => $skipped,
                'periode_baru' => $newBillac,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'message' => $mode === 'pecah' ? 'Gagal pecah tagihan!' : 'Gagal copy tagihan!',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    private function executeCopy($bills, string $tagihanBaruNm, string $newBillac, string $thnAka): array
    {
        [$billYear, $billMonth] = $this->splitBillac($newBillac);
        $copied = 0;
        $skipped = 0;

        foreach ($bills as $oldBill) {
            $exists = scctbill::where('CUSTID', $oldBill->CUSTID)
                ->where('BILLNM', $tagihanBaruNm)
                ->where('BILLAC', $newBillac)
                ->exists();
            if ($exists) {
                $skipped++;
                continue;
            }

            $newBillCd = $this->makeBillCd($oldBill->CUSTID, $billYear, $billMonth);
            $newUrut = $this->nextUrutan($oldBill->CUSTID);

            scctbill::create([
                'CUSTID' => $oldBill->CUSTID,
                'BILLCD' => $newBillCd,
                'BILLAC' => $newBillac,
                'BILLNM' => $tagihanBaruNm,
                'BILLAM' => $oldBill->BILLAM,
                'FLPART' => $oldBill->FLPART,
                'PAIDST' => 0,
                'PAIDDT' => null,
                'NOREFF' => null,
                'FSTSBolehBayar' => 1,
                'FUrutan' => $newUrut,
                'FTGLTagihan' => now(),
                'FIDBANK' => null,
                'BTA' => $thnAka,
            ]);

            $details = scctbill_detail::where('CUSTID', $oldBill->CUSTID)
                ->where('BILLCD', $oldBill->BILLCD)
                ->get();

            foreach ($details as $detail) {
                scctbill_detail::create([
                    'KodePost' => $detail->KodePost,
                    'BILLAM' => $detail->BILLAM,
                    'CUSTID' => $oldBill->CUSTID,
                    'tahun' => $billYear,
                    'periode' => $billMonth ?: '00',
                    'BILLCD' => $newBillCd,
                ]);
            }

            $copied++;
        }

        return [$copied, $skipped];
    }

    private function executePecah($bills, string $tagihanBaruNm, string $newBillac, string $thnAka): array
    {
        [$billYear, $billMonth] = $this->splitBillac($newBillac);
        $copied = 0;
        $skipped = 0;
        $akunMap = u_akun::query()->pluck('NamaAkun', 'KodeAkun');

        foreach ($bills as $oldBill) {
            $details = scctbill_detail::where('CUSTID', $oldBill->CUSTID)
                ->where('BILLCD', $oldBill->BILLCD)
                ->get();

            if ($details->isEmpty()) {
                $skipped++;
                continue;
            }

            foreach ($details as $detail) {
                $itemName = trim((string) ($akunMap[$detail->KodePost] ?? ''));
                if ($itemName === '') {
                    $itemName = (string) $detail->KodePost;
                }
                $newBillNm = $this->composePecahBillNm($tagihanBaruNm, $itemName);
                $nominal = (int) $detail->BILLAM;

                $exists = scctbill::where('CUSTID', $oldBill->CUSTID)
                    ->where('BILLNM', $newBillNm)
                    ->where('BILLAC', $newBillac)
                    ->where('BILLAM', $nominal)
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $newBillCd = $this->makeBillCd($oldBill->CUSTID, $billYear, $billMonth);
                $newUrut = $this->nextUrutan($oldBill->CUSTID);

                scctbill::create([
                    'CUSTID' => $oldBill->CUSTID,
                    'BILLCD' => $newBillCd,
                    'BILLAC' => $newBillac,
                    'BILLNM' => $newBillNm,
                    'BILLAM' => $nominal,
                    'FLPART' => $oldBill->FLPART,
                    'PAIDST' => 0,
                    'PAIDDT' => null,
                    'NOREFF' => null,
                    'FSTSBolehBayar' => 1,
                    'FUrutan' => $newUrut,
                    'FTGLTagihan' => now(),
                    'FIDBANK' => null,
                    'BTA' => $thnAka,
                ]);

                scctbill_detail::create([
                    'KodePost' => $detail->KodePost,
                    'BILLAM' => $nominal,
                    'CUSTID' => $oldBill->CUSTID,
                    'tahun' => $billYear,
                    'periode' => $billMonth ?: '00',
                    'BILLCD' => $newBillCd,
                ]);

                $copied++;
            }
        }

        return [$copied, $skipped];
    }

    private function expandPecahPreview($rows, string $tagihanBaruNm)
    {
        $akunMap = u_akun::query()->pluck('NamaAkun', 'KodeAkun');
        $list = collect();

        foreach ($rows as $r) {
            $details = scctbill_detail::where('CUSTID', $r->CUSTID)
                ->where('BILLCD', $r->BILLCD)
                ->get();

            if ($details->isEmpty()) {
                $list->push([
                    'nis' => $r->NOCUST,
                    'nama' => $r->NMCUST,
                    'kelas' => trim(($r->DESC02 ?? '') . ' ' . ($r->DESC03 ?? '')),
                    'nama_tagihan' => $tagihanBaruNm,
                    'item' => '(tanpa detail)',
                    'billam' => (int) $r->BILLAM,
                    'bta' => $r->BTA,
                    'paidst' => (int) $r->PAIDST,
                ]);
                continue;
            }

            foreach ($details as $detail) {
                $itemName = trim((string) ($akunMap[$detail->KodePost] ?? ''));
                if ($itemName === '') {
                    $itemName = (string) $detail->KodePost;
                }
                $list->push([
                    'nis' => $r->NOCUST,
                    'nama' => $r->NMCUST,
                    'kelas' => trim(($r->DESC02 ?? '') . ' ' . ($r->DESC03 ?? '')),
                    'nama_tagihan' => $this->composePecahBillNm($tagihanBaruNm, $itemName),
                    'item' => $itemName,
                    'billam' => (int) $detail->BILLAM,
                    'bta' => $r->BTA,
                    'paidst' => (int) $r->PAIDST,
                ]);
            }
        }

        return $list->values();
    }

    private function composePecahBillNm(string $base, string $itemName): string
    {
        $base = trim($base);
        $itemName = trim($itemName);
        if ($itemName === '' || strcasecmp($base, $itemName) === 0) {
            return $base;
        }
        if (str_contains(mb_strtoupper($base), mb_strtoupper($itemName))) {
            return $base;
        }

        return $base . ' - ' . $itemName;
    }

    private function resolveMode(Request $request): string
    {
        $mode = strtolower(trim((string) $request->input('mode', 'copy')));
        return $mode === 'pecah' ? 'pecah' : 'copy';
    }

    private function isDuOrPmb(?string $nama): bool
    {
        $n = mb_strtoupper(trim((string) $nama));
        if ($n === '') {
            return false;
        }

        // DU = Daftar Ulang (mis. "DU", "BIAYA DAFTAR ULANG")
        if (str_contains($n, 'DAFTAR ULANG') || str_contains($n, 'DAFTARULANG')) {
            return true;
        }

        // PMB = Penerimaan Murid Baru
        if (str_contains($n, 'PENERIMAAN MURID') || str_contains($n, 'PMB')) {
            return true;
        }

        return (bool) preg_match('/(^|[^A-Z0-9])DU([^A-Z0-9]|$)/u', $n);
    }

    private function nextUrutan($custId): int
    {
        return ((int) scctbill::where('CUSTID', $custId)->max('FUrutan')) + 1;
    }

    private function makeBillCd($custId, string $billYear, string $billMonth): string
    {
        $newUrut = $this->nextUrutan($custId);
        $monthPart = $billMonth !== '' ? $billMonth : '00';
        $newBillCd = "{$billYear}/{$monthPart}-{$newUrut}";
        $suffix = 0;
        while (scctbill::where('CUSTID', $custId)->where('BILLCD', $newBillCd)->exists()) {
            $suffix++;
            $newBillCd = "{$billYear}/{$monthPart}-{$newUrut}-{$suffix}";
        }

        return $newBillCd;
    }

    private function splitBillac(string $billac): array
    {
        $digits = preg_replace('/\D/', '', $billac);
        $year = substr($digits, 0, 4);
        $month = strlen($digits) >= 6 ? substr($digits, 4, 2) : '';

        return [$year, $month];
    }

    private function validateInput(Request $request)
    {
        return Validator::make($request->all(), [
            'thn_aka' => ['required', 'string'],
            'kelas' => ['required'],
            'tagihan_lama' => ['required'],
            'tagihan_baru' => ['required'],
            'jenis' => ['required', 'in:belum,sudah,semua'],
            'mode' => ['nullable', 'in:copy,pecah'],
            'nis' => ['nullable', 'string'],
            'bta_filter' => ['nullable', 'string'],
            'bulan' => ['nullable', 'string'],
        ], [
            'required' => ':attribute wajib diisi.',
            'in' => ':attribute tidak valid.',
        ], [
            'thn_aka' => 'Tahun Pelajaran',
            'kelas' => 'Kelas',
            'tagihan_lama' => 'Tagihan Lama',
            'tagihan_baru' => 'Tagihan Baru',
            'jenis' => 'Jenis Tagihan',
            'mode' => 'Mode',
            'nis' => 'NIS',
            'bta_filter' => 'Filter BTA',
            'bulan' => 'Bulan Periode',
        ]);
    }

    private function resolveTagihanName($idOrName): ?string
    {
        if (blank($idOrName)) {
            return null;
        }
        $row = mst_tagihan::query()
            ->where('urut', $idOrName)
            ->orWhere('tagihan', $idOrName)
            ->first();

        return $row?->tagihan;
    }

    private function computeBillac(string $thnAka, ?string $namaTagihan, ?string $bulanOverride = null, string $mode = 'copy'): ?string
    {
        $bulanNum = null;

        if (!blank($bulanOverride) && $bulanOverride !== '__none__') {
            $b = str_pad((string) $bulanOverride, 2, '0', STR_PAD_LEFT);
            if (preg_match('/^(0[1-9]|1[0-2])$/', $b)) {
                $bulanNum = $b;
            }
        }

        if (!$bulanNum && $namaTagihan) {
            $upper = strtoupper($namaTagihan);
            foreach (self::MONTH_MAP as $name => $num) {
                if (str_contains($upper, $name)) {
                    $bulanNum = $num;
                    break;
                }
            }
        }

        $clean = str_replace([' ', '-'], '/', trim($thnAka));
        $parts = explode('/', $clean);
        if (count($parts) !== 2) {
            return null;
        }
        $firstYear = (int) $parts[0];
        $secondYear = (int) $parts[1];
        if ($firstYear <= 0 || $secondYear <= 0) {
            return null;
        }

        // DU/PMB tanpa bulan: periode cukup tahun (mis. 2027)
        if (!$bulanNum && ($mode === 'pecah' || $this->isDuOrPmb($namaTagihan))) {
            return (string) $firstYear;
        }

        if (!$bulanNum) {
            return now()->format('Ym');
        }

        $useYear = ((int) $bulanNum >= 7) ? $firstYear : $secondYear;

        return $useYear . $bulanNum;
    }

    private function collectBills(Request $request, ?string $tagihanLamaNm)
    {
        if (!$tagihanLamaNm) {
            return collect([]);
        }

        $custQuery = scctcust::query()
            ->where('CODE03', $request->kelas);

        if (!blank($request->nis)) {
            $nis = trim((string) $request->nis);
            $custQuery->where(function ($q) use ($nis) {
                $q->where('NOCUST', 'like', "%{$nis}%")
                    ->orWhere('NUM2ND', 'like', "%{$nis}%");
            });
        }
        if ($this->unitScope) {
            $custQuery->where('CODE02', $this->unitScope);
        }

        $custIds = $custQuery->pluck('CUSTID');
        if ($custIds->isEmpty()) {
            return collect([]);
        }

        $billQuery = scctbill::whereIn('CUSTID', $custIds)
            ->where('BILLNM', $tagihanLamaNm);

        if (!blank($request->bta_filter)) {
            $billQuery->where('BTA', trim((string) $request->bta_filter));
        }

        if ($request->jenis === 'belum') {
            $billQuery->where('PAIDST', 0);
        } elseif ($request->jenis === 'sudah') {
            $billQuery->where('PAIDST', 1);
        }

        return $billQuery->get();
    }

    private function collectBillsWithSiswa(Request $request, ?string $tagihanLamaNm)
    {
        if (!$tagihanLamaNm) {
            return collect([]);
        }

        $query = scctbill::query()
            ->join('scctcust', 'scctcust.CUSTID', '=', 'scctbill.CUSTID')
            ->where('scctbill.BILLNM', $tagihanLamaNm)
            ->where('scctcust.CODE03', $request->kelas);

        if (!blank($request->bta_filter)) {
            $query->where('scctbill.BTA', trim((string) $request->bta_filter));
        }

        if (!blank($request->nis)) {
            $nis = trim((string) $request->nis);
            $query->where(function ($q) use ($nis) {
                $q->where('scctcust.NOCUST', 'like', "%{$nis}%")
                    ->orWhere('scctcust.NUM2ND', 'like', "%{$nis}%");
            });
        }
        if ($this->unitScope) {
            $query->where('scctcust.CODE02', $this->unitScope);
        }
        if ($request->jenis === 'belum') {
            $query->where('scctbill.PAIDST', 0);
        } elseif ($request->jenis === 'sudah') {
            $query->where('scctbill.PAIDST', 1);
        }

        return $query
            ->select([
                'scctbill.AA',
                'scctbill.CUSTID',
                'scctbill.BILLCD',
                'scctbill.BILLAC',
                'scctbill.BILLNM',
                'scctbill.BILLAM',
                'scctbill.BTA',
                'scctbill.PAIDST',
                'scctcust.NOCUST',
                'scctcust.NMCUST',
                'scctcust.NUM2ND',
                'scctcust.DESC02',
                'scctcust.DESC03',
            ])
            ->orderBy('scctcust.NMCUST')
            ->get();
    }
}
