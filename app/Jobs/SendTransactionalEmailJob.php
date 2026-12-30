<?php

namespace App\Jobs;

use App\Services\MailService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Encrypted, after-commit transactional email job.
 * - `ShouldBeEncrypted` protects reset/verify token links inside the queue payload.
 * - `$afterCommit = true` ensures emails are never dispatched if a DB transaction rolls back.
 */
class SendTransactionalEmailJob implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 180];

    public function __construct(
        public string $to,
        public string $subject,
        public string $body
    ) {
        $this->afterCommit();
    }

    public function handle(MailService $mail): void
    {
        $mail->send($this->to, $this->subject, $this->body);
    }
}
