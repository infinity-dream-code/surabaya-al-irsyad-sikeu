<?php

namespace App\Support;

use App\Models\mst_kelas;
use App\Models\mst_sekolah;
use Illuminate\Support\Facades\Auth;

class UnitScope
{
    public static function schoolCode(): ?string
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }

        $code = trim((string) ($user->school_code ?? $user->sekolah ?? $user->unit ?? ''));

        return $code !== '' ? $code : null;
    }

    public static function isScoped(): bool
    {
        return self::schoolCode() !== null;
    }

    /**
     * @return list<string>
     */
    public static function schoolCodes(): array
    {
        $unit = self::schoolCode();
        if ($unit === null) {
            return [];
        }

        $codes = mst_sekolah::query()
            ->where(function ($q) use ($unit) {
                $q->whereRaw('TRIM(CAST(CODE01 AS CHAR)) = ?', [$unit])
                    ->orWhereRaw('UPPER(TRIM(DESC01)) = UPPER(?)', [$unit]);
            })
            ->pluck('CODE01')
            ->map(fn ($code) => trim((string) $code))
            ->filter(fn ($code) => $code !== '')
            ->unique()
            ->values()
            ->all();

        if (empty($codes)) {
            $codes = [$unit];
        }

        return $codes;
    }

    /**
     * Filter siswa by unit login:
     * 1) scctcust.CODE01 = cyber_key.fid / mst_sekolah.CODE01
     * 2) fallback legacy: siswa di kelas yang kelompok-nya = CODE01
     */
    public static function applyCustScope($query, string $table = 'scctcust'): void
    {
        $codes = self::schoolCodes();
        if (empty($codes)) {
            return;
        }

        $kelasIds = mst_kelas::query()
            ->where(function ($q) use ($codes) {
                foreach ($codes as $code) {
                    $q->orWhereRaw('TRIM(CAST(kelompok AS CHAR)) = ?', [$code]);
                }
            })
            ->pluck('id')
            ->map(fn ($id) => trim((string) $id))
            ->filter(fn ($id) => $id !== '')
            ->unique()
            ->values()
            ->all();

        $query->where(function ($q) use ($table, $codes, $kelasIds) {
            $q->where(function ($inner) use ($table, $codes) {
                foreach ($codes as $code) {
                    $inner->orWhereRaw('TRIM(CAST(' . $table . '.CODE01 AS CHAR)) = ?', [$code]);
                }
            });

            if (!empty($kelasIds)) {
                $q->orWhereIn($table . '.CODE03', $kelasIds);
            }
        });
    }

    public static function applyKelasScope($query): void
    {
        $codes = self::schoolCodes();
        if (empty($codes)) {
            return;
        }

        // mst_kelas.kelompok = mst_sekolah.CODE01
        $query->where(function ($q) use ($codes) {
            foreach ($codes as $code) {
                $q->orWhereRaw('TRIM(CAST(kelompok AS CHAR)) = ?', [$code]);
            }
        });
    }
}
