<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Master Admin promo/gift code resource.
 * Explicit whitelist — never exposes `code_hash`.
 */
class PromoCodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $c = is_object($this->resource) ? $this->resource : (object) $this->resource;

        return [
            'id' => (int) ($c->id ?? 0),
            'label' => (string) ($c->label ?? ''),
            'kind' => (string) ($c->kind ?? ''),
            'plan_scope' => (string) ($c->plan_scope ?? ''),
            'book_id' => isset($c->book_id) && $c->book_id !== null ? (int) $c->book_id : null,
            'book_title' => $c->book_title ?? null,
            'discount_type' => (string) ($c->discount_type ?? ''),
            'value' => (int) ($c->value ?? 0),
            'starts_at' => (int) ($c->starts_at ?? 0),
            'expires_at' => (int) ($c->expires_at ?? 0),
            'max_uses' => (int) ($c->max_uses ?? 0),
            'per_user_limit' => (int) ($c->per_user_limit ?? 0),
            'enabled' => (int) ($c->enabled ?? 0),
            'code_hint' => (string) ($c->code_hint ?? ''),
            'created_at' => (int) ($c->created_at ?? 0),
            'redeemed' => (int) ($c->redeemed ?? 0),
            'reserved' => (int) ($c->reserved ?? 0),
        ];
    }
}
