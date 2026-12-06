<?php

namespace App\Services\Mcp;

use App\Models\McpConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * JSON-RPC 2.0 dispatcher for ONE authenticated MCP connection (Streamable HTTP, JSON responses, stateless).
 * Supports initialize, ping, tools/list, tools/call and the empty resources / prompts lists. Notifications get no reply.
 */
class McpServer
{
    private ?string $clientName = null;

    public function __construct(private McpConnection $connection, private Request $request, private McpLogger $logger) {}

    /**
     * @param  mixed  $payload  decoded JSON body (one message or a batch)
     * @return array|null response body, or null when only notifications / responses were sent (HTTP 202)
     */
    public function handle(mixed $payload): ?array
    {
        if (is_array($payload) && array_is_list($payload) && $payload !== []) {
            $out = [];
            foreach (array_slice($payload, 0, 20) as $message) {
                if (($reply = $this->message($message)) !== null) {
                    $out[] = $reply;
                }
            }

            return $out === [] ? null : $out;
        }

        return $this->message($payload);
    }

    public function clientName(): ?string
    {
        return $this->clientName;
    }

    private function message(mixed $msg): ?array
    {
        $started = microtime(true);
        if (! is_array($msg) || ($msg['jsonrpc'] ?? null) !== '2.0') {
            $this->log('invalid', null, null, null, 'Not a JSON-RPC 2.0 message.', $started);

            return self::error(null, McpProtocolException::INVALID_REQUEST, 'Invalid Request: expected a JSON-RPC 2.0 message.');
        }

        $hasId = array_key_exists('id', $msg);
        $id = $msg['id'] ?? null;
        $method = $msg['method'] ?? null;

        // A response from the client (we never send requests to it) — accept and ignore.
        if (! is_string($method)) {
            if ($hasId && (array_key_exists('result', $msg) || array_key_exists('error', $msg))) {
                return null;
            }
            $this->log('invalid', null, null, null, 'Missing method.', $started);

            return self::error($id, McpProtocolException::INVALID_REQUEST, 'Invalid Request: "method" is required.');
        }

        // Notifications (no id) are acknowledged with HTTP 202 and no body.
        if (! $hasId) {
            return null;
        }
        if (! is_string($id) && ! is_int($id)) {
            return self::error(null, McpProtocolException::INVALID_REQUEST, 'Invalid Request: "id" must be a string or integer.');
        }

        $params = $msg['params'] ?? [];
        if (! is_array($params)) {
            return self::error($id, McpProtocolException::INVALID_PARAMS, '"params" must be an object.');
        }

        $tool = $method === 'tools/call' && is_string($params['name'] ?? null) ? $params['name'] : null;
        $args = $method === 'tools/call' && is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $result = match ($method) {
                'initialize' => $this->initialize($params),
                'ping' => new \stdClass,
                'tools/list' => ['tools' => McpToolCatalog::forConnection($this->connection)],
                'tools/call' => $this->callTool($tool, $params),
                'resources/list' => ['resources' => []],
                'resources/templates/list' => ['resourceTemplates' => []],
                'prompts/list' => ['prompts' => []],
                'logging/setLevel' => new \stdClass,
                default => throw new McpProtocolException("Method not found: {$method}", McpProtocolException::METHOD_NOT_FOUND),
            };
            $isError = is_array($result) && ($result['isError'] ?? false) === true;
            if ($method !== 'ping') {
                $this->log($isError ? 'error' : 'ok', $method, $tool, $args, $isError ? ($result['content'][0]['text'] ?? null) : null, $started);
            }

            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
        } catch (McpScopeException $e) {
            $this->log('denied', $method, $tool, $args, $e->getMessage(), $started);

            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => self::toolError($e->getMessage())];
        } catch (McpProtocolException $e) {
            $this->log('invalid', $method, $tool, $args, $e->getMessage(), $started);

            return self::error($id, $e->getCode() ?: McpProtocolException::INVALID_REQUEST, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('MCP request failed.', ['method' => $method, 'tool' => $tool, 'connection' => $this->connection->id, 'error' => $e->getMessage()]);
            $this->log('error', $method, $tool, $args, 'Internal error ('.class_basename($e).').', $started);

            return self::error($id, McpProtocolException::INTERNAL_ERROR, 'Internal error. Please try again later.');
        }
    }

    private function initialize(array $params): array
    {
        $supported = config('mcp.protocol_versions');
        $asked = $params['protocolVersion'] ?? null;
        $info = $params['clientInfo'] ?? [];
        if (is_array($info) && is_string($info['name'] ?? null)) {
            $this->clientName = mb_substr(trim($info['name'].' '.(is_string($info['version'] ?? null) ? $info['version'] : '')), 0, 120);
        }

        return [
            'protocolVersion' => in_array($asked, $supported, true) ? $asked : $supported[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => config('mcp.server_name'), 'title' => config('mcp.server_title'), 'version' => config('mcp.server_version')],
            'instructions' => 'You are connected to the DeveloperJet account of '.$this->connection->user->name.'. '
                .'Use these tools to answer questions about their services, orders, invoices, wallet and support tickets, and to search the DeveloperJet documentation. '
                .'Only open or reply to support tickets when the customer explicitly asks you to. Never ask the customer for passwords or API keys.',
        ];
    }

    private function callTool(?string $tool, array $params): array
    {
        if ($tool === null) {
            throw new McpProtocolException('"name" is required.', McpProtocolException::INVALID_PARAMS);
        }
        if (array_key_exists('arguments', $params) && ! is_array($params['arguments']) && $params['arguments'] !== null) {
            throw new McpProtocolException('"arguments" must be an object.', McpProtocolException::INVALID_PARAMS);
        }

        try {
            [$payload] = (new McpTools($this->connection))->call($tool, is_array($params['arguments'] ?? null) ? $params['arguments'] : []);
        } catch (McpNotFoundException $e) {
            return self::toolError($e->getMessage());
        }

        return [
            'content' => [['type' => 'text', 'text' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]],
            'structuredContent' => (object) $payload,
            'isError' => false,
        ];
    }

    private static function toolError(string $message): array
    {
        return ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true];
    }

    public static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    private function log(string $status, ?string $method, ?string $tool, ?array $args, ?string $error, float $started): void
    {
        $this->logger->record($this->request, $this->connection, $status, 200, $method, $tool, $args === [] ? null : $args, $error,
            (int) round((microtime(true) - $started) * 1000), $this->clientName);
    }
}
