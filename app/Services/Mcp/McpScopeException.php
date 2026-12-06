<?php

namespace App\Services\Mcp;

use RuntimeException;

/** The tool exists but this connection may not use it (missing scope, write budget used up). Logged as "denied". */
class McpScopeException extends RuntimeException {}
