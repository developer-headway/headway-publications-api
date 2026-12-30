<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Plan;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class PlanController
{
    public function index(Request $request)
    {
        $enabledParam = $request->query('enabled', '1');
        $allRows = Plan::all();

        $allCount = $allRows->count();
        $enabledCount = $allRows->where('enabled', true)->count();

        $rows = $enabledParam === 'all'
            ? $allRows
            : $allRows->filter(fn (Plan $plan): bool => (bool) $plan->enabled === filter_var($enabledParam, FILTER_VALIDATE_BOOLEAN));

        $items = $rows->map(function (object $plan): array {
            $isSingleBook = str_starts_with((string) $plan->id, 'book_');
            $amountPaise = (int) $plan->amount;

            return [
                'id' => (string) $plan->id,
                'name' => (string) $plan->name,
                'scope' => $isSingleBook ? 'single_book' : 'all_books',
                'requires_book' => $isSingleBook,
                'amount' => $amountPaise,
                'amount_inr' => round($amountPaise / 100, 2),
                'currency' => 'INR',
                'days' => $plan->days !== null ? (int) $plan->days : null,
                'is_lifetime' => $plan->days === null,
                'enabled' => (bool) $plan->enabled,
            ];
        })->values()->all();

        return ApiResponse::ok([
            'status' => true,
            'message' => 'Plans retrieved successfully.',
            'data' => [
                'counts' => [
                    'all' => $allCount,
                    'enabled' => $enabledCount,
                    'disabled' => $allCount - $enabledCount,
                ],
                'items' => $items,
            ],
        ]);
    }
}
