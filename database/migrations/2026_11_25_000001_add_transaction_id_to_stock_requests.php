<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kartu dapur dari transaksi kasir. Kartu ini HANYA info ke dapur (tanpa Material
     * Request); saat "Selesai" yang dikirim ke ERP HPY cuma tanda di POS Invoice.
     * - transaction_id       : transaksi asal. Unik = satu transaksi satu kartu.
     * - erp_kitchen_marked_at: kapan tanda "selesai dapur" berhasil sampai di ERP HPY.
     */
    public function up(): void
    {
        Schema::table('stock_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('transaction_id')->nullable()->unique()->after('delivery_order_id');
            $table->timestamp('erp_kitchen_marked_at')->nullable()->after('kitchen_done_at');
        });
    }

    public function down(): void
    {
        Schema::table('stock_requests', function (Blueprint $table) {
            $table->dropUnique(['transaction_id']);
            $table->dropColumn(['transaction_id', 'erp_kitchen_marked_at']);
        });
    }
};
