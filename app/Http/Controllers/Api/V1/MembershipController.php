<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HeadwayException;
use App\Http\Controllers\ApiController;
use App\Models\Device;
use App\Models\Grant;
use App\Models\User;
use App\Services\AssetUrlResolver;
use App\Services\MembershipService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;

class MembershipController extends ApiController
{
    public function show(
        Request $request,
        MembershipService $membership,
        AssetUrlResolver $assets
    ) {
        $user = $request->attributes->get('headway_user');
        if (! $user) {
            throw new HeadwayException(401, 'સૌપ્રથમ લૉગિન કરો.');
        }

        $now = ApiResponse::nowMs();
        $isAdmin = ($user->role ?? null) === User::ROLE_ADMIN;

        // Single eager-loaded query for active grants (with order, plan, and book)
        $activeGrants = Grant::query()
            ->active($now)
            ->where('user_id', (int) $user->id)
            ->with(['order.plan', 'book'])
            ->orderBy('book_id')
            ->orderByDesc('expires_at')
            ->get();

        $globalGrants = $activeGrants
            ->filter(fn (Grant $g): bool => $g->book_id === null)
            ->sortBy('starts_at')
            ->values()
            ->all();

        $global = $membership->evalGrants($globalGrants, $now);
        $hasBooks = $activeGrants->contains(fn (Grant $g): bool => $g->book_id !== null);

        $status = $isAdmin
            ? ['active' => true, 'all_books' => true, 'kind' => 'admin', 'expires_at' => null]
            : [
                'active' => $global['active'] || $hasBooks,
                'all_books' => $global['active'],
                'kind' => $global['active'] ? $global['kind'] : ($hasBooks ? 'single_book' : null),
                'expires_at' => $global['expires_at'],
            ];

        $selectedBooks = $activeGrants
            ->filter(fn (Grant $g): bool => $g->book_id !== null)
            ->groupBy('book_id')
            ->map(function ($grants) use ($assets): array {
                // Prefer lifetime grant if present, otherwise latest expiry
                $best = $grants->first(fn (Grant $g): bool => $g->expires_at === null) ?? $grants->first();
                $book = $best->book;
                $expiresAt = $best->expires_at !== null ? (int) $best->expires_at : null;

                return [
                    'book_id' => (int) $best->book_id,
                    'title' => (string) ($book?->title ?? ''),
                    'cover' => $assets->publicUrl($book?->cover),
                    'kind' => $expiresAt === null ? 'lifetime' : 'annual',
                    'plan_name' => (string) ($best->order?->plan?->name ?? ''),
                    'order_id' => (string) $best->order_id,
                    'starts_at' => (int) $best->starts_at,
                    'expires_at' => $expiresAt,
                    'valid_till' => $expiresAt !== null
                        ? Carbon::createFromTimestampMs($expiresAt)->format('d/m/Y')
                        : null,
                    'is_lifetime' => $expiresAt === null,
                ];
            })
            ->values()
            ->all();

        $device = Device::find((int) $user->id);
        $rawDevice = (string) $request->attributes->get('headway_device_raw', '');

        $globalExpiry = $status['expires_at'] !== null ? (int) $status['expires_at'] : null;

        return $this->successResponse([
            'membership' => [
                'active' => (bool) $status['active'],
                'all_books' => (bool) $status['all_books'],
                'kind' => $status['kind'],
                'expires_at' => $globalExpiry,
                'valid_till' => $globalExpiry !== null
                    ? Carbon::createFromTimestampMs($globalExpiry)->format('d/m/Y')
                    : null,
                'is_lifetime' => $status['kind'] === 'lifetime' || $status['kind'] === 'admin',
                'selected_books_count' => count($selectedBooks),
                'selected_books' => $selectedBooks,
            ],
            'device' => [
                'registered' => (bool) $device,
                'current' => $device && hash_equals((string) $device->getRawOriginal('token_hash'), ApiResponse::sha256($rawDevice)),
                'label' => (string) ($device?->label ?? ''),
                'activated_at' => $device ? (int) $device->activated_at : null,
            ],
        ], 'Membership details retrieved successfully.');
    }
}
