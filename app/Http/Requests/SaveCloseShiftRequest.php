<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class SaveCloseShiftRequest extends FormRequest
{
    use MoneyRows;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('report'));
    }

    public function rules(): array
    {
        $day = CarbonImmutable::parse($this->route('report')->operational_date);
        $amount = ['required', 'integer', 'min:0', 'max:999999999999'];

        return [
            'lock_version' => ['required', 'integer'],
            'opened_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.$day->format('Y-m-d'), 'before:'.$day->addDay()->format('Y-m-d')],
            'closed_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:opened_at', 'before_or_equal:now'],
            'gross_total' => $amount,
            'payments.cash' => $amount, 'payments.qris' => $amount, 'payments.edc' => $amount, 'payments.other' => $amount,
            'other_description' => ['nullable', 'string', 'max:150'],
            'difference_note' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$this->rowRules(),
        ];
    }

    public function messages(): array
    {
        return ['closed_at.after' => 'Waktu tutup harus setelah waktu mulai.', 'closed_at.before_or_equal' => 'Waktu tutup tidak boleh di masa depan.',
            'opened_at.after_or_equal' => 'Waktu mulai harus pada tanggal operasional.', 'opened_at.before' => 'Waktu mulai harus pada tanggal operasional.'];
    }
}
