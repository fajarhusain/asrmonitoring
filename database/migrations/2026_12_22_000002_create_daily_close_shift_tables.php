<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Semua nominal disimpan sebagai bilangan bulat rupiah.
        Schema::create('daily_close_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kdmp_id')->constrained()->restrictOnDelete();
            $table->date('operational_date');
            $table->foreignId('shift_id')->constrained()->restrictOnDelete();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('gross_total')->default(0);
            $table->text('difference_note')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['kdmp_id', 'operational_date', 'shift_id'], 'close_shift_unique');
            $table->index(['operational_date', 'status']);
        });

        Schema::create('daily_payment_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);
            $table->unsignedBigInteger('gross_amount')->default(0);
            $table->string('description')->nullable();
            $table->timestamps();
            $table->unique(['daily_close_shift_id', 'method'], 'payment_method_unique');
        });

        Schema::create('daily_cash_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->dateTime('deposited_at');
            $table->string('destination');
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('agrinas_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('reference', 100)->index();
            $table->dateTime('transferred_at');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('settlement_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10); // qris | edc
            $table->unsignedBigInteger('gross_amount');
            $table->unsignedBigInteger('fee_amount')->default(0);
            $table->unsignedBigInteger('net_amount');
            $table->date('settled_on');
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['daily_close_shift_id', 'channel']);
        });

        Schema::create('close_shift_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64)->index();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes(); // berkas lama tetap disimpan sebagai jejak
        });

        Schema::create('close_shift_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->string('decision', 20); // approved | rejected | revision
            $table->text('note');
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('verified_at');
            $table->unsignedInteger('report_version');
            $table->timestamps();
        });

        // Permintaan membuka kembali laporan yang sudah terverifikasi.
        Schema::create('close_shift_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->text('reason');
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->json('snapshot'); // isi laporan terverifikasi sebelum dikoreksi
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->index(['status', 'daily_close_shift_id']);
        });

        Schema::create('financial_reconciliation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_close_shift_id')->constrained()->cascadeOnDelete();
            $table->string('item', 30);
            $table->unsignedBigInteger('basis_amount')->default(0);
            $table->unsignedBigInteger('expected_amount')->nullable(); // null = kebijakan belum ditetapkan
            $table->unsignedBigInteger('actual_amount')->default(0);
            $table->unsignedBigInteger('fee_amount')->default(0);
            $table->bigInteger('difference')->nullable(); // aktual - seharusnya
            $table->unsignedBigInteger('tolerance')->default(0);
            $table->date('due_on')->nullable();
            $table->string('status', 20);
            $table->foreignId('financial_policy_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['daily_close_shift_id', 'item'], 'recon_item_unique');
            $table->index(['status', 'due_on']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 60)->index();
            $table->string('auditable_type', 60)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->unsignedBigInteger('daily_close_shift_id')->nullable()->index();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('created_at')->index();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Mencegah pengingat yang sama terkirim dua kali.
        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('financial_reconciliation');
        Schema::dropIfExists('close_shift_corrections');
        Schema::dropIfExists('close_shift_verifications');
        Schema::dropIfExists('close_shift_attachments');
        Schema::dropIfExists('settlement_records');
        Schema::dropIfExists('agrinas_transfers');
        Schema::dropIfExists('daily_cash_deposits');
        Schema::dropIfExists('daily_payment_details');
        Schema::dropIfExists('daily_close_shifts');
    }
};
