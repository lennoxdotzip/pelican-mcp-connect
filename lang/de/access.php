<?php

return [
    'preset' => 'Was darf die Anwendung?',
    'presets' => [
        'read' => [
            'label' => 'Nur lesen',
            'description' => 'Server, Konsole, Dateien und Einstellungen ansehen, aber nichts ändern.',
        ],
        'manage' => [
            'label' => 'Server verwalten',
            'description' => 'Starten und stoppen, Konsole, Dateien, Backups, Datenbanken, Zeitpläne, Ports und Einstellungen. Ohne Zugriffsrechte für andere Personen.',
        ],
        'all' => [
            'label' => 'Alles',
            'description' => 'Alles, was Sie selbst auf Ihren Servern können, auch Benutzer einladen, sowie der Adminbereich, wenn Ihre Rolle es erlaubt.',
        ],
        'custom' => [
            'label' => 'Benutzerdefiniert',
            'description' => 'Für jeden Bereich einzeln festlegen.',
        ],
    ],
    'levels' => [
        'none' => 'Kein Zugriff',
        'read' => 'Lesen',
        'write' => 'Verwalten',
    ],
    'nothing' => 'Nichts',
    'areas' => [
        'servers' => ['label' => 'Server', 'description' => 'Lesen: Liste, Status und Aktivität. Verwalten: starten, stoppen und neu starten.'],
        'console' => ['label' => 'Konsole', 'description' => 'Lesen: Ausgabe ansehen. Verwalten: Befehle senden.'],
        'files' => ['label' => 'Dateien', 'description' => 'Lesen: auflisten, öffnen und herunterladen. Verwalten: bearbeiten, hochladen, verschieben und löschen.'],
        'backups' => ['label' => 'Backups', 'description' => 'Lesen: auflisten und herunterladen. Verwalten: erstellen, wiederherstellen und löschen.'],
        'databases' => ['label' => 'Datenbanken', 'description' => 'Lesen: auflisten. Verwalten: Passwörter sehen, erstellen und löschen.'],
        'schedules' => ['label' => 'Zeitpläne', 'description' => 'Aufgaben brauchen zusätzlich den Bereich, in dem sie wirken, z. B. die Konsole für Befehle.'],
        'network' => ['label' => 'Ports', 'description' => 'Lesen: auflisten. Verwalten: hinzufügen, entfernen und als primär festlegen.'],
        'settings' => ['label' => 'Start & Einstellungen', 'description' => 'Lesen: Startbefehl und Variablen. Verwalten: auch Name, Docker-Image und Neuinstallation.'],
        'users' => ['label' => 'Benutzer eines Servers', 'description' => 'Verwalten: Personen einladen, ihre Rechte ändern und sie entfernen.'],
        'admin' => ['label' => 'Adminbereich', 'description' => 'Benutzer, Nodes, alle Server, Eggs und Mounts des Panels, soweit Ihre Rolle es erlaubt.'],
    ],
    'servers' => [
        'label' => 'Auf welchen Servern?',
        'pick' => 'Server',
        'count' => '{0} Kein Server|{1} :count Server|[2,*] :count Server',
        'all' => ['label' => 'Alle Server', 'description' => 'Jeder Server, auf den Sie Zugriff haben, auch zukünftige.'],
        'all_mine' => ['label' => 'Alle meine Server', 'description' => 'Server, die Ihnen gehören oder zu denen Sie eingeladen wurden, auch zukünftige.'],
        'own' => ['label' => 'Meine Server', 'description' => 'Server, die Ihnen gehören oder zu denen Sie eingeladen wurden, nicht die, die Sie nur als Admin sehen.'],
        'selected' => ['label' => 'Ausgewählte Server', 'description' => 'Nur die Server, die Sie auswählen.'],
    ],
    'admin_needs_all' => 'Der Adminbereich umfasst das ganze Panel, deshalb gilt der Zugriff immer für alle Server.',
];
