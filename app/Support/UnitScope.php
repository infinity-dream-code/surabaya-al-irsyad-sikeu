<?php

namespace App\Support;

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
     * Filter siswa/tagihan by unit login (fid = scctcust.CODE01).
     */
    public static function applyCustScope($query, string $table = 'scctcust'): void
    {
        $unit = self::schoolCode();
        if ($unit === null) {
            return;
        }

        $query->where(function ($q) use ($table, $unit) {
            $q->whereRaw('TRIM(CAST(' . $table . '.CODE01 AS CHAR)) = ?', [$unit])
                ->orWhereRaw('UPPER(TRIM(' . $table . '.DESC01)) = UPPER(?)', [$unit]);
        });
    }

    /**
     * mst_sekolah hanya punya CODE01 + DESC01 (tidak ada CODE02).
     *
     * @return list<string>
     */
    public static function schoolCodes(): array
    {
        $unit = self::schoolCode();
        if ($unit === null) {
            return [];
        }

        return mst_sekolah::query()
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
    }

    public static function applyKelasScope($query): void
    {
        $codes = self::schoolCodes();
        if (empty($codes)) {
            $unit = self::schoolCode();
            if ($unit === null) {
                return;
            }
            $query->where(function ($q) use ($unit) {
                $q->where('kelompok', $unit)->orWhere('unit', $unit);
            });

            return;
        }

        $query->where(function ($q) use ($codes) {
            $q->whereIn('kelompok', $codes)->orWhereIn('unit', $codes);
        });
    }
}
