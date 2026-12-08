<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosShift extends Model
{
    protected $fillable = [
        'user_id', 'pos_profile', 'status',
        'opened_at', 'closed_at',
        'opening_cash', 'expected_cash', 'counted_cash', 'cash_difference',
        'total_sales', 'invoice_count', 'payment_breakdown',
        'erp_opening_entry', 'erp_closing_entry', 'erp_sync_status', 'erp_sync_error',
        'closed_by',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'cash_difference' => 'decimal:2',
        'total_sales' => 'decimal:2',
        'payment_breakdown' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Fitur Buka/Tutup Kasir aktif atau tidak.
     * Aktif secara bawaan; matikan lewat Pengaturan Toko (Setting 'pos_shift_enabled' = '0').
     */
    public static function featureEnabled(): bool
    {
        return (string) Setting::get('pos_shift_enabled', '1') === '1';
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * Shift yang sedang terbuka di komputer kasir ini. Satu instalasi HPYSync = satu
     * laci kas = satu POS Profile, jadi shift berlaku untuk instalasi, bukan per user:
     * kasir yang bergantian di komputer yang sama memakai shift yang sama sampai ditutup.
     */
    public static function current(): ?self
    {
        return static::where('status', 'open')->latest('id')->first();
    }

    /** @deprecated pakai current(); dipertahankan untuk pemanggil lama. */
    public static function openFor(int $userId): ?self
    {
        return static::current();
    }
}
