<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin-only user resource.
 * Explicit whitelist — never exposes `password_hash`.
 */
class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $u = is_array($this->resource) ? $this->resource : (array) $this->resource;

        return [
            'id' => (int) ($u['id'] ?? 0),
            'name' => (string) ($u['name'] ?? ''),
            'email' => (string) ($u['email'] ?? ''),
            'role' => (string) ($u['role'] ?? 'member'),
            'master_admin' => (bool) ($u['master_admin'] ?? false),
            'verified' => (bool) ($u['verified'] ?? false),
            'disabled' => (bool) ($u['disabled'] ?? false),
            'created_at' => $u['created_at'] ?? null,
            'membership' => $u['membership'] ?? null,
            'device' => $u['device'] ?? null,
            'reading' => $u['reading'] ?? ['pages' => 0, 'seconds' => 0],
        ];
    }
}
