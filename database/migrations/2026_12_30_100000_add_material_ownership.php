<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['receipt_lines', 'material_lots'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('owner_type')->default('own'); // own | customer
                $table->foreignId('owner_counterparty_id')->nullable()->constrained('counterparties')->nullOnDelete();
                $table->foreignId('reserved_for_order_id')->nullable()->constrained('orders')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['receipt_lines', 'material_lots'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('owner_counterparty_id');
                $table->dropConstrainedForeignId('reserved_for_order_id');
                $table->dropColumn('owner_type');
            });
        }
    }
};
