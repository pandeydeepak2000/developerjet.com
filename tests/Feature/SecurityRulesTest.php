<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SettingsController;
use App\Http\Middleware\CleanOldInput;
use App\Models\AutomationRequest;
use App\Models\CustomerApiKey;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Recaptcha;
use App\Services\WalletService;
use App\Support\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** One test per security rule of the owner's brief (2026-12-30). Payment → accepted → active is in OrderAcceptanceTest. */
class SecurityRulesTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const GOOD = 'Good-pass-12345';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Mail::fake();
    }

    private function signUp(array $extra = []): array
    {
        return $extra + ['name' => 'Asha', 'email' => 'asha'.uniqid().'@example.com', 'phone_country' => '+91', 'phone' => '9876543210',
            'password' => self::GOOD, 'password_confirmation' => self::GOOD];
    }

    /** Replace every route parameter by an unsaved model (or a plain value), so only the permission check decides. */
    private function bindRouteParameters(RouteObject $route): array
    {
        $values = [];
        $types = [];
        $uses = $route->getAction('uses');
        if (is_string($uses)) {
            [$class, $method] = array_pad(explode('@', $uses), 2, '__invoke');
            foreach ((new ReflectionMethod($class, $method))->getParameters() as $p) {
                $types[$p->getName()] = $p->getType() instanceof ReflectionNamedType ? $p->getType()->getName() : null;
            }
        }
        foreach ($route->parameterNames() as $name) {
            $values[$name] = ['resource' => 'servers', 'action' => 'reboot', 'type' => 'orders', 'gateway' => 'razorpay'][$name] ?? 1;
            $type = $types[$name] ?? null;
            if ($type && is_subclass_of($type, Model::class)) {
                Route::bind($name, function () use ($type) {
                    $model = (new $type)->forceFill(['id' => 1] + ($type === User::class ? ['role' => User::ROLE_STAFF] : []));
                    $model->exists = true;

                    return $model;
                });
            } else {
                Route::bind($name, fn ($value) => $value);
            }
        }

        return $values;
    }

    public function test_every_admin_route_refuses_staff_without_the_permission(): void
    {
        // Own account pages: every signed-in staff member may use them.
        $own = ['admin.logout', 'admin.profile', 'admin.profile.update', 'admin.profile.password', 'admin.profile.sessions', 'admin.confirm-access',
            'admin.confirm-access.store', 'admin.security', 'admin.security.start', 'admin.security.confirm', 'admin.security.recovery-codes',
            'admin.security.disable', 'admin.impersonation.exit'];
        $role = Role::create(['slug' => 'no-rights', 'name' => 'No rights']);
        $user = $this->customer();
        $user->forceFill(['role' => User::ROLE_STAFF, 'role_id' => $role->id])->save();

        $this->withoutMiddleware(ThrottleRequests::class);
        $checked = 0;
        $open = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'admin') || in_array($route->getName(), $own, true)) {
                continue;
            }
            $values = $this->bindRouteParameters($route);
            $method = $route->methods()[0];
            $status = $this->actingAs($user)->withSession(['staff_reauth_at' => time()])
                ->call($method, route($route->getName(), $values))->getStatusCode();
            if ($status !== 403 && ! ($status === 404 && $route->getName() === 'admin.staff.show')) { // staff profiles are hidden with 404
                $open[] = "$method {$route->uri()} answered $status";
            }
            $checked++;
        }

        $this->assertSame([], $open);
        $this->assertGreaterThan(120, $checked);
    }

    public function test_project_staff_cannot_download_a_file_of_a_project_that_is_not_theirs(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('attachments/a.txt', 'private');
        $dev = $this->staff('developer');
        $base = ['user_id' => $this->customer()->id, 'title' => 'P', 'kind' => 'website', 'status' => 'active'];
        $mine = Project::create($base + ['number' => 'PRJ-A', 'assigned_to' => $dev->id]);
        $theirs = Project::create($base + ['number' => 'PRJ-B']);
        $file = $theirs->attachments()->create(['original_name' => 'a.txt', 'path' => 'attachments/a.txt', 'mime' => 'text/plain', 'size' => 7]);
        $own = $mine->attachments()->create(['original_name' => 'b.txt', 'path' => 'attachments/a.txt', 'mime' => 'text/plain', 'size' => 7]);

        $this->actingAs($dev)->get(route('admin.projects.attachment', [$mine, $file]))->assertNotFound();
        $this->get(route('admin.projects.attachment', [$theirs, $file]))->assertForbidden();
        $this->get(route('admin.projects.attachment', [$mine, $own]))->assertOk();
    }

    public function test_every_admin_route_is_hidden_from_visitors_and_clients(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'admin')) {
                continue;
            }
            $url = route($route->getName(), $this->bindRouteParameters($route));
            $this->assertSame(404, $this->call($route->methods()[0], $url)->getStatusCode(), 'visitor: '.$route->uri());
        }
        $this->actingAs($this->customer(), 'web')->get('/admin/orders')->assertNotFound();
    }

    public function test_every_client_page_answers_404_for_another_clients_record(): void
    {
        $owner = $this->customer();
        $this->approve('hermes-cli-launch', 1000);
        app(WalletService::class)->credit($owner, 5_000_000, 'topup', 'seed-'.uniqid());
        $order = $this->placeOrder($owner, 'hermes-cli-launch', 'tok-own', ['use_wallet' => 1]);
        $project = Project::create(['user_id' => $owner->id, 'number' => 'PRJ-1', 'title' => 'Site', 'kind' => 'website', 'status' => 'active']);
        $records = [
            'order' => $order,
            'service' => Service::where('user_id', $owner->id)->firstOrFail(),
            'subscription' => Subscription::where('user_id', $owner->id)->firstOrFail(),
            'invoice' => Invoice::where('user_id', $owner->id)->firstOrFail(),
            'ticket' => Ticket::create(['number' => 'T-1', 'user_id' => $owner->id, 'department_id' => Department::value('id'), 'subject' => 'Help', 'status' => 'open', 'priority' => 'normal', 'last_activity_at' => now()]),
            'project' => $project,
            'serviceRequest' => ServiceRequest::create(['number' => 'SR-1', 'user_id' => $owner->id, 'plan_id' => $order->items()->value('plan_id'), 'kind' => 'website', 'requirements' => [], 'status' => 'quoted', 'quote_minor' => 100]),
            'key' => CustomerApiKey::create(['user_id' => $owner->id, 'label' => 'k', 'provider' => 'openai', 'secret' => 'sk-FAKE-owner-key', 'last4' => 'key']),
        ];
        $other = $this->customer();

        $checked = [];
        foreach (Route::getRoutes() as $route) {
            $names = $route->parameterNames();
            if (! str_starts_with($route->uri(), 'dashboard/') || count($names) === 0 || ! isset($records[$names[0]])) {
                continue;
            }
            $values = [$names[0] => $records[$names[0]]->id];
            foreach (array_slice($names, 1) as $extra) {
                $values[$extra] = ['gateway' => str_contains($route->uri(), 'return') ? 'dodo' : 'razorpay', 'action' => 'reboot'][$extra] ?? 1;
            }
            $this->withoutMiddleware(ThrottleRequests::class);
            $status = $this->actingAs($other, 'web')->call($route->methods()[0], route($route->getName(), $values))->getStatusCode();
            $this->assertSame(404, $status, $route->uri());
            $checked[$names[0]] = true;
        }
        $this->assertEqualsCanonicalizing(array_keys($records), array_keys($checked), 'every record type was tried');
    }

    public function test_client_passwords_need_twelve_characters_with_letter_number_and_special_character(): void
    {
        foreach (['Short-1234' => 'too short', 'Longpassword123' => 'no special', 'Long-password-x' => 'no number', '123456789-0123' => 'no letter'] as $bad => $why) {
            $this->post('/register', $this->signUp(['password' => $bad, 'password_confirmation' => $bad]))->assertSessionHasErrors('password');
            $this->assertGuest();
        }
        $user = $this->customer(['password' => self::GOOD]);
        $this->actingAs($user, 'web')->put(route('dashboard.profile.password'), ['current_password' => self::GOOD, 'password' => 'Longpassword123', 'password_confirmation' => 'Longpassword123'])
            ->assertSessionHasErrors('password', null, 'password');
        $this->app['auth']->guard('web')->logout();
        $this->post('/reset-password', ['token' => 'x', 'email' => $user->email, 'password' => 'Longpassword123', 'password_confirmation' => 'Longpassword123'])->assertSessionHasErrors('password');

        $this->post('/register', $this->signUp())->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_sign_in_and_sign_up_start_a_new_session_id(): void
    {
        $user = $this->customer(['password' => self::GOOD]);
        $this->get('/login');
        $before = session()->getId();
        $this->post('/login', ['email' => $user->email, 'password' => self::GOOD])->assertRedirect(route('dashboard'));
        $this->assertNotSame($before, session()->getId());

        $this->post('/logout');
        $this->get('/register');
        $before = session()->getId();
        $this->post('/register', $this->signUp())->assertSessionHasNoErrors();
        $this->assertNotSame($before, session()->getId());

        $staff = $this->staff('admin', ['password' => self::GOOD]);
        $this->get('/staff/developerjet/login');
        $before = session()->getId();
        $this->post('/staff/developerjet/login', ['email' => $staff->email, 'password' => self::GOOD])->assertRedirect();
        $this->assertNotSame($before, session()->getId());
    }

    public function test_every_staff_account_must_set_up_two_step_login(): void
    {
        config(['staff.enforce_privileged_mfa' => true]);
        foreach (['super-admin', 'admin', 'billing-staff', 'technical-support', 'sales-staff', 'developer', 'seo-manager'] as $slug) {
            $this->actingAs($this->staff($slug))->get('/admin/orders')->assertRedirect(route('admin.security'));
        }
    }

    public function test_sensitive_forms_each_have_their_own_rate_limit(): void
    {
        $limits = ['POST login' => ['login', 10], 'POST register' => ['register', 6], 'POST forgot-password' => ['password-reset', 5],
            'POST reset-password' => ['password-reset', 5], 'POST email/verify' => ['otp', 10], 'POST email/verify/resend' => ['otp-resend', 6],
            'POST checkout' => ['checkout', 20], 'POST staff/{portal}/login' => ['staff-login', 20], 'POST staff/{portal}/two-factor' => ['staff-login', 20],
            'POST staff/{portal}/forgot-password' => ['password-reset', 5], 'POST business-automation' => ['automation-requests', null]];
        foreach (Route::getRoutes() as $route) {
            $key = $route->methods()[0].' '.$route->uri();
            if (isset($limits[$key])) {
                $this->assertContains('throttle:'.$limits[$key][0], $route->gatherMiddleware(), $key);
                unset($limits[$key]);
            }
        }
        $this->assertSame([], $limits);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => 'a@example.com'])->assertStatus(302);
        }
        $this->post('/forgot-password', ['email' => 'a@example.com'])->assertStatus(429);
        // Another form still works: the counters are separate.
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(302);
    }

    public function test_no_route_uses_up_the_rate_limit_of_another_route(): void
    {
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                $this->assertDoesNotMatchRegularExpression('/^throttle:\d/', (string) (is_string($middleware) ? $middleware : ''), $route->uri().': a plain throttle shares one counter with every other route.');
            }
        }

        $client = $this->customer();
        $service = Service::create(['user_id' => $client->id, 'label' => 'X', 'kind' => 'n8n', 'status' => 'pending_provisioning']);
        $this->actingAs($client);
        for ($i = 0; $i < 60; $i++) { // the page asks every five seconds
            $this->get(route('dashboard.services.progress', $service))->assertOk();
        }
        $this->get(route('dashboard.services.progress', $service))->assertStatus(429); // same limits as before
        $ticket = ['department_id' => Department::value('id'), 'subject' => 'Help me', 'body' => 'Please help', 'priority' => 'normal'];
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('dashboard.tickets.store'), $ticket)->assertRedirect();
        }
        $this->post(route('dashboard.tickets.store'), $ticket)->assertStatus(429);
        $this->actingAs($this->customer())->post(route('dashboard.tickets.store'), $ticket)->assertRedirect();
    }

    private function saveRecaptchaKeys(): void
    {
        Setting::set('security.recaptcha.site_key', 'site-key-1');
        Setting::set('security.recaptcha.secret_key', 'secret-key-1', true);
    }

    private function fakeGoogle(): void
    {
        Http::fake(['www.google.com/recaptcha/*' => fn ($request) => Http::response(['success' => $request['response'] === 'human' && $request['secret'] === 'secret-key-1'])]);
    }

    public function test_recaptcha_switches_on_only_after_a_passed_test_and_off_from_admin_or_the_command(): void
    {
        $this->fakeGoogle();
        $recaptcha = app(Recaptcha::class);
        $super = $this->staff();
        $this->actingAs($super)->withSession(['staff_reauth_at' => time()]);

        $this->put('/admin/settings', ['section' => 'security', 'security__recaptcha__site_key' => 'site-key-1', 'security__recaptcha__secret_key' => 'secret-key-1'])->assertSessionHas('success');
        $row = \App\Models\Setting::where('key', 'security.recaptcha.secret_key')->sole();
        $this->assertTrue((bool) $row->is_encrypted);
        $this->assertStringNotContainsString('secret-key-1', $row->value);
        $this->get('/admin/settings?tab=system')->assertOk()->assertSee('reCAPTCHA: Off')->assertSee('data-sitekey="site-key-1"', false)->assertDontSee('secret-key-1');

        // Even a forced "enabled" flag does nothing without a passed test.
        Setting::set('security.recaptcha.enabled', '1');
        $this->assertFalse($recaptcha->enabled());

        $this->post(route('admin.settings.recaptcha'), ['do' => 'test', Recaptcha::FIELD => 'robot'])->assertSessionHas('error');
        $this->assertFalse($recaptcha->enabled());
        $this->post(route('admin.settings.recaptcha'), ['do' => 'test', Recaptcha::FIELD => 'human'])->assertSessionHas('success');
        $this->assertTrue($recaptcha->enabled());

        // A changed key must pass its own test first.
        Setting::set('security.recaptcha.site_key', 'site-key-2');
        $this->assertFalse($recaptcha->enabled());
        Setting::set('security.recaptcha.site_key', 'site-key-1');
        $this->assertTrue($recaptcha->enabled());

        $this->artisan('recaptcha:off')->assertSuccessful();
        $this->assertFalse($recaptcha->enabled());
        $this->actingAs($this->staff('admin'))->post(route('admin.settings.recaptcha'), ['do' => 'off'])->assertForbidden();
    }

    public function test_recaptcha_guards_login_staff_login_sign_up_reset_and_the_enquiry_form(): void
    {
        $user = $this->customer(['password' => self::GOOD]);
        $staff = $this->staff('admin', ['password' => self::GOOD]);
        $this->get('/login')->assertDontSee('g-recaptcha');

        $this->saveRecaptchaKeys();
        app(Recaptcha::class)->switchOn();
        $this->fakeGoogle();
        foreach (['/login', '/register', '/forgot-password', '/reset-password/abc', '/staff/developerjet/login', '/staff/developerjet/forgot-password', '/business-automation'] as $page) {
            $this->get($page)->assertOk()->assertSee('data-sitekey="site-key-1"', false)->assertDontSee('secret-key-1');
        }
        $posts = ['/login' => ['email' => $user->email, 'password' => self::GOOD], '/register' => $this->signUp(), '/forgot-password' => ['email' => $user->email],
            '/reset-password' => ['token' => 'x', 'email' => $user->email, 'password' => self::GOOD, 'password_confirmation' => self::GOOD],
            '/staff/developerjet/login' => ['email' => $staff->email, 'password' => self::GOOD], '/staff/developerjet/forgot-password' => ['email' => $staff->email],
            '/staff/developerjet/reset-password' => ['token' => 'x', 'email' => $staff->email], '/business-automation' => ['name' => 'x']];
        foreach ($posts as $url => $data) {
            $this->post($url, $data)->assertSessionHasErrors(Recaptcha::FIELD);
        }
        $this->post('/login', $posts['/login'] + [Recaptcha::FIELD => 'robot'])->assertSessionHasErrors(Recaptcha::FIELD);
        $this->assertGuest('web');
        $this->assertGuest('staff');
        $this->assertNull(session()->getOldInput('password'));
        $this->assertSame(0, AutomationRequest::count());

        $this->post('/login', $posts['/login'] + [Recaptcha::FIELD => 'human'])->assertRedirect(route('dashboard'));
    }

    public function test_recaptcha_blocks_when_google_cannot_be_reached(): void
    {
        $this->saveRecaptchaKeys();
        app(Recaptcha::class)->switchOn();
        Http::fake(fn () => throw new ConnectionException('down'));
        $user = $this->customer(['password' => self::GOOD]);

        $this->post('/login', ['email' => $user->email, 'password' => self::GOOD, Recaptcha::FIELD => 'human'])->assertSessionHasErrors(Recaptcha::FIELD);
        $this->artisan('recaptcha:off');
        $this->post('/login', ['email' => $user->email, 'password' => self::GOOD])->assertRedirect(route('dashboard'));
    }

    public function test_secrets_typed_into_a_form_are_never_kept_in_the_session(): void
    {
        $fields = ['password' => 1, 'ssh_password' => 1, 'ssh_credential' => 1, 'api_key' => 1, 'secret' => 1, 'root_password' => 1, 'ai_api_key' => 1];
        foreach (SettingsController::schema() as $section) {
            foreach ($section['fields'] as $f) {
                if ($f[2] === 'secret') {
                    $fields[str_replace('.', '__', $f[0])] = 1;
                }
            }
        }
        Route::post('/_flash', fn () => request()->validate(['must' => 'required']))->middleware('web');
        $this->post('/_flash', array_map(fn () => 'TOP-SECRET-VALUE', $fields) + ['note' => 'kept'])->assertSessionHasErrors('must');

        $this->assertSame('kept', session()->getOldInput('note'));
        $this->assertStringNotContainsString('TOP-SECRET-VALUE', json_encode(session()->all()));
    }

    public function test_viewing_as_a_client_blocks_every_write_on_the_whole_site(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $customer = $this->customer();
        $admin = $this->staff();
        $this->actingAs($admin)->withSession(['staff_reauth_at' => time()])->post(route('admin.users.impersonate', $customer))->assertRedirect(route('dashboard'));
        $this->get('/cart')->assertOk();

        $leave = ['admin.impersonation.exit', 'logout', 'admin.logout'];
        $open = [];
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) || ! in_array('web', $route->gatherMiddleware(), true) || in_array($route->getName(), $leave, true)
                || str_starts_with($route->uri(), 'webhooks/') || str_starts_with($route->uri(), 'staff/')
                || in_array('guest', $route->gatherMiddleware(), true)) {
                continue; // guest and staff sign-in forms are not reachable while signed in; webhooks have no session
            }
            $url = route($route->getName(), $this->bindRouteParameters($route));
            $status = $this->call($route->methods()[0], $url)->getStatusCode();
            if ($status !== 403) {
                $open[] = $route->methods()[0]." {$route->uri()} answered $status";
            }
            $checked++;
        }
        $this->assertSame([], $open);
        $this->assertGreaterThan(130, $checked);

        $this->post(route('admin.impersonation.exit'))->assertRedirect(route('admin.users.show', $customer));
        $this->post(route('cart.store'), ['plan' => 'nope'])->assertStatus(302); // writing works again afterwards
    }

    public function test_an_array_in_any_field_of_the_account_and_contact_forms_is_a_validation_error(): void
    {
        $array = ['x' => ['y' => 'z']];
        $business = ['account_type' => 'business', 'billing_company' => 'Co', 'billing_country' => 'IN', 'gstin' => '27AAAAA0000A1Z5'];
        $check = function (string $method, string $url, array $data, array $fields, string $bag = 'default') use ($array) {
            foreach ($fields as $field => $error) {
                [$field, $error] = is_int($field) ? [$error, $error] : [$field, $error];
                $this->call($method, $url, [$field => $array] + $data)->assertStatus(302)->assertSessionHasErrors($error, null, $bag);
                $this->app['session']->flush();
            }
        };
        // No limiter is switched off here: the automation form builds its limit key from the email field.
        $check('POST', '/register', $this->signUp($business), ['email', 'phone_country' => 'phone', 'gstin']);
        $check('POST', '/register', $this->signUp(['billing_country' => 'US'] + $business), ['tax_id']);
        $check('POST', '/business-automation', ['email' => 'a@example.com', 'phone_country' => '+91', 'phone' => '9876543210'], ['form_token' => 'form']);
        $token = fn () => encrypt(json_encode(['t' => time() - 60, 'id' => 'x']), false);
        $check('POST', '/business-automation', ['form_token' => $token(), 'email' => 'a@example.com', 'phone' => '9876543210'], ['phone_country', 'email']);

        $user = $this->customer(['password' => self::GOOD]);
        foreach ([
            ['PUT', '/dashboard/profile', ['name' => 'A', 'phone' => '9876543210'], 'phone_country', 'default'],
            ['PUT', '/dashboard/profile/billing', ['billing_country' => 'IN'], 'gstin', 'billing'],
            ['PUT', '/dashboard/profile/billing', ['billing_country' => 'US'], 'tax_id', 'billing'],
            ['PUT', '/dashboard/profile/password', ['password' => 'Other-pass-98765', 'password_confirmation' => 'Other-pass-98765'], 'current_password', 'password'],
        ] as [$method, $url, $data, $field, $bag]) {
            $this->actingAs($user, 'web')->call($method, $url, [$field => $array] + $data)->assertStatus(302)->assertSessionHasErrors($field, null, $bag);
        }
        $this->actingAs($this->staff())->post('/admin/users', ['name' => 'A', 'email' => 'b@example.com', 'phone' => '9876543210', 'phone_country' => $array])->assertSessionHasErrors('phone_country');
    }

    public function test_a_form_opens_again_after_a_value_of_the_wrong_shape(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $array = ['x' => ['y' => 'z']];
        $reload = function (string $page, string $method, string $url, array $data) {
            $this->from($page)->call($method, $url, $data)->assertRedirect($page);
            $this->assertNotEmpty(session('errors'), $url);

            return $this->get($page)->assertOk();
        };
        // Text fields that got an array: the page opens, and the other fields keep what was typed.
        foreach (['name', 'email', 'phone', 'phone_country', 'account_type', 'billing_company', 'gstin'] as $field) {
            $page = $reload('/register', 'POST', '/register', [$field => $array] + $this->signUp(['name' => 'Typed Name', 'password' => 'x']));
            $field === 'name' ?: $page->assertSee('Typed Name');
        }
        $reload('/login', 'POST', '/login', ['email' => $array]);
        $this->actingAs($this->customer(), 'web');
        $reload('/dashboard/profile', 'PUT', '/dashboard/profile', ['name' => $array]);
        $reload('/dashboard/tickets/new', 'POST', '/dashboard/tickets', ['subject' => $array, 'body' => $array]);
        // A field that really is a list: it survives, and text or a nested list in its place does not break the page.
        $request = '/services/wordpress-services-starter-site/request';
        $reload($request, 'POST', $request, ['req' => ['business_type' => 'Typed Bakery', 'website_purpose' => $array]])->assertSee('Typed Bakery');
        $reload('/dashboard/ai-connectors', 'POST', '/dashboard/ai-connectors', ['name' => '', 'scopes' => 'text']);
        $html = $reload('/dashboard/ai-connectors', 'POST', '/dashboard/ai-connectors', ['name' => '', 'scopes' => ['services.read']])->getContent();
        $this->assertSame(1, preg_match_all('/name="scopes\[\]"[^>]*checked/', $html));

        $plan = $this->approve('hermes-cli-launch');
        $this->actingAs($this->staff());
        $edit = route('admin.plans.edit', $plan);
        $reload($edit, 'PUT', route('admin.plans.update', $plan), ['name' => $array, 'addon_ids' => 'text', 'periods' => ['monthly' => ['price' => $array]]]);
        $reload($edit, 'PUT', route('admin.plans.update', $plan), ['name' => '', 'periods' => ['monthly' => ['price' => '4321.5']]])->assertSee('4321.5');
    }

    public function test_every_array_field_of_the_forms_is_known_to_the_old_input_cleaner(): void
    {
        $found = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/\sname="([a-z_]+)((?:\[[^\]]*\])+)"/', $file->getContents(), $names, PREG_SET_ORDER);
            foreach ($names as [, $name, $levels]) {
                $found[$name] = substr_count($levels, '[');
            }
        }
        ksort($found);
        $known = CleanOldInput::ARRAY_FIELDS;
        ksort($known);
        $this->assertSame($known, $found);
    }

    public function test_production_sends_every_request_to_https(): void
    {
        config(['app.force_https' => true, 'app.url' => 'https://developerjet.test']);
        $this->get('http://developerjet.test/about?x=1')->assertStatus(301)->assertRedirect('https://developerjet.test/about?x=1');
        $this->get('http://evil.test/about')->assertRedirect('https://developerjet.test/about');
        $this->post('http://developerjet.test/webhooks/razorpay')->assertStatus(308);
        $this->get('https://developerjet.test/about')->assertOk();
        // Behind a proxy that already serves https there is no redirect loop.
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('http://developerjet.test/about')->assertOk();
    }

    public function test_private_files_are_not_reachable_from_the_web(): void
    {
        foreach (['.env', '.git/config', 'composer.json', 'composer.lock', 'artisan', 'storage/logs/laravel.log', 'docs/05_CPANEL_DEPLOYMENT.md', 'storage/app/private/x.txt', 'storage/x.txt'] as $path) {
            $this->assertFileDoesNotExist(public_path($path));
            $this->get('/'.$path)->assertNotFound();
        }
        $this->assertNull(Route::getRoutes()->getByName('storage.local'));
        $this->assertNull(Route::getRoutes()->getByName('storage.local.upload'));
    }

    public function test_uploads_are_checked_by_their_real_content_and_size(): void
    {
        $user = $this->customer();
        $data = ['department_id' => Department::value('id'), 'subject' => 'Help me', 'body' => 'Something is wrong here.', 'priority' => 'normal'];
        $php = tempnam(sys_get_temp_dir(), 'dj');
        file_put_contents($php, "<?php echo 'x';");
        $fake = new UploadedFile($php, 'photo.png', 'image/png', null, true);

        $this->actingAs($user, 'web')->post(route('dashboard.tickets.store'), $data + ['files' => [$fake]])->assertSessionHasErrors('files.0');
        $this->post(route('dashboard.tickets.store'), $data + ['files' => [UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')]])->assertSessionHasErrors('files.0');
        $this->assertSame(0, Ticket::count());
        unlink($php);
    }
}
