<?php

return [
    'days' => 'Tage',
    'minutes' => 'Minuten',
    'saved' => 'Einstellungen gespeichert',
    'not_saved' => 'Die Einstellungen wurden nicht gespeichert.',
    'env_read_only' => 'Die .env-Datei des Panels ist schreibgeschützt. Ändern Sie die Variablen MCP_CONNECT_* dort, wo sie verwaltet wird.',
    'access' => [
        'label' => 'Wer darf MCP benutzen?',
        'roles' => 'Nach Rolle',
        'roles_help' => 'Nur Root-Admins und Benutzer mit einer Rolle, die unter „MCP“ die Berechtigung „Use“ hat. Alle anderen sehen davon nichts.',
        'everyone' => 'Alle',
        'everyone_help' => 'Jeder Benutzer, für die Server, auf die er Zugriff hat. Die Admin-Werkzeuge brauchen weiterhin eine Rolle.',
    ],
    'read_only' => [
        'label' => 'Nur lesen',
        'help' => 'Kein Agent kann etwas ändern, egal was Benutzer erlaubt haben.',
    ],
    'idle_days' => [
        'label' => 'Unbenutzte Agenten abmelden nach',
        'help' => 'Agenten, die zwischendurch benutzt werden, bleiben angemeldet. Gilt nicht für Tokens.',
    ],
    'access_token_minutes' => [
        'label' => 'Lebensdauer eines Zugriffstokens',
        'help' => 'Agenten erneuern es von selbst. Gilt für neue.',
    ],
    'rate_limit' => [
        'label' => 'Anfragen pro Minute',
        'help' => 'Für jede Verbindung.',
    ],
];
