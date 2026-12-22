<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reorder_supplier_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('reorder_suppliers')->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('sku', 100)->nullable();
            $table->string('unit', 40);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['supplier_id', 'name']);
            $table->index(['supplier_id', 'is_active']);
        });

        Schema::table('reorder_request_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('reorder_request_id')->constrained('reorder_supplier_products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reorder_request_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
        Schema::dropIfExists('reorder_supplier_products');
    }
};
