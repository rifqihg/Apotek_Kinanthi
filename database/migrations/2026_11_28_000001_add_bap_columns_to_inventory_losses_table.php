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
        Schema::table('inventory_losses', function (Blueprint $table) {
            $table->string('bap_number', 60)->nullable()->after('tipe_loss')->index();
            $table->string('batch_no', 100)->nullable()->after('raw_material_stock_id');
            $table->date('expired_date')->nullable()->after('batch_no');
            $table->string('unit', 50)->nullable()->after('qty_lost');
            $table->string('destruction_method', 150)->nullable()->after('reason');
            $table->string('witness_name', 150)->nullable()->after('destruction_method');
            $table->text('notes')->nullable()->after('witness_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_losses', function (Blueprint $table) {
            $table->dropIndex(['bap_number']);
            $table->dropColumn([
                'bap_number',
                'batch_no',
                'expired_date',
                'unit',
                'destruction_method',
                'witness_name',
                'notes',
            ]);
        });
    }
};
