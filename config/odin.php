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
    'launch_profile_standard' => env('ODIN_LAUNCH_PROFILE_STANDARD'),
    // Explicit policy-profile => display label; invalid JSON must not fall back silently.
    'launch_profiles_standard' => json_decode((string) env('ODIN_LAUNCH_PROFILES_STANDARD', '{}'), true),
    'launch_profile_multiclanes' => env('ODIN_LAUNCH_PROFILE_MULTICLANES'),
    'launch_profile_campaign' => env('ODIN_LAUNCH_PROFILE_CAMPAIGN'),
    'launch_window_seconds' => (int) env('ODIN_LAUNCH_WINDOW_SECONDS', 120),
    'publication_enabled' => (bool) env('ODIN_PUBLICATION_ENABLED', false),
];
