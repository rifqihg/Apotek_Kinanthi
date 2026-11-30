<?php

namespace App\Models\Control;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryLoss extends Model
{
    protected $fillable = [
        'raw_material_id',
        'medicine_id',
        'compounded_product_id',
        'warehouse_inventory_id',
        'raw_material_stock_id',
        'bap_number',
        'batch_no',
        'expired_date',
        'qty_lost',
        'unit',
        'tipe_loss',
        'status',
        'reason',
        'destruction_method',
        'witness_name',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'qty_lost' => 'decimal:2',
        'expired_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rawMaterial(): BelongsTo
    {
        return $this->belongsTo(RawMaterial::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function compoundedProduct(): BelongsTo
    {
        return $this->belongsTo(CompoundedProduct::class);
    }

    public function warehouseInventory(): BelongsTo
    {
        return $this->belongsTo(WarehouseInventory::class);
    }

    public function rawMaterialStock(): BelongsTo
    {
        return $this->belongsTo(RawMaterialStock::class);
    }

    public function getItemNameAttribute(): string
    {
        return $this->medicine?->nama_obat ?? $this->compoundedProduct?->nama_produk ?? $this->rawMaterial?->nama_bahan ?? 'Unknown';
    }

    /**
     * Generate a sequential daily BAP number inside an active DB transaction.
     */
    public static function generateBapNumber(): string
    {
        $prefix = 'BAP-' . now()->format('Ymd') . '-';
        $seq = self::whereDate('created_at', today())
            ->whereNotNull('bap_number')
            ->lockForUpdate()
            ->count() + 1;

        while (self::where('bap_number', $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT))->exists()) {
            $seq++;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
