<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->foreignId('business_category_id')
                ->nullable()
                ->after('business_type_id')
                ->constrained('business_categories')
                ->nullOnDelete();
            $table->foreignId('pos_template_id')
                ->nullable()
                ->after('business_category_id')
                ->constrained('pos_templates')
                ->nullOnDelete();
            $table->string('registration_token', 80)->nullable()->unique()->after('owner_user_id');
        });

        // Backfill legacy businesses from their existing business type. Safe to re-run.
        $rows = DB::table('businesses')
            ->join('business_types', 'business_types.id', '=', 'businesses.business_type_id')
            ->whereNull('businesses.business_category_id')
            ->select([
                'businesses.id',
                'business_types.business_category_id',
                'business_types.pos_template_id',
            ])
            ->get();

        foreach ($rows as $row) {
            DB::table('businesses')->where('id', $row->id)->update([
                'business_category_id' => $row->business_category_id,
                'pos_template_id' => $row->pos_template_id,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropForeign(['business_category_id']);
            $table->dropForeign(['pos_template_id']);
            $table->dropUnique(['registration_token']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['business_category_id', 'pos_template_id', 'registration_token']);
        });
    }
};
