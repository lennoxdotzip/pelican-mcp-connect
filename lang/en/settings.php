<?php

return [
    'days' => 'days',
    'minutes' => 'minutes',
    'saved' => 'Settings saved',
    'not_saved' => 'The settings were not saved.',
    'env_read_only' => 'The .env file of the panel is read-only. Change the MCP_CONNECT_* variables where it is managed.',
    'access' => [
        'label' => 'Who may use MCP?',
        'roles' => 'By role',
        'roles_help' => 'Only root admins and users with a role that has the "MCP" permission "Use". Everyone else does not see it at all.',
        'everyone' => 'Everyone',
        'everyone_help' => 'Every user, for the servers they have access to. The admin tools still need a role.',
    ],
    'read_only' => [
        'label' => 'Read only',
        'help' => 'No agent can change anything, whatever users allowed.',
    ],
    'idle_days' => [
        'label' => 'Sign out unused agents after',
        'help' => 'Agents that are used in between stay signed in. Does not apply to tokens.',
    ],
    'access_token_minutes' => [
        'label' => 'Lifetime of an access token',
        'help' => 'Agents renew it on their own. Applies to new ones.',
    ],
    'rate_limit' => [
        'label' => 'Requests per minute',
        'help' => 'For each connection.',
    ],
];
