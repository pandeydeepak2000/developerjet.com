<?php

namespace App\Services\Mcp;

use App\Models\McpConnection;

/**
 * Tool definitions advertised to Claude / ChatGPT. `scope` is the connection scope a tool needs (null = always listed;
 * search/fetch filter their own results by scope). `search` and `fetch` follow the shape ChatGPT connectors and deep
 * research expect; the other tools are plain, explicit account tools.
 */
class McpToolCatalog
{
    public static function all(): array
    {
        $limit = ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Maximum rows to return (default 20).'];
        $read = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $write = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
        $noArgs = ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false];
        $ticketRef = ['type' => 'string', 'description' => 'Ticket number like TKT000123, or numeric id.'];

        return self::readTools($limit, $read, $noArgs, $ticketRef) + [
            'create_ticket' => ['scope' => 'tickets.write', 'title' => 'Open a support ticket',
                'description' => 'Open a new support ticket for the customer. Only do this when the customer clearly asks for it.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'subject' => ['type' => 'string', 'maxLength' => 160],
                    'message' => ['type' => 'string', 'maxLength' => 8000],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent']],
                    'department' => ['type' => 'string', 'description' => 'Optional department name, e.g. Technical Support, Billing, Sales.'],
                    'service_id' => ['type' => 'integer', 'description' => 'Optional id of the customer\'s service this is about.'],
                ], 'required' => ['subject', 'message'], 'additionalProperties' => false],
                'annotations' => $write],
            'reply_ticket' => ['scope' => 'tickets.write', 'title' => 'Reply to a ticket',
                'description' => 'Add the customer\'s reply to one of their open tickets. Only do this when the customer clearly asks for it.',
                'inputSchema' => ['type' => 'object', 'properties' => ['ticket' => $ticketRef, 'message' => ['type' => 'string', 'maxLength' => 8000]],
                    'required' => ['ticket', 'message'], 'additionalProperties' => false],
                'annotations' => $write],
        ];
    }

    /** Tools this connection may use, in MCP `tools/list` format. */
    public static function forConnection(McpConnection $connection): array
    {
        $out = [];
        foreach (self::all() as $name => $tool) {
            if ($tool['scope'] !== null && ! $connection->hasScope($tool['scope'])) {
                continue;
            }
            $out[] = ['name' => $name, 'title' => $tool['title'], 'description' => $tool['description'],
                'inputSchema' => $tool['inputSchema'], 'annotations' => $tool['annotations'] + ['title' => $tool['title']]];
        }

        return $out;
    }

    private static function readTools(array $limit, array $read, array $noArgs, array $ticketRef): array
    {
        return [
            'search' => ['scope' => null, 'title' => 'Search my DeveloperJet account',
                'description' => 'Search the customer\'s services, tickets, invoices, orders and the DeveloperJet documentation. Returns ids that can be passed to `fetch`.',
                'inputSchema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string', 'description' => 'Words to search for, e.g. "n8n", "unpaid invoice", "TKT000123".']], 'required' => ['query'], 'additionalProperties' => false],
                'annotations' => $read],
            'fetch' => ['scope' => null, 'title' => 'Fetch a search result',
                'description' => 'Fetch the full details of one item returned by `search` (ids look like "service:12", "ticket:5", "invoice:3", "order:4", "doc:getting-started").',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'description' => 'The id from a search result.']], 'required' => ['id'], 'additionalProperties' => false],
                'annotations' => $read],
            'get_account_summary' => ['scope' => 'account.read', 'title' => 'Account summary',
                'description' => 'Name, number of services, open support tickets, unpaid invoices and wallet balance of the connected DeveloperJet account.',
                'inputSchema' => $noArgs, 'annotations' => $read],
            'list_services' => ['scope' => 'services.read', 'title' => 'List services',
                'description' => 'List the customer\'s hosting / AI services with status, product, web address and renewal date.',
                'inputSchema' => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'description' => 'Optional status filter, e.g. active, pending_provisioning, suspended.'], 'limit' => $limit], 'additionalProperties' => false],
                'annotations' => $read],
            'get_service' => ['scope' => 'services.read', 'title' => 'Service details',
                'description' => 'Details of one of the customer\'s services by numeric id. Never returns passwords or API keys.',
                'inputSchema' => ['type' => 'object', 'properties' => ['service_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['service_id'], 'additionalProperties' => false],
                'annotations' => $read],
            'list_orders' => ['scope' => 'billing.read', 'title' => 'List orders',
                'description' => 'The customer\'s most recent orders with number, status and total.',
                'inputSchema' => ['type' => 'object', 'properties' => ['limit' => $limit], 'additionalProperties' => false], 'annotations' => $read],
            'list_invoices' => ['scope' => 'billing.read', 'title' => 'List invoices',
                'description' => 'The customer\'s invoices. Use status "unpaid" to find invoices that still need payment.',
                'inputSchema' => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'description' => 'Optional: unpaid, paid, cancelled …'], 'limit' => $limit], 'additionalProperties' => false],
                'annotations' => $read],
            'get_wallet' => ['scope' => 'billing.read', 'title' => 'Wallet balance',
                'description' => 'Wallet balance and the latest wallet transactions.',
                'inputSchema' => $noArgs, 'annotations' => $read],
            'list_tickets' => ['scope' => 'tickets.read', 'title' => 'List support tickets',
                'description' => 'The customer\'s support tickets. Use status "open" for every ticket that is not closed.',
                'inputSchema' => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'description' => 'Optional: open (not closed), answered, customer_reply, on_hold, closed.'], 'limit' => $limit], 'additionalProperties' => false],
                'annotations' => $read],
            'get_ticket' => ['scope' => 'tickets.read', 'title' => 'Ticket conversation',
                'description' => 'One support ticket with its public conversation (private staff notes are never included).',
                'inputSchema' => ['type' => 'object', 'properties' => ['ticket' => $ticketRef], 'required' => ['ticket'], 'additionalProperties' => false],
                'annotations' => $read],
            'search_docs' => ['scope' => 'docs.read', 'title' => 'Search documentation',
                'description' => 'Search the public DeveloperJet documentation (setup guides, billing, domains, AI keys …).',
                'inputSchema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string']], 'required' => ['query'], 'additionalProperties' => false],
                'annotations' => $read],
        ];
    }
}
