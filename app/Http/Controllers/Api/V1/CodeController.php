<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\PromotionService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class CodeController
{
    public function __construct(
        private PromotionService $promotions,
        private CatalogService $catalog,
        private AuditService $audit
    ) {}

    public function quote(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        $this->audit->limit('codequote:' . $user->id, 30);

        $bookId = $request->input('book_id') !== null && $request->input('book_id') !== ''
            ? (int) $request->input('book_id')
            : null;

        return ApiResponse::ok(
            $this->promotions->quote((int) $user->id, $request->input('code'), $request->input('plan'), false, $bookId)
        );
    }

    public function redeem(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        $this->audit->limit('coderedeem:' . $user->id, 20);

        $bookId = $request->input('book_id')
            ? (int) $this->catalog->find((int) $request->input('book_id'))['id']
            : null;

        return ApiResponse::ok(
            $this->promotions->redeem((int) $user->id, $request->input('code'), $request->input('plan'), $bookId)
        );
    }
}
