<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agrinas_transfers', function (Blueprint $table) {
            $table->string('destination')->default('PT Agrinas Pangan Nusantara - BNI 2047551278');
        });
    }

    public function down(): void
    {
        Schema::table('agrinas_transfers', function (Blueprint $table) {
            $table->dropColumn('destination');
        });
    }
};
