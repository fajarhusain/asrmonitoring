<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LatePaymentRequest extends FormRequest
{
    use MoneyRows;

    public function authorize(): bool
    {
        return $this->user()->can('addLate', $this->route('report'));
    }

    public function rules(): array
    {
        return $this->rowRules();
    }

    public function after(): array
    {
        return [function ($v) {
            if (! $this->input('deposits') && ! $this->input('transfers') && ! $this->input('settlements')) {
                $v->errors()->add('report', 'Tambahkan minimal satu setoran, transfer, atau settlement.');
            }
        }];
    }
}
