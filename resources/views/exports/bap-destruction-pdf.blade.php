<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Berita Acara Pemusnahan Obat - {{ $loss->bap_number ?: 'BAP-' . $loss->id }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 15mm 16mm 16mm 16mm;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 10.5pt;
            line-height: 1.5;
            color: #000000;
            margin: 0;
            padding: 0;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-logo-left {
            width: 75px;
            vertical-align: middle;
            text-align: left;
        }
        .kop-logo-left img {
            max-height: 60px;
            max-width: 75px;
            width: auto;
            height: auto;
        }
        .kop-logo-right {
            width: 80px;
            vertical-align: middle;
            text-align: right;
        }
        .kop-logo-right img {
            max-height: 60px;
            max-width: 80px;
            width: auto;
            height: auto;
        }
        .kop-center {
            vertical-align: middle;
            text-align: center;
            padding: 0 8px;
        }
        .kop-name {
            font-size: 15pt;
            font-weight: bold;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            margin: 0 0 2px 0;
        }
        .kop-tagline {
            font-size: 9.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0 0 2px 0;
        }
        .kop-address {
            font-size: 8.8pt;
            margin: 0 0 2px 0;
        }
        .kop-contact {
            font-size: 8.5pt;
            margin: 0;
            padding-bottom: 6px;
        }
        .kop-divider {
            border-bottom: 3px double #000000;
            margin-bottom: 14px;
        }
        .doc-title {
            text-align: center;
            font-size: 13pt;
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            margin: 0 0 3px 0;
            letter-spacing: 0.4px;
        }
        .doc-number {
            text-align: center;
            font-size: 10pt;
            font-weight: bold;
            margin: 0 0 16px 0;
        }
        .paragraph {
            text-align: justify;
            margin: 0 0 12px 0;
        }
        .detail-table {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0 16px 0;
            font-size: 9.2pt;
        }
        .detail-table th,
        .detail-table td {
            border: 0.8px solid #000000;
            padding: 5px 7px;
            vertical-align: middle;
        }
        .detail-table th {
            background-color: #E2E8F0;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            font-size: 8.2pt;
        }
        .detail-table tfoot td {
            background-color: #F8FAFC;
            font-weight: bold;
        }
        .meta-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 10pt;
        }
        .meta-info td {
            padding: 2px 4px;
            vertical-align: top;
        }
        .meta-label {
            width: 170px;
            font-weight: bold;
        }
        .meta-colon {
            width: 14px;
            text-align: center;
        }
        .signoff-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
            page-break-inside: avoid;
        }
        .signoff-box {
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-size: 10pt;
        }
        .signoff-role {
            font-weight: bold;
            margin-bottom: 58px;
        }
        .signoff-name {
            font-weight: bold;
            text-decoration: underline;
        }
        .footer-note {
            margin-top: 24px;
            font-size: 8.5pt;
            color: #444444;
            border-top: 0.5px solid #999999;
            padding-top: 6px;
        }
    </style>
</head>
<body>
@php
    $createdAt = $loss->created_at
        ? \Carbon\Carbon::parse($loss->created_at)->timezone('Asia/Jakarta')->locale('id')
        : now('Asia/Jakarta')->locale('id');
    $hari = $createdAt->translatedFormat('l');
    $tanggalLengkap = $createdAt->translatedFormat('d F Y');
    $waktuPemusnahan = $createdAt->format('H:i:s') . ' WIB';
    $bapItems = $items ?? collect([$loss]);

    $rawWitness = trim((string) ($loss->witness_name ?? ''));
    $lowerWitness = strtolower($rawWitness);
    if (str_contains($lowerWitness, 'apoteker') || str_contains($lowerWitness, 'ika')) {
        $witnessDisplay = '( Apt. Ika Kantiningtyas,S.Farm,CIPC )';
    } elseif (str_contains($lowerWitness, 'kasir')) {
        $witnessDisplay = 'Kasir Kinanthi';
    } else {
        $witnessDisplay = $rawWitness !== '' ? $rawWitness : '.................................';
    }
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
                <div class="kop-address">Jl. Dieng No.24, Wonosobo Timur, Kec. Wonosobo, Kab. Wonosobo, Jawa Tengah 56311</div>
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

    <div class="doc-title">BERITA ACARA PEMUSNAHAN OBAT / SEDIAAN FARMASI</div>
    <div class="doc-number">Nomor: {{ $loss->bap_number ?: 'BAP-' . str_pad((string) $loss->id, 5, '0', STR_PAD_LEFT) }}</div>

    <p class="paragraph">
        Berdasarkan ketentuan Peraturan Menteri Kesehatan Republik Indonesia Nomor 73 Tahun 2016 tentang Standar Pelayanan Kefarmasian di Apotek, pada hari ini <strong>{{ $hari }}</strong> tanggal <strong>{{ $tanggalLengkap }}</strong> pukul <strong>{{ $waktuPemusnahan }}</strong> bertempat di <strong>Apotek Kinanthi</strong>, telah dilaksanakan pemusnahan sediaan farmasi / bahan baku / produk racikan yang sudah kedaluwarsa (ED/BUD) atau tidak memenuhi syarat mutu sebanyak <strong>{{ $bapItems->count() }} item</strong> sebagai berikut:
    </p>

    <table class="meta-info">
        <tr>
            <td class="meta-label">Petugas Pelaksana</td>
            <td class="meta-colon">:</td>
            <td>{{ $loss->user?->name ?? 'Petugas Apotek Kinanthi' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Saksi Pemusnahan</td>
            <td class="meta-colon">:</td>
            <td>{{ $witnessDisplay }}</td>
        </tr>
        <tr>
            <td class="meta-label">Metode Pemusnahan</td>
            <td class="meta-colon">:</td>
            <td>{{ $loss->destruction_method ?: '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Alasan Pemusnahan</td>
            <td class="meta-colon">:</td>
            <td>{{ $loss->reason ?: '-' }}</td>
        </tr>
        @if($loss->notes)
        <tr>
            <td class="meta-label">Catatan Tambahan</td>
            <td class="meta-colon">:</td>
            <td>{{ $loss->notes }}</td>
        </tr>
        @endif
    </table>

    <table class="detail-table">
        <thead>
            <tr>
                <th style="width: 30px;">No</th>
                <th>Nama Obat / Bahan</th>
                <th style="width: 75px;">Kode</th>
                <th style="width: 90px;">Golongan</th>
                <th style="width: 90px;">No. Batch</th>
                <th style="width: 72px;">Tgl ED/BUD</th>
                <th style="width: 85px;">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @foreach($bapItems as $idx => $bItem)
                @php
                    $itemName = $bItem->medicine?->nama_obat ?? $bItem->rawMaterial?->nama_bahan ?? $bItem->compoundedProduct?->nama_produk ?? '-';
                    $itemCode = $bItem->medicine?->kode_obat ?: ($bItem->medicine?->kfa_code ?: ($bItem->medicine?->barcode ?: ($bItem->rawMaterial?->kode_bahan ?: ($bItem->compoundedProduct ? 'RACIKAN' : 'OBAT'))));
                    $classification = strtoupper(str_replace('_', ' ', $bItem->medicine?->classification ?? $bItem->rawMaterial?->golongan_bahan ?? ($bItem->compoundedProduct ? 'Racikan' : 'Umum')));
                    $unitLabel = $bItem->unit ?: ($bItem->medicine?->satuan_stok ?? $bItem->rawMaterial?->satuan_dasar_penggunaan ?? $bItem->compoundedProduct?->satuan ?? 'Unit');
                    $edFormatted = $bItem->expired_date ? \Carbon\Carbon::parse($bItem->expired_date)->format('d/m/Y') : '-';
                    $qtyFmt = rtrim(rtrim(number_format((float) $bItem->qty_lost, 2, ',', '.'), '0'), ',');
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td><strong>{{ $itemName }}</strong></td>
                    <td style="text-align: center;">{{ $itemCode }}</td>
                    <td style="text-align: center;">{{ $classification }}</td>
                    <td style="text-align: center;">{{ $bItem->batch_no ?: '-' }}</td>
                    <td style="text-align: center;">{{ $edFormatted }}</td>
                    <td style="text-align: center;"><strong>{{ $qtyFmt }} {{ $unitLabel }}</strong></td>
                </tr>
            @endforeach
        </tbody>
        @if($bapItems->count() > 1)
        <tfoot>
            <tr>
                <td colspan="7" style="text-align: right;">Total Item Dimusnahkan: {{ $bapItems->count() }} jenis sediaan / batch</td>
            </tr>
        </tfoot>
        @endif
    </table>

    <p class="paragraph">
        Seluruh sediaan farmasi sebagaimana tercantum pada tabel di atas telah dimusnahkan sesuai metode yang berlaku sehingga tidak dapat disalahgunakan ataupun beredar kembali ke masyarakat. Demikian Berita Acara Pemusnahan ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya sebagai dokumen pertanggungjawaban audit kefarmasian.
    </p>

    <table class="signoff-table">
        <tr>
            <td class="signoff-box">
                <div>&nbsp;</div>
                <div class="signoff-role">Saksi Pemusnahan,</div>
                <div class="signoff-name">{{ $witnessDisplay }}</div>
            </td>
            <td class="signoff-box">
                <div>Wonosobo, {{ $dateNow }}</div>
                <div class="signoff-role">Petugas Pelaksana / Apoteker,</div>
                <div class="signoff-name">{{ $loss->user?->name ?? 'Apoteker Pengelola Apotek' }}</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Dicetak dari Sistem Informasi Manajemen Apotek Kinanthi pada {{ $printedAt }} &bull; ID Referensi Log: #{{ $loss->id }}
    </div>
</body>
</html>
