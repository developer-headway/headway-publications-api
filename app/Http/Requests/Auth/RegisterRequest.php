<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiFormRequest;

class RegisterRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        // Public self-registration endpoint
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'email' => strtolower(trim((string) $this->input('email', ''))),
            'password' => (string) $this->input('password', ''),
            'acceptTerms' => $this->boolean('acceptTerms'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:128'],
            'acceptTerms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'નામ, ઈમેલ, ઓછામાં ઓછા ૧૨ અક્ષરનો પાસવર્ડ અને શરતોની સંમતિ આપો.',
            'email.required' => 'માન્ય ઈમેલ સરનામું આપો.',
            'email.email' => 'માન્ય ઈમેલ સરનામું આપો.',
            'email.unique' => 'આ ઈમેલ નોંધાયેલ છે. લૉગિન અથવા પાસવર્ડ પુનઃસ્થાપન વાપરો.',
            'password.min' => 'પાસવર્ડ ૧૨થી ૧૨૮ અક્ષરનો હોવો જોઈએ.',
            'password.max' => 'પાસવર્ડ ૧૨થી ૧૨૮ અક્ષરનો હોવો જોઈએ.',
            'acceptTerms.accepted' => 'કૃપા કરીને સભ્યપદની શરતો સ્વીકારો.',
        ];
    }
}
