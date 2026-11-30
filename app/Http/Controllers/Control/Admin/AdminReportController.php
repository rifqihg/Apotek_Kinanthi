<?php

namespace App\Http\Controllers\Control\Admin;

use App\Http\Controllers\Controller;
use App\Models\Control\CompoundedProduct;
use App\Models\Control\IncomingStock;
use App\Models\Control\InventoryLoss;
use App\Models\Control\Medicine;
use App\Models\Control\ReturnForm;
use App\Models\Control\StockMutation;
use App\Models\Control\Supplier;
use App\Models\Control\WarehouseInventory;
use App\Models\Sale;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminReportController extends Controller
{
    /**
     * Query data rekap penjualan produk obat jadi dengan single SQL grouping agregat
     */
    private function getSalesData(string $startDate, string $endDate, ?array $medicineIds = null)
    {
        if ($medicineIds !== null && empty($medicineIds)) {
            return collect();
        }

        $medSalesQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'paid')
            ->where('sale_items.item_type', 'obat_jadi')
            ->whereDate('sales.created_at', '>=', $startDate)
            ->whereDate('sales.created_at', '<=', $endDate);

        if ($medicineIds !== null) {
            $medSalesQuery->whereIn('sale_items.medicine_id', $medicineIds);
        }

        $medSales = $medSalesQuery
            ->selectRaw('sale_items.medicine_id, SUM(sale_items.quantity) as terjual, SUM(sale_items.subtotal) as total_penjualan')
            ->groupBy('sale_items.medicine_id')
            ->get()
            ->keyBy('medicine_id');

        $medicinesQuery = Medicine::query()
            ->with(['latestActiveIncomingStock', 'warehouseInventories:id,medicine_id,batch_no'])
            ->orderBy('nama_obat');

        if ($medicineIds !== null) {
            $medicinesQuery->whereIn('id', $medicineIds);
        }

        $medicines = $medicinesQuery->get();

        return $medicines->map(function ($med) use ($medSales) {
            $sale = $medSales->get($med->id);
            $med->terjual = $sale ? (float) $sale->terjual : 0;
            $med->total_penjualan = $sale ? (float) $sale->total_penjualan : 0;
            return $this->calculateMedicineMetric($med);
        });
    }

    /**
     * Query data rekap penjualan produk racikan dengan single SQL grouping agregat
     */
    private function getCompoundedSalesData(string $startDate, string $endDate, ?array $compoundedIds = null)
    {
        if ($compoundedIds !== null && empty($compoundedIds)) {
            return collect();
        }

        $cpSalesQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'paid')
            ->where('sale_items.item_type', 'racikan')
            ->whereDate('sales.created_at', '>=', $startDate)
            ->whereDate('sales.created_at', '<=', $endDate);

        if ($compoundedIds !== null) {
            $cpSalesQuery->whereIn('sale_items.compounded_product_id', $compoundedIds);
        }

        $cpSales = $cpSalesQuery
            ->selectRaw('sale_items.compounded_product_id, SUM(sale_items.quantity) as terjual, SUM(sale_items.subtotal) as total_penjualan')
            ->groupBy('sale_items.compounded_product_id')
            ->get()
            ->keyBy('compounded_product_id');

        $compoundedQuery = CompoundedProduct::query()
            ->orderBy('nama_produk');

        if ($compoundedIds !== null) {
            $compoundedQuery->whereIn('id', $compoundedIds);
        }

        $compounded = $compoundedQuery->get();

        return $compounded->map(function ($cp) use ($cpSales) {
            $sale = $cpSales->get($cp->id);
            $cp->terjual = $sale ? (float) $sale->terjual : 0;
            $cp->total_penjualan = $sale ? (float) $sale->total_penjualan : 0;
            return $this->calculateCompoundedMetric($cp);
        });
    }

    /**
     * Kalkulasi metrik penjualan satuan obat (single source of truth)
     */
    private function calculateMedicineMetric($med, ?IncomingStock $latestStock = null): array
    {
        $stock = $latestStock ?? $med->latestActiveIncomingStock;
        $modal = $stock ? (float) $stock->calculateHppSatuan() : 0;

        // Resolusi nomor batch / kode obat: eliminasi strip '-' jika data batch fisik tersedia
        $kodeOrBatch = $med->kode_obat;
        if (empty($kodeOrBatch) || $kodeOrBatch === '-') {
            $kodeOrBatch = $stock?->batch_no
                ?: $med->warehouseInventories?->first()?->batch_no
                ?: ('MED-' . str_pad($med->id, 4, '0', STR_PAD_LEFT));
        }

        return $this->formatMetricRow(
            $med->id,
            $kodeOrBatch,
            $med->nama_obat,
            'Obat Jadi',
            $med->satuan_stok ?: $med->base_unit,
            $modal,
            (float) $med->selling_price,
            (float) ($med->terjual ?? 0),
            (float) ($med->total_penjualan ?? 0)
        );
    }

    /**
     * Kalkulasi metrik penjualan produk racikan
     */
    private function calculateCompoundedMetric($cp): array
    {
        $modal = (float) ($cp->hpp_per_unit > 0 ? $cp->hpp_per_unit : $cp->base_cost);
        return $this->formatMetricRow(
            'cp-' . $cp->id,
            $cp->batch_no ?: ('RAC-' . str_pad($cp->id, 4, '0', STR_PAD_LEFT)),
            $cp->nama_produk,
            'Racikan',
            $cp->satuan ?: 'Paket',
            $modal,
            (float) $cp->harga_jual,
            (float) ($cp->terjual ?? 0),
            (float) ($cp->total_penjualan ?? 0)
        );
    }

    private function formatMetricRow(
        $id,
        string $kode,
        string $nama,
        string $kategori,
        ?string $satuan,
        float $modal,
        float $hargaJual,
        float $terjual,
        float $totalPenjualan
    ): array {
        $totalModal = $modal * $terjual;
        $laba = $totalPenjualan - $totalModal;

        return [
            'id' => $id,
            'kode_obat' => $kode,
            'nama_produk' => $nama,
            'kategori' => $kategori,
            'satuan' => $satuan ?: 'Pcs',
            'modal' => $modal,
            'harga_jual' => $hargaJual,
            'terjual' => $terjual,
            'total_penjualan' => $totalPenjualan,
            'total_modal' => $totalModal,
            'laba' => $laba,
        ];
    }

    /**
     * Hitung ringkasan agregasi KPI penjualan (Obat Jadi + Racikan)
     */
    private function calculateSalesSummary(string $startDate, string $endDate): array
    {
        $salesAgg = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'paid')
            ->whereDate('sales.created_at', '>=', $startDate)
            ->whereDate('sales.created_at', '<=', $endDate)
            ->selectRaw('SUM(sale_items.quantity) as total_items, SUM(sale_items.subtotal) as gross_amount')
            ->first();

        $totalItems = (float) ($salesAgg->total_items ?? 0);
        $grossAmount = (float) ($salesAgg->gross_amount ?? 0);

        // Ambil total diskon dari transaksi paid pada rentang tanggal yang sama
        $totalDiscount = (float) DB::table('sales')
            ->where('status', 'paid')
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->sum('discount_amount');

        // Omzet Bersih Riil (Net Sales) = Total Nilai Kotor Produk dikurangi Total Diskon
        $netAmount = max(0, $grossAmount - $totalDiscount);

        // Hitung total modal hanya untuk item yang terjual pada rentang tanggal
        $medSales = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'paid')
            ->where('sale_items.item_type', 'obat_jadi')
            ->whereDate('sales.created_at', '>=', $startDate)
            ->whereDate('sales.created_at', '<=', $endDate)
            ->selectRaw('sale_items.medicine_id, SUM(sale_items.quantity) as terjual')
            ->groupBy('sale_items.medicine_id')
            ->get();

        $medModal = 0.0;
        if ($medSales->isNotEmpty()) {
            $meds = Medicine::with('latestActiveIncomingStock')
                ->whereIn('id', $medSales->pluck('medicine_id'))
                ->get()
                ->keyBy('id');

            foreach ($medSales as $item) {
                $med = $meds->get($item->medicine_id);
                $modal = $med?->latestActiveIncomingStock ? (float) $med->latestActiveIncomingStock->calculateHppSatuan() : 0.0;
                $medModal += $modal * (float) $item->terjual;
            }
        }

        $cpSales = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'paid')
            ->where('sale_items.item_type', 'racikan')
            ->whereDate('sales.created_at', '>=', $startDate)
            ->whereDate('sales.created_at', '<=', $endDate)
            ->selectRaw('sale_items.compounded_product_id, SUM(sale_items.quantity) as terjual')
            ->groupBy('sale_items.compounded_product_id')
            ->get();

        $cpModal = 0.0;
        if ($cpSales->isNotEmpty()) {
            $cps = CompoundedProduct::whereIn('id', $cpSales->pluck('compounded_product_id'))
                ->get(['id', 'hpp_per_unit', 'base_cost'])
                ->keyBy('id');

            foreach ($cpSales as $item) {
                $cp = $cps->get($item->compounded_product_id);
                $modal = (float) (($cp && $cp->hpp_per_unit > 0) ? $cp->hpp_per_unit : ($cp?->base_cost ?? 0));
                $cpModal += $modal * (float) $item->terjual;
            }
        }

        $totalModal = $medModal + $cpModal;

        return [
            'total_items' => $totalItems,
            'gross_amount' => $grossAmount,
            'total_discount' => $totalDiscount,
            'total_amount' => $netAmount,
            'total_modal' => $totalModal,
            'total_laba' => $netAmount - $totalModal,
        ];
    }

    /**
     * Tampilkan halaman Laporan Penjualan (Preview & Filter)
     */
    public function salesReport(Request $request)
    {
        $startDate = $request->query('start_date', Carbon::today()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', Carbon::today()->format('Y-m-d'));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 15;

        // Query ONLY items that were actually sold (quantity > 0) with paid status on date range
        $medSoldQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->where('sales.status', 'paid')
            ->where('sale_items.item_type', 'obat_jadi')
            ->whereNotNull('sale_items.medicine_id')
            ->whereDate('sales.created_at', '>=', $startDate)
            ->whereDate('sales.created_at', '<=', $endDate)
            ->where('sale_items.quantity', '>', 0)
            ->selectRaw("'obat_jadi' as item_type, sale_items.medicine_id as id, medicines.nama_obat as nama_item")
            ->groupBy('sale_items.medicine_id', 'medicines.nama_obat');

        $cpSoldQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('compounded_products', 'compounded_products.id', '=', 'sale_items.compounded_product_id')
            ->where('sales.status', 'paid')
            ->where('sale_items.item_type', 'racikan')
            ->whereNotNull('sale_items.compounded_product_id')
            ->whereDate('sales.created_at', '>=', $startDate)
            ->whereDate('sales.created_at', '<=', $endDate)
            ->where('sale_items.quantity', '>', 0)
            ->selectRaw("'racikan' as item_type, sale_items.compounded_product_id as id, compounded_products.nama_produk as nama_item")
            ->groupBy('sale_items.compounded_product_id', 'compounded_products.nama_produk');

        $unionQuery = $medSoldQuery->unionAll($cpSoldQuery);

        $totalCount = DB::table(DB::raw("({$unionQuery->toSql()}) as sold_items"))
            ->mergeBindings($unionQuery)
            ->count();

        $pageRows = DB::table(DB::raw("({$unionQuery->toSql()}) as sold_items"))
            ->mergeBindings($unionQuery)
            ->orderBy('nama_item', 'asc')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $medicineIds = $pageRows->where('item_type', 'obat_jadi')->pluck('id')->all();
        $compoundedIds = $pageRows->where('item_type', 'racikan')->pluck('id')->all();

        $medItems = $this->getSalesData($startDate, $endDate, $medicineIds)->keyBy('id');
        $cpItems = $this->getCompoundedSalesData($startDate, $endDate, $compoundedIds)->keyBy(fn($item) => $item['id']);

        $pageItems = $pageRows->map(function ($row) use ($medItems, $cpItems) {
            if ($row->item_type === 'obat_jadi') {
                return $medItems->get($row->id);
            }
            return $cpItems->get('cp-' . $row->id);
        })->filter()->values();

        $paginated = new LengthAwarePaginator(
            $pageItems,
            $totalCount,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return Inertia::render('Control/Admin/SalesReport', [
            'medicines' => fn() => $paginated,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'summary' => fn() => $this->calculateSalesSummary($startDate, $endDate),
        ]);
    }

    /**
     * Hitung KPI ringkasan monitoring kasir dengan agregasi cepat dan rincian tunai vs non-tunai.
     */
    private function calculateCashierKpis(string $startDate, string $endDate): array
    {
        $aggregates = Sale::whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->selectRaw("
                COUNT(CASE WHEN status = 'paid' THEN 1 END) as total_transactions,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN total_amount ELSE 0 END), 0) as total_sales,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN discount_amount ELSE 0 END), 0) as total_discount,
                COALESCE(SUM(CASE WHEN status = 'paid' AND payment_method = 'tunai' THEN total_amount ELSE 0 END), 0) as total_tunai,
                COALESCE(SUM(CASE WHEN status = 'paid' AND payment_method != 'tunai' THEN total_amount ELSE 0 END), 0) as total_non_tunai,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as total_void,
                COALESCE(SUM(CASE WHEN status = 'cancelled' THEN total_amount ELSE 0 END), 0) as total_void_amount
            ")
            ->first();

        $totalSales = (float) ($aggregates->total_sales ?? 0);
        $totalDiscount = (float) ($aggregates->total_discount ?? 0);

        return [
            'total_transactions' => (int) ($aggregates->total_transactions ?? 0),
            'total_sales'        => $totalSales,
            'total_omset'        => $totalSales,
            'gross_amount'       => $totalSales + $totalDiscount,
            'total_discount'     => $totalDiscount,
            'total_tunai'        => (float) ($aggregates->total_tunai ?? 0),
            'total_non_tunai'    => (float) ($aggregates->total_non_tunai ?? 0),
            'total_void'         => (int) ($aggregates->total_void ?? 0),
            'total_void_amount'  => (float) ($aggregates->total_void_amount ?? 0),
        ];
    }

    public function cashierMonitoring(Request $request)
    {
        $startDate = $request->query('start_date', Carbon::today()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', Carbon::today()->format('Y-m-d'));

        $sales = Sale::whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->whereIn('status', ['paid', 'cancelled'])
            ->with([
                'kasir:id,name',
                'saleItems:id,sale_id,item_type,item_name,quantity,unit,unit_price,subtotal',
            ])
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        $sales->getCollection()->transform(function ($sale) {
            $items = $sale->saleItems->map(fn($item) => [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'item_type' => $item->item_type,
                'quantity' => (float) $item->quantity,
                'unit' => $item->unit,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
            ]);

            return [
                'id' => $sale->id,
                'sale_number' => $sale->sale_number ?? '-',
                'created_at' => $sale->created_at,
                'kasir_name' => $sale->kasir ? $sale->kasir->name : 'Unknown',
                'sale_type' => $sale->sale_type ?? 'otc',
                'payment_method' => $sale->payment_method ?? 'tunai',
                'subtotal' => (float) ($sale->total_amount + $sale->discount_amount),
                'discount_amount' => (float) $sale->discount_amount,
                'total_amount' => (float) $sale->total_amount,
                'paid_amount' => (float) $sale->paid_amount,
                'change_amount' => (float) $sale->change_amount,
                'status' => $sale->status,
                'notes' => $sale->notes,
                'items' => $items,
            ];
        });

        return Inertia::render('Control/Admin/CashierMonitoring', [
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'kpis' => fn() => $this->calculateCashierKpis($startDate, $endDate),
            'transactions' => fn() => $sales,
        ]);
    }

    /**
     * Laporan Kartu Stok (Audit Aliran Barang per Obat - Standar Nuta Cloud / Apotek)
     */
    public function stockCard(Request $request)
    {
        // 1. Lightweight Medicine list (Cached 24 jam via closure - Zero lag on initial & partial load)
        $getMedicines = fn () => Cache::remember('medicines_stock_card_dropdown', 86400, fn() => Medicine::query()
            ->select(['id', 'nama_obat', 'kode_obat', 'satuan_stok'])
            ->orderBy('nama_obat')
            ->get()
        );

        // 2. Locations list (Cached 24 jam via closure)
        $getLocations = fn () => Cache::remember('stock_card_locations_dropdown', 86400, function () {
            $kasirs = User::where('role', 'kasir')->select(['id', 'name'])->get();
            $locations = collect([
                ['id' => 'all', 'name' => 'Semua Unit (Konsolidasi Apotek)'],
                ['id' => 'gudang', 'name' => 'Gudang Utama'],
            ]);
            foreach ($kasirs as $k) {
                $locations->push(['id' => 'kasir_' . $k->id, 'name' => 'Kasir - ' . $k->name]);
            }
            return $locations;
        });

        $data = $this->buildStockCardData($request);

        return Inertia::render('Control/Admin/StockCard', [
            'medicines' => $getMedicines,
            'locations' => $getLocations,
            'selectedMedicine' => $data['selectedMedicine'],
            'summary' => $data['summary'],
            'rows' => $data['rows'],
            'filters' => [
                'medicine_id' => $data['medicineId'] ? (int) $data['medicineId'] : null,
                'location' => $data['location'],
                'start_date' => $data['startDate'],
                'end_date' => $data['endDate'],
            ]
        ]);
    }

    public function exportStockCardPdf(Request $request)
    {
        $data = $this->buildStockCardData($request);
        if (!$data['selectedMedicine']) {
            return redirect()->back()->with('error', 'Pilih obat terlebih dahulu sebelum mencetak Kartu Stok.');
        }

        $pdf = Pdf::loadView('exports.stock-card-pdf', [
            'selectedMedicine' => $data['selectedMedicine'],
            'summary' => $data['summary'],
            'rows' => $data['rows'],
            'locationName' => $data['locationName'],
            'startDate' => $data['startDate'],
            'endDate' => $data['endDate'],
            'logoKinanthi' => $this->getLogoBase64('logo'),
            'logoKemenkes' => $this->getLogoBase64('kemenkes'),
            'printedBy' => auth()->user()?->name ?? 'Administrator Apotek',
            'printedAt' => Carbon::now('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB',
            'dateNow' => Carbon::now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y'),
        ])->setPaper('a4', 'landscape');

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '-', $data['selectedMedicine']->kode_obat ?: (string) $data['selectedMedicine']->id);
        return $pdf->stream("kartu-stok-{$safeCode}-{$data['startDate']}-{$data['endDate']}.pdf");
    }

    private function buildStockCardData(Request $request): array
    {
        $startDate = $request->query('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', now()->format('Y-m-d'));
        $medicineId = $request->query('medicine_id');
        $location = $request->query('location', 'all');

        $locationName = 'Semua Unit (Konsolidasi Apotek)';
        if ($location === 'gudang') {
            $locationName = 'Gudang Utama';
        } elseif (str_starts_with($location, 'kasir_')) {
            $kasirId = (int) str_replace('kasir_', '', $location);
            $kasirName = User::where('id', $kasirId)->value('name');
            $locationName = 'Kasir - ' . ($kasirName ?: 'Kasir #' . $kasirId);
        }

        $selectedMedicine = null;
        $summary = [
            'stok_awal' => 0,
            'total_masuk' => 0,
            'total_keluar' => 0,
            'stok_akhir' => 0,
            'satuan' => 'Pcs'
        ];
        $rows = [];

        if (!empty($medicineId)) {
            $selectedMedicine = Medicine::select([
                'id', 'nama_obat', 'kode_obat', 'satuan_stok', 'satuan_besar', 'rasio_konversi', 'classification', 'kategori'
            ])->find($medicineId);

            if ($selectedMedicine) {
                $baseUnit = $selectedMedicine->satuan_stok ?: 'Pcs';
                $summary['satuan'] = $baseUnit;

                $startDateTime = "{$startDate} 00:00:00";
                $endDateTime = "{$endDate} 23:59:59";

                $buildScopedQuery = function () use ($medicineId, $location) {
                    $q = StockMutation::query()
                        ->where(function ($sub) use ($medicineId) {
                            $sub->where(function ($sub2) use ($medicineId) {
                                $sub2->where('item_id', $medicineId)->where('item_type', Medicine::class);
                            })->orWhereHas('inventory', function ($sub2) use ($medicineId) {
                                $sub2->where('medicine_id', $medicineId);
                            });
                        });

                    if ($location === 'gudang') {
                        $q->whereHas('inventory', fn($inv) => $inv->where('location_type', 'gudang'));
                    } elseif (str_starts_with($location, 'kasir_')) {
                        $kasirId = (int) str_replace('kasir_', '', $location);
                        $q->whereHas('inventory', fn($inv) => $inv->where('location_type', 'kasir')->where('location_id', $kasirId));
                    }

                    return $q;
                };

                $inTypes = ['Masuk', 'Penyesuaian Masuk', 'Distribusi Masuk', 'in'];
                $outTypes = ['Keluar', 'Penjualan', 'Penyesuaian Keluar', 'Retur', 'Distribusi Keluar', 'Pemusnahan', 'out', 'destruction', 'sale'];

                $priorIn = (float) $buildScopedQuery()
                    ->where('created_at', '<', $startDateTime)
                    ->where(function ($q) use ($inTypes) {
                        $q->whereIn('type', $inTypes)
                          ->orWhere('reference_type', 'like', '%IncomingStock%');
                    })
                    ->sum('quantity');

                $priorOut = (float) $buildScopedQuery()
                    ->where('created_at', '<', $startDateTime)
                    ->where(function ($q) use ($outTypes) {
                        $q->whereIn('type', $outTypes)
                          ->orWhere('reference_type', 'like', '%Sale%')
                          ->orWhere('reference_type', 'like', '%ReturnForm%')
                          ->orWhere('reference_type', 'like', '%InventoryLoss%')
                          ->orWhere('reference_type', 'like', '%CompoundingSubmission%');
                    })
                    ->sum('quantity');

                $stokAwal = $priorIn - $priorOut;

                if ($priorIn == 0 && $priorOut == 0) {
                    $currentStockQuery = WarehouseInventory::where('medicine_id', $medicineId)
                        ->where('status', 'active')
                        ->where('is_frozen', false);

                    if ($location === 'gudang') {
                        $currentStockQuery->where('location_type', 'gudang');
                    } elseif (str_starts_with($location, 'kasir_')) {
                        $kasirId = (int) str_replace('kasir_', '', $location);
                        $currentStockQuery->where('location_type', 'kasir')->where('location_id', $kasirId);
                    }
                    $currentPhysical = (float) $currentStockQuery->sum('stock_on_hand');

                    $netSinceStart = (float) $buildScopedQuery()->where('created_at', '>=', $startDateTime)
                        ->selectRaw("
                            COALESCE(SUM(CASE WHEN type IN ('Masuk', 'Penyesuaian Masuk', 'Distribusi Masuk', 'in') THEN quantity ELSE 0 END), 0) -
                            COALESCE(SUM(CASE WHEN type IN ('Keluar', 'Penjualan', 'Penyesuaian Keluar', 'Retur', 'Distribusi Keluar', 'Pemusnahan', 'out', 'destruction', 'sale') THEN quantity ELSE 0 END), 0) as net_diff
                        ")->value('net_diff');

                    $stokAwal = max(0, $currentPhysical - $netSinceStart);
                }

                $mutations = $buildScopedQuery()
                    ->whereBetween('created_at', [$startDateTime, $endDateTime])
                    ->with([
                        'inventory:id,medicine_id,batch_no,expired_date,location_type,location_id',
                        'inventory.incomingStock:id,faktur_no'
                    ])
                    ->orderBy('created_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();

                $saleIds = [];
                $returnIds = [];
                $lossIds = [];
                foreach ($mutations as $m) {
                    if ($m->reference_id && str_contains($m->reference_type ?? '', 'Sale')) {
                        $saleIds[] = $m->reference_id;
                    } elseif ($m->reference_id && str_contains($m->reference_type ?? '', 'ReturnForm')) {
                        $returnIds[] = $m->reference_id;
                    } elseif ($m->reference_id && str_contains($m->reference_type ?? '', 'InventoryLoss')) {
                        $lossIds[] = $m->reference_id;
                    }
                }
                $saleNumbers = !empty($saleIds) ? Sale::whereIn('id', array_unique($saleIds))->pluck('sale_number', 'id')->toArray() : [];
                $returnNumbers = !empty($returnIds) ? ReturnForm::whereIn('id', array_unique($returnIds))->pluck('id', 'id')->toArray() : [];
                $lossNumbers = !empty($lossIds) ? InventoryLoss::whereIn('id', array_unique($lossIds))->pluck('bap_number', 'id')->toArray() : [];

                $runningBalance = $stokAwal;
                $totalMasuk = 0;
                $totalKeluar = 0;

                $rows[] = [
                    'id' => 'stok-awal',
                    'tanggal' => Carbon::parse($startDateTime)->format('Y-m-d, 00:00'),
                    'nama_transaksi' => 'Stok Awal',
                    'nomor' => '-',
                    'masuk' => 0,
                    'keluar' => 0,
                    'saldo' => round($runningBalance, 2),
                    'keterangan' => 'Saldo awal periode',
                    'is_special' => true,
                ];

                foreach ($mutations as $m) {
                    $isMasuk = in_array($m->type, $inTypes) || str_contains($m->reference_type ?? '', 'IncomingStock');
                    $isKeluar = in_array($m->type, $outTypes) || str_contains($m->reference_type ?? '', 'Sale') || str_contains($m->reference_type ?? '', 'ReturnForm') || str_contains($m->reference_type ?? '', 'InventoryLoss') || str_contains($m->reference_type ?? '', 'CompoundingSubmission');

                    $qty = (float) $m->quantity;
                    $masukQty = $isMasuk ? $qty : 0;
                    $keluarQty = $isKeluar ? $qty : 0;

                    $totalMasuk += $masukQty;
                    $totalKeluar += $keluarQty;
                    $runningBalance += ($masukQty - $keluarQty);

                    $namaTransaksi = match (true) {
                        str_contains($m->reference_type ?? '', 'InventoryLoss') || in_array(strtolower((string) $m->type), ['pemusnahan', 'destruction'], true) => 'Pemusnahan (BAP)',
                        str_contains($m->reference_type ?? '', 'CompoundingSubmission') || $m->type === 'Racik' || str_contains($m->note ?? '', 'Racikan') => 'Resep Racikan',
                        str_contains($m->reference_type ?? '', 'ReturnForm') || $m->type === 'Retur' => 'Retur Supplier',
                        str_contains($m->reference_type ?? '', 'IncomingStock') || $m->type === 'Masuk' => 'Faktur Pembelian',
                        str_contains(strtolower($m->type), 'opname') => 'Penyesuaian Opname',
                        str_contains(strtolower($m->type), 'distribusi') => 'Distribusi Stok',
                        str_contains($m->reference_type ?? '', 'Sale') || in_array($m->type, ['Penjualan', 'Keluar']) => 'Penjualan Kasir',
                        default => $m->type ?: 'Mutasi Stok',
                    };

                    $nomorDokumen = '-';
                    if (!empty($m->inventory?->incomingStock?->faktur_no) && str_contains($m->reference_type ?? '', 'IncomingStock')) {
                        $nomorDokumen = $m->inventory->incomingStock->faktur_no;
                    } elseif ($m->reference_id && isset($lossNumbers[$m->reference_id])) {
                        $nomorDokumen = $lossNumbers[$m->reference_id] ?: ('BAP-' . str_pad($m->reference_id, 4, '0', STR_PAD_LEFT));
                    } elseif ($m->reference_id && isset($saleNumbers[$m->reference_id])) {
                        $nomorDokumen = $saleNumbers[$m->reference_id];
                    } elseif ($m->reference_id && isset($returnNumbers[$m->reference_id])) {
                        $nomorDokumen = 'RET-' . str_pad($m->reference_id, 4, '0', STR_PAD_LEFT);
                    } elseif ($m->reference_id && str_contains($m->reference_type ?? '', 'StockOpname')) {
                        $nomorDokumen = 'OPN-' . str_pad($m->reference_id, 4, '0', STR_PAD_LEFT);
                    } elseif ($m->reference_id && str_contains($m->reference_type ?? '', 'CompoundingSubmission')) {
                        $nomorDokumen = 'RCK-' . str_pad($m->reference_id, 4, '0', STR_PAD_LEFT);
                    } elseif (!empty($m->note) && preg_match('/(INV-[\w-]+|FAK-[\w-]+|BAP-[\w-]+|RCK-[\w-]+)/', $m->note, $matches)) {
                        $nomorDokumen = $matches[1];
                    } elseif (!empty($m->inventory?->incomingStock?->faktur_no) && $isMasuk) {
                        $nomorDokumen = $m->inventory->incomingStock->faktur_no;
                    }

                    $keteranganParts = [];
                    if (!empty($m->inventory?->batch_no)) {
                        $keteranganParts[] = 'Batch: ' . $m->inventory->batch_no;
                    }
                    if (!empty($m->inventory?->expired_date)) {
                        $keteranganParts[] = 'ED: ' . Carbon::parse($m->inventory->expired_date)->format('d/m/Y');
                    }
                    if (!empty($m->note)) {
                        $keteranganParts[] = $m->note;
                    }
                    $keterangan = !empty($keteranganParts) ? implode(' | ', $keteranganParts) : '-';

                    $rows[] = [
                        'id' => $m->id,
                        'tanggal' => Carbon::parse($m->created_at)->format('Y-m-d, H:i'),
                        'nama_transaksi' => $namaTransaksi,
                        'nomor' => $nomorDokumen,
                        'masuk' => $masukQty > 0 ? round($masukQty, 2) : 0,
                        'keluar' => $keluarQty > 0 ? round($keluarQty, 2) : 0,
                        'saldo' => round($runningBalance, 2),
                        'keterangan' => $keterangan,
                        'is_special' => false,
                    ];
                }

                $rows[] = [
                    'id' => 'stok-akhir',
                    'tanggal' => Carbon::parse($endDateTime)->format('Y-m-d, 23:59'),
                    'nama_transaksi' => 'Stok Akhir',
                    'nomor' => '-',
                    'masuk' => round($totalMasuk, 2),
                    'keluar' => round($totalKeluar, 2),
                    'saldo' => round($runningBalance, 2),
                    'keterangan' => 'Saldo akhir periode',
                    'is_special' => true,
                ];

                $summary['stok_awal'] = round($stokAwal, 2);
                $summary['total_masuk'] = round($totalMasuk, 2);
                $summary['total_keluar'] = round($totalKeluar, 2);
                $summary['stok_akhir'] = round($runningBalance, 2);
            }
        }

        return [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'medicineId' => $medicineId,
            'location' => $location,
            'locationName' => $locationName,
            'selectedMedicine' => $selectedMedicine,
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    private function getLogoBase64(string $type): ?string
    {
        $candidates = $type === 'kemenkes'
            ? [public_path('images/kemenkes-clean.webp'), public_path('images/kemenkes.webp')]
            : [public_path('images/logo-clean.webp'), public_path('images/logo.webp')];

        foreach ($candidates as $path) {
            if (file_exists($path)) {
                $ext = pathinfo($path, PATHINFO_EXTENSION);
                return 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($path));
            }
        }

        return null;
    }

    /**
     * Laporan Ketersediaan Stok Fisik & Buffer Defekta Apotek
     */
    public function stockAvailability(Request $request)
    {
        $search = $request->query('search');
        $tab = $request->query('tab', 'all'); // 'all' | 'menipis' | 'habis' | 'aman'
        $category = $request->query('category');
        $classification = $request->query('classification');

        // Subquery agregat stok fisik aktif dari warehouse_inventories
        $stockAgg = DB::table('warehouse_inventories')
            ->where('status', 'active')
            ->where('is_frozen', false)
            ->selectRaw("
                medicine_id,
                COALESCE(SUM(CASE WHEN location_type = 'gudang' THEN stock_on_hand ELSE 0 END), 0) as stok_gudang,
                COALESCE(SUM(CASE WHEN location_type = 'kasir' THEN stock_on_hand ELSE 0 END), 0) as stok_kasir,
                COALESCE(SUM(stock_on_hand), 0) as total_fisik,
                GROUP_CONCAT(DISTINCT batch_no ORDER BY expired_date ASC SEPARATOR ', ') as active_batches
            ")
            ->groupBy('medicine_id');

        // 1. Single Ultra-Fast Aggregate for Statistics KPI
        $kpiRaw = DB::table('medicines')
            ->leftJoinSub($stockAgg, 'stock', function($join) {
                $join->on('medicines.id', '=', 'stock.medicine_id');
            })
            ->selectRaw("
                COUNT(*) as total_sku,
                COUNT(CASE WHEN COALESCE(stock.total_fisik, 0) <= 0 THEN 1 END) as habis,
                COUNT(CASE WHEN COALESCE(stock.total_fisik, 0) > 0 AND COALESCE(stock.total_fisik, 0) <= COALESCE(medicines.threshold_min, 10) THEN 1 END) as menipis,
                COUNT(CASE WHEN COALESCE(stock.total_fisik, 0) > COALESCE(medicines.threshold_min, 10) THEN 1 END) as aman
            ")
            ->first();

        $stats = [
            'total' => (int) ($kpiRaw->total_sku ?? 0),
            'habis' => (int) ($kpiRaw->habis ?? 0),
            'menipis' => (int) ($kpiRaw->menipis ?? 0),
            'aman' => (int) ($kpiRaw->aman ?? 0),
        ];

        // 2. Query Utama dengan kolom minimal & presisi
        $query = DB::table('medicines')
            ->leftJoinSub($stockAgg, 'stock', function($join) {
                $join->on('medicines.id', '=', 'stock.medicine_id');
            })
            ->selectRaw("
                medicines.id,
                medicines.nama_obat,
                medicines.kode_obat,
                medicines.barcode,
                COALESCE(stock.active_batches, '') as active_batches,
                medicines.kategori,
                medicines.classification,
                COALESCE(medicines.satuan_stok, 'Pcs') as satuan_stok,
                medicines.satuan_besar,
                medicines.satuan_menengah,
                COALESCE(medicines.rasio_konversi, 1) as rasio_konversi,
                COALESCE(medicines.threshold_min, 10) as threshold_min,
                COALESCE(stock.stok_gudang, 0) as stok_gudang,
                COALESCE(stock.stok_kasir, 0) as stok_kasir,
                COALESCE(stock.total_fisik, 0) as total_stok,
                CASE 
                    WHEN COALESCE(stock.total_fisik, 0) <= 0 THEN 'Habis'
                    WHEN COALESCE(stock.total_fisik, 0) <= COALESCE(medicines.threshold_min, 10) THEN 'Menipis'
                    ELSE 'Aman'
                END as status
            ");

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('medicines.nama_obat', 'like', "%{$search}%")
                  ->orWhere('medicines.kode_obat', 'like', "%{$search}%")
                  ->orWhere('medicines.barcode', 'like', "%{$search}%")
                  ->orWhere('medicines.kategori', 'like', "%{$search}%");
            });
        }

        if ($category && $category !== 'all') {
            $query->where('medicines.kategori', $category);
        }

        if ($classification && $classification !== 'all') {
            $query->where('medicines.classification', $classification);
        }

        if ($tab === 'menipis') {
            $query->whereRaw("COALESCE(stock.total_fisik, 0) > 0 AND COALESCE(stock.total_fisik, 0) <= COALESCE(medicines.threshold_min, 10)");
        } elseif ($tab === 'habis') {
            $query->whereRaw("COALESCE(stock.total_fisik, 0) <= 0");
        } elseif ($tab === 'aman') {
            $query->whereRaw("COALESCE(stock.total_fisik, 0) > COALESCE(medicines.threshold_min, 10)");
        }

        $medicines = $query->orderBy('medicines.nama_obat', 'asc')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Control/Admin/StockAvailability', [
            'medicines' => $medicines,
            'stats' => fn () => $stats,
            'categories' => fn () => Cache::remember('categories_dropdown_list', 86400, fn() => DB::table('categories')->select(['id', 'name'])->orderBy('name')->get()),
            'filters' => [
                'search' => $search ?? '',
                'tab' => $tab,
                'category' => $category ?? '',
                'classification' => $classification ?? '',
            ]
        ]);
    }

    /**
     * Laporan Pembelian (Pengadaan Obat & Rekapitulasi Kas Keluar ke PBF/Distributor)
     */
    public function purchasesReport(Request $request)
    {
        $startDate = $request->query('start_date', Carbon::today()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', Carbon::today()->format('Y-m-d'));
        $supplierId = $request->query('supplier_id');
        $search = trim((string) $request->query('search', ''));
        $viewMode = $request->query('view_mode', 'faktur'); // 'faktur' | 'items'

        // 1. Single Ultra-Fast Aggregate KPI Summary
        $summaryQuery = DB::table('incoming_stocks')
            ->join('suppliers', 'suppliers.id', '=', 'incoming_stocks.supplier_id')
            ->whereDate('incoming_stocks.tanggal_faktur', '>=', $startDate)
            ->whereDate('incoming_stocks.tanggal_faktur', '<=', $endDate);

        if (!empty($supplierId) && $supplierId !== 'all') {
            $summaryQuery->where('incoming_stocks.supplier_id', $supplierId);
        }

        $summaryRaw = $summaryQuery->selectRaw("
            COUNT(DISTINCT incoming_stocks.faktur_no) as total_faktur,
            COUNT(incoming_stocks.id) as total_items,
            COALESCE(SUM(incoming_stocks.harga_beli_satuan * incoming_stocks.qty_masuk), 0) as total_bruto,
            COALESCE(SUM((incoming_stocks.harga_beli_satuan * (incoming_stocks.diskon_persen / 100)) * incoming_stocks.qty_masuk), 0) as total_diskon,
            COALESCE(SUM(incoming_stocks.jumlah_harga), 0) as total_dpp,
            COALESCE(SUM(incoming_stocks.jumlah_harga * (incoming_stocks.ppn_persen / 100)), 0) as total_ppn,
            COALESCE(SUM(incoming_stocks.jumlah_harga * (1 + (incoming_stocks.ppn_persen / 100))), 0) as total_netto
        ")->first();

        $summary = [
            'total_faktur' => (int) ($summaryRaw->total_faktur ?? 0),
            'total_items' => (int) ($summaryRaw->total_items ?? 0),
            'total_bruto' => (float) ($summaryRaw->total_bruto ?? 0),
            'total_diskon' => (float) ($summaryRaw->total_diskon ?? 0),
            'total_dpp' => (float) ($summaryRaw->total_dpp ?? 0),
            'total_ppn' => (float) ($summaryRaw->total_ppn ?? 0),
            'total_netto' => (float) ($summaryRaw->total_netto ?? 0),
        ];

        // 2. Data Tabel Berdasarkan View Mode
        if ($viewMode === 'items') {
            $itemQuery = IncomingStock::with([
                'supplier:id,nama_pbf',
                'medicine:id,nama_obat,kategori,satuan_stok'
            ])
            ->whereDate('tanggal_faktur', '>=', $startDate)
            ->whereDate('tanggal_faktur', '<=', $endDate);

            if (!empty($supplierId) && $supplierId !== 'all') {
                $itemQuery->where('supplier_id', $supplierId);
            }

            if (!empty($search)) {
                $itemQuery->where(function ($q) use ($search) {
                    $q->where('faktur_no', 'like', "%{$search}%")
                      ->orWhere('batch_no', 'like', "%{$search}%")
                      ->orWhereHas('supplier', fn($sq) => $sq->where('nama_pbf', 'like', "%{$search}%"))
                      ->orWhereHas('medicine', fn($mq) => $mq->where('nama_obat', 'like', "%{$search}%"));
                });
            }

            $purchases = $itemQuery->orderBy('tanggal_faktur', 'desc')
                ->orderBy('id', 'desc')
                ->paginate(15)
                ->withQueryString();
        } else {
            // Mode 'faktur' (Rekapitulasi per Dokumen Nota Pembelian PBF)
            $fakturQuery = DB::table('incoming_stocks')
                ->join('suppliers', 'suppliers.id', '=', 'incoming_stocks.supplier_id')
                ->whereDate('incoming_stocks.tanggal_faktur', '>=', $startDate)
                ->whereDate('incoming_stocks.tanggal_faktur', '<=', $endDate);

            if (!empty($supplierId) && $supplierId !== 'all') {
                $fakturQuery->where('incoming_stocks.supplier_id', $supplierId);
            }

            if (!empty($search)) {
                $fakturQuery->where(function ($q) use ($search) {
                    $q->where('incoming_stocks.faktur_no', 'like', "%{$search}%")
                      ->orWhere('suppliers.nama_pbf', 'like', "%{$search}%")
                      ->orWhereExists(function ($sub) use ($search) {
                          $sub->select(DB::raw(1))
                              ->from('medicines')
                              ->whereColumn('medicines.id', 'incoming_stocks.medicine_id')
                              ->where('medicines.nama_obat', 'like', "%{$search}%");
                      });
                });
            }

            $fakturAgg = $fakturQuery->selectRaw("
                incoming_stocks.faktur_no,
                incoming_stocks.supplier_id,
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
            )->orderBy('incoming_stocks.tanggal_faktur', 'desc')
             ->orderBy('incoming_stocks.faktur_no', 'desc');

            $purchases = $fakturAgg->paginate(15)->withQueryString();
        }

        return Inertia::render('Control/Admin/PurchasesReport', [
            'purchases' => $purchases,
            'summary' => fn () => $summary,
            'suppliers' => fn () => Cache::remember('active_suppliers_list', 86400, fn() => Supplier::active()->select(['id', 'nama_pbf'])->orderBy('nama_pbf')->get()),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'supplier_id' => $supplierId ?? '',
                'search' => $search,
                'view_mode' => $viewMode,
            ]
        ]);
    }

    /**
     * AJAX endpoint untuk melihat detail rincian item obat per faktur
     */
    public function fakturItems(Request $request)
    {
        $fakturNo = $request->query('faktur_no');
        if (!$fakturNo) {
            return response()->json([]);
        }

        $items = IncomingStock::with('medicine:id,nama_obat,kategori,satuan_stok')
            ->where('faktur_no', $fakturNo)
            ->get([
                'id', 'faktur_no', 'medicine_id', 'batch_no', 'expired_date',
                'qty_masuk', 'satuan_input', 'harga_beli_satuan', 'diskon_persen',
                'jumlah_harga', 'ppn_persen'
            ]);

        return response()->json($items);
    }
}

