<?php

namespace App\Services\Provisioning;

use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\Service;
use App\Models\User;
use App\Services\DeploymentService;
use App\Services\OrderException;
use App\Support\ActivationGuard;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One-click actions on a delivered server over SSH: reboot, restart app, reset app login, suspend (stop app),
 * unsuspend (start app) and reinstall fresh (delete the app + data, then a new install). Only reviewed scripts from
 * config('provisioning.server_actions') / recipes.<kind>.actions run; the server password is never logged.
 */
class ServerActions
{
    public function __construct(private RemoteTransport $transport, private RecipeRegistry $recipes, private DeploymentService $deployments) {}

    /** Script template for an action on this product, or null when not offered. */
    public function command(Service $service, string $action): ?string
    {
        $base = config('provisioning.server_actions.'.$action);
        if (! $base) {
            return null;
        }

        return $this->recipes->recipe($service->kind)['actions'][$action] ?? $base['command'];
    }

    /** @return array<string, string> action => label, offered for this service (optionally customer-facing only). */
    public function available(Service $service, bool $customer = false): array
    {
        if (! $this->liveOn() || ! $service->server_id) {
            return [];
        }
        $out = [];
        foreach (config('provisioning.server_actions') as $key => $meta) {
            if ($customer && ! ($meta['customer'] ?? false)) {
                continue;
            }
            if ($this->command($service, $key) !== null) {
                $out[$key] = $meta['label'];
            }
        }

        return $out;
    }

    public function liveOn(): bool
    {
        return (bool) config('provisioning.live_enabled') && config('provisioning.worker') === 'ssh';
    }

    /** A reboot never blocks the panel for longer than this, even if the server never answers again. */
    public const REBOOT_WINDOW_SECONDS = 600;

    /** When the reboot that is still in progress started, or null. Cleared by ServerStats once the server is back. */
    public function rebootStartedAt(Service $service): ?Carbon
    {
        $at = $service->config['reboot_started_at'] ?? null;
        if (! $at) {
            return null;
        }
        $at = Carbon::parse($at);

        return $at->diffInSeconds(now(), true) < self::REBOOT_WINDOW_SECONDS ? $at : null;
    }

    public function clearReboot(Service $service): void
    {
        $config = $service->fresh()?->config ?? [];
        if (array_key_exists('reboot_started_at', $config)) {
            unset($config['reboot_started_at']);
            $service->forceFill(['config' => $config])->save();
        }
    }

    /** Nothing else may run on the server while it reboots (it would only fail with "could not reach SSH"). */
    private function guardReboot(Service $service): void
    {
        if ($at = $this->rebootStartedAt($service)) {
            throw new OrderException('The server is rebooting (started '.$at->diffForHumans().'). The buttons work again on their own once it is back online — usually 1–2 minutes.');
        }
    }

    /**
     * Server actions on this service, newest first: what ran, who pressed it (customer or staff) and whether it
     * worked. Read from the audit trail, which never holds passwords or tokens.
     *
     * @return Collection<int, AuditLog>
     */
    public function history(Service $service, int $limit = 10)
    {
        return AuditLog::with('user:id,name,email')
            ->where('subject_type', $service->getMorphClass())->where('subject_id', $service->id)
            ->whereIn('action', ['server.action', 'server.action_failed', 'server.root_password_reset', 'server.root_password_reset_failed', 'service.reinstall_started'])
            ->latest('id')->limit($limit)->get();
    }

    /** Plain words for one history row: [what, ok]. */
    public static function describe(AuditLog $log): array
    {
        $action = $log->meta['action'] ?? null;
        $label = match ($log->action) {
            'server.root_password_reset', 'server.root_password_reset_failed' => 'Root password changed',
            'service.reinstall_started' => 'Reinstall fresh',
            default => $action === 'reboot' ? 'Reboot' : (string) config('provisioning.server_actions.'.$action.'.label', Str::headline((string) $action)),
        };
        $state = match ($log->action) {
            'server.action_failed', 'server.root_password_reset_failed' => 'failed',
            default => 'ok',
        };

        return [$label, $state];
    }

    /**
     * Run one action now and return [ok, message, output-tail]. Throws OrderException for things the user must fix.
     *
     * @return array{ok: bool, message: string, output: string}
     */
    public function run(Service $service, string $action, User $actor): array
    {
        $template = $this->command($service, $action);
        if ($template === null || ! $this->liveOn()) {
            throw new OrderException('This action is not available for this service.');
        }
        $server = $service->server;
        if (! $server) {
            throw new OrderException('No server is assigned to this service.');
        }
        $this->guardReboot($service);
        // Checked before anything runs on the server: an unpaid service must not even be started.
        if ($action === 'start_app') {
            ActivationGuard::assertService($service);
        }
        if (in_array($action, ['restart_app', 'reset_login'], true) && $service->status === 'suspended') {
            throw new OrderException('This service is suspended. Unsuspend it first.');
        }

        $script = str_starts_with($template, '@') ? RecipeRegistry::script(substr($template, 1)) : $template;
        $secret = (string) $server->ssh_credential;

        try {
            $fingerprint = $this->transport->connect($server, $server->ssh_host_fingerprint ?: null);
            if (! $server->ssh_host_fingerprint) {
                $server->forceFill(['ssh_host_fingerprint' => $fingerprint])->save();
            }
            $result = $this->transport->exec($script);
        } catch (TransportException $e) {
            Audit::log('server.action_failed', $service, ['action' => $action, 'reason' => mb_substr($e->getMessage(), 0, 200)], $actor->id);
            throw new OrderException(self::unreachable($e));
        } finally {
            $this->transport->disconnect();
        }

        $output = trim((string) $result['stdout']);
        if ($secret !== '' && strlen($secret) >= 4) {
            $output = str_replace($secret, '••••', $output);
        }
        $tail = mb_substr(implode("\n", array_slice(preg_split('/\R/', $output) ?: [], -6)), 0, 600);
        $ok = $result['exit'] === 0;
        Audit::log($ok ? 'server.action' : 'server.action_failed', $service, ['action' => $action, 'exit' => $result['exit']], $actor->id);

        if ($ok) {
            match ($action) {
                'stop_app' => $service->update(['status' => 'suspended']),
                'start_app' => $service->update(['status' => 'active']),
                'reboot' => $this->markRebooting($service),
                default => null,
            };
        }

        $label = config('provisioning.server_actions.'.$action.'.label');

        return ['ok' => $ok, 'message' => $ok ? $label.' — done.' : $label.' failed (exit '.$result['exit'].').', 'output' => $tail];
    }

    private function markRebooting(Service $service): void
    {
        $service->forceFill(['config' => array_merge($service->fresh()->config ?? [], ['reboot_started_at' => now()->toIso8601String()])])->save();
        $service->refresh();
        Cache::forget(ServerStats::cacheKey($service));
    }

    /** Customers see a plain explanation; the technical reason stays in brackets for staff and support. */
    private static function unreachable(TransportException $e): string
    {
        return 'Could not reach the server right now — it may be restarting, or SSH is blocked by a firewall. Wait a minute and try again. ('.$e->getMessage().')';
    }

    /**
     * The app's own login secret kept on the server (OpenClaw login token, Hermes Workspace password), when the
     * product has one: recipes.<kind>.app_secret = [script, label, button].
     *
     * @return array{script: string, label: string, button: string}|null
     */
    public function appSecretMeta(Service $service): ?array
    {
        if (! $this->liveOn() || ! $service->server_id || $service->status !== 'active') {
            return null;
        }

        return $this->recipes->recipe($service->kind)['app_secret'] ?? null;
    }

    /**
     * Read the app login secret from the server for the signed-in owner. The value goes back to the browser only:
     * it is never stored, logged or written to the audit trail (only the fact that it was viewed is).
     */
    public function appSecret(Service $service, User $actor): string
    {
        $meta = $this->appSecretMeta($service) ?? throw new OrderException('This service has no app login to show.');
        $server = $service->server ?? throw new OrderException('No server is assigned to this service.');
        $this->guardReboot($service);
        $template = $meta['script'];
        $script = str_starts_with($template, '@') ? RecipeRegistry::script(substr($template, 1)) : $template;

        try {
            $fingerprint = $this->transport->connect($server, $server->ssh_host_fingerprint ?: null);
            if (! $server->ssh_host_fingerprint) {
                $server->forceFill(['ssh_host_fingerprint' => $fingerprint])->save();
            }
            $result = $this->transport->exec($script);
        } catch (TransportException $e) {
            Audit::log('server.app_secret_failed', $service, ['reason' => mb_substr($e->getMessage(), 0, 200)], $actor->id);
            throw new OrderException(self::unreachable($e));
        } finally {
            $this->transport->disconnect();
        }

        if ($result['exit'] !== 0 || ! preg_match('/^TOKEN=([A-Za-z0-9._-]{8,200})$/m', (string) $result['stdout'], $m)) {
            Audit::log('server.app_secret_failed', $service, ['exit' => $result['exit']], $actor->id);
            throw new OrderException('The '.$meta['label'].' could not be read from the server. Try again, or open a support ticket.');
        }
        Audit::log('server.app_secret_viewed', $service, ['label' => $meta['label']], $actor->id);

        return $m[1];
    }

    /** Root password reset is offered for live, password-based root logins only (never for SSH-key servers). */
    public function canResetRootPassword(Service $service): bool
    {
        $server = $service->server;
        if (! $this->liveOn() || ! $server || $service->status !== 'active' || ($server->ssh_user ?: 'root') !== 'root') {
            return false;
        }
        $secret = (string) $server->ssh_credential;

        return $secret !== '' && ! str_contains($secret, 'PRIVATE KEY');
    }

    /**
     * Set a new root password on the server (chpasswd) and save it, encrypted, as the panel's login: the customer's
     * own choice, or a random 20-character one. The password travels base64-encoded (no shell quoting issues),
     * is never logged and is redacted from any error text.
     *
     * @return array{ok: bool, message: string}
     */
    public function resetRootPassword(Service $service, User $actor, ?string $chosen = null): array
    {
        if (! $this->canResetRootPassword($service)) {
            throw new OrderException('Root password reset is not available for this server.');
        }
        $this->guardReboot($service);
        $server = $service->server;
        $new = $chosen ?? Str::password(20, symbols: false);
        $encoded = base64_encode($new);

        try {
            $fingerprint = $this->transport->connect($server, $server->ssh_host_fingerprint ?: null);
            if (! $server->ssh_host_fingerprint) {
                $server->forceFill(['ssh_host_fingerprint' => $fingerprint])->save();
            }
            $result = $this->transport->exec("set -e\nnew=\$(printf '%s' '{$encoded}' | base64 -d)\nprintf 'root:%s\\n' \"\$new\" | chpasswd\necho 'Root password changed.'");
        } catch (TransportException $e) {
            Audit::log('server.root_password_reset_failed', $service, ['reason' => mb_substr(str_replace($new, '••••', $e->getMessage()), 0, 200)], $actor->id);
            throw new OrderException(self::unreachable($e));
        } finally {
            $this->transport->disconnect();
        }

        if ($result['exit'] !== 0) {
            Audit::log('server.root_password_reset_failed', $service, ['exit' => $result['exit']], $actor->id);

            return ['ok' => false, 'message' => 'The server did not accept the new password (exit '.$result['exit'].'). Your old password still works.'];
        }

        $server->update(['ssh_credential' => $new]);
        Audit::log('server.root_password_reset', $service, [], $actor->id);

        return ['ok' => true, 'message' => $chosen !== null
            ? 'Root password changed. Use your new password for SSH from now on.'
            : 'New root password set. Press Show under Server login to see it.'];
    }

    /** "Reinstall fresh" needs a reviewed wipe script for this product. */
    public function canReinstall(Service $service): bool
    {
        return $this->liveOn() && $service->server_id && $this->command($service, 'wipe_app') !== null
            && in_array($service->status, ['active', 'suspended', 'failed'], true);
    }

    /** Reinstall fresh: delete the app and its data, then start a brand-new install (returns the deployment to watch). */
    public function reinstall(Service $service, User $actor): Deployment
    {
        if (! in_array($service->status, ['active', 'suspended', 'failed'], true)) {
            throw new OrderException('Only a delivered service can be reinstalled.');
        }
        // Before the wipe: never delete an app that may not be installed again.
        ActivationGuard::assertService($service);
        $wipe = $this->run($service, 'wipe_app', $actor);
        if (! $wipe['ok']) {
            throw new OrderException($wipe['message'].' '.$wipe['output']);
        }

        // wiped_at stops a later install from "resuming" steps that were done before the wipe.
        $service->update(['status' => 'pending_provisioning', 'config' => array_merge($service->config ?? [], ['wiped_at' => now()->toDateTimeString()])]);
        $service->server?->update(['deployment_status' => 'none']);
        Audit::log('service.reinstall_started', $service, [], $actor->id);

        return $this->deployments->deploy($service->fresh('order', 'server', 'plan.resourceProfile'), $actor, 'live');
    }
}
