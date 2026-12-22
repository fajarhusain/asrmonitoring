<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kecamatans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('kdmps', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('kecamatan_id')->constrained()->restrictOnDelete();
            $table->string('village')->nullable();
            // Kewajiban lapor dihitung mulai tanggal ini.
            $table->date('reporting_since');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('kdmp_id')->references('id')->on('kdmps')->restrictOnDelete();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->time('start_time');
            $table->time('end_time');
            // Batas pengiriman laporan, dihitung dari jam tutup shift.
            $table->unsignedInteger('deadline_minutes');
            // Hari operasional ISO: 1 = Senin ... 7 = Minggu.
            $table->json('operating_days');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // KDMP tanpa baris di tabel ini memakai semua shift aktif.
        Schema::create('kdmp_shift', function (Blueprint $table) {
            $table->foreignId('kdmp_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->primary(['kdmp_id', 'shift_id']);
        });

        // Kebijakan ASR. Tidak pernah diubah setelah dibuat; hanya bisa diakhiri lalu diganti.
        Schema::create('financial_policies', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->foreignId('kdmp_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('base', 30)->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedBigInteger('retained_amount')->default(0);
            $table->unsignedSmallInteger('due_days')->default(0);
            $table->unsignedBigInteger('tolerance')->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('legal_basis')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['kind', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_policies');
        Schema::dropIfExists('kdmp_shift');
        Schema::dropIfExists('shifts');
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['kdmp_id']));
        Schema::dropIfExists('kdmps');
        Schema::dropIfExists('kecamatans');
    }
};
