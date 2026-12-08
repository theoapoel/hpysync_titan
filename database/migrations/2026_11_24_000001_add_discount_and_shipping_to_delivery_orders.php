<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Diskon dan ongkir per Delivery Order.
     *
     * total = subtotal - discount_amount + shipping_charge.
     * Keduanya disimpan dalam rupiah bulat supaya total di HPYSync selalu
     * sama persis dengan grand_total Sales Order / Sales Invoice di ERP HPY.
     * discount_percent hanya catatan bila diskon diinput sebagai persen.
     */
    public function up(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->nullable()->after('subtotal');
            $table->decimal('discount_amount', 15, 2)->default(0)->after('discount_percent');
            $table->decimal('shipping_charge', 15, 2)->default(0)->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->dropColumn(['discount_percent', 'discount_amount', 'shipping_charge']);
        });
    }
};
