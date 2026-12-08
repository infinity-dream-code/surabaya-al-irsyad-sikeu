@php
    use Carbon\Carbon;
    $fmt = fn ($n) => number_format((float) $n, 0, ',', '.');
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tunggakan Siswa</title>
    <style>
        * { font-family: DejaVu Sans, Arial, sans-serif; }
        body { font-size: 11px; }
        h2, h3, h4 { margin: 0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        table.meta { width: 100%; margin-bottom: 12px; }
        table.meta td { padding: 2px 0; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td {
            border: 1px solid #000;
            padding: 5px 6px;
            vertical-align: middle;
        }
        table.data th { background: #efefef; }
        .sign { width: 100%; margin-top: 36px; }
        .sign td { width: 50%; text-align: center; vertical-align: top; }
        .sign .space { height: 70px; }
    </style>
</head>
<body>
    <div class="center">
        <h2>TUNGGAKAN SISWA</h2>
    </div>
    <br>
    <table class="meta">
        <tr>
            <td style="width: 18%;">TAHUN PELAJARAN</td>
            <td style="width: 2%;">:</td>
            <td>{{ $tahunAka }}</td>
        </tr>
        <tr>
            <td>{{ $labelPeriode ?? 'SAMPAI TANGGAL' }}</td>
            <td>:</td>
            <td>{{ mb_strtoupper($sampaiTanggal) }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
        <tr>
            <th rowspan="2" style="width: 4%;">No.</th>
            <th rowspan="2" style="width: 14%;">SEKOLAH</th>
            <th rowspan="2" style="width: 10%;">JUMLAH<br>SISWA</th>
            <th rowspan="2" style="width: 12%;">SISWA NUNGGAK<br>SPP</th>
            <th colspan="3">PENERIMAAN</th>
            <th rowspan="2" style="width: 14%;">JUMLAH</th>
        </tr>
        <tr>
            <th style="width: 14%;">S P P</th>
            <th style="width: 14%;">P M B</th>
            <th style="width: 14%;">DAFTAR ULANG</th>
        </tr>
        </thead>
        <tbody>
        @foreach($rows as $i => $row)
            <tr>
                <td class="center">{{ $i + 1 }}</td>
                <td>{{ $row['sekolah'] }}</td>
                <td class="right">{{ $fmt($row['jumlah_siswa']) }}</td>
                <td class="right">{{ $fmt($row['siswa_nunggak_spp']) }}</td>
                <td class="right">{{ $fmt($row['spp']) }}</td>
                <td class="right">{{ $fmt($row['pmb']) }}</td>
                <td class="right">{{ $fmt($row['daftar_ulang']) }}</td>
                <td class="right">{{ $fmt($row['jumlah']) }}</td>
            </tr>
        @endforeach
        <tr class="bold">
            <td colspan="2" class="center">JUMLAH</td>
            <td class="right">{{ $fmt($totals['jumlah_siswa']) }}</td>
            <td class="right">{{ $fmt($totals['siswa_nunggak_spp']) }}</td>
            <td class="right">{{ $fmt($totals['spp']) }}</td>
            <td class="right">{{ $fmt($totals['pmb']) }}</td>
            <td class="right">{{ $fmt($totals['daftar_ulang']) }}</td>
            <td class="right">{{ $fmt($totals['jumlah']) }}</td>
        </tr>
        </tbody>
    </table>

    <table class="sign">
        <tr>
            <td></td>
            <td>{{ ucfirst(strtolower($domisili ?? 'Surabaya')) }}, {{ mb_strtoupper($tanggalSurat) }}</td>
        </tr>
        <tr>
            <td>DIREKTUR</td>
            <td>Kasir</td>
        </tr>
        <tr>
            <td class="space"></td>
            <td class="space"></td>
        </tr>
        <tr>
            <td class="bold">ISA SALEH M.PdI</td>
            <td class="bold">Abdul Aziz</td>
        </tr>
    </table>
</body>
</html>
