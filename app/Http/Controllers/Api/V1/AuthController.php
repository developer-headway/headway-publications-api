<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HeadwayException;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\MailService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AuthController
{
    public function __construct(
        private AuthService $auth,
        private AuditService $audit,
        private MailService $mail
    ) {}

    private function sendTokenEmail(object $user, string $kind): string
    {
        $ttl = $kind === 'verify'
            ? (int) config('headway.verify_ttl_ms', 86400000)
            : (int) config('headway.reset_ttl_ms', 900000);

        $raw = $this->auth->issueToken((int) $user->id, $kind, $ttl);
        $route = $kind === 'verify' ? '/verify-email?token=' : '/reset-password?token=';
        $link = config('headway.frontend_url') . $route . $raw;
        $subject = $kind === 'verify' ? 'Headway: ઈમેલ ચકાસણી' : 'Headway: પાસવર્ડ પુનઃસ્થાપન';

        try {
            $this->mail->send($user->email, $subject, $link);
        } catch (\Throwable $e) {
            DB::table('tokens')->where('token_hash', ApiResponse::sha256($raw))->delete();
            throw new HeadwayException(503, 'ઈમેલ મોકલી શકાઈ નથી. સંચાલકનો સંપર્ક કરો.');
        }

        return $raw;
    }

    public function register(RegisterRequest $request)
    {
        $data = $request->validated();
        $name = $data['name'];
        $email = $data['email'];
        $password = $data['password'];

        $this->audit->limit('register-ip:'.$request->ip(), 30);
        $this->audit->limit('register:'.$email, 4);

        if (config('headway.production') && ! $this->mail->configured()) {
            throw new HeadwayException(503, 'રજિસ્ટ્રેશન માટે ઈમેલ સેવા સંચાલકે ગોઠવવાની બાકી છે.');
        }

        if (User::where('email', $email)->exists()) {
            throw new HeadwayException(409, 'આ ઈમેલ નોંધાયેલ છે. લૉગિન અથવા પાસવર્ડ પુનઃસ્થાપન વાપરો.');
        }

        try {
            $user = DB::transaction(function () use ($name, $email, $password) {
                $created = new User([
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => $this->auth->hashPassword($password),
                    'created_at' => ApiResponse::nowMs(),
                ]);
                $created->role = User::ROLE_MEMBER;
                $created->master_admin = false;
                $created->verified = false;
                $created->disabled = false;
                $created->save();

                $this->audit->log((int) $created->id, 'registered', 'terms accepted');

                return $created;
            });

            $this->sendTokenEmail($user, 'verify');
        } catch (HeadwayException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Member registration failed', [
                'email' => $email,
                'exception' => $e->getMessage(),
            ]);
            throw new HeadwayException(500, 'સેવામાં તકલીફ છે. ફરી પ્રયાસ કરો.');
        }

        return ApiResponse::ok([
            'ok' => true,
            'status' => true,
            'message' => 'ઈમેલમાં આવેલી ચકાસણી કડી ખોલો.',
            'data' => [
                'user' => [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'verified' => (bool) $user->verified,
                ],
            ],
        ], 201);
    }

    public function verifyEmail(Request $request)
    {
        $this->audit->limit('verify-ip:'.$request->ip(), 20);
        $token = $this->auth->consumeToken($request->input('token'), 'verify');

        DB::transaction(function () use ($token) {
            User::whereKey($token->user_id)->update(['verified' => true]);
            DB::table('tokens')->where('token_hash', $token->token_hash)->update(['used_at' => ApiResponse::nowMs()]);
        });

        return ApiResponse::ok(['ok' => true]);
    }

    public function resendVerification(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        if (! $user) {
            throw new HeadwayException(401, 'સૌપ્રથમ લૉગિન કરો.');
        }

        $this->audit->limit('verify:' . $user->id, 3, 3600000);
        if (! $user->verified) {
            $this->sendTokenEmail($user, 'verify');
        }

        return ApiResponse::ok(['ok' => true]);
    }

    public function login(Request $request)
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        $this->audit->limit('login:' . $email, 12);
        $this->audit->limit('login-ip:' . $request->ip(), 200);

        $user = User::active()->where('email', $email)->first();

        if (! $user || ! $this->auth->verifyPassword($password, $user->password_hash, (int) $user->id)) {
            throw new HeadwayException(401, 'ઈમેલ અથવા પાસવર્ડ ખોટો છે.');
        }

        $sess = $this->auth->createSession((int) $user->id);
        $this->audit->log((int) $user->id, 'login');

        $sidCookie = config('headway.cookies.prefix') . config('headway.cookies.sid', 'hbs_sid');
        $payload = ['ok' => true];

        // In hybrid local dev mode, also return session token so cross-PC frontends can use Bearer auth.
        if (config('headway.auth_mode') === 'hybrid') {
            $payload['session_token'] = $sess['token'];
            $payload['csrf'] = $sess['csrf'];
        }

        return ApiResponse::ok($payload)->withCookie(
            cookie($sidCookie, $sess['token'], 1440, '/', null, (bool) config('headway.production'), true, false, 'lax')
        );
    }

    public function logout(Request $request)
    {
        $session = $request->attributes->get('headway_session');
        if ($session) {
            DB::table('sessions')->where('token_hash', $session->token_hash)->delete();
        }

        $sidCookie = config('headway.cookies.prefix') . config('headway.cookies.sid', 'hbs_sid');
        return ApiResponse::ok(['ok' => true])->withoutCookie($sidCookie, '/');
    }

    public function forgotPassword(Request $request)
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $this->audit->limit('forgot:' . $email, 3, 3600000);
        $this->audit->limit('forgot-ip:' . $request->ip(), 30, 3600000);

        $user = User::active()->where('email', $email)->first();
        if ($user) {
            try {
                $this->sendTokenEmail($user, 'reset');
            } catch (\Throwable $e) {
                $this->audit->log((int) $user->id, 'reset_email_failed');
            }
        }

        return ApiResponse::ok([
            'ok' => true,
            'message' => 'ઈમેલ નોંધાયેલ હશે તો પુનઃસ્થાપનની કડી મોકલાશે. ન મળે તો સંચાલકનો સંપર્ક કરો.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $this->audit->limit('reset-ip:' . $request->ip(), 30);
        $password = (string) $request->input('password', '');
        $rawToken = (string) $request->input('token', '');

        if (! $this->auth->passwordValid($password)) {
            throw new HeadwayException(400, 'પાસવર્ડ ૧૨થી ૧૨૮ અક્ષરનો હોવો જોઈએ.');
        }

        $hash = $this->auth->hashPassword($password);

        DB::transaction(function () use ($rawToken, $hash) {
            $token = $this->auth->consumeToken($rawToken, 'reset');
            User::whereKey($token->user_id)->update(['password_hash' => $hash]);
            DB::table('tokens')->where('token_hash', $token->token_hash)->update(['used_at' => ApiResponse::nowMs()]);
            DB::table('sessions')->where('user_id', $token->user_id)->delete();
        });

        return ApiResponse::ok(['ok' => true]);
    }

    public function changePassword(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        if (! $user) {
            throw new HeadwayException(401, 'સૌપ્રથમ લૉગિન કરો.');
        }

        $this->audit->limit('change:' . $user->id, 6);
        $current = (string) $request->input('currentPassword', '');
        $newPassword = (string) $request->input('password', '');

        if (
            ! $this->auth->passwordValid($newPassword)
            || ! $this->auth->verifyPassword($current, $user->password_hash, (int) $user->id)
        ) {
            throw new HeadwayException(400, 'હાલનો પાસવર્ડ તપાસો. નવો પાસવર્ડ ૧૨થી ૧૨૮ અક્ષરનો રાખો.');
        }

        $hash = $this->auth->hashPassword($newPassword);

        DB::transaction(function () use ($user, $hash) {
            User::whereKey($user->id)->update(['password_hash' => $hash]);
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });

        $this->audit->log((int) $user->id, 'password_changed');
        return ApiResponse::ok(['ok' => true]);
    }
}
