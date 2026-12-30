<?php

namespace App\Http\Requests;

class CreateOrderRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->isVerifiedMember();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'plan' => (string) $this->input('plan', ''),
            'code' => trim((string) $this->input('code', '')),
        ]);
    }

    /**
     * Never accepts `amount`, `price`, or `discount` from the client.
     * All payable amounts are resolved server-side from MySQL `plans` and `promo_codes`.
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', 'in:annual,lifetime,book_annual,book_lifetime'],
            'book_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'plan.required' => 'આ સભ્યપદનો ભાવ હજી ઉપલબ્ધ નથી.',
            'plan.in' => 'આ સભ્યપદનો ભાવ હજી ઉપલબ્ધ નથી.',
            'book_id.integer' => 'માન્ય પુસ્તક પસંદ કરો.',
            'book_id.min' => 'માન્ય પુસ્તક પસંદ કરો.',
        ];
    }
}
