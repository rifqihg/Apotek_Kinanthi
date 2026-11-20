<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Rekapitulasi Pembelian Obat &amp; Faktur Masuk</title>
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
            line-height: 1.45;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        /* ─── KOP SURAT BILATERAL ─── */
        .kop-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 0;
        }
        .kop-logo-left {
            width: 85px;
            vertical-align: middle;
            text-align: left;
        }
        .kop-logo-left img {
            max-height: 70px;
            max-width: 85px;
            width: auto;
            height: auto;
        }
        .kop-logo-right {
            width: 90px;
            vertical-align: middle;
            text-align: right;
        }
        .kop-logo-right img {
            max-height: 68px;
            max-width: 90px;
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
            line-height: 1.25;
            margin: 0 0 2px 0;
        }
        .kop-tagline {
            font-size: 14pt;
            font-weight: bold;
            line-height: 1.25;
            margin: 0 0 3px 0;
        }
        .kop-address {
            font-size: 12pt;
            line-height: 1.25;
            margin: 0 0 2px 0;
        }
        .kop-contact {
            font-size: 12pt;
            line-height: 1.25;
            margin: 0;
            padding-bottom: 8px;
        }
        .kop-divider {
            border-bottom: 3px double #000000;
            margin-top: 0;
            margin-bottom: 14px;
            height: 0;
        }

        /* ─── JUDUL & METADATA DOKUMEN ─── */
        .doc-title {
            text-align: center;
            font-size: 15pt;
            font-weight: bold;
            text-transform: uppercase;
            line-height: 1.4;
            margin: 0 0 12px 0;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5pt;
            line-height: 1.4;
            margin: 0 0 12px 0;
        }
        .meta-left {
            text-align: left;
            vertical-align: bottom;
            margin: 0;
            padding: 0;
        }
        .meta-right {
            text-align: right;
            vertical-align: bottom;
            margin: 0;
            padding: 0;
            color: #000000;
        }

        /* ─── TABEL REKAPITULASI EKSEKUTIF 4 KOLOM ─── */
        .rekap-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            border: 0.5px solid #000000;
        }
        .rekap-table th {
            border: 0.5px solid #000000;
            background-color: #F1F5F9;
            font-size: 8.5pt;
            font-weight: bold;
            text-align: center;
            padding: 4px 6px;
            color: #000000;
            text-transform: uppercase;
        }
        .rekap-table td {
            border: 0.5px solid #000000;
            background-color: #FFFFFF;
            font-size: 10pt;
            font-weight: bold;
            text-align: center;
            padding: 5px 6px;
            color: #000000;
        }

        /* ─── TABEL DATA AUDIT FORMAL ─── */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 12px;
        }
        .data-table th {
            background-color: #E2E8F0;
            color: #000000;
            font-size: 8.5pt;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            padding: 4px 3px;
            border: 0.5px solid #000000;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .data-table td {
            background-color: #FFFFFF;
            color: #000000;
            font-size: 8.5pt;
            padding: 4px 4px;
            border: 0.5px solid #000000;
            vertical-align: middle;
            word-wrap: break-word;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }

        /* ─── BARIS TOTAL KESELURUHAN ─── */
        .total-row td {
            background-color: #F1F5F9 !important;
            font-weight: bold;
            font-size: 8.5pt;
            color: #000000;
            border: 0.5px solid #000000 !important;
            padding: 4px 4px;
            white-space: nowrap;
        }

        /* ─── BLOK PENGESAHAN (SIGN-OFF) ─── */
        .signoff-table {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
            margin-top: 14px;
        }
        .signoff-box {
            width: 280px;
            text-align: center;
            float: right;
        }
        .signoff-date {
            font-size: 10.5pt;
            line-height: 1.4;
            margin: 0;
        }
        .signoff-role {
            font-size: 10.5pt;
            font-weight: bold;
            line-height: 1.4;
            margin: 0;
        }
        .signoff-space {
            height: 60px;
        }
        .signoff-name {
            font-size: 10.5pt;
            font-weight: bold;
            text-decoration: underline;
            line-height: 1.4;
            margin: 0;
        }

        /* ─── PRINT FOOTER ─── */
        .page-footer {
            position: fixed;
            bottom: -6mm;
            left: 0;
            right: 0;
            font-size: 7.5pt;
            color: #64748B;
            text-align: center;
            border-top: 0.5px solid #CBD5E1;
            padding-top: 3px;
        }
    </style>
</head>
<body>
    <div class="page-footer">
        Dokumen Laporan Pembelian Obat Resmi &bull; Sistem Informasi Apotek Kinanthi &bull; Dicetak secara otomatis
    </div>

    <!-- KOP SURAT BILATERAL RESMI -->
    <table class="kop-table">
        <tr>
            <td class="kop-logo-left">
                @if(!empty($logoBase64))
                    <img src="{{ $logoBase64 }}" alt="Logo Apotek Kinanthi">
                @endif
            </td>
            <td class="kop-center">
                <div class="kop-name">APOTEK KINANTHI</div>
                <div class="kop-tagline">PELAYANAN KEFARMASIAN DAN PENGELOLAAN OBAT</div>
                <div class="kop-address">Jl. Dieng No.24, Wonosobo Timur, Wonosobo Tim., Kec. Wonosobo, Kabupaten Wonosobo, Jawa Tengah 56311</div>
                <div class="kop-contact">Telp: 081238575662 | Email: apt.kinanthi@gmail.com</div>
            </td>
            <td class="kop-logo-right">
                @if(!empty($kemenkesLogoBase64))
                    <img src="{{ $kemenkesLogoBase64 }}" alt="Logo Kemenkes RI">
                @endif
            </td>
        </tr>
    </table>
    <div class="kop-divider"></div>

    <!-- JUDUL DOKUMEN & METADATA -->
    <div class="doc-title">LAPORAN REKAPITULASI PEMBELIAN OBAT DARI DISTRIBUTOR (PBF)</div>
    <table class="meta-table">
        <tr>
            <td class="meta-left">
                <strong>Periode:</strong> {{ $startDate }} s/d {{ $endDate }} &bull; <strong>Supplier:</strong> {{ $supplierName }}
            </td>
            <td class="meta-right">
                Dicetak: {{ $printedAt }} &bull; Oleh: {{ $user->name ?? 'Administrator' }}
            </td>
        </tr>
    </table>

    <!-- TABEL REKAPITULASI EKSEKUTIF 4 KOLOM -->
    <table class="rekap-table">
        <thead>
            <tr>
                <th style="width: 25%;">TOTAL FAKTUR MASUK</th>
                <th style="width: 25%;">TOTAL DPP (SEBELUM PPN)</th>
                <th style="width: 25%;">TOTAL PPN MASUKAN (11%)</th>
                <th style="width: 25%;">TOTAL BELANJA NETTO</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ number_format($summary['total_faktur'] ?? 0, 0, ',', '.') }} Faktur ({{ number_format($summary['total_items'] ?? 0, 0, ',', '.') }} Item)</td>
                <td>Rp {{ number_format($summary['total_dpp'] ?? 0, 0, ',', '.') }}</td>
                <td>Rp {{ number_format($summary['total_ppn'] ?? 0, 0, ',', '.') }}</td>
                <td>Rp {{ number_format($summary['total_netto'] ?? 0, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <!-- TABEL DATA FAKTUR -->
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">NO</th>
                <th style="width: 14%;">NO. FAKTUR</th>
                <th style="width: 11%;">TGL FAKTUR</th>
                <th style="width: 23%;">NAMA DISTRIBUTOR / PBF</th>
                <th style="width: 8%;">JML ITEM</th>
                <th style="width: 11%;">TOTAL BELI</th>
                <th style="width: 9%;">DISKON PBF</th>
                <th style="width: 9%;">PPN (11%)</th>
                <th style="width: 11%;">TOTAL BAYAR</th>
            </tr>
        </thead>
        <tbody>
            @forelse($fakturs as $index => $row)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-left">{{ $row->faktur_no }}</td>
                    <td class="text-center">{{ \Carbon\Carbon::parse($row->tanggal_faktur)->format('d/m/Y') }}</td>
                    <td class="text-left">{{ $row->nama_pbf }}</td>
                    <td class="text-center">{{ number_format($row->total_items, 0, ',', '.') }}</td>
                    <td class="text-right">Rp {{ number_format($row->total_bruto, 0, ',', '.') }}</td>
                    <td class="text-right">
                        @if($row->total_diskon > 0)
                            Rp {{ number_format($row->total_diskon, 0, ',', '.') }}
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-right">
                        @if($row->total_ppn > 0)
                            Rp {{ number_format($row->total_ppn, 0, ',', '.') }}
                        @else
                            Rp 0
                        @endif
                    </td>
                    <td class="text-right">Rp {{ number_format($row->grand_total_netto, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center" style="padding: 15px; color: #64748B;">
                        Tidak ada data faktur pembelian pada periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td colspan="4" class="text-center">TOTAL KESELURUHAN</td>
                <td class="text-center">{{ number_format($summary['total_items'] ?? 0, 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['total_bruto'] ?? 0, 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['total_diskon'] ?? 0, 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['total_ppn'] ?? 0, 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['total_netto'] ?? 0, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <!-- BLOK PENGESAHAN (SIGN-OFF) -->
    <table class="signoff-table">
        <tr>
            <td style="width: 70%;"></td>
            <td style="width: 30%;">
                <div class="signoff-box">
                    <p class="signoff-date">Wonosobo, {{ $dateNow ?? \Carbon\Carbon::now()->translatedFormat('d F Y') }}</p>
                    <p class="signoff-role">Apoteker Pengelola Apotek (APA),</p>
                    <div class="signoff-space"></div>
                    <p class="signoff-name">( Apt. Ika Kantiningtyas,S.Farm,CIPC )</p>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>

