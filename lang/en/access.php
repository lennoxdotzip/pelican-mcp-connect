<?php

return [
    'preset' => 'What may it do?',
    'presets' => [
        'read' => [
            'label' => 'Read only',
            'description' => 'See servers, console, files and settings, but change nothing.',
        ],
        'manage' => [
            'label' => 'Manage servers',
            'description' => 'Start and stop, use the console, edit files, backups, databases, schedules, ports and settings. No access for other people.',
        ],
        'all' => [
            'label' => 'Everything',
            'description' => 'Everything you can do on your servers yourself, including inviting users, and the admin area if your role allows it.',
        ],
        'custom' => [
            'label' => 'Custom',
            'description' => 'Choose for each area.',
        ],
    ],
    'levels' => [
        'none' => 'None',
        'read' => 'Read',
        'write' => 'Manage',
    ],
    'nothing' => 'Nothing',
    'areas' => [
        'servers' => ['label' => 'Servers', 'description' => 'Read: list, state and activity. Manage: start, stop and restart.'],
        'console' => ['label' => 'Console', 'description' => 'Read: see the output. Manage: send commands.'],
        'files' => ['label' => 'Files', 'description' => 'Read: list, open and download. Manage: edit, upload, move and delete.'],
        'backups' => ['label' => 'Backups', 'description' => 'Read: list and download. Manage: create, restore and delete.'],
        'databases' => ['label' => 'Databases', 'description' => 'Read: list. Manage: see passwords, create and delete.'],
        'schedules' => ['label' => 'Schedules', 'description' => 'Tasks also need the area they act on, e.g. console for commands.'],
        'network' => ['label' => 'Ports', 'description' => 'Read: list. Manage: add, remove and make primary.'],
        'settings' => ['label' => 'Startup & settings', 'description' => 'Read: startup command and variables. Manage: also name, Docker image and reinstall.'],
        'users' => ['label' => 'Users of a server', 'description' => 'Manage: invite people, change their permissions and remove them.'],
        'admin' => ['label' => 'Admin area', 'description' => 'Users, nodes, all servers, eggs and mounts of the panel, as far as your role allows.'],
    ],
    'servers' => [
        'label' => 'On which servers?',
        'pick' => 'Servers',
        'count' => '{0} No server|{1} :count server|[2,*] :count servers',
        'all' => ['label' => 'All servers', 'description' => 'Every server you can access, now and in the future.'],
        'all_mine' => ['label' => 'All my servers', 'description' => 'Servers you own or were invited to, now and in the future.'],
        'own' => ['label' => 'My servers', 'description' => 'Servers you own or were invited to, not those you only see as an admin.'],
        'selected' => ['label' => 'Selected servers', 'description' => 'Only the ones you pick.'],
    ],
    'admin_needs_all' => 'The admin area covers the whole panel, so it always includes all servers.',
];
