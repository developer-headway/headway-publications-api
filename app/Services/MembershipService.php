<?php

namespace App\Services;

use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;

class MembershipService
{
    public const DAY_MS = 86400000;

    /**
     * Exact port of evalGrants() from server/core.cjs
     */
    public function evalGrants(array $grants, int $now): array
    {
        foreach ($grants as $g) {
            if ($g->expires_at === null && $g->starts_at <= $now) {
                return ['active' => true, 'kind' => 'lifetime', 'expires_at' => null];
            }
        }

        $end = $now;
        $active = false;

        foreach ($grants as $g) {
            if ($g->expires_at !== null && $g->starts_at <= $end && $g->expires_at > $now) {
                $end = max($end, (int) $g->expires_at);
                $active = true;
            }
        }

        return [
            'active' => $active,
            'kind' => count($grants) > 0 ? 'annual' : null,
            'expires_at' => $active ? $end : null,
        ];
    }

    /**
     * Exact port of membership() from server/core.cjs
     */
    public function status(int $userId, ?int $now = null, ?int $bookId = null): array
    {
        $now = $now ?? ApiResponse::nowMs();

        $grants = DB::table('grants')
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->orderBy('starts_at')
            ->get()
            ->all();

        $globalGrants = array_values(array_filter($grants, fn ($g) => $g->book_id === null));
        $global = $this->evalGrants($globalGrants, $now);

        $byBook = [];
        foreach ($grants as $g) {
            if ($g->book_id !== null) {
                $byBook[(int) $g->book_id][] = $g;
            }
        }

        $books = [];
        foreach ($byBook as $bid => $list) {
            $res = $this->evalGrants($list, $now);
            if ($res['active']) {
                $books[$bid] = $res;
            }
        }

        if ($bookId !== null) {
            if ($global['active']) {
                return array_merge($global, ['all_books' => true, 'books' => (object) $books]);
            }
            $single = $books[$bookId] ?? ['active' => false, 'kind' => null, 'expires_at' => null];
            return array_merge($single, ['all_books' => false, 'books' => (object) $books]);
        }

        $hasBooks = count($books) > 0;

        return [
            'active' => $global['active'] || $hasBooks,
            'all_books' => $global['active'],
            'kind' => $global['active'] ? $global['kind'] : ($hasBooks ? 'single_book' : null),
            'expires_at' => $global['expires_at'],
            'books' => (object) $books,
        ];
    }

    public function publicUser(object $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'master_admin' => (bool) $user->master_admin,
            'verified' => (bool) $user->verified,
            'membership' => $user->role === 'admin'
                ? ['active' => true, 'kind' => 'admin', 'expires_at' => null, 'all_books' => true, 'books' => (object) []]
                : $this->status((int) $user->id),
        ];
    }
}

