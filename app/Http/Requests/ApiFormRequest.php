<?php

namespace App\Http\Requests;

use App\Exceptions\HeadwayException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class ApiFormRequest extends FormRequest
{
    /**
     * Preserves the project's exact 400 validation error JSON shape.
     */
    protected function failedValidation(Validator $validator): void
    {
        $first = $validator->errors()->first();

        throw new HttpResponseException(response()->json([
            'status' => false,
            'message' => $first,
            'error' => $first,
            'errors' => $validator->errors(),
        ], 400));
    }

    protected function failedAuthorization(): void
    {
        throw new HeadwayException(403, 'આ કાર્યવાહી માટે પરવાનગી નથી.');
    }

    protected function isMasterAdmin(): bool
    {
        $user = $this->attributes->get('headway_user');

        return $user
            && ! empty($user->verified)
            && ($user->role ?? null) === 'admin'
            && ! empty($user->master_admin);
    }

    protected function isVerifiedMember(): bool
    {
        $user = $this->attributes->get('headway_user');

        return $user && ! empty($user->verified);
    }
}
