<?php

namespace App\Services\Mcp;

use App\Models\Department;
use App\Models\DocArticle;
use App\Models\Invoice;
use App\Models\McpConnection;
use App\Models\Order;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketService;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Executes MCP tools for ONE connection. Every query is scoped to the connection's customer (`$this->user`); no tool
 * accepts a user id. Secrets (AI keys, passwords, app logins) and private staff notes are never returned.
 */
class McpTools
{
    private User $user;

    public function __construct(private McpConnection $connection)
    {
        $this->user = $connection->user;
    }

    /** @return array{0: array, 1: bool} [payload, isError] */
    public function call(string $name, array $args): array
    {
        $tool = McpToolCatalog::all()[$name] ?? null;
        if ($tool === null) {
            throw new McpProtocolException("Unknown tool: {$name}", McpProtocolException::INVALID_PARAMS);
        }
        if ($tool['scope'] !== null && ! $this->connection->hasScope($tool['scope'])) {
            throw new McpScopeException("This connection is not allowed to use \"{$name}\" (needs the {$tool['scope']} permission). The account owner can change this in DeveloperJet → AI connectors.");
        }

        return [match ($name) {
            'search' => $this->search($this->str($args, 'query', 200, true)),
            'fetch' => $this->fetch($this->str($args, 'id', 120, true)),
            'get_account_summary' => $this->accountSummary(),
            'list_services' => $this->listServices($args),
            'get_service' => $this->service($this->int($args, 'service_id')),
            'list_orders' => $this->listOrders($args),
            'list_invoices' => $this->listInvoices($args),
            'get_wallet' => $this->wallet(),
            'list_tickets' => $this->listTickets($args),
            'get_ticket' => $this->ticketDetail($this->findTicket($this->str($args, 'ticket', 30, true))),
            'search_docs' => ['results' => $this->docs($this->str($args, 'query', 200, true), 10)],
            'create_ticket' => $this->createTicket($args),
            'reply_ticket' => $this->replyTicket($args),
        }, false];
    }

    // ---------------------------------------------------------------- search / fetch (ChatGPT connector shape)

    private function search(string $query): array
    {
        $results = [];
        $c = $this->connection;
        if ($c->hasScope('services.read')) {
            foreach ($this->like(Service::where('user_id', $this->user->id)->with('plan:id,name'), ['label', 'custom_domain', 'kind', 'status'], $query)->latest('id')->limit(10)->get() as $s) {
                $results[] = ['id' => 'service:'.$s->id, 'title' => 'Service: '.$s->label.' ('.$s->status.')', 'url' => route('dashboard.services.show', $s)];
            }
        }
        if ($c->hasScope('tickets.read')) {
            foreach ($this->like(Ticket::where('user_id', $this->user->id), ['number', 'subject', 'status'], $query)->latest('last_activity_at')->limit(10)->get() as $t) {
                $results[] = ['id' => 'ticket:'.$t->id, 'title' => 'Ticket '.$t->number.': '.$t->subject.' ('.$t->status.')', 'url' => route('dashboard.tickets.show', $t)];
            }
        }
        if ($c->hasScope('billing.read')) {
            foreach ($this->like(Invoice::where('user_id', $this->user->id)->whereNotNull('number'), ['number', 'status'], $query)->latest('id')->limit(10)->get() as $i) {
                $results[] = ['id' => 'invoice:'.$i->id, 'title' => 'Invoice '.$i->number.' · '.Money::inr((int) $i->total_minor).' ('.$i->status.')', 'url' => route('dashboard.invoices')];
            }
            foreach ($this->like(Order::where('user_id', $this->user->id), ['number', 'status'], $query)->latest('id')->limit(10)->get() as $o) {
                $results[] = ['id' => 'order:'.$o->id, 'title' => 'Order '.$o->number.' · '.Money::inr((int) $o->total_minor).' ('.$o->status.')', 'url' => route('dashboard.orders.show', $o)];
            }
        }
        if ($c->hasScope('docs.read')) {
            foreach ($this->docs($query, 8) as $d) {
                $results[] = ['id' => $d['id'], 'title' => 'Docs: '.$d['title'], 'url' => $d['url']];
            }
        }

        return ['results' => array_slice($results, 0, 40)];
    }

    private function fetch(string $id): array
    {
        [$type, $key] = array_pad(explode(':', $id, 2), 2, '');
        $need = ['service' => 'services.read', 'ticket' => 'tickets.read', 'invoice' => 'billing.read', 'order' => 'billing.read', 'doc' => 'docs.read'][$type] ?? null;
        if ($need === null || $key === '') {
            throw new McpProtocolException('Unknown id. Use an id returned by the search tool, e.g. "service:12".', McpProtocolException::INVALID_PARAMS);
        }
        if (! $this->connection->hasScope($need)) {
            throw new McpScopeException("This connection is not allowed to read {$type} items (needs {$need}).");
        }

        $data = match ($type) {
            'service' => $this->service((int) $key),
            'ticket' => $this->ticketDetail($this->findTicket($key)),
            'invoice' => $this->invoice((int) $key),
            'order' => $this->order((int) $key),
            'doc' => $this->doc($key),
        };
        $url = $data['url'] ?? null;
        unset($data['url']);

        return ['id' => $id, 'title' => (string) ($data['title'] ?? $id), 'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'url' => $url, 'metadata' => ['type' => $type, 'source' => 'DeveloperJet']];
    }

    // ---------------------------------------------------------------- read tools

    private function accountSummary(): array
    {
        $u = $this->user;
        $data = ['name' => $u->name, 'customer_since' => $u->created_at?->toDateString(), 'dashboard_url' => route('dashboard'),
            'connection' => ['name' => $this->connection->name, 'permissions' => $this->connection->scopes]];
        if ($this->connection->hasScope('services.read')) {
            $data['services'] = Service::where('user_id', $u->id)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        }
        if ($this->connection->hasScope('tickets.read')) {
            $data['open_tickets'] = Ticket::where('user_id', $u->id)->where('status', '!=', 'closed')->count();
        }
        if ($this->connection->hasScope('billing.read')) {
            $data['unpaid_invoices'] = Invoice::where('user_id', $u->id)->where('type', 'invoice')->where('status', 'unpaid')->count();
            $data['wallet_balance'] = Money::inr((int) ($u->wallet?->balance_minor ?? 0));
        }

        return $data;
    }

    private function listServices(array $args): array
    {
        $q = Service::where('user_id', $this->user->id)->with('plan:id,name');
        if ($status = $this->str($args, 'status', 40)) {
            $q->where('status', $status);
        }

        return ['services' => $q->latest('id')->limit($this->limit($args))->get()->map(fn (Service $s) => $this->serviceRow($s))->all()];
    }

    private function service(int $id): array
    {
        $s = Service::where('user_id', $this->user->id)->with('plan:id,name', 'subscription')->find($id)
            ?? throw new McpNotFoundException('No service with that id on this account.');

        return $this->serviceRow($s) + [
            'title' => 'Service: '.$s->label,
            'custom_domain' => $s->custom_domain, 'domain_verified' => (bool) $s->domain_verified,
            'ai_configured' => $s->usesAi() ? $s->aiConfigured() : null,
            'subscription' => $s->subscription ? ['status' => $s->subscription->status, 'interval' => $s->subscription->billing_interval ?? null,
                'next_due' => $s->subscription->next_due_at?->toDateString()] : null,
            'url' => route('dashboard.services.show', $s),
        ];
    }

    private function serviceRow(Service $s): array
    {
        return ['id' => $s->id, 'name' => $s->label, 'product' => $s->plan?->name, 'kind' => $s->kind, 'status' => $s->status,
            'web_address' => $s->appDomain(), 'renews_at' => $s->renews_at?->toDateString(), 'created' => $s->created_at?->toDateString()];
    }

    private function listOrders(array $args): array
    {
        return ['orders' => Order::where('user_id', $this->user->id)->latest('id')->limit($this->limit($args))->get()
            ->map(fn (Order $o) => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'total' => Money::inr((int) $o->total_minor),
                'paid_at' => $o->paid_at?->toDateString(), 'created' => $o->created_at?->toDateString()])->all()];
    }

    private function order(int $id): array
    {
        $o = Order::where('user_id', $this->user->id)->find($id) ?? throw new McpNotFoundException('No order with that id on this account.');

        return ['title' => 'Order '.$o->number, 'number' => $o->number, 'status' => $o->status, 'total' => Money::inr((int) $o->total_minor),
            'paid_at' => $o->paid_at?->toDateTimeString(), 'created' => $o->created_at?->toDateTimeString(),
            'services' => $o->services()->get(['id', 'label', 'status'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->label, 'status' => $s->status])->all(),
            'url' => route('dashboard.orders.show', $o)];
    }

    private function listInvoices(array $args): array
    {
        $q = Invoice::where('user_id', $this->user->id)->whereNotNull('number');
        if ($status = $this->str($args, 'status', 20)) {
            $q->where('status', $status);
        }

        return ['invoices' => $q->latest('id')->limit($this->limit($args))->get()->map(fn (Invoice $i) => $this->invoiceRow($i))->all()];
    }

    private function invoice(int $id): array
    {
        $i = Invoice::where('user_id', $this->user->id)->whereNotNull('number')->find($id) ?? throw new McpNotFoundException('No invoice with that id on this account.');

        return $this->invoiceRow($i) + ['title' => $i->typeLabel().' '.$i->number, 'url' => route('dashboard.invoices.show', $i)];
    }

    private function invoiceRow(Invoice $i): array
    {
        return ['id' => $i->id, 'number' => $i->number, 'type' => $i->isProforma() ? 'proforma' : $i->type, 'status' => $i->status, 'total' => Money::inr((int) $i->total_minor),
            'issued' => $i->issued_at?->toDateString(), 'due' => $i->due_at?->toDateString(), 'paid_at' => $i->paid_at?->toDateString()];
    }

    private function wallet(): array
    {
        $wallet = $this->user->wallet;

        return ['balance' => Money::inr((int) ($wallet?->balance_minor ?? 0)), 'currency' => $wallet?->currency ?? 'INR',
            'recent_transactions' => $wallet ? $wallet->transactions()->latest('id')->limit(10)->get()->map(fn ($t) => ['type' => $t->type,
                'amount' => Money::inr((int) $t->amount_minor), 'description' => $t->description, 'date' => $t->created_at?->toDateString()])->all() : [],
            'url' => route('dashboard.wallet')];
    }

    private function listTickets(array $args): array
    {
        $q = Ticket::where('user_id', $this->user->id)->with('department:id,name');
        $status = $this->str($args, 'status', 20);
        if ($status === 'open') {
            $q->where('status', '!=', 'closed');
        } elseif ($status) {
            $q->where('status', $status);
        }

        return ['tickets' => $q->latest('last_activity_at')->limit($this->limit($args))->get()
            ->map(fn (Ticket $t) => ['id' => $t->id, 'number' => $t->number, 'subject' => $t->subject, 'status' => $t->status, 'priority' => $t->priority,
                'department' => $t->department?->name, 'last_activity' => $t->last_activity_at?->toDateTimeString()])->all()];
    }

    private function findTicket(string $ref): Ticket
    {
        $ref = trim($ref);
        $q = Ticket::where('user_id', $this->user->id);
        $ticket = ctype_digit($ref) ? $q->find((int) $ref) : $q->where('number', strtoupper($ref))->first();

        return $ticket ?? throw new McpNotFoundException('No ticket with that number on this account.');
    }

    private function ticketDetail(Ticket $t): array
    {
        // Private staff notes are excluded at the query level.
        $replies = $t->replies()->where('is_private', false)->orderBy('id')->limit(50)->get();

        return ['title' => 'Ticket '.$t->number.': '.$t->subject, 'number' => $t->number, 'subject' => $t->subject, 'status' => $t->status,
            'priority' => $t->priority, 'department' => $t->department?->name, 'opened' => $t->created_at?->toDateTimeString(),
            'messages' => $replies->map(fn ($r) => ['from' => $r->is_staff ? 'DeveloperJet support' : 'Customer', 'date' => $r->created_at?->toDateTimeString(),
                'text' => Str::limit($r->body, 4000)])->all(),
            'url' => route('dashboard.tickets.show', $t)];
    }

    private function docs(string $query, int $limit): array
    {
        return $this->like(DocArticle::where('is_published', true), ['title', 'excerpt', 'body'], $query)->orderBy('sort_order')->limit($limit)
            ->get(['id', 'slug', 'title', 'excerpt'])
            ->map(fn ($d) => ['id' => 'doc:'.$d->slug, 'title' => $d->title, 'excerpt' => Str::limit((string) $d->excerpt, 200), 'url' => route('docs.show', $d->slug)])->all();
    }

    private function doc(string $slug): array
    {
        $d = DocArticle::where('is_published', true)->where('slug', $slug)->first() ?? throw new McpNotFoundException('No published documentation page with that id.');

        return ['title' => $d->title, 'summary' => $d->excerpt, 'body' => Str::limit($d->body, 20000), 'url' => route('docs.show', $d->slug)];
    }

    // ---------------------------------------------------------------- write tools (tickets.write, hourly limit)

    private function createTicket(array $args): array
    {
        $subject = $this->str($args, 'subject', 160, true);
        $message = $this->str($args, 'message', 8000, true);
        $priority = in_array($args['priority'] ?? null, Ticket::PRIORITIES, true) ? $args['priority'] : 'normal';

        $deptName = $this->str($args, 'department', 80);
        $departments = Department::where('is_active', true)->orderBy('name')->get();
        $department = ($deptName ? $departments->first(fn ($d) => strcasecmp($d->name, $deptName) === 0 || strcasecmp($d->slug, $deptName) === 0) : null)
            ?? $departments->firstWhere('slug', 'technical-support') ?? $departments->firstWhere('slug', 'general') ?? $departments->first()
            ?? throw new McpNotFoundException('Support is not accepting tickets right now.');

        // Only the customer's own service may be linked.
        $serviceId = isset($args['service_id']) && is_int($args['service_id']) && Service::where('user_id', $this->user->id)->whereKey($args['service_id'])->exists()
            ? $args['service_id'] : null;

        $this->writeAllowance();
        $ticket = app(TicketService::class)->open($this->user, $department, $subject, $message, $priority, $serviceId);
        Audit::log('mcp.ticket_created', $ticket, ['connection' => $this->connection->id], $this->user->id);

        return ['created' => true, 'number' => $ticket->number, 'department' => $department->name, 'priority' => $priority,
            'url' => route('dashboard.tickets.show', $ticket), 'note' => 'The DeveloperJet team will reply by email and in the dashboard.'];
    }

    private function replyTicket(array $args): array
    {
        $ticket = $this->findTicket($this->str($args, 'ticket', 30, true));
        $message = $this->str($args, 'message', 8000, true);
        if ($ticket->status === 'closed') {
            throw new McpNotFoundException('This ticket is closed. Open a new ticket instead.');
        }

        $this->writeAllowance();
        app(TicketService::class)->reply($ticket, $this->user, $message, false);
        Audit::log('mcp.ticket_replied', $ticket, ['connection' => $this->connection->id], $this->user->id);

        return ['replied' => true, 'number' => $ticket->number, 'url' => route('dashboard.tickets.show', $ticket)];
    }

    /** Writes have their own small hourly budget per connection, on top of the per-minute request limit. */
    private function writeAllowance(): void
    {
        $key = 'mcp-write|'.$this->connection->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('mcp.write_limit_per_hour'))) {
            throw new McpScopeException('Too many tickets / replies from this connection in the last hour. Try again later.');
        }
        RateLimiter::hit($key, 3600);
    }

    // ---------------------------------------------------------------- helpers

    private function str(array $args, string $key, int $max, bool $required = false): ?string
    {
        $value = $args[$key] ?? null;
        if (is_int($value)) {
            $value = (string) $value;
        }
        if ($value !== null && ! is_string($value)) {
            throw new McpProtocolException("\"{$key}\" must be a string.", McpProtocolException::INVALID_PARAMS);
        }
        $value = $value !== null ? trim($value) : null;
        if ($required && ($value === null || $value === '')) {
            throw new McpProtocolException("\"{$key}\" is required.", McpProtocolException::INVALID_PARAMS);
        }
        if ($value !== null && mb_strlen($value) > $max) {
            throw new McpProtocolException("\"{$key}\" is too long (max {$max} characters).", McpProtocolException::INVALID_PARAMS);
        }

        return $value === '' ? null : $value;
    }

    private function int(array $args, string $key): int
    {
        $value = $args[$key] ?? null;
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < 1) {
            throw new McpProtocolException("\"{$key}\" must be a positive integer.", McpProtocolException::INVALID_PARAMS);
        }

        return $value;
    }

    private function limit(array $args): int
    {
        return max(1, min(50, (int) ($args['limit'] ?? 20)));
    }

    /** Every word must match at least one of the columns (escaped LIKE, max 6 words). */
    private function like(Builder $query, array $columns, string $term): Builder
    {
        $words = array_slice(array_filter(preg_split('/\s+/', mb_strtolower(trim($term))) ?: []), 0, 6);
        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function ($w) use ($columns, $like) {
                foreach ($columns as $col) {
                    $w->orWhere($col, 'like', $like);
                }
            });
        }

        return $query;
    }
}
