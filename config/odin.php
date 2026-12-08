<?php

return [
    'map_staging_directory' => storage_path('app/odin-map-staging'),
    'enabled' => (bool) env('ODIN_ENABLED', false),
    'server' => env('ODIN_SERVER_ID', 'squad-alpha'),
    'import_token_hash' => env('ODIN_IMPORT_TOKEN_SHA256', ''),
    'max_rpt_kib' => (int) env('ODIN_MAX_RPT_KIB', 65536),
    'max_expanded_rpt_kib' => (int) env('ODIN_MAX_EXPANDED_RPT_KIB', 131072),
    'queue' => env('ODIN_QUEUE', 'odin'),
    'queue_connection' => env('ODIN_QUEUE_CONNECTION'),
    'launch_enabled' => (bool) env('ODIN_LAUNCH_ENABLED', false),
    'launch_token_hash' => env('ODIN_LAUNCH_TOKEN_SHA256', ''),
    'launch_profiles' => json_decode((string) env('ODIN_LAUNCH_PROFILES', '{}'), true) ?: [],
    // One physical Mission Control server, independent of the logical mission mode.
    'launch_mission_control_profile' => env('ODIN_LAUNCH_MISSION_CONTROL_PROFILE', 'operativos'),
    'launch_window_seconds' => (int) env('ODIN_LAUNCH_WINDOW_SECONDS', 3600),
    'publication_enabled' => (bool) env('ODIN_PUBLICATION_ENABLED', false),
];
