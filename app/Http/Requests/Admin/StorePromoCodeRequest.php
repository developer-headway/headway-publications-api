<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiFormRequest;

class StorePromoCodeRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->isMasterAdmin();
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
            'label' => ['required', 'string', 'max:100'],
            'kind' => ['required', 'in:discount,gift'],
            'plan_scope' => ['required', 'in:annual,lifetime,book_annual,book_lifetime,any'],
            'book_id' => ['nullable', 'integer', 'min:1'],
            'discount_type' => ['required_if:kind,discount', 'nullable', 'in:percent,fixed,gift'],
            'value' => ['required_if:kind,discount', 'nullable', 'integer', 'min:0'],
            'starts_at' => ['required', 'integer', 'min:0'],
            'expires_at' => ['required', 'integer', 'gt:starts_at'],
            'max_uses' => ['required', 'integer', 'min:1', 'max:1000000'],
            'per_user_limit' => ['required', 'integer', 'min:1', 'lte:max_uses'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'માસ્ટર એડમિનનો હાલનો પાસવર્ડ આપો.',
            'label.required' => 'કોડનું નામ (label) આપો.',
            'kind.in' => 'કોડનો પ્રકાર discount અથવા gift હોવો જોઈએ.',
            'plan_scope.in' => 'પ્લાન સ્કોપ માન્ય નથી.',
            'expires_at.gt' => 'સમાપ્તિ તારીખ શરૂઆતની તારીખ કરતાં પછીની હોવી જોઈએ.',
            'per_user_limit.lte' => 'પ્રતિ સભ્ય મર્યાદા કુલ મર્યાદા કરતાં વધારે ન હોઈ શકે.',
        ];
    }
}
