<?php

return [
    // Base pública del Jitsi (SíMeet) en el servidor svr02.
    'base_url' => rtrim(env('SIMEET_MEET_URL', 'https://meet.cclmichoacan.gob.mx'), '/'),

    // Secreto compartido entre SICONCILIO y Prosody (portero + eventos).
    // Debe ser EL MISMO valor que en el .env del servidor svr02 (meet/.env).
    'secret' => env('SIMEET_SECRET', ''),
];
