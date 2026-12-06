<?php

namespace App\Services\Mcp;

use RuntimeException;

/** A JSON-RPC level error (parse error, invalid request, unknown method / tool, bad params). */
class McpProtocolException extends RuntimeException
{
    public const PARSE_ERROR = -32700;

    public const INVALID_REQUEST = -32600;

    public const METHOD_NOT_FOUND = -32601;

    public const INVALID_PARAMS = -32602;

    public const INTERNAL_ERROR = -32603;

    /** Server-defined: the request was refused (disabled server, bad token, rate limit, …). */
    public const SERVER_REFUSED = -32001;
}
