<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Jobs\SendTransactionalEmailJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MailService
{
    public function configured(): bool
    {
        if (config('headway.mail.resend_api_key') !== '' && config('headway.mail.from_address') !== '') {
            return true;
        }
        return config('headway.mail.mailer') === 'smtp'
            && config('headway.mail.host') !== ''
            && config('headway.mail.username') !== '';
    }

    public function sendQueued(string $to, string $subject, string $text): void
    {
        SendTransactionalEmailJob::dispatch($to, $subject, $text);
    }

    public function send(string $to, string $subject, string $text): void
    {
        $resendKey = (string) config('headway.mail.resend_api_key', '');
        $from = (string) config('headway.mail.from_address', '');

        if ($resendKey !== '' && $from !== '') {
            $res = Http::withToken($resendKey)->timeout(15)->post('https://api.resend.com/emails', [
                'from' => $from,
                'to' => [$to],
                'subject' => $subject,
                'text' => $text,
            ]);
            if (! $res->successful()) {
                throw new HeadwayException(503, 'Email delivery failed');
            }
            return;
        }

        if (! config('headway.production') && config('headway.mail.mailer', 'log') === 'log') {
            Log::info("[DEV MAIL] To: {$to} | Subject: {$subject} | Body: {$text}");
            return;
        }

        Mail::raw($text, function ($message) use ($to, $subject) {
            $message->to($to)->subject($subject);
        });
    }
}

