<?php

return [
    'enabled' => (bool) env('ODIN_ENABLED', false),
    'server' => env('ODIN_SERVER_ID', 'squad-alpha'),
    'import_token_hash' => env('ODIN_IMPORT_TOKEN_SHA256', ''),
    'max_rpt_kib' => (int) env('ODIN_MAX_RPT_KIB', 65536),
    'max_expanded_rpt_kib' => (int) env('ODIN_MAX_EXPANDED_RPT_KIB', 131072),
    'queue' => env('ODIN_QUEUE', 'odin'),
    'queue_connection' => env('ODIN_QUEUE_CONNECTION'),
    'publication_enabled' => (bool) env('ODIN_PUBLICATION_ENABLED', false),
];
