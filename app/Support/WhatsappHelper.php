<?php

namespace App\Support;

class WhatsappHelper
{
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

    public static function tagihanTemplates(): array
    {
        $instansi = trim((string) config('app.nama_instansi', config('app.name')));
        if ($instansi === '') {
            $instansi = 'sekolah';
        }

        return [
            "Assalamualaikum Warahmatullahi Wabarakatuh\nKami dari keuangan {$instansi}\nMemberitahukan kepada wali murid atas nama {nama_anak}\nMasih ada kekurangan pembayaran sebesar {jumlah_tagihan}, dengan rincian : {rincian}Mohon untuk segera ditunaikan. Atas perhatiannya kami sampaikan terima kasih.\n\n*_pesan otomatis dari {$instansi}_*\n*_silahkan hubungi bagian keuangan jika ada kesalahan tagihan atau nama siswa_*",
            "Assalamualaikum Warahmatullahi Wabarakatuh\nDengan hormat, kami dari {$instansi} menyampaikan bahwa ananda {nama_anak} masih memiliki tagihan sebesar {jumlah_tagihan} dengan rincian:\n{rincian}Terima kasih atas perhatian dan kerjasamanya. Wassalam.\n\n*_pesan otomatis dari {$instansi}_*\n*_silahkan hubungi bagian keuangan jika ada kesalahan tagihan atau nama siswa_*",
            "Assalamualaikum Wr Wb,\nKami ingin menginformasikan kepada Bapak/Ibu orang tua ananda {nama_anak}, untuk tagihan sebesar {jumlah_tagihan}.\nDengan Rincian :{rincian}\nDemikian pesan dari kami. Wassalam.\n\n*_pesan otomatis dari {$instansi}_*\n*_silahkan hubungi bagian keuangan jika ada kesalahan tagihan atau nama siswa_*",
        ];
    }

    public static function composeTagihanMessage(string $namaAnak, ?string $namaOrtu, string $jumlahTagihan, string $rincian): string
    {
        $template = self::tagihanTemplates()[array_rand(self::tagihanTemplates())];

        return str_replace(
            ['{nama_anak}', '{nama_orang_tua}', '{jumlah_tagihan}', '{rincian}'],
            [$namaAnak, (string) ($namaOrtu ?? ''), $jumlahTagihan, $rincian],
            $template
        );
    }
}
