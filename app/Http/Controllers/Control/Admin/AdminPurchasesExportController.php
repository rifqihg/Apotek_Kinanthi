<?php

namespace App\Http\Controllers\Control\Admin;

use App\Http\Controllers\Controller;
use App\Models\Control\IncomingStock;
use App\Models\Control\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Writer\XLSX\Writer;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Cell;

class AdminPurchasesExportController extends Controller
{
    private function getLogoBase64(): ?string
    {
        $logoPath = public_path('images/logo.png');
        if (!file_exists($logoPath)) {
            $logoPath = public_path('images/logo-clean.webp');
        }
        if (file_exists($logoPath)) {
            $ext = pathinfo($logoPath, PATHINFO_EXTENSION);
            return 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($logoPath));
        }
        return null;
    }

    private function getKemenkesLogoBase64(): ?string
    {
        $logoPath = public_path('images/kemenkes-clean.webp');
        if (!file_exists($logoPath)) {
            $logoPath = public_path('images/kemenkes.webp');
        }
        if (file_exists($logoPath)) {
            $ext = pathinfo($logoPath, PATHINFO_EXTENSION);
            return 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($logoPath));
        }
        return null;
    }

    /**
     * Export Rekapitulasi Pembelian ke Excel (OpenSpout)
     */
    public function exportPurchases(Request $request)
    {
        $startDate = $request->query('start_date', Carbon::today()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', Carbon::today()->format('Y-m-d'));
        $supplierId = $request->query('supplier_id');

        $query = DB::table('incoming_stocks')
            ->join('suppliers', 'suppliers.id', '=', 'incoming_stocks.supplier_id')
            ->whereDate('incoming_stocks.tanggal_faktur', '>=', $startDate)
            ->whereDate('incoming_stocks.tanggal_faktur', '<=', $endDate);

        if (!empty($supplierId) && $supplierId !== 'all') {
            $query->where('incoming_stocks.supplier_id', $supplierId);
        }

        $fakturs = $query->selectRaw("
            incoming_stocks.faktur_no,
            suppliers.nama_pbf,
            incoming_stocks.tanggal_faktur,
            incoming_stocks.ppn_persen,
            incoming_stocks.foto_faktur_path,
            COUNT(incoming_stocks.id) as total_items,
            SUM(incoming_stocks.harga_beli_satuan * incoming_stocks.qty_masuk) as total_bruto,
            SUM((incoming_stocks.harga_beli_satuan * (incoming_stocks.diskon_persen / 100)) * incoming_stocks.qty_masuk) as total_diskon,
            SUM(incoming_stocks.jumlah_harga) as subtotal_dpp,
            SUM(incoming_stocks.jumlah_harga * (incoming_stocks.ppn_persen / 100)) as total_ppn,
            SUM(incoming_stocks.jumlah_harga * (1 + (incoming_stocks.ppn_persen / 100))) as grand_total_netto
        ")->groupBy(
            'incoming_stocks.faktur_no',
            'incoming_stocks.supplier_id',
            'suppliers.nama_pbf',
            'incoming_stocks.tanggal_faktur',
            'incoming_stocks.ppn_persen',
            'incoming_stocks.foto_faktur_path'
        )->orderBy('incoming_stocks.tanggal_faktur', 'asc')
         ->orderBy('incoming_stocks.faktur_no', 'asc')
         ->get();

        if ($fakturs->isEmpty()) {
            return back()->with('error', 'Tidak ada data pembelian untuk diekspor.');
        }

        $fileName = 'laporan-pembelian-obat-' . $startDate . '-sd-' . $endDate . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $options = new Options();
        $writer = new Writer($options);
        $writer->openToFile('php://output');

        // Color Palette & Typography
        $slateColor = '0F172A';
        $darkTextColor = '1E293B';

        // Kop Surat Styles
        $kopTitleStyle = (new Style())->setFontName('Calibri')->setFontBold()->setFontSize(16)->setFontColor($slateColor)->setCellAlignment(CellAlignment::CENTER);
        $kopAddressStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setFontColor($darkTextColor)->setCellAlignment(CellAlignment::CENTER);
        $dividerBorder = new Border(new BorderPart(Border::BOTTOM, '0F172A', Border::WIDTH_MEDIUM, Border::STYLE_SOLID));
        $dividerStyle = (new Style())->setBorder($dividerBorder);

        // Metadata Laporan Styles
        $docTitleStyle = (new Style())->setFontName('Calibri')->setFontBold()->setFontSize(14)->setFontColor($slateColor)->setCellAlignment(CellAlignment::CENTER);
        $docMetaStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setFontColor($darkTextColor)->setCellAlignment(CellAlignment::CENTER);

        // Standard All Borders Style
        $allBorder = new Border(
            new BorderPart(Border::TOP, '000000', Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::BOTTOM, '000000', Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::LEFT, '000000', Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::RIGHT, '000000', Border::WIDTH_THIN, Border::STYLE_SOLID)
        );

        $headerStyle = (new Style())
            ->setFontName('Calibri')
            ->setFontBold()
            ->setFontSize(11)
            ->setFontColor(Color::WHITE)
            ->setBackgroundColor($slateColor)
            ->setCellAlignment(CellAlignment::CENTER)
            ->setBorder($allBorder);

        // Data Row Styles
        $textStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setBorder($allBorder);
        $centerStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setCellAlignment(CellAlignment::CENTER)->setBorder($allBorder);
        $currencyStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setCellAlignment(CellAlignment::RIGHT)->setFormat('"Rp" #,##0')->setBorder($allBorder);

        // Zebra rows
        $textZebraStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setBackgroundColor('F8FAFC')->setBorder($allBorder);
        $centerZebraStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setBackgroundColor('F8FAFC')->setCellAlignment(CellAlignment::CENTER)->setBorder($allBorder);
        $currencyZebraStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setBackgroundColor('F8FAFC')->setCellAlignment(CellAlignment::RIGHT)->setFormat('"Rp" #,##0')->setBorder($allBorder);

        // Summary Total Style
        $totalLabelStyle = (new Style())->setFontName('Calibri')->setFontBold()->setFontSize(11)->setBackgroundColor('F1F5F9')->setCellAlignment(CellAlignment::CENTER)->setBorder($allBorder);
        $totalCurrencyStyle = (new Style())->setFontName('Calibri')->setFontBold()->setFontSize(11)->setBackgroundColor('F1F5F9')->setCellAlignment(CellAlignment::RIGHT)->setFormat('"Rp" #,##0')->setBorder($allBorder);

        // Merge Kop Surat & Metadata (Kolom A s/d K: 0 sampai 10)
        $options->mergeCells(0, 1, 10, 1, 0);
        $options->mergeCells(0, 2, 10, 2, 0);
        $options->mergeCells(0, 3, 10, 3, 0);
        $options->mergeCells(0, 4, 10, 4, 0);
        $options->mergeCells(0, 5, 10, 5, 0);
        $options->mergeCells(0, 6, 10, 6, 0);
        $options->mergeCells(0, 7, 10, 7, 0);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Rekap Pembelian');

        // Lebar Kolom (1 sampai 11)
        $colWidths = [
            1  => 8,   // NO
            2  => 16,  // TANGGAL FAKTUR
            3  => 22,  // NO. FAKTUR
            4  => 32,  // SUPPLIER / PBF
            5  => 12,  // JML ITEM
            6  => 20,  // TOTAL BELI (RP)
            7  => 18,  // DISKON PBF (RP)
            8  => 20,  // SUBTOTAL DPP (RP)
            9  => 18,  // PPN MASUKAN (RP)
            10 => 22,  // TOTAL BAYAR (RP)
            11 => 22,  // STATUS DOKUMEN
        ];
        foreach ($colWidths as $col => $w) {
            $options->setColumnWidth($w, $col);
        }

        // 1. KOP SURAT FORMAL APOTEK (Rows 1-4)
        $writer->addRow(new Row([Cell::fromValue('APOTEK KINANTHI', $kopTitleStyle)]));
        $writer->addRow(new Row([Cell::fromValue('Jl. Dieng No.24, Wonosobo Timur, Wonosobo Tim., Kec. Wonosobo, Kabupaten Wonosobo, Jawa Tengah 56311', $kopAddressStyle)]));
        $writer->addRow(new Row([Cell::fromValue('Telp: 081238575662 | Email: apt.kinanthi@gmail.com', $kopAddressStyle)]));
        $writer->addRow(new Row(array_fill(0, 11, Cell::fromValue('', $dividerStyle))));

        // 2. METADATA LAPORAN (Rows 5-7)
        $startDateFormatted = Carbon::parse($startDate)->translatedFormat('d F Y');
        $endDateFormatted = Carbon::parse($endDate)->translatedFormat('d F Y');
        $supplierName = 'Semua Supplier / PBF';
        if (!empty($supplierId) && $supplierId !== 'all') {
            $sup = Supplier::find($supplierId);
            if ($sup) $supplierName = $sup->nama_pbf;
        }
        $printedBy = auth()->user()?->name ?? 'Administrator';

        $writer->addRow(new Row([Cell::fromValue('LAPORAN REKAPITULASI PEMBELIAN OBAT DARI DISTRIBUTOR (PBF)', $docTitleStyle)]));
        $writer->addRow(new Row([Cell::fromValue("Periode: $startDateFormatted s/d $endDateFormatted • Supplier: $supplierName", $docMetaStyle)]));
        $writer->addRow(new Row([Cell::fromValue("Dicetak pada: " . Carbon::now()->format('d/m/Y H:i:s') . " WIB oleh: $printedBy", $docMetaStyle)]));
        $writer->addRow(new Row([])); // Baris 8: Spacing Kosong

        // 3. HEADER TABEL DATA RESMI (Row 9)
        $headers = [
            'NO',
            'TANGGAL FAKTUR',
            'NO. FAKTUR',
            'SUPPLIER / PBF',
            'JML ITEM',
            'TOTAL BELI (RP)',
            'DISKON PBF (RP)',
            'SUBTOTAL DPP (RP)',
            'PPN MASUKAN (RP)',
            'TOTAL BAYAR (RP)',
            'STATUS DOKUMEN',
        ];

        $writer->addRow(new Row(array_map(fn($h) => Cell::fromValue($h, $headerStyle), $headers)));

        $totalRows = count($fakturs);
        $sheet->setAutoFilter(new AutoFilter(0, 9, 10, 9 + $totalRows));

        // 4. ROWS DATA
        $no = 1;
        $sumBruto = 0;
        $sumDiskon = 0;
        $sumDpp = 0;
        $sumPpn = 0;
        $sumNetto = 0;

        foreach ($fakturs as $faktur) {
            $isEven = ($no % 2 === 0);
            $cStyle = $isEven ? $centerZebraStyle : $centerStyle;
            $tStyle = $isEven ? $textZebraStyle : $textStyle;
            $curStyle = $isEven ? $currencyZebraStyle : $currencyStyle;

            $bruto = (float) $faktur->total_bruto;
            $diskon = (float) $faktur->total_diskon;
            $dpp = (float) $faktur->subtotal_dpp;
            $ppn = (float) $faktur->total_ppn;
            $netto = (float) $faktur->grand_total_netto;

            $sumBruto += $bruto;
            $sumDiskon += $diskon;
            $sumDpp += $dpp;
            $sumPpn += $ppn;
            $sumNetto += $netto;

            $writer->addRow(new Row([
                Cell::fromValue($no++, $cStyle),
                Cell::fromValue(Carbon::parse($faktur->tanggal_faktur)->format('d/m/Y'), $cStyle),
                Cell::fromValue($faktur->faktur_no, $cStyle),
                Cell::fromValue($faktur->nama_pbf, $tStyle),
                Cell::fromValue((int) $faktur->total_items, $cStyle),
                Cell::fromValue($bruto, $curStyle),
                Cell::fromValue($diskon, $curStyle),
                Cell::fromValue($dpp, $curStyle),
                Cell::fromValue($ppn, $curStyle),
                Cell::fromValue($netto, $curStyle),
                Cell::fromValue($faktur->foto_faktur_path ? 'Lengkap (Ada Nota)' : 'Belum Ada Nota', $cStyle),
            ]));
        }

        // 5. SUMMARY TOTAL ROW
        $totalRowIndex = 10 + $totalRows;
        $options->mergeCells(0, $totalRowIndex, 4, $totalRowIndex, 0);

        $writer->addRow(new Row([
            Cell::fromValue('TOTAL PEMBELIAN', $totalLabelStyle),
            Cell::fromValue('', $totalLabelStyle),
            Cell::fromValue('', $totalLabelStyle),
            Cell::fromValue('', $totalLabelStyle),
            Cell::fromValue('', $totalLabelStyle),
            Cell::fromValue($sumBruto, $totalCurrencyStyle),
            Cell::fromValue($sumDiskon, $totalCurrencyStyle),
            Cell::fromValue($sumDpp, $totalCurrencyStyle),
            Cell::fromValue($sumPpn, $totalCurrencyStyle),
            Cell::fromValue($sumNetto, $totalCurrencyStyle),
            Cell::fromValue('', $totalLabelStyle),
        ]));

        // 6. BLOK PENGESAHAN & TANDA TANGAN (SIGN-OFF BLOCK)
        $writer->addRow(new Row([]));
        $writer->addRow(new Row([]));

        $signOffRow1 = $totalRowIndex + 3;
        $signOffRow2 = $totalRowIndex + 4;
        $signOffRow3 = $totalRowIndex + 9;

        $options->mergeCells(7, $signOffRow1, 10, $signOffRow1, 0);
        $options->mergeCells(7, $signOffRow2, 10, $signOffRow2, 0);
        $options->mergeCells(7, $signOffRow3, 10, $signOffRow3, 0);

        $signOffStyle = (new Style())->setFontName('Calibri')->setFontSize(11)->setCellAlignment(CellAlignment::CENTER);
        $signOffBoldStyle = (new Style())->setFontName('Calibri')->setFontBold()->setFontSize(11)->setCellAlignment(CellAlignment::CENTER);

        $emptyCols = array_fill(0, 7, Cell::fromValue(''));

        $writer->addRow(new Row(array_merge($emptyCols, [Cell::fromValue('Wonosobo, ' . Carbon::now()->translatedFormat('d F Y'), $signOffStyle)])));
        $writer->addRow(new Row(array_merge($emptyCols, [Cell::fromValue('Apoteker Pengelola Apotek (APA),', $signOffBoldStyle)])));
        $writer->addRow(new Row([]));
        $writer->addRow(new Row([]));
        $writer->addRow(new Row([]));
        $writer->addRow(new Row([]));
        $writer->addRow(new Row(array_merge($emptyCols, [Cell::fromValue('( Apt. Ika Kantiningtyas,S.Farm,CIPC )', $signOffBoldStyle)])));

        $writer->close();
        exit;
    }

    /**
     * Export Rekapitulasi Pembelian ke PDF resmi A4 Landscape
     */
    public function exportPurchasesPdf(Request $request)
    {
        $startDate = $request->query('start_date', Carbon::today()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', Carbon::today()->format('Y-m-d'));
        $supplierId = $request->query('supplier_id');

        $query = DB::table('incoming_stocks')
            ->join('suppliers', 'suppliers.id', '=', 'incoming_stocks.supplier_id')
            ->whereDate('incoming_stocks.tanggal_faktur', '>=', $startDate)
            ->whereDate('incoming_stocks.tanggal_faktur', '<=', $endDate);

        if (!empty($supplierId) && $supplierId !== 'all') {
            $query->where('incoming_stocks.supplier_id', $supplierId);
        }

        $fakturs = $query->selectRaw("
            incoming_stocks.faktur_no,
            suppliers.nama_pbf,
            incoming_stocks.tanggal_faktur,
            incoming_stocks.ppn_persen,
            incoming_stocks.foto_faktur_path,
            COUNT(incoming_stocks.id) as total_items,
            SUM(incoming_stocks.harga_beli_satuan * incoming_stocks.qty_masuk) as total_bruto,
            SUM((incoming_stocks.harga_beli_satuan * (incoming_stocks.diskon_persen / 100)) * incoming_stocks.qty_masuk) as total_diskon,
            SUM(incoming_stocks.jumlah_harga) as subtotal_dpp,
            SUM(incoming_stocks.jumlah_harga * (incoming_stocks.ppn_persen / 100)) as total_ppn,
            SUM(incoming_stocks.jumlah_harga * (1 + (incoming_stocks.ppn_persen / 100))) as grand_total_netto
        ")->groupBy(
            'incoming_stocks.faktur_no',
            'incoming_stocks.supplier_id',
            'suppliers.nama_pbf',
            'incoming_stocks.tanggal_faktur',
            'incoming_stocks.ppn_persen',
            'incoming_stocks.foto_faktur_path'
        )->orderBy('incoming_stocks.tanggal_faktur', 'asc')
         ->orderBy('incoming_stocks.faktur_no', 'asc')
         ->get();

        if ($fakturs->isEmpty()) {
            return back()->with('error', 'Tidak ada data pembelian untuk dicetak.');
        }

        $summary = [
            'total_faktur' => $fakturs->count(),
            'total_items' => (int) $fakturs->sum('total_items'),
            'total_bruto' => (float) $fakturs->sum('total_bruto'),
            'total_diskon' => (float) $fakturs->sum('total_diskon'),
            'total_dpp' => (float) $fakturs->sum('subtotal_dpp'),
            'total_ppn' => (float) $fakturs->sum('total_ppn'),
            'total_netto' => (float) $fakturs->sum('grand_total_netto'),
        ];

        $supplierName = 'Semua Supplier / PBF';
        if (!empty($supplierId) && $supplierId !== 'all') {
            $sup = Supplier::find($supplierId);
            if ($sup) $supplierName = $sup->nama_pbf;
        }

        $pdf = Pdf::loadView('exports.purchases-report-pdf', [
            'fakturs' => $fakturs,
            'summary' => $summary,
            'startDate' => Carbon::parse($startDate)->translatedFormat('d F Y'),
            'endDate' => Carbon::parse($endDate)->translatedFormat('d F Y'),
            'dateNow' => Carbon::now()->translatedFormat('d F Y'),
            'supplierName' => $supplierName,
            'logoBase64' => $this->getLogoBase64(),
            'kemenkesLogoBase64' => $this->getKemenkesLogoBase64(),
            'printedAt' => Carbon::now()->translatedFormat('d F Y, H:i') . ' WIB',
            'user' => auth()->user(),
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('laporan-pembelian-obat-' . $startDate . '-sd-' . $endDate . '.pdf');
    }
}

