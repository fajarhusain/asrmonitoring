<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reorder_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kdmp_id')->constrained()->restrictOnDelete();
            $table->foreignId('manager_id')->constrained('users')->restrictOnDelete();
            $table->string('supplier_name', 200);
            $table->text('reason')->nullable();
            $table->string('status', 30)->default('requested');
            $table->string('po_number', 100)->nullable();
            $table->dateTime('received_at')->nullable();
            $table->foreignId('request_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('request_verified_at')->nullable();
            $table->foreignId('receipt_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('receipt_verified_at')->nullable();
            $table->text('verification_note')->nullable();
            $table->string('wms_reference', 100)->nullable();
            $table->foreignId('wms_entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('wms_entered_at')->nullable();
            $table->timestamps();
            $table->index(['kdmp_id', 'status']);
        });

        Schema::create('reorder_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reorder_request_id')->constrained()->cascadeOnDelete();
            $table->string('product_name', 200);
            $table->string('sku', 100)->nullable();
            $table->unsignedInteger('quantity_requested');
            $table->unsignedInteger('quantity_received')->nullable();
            $table->string('unit', 40);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reorder_request_items');
        Schema::dropIfExists('reorder_requests');
    }
};
