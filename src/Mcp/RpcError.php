<?php

namespace Lennoxdotzip\McpConnect\Mcp;

use Exception;

final class RpcError extends Exception
{
    public const int METHOD_NOT_FOUND = -32601;

    public const int INVALID_REQUEST = -32600;

    public const int INVALID_PARAMS = -32602;

    public const int PARSE_ERROR = -32700;

    public const int HEADER_MISMATCH = -32020;

    public const int UNSUPPORTED_VERSION = -32022;

    /** @param  array<string, mixed>  $data */
    public function __construct(int $code, string $message, public readonly int $status = 400, public readonly array $data = [])
    {
        parent::__construct($message, $code);
    }
}
