<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ongkir transaksi kasir (rupiah bulat), sudah termasuk di dalam `total`. */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->decimal('shipping_charge', 15, 2)->default(0)->after('pb1_amount');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('shipping_charge');
        });
    }
};
