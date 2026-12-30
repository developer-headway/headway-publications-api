<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Device;
use App\Models\Plan;
use App\Services\MailService;
use App\Services\MembershipService;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class SessionController
{
    public function show(
        Request $request,
        MembershipService $membership,
        PaymentService $payments,
        MailService $mail
    ) {
        $user = $request->attributes->get('headway_user');
        $session = $request->attributes->get('headway_session');
        $guestRaw = (string) $request->attributes->get('headway_guest_raw', '');
        $deviceRaw = (string) $request->attributes->get('headway_device_raw', '');

        $prefix = config('headway.cookies.prefix', '');
        $guestCookieName = $prefix.config('headway.cookies.guest', 'hbs_guest');
        $newGuestCookie = null;

        if ($guestRaw === '') {
            $guestRaw = ApiResponse::randomHex(32);
            $newGuestCookie = cookie(
                $guestCookieName,
                $guestRaw,
                1440,
                '/',
                null,
                (bool) config('headway.production'),
                true,
                false,
                'lax'
            );
        }

        $device = $user ? Device::find((int) $user->id) : null;

        $response = ApiResponse::ok([
            'csrf' => $session ? $session->csrf : ApiResponse::sha256($guestRaw),
            'user' => $user ? $membership->publicUser($user) : null,
            'device' => [
                'registered' => (bool) $device,
                'current' => $device && hash_equals((string) $device->getRawOriginal('token_hash'), ApiResponse::sha256($deviceRaw)),
                'label' => $device->label ?? '',
            ],
            'plans' => Plan::all()->all(),
            'payment_ready' => $payments->configured(),
            'email_ready' => ! config('headway.production') || $mail->configured(),
            'support' => config('headway.support_email'),
            'legal' => config('headway.legal'),
        ]);

        return $newGuestCookie ? $response->withCookie($newGuestCookie) : $response;
    }
}

