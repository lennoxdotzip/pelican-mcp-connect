<?php

namespace Lennoxdotzip\McpConnect\OAuth;

use Exception;

/**
 * An error in the form of RFC 6749: a code for the client and a description for its developer.
 */
final class OAuthException extends Exception
{
    public function __construct(public readonly string $error, string $description, public readonly int $status = 400)
    {
        parent::__construct($description);
    }
}
