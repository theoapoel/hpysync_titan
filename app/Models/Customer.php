<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'code', 'name', 'email', 'phone', 'address',
        'loyalty_points', 'total_purchase', 'is_active',
        'erp_customer_name', 'erp_last_sync',
    ];

    protected $casts = [
        'loyalty_points' => 'decimal:2',
        'total_purchase' => 'decimal:2',
        'is_active' => 'boolean',
        'erp_last_sync' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Kunci identitas selalu mengikuti nama + telepon. Bila kuncinya sudah dipakai
        // customer lain (data lama yang dobel), kunci dibiarkan apa adanya supaya
        // penyimpanan field lain (mis. mapping ERP) tidak gagal.
        static::saving(function (Customer $customer) {
            $key = static::identityKey($customer->name, $customer->phone);
            if ($customer->identity_key === $key) {
                return;
            }
            $taken = static::where('identity_key', $key)
                ->when($customer->exists, fn ($q) => $q->where('id', '!=', $customer->id))
                ->exists();
            if (! $taken) {
                $customer->identity_key = $key;
            }
        });
    }

    /** Telepon dinormalkan: hanya angka, awalan 62/+62/8 disamakan menjadi 0. */
    public static function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif ($digits[0] === '8') {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    /** Nama dinormalkan: huruf kecil, spasi berlebih dibuang. */
    public static function normalizeName(?string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /** Identitas unik customer: nomor telepon + nama. */
    public static function identityKey(?string $name, ?string $phone): string
    {
        return mb_substr(static::normalizePhone($phone).'|'.static::normalizeName($name), 0, 191);
    }

    /**
     * Nama customer di ERP HPY: "Nama (telepon)", mis. "Budi Santoso (081234567899)".
     * Dengan begitu dua orang bernama sama tetap terbedakan di ERP tanpa akhiran
     * " - 1". Tanpa telepon, cukup namanya.
     */
    public function erpName(): string
    {
        $phone = static::normalizePhone($this->phone);

        return $phone !== '' ? "{$this->name} ({$phone})" : (string) $this->name;
    }

    /** Customer lain dengan nama + telepon yang sama, bila ada. */
    public static function findDuplicate(?string $name, ?string $phone, ?int $exceptId = null): ?self
    {
        return static::where('identity_key', static::identityKey($name, $phone))
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->first();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public static function generateCode(): string
    {
        $last = static::orderByDesc('id')->first();
        $seq = $last ? (intval(substr($last->code, 4)) + 1) : 1;
        return 'CUST' . str_pad($seq, 5, '0', STR_PAD_LEFT);
    }

    public function scopeSearch($query, $term) {
        return $query->where(function($q) use ($term) {
            $q->where('name','LIKE',"%{$term}%")
              ->orWhere('phone','LIKE',"%{$term}%")
              ->orWhere('email','LIKE',"%{$term}%")
              ->orWhere('code','LIKE',"%{$term}%");
        });
    }
}
