<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assessment_blocks', function (Blueprint $table) {
            $table->unsignedTinyInteger('numero_parcial')->default(1)->after('order');
            $table->index(['trimester_id', 'numero_parcial'], 'assessment_blocks_trimester_partial_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assessment_blocks', function (Blueprint $table) {
            $table->dropIndex('assessment_blocks_trimester_partial_idx');
            $table->dropColumn('numero_parcial');
        });
    }
};
