<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shift berlaku per komputer kasir, jadi yang menutup bisa berbeda dari yang membuka.
        Schema::table('pos_shifts', function (Blueprint $table) {
            $table->foreignId('closed_by')->nullable()->after('user_id')->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('pos_shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
        });
    }
};
