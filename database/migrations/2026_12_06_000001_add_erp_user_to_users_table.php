<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // ID dokumen User di ERP HPY (biasanya email) — dipakai untuk atribusi kasir saat sync
            $table->string('erp_user_name', 180)->nullable()->index()->after('email');
            $table->timestamp('erp_last_sync')->nullable()->after('erp_user_name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['erp_user_name']);
            $table->dropColumn(['erp_user_name', 'erp_last_sync']);
        });
    }
};
