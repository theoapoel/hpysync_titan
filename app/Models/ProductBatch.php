<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stok satu Batch No sebuah produk di satu warehouse, ditarik dari ERP HPY.
 */
class ProductBatch extends Model
{
    protected $fillable = ['product_id', 'warehouse_id', 'batch_no', 'expiry_date', 'quantity'];

    protected $casts = ['expiry_date' => 'date:Y-m-d', 'quantity' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Urutan FEFO: kedaluwarsa terdekat dulu, batch tanpa tanggal paling akhir. */
    public function scopeFefo($query)
    {
        return $query->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->orderBy('batch_no');
    }

    /**
     * Kurangi stok batch lokal setelah penjualan, supaya tampilan kasir tetap wajar
     * sampai tarik stok berikutnya. Batch tertentu bila di-scan, selain itu FEFO.
     */
    public static function reduceLocal(int $productId, ?int $warehouseId, float $qty, ?string $batchNo = null): void
    {
        if (! $warehouseId || $qty <= 0) {
            return;
        }

        $query = static::where('product_id', $productId)->where('warehouse_id', $warehouseId);

        if ($batchNo) {
            $batch = (clone $query)->where('batch_no', $batchNo)->first();
            if ($batch) {
                $batch->update(['quantity' => max(0, $batch->quantity - $qty)]);
            }

            return;
        }

        foreach ($query->where('quantity', '>', 0)->fefo()->get() as $batch) {
            if ($qty <= 0) {
                break;
            }
            $take = min($qty, $batch->quantity);
            $batch->update(['quantity' => $batch->quantity - $take]);
            $qty -= $take;
        }
    }
}
