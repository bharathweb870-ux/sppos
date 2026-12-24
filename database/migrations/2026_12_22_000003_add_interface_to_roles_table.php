<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            // 'admin' = Admin Management interface, 'pos' = Cashier POS interface.
            $table->string('interface', 20)->default('admin');
        });

        // Existing POS roles get the cashier interface. Other roles stay admin.
        DB::table('roles')
            ->whereIn('slug', ['cashier', 'pos_staff', 'pos_operator'])
            ->update(['interface' => 'pos']);
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('interface');
        });
    }
};
