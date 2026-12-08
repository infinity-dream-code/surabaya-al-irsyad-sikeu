<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RestrictUnitMenuAccess
{
    /**
     * Path yang boleh diakses user unit (cyber_key.fid terisi).
     *
     * @var list<string>
     */
    private array $allowed = [
        'admin',
        'admin/keep-alive',
        'admin/keuangan/tagihan-siswa/rekap-tagihan',
        'admin/keuangan/tagihan-siswa/rekap-tagihan/*',
        'admin/rekap-data',
        'admin/rekap-data/*',
        'admin/keuangan/kirim-wa',
        'admin/keuangan/kirim-wa/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || !method_exists($user, 'isUnitScoped') || !$user->isUnitScoped()) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        foreach ($this->allowed as $pattern) {
            if (Str::is($pattern, $path)) {
                return $next($request);
            }
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => 'Akses ditolak untuk akun unit.'], 403);
        }

        return redirect()
            ->route('admin.keuangan.tagihan-siswa.rekap-tagihan.index')
            ->with('error', 'Akses ditolak untuk akun unit.');
    }
}
