<?php

namespace App\Http\Controllers\Admin\MasterData;

use App\Http\Controllers\Controller;
use App\Imports\MasterData\ImportDataSiswa;
use App\Models\mst_kelas;
use App\Models\mst_sekolah;
use App\Models\mst_thn_aka;
use App\Models\scctcust;
use App\Models\ValidationMessage;
use App\Support\UnitScope;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;
use Maatwebsite\Excel\Validators\ValidationException;

class ExportImportDataController extends Controller
{
    public string $title = 'Master Data';
    public string $mainTitle = 'Export Import Data';
    public string $dataTitle = 'Export Import Data';
    public string $cacheKey = 'import_data_siswa';

    public function index()
    {
        $data['title'] = $this->title;
        $data['mainTitle'] = $this->mainTitle;
        $data['dataTitle'] = $this->dataTitle;
        $data['columnsUrl'] = route('admin.master-data.export-import-data.get-column');
        $data['datasUrl'] = route('admin.master-data.export-import-data.get-data');

        $kelasQuery = mst_kelas::query()->select(['id', 'kelas', 'jenjang', 'unit', 'kelompok']);
        UnitScope::applyKelasScope($kelasQuery);
        $data['kelas'] = $kelasQuery
            ->orderByRaw("
                CASE
                    WHEN unit LIKE '%SD%' THEN 1
                    WHEN unit LIKE '%SMP%' THEN 2
                    WHEN unit LIKE '%SMA%' THEN 3
                    ELSE 4
                END
            ")
            ->orderByRaw("CASE WHEN jenjang REGEXP '^[0-9]+$' THEN 0 ELSE 1 END, jenjang")
            ->orderBy('kelas')
            ->get();
        $data['thn_aka'] = mst_thn_aka::orderBy('thn_aka', 'desc')->get();

        return view('admin.master_data.export_import_data.index', $data);
    }

    /**
     * Cek cepat apakah NIS sudah dipakai.
     */
    public function checkNis(Request $request)
    {
        $nis = trim((string) $request->query('nis', ''));
        if ($nis === '' || !ctype_digit($nis)) {
            return response()->json([
                'exists' => false,
                'message' => '',
            ]);
        }

        $siswa = scctcust::query()
            ->select(['NOCUST', 'NMCUST'])
            ->where('NOCUST', $nis)
            ->first();

        if (!$siswa) {
            return response()->json([
                'exists' => false,
                'message' => 'NIS tersedia.',
            ]);
        }

        return response()->json([
            'exists' => true,
            'message' => 'NIS sudah dipakai' . ($siswa->NMCUST ? ' oleh ' . $siswa->NMCUST : '') . '.',
            'nama' => $siswa->NMCUST,
        ]);
    }

    /**
     * Tambah 1 baris siswa ke preview (format sama kolom Excel), sebelum Simpan Data.
     */
    public function storeManual(Request $request)
    {
        $request->validate(
            [
                'nama' => ['required', 'string', 'max:100'],
                'id_kelas' => ['required'],
                'angkatan' => ['required', 'string'],
                'nis' => ['required', 'numeric'],
                'nodaftar' => ['nullable', 'numeric'],
                'gender' => ['nullable', 'string', 'max:20'],
                'alamat' => ['nullable', 'string', 'max:255'],
                'ortu' => ['nullable', 'string', 'max:100'],
            ],
            ValidationMessage::messages(),
            array_merge(ValidationMessage::attributes(), [
                'nama' => 'Nama',
                'id_kelas' => 'Kelas',
                'angkatan' => 'Angkatan',
                'nis' => 'NIS',
                'nodaftar' => 'No Pendaftaran',
                'gender' => 'Jenis Kelamin',
                'alamat' => 'Alamat',
                'ortu' => 'Ortu / Wali',
            ])
        );

        $nis = trim((string) ($request->nis ?? ''));
        $nodaftar = trim((string) ($request->nodaftar ?? ''));

        $kelasQuery = mst_kelas::query()->where('id', $request->id_kelas);
        UnitScope::applyKelasScope($kelasQuery);
        $kelas = $kelasQuery->first();
        if (!$kelas) {
            return response()->json(['message' => 'Kelas tidak ditemukan, silahkan muat ulang halaman.'], 422);
        }

        $sekolah = $this->resolveSekolahFromKelas($kelas);
        if (!$sekolah) {
            return response()->json([
                'message' => sprintf(
                    'Sekolah tidak ditemukan di Master Sekolah (CODE01: %s). Perbaiki mst_kelas.kelompok agar sama dengan mst_sekolah.CODE01.',
                    trim((string) ($kelas->kelompok ?? '')) ?: '-'
                ),
            ], 422);
        }

        $angkatan = trim((string) $request->angkatan);
        if (!mst_thn_aka::where('thn_aka', $angkatan)->exists()) {
            return response()->json([
                'message' => "Angkatan tidak ditemukan ({$angkatan}). Buat dulu di Tahun Akademik.",
                'errors' => ['angkatan' => ["Angkatan tidak ditemukan ({$angkatan})."]],
            ], 422);
        }

        $rowData = [
            'nis' => $nis !== '' ? $nis : null,
            'nodaftar' => $nodaftar !== '' ? $nodaftar : null,
            'nama' => trim((string) $request->nama),
            'unit' => trim((string) ($kelas->unit ?? '')),
            'kelas' => trim((string) ($kelas->jenjang ?? '')),
            'kelompok' => trim((string) ($kelas->kelas ?? '')),
            'angkatan' => $angkatan,
            'gender' => trim((string) ($request->gender ?? '')) ?: null,
            'alamat' => trim((string) ($request->alamat ?? '')) ?: null,
            'ortu' => trim((string) ($request->ortu ?? '')) ?: null,
            'status' => 1,
            'keterangan' => null,
        ];

        $statusKet = null;
        if ($rowData['nis'] && scctcust::where('NOCUST', $rowData['nis'])->exists()) {
            $rowData['status'] = 2;
            $statusKet = "Siswa dengan NIS {$rowData['nis']} sudah ada, data akan diupdate";
        }
        if ($rowData['nodaftar'] && scctcust::where('NUM2ND', $rowData['nodaftar'])->exists()) {
            $rowData['status'] = 2;
            $statusKet = $statusKet
                ? $statusKet . ", Siswa dengan nodaftar {$rowData['nodaftar']} sudah ada, data akan diupdate"
                : "Siswa dengan nodaftar {$rowData['nodaftar']} sudah ada, data akan diupdate";
        }
        $rowData['keterangan'] = $statusKet;

        $cached = Cache::get($this->cacheKey, []);
        if (!is_array($cached)) {
            $cached = [];
        }
        $cached[] = $rowData;
        Cache::put($this->cacheKey, $cached, now()->addMinutes(60));

        return response()->json([
            'message' => 'Siswa ditambahkan ke daftar preview. Klik Simpan Data untuk menyimpan ke database.',
            'data' => $rowData,
        ], 200);
    }

    public function getColumn()
    {
        return [
            ['data' => null, 'name' => 'no', 'className' => 'text-center', 'columnType' => 'row', 'duplicate' => false],
            ['data' => 'nis', 'name' => 'NIS', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'nodaftar', 'name' => 'No Pend', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'name', 'name' => 'NAMA', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'status', 'name' => 'Status', 'searchable' => true, 'orderable' => true, 'columnType' => 'importstatus', 'duplicate' => false],
            ['data' => 'keterangan', 'name' => 'Keterangan', 'searchable' => true, 'orderable' => true, 'duplicate' => false],
            ['data' => 'unit', 'name' => 'Unit', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'kelas', 'name' => 'Kelas', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'kelompok', 'name' => 'Kelompok', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'angkatan', 'name' => 'Angkatan', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'gender', 'name' => 'Jenis Kelamin', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'ortu', 'name' => 'Ortu / Wali', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'alamat', 'name' => 'Alamat', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
            ['data' => 'no_wa', 'name' => 'No WA', 'searchable' => false, 'orderable' => false, 'duplicate' => false],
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
        $cachedData = collect(Cache::get($this->cacheKey, []));

        if ($searchValue !== '') {
            $needle = mb_strtolower($searchValue);
            $cachedData = $cachedData->filter(function ($item) use ($needle) {
                $hay = mb_strtolower(implode(' ', [
                    (string) ($item['nis'] ?? ''),
                    (string) ($item['nodaftar'] ?? ''),
                    (string) ($item['nama'] ?? ''),
                    (string) ($item['keterangan'] ?? ''),
                    (string) ($item['unit'] ?? ''),
                    (string) ($item['kelas'] ?? ''),
                ]));
                return str_contains($hay, $needle);
            })->values();
        }

        $total = $cachedData->count();
        $paginatedData = $cachedData->slice($start, $rowperpage)->values();

        $records = $paginatedData->map(function ($item) {
            return [
                'nis' => $item['nis'] ?? null,
                'nodaftar' => $item['nodaftar'] ?? null,
                'name' => $item['nama'] ?? null,
                'unit' => $item['unit'] ?? null,
                'kelas' => $item['kelas'] ?? null,
                'kelompok' => $item['kelompok'] ?? null,
                'angkatan' => $item['angkatan'] ?? null,
                'gender' => $item['gender'] ?? null,
                'ortu' => $item['ortu'] ?? $item['genus'] ?? null,
                'alamat' => $item['alamat'] ?? null,
                'no_wa' => $item['no_wa'] ?? null,
                'status' => $item['status'] ?? 0,
                'keterangan' => $item['keterangan'] ?? null,
            ];
        })->all();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'data' => $records,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(
            [
                'fileImport' => ['required', 'mimes:xls,xlsx', 'max:1024']
            ],
            ValidationMessage::messages(),
            ValidationMessage::attributes()
        );

        $file = $request->fileImport;

        try {
            $headingsData = (new HeadingRowImport)->toArray($file);
            $requiredColumns = [
                'nama', 'unit', 'kelas', 'kelompok', 'angkatan',
            ];

            $conditionalColumns = ['nis', 'nodaftar'];
            if (empty($headingsData) || !isset($headingsData[0][0])) throw new \Exception ('Tidak dapat membaca judul kolom dari file. Pastikan file memiliki header yang sesuai.');
            $headings = $headingsData[0][0];
            $headings = array_map('strtolower', $headings);
            $missingColumns = [];
            $hasNis = in_array('nis', $headings);
            $hasNodaftar = in_array('nodaftar', $headings);

            if (!$hasNis && !$hasNodaftar) {
                $missingColumns[] = 'NIS / NODAFTAR';
            }
            foreach ($requiredColumns as $column) if (!in_array($column, $headings)) $missingColumns[] = $column;

            if (!empty($missingColumns)) {
                $formattedMissingColumns = strtoupper(str_replace('_', ' ', implode(', ', $missingColumns)));
                $formattedRequiredColumns = strtoupper(str_replace('_', ' ', implode(', ', array_merge($requiredColumns, $conditionalColumns))));
                throw new Exception (
                    "Kolom $formattedMissingColumns tidak ditemukan.<br><hr>
                               pastikan kolom berikut ada dan terisi pada file import yang akan diproses: $formattedRequiredColumns. <br>
                               Catatan: NIS atau NODAFTAR wajib salah satu terisi."
                );
            }

            DB::beginTransaction();
            Excel::import(new ImportDataSiswa(), $file);
            DB::commit();

            $data = Cache::get($this->cacheKey);
            return response()->json(['message' => 'Sukses, data tagihan telah diimport, silahkan periksa kembali', 'data' => $data], 200);
        } catch (ValidationException $e) {
            $errorMessages = $e->errors();
            $errorMessage = $errorMessages['error'][0] ?? 'Terjadi kesalahan saat melakukan import data.';
            return response()->json(['message' => $errorMessage, 'error' => $errorMessages], 422);
        } catch (Exception $e) {
            $error = $e->getMessage();
            return response()->json(['message' => "Gagal!<br> tidak dapat melakukan $this->mainTitle.<hr> $error", 'error' => $error], 422);
        }
    }

    public function validateData(Request $request)
    {
        $request->validate(
            [
                'metode' => ['required', 'in:1,2,3,4']
            ],
            ValidationMessage::messages(),
            ValidationMessage::attributes()
        );

        $data = Cache::get($this->cacheKey);
        if (is_null($data) || (is_array($data) && empty($data))) return response()->json(['message' => 'Tidak ada data yang dapat diproses, silahkan upload file terlebih dahulu'], 422);

        try {
            DB::beginTransaction();
            if ($request->metode == '1' || $request->metode == '2') {
                $data = array_filter(Cache::get('import_data_siswa'), function ($item) use ($request) {
                    $nis = $item['nis'] ?? null;
                    $nodaftar = $item['nodaftar'] ?? null;

                    return !empty($request->metode == '1' ? $nis : $nodaftar);
                });

                foreach ($data as $item) {
                    $item = $this->normalizeImportItem($item);
                    $lookupKey = $request->metode == '1' ? ($item['nis'] ?? '') : ($item['nodaftar'] ?? '');

                    if (strlen($lookupKey) > 10) continue;
                    $existingCust = scctcust::where(function ($query) use ($request, $item) {
                        if ($request->metode == '1') {
                            $query->where('NOCUST', $item['nis']);
                        } else {
                            $query->where('NUM2ND', $item['nodaftar']);
                        }
                    })->first();

                    $thn_aka = mst_thn_aka::where('thn_aka', $item['angkatan'])->first();
                    $kelas = mst_kelas::findForImport($item['unit'], $item['kelas'], $item['kelompok']);
                    $sekolah = $kelas ? $this->resolveSekolahFromKelas($kelas) : null;

                    if (!$thn_aka || !$kelas || !$sekolah) {
                        Log::warning('export_import_data.validateData.missing_reference', [
                            'nis' => $item['nis'] ?? null,
                            'nodaftar' => $item['nodaftar'] ?? null,
                            'angkatan' => $item['angkatan'] ?? null,
                            'unit' => $item['unit'] ?? null,
                            'kelas' => $item['kelas'] ?? null,
                            'kelompok' => $item['kelompok'] ?? null,
                            'kelas_kelompok' => $kelas->kelompok ?? null,
                            'thn_aka_found' => (bool) $thn_aka,
                            'kelas_found' => (bool) $kelas,
                            'sekolah_found' => (bool) $sekolah,
                        ]);

                        $message = 'Silahkan periksa kembali kelas/thn_aka siswa (acuan unit/kelas/kelompok dari Master Kelas).';
                        if ($kelas && !$sekolah) {
                            $message = sprintf(
                                'Sekolah tidak ditemukan di Master Sekolah untuk kelas unit %s (kode kelompok: %s). Pastikan mst_kelas.kelompok = mst_sekolah.CODE01.',
                                $item['unit'] ?? '-',
                                trim((string) ($kelas->kelompok ?? '')) ?: '-'
                            );
                        }

                        return response()->json([
                            'message' => $message,
                            'thn_aka' => $thn_aka,
                            'kelas' => $kelas,
                            'sekolah' => $sekolah,
                        ], 422);
                    }

                    if (!$existingCust) {
                        if ($request->metode == '2') {
                            if (!empty($item['nis'])) {
                                $existingNis = scctcust::where('NOCUST', $item['nis'])->first();
                                if ($existingNis) {
                                    return response()->json(['message' => 'Gagal, siswa dengan NIS :' . $item['nis'] . ' sudah ada!'], 422);
                                }
                            }
                        } else {
                            if (!empty($item['nodaftar'])) {
                                $existingNodaftar = scctcust::where('NUM2ND', $item['nodaftar'])->first();
                                if ($existingNodaftar) {
                                    return response()->json(['message' => 'Gagal, siswa dengan Nomor Pendaftaran :' . $item['nodaftar'] . ' sudah ada!'], 422);
                                }
                            }
                        }

                        scctcust::create($this->buildScctcustPayload($item, $kelas, $thn_aka, $sekolah));
                    } else {
                        $existingCust->update($this->buildScctcustPayload(
                            $item,
                            $kelas,
                            $thn_aka,
                            $sekolah,
                            $request->metode == '2',
                            $existingCust,
                        ));
                    }
                }
            } else if ($request->metode == '3') {
                $data = array_filter(Cache::get('import_data_siswa'), function ($item) {
                    return !empty($item['nis'] ?? null);
                });

                foreach ($data as $item) {
                    $item = $this->normalizeImportItem($item);
                    if (strlen((string) ($item['nis'] ?? '')) > 10) continue;
                    $existingCust = scctcust::where('NOCUST', $item['nis'])->first();
                    $kelas = mst_kelas::findForImport($item['unit'], $item['kelas'], $item['kelompok']);
                    $sekolah = $kelas ? $this->resolveSekolahFromKelas($kelas) : null;

                    if ($existingCust && $kelas && !$sekolah) {
                        return response()->json([
                            'message' => sprintf(
                                'Sekolah tidak ditemukan di Master Sekolah untuk NIS %s (kode kelompok kelas: %s).',
                                $item['nis'],
                                trim((string) ($kelas->kelompok ?? '')) ?: '-'
                            ),
                        ], 422);
                    }

                    if ($existingCust && $kelas && $sekolah) {
                        $existingCust->update([
                            'CODE01' => trim((string) $sekolah->CODE01),
                            'DESC01' => trim((string) ($sekolah->DESC01 ?? '')) ?: config('app.nama_instansi'),
                            'CODE02' => trim((string) ($item['unit'] ?? $kelas->unit ?? '')) ?: (string) $kelas->unit,
                            'DESC02' => $kelas->jenjang,
                            'CODE03' => $kelas->id,
                            'DESC03' => $kelas->kelas,
                        ]);
                    }
                }
            } else if ($request->metode == '4') {
                $data = array_filter(Cache::get('import_data_siswa'), function ($item) {
                    return !empty($item['nodaftar'] ?? null);
                });

                foreach ($data as $item) {
                    $item = $this->normalizeImportItem($item);
                    if (strlen((string) ($item['nodaftar'] ?? '')) > 10) continue;
                    $existingNis = scctcust::where('NOCUST', $item['nodaftar'])->first();
                    if ($existingNis) {
                        return response()->json(['message' => 'Gagal, NIS :' . $item['nodaftar'] . ' sudah ada!'], 422);
                    }
                    $existingCust = scctcust::where('NUM2ND', $item['nodaftar'])->first();
                    if ($existingCust) {
                        $nodaf = $item['nodaftar'];
                        $existingCust->update([
                            'NOCUST' => $nodaf,
//                            'NUM2ND' => null,
                        ]);
                    }
                }
            }
            DB::commit();

            Cache::forget($this->cacheKey);
            return response()->json(['message' => 'Sukses, data siswa telah disimpan, silahkan periksa kembali'], 200);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('export_import_data.validateData.failed', [
                'metode' => $request->metode,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $response = ['message' => 'Gagal, data tidak dapat disimpan'];
            if (config('app.debug')) {
                $response['error'] = $e->getMessage();
            }

            return response()->json($response, 422);
        }
    }

    public function clearData()
    {
        Cache::forget($this->cacheKey);
        return response()->json(['message' => 'Data dibersihkan'], 200);
    }

    private function normalizeImportItem(array $item): array
    {
        $item['nis'] = isset($item['nis']) && $item['nis'] !== '' && $item['nis'] !== null
            ? (string) $item['nis']
            : null;
        $item['nodaftar'] = isset($item['nodaftar']) && $item['nodaftar'] !== '' && $item['nodaftar'] !== null
            ? (string) $item['nodaftar']
            : null;

        return $item;
    }

    /** Nama ortu/wali utama (kolom ortu / genus / ayah di Excel). */
    private function resolveOrtuForDb(array $item): ?string
    {
        $ortu = trim((string) ($item['ortu'] ?? $item['genus'] ?? $item['ayah'] ?? ''));

        return $ortu !== '' ? $ortu : null;
    }

    private function resolveNoWaForDb(array $item): ?string
    {
        $noWa = trim((string) ($item['no_wa'] ?? $item['no wa'] ?? $item['nowa'] ?? ''));

        return $noWa !== '' ? $noWa : null;
    }

    /** Nama ortu kedua — hanya untuk file lama (kolom ibu). */
    private function resolveOrtuSecondForDb(array $item): ?string
    {
        $second = trim((string) ($item['ibu'] ?? ''));

        return $second !== '' ? $second : null;
    }

    /**
     * Ambil sekolah dari mst_kelas.kelompok (= mst_sekolah.CODE01).
     */
    private function resolveSekolahFromKelas(mst_kelas $kelas): ?mst_sekolah
    {
        $code = trim((string) ($kelas->kelompok ?? ''));
        if ($code === '') {
            return null;
        }

        return mst_sekolah::query()
            ->whereRaw('TRIM(CAST(CODE01 AS CHAR)) = ?', [$code])
            ->first();
    }

    private function buildScctcustPayload(
        array $item,
        mst_kelas $kelas,
        mst_thn_aka $thn_aka,
        mst_sekolah $sekolah,
        bool $metodeByNodaftar = false,
        ?scctcust $existingCust = null,
    ): array {
        $unitName = trim((string) ($item['unit'] ?? $kelas->unit ?? ''));
        $schoolCode = trim((string) $sekolah->CODE01);
        $schoolName = trim((string) ($sekolah->DESC01 ?? ''));

        $payload = [
            'NOCUST' => $item['nis'] ?? '-',
            'NMCUST' => $item['nama'],
            'NUM2ND' => $item['nodaftar'] ?? '-',
            'STCUST' => 1,
            'CODE01' => $schoolCode,
            'DESC01' => $schoolName !== '' ? $schoolName : config('app.nama_instansi'),
            'CODE02' => $unitName !== '' ? $unitName : (string) $kelas->unit,
            'DESC02' => $kelas->jenjang,
            'CODE03' => $kelas->id,
            'DESC03' => $kelas->kelas,
            'CODE04' => $item['gender'] ?? null,
            'DESC04' => $thn_aka->thn_aka,
            'DESC05' => $item['alamat'] ?? null,
            'GENUS' => $this->resolveOrtuForDb($item),
            'NO_WA' => $this->resolveNoWaForDb($item),
            'LastUpdate' => Carbon::now(),
        ];

        if ($existingCust) {
            $payload['NOCUST'] = $metodeByNodaftar ? ($item['nis'] ?? $existingCust->NOCUST) : $existingCust->NOCUST;
            $payload['NUM2ND'] = $metodeByNodaftar
                ? $existingCust->NUM2ND
                : ($item['nodaftar'] ?? $existingCust->NUM2ND ?? '-');
            if (blank($payload['NO_WA'])) {
                $payload['NO_WA'] = $existingCust->NO_WA;
            }

            return $payload;
        }

        $payload['CUSTID'] = scctcust::nextCustId();

        return $payload;
    }
}
