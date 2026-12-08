<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_no', 'customer_id', 'billing_address', 'order_date', 'delivery_date',
        'notes', 'status', 'payment_status', 'bill_as_receivable',
        'kitchen_status', 'kitchen_started_at', 'kitchen_ready_at', 'kitchen_scheduled_at', 'kitchen_confirmed_at',
        'erp_sales_order', 'erp_sales_invoice', 'erp_si_sync_error', 'erp_sync_status', 'erp_sync_error',
        'erp_material_request', 'erp_mr_sync_error',
        'subtotal', 'discount_percent', 'discount_amount', 'shipping_charge', 'total', 'created_by',
    ];

    protected $casts = [
        'order_date'         => 'date',
        'delivery_date'      => 'date',
        'bill_as_receivable' => 'boolean',
        'kitchen_started_at'    => 'datetime',
        'kitchen_ready_at'      => 'datetime',
        'kitchen_scheduled_at'  => 'datetime',
        'kitchen_confirmed_at'  => 'datetime',
        'subtotal'           => 'decimal:2',
        'discount_percent'   => 'decimal:2',
        'discount_amount'    => 'decimal:2',
        'shipping_charge'    => 'decimal:2',
        'total'              => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(DeliveryShipment::class)->orderBy('sequence');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DeliveryOrderPayment::class)->orderBy('payment_date');
    }

    /** Permintaan FG otomatis milik order ini (yang dibatalkan tidak dihitung). */
    public function productionRequest()
    {
        return $this->hasOne(StockRequest::class)
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id');
    }

    public function totalPaid(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    public function outstanding(): float
    {
        return max(0, (float) $this->total - $this->totalPaid());
    }

    public function recalculatePaymentStatus(): void
    {
        $paid = $this->totalPaid();
        $total = (float) $this->total;

        if ($paid <= 0) {
            $status = 'unpaid';
        } elseif ($paid >= $total) {
            $status = 'paid';
        } else {
            $status = 'partial';
        }

        $this->update(['payment_status' => $status]);
    }

    public static function generateOrderNo(): string
    {
        $prefix = 'DO-' . now()->format('Ymd') . '-';
        $last   = static::where('order_no', 'like', $prefix . '%')->orderByDesc('id')->first();
        $seq    = $last ? (intval(substr($last->order_no, -4)) + 1) : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * total = subtotal barang - diskon + ongkir.
     * Rumus yang sama dipakai ERP HPY (diskon atas Net Total, ongkir sebagai
     * baris biaya "Actual"), jadi angka ini harus sama dengan grand_total di sana.
     */
    public function recalculateTotal(): void
    {
        $subtotal = (float) $this->items()->sum('subtotal');
        $discount = min((float) $this->discount_amount, $subtotal);
        $shipping = (float) $this->shipping_charge;
        $this->update([
            'subtotal'        => $subtotal,
            'discount_amount' => $discount,
            'total'           => $subtotal - $discount + $shipping,
        ]);
    }

    public function canEdit(): bool
    {
        return in_array($this->status, ['draft', 'confirmed']);
    }
}
