<?php

namespace App\Services;

use App\Jobs\SendServiceRequestEmail;
use App\Models\NotificationLog;
use App\Models\ServiceRequest;
use App\Support\PhoneNumber;
use App\Support\Setting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Emails a submitted digital-service requirement form to the sales mailbox (setting sales.notify_email) with
 * Reply-To the client. Queued once per request (NotificationLog dedupe key); when the mailbox is not configured the
 * notification is recorded as skipped — submission never fails because of email.
 */
class ServiceRequestNotifier
{
    public const EVENT = 'service_request_staff';

    /** @param  array<string, mixed>  $form  config('service_forms.<kind>') */
    public function notifyNew(ServiceRequest $sr, array $form): void
    {
        $dedupe = 'mail:'.self::EVENT.':staff:'.$sr->number;
        $to = trim((string) Setting::get('sales.notify_email'));
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->log($dedupe, 'skipped', 'Sales notification email is not configured (Admin → Settings → Sales).');

            return;
        }

        $sr->loadMissing('user', 'plan.category');
        $user = $sr->user;
        $vars = [
            'service' => $sr->plan?->category?->name ?? Str::headline($sr->kind),
            'plan' => $sr->plan?->name ?? '—',
            'number' => $sr->number,
            'customer' => $user?->name ?? '—',
            'email' => $user?->email ?? '—',
            'phone' => PhoneNumber::display($sr->requirements['phone'] ?? null) ?: '—',
            'requirements' => self::requirementsText($sr, $form),
            'files' => ($n = $sr->attachments()->count()) ? $n.' '.Str::plural('file', $n).' (download from the staff dashboard)' : 'none',
            'url' => route('admin.requests.show', $sr),
        ];

        if (! $log = $this->log($dedupe, 'pending')) {
            return; // already queued for this request
        }
        // Stored encrypted so a failed email can be retried from Admin → Notifications (that retry has no Reply-To).
        $log->payload = json_encode(['type' => 'lead_email', 'to' => $to, 'template' => 'staff_service_request', 'vars' => $vars, 'reply_to' => $user?->email], JSON_UNESCAPED_UNICODE);
        $log->save();

        SendServiceRequestEmail::dispatch($log->id, $to, 'staff_service_request', $vars, $user?->email, $user?->name);
    }

    /** Every form field as "Label: value" (select values shown by their label, empty values as "—"). */
    public static function requirementsText(ServiceRequest $sr, array $form): string
    {
        $lines = [];
        foreach ($form['fields'] ?? [] as $field) {
            [$name, $label, , , $options] = array_pad($field, 5, null);
            $value = $sr->requirements[$name] ?? null;
            $value = is_array($options) && isset($options[$value]) ? $options[$value] : trim((string) $value);
            if ($value === '') {
                $value = '—';
            }
            $lines[] = str_contains($value, "\n")
                ? $label.":\n  ".str_replace("\n", "\n  ", str_replace("\r\n", "\n", $value))
                : $label.': '.$value;
        }

        return implode("\n", $lines);
    }

    private function log(string $dedupe, string $status, ?string $error = null): ?NotificationLog
    {
        try {
            return NotificationLog::create(['dedupe_key' => Str::limit($dedupe, 160, ''), 'event' => self::EVENT, 'channel' => 'mail', 'status' => $status, 'error' => $error]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
