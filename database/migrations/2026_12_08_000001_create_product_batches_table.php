<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stok per Batch No di warehouse kasir, ditarik dari ERP HPY. Dipakai layar
        // kasir untuk scan Batch No dan menampilkan tanggal kedaluwarsa.
        Schema::create('product_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->string('batch_no', 140);
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'warehouse_id', 'batch_no']);
            $table->index('batch_no');
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            // Batch No yang di-scan kasir. Kosong = dipilih otomatis (FEFO) saat sync.
            $table->string('batch_no', 140)->nullable()->after('product_sku');
        });
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('batch_no');
        });
        Schema::dropIfExists('product_batches');
    }
};
