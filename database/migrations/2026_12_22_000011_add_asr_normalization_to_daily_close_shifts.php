<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_close_shifts', function (Blueprint $table) {
            $table->json('normalization_before')->nullable();
            $table->text('normalization_note')->nullable();
            $table->foreignId('normalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('normalized_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('daily_close_shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('normalized_by');
            $table->dropColumn(['normalization_before', 'normalization_note', 'normalized_at']);
        });
    }
};
