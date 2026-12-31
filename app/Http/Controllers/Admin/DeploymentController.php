<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Service;
use App\Services\DeploymentService;
use App\Services\OrderException;
use App\Services\Provisioning\RecipeRegistry;
use App\Services\Provisioning\ServerActions;
use App\Services\Provisioning\ServerStats;
use App\Support\Audit;
use App\Support\Setting;
use App\Support\StaffLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DeploymentController extends Controller
{
    public function __construct(private DeploymentService $deployments) {}

    public function show(Request $request, Deployment $deployment): View
    {
        abort_unless($request->user()->hasPermission('deployments.view'), 403);

        return view('admin.deployments.show', ['deployment' => $deployment->load('service.order', 'server', 'logs')]);
    }

    /** Live terminal feed: new log lines after `after` (log id) plus the current status. Never includes secrets. */
    public function log(Request $request, Deployment $deployment): JsonResponse
    {
        abort_unless($request->user()->hasPermission('deployments.view'), 403);
        $after = (int) $request->query('after', 0);

        return response()->json([
            'status' => $deployment->status,
            'finished' => ! in_array($deployment->status, ['queued', 'preflight', 'running'], true),
            'completed_steps' => $deployment->completed_steps ?? [],
            'failed_step' => $deployment->failed_step,
            'lines' => $deployment->logs()->where('id', '>', $after)->orderBy('id')->limit(500)->get()
                ->map(fn ($l) => ['id' => $l->id, 'time' => Carbon::parse($l->created_at)->format('H:i:s'), 'level' => $l->level, 'step' => $l->step, 'message' => $l->message])
                ->values(),
        ]);
    }

    /**
     * Staff choose the app address when the customer picked "Use a DeveloperJet address" (or has not verified their
     * own domain yet). DeveloperJet controls this DNS, so it is used by the installer without a TXT check. The
     * DNS A record must point at the assigned server before the HTTPS step can succeed.
     */
    public function domain(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('servers.assign'), 403);
        abort_unless($service->needsDomain(), 404);
        $data = $request->validate([
            'assigned_domain' => ['required', 'string', 'max:190', 'regex:/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/i'],
        ], ['assigned_domain.regex' => 'Enter a hostname like client1.developerjet.com (no http:// or slashes).']);

        $domain = strtolower($data['assigned_domain']);
        if ($this->domainTaken($service, $domain)) {
            return back()->withErrors(['assigned_domain' => 'This address is already used by another service.']);
        }

        $this->saveDomain($service, $domain);

        return back()->with('success', 'App address set to '.$domain.'. Point its DNS A record at the server before deploying.');
    }

    /**
     * One-step setup from the order page: staff paste the VPS bought for this order (IP, SSH user, root password or
     * key) and, for apps that need a web address, the subdomain. The server record is created with the plan's size,
     * assigned to the service, and the service is then ready for Deploy. Supplier, cost and renewal details are
     * optional and can be filled in later under Infrastructure → Servers.
     */
    public function setup(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('servers.assign'), 403);
        if (! in_array($service->status, ['pending_provisioning', 'failed'], true)) {
            return back()->with('error', 'Server details can only be changed while the service is awaiting setup.');
        }

        $needsAddress = $service->needsDomain() && ! ($service->domain_verified && $service->custom_domain);
        $profile = $service->plan?->resourceProfile;

        $data = $request->validate([
            // Either a server already added under Infrastructure → Servers, or a new VPS typed in here.
            'server_id' => ['nullable', 'integer', 'exists:servers,id'],
            'ip_address' => ['required_without:server_id', 'nullable', 'ip'],
            'ssh_port' => ['nullable', 'integer', 'between:1,65535'],
            'ssh_user' => ['nullable', 'alpha_dash', 'max:40'],
            // Root password or private key: stored encrypted (Server::ssh_credential), never displayed again.
            'ssh_password' => [$service->server_id ? 'nullable' : 'required_without:server_id', 'nullable', 'string', 'max:8000'],
            'assigned_domain' => [$needsAddress ? 'required' : 'nullable', 'string', 'max:190', 'regex:/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/i'],
            // Only for plans without a catalogue size.
            'vcpu' => [$profile ? 'nullable' : 'required', 'integer', 'min:1', 'max:256'],
            'ram_gb' => [$profile ? 'nullable' : 'required', 'integer', 'min:1', 'max:4096'],
            'disk_gb' => [$profile ? 'nullable' : 'required', 'integer', 'min:1', 'max:'.StaffLimits::MAX_SMALL],
        ], [
            'ssh_password.required' => 'Enter the root password (or SSH key) of the VPS.',
            'ssh_password.required_without' => 'Enter the root password (or SSH key) of the VPS, or pick a server you already added.',
            'ip_address.required_without' => 'Enter the VPS IP address, or pick a server you already added.',
            'assigned_domain.required' => 'This app needs a web address, e.g. client1.developerjet.com.',
            'assigned_domain.regex' => 'Enter a hostname like client1.developerjet.com (no http:// or slashes).',
        ]);

        $domain = isset($data['assigned_domain']) ? strtolower($data['assigned_domain']) : null;
        if ($domain && $this->domainTaken($service, $domain)) {
            return back()->withInput($request->except('ssh_password'))->withErrors(['assigned_domain' => 'This address is already used by another service.']);
        }

        // Products that serve two apps (AI Complete Bundle: n8n + Hermes Workspace) need a second address.
        $second = $service->needsDomain() ? app(RecipeRegistry::class)->secondDomain($service->kind) : null;
        if ($second) {
            $key = $second['key'];
            $extra = $request->validate([
                $key => ['required', 'string', 'max:190', 'regex:'.RecipeRegistry::DOMAIN_REGEX],
            ], [
                $key.'.required' => 'Enter the '.$second['label'].', e.g. '.($second['example'] ?? 'app2.developerjet.com').'.',
                $key.'.regex' => 'Enter a hostname like '.($second['example'] ?? 'app2.developerjet.com').' (no http:// or slashes).',
            ]);
            $secondValue = strtolower($extra[$key]);
            if ($secondValue === ($domain ?? $service->appDomain())) {
                return back()->withInput($request->except('ssh_password'))->withErrors([$key => 'Use a different address from the '.($second['main_label'] ?? 'app address').'.']);
            }
            if ($this->domainTaken($service, $secondValue)) {
                return back()->withInput($request->except('ssh_password'))->withErrors([$key => 'This address is already used by another service.']);
            }
            if (($service->config[$key] ?? null) !== $secondValue) {
                $service->forceFill(['config' => array_merge($service->config ?? [], [$key => $secondValue])])->save();
                Audit::log('service.domain_assigned', $service, [$key => $secondValue]);
            }
        }

        $port = (int) ($data['ssh_port'] ?? 22);
        $size = $profile
            ? ['vcpu' => (int) $profile->vcpu, 'ram_gb' => (int) $profile->ram_gb, 'disk_gb' => (int) $profile->disk_gb]
            : ['vcpu' => (int) $data['vcpu'], 'ram_gb' => (int) $data['ram_gb'], 'disk_gb' => (int) $data['disk_gb']];

        // A server already in inventory: just set the address and assign it (size/access checks run in assign()).
        if (! empty($data['server_id'])) {
            try {
                DB::transaction(function () use ($request, $service, $data, $domain, $profile, $size) {
                    if ($domain) {
                        $this->saveDomain($service, $domain);
                    }
                    if ((int) $service->server_id !== (int) $data['server_id']) {
                        $picked = Server::findOrFail($data['server_id']);
                        $picked->forceFill(['ssh_host_fingerprint' => null])->save(); // new order: pin its host key afresh
                        $this->deployments->assign($service->fresh(), $picked->fresh(), $request->user(), $profile ? null : $size);
                    }
                });
            } catch (OrderException $e) {
                return back()->withInput($request->except('ssh_password'))->with('error', $e->getMessage());
            }

            return $this->afterSave($request, $service, 'Server assigned'.($domain ? ' and app address set to '.$domain : '').'.');
        }

        // The same IP may already be in inventory: reuse it only if it is this service's server or free.
        $server = Server::where('ip_address', $data['ip_address'])->where('ssh_port', $port)->first();
        if ($server && $server->id !== $service->server_id && ($server->status !== 'available' || $server->assigned_order_id || $server->assigned_user_id)) {
            return back()->withInput($request->except('ssh_password'))->withErrors(['ip_address' => $this->inUseMessage($server)]);
        }

        try {
            DB::transaction(function () use ($request, $service, $server, $data, $port, $size, $domain, $profile) {
                $server ??= $service->server_id ? Server::find($service->server_id) : null;
                $server ??= new Server(['status' => 'available', 'deployment_status' => 'none']);
                $isNew = ! $server->exists;

                $attrs = [
                    'label' => $server->label ?: trim(($service->order?->number ?? 'SRV').' · '.($service->plan?->name ?? $service->kind)),
                    'ip_address' => $data['ip_address'],
                    'ssh_port' => $port,
                    'ssh_user' => $data['ssh_user'] ?? 'root',
                    'role' => 'customer_vps',
                    'access_model' => $service->plan?->access_model ?? 'unmanaged',
                    'cpu_capacity' => max((int) $server->cpu_capacity, $size['vcpu']),
                    'ram_capacity_gb' => max((int) $server->ram_capacity_gb, $size['ram_gb']),
                    'storage_capacity_gb' => max((int) $server->storage_capacity_gb, $size['disk_gb']),
                ];
                if (! empty($data['ssh_password'])) {
                    $attrs['ssh_credential'] = $data['ssh_password'];
                }
                // A changed IP means a different machine, and a released VPS given to a new order has usually been
                // reinstalled: in both cases the old pinned host key no longer applies (pinned again on first connect).
                if ($server->exists && ($server->ip_address !== $data['ip_address'] || (int) $service->server_id !== (int) $server->id)) {
                    $attrs['ssh_host_fingerprint'] = null;
                }
                $server->forceFill($attrs)->save();
                Audit::log($isNew ? 'server.created_from_order' : 'server.updated_from_order', $server, ['service_id' => $service->id, 'order_id' => $service->order_id], $request->user()->id);

                if ($domain) {
                    $this->saveDomain($service, $domain);
                }

                if ($service->server_id !== $server->id) {
                    $this->deployments->assign($service->fresh(), $server->fresh(), $request->user(), $profile ? null : $size);
                }
            });
        } catch (OrderException $e) {
            return back()->withInput($request->except('ssh_password'))->with('error', $e->getMessage());
        }

        return $this->afterSave($request, $service, 'Server details saved'.($domain ? ' and app address set to '.$domain : '').'.');
    }

    /**
     * After step 1: with "Save & deploy" the install starts at once and staff land on the live terminal. If Deploy
     * cannot run yet (installer not approved, address missing…), the save is kept and the reason is shown.
     */
    private function afterSave(Request $request, Service $service, string $saved): RedirectResponse
    {
        // Paid + automatic plan + server assigned: accepted by itself and built, no extra click.
        if ($request->user()->hasPermission('deployments.deploy') && $service->fresh()->order?->status !== 'failed') {
            try {
                if ($deployment = $this->deployments->autoBuild($service, $request->user())) {
                    return redirect()->route('admin.deployments.show', $deployment)->with('success', $saved.' Install started — follow it in the terminal below.');
                }
            } catch (OrderException $e) {
                return $this->orderError($e, $saved);
            }
        }
        if (! $request->boolean('deploy_now')) {
            return back()->with('success', $saved.' Next: press ▶ Deploy in step 2 to install.');
        }
        if (! $request->user()->hasPermission('deployments.deploy')) {
            return back()->with('success', $saved)->with('error', 'You do not have permission to deploy. Ask an admin to press Deploy.');
        }

        $registry = app(RecipeRegistry::class);
        $liveOn = config('provisioning.live_enabled') && $this->deployments->worker()->isLive();
        $why = match (true) {
            ! $liveOn => 'automatic install is switched off, so install over SSH and press "mark delivered".',
            ! $registry->gateOpen($service->kind) => 'the '.($registry->gate($service->kind)['name'] ?? 'product').' installer is not approved yet (Settings → Provisioning & gating).',
            default => null,
        };
        if ($why) {
            return back()->with('success', $saved)->with('error', 'Saved, but the install did not start: '.$why);
        }

        try {
            if ($service->order?->status === 'failed') {
                $this->deployments->prepareRetry($service, $request->user());
            }
            $deployment = $this->deployments->deploy($service->fresh('order', 'server', 'plan.resourceProfile'), $request->user(), 'live');
        } catch (OrderException $e) {
            return $this->orderError($e, $saved, 'Saved, but the install did not start: ');
        }

        return redirect()->route('admin.deployments.show', $deployment)->with('success', $saved.' Install started — follow it in the terminal below.');
    }

    /** Start the setup again from step 1 (server back to inventory, address cleared). The VPS itself is not touched. */
    public function reset(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('servers.assign'), 403);

        try {
            $this->deployments->resetSetup($service, $request->user());
        } catch (OrderException $e) {
            return $this->orderError($e);
        }

        return back()->with('success', 'Setup reset. Start again from step 1.');
    }

    /** AI All-Access: deliver (or replace) the customer's API key and base URL. */
    public function deliverAccess(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('deployments.deploy'), 403);
        abort_unless($service->kind === 'ai_access', 404);
        $data = $request->validate([
            'api_key' => [in_array($service->status, ['pending_provisioning', 'failed'], true) ? 'required' : 'nullable', 'string', 'min:8', 'max:400', 'not_regex:/\s/'],
            'base_url' => ['required', 'url:https', 'max:200'],
            'anthropic_base_url' => ['nullable', 'url:https', 'max:200'],
            'credit' => ['nullable', 'string', 'max:60'],
        ], ['api_key.required' => 'Paste the API key you created for this customer.']);

        try {
            $first = $service->status !== 'active';
            $this->deployments->deliverAccess($service, $request->user(), $data);
        } catch (OrderException $e) {
            return $this->orderError($e)->withInput($request->except('api_key'));
        }

        return back()->with('success', $first ? 'API access delivered. The customer has been emailed and sees the key in their dashboard.' : 'API access updated.');
    }

    /** AI All-Access: suspend / unsuspend in DeveloperJet (also disable or re-enable the key at the AI gateway). */
    public function accessStatus(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('deployments.deploy') && $request->user()->hasPermission('servers.edit'), 403);
        abort_unless($service->kind === 'ai_access' && in_array($service->status, ['active', 'suspended'], true), 404);
        $to = $service->status === 'active' ? 'suspended' : 'active';
        try {
            $service->update(['status' => $to]);
        } catch (OrderException $e) {
            return $this->orderError($e);
        }
        Audit::log('service.ai_access_'.($to === 'active' ? 'unsuspended' : 'suspended'), $service, [], $request->user()->id);

        return back()->with('success', $to === 'suspended'
            ? 'Suspended in DeveloperJet. Also disable this key in the ModelGo console so it stops working.'
            : 'Unsuspended. Re-enable the key in the ModelGo console if you disabled it.');
    }

    /** One-click server actions on a delivered service: reboot, restart app, reset app login, suspend / unsuspend. */
    public function action(Request $request, Service $service, string $action, ServerActions $actions): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('deployments.deploy'), 403);
        if (in_array($action, ['stop_app', 'start_app'], true)) {
            abort_unless($request->user()->hasPermission('servers.edit'), 403);
        }
        abort_unless(array_key_exists($action, $actions->available($service)), 404);
        $allowed = match ($action) {
            'start_app' => $service->status === 'suspended',
            'stop_app' => $service->status === 'active',
            default => in_array($service->status, ['active', 'suspended'], true),
        };
        if (! $allowed) {
            return back()->with('error', 'This action does not apply to the service in its current state.');
        }

        try {
            $result = $actions->run($service, $action, $request->user());
        } catch (OrderException $e) {
            return $this->orderError($e);
        }

        $message = match (true) {
            ! $result['ok'] => $result['message'].' '.$result['output'],
            $action === 'stop_app' => 'Suspended: the app is stopped and the customer sees the service as suspended. Data is kept.',
            $action === 'start_app' => 'Unsuspended: the app is running again.',
            $action === 'reboot' => 'Reboot started. The server is back in about 1–2 minutes; server buttons stay locked until then (the customer sees the same).',
            default => $result['message'],
        };

        return back()->with($result['ok'] ? 'success' : 'error', $message);
    }

    /** Polled by the order page while a reboot runs: is the server back yet? (Clears the reboot lock when it is.) */
    public function rebootStatus(Request $request, Service $service, ServerStats $stats): JsonResponse
    {
        abort_unless($request->user()->hasPermission('deployments.deploy'), 403);
        if (! $stats->available($service)) {
            return response()->json(['rebooting' => false, 'ok' => false])->header('Cache-Control', 'no-store, private');
        }
        $snap = $stats->snapshot($service);

        return response()->json(['rebooting' => (bool) ($snap['rebooting'] ?? false), 'ok' => (bool) $snap['ok']])->header('Cache-Control', 'no-store, private');
    }

    /** Reinstall fresh: delete the app and all its data, then watch a brand-new install in the terminal. */
    public function reinstall(Request $request, Service $service, ServerActions $actions): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('deployments.deploy') && $request->user()->hasPermission('servers.edit'), 403);
        abort_unless(array_key_exists('wipe_app', $actions->available($service)), 404);

        try {
            $deployment = $actions->reinstall($service, $request->user());
        } catch (OrderException $e) {
            return $this->orderError($e);
        }

        return redirect()->route('admin.deployments.show', $deployment)->with('success', 'Old app and data deleted. The fresh install is running below.');
    }

    /** The team installed the app by hand: hand the server over to the customer. */
    public function delivered(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('deployments.deploy'), 403);

        try {
            $this->deployments->markDelivered($service, $request->user());
        } catch (OrderException $e) {
            return $this->orderError($e);
        }

        return back()->with('success', 'Delivered. The customer has been emailed and can see the IP and root login in their dashboard.');
    }

    /** Which order already uses this VPS, and how to free it for a test. */
    private function inUseMessage(Server $server): string
    {
        $other = Service::with('order:id,number', 'user:id,email')->where('server_id', $server->id)->latest('id')->first();
        $where = $other
            ? ' by '.($other->order?->number ? 'order '.$other->order->number : 'service #'.$other->id).' ('.$other->label.', '.$other->status.($other->user ? ', '.$other->user->email : '').')'
            : '';
        $free = $other?->order?->number
            ? ' If that was only a test, free it on the server with: php artisan orders:purge '.$other->order->number.' — or use another VPS.'
            : ' Free it under Servers first, or use another VPS.';

        return 'This VPS ('.$server->ip_address.') is already in use'.$where.'.'.$free;
    }

    private function domainTaken(Service $service, string $domain): bool
    {
        return Service::where('id', '!=', $service->id)
            ->where(fn ($q) => $q->where('config->assigned_domain', $domain)->orWhere('config->workspace_domain', $domain)->orWhere(fn ($q) => $q->where('custom_domain', $domain)->where('domain_verified', true)))
            ->exists();
    }

    private function saveDomain(Service $service, string $domain): void
    {
        $service->forceFill(['config' => array_merge($service->config ?? [], ['assigned_domain' => $domain])])->save();
        Audit::log('service.domain_assigned', $service, ['domain' => $domain]);
    }

    public function assign(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('servers.assign'), 403);
        $data = $request->validate([
            'server_id' => ['required', 'exists:servers,id'],
            // Only used when the plan has no catalogue resource profile: the size this service needs.
            'vcpu' => ['nullable', 'integer', 'min:1', 'max:256'],
            'ram_gb' => ['nullable', 'integer', 'min:1', 'max:4096'],
            'disk_gb' => ['nullable', 'integer', 'min:1', 'max:'.StaffLimits::MAX_SMALL],
        ]);

        $confirmed = null;
        if (isset($data['vcpu'], $data['ram_gb'], $data['disk_gb'])) {
            $confirmed = ['vcpu' => $data['vcpu'], 'ram_gb' => $data['ram_gb'], 'disk_gb' => $data['disk_gb']];
        }

        try {
            $this->deployments->assign($service, Server::findOrFail($data['server_id']), $request->user(), $confirmed);
        } catch (OrderException $e) {
            return $this->orderError($e);
        }

        return $this->afterSave($request, $service, 'Server assigned after compatibility validation.');
    }

    public function deploy(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('deployments.deploy'), 403);
        $data = $request->validate(['mode' => ['required', 'in:dry_run,live']]);

        // While automatic install is switched off, Deploy runs a test run so staff still see every step in the terminal.
        $liveOff = $data['mode'] === 'live' && (! config('provisioning.live_enabled') || ! $this->deployments->worker()->isLive());
        $mode = $liveOff ? 'dry_run' : $data['mode'];

        try {
            if ($service->order?->status === 'failed') {
                $this->deployments->prepareRetry($service, $request->user());
                $service->load('order');
            }
            $deployment = $this->deployments->deploy($service->fresh('order', 'server', 'plan.resourceProfile'), $request->user(), $mode);
        } catch (OrderException $e) {
            return $this->orderError($e);
        }

        // A test run is instant and needs no background worker: run it now (the queued job skips it afterwards).
        if ($mode === 'dry_run' && $deployment->fresh()->status === 'queued') {
            $this->deployments->execute($deployment->fresh());
        }

        return redirect()->route('admin.deployments.show', $deployment)->with('success', match (true) {
            $liveOff => 'Automatic install is switched off, so this ran as a test run — nothing was installed. Install over SSH, then press "mark delivered".',
            $mode === 'dry_run' => 'Test run finished — nothing was installed.',
            default => 'Install started. Follow it in the terminal below.',
        });
    }

    public function mode(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('settings.edit'), 403);
        $data = $request->validate(['mode' => ['required', 'in:manual,automatic']]);

        Setting::set('provisioning.mode', $data['mode']);
        Audit::log('settings.provisioning_mode', null, ['mode' => $data['mode']]);

        return back()->with('success', $data['mode'] === 'automatic'
            ? 'Automatic mode saved, but deployments stay blocked until a provider integration is verified.'
            : 'Manual assignment mode active.');
    }
}
