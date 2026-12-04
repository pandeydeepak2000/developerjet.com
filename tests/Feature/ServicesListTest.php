<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Customer "My services": status tabs with counts, search, 20 per page and a fixed number of queries per page. */
class ServicesListTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    private function service(User $user, array $attrs = []): Service
    {
        return Service::create($attrs + ['user_id' => $user->id, 'label' => 'Service '.uniqid(), 'status' => 'active', 'kind' => 'n8n']);
    }

    public function test_status_tabs_show_counts_and_filter(): void
    {
        $user = $this->customer();
        $this->service($user, ['label' => 'Live One']);
        $this->service($user, ['label' => 'Live Two']);
        $this->service($user, ['label' => 'Waiting One', 'status' => 'pending_provisioning']);
        $this->service($user, ['label' => 'Stopped One', 'status' => 'suspended']);
        $this->service($this->customer(), ['label' => 'Someone Else']);

        $this->actingAs($user, 'web')->get(route('dashboard.services'))->assertOk()
            ->assertSeeInOrder(['All', '4', 'Active', '2', 'Setting up', '1', 'Suspended', '1', 'Ended', '0'])
            ->assertSee('Live One')->assertSee('Waiting One')->assertDontSee('Someone Else');

        $this->get(route('dashboard.services', ['status' => 'active']))->assertOk()
            ->assertSee('Live One')->assertSee('Live Two')->assertDontSee('Waiting One')->assertDontSee('Stopped One');
        $this->get(route('dashboard.services', ['status' => 'setup']))->assertOk()
            ->assertSee('Waiting One')->assertDontSee('Live One');
        // Unknown filter = All.
        $this->get(route('dashboard.services', ['status' => 'bogus']))->assertOk()->assertSee('Live One')->assertSee('Stopped One');
    }

    public function test_search_matches_name_product_address_ip_and_id(): void
    {
        $user = $this->customer();
        $a = $this->service($user, ['label' => 'Shop Automation', 'config' => ['assigned_domain' => 'shop-flows.developerjet.com']]);
        $server = Server::create(['label' => 'S1', 'ip_address' => '198.51.100.77', 'status' => 'assigned', 'deployment_status' => 'none', 'role' => 'customer_vps']);
        $b = $this->service($user, ['label' => 'Agent Box', 'kind' => 'openclaw', 'server_id' => $server->id]);
        $this->service($user, ['label' => 'Unrelated Thing', 'kind' => 'docker_vps']);

        $this->actingAs($user, 'web');
        $this->get(route('dashboard.services', ['q' => 'shop-flows']))->assertSee('Shop Automation')->assertDontSee('Agent Box');
        $this->get(route('dashboard.services', ['q' => '198.51.100']))->assertSee('Agent Box')->assertDontSee('Shop Automation');
        $this->get(route('dashboard.services', ['q' => 'OpenClaw']))->assertSee('Agent Box')->assertDontSee('Unrelated Thing');
        $this->get(route('dashboard.services', ['q' => '#'.$a->id]))->assertSee('Shop Automation')->assertDontSee('Unrelated Thing');
        $this->get(route('dashboard.services', ['q' => '100%_']))->assertOk()->assertSee('No services match');

        // Search keeps the status tab, and the tab links keep the search.
        $this->get(route('dashboard.services', ['q' => 'agent', 'status' => 'active']))->assertOk()
            ->assertSee('Agent Box')->assertSee('name="status" value="active"', false)->assertSee('q=agent', false);
        $this->assertNotNull($b);
    }

    public function test_many_services_are_paged_and_the_query_count_does_not_grow_per_row(): void
    {
        $user = $this->customer();
        foreach (range(1, 45) as $i) {
            $this->service($user, ['label' => sprintf('Bulk %02d', $i)]);
        }

        $this->actingAs($user, 'web');
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->get(route('dashboard.services'))->assertSee('Showing 1–20 of 45 services')->assertSee('Bulk 45')->assertDontSee('Bulk 25');
        $this->get(route('dashboard.services', ['page' => 3]))->assertSee('Showing 41–45 of 45 services')->assertSee('Bulk 01');

        $page1 = $count(route('dashboard.services'));
        $page3 = $count(route('dashboard.services', ['page' => 3])); // 5 rows instead of 20
        $this->assertLessThanOrEqual(3, abs($page1 - $page3), "queries grow with rows: {$page1} vs {$page3}");
    }
}
