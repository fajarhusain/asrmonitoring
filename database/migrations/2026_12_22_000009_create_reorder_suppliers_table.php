<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reorder_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200)->unique();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('reorder_requests', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('manager_id')->constrained('reorder_suppliers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reorder_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::dropIfExists('reorder_suppliers');
    }
};
