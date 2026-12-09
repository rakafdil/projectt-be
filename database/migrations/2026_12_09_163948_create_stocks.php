<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'warehouse_id']);
            $table->index(['warehouse_id', 'quantity']); // Optimasi query reorder_level (BE-14)
        });

        // Lapis pengaman level DB agar stok tidak pernah negatif
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE stocks ADD CONSTRAINT chk_stocks_quantity_non_negative CHECK (quantity >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stocks');
    }
};
