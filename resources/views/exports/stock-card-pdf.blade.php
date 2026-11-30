<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kartu Stok Obat - {{ $selectedMedicine->nama_obat }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm 12mm 12mm 12mm;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 9pt;
            line-height: 1.4;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        /* ─── KOP SURAT BILATERAL ─── */
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-logo-left {
            width: 80px;
            vertical-align: middle;
            text-align: left;
        }
        .kop-logo-left img {
            max-height: 65px;
            max-width: 80px;
            width: auto;
            height: auto;
        }
        .kop-logo-right {
            width: 85px;
            vertical-align: middle;
            text-align: right;
        }
        .kop-logo-right img {
            max-height: 65px;
            max-width: 85px;
            width: auto;
            height: auto;
        }
        .kop-center {
            vertical-align: middle;
            text-align: center;
            padding: 0 10px;
        }
        .kop-name {
            font-size: 16pt;
            font-weight: bold;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            line-height: 1.2;
            margin: 0 0 2px 0;
        }
        .kop-tagline {
            font-size: 11pt;
            font-weight: bold;
            line-height: 1.2;
            margin: 0 0 2px 0;
            text-transform: uppercase;
        }
        .kop-address {
            font-size: 9.5pt;
            line-height: 1.2;
            margin: 0 0 2px 0;
        }
        .kop-contact {
            font-size: 9pt;
            line-height: 1.2;
            margin: 0;
            padding-bottom: 6px;
        }
        .kop-divider {
            border-bottom: 3px double #000000;
            margin-bottom: 10px;
        }

        /* ─── JUDUL & METADATA DOKUMEN ─── */
        .doc-title {
            text-align: center;
            font-size: 13pt;
            font-weight: bold;
            text-transform: uppercase;
            line-height: 1.3;
            margin: 0 0 2px 0;
            letter-spacing: 0.5px;
        }
        .doc-subtitle {
            text-align: center;
            font-size: 9.5pt;
            font-style: italic;
            margin: 0 0 10px 0;
            color: #333333;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
            line-height: 1.35;
            margin: 0 0 10px 0;
        }
        .meta-left {
            text-align: left;
            vertical-align: top;
            width: 55%;
        }
        .meta-right {
            text-align: right;
            vertical-align: top;
            width: 45%;
        }

        /* ─── TABEL RINGKASAN EKSEKUTIF ─── */
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            border: 0.5px solid #000000;
        }
        .summary-table th {
            border: 0.5px solid #000000;
            background-color: #F1F5F9;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            padding: 5px 6px;
            text-align: center;
        }
        .summary-table td {
            border: 0.5px solid #000000;
            padding: 6px 8px;
            font-size: 9.5pt;
            font-weight: bold;
            text-align: center;
            background-color: #FAFAFA;
        }

        /* ─── TABEL MUTASI UTAMA ─── */
        .mutation-table {
            width: 100%;
            border-collapse: collapse;
            border: 0.5px solid #000000;
            font-size: 8.5pt;
        }
        .mutation-table th {
            border: 0.5px solid #000000;
            background-color: #E2E8F0;
            font-weight: bold;
            text-transform: uppercase;
            padding: 6px 5px;
            text-align: center;
            font-size: 8pt;
        }
        .mutation-table td {
            border: 0.5px solid #000000;
            padding: 4px 6px;
            vertical-align: middle;
        }
        .special-row td {
            background-color: #F1F5F9;
            font-weight: bold;
        }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }
        .qty-in { color: #166534; font-weight: bold; }
        .qty-out { color: #991B1B; font-weight: bold; }

        /* ─── BLOK PENGESAHAN (SIGN-OFF) ─── */
        .signoff-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
            page-break-inside: avoid;
        }
        .signoff-box {
            width: 50%;
            text-align: center;
            font-size: 9.5pt;
        }
        .signoff-role {
            font-weight: bold;
            margin-bottom: 45px;
        }
        .signoff-name {
            font-weight: bold;
            text-decoration: underline;
            font-size: 10pt;
        }
        .footer-note {
            margin-top: 12px;
            font-size: 8pt;
            color: #444444;
        }
    </style>
</head>
<body>
@php
    $fmtQty = fn($val) => rtrim(rtrim(number_format((float) ($val ?? 0), 2, ',', '.'), '0'), ',');
    $classificationLabel = strtoupper(str_replace('_', ' ', $selectedMedicine->classification ?? 'UMUM'));
@endphp

    <table class="kop-table">
        <tr>
            <td class="kop-logo-left">
                @if($logoKinanthi)
                    <img src="{{ $logoKinanthi }}" alt="Logo Apotek Kinanthi">
                @endif
            </td>
            <td class="kop-center">
                <div class="kop-name">APOTEK KINANTHI</div>
                <div class="kop-tagline">PELAYANAN KEFARMASIAN &amp; PENGELOLAAN OBAT RESMI</div>
                <div class="kop-address">Jl. Dieng No.24, Wonosobo Timur, Wonosobo Tim., Kec. Wonosobo, Kabupaten Wonosobo, Jawa Tengah 56311</div>
                <div class="kop-contact">Telp: 081238575662 &bull; Email: apt.kinanthi@gmail.com</div>
            </td>
            <td class="kop-logo-right">
                @if($logoKemenkes)
                    <img src="{{ $logoKemenkes }}" alt="Logo Kemenkes">
                @endif
            </td>
        </tr>
    </table>
    <div class="kop-divider"></div>

    <div class="doc-title">LAPORAN KARTU STOK OBAT</div>
    <div class="doc-subtitle">Rekapitulasi Pergerakan Mutasi Masuk, Keluar, dan Saldo Akhir Persediaan</div>

    <table class="meta-table">
        <tr>
            <td class="meta-left">
                <div><strong>Nama Obat / Item:</strong> {{ $selectedMedicine->nama_obat }} ({{ $selectedMedicine->kode_obat ?: '-' }})</div>
                <div><strong>Golongan / Satuan:</strong> {{ $classificationLabel }} &bull; {{ $summary['satuan'] }}</div>
            </td>
            <td class="meta-right">
                <div><strong>Unit Lokasi:</strong> {{ $locationName }}</div>
                <div><strong>Periode Mutasi:</strong> {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="summary-table">
        <thead>
            <tr>
                <th>Stok Awal</th>
                <th>Total Masuk (+)</th>
                <th>Total Keluar (-)</th>
                <th>Stok Akhir (=)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $fmtQty($summary['stok_awal']) }} {{ $summary['satuan'] }}</td>
                <td class="qty-in">+{{ $fmtQty($summary['total_masuk']) }} {{ $summary['satuan'] }}</td>
                <td class="qty-out">-{{ $fmtQty($summary['total_keluar']) }} {{ $summary['satuan'] }}</td>
                <td>{{ $fmtQty($summary['stok_akhir']) }} {{ $summary['satuan'] }}</td>
            </tr>
        </tbody>
    </table>

    <table class="mutation-table">
        <thead>
            <tr>
                <th style="width: 30px;">No</th>
                <th style="width: 105px;">Tanggal &amp; Waktu</th>
                <th style="width: 120px;">Jenis Transaksi</th>
                <th style="width: 115px;">No. Dokumen</th>
                <th style="width: 65px;">Masuk</th>
                <th style="width: 65px;">Keluar</th>
                <th style="width: 70px;">Saldo</th>
                <th>Keterangan (Batch / ED / Catatan)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $idx => $row)
                <tr class="{{ !empty($row['is_special']) ? 'special-row' : '' }}">
                    <td class="text-center">{{ !empty($row['is_special']) ? '-' : $idx }}</td>
                    <td class="text-center">{{ $row['tanggal'] }}</td>
                    <td class="text-center font-bold">{{ $row['nama_transaksi'] }}</td>
                    <td class="text-center">{{ $row['nomor'] ?: '-' }}</td>
                    <td class="text-center qty-in">{{ $row['masuk'] > 0 ? '+' . $fmtQty($row['masuk']) : '-' }}</td>
                    <td class="text-center qty-out">{{ $row['keluar'] > 0 ? '-' . $fmtQty($row['keluar']) : '-' }}</td>
                    <td class="text-center font-bold">{{ $fmtQty($row['saldo']) }}</td>
                    <td class="text-left">{{ $row['keterangan'] ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="signoff-table">
        <tr>
            <td class="signoff-box">
                <div>Mengetahui,</div>
                <div class="signoff-role">Apoteker Pengelola Apotek (APA),</div>
                <div class="signoff-name">( Apt. Ika Kantiningtyas,S.Farm,CIPC )</div>
            </td>
            <td class="signoff-box">
                <div>Wonosobo, {{ $dateNow }}</div>
                <div class="signoff-role">Petugas Pencetak / Admin Gudang</div>
                <div class="signoff-name">{{ $printedBy }}</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Dicetak oleh: {{ $printedBy }} pada {{ $printedAt }}
    </div>
</body>
</html>
