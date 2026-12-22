<?php

namespace App\Http\Requests;

use App\Enums\DepositDestination;
use Closure;
use Illuminate\Validation\Rule;

/** Aturan baris setoran, transfer, dan settlement; dipakai form utama dan pembayaran susulan. */
trait MoneyRows
{
    protected function rowRules(): array
    {
        $amount = ['required', 'integer', 'min:1', 'max:999999999999'];
        $time = ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'];

        return [
            'deposits' => ['array', 'max:20'],
            'deposits.*.amount' => $amount,
            'deposits.*.deposited_at' => $time,
            'deposits.*.destination' => ['required', Rule::enum(DepositDestination::class)],
            'deposits.*.reference' => ['nullable', 'string', 'max:100'],
            'transfers' => ['array', 'max:20'],
            'transfers.*.amount' => $amount,
            'transfers.*.destination' => ['required', Rule::enum(DepositDestination::class)],
            'transfers.*.reference' => ['required', 'string', 'max:100', 'distinct'],
            'transfers.*.transferred_at' => $time,
            'settlements' => ['array', 'max:20'],
            'settlements.*.channel' => ['required', 'in:qris,edc'],
            'settlements.*.gross_amount' => $amount,
            'settlements.*.fee_amount' => ['required', 'integer', 'min:0', function (string $attr, mixed $v, Closure $fail) {
                if ((int) $v > (int) $this->input(str_replace('fee_amount', 'gross_amount', $attr))) {
                    $fail('Biaya tidak boleh lebih besar dari nilai bruto.');
                }
            }],
            'settlements.*.settled_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'settlements.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'deposits.*.amount' => 'nominal setoran', 'deposits.*.deposited_at' => 'waktu setor', 'deposits.*.destination' => 'tujuan setoran',
            'transfers.*.amount' => 'nominal transfer', 'transfers.*.destination' => 'rekening tujuan transfer', 'transfers.*.reference' => 'nomor referensi', 'transfers.*.transferred_at' => 'waktu transfer',
            'settlements.*.channel' => 'kanal', 'settlements.*.gross_amount' => 'nilai bruto', 'settlements.*.fee_amount' => 'biaya', 'settlements.*.settled_on' => 'tanggal cair',
            'opened_at' => 'waktu mulai', 'closed_at' => 'waktu tutup', 'gross_total' => 'total omzet', 'difference_note' => 'catatan selisih', 'notes' => 'keterangan',
        ];
    }
}
