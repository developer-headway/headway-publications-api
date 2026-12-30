<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HeadwayException;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\MembershipService;
use App\Services\WatermarkService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReaderController
{
    public function __construct(
        private CatalogService $catalog,
        private MembershipService $membership,
        private WatermarkService $watermark,
        private AuditService $audit
    ) {}

    private function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64urlDecode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'));
    }

    public function pageToken(Request $request)
    {
        $bookId = (int) $request->input('book');
        $page = (int) $request->input('page');
        $this->catalog->validPage($bookId, $page);

        $user = $request->attributes->get('headway_user');
        $session = $request->attributes->get('headway_session');
        $deviceRaw = (string) $request->attributes->get('headway_device_raw', '');

        $this->audit->limit('pagetoken:'.$user->id, 180, 60000);

        $payload = $this->base64url(json_encode([
            'u' => (int) $user->id,
            'b' => $bookId,
            'p' => $page,
            's' => $session->token_hash,
            'd' => ApiResponse::sha256($deviceRaw),
            'e' => ApiResponse::nowMs() + (int) config('headway.page_token_ttl_ms', 60000),
        ]));

        $sig = hash_hmac('sha256', $payload, config('headway.secret'));

        return ApiResponse::ok([
            'url' => '/api/page?token='.$payload.'.'.$sig,
        ]);
    }

    public function page(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        $session = $request->attributes->get('headway_session');
        $deviceRaw = (string) $request->attributes->get('headway_device_raw', '');

        $this->audit->limit('page:'.$user->id, 180, 60000);

        $parts = explode('.', (string) $request->query('token', ''));
        if (count($parts) !== 2 || ! hash_equals(hash_hmac('sha256', $parts[0], config('headway.secret')), $parts[1])) {
            throw new HeadwayException(403, 'વાંચન કડી માન્ય નથી.');
        }

        $t = json_decode($this->base64urlDecode($parts[0]), true);
        if (
            ! is_array($t)
            || ($t['u'] ?? null) !== (int) $user->id
            || ($t['s'] ?? '') !== $session->token_hash
            || ($t['d'] ?? '') !== ApiResponse::sha256($deviceRaw)
            || ($t['e'] ?? 0) < ApiResponse::nowMs()
        ) {
            throw new HeadwayException(403, 'વાંચન કડીની સમયમર્યાદા પૂરી થઈ છે.');
        }

        $bookId = (int) $t['b'];
        $page = (int) $t['p'];
        $this->catalog->validPage($bookId, $page);

        // Verify book-level membership grant
        if ($user->role !== 'admin' && ! $this->membership->status((int) $user->id, ApiResponse::nowMs(), $bookId)['active']) {
            throw new HeadwayException(403, 'આ પુસ્તક વાંચવા માટે સક્રિય સભ્યપદ જરૂરી છે.');
        }

        $webp = $this->watermark->renderPage($bookId, $page, $user);

        return response($webp, 200, [
            'Content-Type' => 'image/webp',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'no-store, no-cache, private, max-age=0',
        ]);
    }

    public function progress(Request $request)
    {
        $bookId = (int) $request->input('book');
        $page = (int) $request->input('page');
        $this->catalog->validPage($bookId, $page);

        $user = $request->attributes->get('headway_user');
        $this->audit->limit('heartbeat:'.$user->id, 120, 60000);

        $now = ApiResponse::nowMs();
        $last = DB::table('reading_pages')->where('user_id', $user->id)->max('updated_at') ?? $now;
        $seconds = max(0, min(30, intdiv($now - (int) $last, 1000)));

        DB::transaction(function () use ($user, $bookId, $page, $seconds, $now) {
            $existing = DB::table('reading_pages')
                ->where('user_id', $user->id)
                ->where('book_id', $bookId)
                ->where('page', $page)
                ->first();

            if ($existing) {
                DB::table('reading_pages')
                    ->where('user_id', $user->id)
                    ->where('book_id', $bookId)
                    ->where('page', $page)
                    ->update(['seconds' => $existing->seconds + $seconds, 'updated_at' => $now]);
            } else {
                DB::table('reading_pages')->insert([
                    'user_id' => $user->id,
                    'book_id' => $bookId,
                    'page' => $page,
                    'seconds' => $seconds,
                    'updated_at' => $now,
                ]);
            }

            DB::table('progress')->updateOrInsert(
                ['user_id' => $user->id, 'book_id' => $bookId],
                ['last_page' => $page, 'updated_at' => $now]
            );
        });

        return ApiResponse::ok(['ok' => true, 'seconds_added' => $seconds]);
    }

    public function bookmark(Request $request)
    {
        $bookId = (int) $request->input('book');
        $page = (int) $request->input('page');
        $this->catalog->validPage($bookId, $page);

        $user = $request->attributes->get('headway_user');
        $this->audit->limit('bookmark:'.$user->id, 60, 60000);

        if ($request->boolean('remove')) {
            DB::table('bookmarks')
                ->where('user_id', $user->id)
                ->where('book_id', $bookId)
                ->where('page', $page)
                ->delete();
        } else {
            DB::table('bookmarks')->updateOrInsert(
                ['user_id' => $user->id, 'book_id' => $bookId, 'page' => $page],
                ['note' => mb_substr((string) $request->input('note', ''), 0, 1000), 'created_at' => ApiResponse::nowMs()]
            );
        }

        return ApiResponse::ok(['ok' => true]);
    }
}

