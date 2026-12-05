<?php

return [
    'service_url' => env('FACE_SERVICE_URL', 'http://127.0.0.1:8765'),
    'service_token' => env('FACE_SERVICE_TOKEN'),
    'match_threshold' => (float) env('FACE_MATCH_THRESHOLD', 0.363),
];
