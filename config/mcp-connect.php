<?php

return [

    /*
     * Who may use MCP:
     *   roles    - only users whose role has the "Use" permission of "MCP" (and root admins)
     *   everyone - every user of the panel
     */
    'access' => env('MCP_CONNECT_ACCESS', 'roles'),

    /*
     * Turns every tool that changes something off, for all connections.
     */
    'read_only' => env('MCP_CONNECT_READ_ONLY', false),

    /*
     * Lifetime of an access token in minutes. Clients renew it on their own.
     */
    'access_token_minutes' => env('MCP_CONNECT_ACCESS_TOKEN_MINUTES', 60),

    /*
     * A browser sign-in ends when the client did not use it for this many days.
     */
    'idle_days' => env('MCP_CONNECT_IDLE_DAYS', 90),

    /*
     * MCP requests per minute and connection.
     */
    'rate_limit' => env('MCP_CONNECT_RATE_LIMIT', 180),

];
