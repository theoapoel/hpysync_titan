<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identitas unik customer = nomor telepon + nama (sudah dinormalkan).
        // Indeks unik mencegah customer dobel walau dua kasir menyimpan bersamaan.
        Schema::table('customers', function (Blueprint $table) {
            $table->string('identity_key', 191)->nullable()->unique()->after('phone');
        });

        // Isi untuk data lama. Bila sudah ada yang dobel, hanya yang paling lama yang
        // mendapat kunci; sisanya dibiarkan kosong supaya bisa dirapikan manual.
        $used = [];
        foreach (DB::table('customers')->orderBy('id')->get(['id', 'name', 'phone']) as $row) {
            $key = Customer::identityKey($row->name, $row->phone);
            if (isset($used[$key])) {
                continue;
            }
            $used[$key] = true;
            DB::table('customers')->where('id', $row->id)->update(['identity_key' => $key]);
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['identity_key']);
            $table->dropColumn('identity_key');
        });
    }
};
