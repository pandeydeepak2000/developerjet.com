<?php

namespace App\Services\Mcp;

use RuntimeException;

/** A tool-level, user-facing error (item not found / not allowed in its current state). Returned as isError=true. */
class McpNotFoundException extends RuntimeException {}
