<?php

namespace App\Jobs;

use App\Mail\TemplatedMail;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Staff email for a digital-service requirement form: same guarantees as SendLeadEmail (log row = dedupe guard,
 * retries, transport errors recorded by type only), plus Reply-To set to the client so the team can answer directly.
 */
class SendServiceRequestEmail extends SendLeadEmail
{
    public function __construct(int $logId, string $to, string $template, array $vars = [], public ?string $replyToEmail = null, public ?string $replyToName = null)
    {
        parent::__construct($logId, $to, $template, $vars);
    }

    public function handle(): void
    {
        $log = NotificationLog::find($this->logId);
        if (! $log || $log->status === 'sent') {
            return;
        }

        $mail = new TemplatedMail($this->template, $this->vars);
        if ($this->replyToEmail) {
            $mail->replyTo($this->replyToEmail, $this->replyToName);
        }

        $log->increment('attempts');
        try {
            Mail::to($this->to)->sendNow($mail);
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error' => 'Mail transport error ('.class_basename($e).')']);
            Log::warning('Service request email failed', ['log_id' => $log->id, 'event' => $log->event, 'error' => class_basename($e)]);
            throw $e;
        }

        $log->update(['status' => 'sent', 'error' => null]);
    }
}
