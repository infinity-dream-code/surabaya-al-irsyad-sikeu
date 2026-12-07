<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class WhatsappHelper
{
    public const TEMPLATE_DISK_PATH = 'wa_templates/notif_wa_tagihan.txt';

    public static function normalizeNumber(?string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $raw);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        return (str_starts_with($digits, '62') && strlen($digits) >= 10) ? $digits : null;
    }

    public static function waMeUrl(?string $phone, string $message): ?string
    {
        $number = self::normalizeNumber($phone);
        if (!$number) {
            return null;
        }

        return 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
    }

    /**
     * Variabel yang bisa diklik di editor redaksi.
     *
     * @return array<int, array{key: string, label: string, contoh: string}>
     */
    public static function tagihanVariables(): array
    {
        return [
            ['key' => '{nama_siswa}', 'label' => 'Nama Siswa', 'contoh' => 'Ahmad Fauzi'],
            ['key' => '{nis}', 'label' => 'NIS', 'contoh' => '550055'],
            ['key' => '{no_va}', 'label' => 'No VA', 'contoh' => '7510790000550055'],
            ['key' => '{no_wa}', 'label' => 'No WA', 'contoh' => '081234567890'],
            ['key' => '{ortu}', 'label' => 'Ortu / Wali', 'contoh' => 'Bapak/Ibu'],
            ['key' => '{unit}', 'label' => 'Unit', 'contoh' => 'SMP'],
            ['key' => '{kelas}', 'label' => 'Kelas', 'contoh' => '7 A'],
            ['key' => '{jumlah_tagihan}', 'label' => 'Jumlah Tagihan', 'contoh' => 'Rp *500.000*'],
            ['key' => '{rincian}', 'label' => 'Rincian Tagihan', 'contoh' => "\n- SPP Mei: Rp *500.000*\n"],
            ['key' => '{instansi}', 'label' => 'Nama Instansi', 'contoh' => 'Al Irsyad Surabaya'],
        ];
    }

    public static function defaultTagihanTemplate(): string
    {
        $instansi = self::instansiName();

        return "Assalamualaikum Warahmatullahi Wabarakatuh\n"
            . "Kami dari keuangan {$instansi}\n"
            . "Memberitahukan kepada wali murid atas nama {nama_siswa}\n"
            . "NIS: {nis}\n"
            . "No VA: {no_va}\n"
            . "Masih ada kekurangan pembayaran sebesar {jumlah_tagihan}, dengan rincian : {rincian}"
            . "Mohon untuk segera ditunaikan. Atas perhatiannya kami sampaikan terima kasih.\n\n"
            . "*_pesan otomatis dari {instansi}_*\n"
            . "*_silahkan hubungi bagian keuangan jika ada kesalahan tagihan atau nama siswa_*";
    }

    public static function getTagihanTemplate(): string
    {
        try {
            if (Storage::disk('local')->exists(self::TEMPLATE_DISK_PATH)) {
                $saved = trim((string) Storage::disk('local')->get(self::TEMPLATE_DISK_PATH));
                if ($saved !== '') {
                    return $saved;
                }
            }
        } catch (\Throwable $e) {
            // fallback default
        }

        return self::defaultTagihanTemplate();
    }

    public static function saveTagihanTemplate(string $template): void
    {
        $template = str_replace("\r\n", "\n", $template);
        Storage::disk('local')->put(self::TEMPLATE_DISK_PATH, $template);
    }

    public static function composeTagihanMessage(array $vars): string
    {
        $template = self::getTagihanTemplate();
        $instansi = self::instansiName();

        $replacements = [
            '{nama_siswa}' => (string) ($vars['nama_siswa'] ?? $vars['nama_anak'] ?? ''),
            '{nama_anak}' => (string) ($vars['nama_siswa'] ?? $vars['nama_anak'] ?? ''),
            '{nis}' => (string) ($vars['nis'] ?? ''),
            '{no_va}' => (string) ($vars['no_va'] ?? ''),
            '{no_wa}' => (string) ($vars['no_wa'] ?? ''),
            '{ortu}' => (string) ($vars['ortu'] ?? $vars['nama_orang_tua'] ?? ''),
            '{nama_orang_tua}' => (string) ($vars['ortu'] ?? $vars['nama_orang_tua'] ?? ''),
            '{unit}' => (string) ($vars['unit'] ?? ''),
            '{kelas}' => (string) ($vars['kelas'] ?? ''),
            '{jumlah_tagihan}' => (string) ($vars['jumlah_tagihan'] ?? ''),
            '{rincian}' => (string) ($vars['rincian'] ?? ''),
            '{instansi}' => (string) ($vars['instansi'] ?? $instansi),
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    private static function instansiName(): string
    {
        $instansi = trim((string) config('app.nama_instansi', config('app.name')));

        return $instansi !== '' ? $instansi : 'sekolah';
    }
}
