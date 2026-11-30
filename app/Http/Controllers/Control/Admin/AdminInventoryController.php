<?php

namespace App\Http\Controllers\Control\Admin;

use App\Http\Controllers\Controller;
use App\Models\Control\AuditTrail;
use App\Models\Control\CompoundedProduct;
use App\Models\Control\IncomingStock;
use App\Models\Control\InventoryLoss;
use App\Models\Control\Medicine;
use App\Models\Control\RawMaterialStock;
use App\Models\Control\ReturnForm;
use App\Models\Control\Setting;
use App\Models\Control\StockLog;
use App\Models\Control\Supplier;
use App\Models\Control\WarehouseInventory;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminInventoryController extends Controller
{
    public function returns(Request $request)
    {
        $search = $request->query('search');
        $date = $request->query('date');
        $timeFilter = $request->query('time_filter', 'all');
        $supplierId = $request->query('supplier_id');

        $query = ReturnForm::select([
            'id', 'incoming_stock_id', 'supplier_id', 'qty_retur', 
            'alasan_retur', 'status', 'created_by', 'created_at'
        ])->with([
            'incomingStock:id,faktur_no,medicine_id,batch_no',
            'incomingStock.medicine:id,nama_obat,kode_obat,satuan_stok',
            'supplier:id,nama_pbf',
            'creator:id,name'
        ]);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $supplierId);
        }

        if ($timeFilter === 'today') {
            $query->whereBetween('created_at', [today()->startOfDay(), today()->endOfDay()]);
        } elseif ($timeFilter === 'month') {
            $query->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);
        } elseif ($request->filled('date')) {
            $query->whereBetween('created_at', [
                date('Y-m-d 00:00:00', strtotime($date)), 
                date('Y-m-d 23:59:59', strtotime($date))
            ]);
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($search) {
                $cleanedId = preg_replace('/[^0-9]/', '', $search);
                if (!empty($cleanedId)) {
                    $q->orWhere('id', (int) $cleanedId);
                }
                $q->orWhere('alasan_retur', 'like', "%{$search}%")
                  ->orWhereHas('supplier', function ($sq) use ($search) {
                      $sq->where('nama_pbf', 'like', "%{$search}%");
                  })
                  ->orWhereHas('incomingStock.medicine', function ($mq) use ($search) {
                      $mq->where('nama_obat', 'like', "%{$search}%")
                         ->orWhere('kode_obat', 'like', "%{$search}%");
                  })
                  ->orWhereHas('incomingStock', function ($iq) use ($search) {
                      $iq->where('faktur_no', 'like', "%{$search}%")
                         ->orWhere('batch_no', 'like', "%{$search}%");
                  });
            });
        }

        $returns = $query->latest()
            ->paginate(15)
            ->withQueryString();

        // 1 Single lightweight aggregate query instead of 5 separate full scans
        $statsRow = DB::table('return_forms')
            ->selectRaw('
                COUNT(*) as total,
                COUNT(CASE WHEN created_at >= ? AND created_at <= ? THEN 1 END) as this_month,
                COUNT(CASE WHEN created_at >= ? AND created_at <= ? THEN 1 END) as today,
                COALESCE(SUM(qty_retur), 0) as total_units,
                COUNT(DISTINCT supplier_id) as unique_suppliers
            ', [
                now()->startOfMonth(), 
                now()->endOfMonth(), 
                today()->startOfDay(), 
                today()->endOfDay()
            ])
            ->first();

        $stats = [
            'total' => (int) ($statsRow->total ?? 0),
            'this_month' => (int) ($statsRow->this_month ?? 0),
            'today' => (int) ($statsRow->today ?? 0),
            'total_units' => (int) ($statsRow->total_units ?? 0),
            'unique_suppliers' => (int) ($statsRow->unique_suppliers ?? 0),
        ];

        $activeTab = in_array($request->query('tab'), ['returns', 'disposal'], true)
            ? $request->query('tab')
            : 'returns';

        return Inertia::render('Control/Admin/Returns', [
            'activeTab' => $activeTab,
            'returns' => $returns,
            'stats' => $stats,
            'suppliers' => fn () => Supplier::select(['id', 'nama_pbf'])->orderBy('nama_pbf')->get(),
            'activeIncomingStocks' => fn () => IncomingStock::select([
                    'id', 'faktur_no', 'supplier_id', 'medicine_id', 'batch_no', 
                    'expired_date', 'qty_converted', 'satuan_input', 'mid_unit',
                    'unit_conversion_factor', 'mid_to_big_ratio', 'small_to_mid_ratio'
                ])
                ->with([
                    'medicine:id,nama_obat,satuan_stok', 
                    'supplier:id,nama_pbf'
                ])
                ->where('qty_converted', '>', 0)
                ->whereIn('status_gate', ['pending_admin_verify', 'pending_admin_final', 'active'])
                ->orderBy('created_at', 'desc')
                ->get(),
            'disposalStats' => fn () => $this->getDisposalStats(),
            'disposalBatches' => fn () => $this->getDisposalBatches(),
            'destructionLogs' => fn () => $this->getGroupedDestructionLogs(),
            'filters' => [
                'search' => $search ?? '',
                'date' => $date ?? '',
                'time_filter' => $timeFilter,
                'supplier_id' => $supplierId ?? '',
            ],
        ]);
    }

    private function getDisposalStats(): array
    {
        $todayDate = today()->toDateString();
        $horizonDate = today()->addDays(90)->toDateString();

        $wi = DB::table('warehouse_inventories')
            ->where('stock_on_hand', '>', 0)
            ->selectRaw("
                COUNT(CASE WHEN status = 'active' AND is_frozen = 0 AND expired_date IS NOT NULL AND DATE(expired_date) <= ? THEN 1 END) as expired_count,
                COUNT(CASE WHEN status = 'active' AND is_frozen = 0 AND expired_date IS NOT NULL AND DATE(expired_date) > ? AND DATE(expired_date) <= ? THEN 1 END) as near_count,
                COUNT(CASE WHEN status = 'pending_destruction' THEN 1 END) as quarantined_count
            ", [$todayDate, $todayDate, $horizonDate])
            ->first();

        $rm = DB::table('raw_material_stocks')
            ->where('stock_on_hand', '>', 0)
            ->selectRaw("
                COUNT(CASE WHEN status = 'active' AND is_frozen = 0 AND expired_date IS NOT NULL AND DATE(expired_date) <= ? THEN 1 END) as expired_count,
                COUNT(CASE WHEN status = 'active' AND is_frozen = 0 AND expired_date IS NOT NULL AND DATE(expired_date) > ? AND DATE(expired_date) <= ? THEN 1 END) as near_count,
                COUNT(CASE WHEN status = 'pending_destruction' THEN 1 END) as quarantined_count
            ", [$todayDate, $todayDate, $horizonDate])
            ->first();

        $cpExpired = CompoundedProduct::where('status', 'active')
            ->where('qty_hasil', '>', 0)
            ->whereNotNull('bud_date')
            ->whereDate('bud_date', '<=', $todayDate)
            ->count();

        $destroyedCount = (int) DB::table('inventory_losses')
            ->whereIn('tipe_loss', ['expired_destruction', 'bud_destruction', 'damaged_destruction'])
            ->selectRaw("COUNT(DISTINCT COALESCE(bap_number, CONCAT('BAP-', id))) as doc_count")
            ->value('doc_count');

        return [
            'expired_count' => (int) ($wi->expired_count ?? 0) + (int) ($rm->expired_count ?? 0) + $cpExpired,
            'near_expired_count' => (int) ($wi->near_count ?? 0) + (int) ($rm->near_count ?? 0),
            'quarantined_count' => (int) ($wi->quarantined_count ?? 0) + (int) ($rm->quarantined_count ?? 0),
            'destroyed_count' => $destroyedCount,
        ];
    }

    private function getGroupedDestructionLogs()
    {
        $types = ['expired_destruction', 'bud_destruction', 'damaged_destruction'];

        $paginator = DB::table('inventory_losses')
            ->whereIn('tipe_loss', $types)
            ->selectRaw("COALESCE(bap_number, CONCAT('BAP-', id)) as bap_key, MIN(id) as first_id, MAX(id) as latest_id")
            ->groupBy('bap_key')
            ->orderByDesc('latest_id')
            ->paginate(10, ['*'], 'bap_page')
            ->withQueryString();

        $keys = $paginator->getCollection()->pluck('bap_key')->all();
        $rowsByKey = collect();

        if (!empty($keys)) {
            $rowsByKey = InventoryLoss::select([
                    'id', 'bap_number', 'tipe_loss', 'medicine_id', 'raw_material_id',
                    'compounded_product_id', 'batch_no', 'expired_date', 'qty_lost',
                    'unit', 'destruction_method', 'witness_name', 'reason', 'notes',
                    'user_id', 'created_at',
                ])
                ->with([
                    'medicine:id,nama_obat,kode_obat,classification,satuan_stok',
                    'rawMaterial:id,nama_bahan,kode_bahan,golongan_bahan,satuan_dasar_penggunaan',
                    'compoundedProduct:id,nama_produk,batch_no,satuan',
                    'user:id,name',
                ])
                ->whereIn('tipe_loss', $types)
                ->whereIn(DB::raw("COALESCE(bap_number, CONCAT('BAP-', id))"), $keys)
                ->orderBy('id')
                ->get()
                ->groupBy(fn ($r) => $r->bap_number ?: ('BAP-' . $r->id));
        }

        $paginator->setCollection(
            $paginator->getCollection()->map(function ($group) use ($rowsByKey) {
                $groupRows = $rowsByKey->get($group->bap_key, collect());
                $first = $groupRows->first();

                return [
                    'id' => (int) $group->first_id,
                    'bap_number' => $first?->bap_number ?: $group->bap_key,
                    'created_at' => $first?->created_at?->toIso8601String(),
                    'items_count' => $groupRows->count(),
                    'destruction_method' => $first?->destruction_method,
                    'reason' => $first?->reason,
                    'witness_name' => $first?->witness_name,
                    'user_name' => $first?->user?->name,
                    'items' => $groupRows->map(fn ($r) => [
                        'id' => $r->id,
                        'item_name' => $r->medicine?->nama_obat ?? $r->rawMaterial?->nama_bahan ?? $r->compoundedProduct?->nama_produk ?? '-',
                        'batch_no' => $r->batch_no ?: '-',
                        'expired_date' => $r->expired_date?->format('Y-m-d'),
                        'qty_lost' => (float) $r->qty_lost,
                        'unit' => $r->unit ?: ($r->medicine?->satuan_stok ?? $r->rawMaterial?->satuan_dasar_penggunaan ?? $r->compoundedProduct?->satuan ?? 'Unit'),
                    ])->values()->all(),
                ];
            })
        );

        return $paginator;
    }

    private function getDisposalBatches(): array
    {
        $today = today();
        $horizon = today()->addDays(90);
        $budHorizon = today()->addDays(7);
        $batches = [];

        $medBatches = WarehouseInventory::select([
                'id', 'incoming_stock_id', 'medicine_id', 'batch_no', 'expired_date',
                'stock_on_hand', 'status', 'location_type', 'location_id',
            ])
            ->with([
                'medicine:id,nama_obat,kode_obat,kfa_code,barcode,satuan_stok,classification',
                'kasir:id,name',
                'incomingStock:id,faktur_no,supplier_id',
            ])
            ->where('stock_on_hand', '>', 0)
            ->where(function ($q) use ($horizon) {
                $q->where('status', 'pending_destruction')
                  ->orWhere(function ($q2) use ($horizon) {
                      $q2->where('status', 'active')
                         ->whereNotNull('expired_date')
                         ->whereDate('expired_date', '<=', $horizon);
                  });
            })
            ->orderBy('expired_date', 'asc')
            ->limit(200)
            ->get();

        foreach ($medBatches as $wi) {
            $ed = $wi->expired_date ? Carbon::parse($wi->expired_date) : null;
            $daysLeft = $ed ? $today->diffInDays($ed->copy()->startOfDay(), false) : null;
            $batches[] = [
                'source_type' => 'medicine_batch',
                'batch_id' => $wi->id,
                'item_name' => $wi->medicine?->nama_obat ?? 'Obat',
                'item_code' => $wi->medicine?->kode_obat ?: ($wi->medicine?->kfa_code ?: ($wi->medicine?->barcode ?: 'OBAT JADI')),
                'classification' => $wi->medicine?->classification ?? 'bebas',
                'batch_no' => $wi->batch_no ?: '-',
                'expired_date' => $ed?->format('Y-m-d'),
                'days_left' => $daysLeft,
                'stock_on_hand' => (float) $wi->stock_on_hand,
                'unit' => $wi->medicine?->satuan_stok ?? 'Unit',
                'location_label' => $wi->location_type === 'kasir'
                    ? ('Kasir: ' . ($wi->kasir?->name ?? 'Kasir'))
                    : 'Gudang Utama',
                'status' => $wi->status,
                'is_expired' => $daysLeft !== null && $daysLeft <= 0,
                'is_quarantined' => $wi->status === 'pending_destruction',
                'incoming_stock_id' => $wi->incoming_stock_id,
                'supplier_id' => $wi->incomingStock?->supplier_id,
            ];
        }

        $rmBatches = RawMaterialStock::select([
                'id', 'raw_material_id', 'batch_no', 'expired_date', 'stock_on_hand', 'status',
            ])
            ->with(['rawMaterial:id,nama_bahan,kode_bahan,satuan_dasar_penggunaan,golongan_bahan'])
            ->where('stock_on_hand', '>', 0)
            ->where(function ($q) use ($horizon) {
                $q->where('status', 'pending_destruction')
                  ->orWhere(function ($q2) use ($horizon) {
                      $q2->where('status', 'active')
                         ->whereNotNull('expired_date')
                         ->whereDate('expired_date', '<=', $horizon);
                  });
            })
            ->orderBy('expired_date', 'asc')
            ->limit(200)
            ->get();

        foreach ($rmBatches as $rms) {
            $ed = $rms->expired_date ? Carbon::parse($rms->expired_date) : null;
            $daysLeft = $ed ? $today->diffInDays($ed->copy()->startOfDay(), false) : null;
            $batches[] = [
                'source_type' => 'raw_material_batch',
                'batch_id' => $rms->id,
                'item_name' => $rms->rawMaterial?->nama_bahan ?? 'Bahan Baku',
                'item_code' => $rms->rawMaterial?->kode_bahan ?? '-',
                'classification' => strtolower($rms->rawMaterial?->golongan_bahan ?? 'bebas'),
                'batch_no' => $rms->batch_no ?: '-',
                'expired_date' => $ed?->format('Y-m-d'),
                'days_left' => $daysLeft,
                'stock_on_hand' => (float) $rms->stock_on_hand,
                'unit' => $rms->rawMaterial?->satuan_dasar_penggunaan ?? 'Gram',
                'location_label' => 'Lab / Bahan Baku',
                'status' => $rms->status,
                'is_expired' => $daysLeft !== null && $daysLeft <= 0,
                'is_quarantined' => $rms->status === 'pending_destruction',
                'incoming_stock_id' => null,
                'supplier_id' => null,
            ];
        }

        $compProducts = CompoundedProduct::select([
                'id', 'nama_produk', 'batch_no', 'bud_date', 'qty_hasil', 'satuan', 'status',
            ])
            ->where('status', 'active')
            ->where('qty_hasil', '>', 0)
            ->whereNotNull('bud_date')
            ->whereDate('bud_date', '<=', $budHorizon)
            ->orderBy('bud_date', 'asc')
            ->limit(200)
            ->get();

        foreach ($compProducts as $cp) {
            $bud = $cp->bud_date ? Carbon::parse($cp->bud_date) : null;
            $daysLeft = $bud ? $today->diffInDays($bud->copy()->startOfDay(), false) : null;
            $batches[] = [
                'source_type' => 'compounded_product',
                'batch_id' => $cp->id,
                'item_name' => $cp->nama_produk,
                'item_code' => 'PRODUK RACIKAN',
                'classification' => '',
                'batch_no' => $cp->batch_no ?: '-',
                'expired_date' => $bud?->format('Y-m-d'),
                'days_left' => $daysLeft,
                'stock_on_hand' => (float) $cp->qty_hasil,
                'unit' => $cp->satuan ?: 'Paket',
                'location_label' => 'Etalase Racikan',
                'status' => $cp->status,
                'is_expired' => $daysLeft !== null && $daysLeft <= 0,
                'is_quarantined' => false,
                'incoming_stock_id' => null,
                'supplier_id' => null,
            ];
        }

        usort($batches, fn ($a, $b) => strcmp($a['expired_date'] ?? '9999-12-31', $b['expired_date'] ?? '9999-12-31'));

        return $batches;
    }

    public function quarantineBatch(Request $request)
    {
        $v = $request->validate([
            'source_type' => 'required|in:medicine_batch,raw_material_batch',
            'batch_id' => 'required|integer',
            'action' => 'required|in:quarantine,restore',
            'notes' => 'nullable|string|max:255',
        ]);

        return DB::transaction(function () use ($v, $request) {
            $isRestore = $v['action'] === 'restore';
            $targetStatus = $isRestore ? 'active' : 'pending_destruction';

            if ($v['source_type'] === 'medicine_batch') {
                $batch = WarehouseInventory::with('medicine')->lockForUpdate()->findOrFail($v['batch_id']);
                if ($isRestore && $batch->expired_date && Carbon::parse($batch->expired_date)->startOfDay()->lte(today())) {
                    return redirect()->back()->with('error', 'Batch yang sudah kedaluwarsa tidak dapat dikembalikan ke stok aktif.');
                }
                $batch->status = $targetStatus;
                if (!empty($v['notes'])) {
                    $batch->notes = $v['notes'];
                }
                $batch->save();
                $batch->medicine?->recalculateStock();
                $itemLabel = ($batch->medicine?->nama_obat ?? 'Obat') . " (Batch {$batch->batch_no})";
                $modelClass = WarehouseInventory::class;
            } else {
                $batch = RawMaterialStock::with('rawMaterial')->lockForUpdate()->findOrFail($v['batch_id']);
                if ($isRestore && $batch->expired_date && Carbon::parse($batch->expired_date)->startOfDay()->lte(today())) {
                    return redirect()->back()->with('error', 'Batch yang sudah kedaluwarsa tidak dapat dikembalikan ke stok aktif.');
                }
                $batch->status = $targetStatus;
                if (!empty($v['notes'])) {
                    $batch->notes = $v['notes'];
                }
                $batch->save();
                $batch->rawMaterial?->recalculateStock();
                $itemLabel = ($batch->rawMaterial?->nama_bahan ?? 'Bahan Baku') . " (Batch {$batch->batch_no})";
                $modelClass = RawMaterialStock::class;
            }

            AuditTrail::log(
                $request->user()->id,
                $isRestore ? 'RESTORE_QUARANTINE_BATCH' : 'QUARANTINE_BATCH',
                ($isRestore ? 'Mengembalikan batch dari karantina: ' : 'Memindahkan batch ke karantina ED: ') . $itemLabel,
                $modelClass,
                $batch->id
            );

            return redirect()->back()->with('success', $isRestore
                ? "Batch {$itemLabel} berhasil dipulihkan ke stok aktif."
                : "Batch {$itemLabel} dipindahkan ke status Karantina.");
        });
    }

    public function destroyBatch(Request $request)
    {
        // Normalize single-item payload to items[] so both 1-item & multi-select use 1 path
        if (!$request->has('items') && $request->filled('source_type')) {
            $request->merge([
                'items' => [[
                    'source_type' => $request->input('source_type'),
                    'batch_id' => $request->input('batch_id'),
                    'qty_destroy' => $request->input('qty_destroy'),
                ]],
            ]);
        }

        $v = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.source_type' => 'required|in:medicine_batch,raw_material_batch,compounded_product',
            'items.*.batch_id' => 'required|integer',
            'items.*.qty_destroy' => 'required|numeric|min:0.01',
            'destruction_method' => 'required|string|max:150',
            'witness_name' => 'required|string|max:150',
            'reason' => 'required|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        return DB::transaction(function () use ($v, $request) {
            $bapNumber = InventoryLoss::generateBapNumber();
            $userId = (int) $request->user()->id;
            $firstLoss = null;
            $labels = [];

            foreach ($v['items'] as $itemData) {
                $qtyDestroy = (float) $itemData['qty_destroy'];
                $sourceType = $itemData['source_type'];
                $batchId = (int) $itemData['batch_id'];

                if ($sourceType === 'medicine_batch') {
                    $wi = WarehouseInventory::with(['medicine', 'incomingStock'])->lockForUpdate()->findOrFail($batchId);
                    if ((float) $wi->stock_on_hand < $qtyDestroy) {
                        $medName = $wi->medicine?->nama_obat ?? 'Obat';
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'items' => "Jumlah pemusnahan {$medName} (Batch {$wi->batch_no}) melebihi sisa stok ({$wi->stock_on_hand}).",
                        ]);
                    }

                    $unit = $wi->medicine?->satuan_stok ?? 'Unit';
                    $loss = InventoryLoss::create([
                        'tipe_loss' => 'expired_destruction',
                        'bap_number' => $bapNumber,
                        'medicine_id' => $wi->medicine_id,
                        'warehouse_inventory_id' => $wi->id,
                        'batch_no' => $wi->batch_no,
                        'expired_date' => $wi->expired_date,
                        'qty_lost' => $qtyDestroy,
                        'unit' => $unit,
                        'reason' => $v['reason'],
                        'destruction_method' => $v['destruction_method'],
                        'witness_name' => $v['witness_name'],
                        'notes' => $v['notes'] ?? null,
                        'user_id' => $userId,
                        'status' => 'approved',
                    ]);

                    $qtyBefore = (float) ($wi->medicine?->stok_total ?? 0);
                    $wi->setMutationContext('destruction', $loss, "Pemusnahan {$bapNumber}: {$v['reason']}");
                    $wi->stock_on_hand = round(max(0, (float) $wi->stock_on_hand - $qtyDestroy), 2);
                    if ($wi->stock_on_hand <= 0) {
                        $wi->stock_on_hand = 0;
                        $wi->status = 'pending_destruction';
                    }
                    $wi->save();

                    if ($wi->incomingStock) {
                        $wi->incomingStock->qty_converted = max(0, (int) round($wi->incomingStock->qty_converted - $qtyDestroy));
                        $wi->incomingStock->saveQuietly();
                    }

                    $wi->medicine?->recalculateStock();
                    $qtyAfter = (float) ($wi->medicine?->fresh()?->stok_total ?? max(0, $qtyBefore - $qtyDestroy));

                    StockLog::create([
                        'medicine_id' => $wi->medicine_id,
                        'action' => 'PEMUSNAHAN_ED',
                        'qty_before' => $qtyBefore,
                        'qty_after' => $qtyAfter,
                        'change_amount' => -$qtyDestroy,
                        'reason' => "Pemusnahan {$bapNumber}: {$v['reason']}",
                        'user_id' => $userId,
                    ]);
                    $labels[] = ($wi->medicine?->nama_obat ?? 'Obat') . " ({$qtyDestroy} {$unit})";
                } elseif ($sourceType === 'raw_material_batch') {
                    $rms = RawMaterialStock::with('rawMaterial')->lockForUpdate()->findOrFail($batchId);
                    if ((float) $rms->stock_on_hand < $qtyDestroy) {
                        $rmName = $rms->rawMaterial?->nama_bahan ?? 'Bahan Baku';
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'items' => "Jumlah pemusnahan {$rmName} (Batch {$rms->batch_no}) melebihi sisa stok ({$rms->stock_on_hand}).",
                        ]);
                    }

                    $unit = $rms->rawMaterial?->satuan_dasar_penggunaan ?? 'Gram';
                    $loss = InventoryLoss::create([
                        'tipe_loss' => 'expired_destruction',
                        'bap_number' => $bapNumber,
                        'raw_material_id' => $rms->raw_material_id,
                        'raw_material_stock_id' => $rms->id,
                        'batch_no' => $rms->batch_no,
                        'expired_date' => $rms->expired_date,
                        'qty_lost' => $qtyDestroy,
                        'unit' => $unit,
                        'reason' => $v['reason'],
                        'destruction_method' => $v['destruction_method'],
                        'witness_name' => $v['witness_name'],
                        'notes' => $v['notes'] ?? null,
                        'user_id' => $userId,
                        'status' => 'approved',
                    ]);

                    $qtyBefore = (float) ($rms->rawMaterial?->stok_total ?? 0);
                    $rms->setMutationContext('destruction', $loss, "Pemusnahan {$bapNumber}: {$v['reason']}");
                    $rms->stock_on_hand = round(max(0, (float) $rms->stock_on_hand - $qtyDestroy), 2);
                    if ($rms->stock_on_hand <= 0) {
                        $rms->stock_on_hand = 0;
                        $rms->status = 'destroyed';
                    }
                    $rms->save();

                    $rms->rawMaterial?->recalculateStock();
                    $qtyAfter = (float) ($rms->rawMaterial?->fresh()?->stok_total ?? max(0, $qtyBefore - $qtyDestroy));

                    StockLog::create([
                        'raw_material_id' => $rms->raw_material_id,
                        'action' => 'PEMUSNAHAN_ED',
                        'qty_before' => $qtyBefore,
                        'qty_after' => $qtyAfter,
                        'change_amount' => -$qtyDestroy,
                        'reason' => "Pemusnahan {$bapNumber}: {$v['reason']}",
                        'user_id' => $userId,
                    ]);
                    $labels[] = ($rms->rawMaterial?->nama_bahan ?? 'Bahan Baku') . " ({$qtyDestroy} {$unit})";
                } else {
                    $cp = CompoundedProduct::with('submission')->lockForUpdate()->findOrFail($batchId);
                    if ((float) $cp->qty_hasil < $qtyDestroy) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'items' => "Jumlah pemusnahan {$cp->nama_produk} (Batch {$cp->batch_no}) melebihi sisa stok ({$cp->qty_hasil}).",
                        ]);
                    }

                    $unit = $cp->satuan ?: 'Paket';
                    $loss = InventoryLoss::create([
                        'tipe_loss' => 'bud_destruction',
                        'bap_number' => $bapNumber,
                        'compounded_product_id' => $cp->id,
                        'batch_no' => $cp->batch_no,
                        'expired_date' => $cp->bud_date,
                        'qty_lost' => $qtyDestroy,
                        'unit' => $unit,
                        'reason' => $v['reason'],
                        'destruction_method' => $v['destruction_method'],
                        'witness_name' => $v['witness_name'],
                        'notes' => $v['notes'] ?? null,
                        'user_id' => $userId,
                        'status' => 'approved',
                    ]);

                    $cp->qty_hasil = round(max(0, (float) $cp->qty_hasil - $qtyDestroy), 2);
                    if ($cp->qty_hasil <= 0) {
                        $cp->qty_hasil = 0;
                        $cp->status = 'destroyed';
                        if ($cp->submission) {
                            $cp->submission->update(['status' => 'destroyed']);
                        }
                    }
                    $cp->save();
                    $labels[] = "{$cp->nama_produk} ({$qtyDestroy} {$unit})";
                }

                $firstLoss ??= $loss;
            }

            $itemCount = count($labels);
            AuditTrail::log(
                $userId,
                'DESTROY_EXPIRED_STOCK',
                "Pemusnahan stok ({$bapNumber}, {$itemCount} item): " . implode('; ', $labels) . " [{$v['destruction_method']}]",
                InventoryLoss::class,
                $firstLoss?->id
            );

            return redirect()->back()
                ->with('success', "Pemusnahan {$itemCount} item berhasil dicatat dengan No. BAP {$bapNumber}.")
                ->with('bap_loss_id', $firstLoss?->id);
        });
    }

    public function exportBapPdf(InventoryLoss $loss)
    {
        $relations = [
            'medicine:id,nama_obat,kode_obat,kfa_code,barcode,classification,satuan_stok',
            'rawMaterial:id,nama_bahan,kode_bahan,golongan_bahan,satuan_dasar_penggunaan',
            'compoundedProduct:id,nama_produk,batch_no,bud_date,satuan',
            'user:id,name',
        ];

        $loss->load($relations);
        $items = $loss->bap_number
            ? InventoryLoss::with($relations)->where('bap_number', $loss->bap_number)->orderBy('id')->get()
            : collect([$loss]);

        $pdf = Pdf::loadView('exports.bap-destruction-pdf', [
            'loss' => $loss,
            'items' => $items,
            'settings' => Setting::current(),
            'logoKinanthi' => $this->getLogoBase64('logo'),
            'logoKemenkes' => $this->getLogoBase64('kemenkes'),
            'printedAt' => Carbon::now('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB',
            'dateNow' => Carbon::now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y'),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream(($loss->bap_number ?: 'BAP-' . $loss->id) . '.pdf');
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

    public function storeReturn(Request $request)
    {
        $v = $request->validate([
            'incoming_stock_id' => 'required|exists:incoming_stocks,id',
            'qty_retur' => 'required|integer|min:1',
            'alasan_retur' => 'required|string|max:255',
        ]);

        return DB::transaction(function () use ($v, $request) {
            $incomingStock = IncomingStock::with('medicine')->findOrFail($v['incoming_stock_id']);

            if ($incomingStock->qty_converted < $v['qty_retur']) {
                return redirect()->back()->with('error', 'Kuantitas retur melebihi sisa stok di faktur.');
            }

            // Create Return Form
            $returnForm = ReturnForm::create([
                'incoming_stock_id' => $incomingStock->id,
                'supplier_id' => $incomingStock->supplier_id,
                'qty_retur' => $v['qty_retur'],
                'alasan_retur' => $v['alasan_retur'],
                'status' => 'sent', // Langsung dikirim berdasarkan existing status flow
                'created_by' => $request->user()->id,
            ]);

            // Deduct Incoming Stock quantities (Katalog Faktur)
            $qty_terkecil = $v['qty_retur'];
            $incomingStock->qty_converted -= $qty_terkecil;
            if ($incomingStock->qty_fisik_verify !== null && $incomingStock->qty_fisik_verify >= $qty_terkecil) {
                $incomingStock->qty_fisik_verify -= $qty_terkecil;
            }
            $incomingStock->save();

            // Deduct Warehouse Inventory (Kasir & Gudang sync)
            $remainingRetur = $qty_terkecil;
            $inventories = WarehouseInventory::where('incoming_stock_id', $incomingStock->id)
                ->where('stock_on_hand', '>', 0)
                ->orderByRaw("CASE WHEN location_type = 'gudang' THEN 0 ELSE 1 END")
                ->get();

            foreach ($inventories as $wi) {
                if ($remainingRetur <= 0) break;
                $deductAmount = min((float) $wi->stock_on_hand, $remainingRetur);
                $wi->setMutationContext('return', $returnForm, 'Retur ke Supplier: ' . $v['alasan_retur']);
                $wi->stock_on_hand = round((float) $wi->stock_on_hand - $deductAmount, 2);
                $wi->save();
                $remainingRetur -= $deductAmount;
            }

            // Recalculate medicine total
            if ($incomingStock->medicine) {
                $incomingStock->medicine->recalculateStock();
            }

            AuditTrail::log(
                $request->user()->id,
                'RETURN_SUPPLIER',
                "Retur obat " . ($incomingStock->medicine ? $incomingStock->medicine->nama_obat : 'Unknown') . " sejumlah {$qty_terkecil} ke supplier",
                ReturnForm::class,
                $returnForm->id
            );

            return redirect()->back()->with('success', 'Retur ke supplier berhasil diproses dan stok telah disesuaikan.');
        });
    }

    public function distribution(Request $request)
    {
        $kasirs = User::where('role', 'kasir')->select(['id', 'name'])->get();
        $selectedKasirId = $request->query('kasir_id');
        if (!$selectedKasirId && $kasirs->isNotEmpty()) {
            $selectedKasirId = $kasirs->first()->id;
        }
        
        $medicines = [];

        if ($selectedKasirId) {
            $hasStockScope = function($q) use ($selectedKasirId) {
                $q->where('stock_on_hand', '>', 0)
                  ->where('status', 'active')
                  ->where('is_frozen', false)
                  ->where(function($sq) use ($selectedKasirId) {
                      $sq->where('location_type', 'gudang')
                         ->orWhere(function($ssq) use ($selectedKasirId) {
                             $ssq->where('location_type', 'kasir')->where('location_id', $selectedKasirId);
                         });
                  });
            };

            // Select only necessary medicine columns (avoid hydrating unused bloat)
            $query = Medicine::select([
                'id',
                'nama_obat',
                'kode_obat',
                'barcode',
                'foto_obat',
                'satuan_stok',
                'base_unit',
                'satuan_besar',
                'rasio_konversi',
                'classification',
                'kategori',
                'selling_price',
            ])
            ->with([
                'latestIncomingStock' => fn($q) => $q->select([
                    'incoming_stocks.id',
                    'incoming_stocks.medicine_id',
                    'incoming_stocks.satuan_input',
                    'incoming_stocks.mid_unit',
                    'incoming_stocks.mid_to_big_ratio',
                    'incoming_stocks.small_to_mid_ratio',
                    'incoming_stocks.unit_conversion_factor',
                ]),
                'warehouseInventories' => function($q) use ($selectedKasirId) {
                    $q->where('stock_on_hand', '>', 0)
                      ->where('status', 'active')
                      ->where('is_frozen', false)
                      ->where(function($sq) use ($selectedKasirId) {
                          $sq->where('location_type', 'gudang')
                             ->orWhere(function($ssq) use ($selectedKasirId) {
                                 $ssq->where('location_type', 'kasir')->where('location_id', $selectedKasirId);
                             });
                      })
                      ->select(['id', 'medicine_id', 'location_type', 'location_id', 'stock_on_hand', 'expired_date']);
                }
            ])
            ->whereHas('warehouseInventories', $hasStockScope);

            $medicinesCollection = $query->orderBy('nama_obat', 'asc')->get();

            // Map and reduce payload footprint
            $today = Carbon::today();
            $medicinesCollection->transform(function ($medicine) use ($today) {
                $gudangInventories = $medicine->warehouseInventories->where('location_type', 'gudang');
                $validGudang = $gudangInventories->filter(fn ($inv) => !$inv->expired_date || Carbon::parse($inv->expired_date)->startOfDay()->gt($today));
                $expiredGudang = $gudangInventories->filter(fn ($inv) => $inv->expired_date && Carbon::parse($inv->expired_date)->startOfDay()->lte($today));

                $gudangStock = (float) $validGudang->sum('stock_on_hand');
                $expiredGudangStock = (float) $expiredGudang->sum('stock_on_hand');
                $kasirStock = (float) $medicine->warehouseInventories->where('location_type', 'kasir')->sum('stock_on_hand');

                $nearestExp = $validGudang->whereNotNull('expired_date')->min('expired_date');
                $medicine->nearest_expired_date = $nearestExp ? Carbon::parse($nearestExp)->format('Y-m-d') : null;
                $medicine->is_near_expired = $nearestExp ? $today->diffInDays(Carbon::parse($nearestExp)->startOfDay(), false) <= 90 : false;
                $medicine->expired_gudang_stock = $expiredGudangStock;
                $medicine->has_only_expired_stock = $gudangStock <= 0 && $kasirStock <= 0 && $expiredGudangStock > 0;
                
                $satuanTerkecil = $medicine->satuan_stok ?: ($medicine->base_unit ?: 'Pcs');
                $medicine->stok_gudang = $gudangStock;
                $medicine->stok_kasir = $kasirStock;
                $medicine->satuan_terkecil = $satuanTerkecil;
                
                // Kemasan format
                $latestIncoming = $medicine->latestIncomingStock;
                $kemasan = $satuanTerkecil;
                if ($latestIncoming) {
                    if ($latestIncoming->satuan_input && $latestIncoming->mid_unit && $latestIncoming->small_to_mid_ratio > 0) {
                        $kemasan = "1 {$latestIncoming->satuan_input} = {$latestIncoming->mid_to_big_ratio} {$latestIncoming->mid_unit} × {$latestIncoming->small_to_mid_ratio} {$satuanTerkecil}";
                    } elseif ($latestIncoming->satuan_input && $latestIncoming->unit_conversion_factor > 1) {
                        $kemasan = "1 {$latestIncoming->satuan_input} = {$latestIncoming->unit_conversion_factor} {$satuanTerkecil}";
                    } elseif ($latestIncoming->satuan_input && strtolower($latestIncoming->satuan_input) !== strtolower($satuanTerkecil)) {
                        $kemasan = "{$latestIncoming->satuan_input} / {$satuanTerkecil}";
                    }
                } elseif ($medicine->satuan_besar && $medicine->rasio_konversi > 1) {
                    $kemasan = "1 {$medicine->satuan_besar} = {$medicine->rasio_konversi} {$satuanTerkecil}";
                }
                $medicine->kemasan = $kemasan;
                
                // Prune raw relation collections to trim network transfer
                unset($medicine->warehouseInventories);
                unset($medicine->latestIncomingStock);

                return $medicine;
            });

            $medicines = $medicinesCollection;
        }

        return Inertia::render('Control/Admin/Distribution', [
            'kasirs' => $kasirs,
            'selectedKasirId' => $selectedKasirId ? (int) $selectedKasirId : null,
            'medicines' => $medicines,
        ]);
    }

    public function processDistribution(Request $request)
    {
        $v = $request->validate([
            'kasir_id' => 'required|exists:users,id',
            'items' => 'required|array|min:1',
            'items.*.medicine_id' => 'required|exists:medicines,id',
            'items.*.action' => 'required|in:transfer,return',
            'items.*.quantity' => 'required|numeric|min:0.01',
        ]);
        
        return DB::transaction(function () use ($v, $request) {
            $kasirId = $v['kasir_id'];
            
            foreach ($v['items'] as $item) {
                $medicineId = $item['medicine_id'];
                $qtyNeeded = floatval($item['quantity']);
                $action = $item['action'];
                
                if ($action === 'transfer') {
                    // Transfer: Gudang -> Kasir
                    // 0. Pastikan harga jual obat sudah ditetapkan sebelum masuk etalase Kasir
                    $med = Medicine::select(['id', 'nama_obat', 'selling_price'])->findOrFail($medicineId);
                    if ((float) ($med->selling_price ?? 0) <= 0) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'items' => "Distribusi gagal: Obat \"{$med->nama_obat}\" belum memiliki harga jual. Harap isi harga jual terlebih dahulu di menu Penetapan Harga.",
                        ]);
                    }

                    // 1. Ambil stok Gudang aktif non-kedaluwarsa dengan FEFO
                    $gudangInventories = WarehouseInventory::where('medicine_id', $medicineId)
                        ->gudang()
                        ->active()
                        ->where('stock_on_hand', '>', 0)
                        ->where(fn($e) => $e->whereNull('expired_date')->orWhereDate('expired_date', '>', now()))
                        ->orderBy('expired_date', 'asc')
                        ->lockForUpdate()
                        ->get();
                        
                    $totalAvailable = $gudangInventories->sum('stock_on_hand');
                    if ($totalAvailable < $qtyNeeded) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'items' => "Distribusi gagal: Stok aktif tidak kedaluwarsa di gudang untuk \"{$med->nama_obat}\" tidak mencukupi (tersedia: {$totalAvailable}).",
                        ]);
                    }
                    
                    foreach ($gudangInventories as $sourceInv) {
                        if ($qtyNeeded <= 0) break;
                        
                        $deductAmount = min($sourceInv->stock_on_hand, $qtyNeeded);
                        
                        // Deduct from Gudang
                        $sourceInv->setMutationContext('internal_transfer', null, "Distribusi ke Kasir ID: {$kasirId}");
                        $sourceInv->stock_on_hand -= $deductAmount;
                        $sourceInv->save();
                        
                        // Add to Kasir
                        $destInv = WarehouseInventory::firstOrNew([
                            'incoming_stock_id' => $sourceInv->incoming_stock_id,
                            'medicine_id' => $sourceInv->medicine_id,
                            'batch_no' => $sourceInv->batch_no,
                            'expired_date' => $sourceInv->expired_date,
                            'location_type' => 'kasir',
                            'location_id' => $kasirId
                        ]);
                        
                        $destInv->stock_on_hand += $deductAmount;
                        $destInv->status = $sourceInv->status;
                        $destInv->is_frozen = $sourceInv->is_frozen;
                        $destInv->setMutationContext('internal_transfer', null, "Terima Distribusi dari Gudang (Admin: {$request->user()->id})");
                        $destInv->save();
                        
                        $qtyNeeded -= $deductAmount;
                    }

                    AuditTrail::log(
                        $request->user()->id,
                        'inventory.distribution',
                        "Distribusi stok obat ID {$medicineId} sebanyak {$item['quantity']} dari gudang ke kasir ID {$kasirId}",
                        WarehouseInventory::class,
                        $destInv?->id ?? null
                    );
                    
                } else {
                    // Return: Kasir -> Gudang
                    // 1. Ambil stok Kasir dengan FEFO
                    $kasirInventories = WarehouseInventory::where('medicine_id', $medicineId)
                        ->kasir($kasirId)
                        ->where('stock_on_hand', '>', 0)
                        ->orderBy('expired_date', 'asc')
                        ->lockForUpdate()
                        ->get();
                        
                    $totalAvailable = $kasirInventories->sum('stock_on_hand');
                    if ($totalAvailable < $qtyNeeded) {
                        throw new Exception("Stok kasir tidak mencukupi untuk obat ID {$medicineId}.");
                    }
                    
                    $destInv = null;
                    foreach ($kasirInventories as $sourceInv) {
                        if ($qtyNeeded <= 0) break;
                        
                        $deductAmount = min($sourceInv->stock_on_hand, $qtyNeeded);
                        
                        // Deduct from Kasir
                        $sourceInv->setMutationContext('internal_transfer', null, "Return dari Kasir ID: {$kasirId} ke Gudang");
                        $sourceInv->stock_on_hand -= $deductAmount;
                        $sourceInv->save();
                        
                        // Add to Gudang
                        $destInv = WarehouseInventory::firstOrNew([
                            'incoming_stock_id' => $sourceInv->incoming_stock_id,
                            'medicine_id' => $sourceInv->medicine_id,
                            'batch_no' => $sourceInv->batch_no,
                            'expired_date' => $sourceInv->expired_date,
                            'location_type' => 'gudang',
                            'location_id' => null
                        ]);
                        
                        $destInv->stock_on_hand += $deductAmount;
                        $destInv->status = $sourceInv->status;
                        $destInv->is_frozen = $sourceInv->is_frozen;
                        $destInv->setMutationContext('internal_transfer', null, "Return Distribusi dari Kasir ID: {$kasirId}");
                        $destInv->save();
                        
                        $qtyNeeded -= $deductAmount;
                    }

                    AuditTrail::log(
                        $request->user()->id,
                        'inventory.return_distribution',
                        "Return stok obat ID {$medicineId} sebanyak {$item['quantity']} dari kasir ID {$kasirId} ke gudang",
                        WarehouseInventory::class,
                        $destInv?->id ?? null
                    );
                }
            }
            
            return redirect()->back()->with('success', 'Semua distribusi stok berhasil diproses.');
        });
    }
}
