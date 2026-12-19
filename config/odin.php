<?php

return [
    'map_staging_directory' => storage_path('app/odin-map-staging'),
    'map_archive_enabled' => (bool) env('ODIN_MAP_ARCHIVE_ENABLED', false),
    'map_archive_prune_enabled' => (bool) env('ODIN_MAP_ARCHIVE_PRUNE_ENABLED', false),
    'archive_enabled' => (bool) env('ODIN_ARCHIVE_ENABLED', false),
    'archive_prune_enabled' => (bool) env('ODIN_ARCHIVE_PRUNE_ENABLED', false),
    'archive_min_free_mib' => (int) env('ODIN_ARCHIVE_MIN_FREE_MIB', 2048),
    'archive_cutoff_utc' => env('ODIN_ARCHIVE_CUTOFF_UTC', ''),
    'enabled' => (bool) env('ODIN_ENABLED', false),
    'server' => env('ODIN_SERVER_ID', 'squad-alpha'),
    'import_token_hash' => env('ODIN_IMPORT_TOKEN_SHA256', ''),
    'max_rpt_kib' => (int) env('ODIN_MAX_RPT_KIB', 131072),
    'max_expanded_rpt_kib' => (int) env('ODIN_MAX_EXPANDED_RPT_KIB', 524288),
    'job_timeout' => (int) env('ODIN_JOB_TIMEOUT',90),
    'queue' => env('ODIN_QUEUE', 'odin'),
    'queue_connection' => env('ODIN_QUEUE_CONNECTION'),
    'monitor_log_source' => env('ODIN_MONITOR_LOG_SOURCE', 'server'),
    'automatic_policy_enabled' => (bool) env('ODIN_AUTOMATIC_POLICY_ENABLED', false),
    'require_web_policy' => (bool) env('ODIN_REQUIRE_WEB_POLICY', false),
    'launch_enabled' => (bool) env('ODIN_LAUNCH_ENABLED', false),
    'launch_token_hash' => env('ODIN_LAUNCH_TOKEN_SHA256', ''),
    'launch_profiles' => json_decode((string) env('ODIN_LAUNCH_PROFILES', '{}'), true) ?: [],
    // One physical Mission Control server, independent of the logical mission mode.
    'launch_mission_control_profile' => env('ODIN_LAUNCH_MISSION_CONTROL_PROFILE', 'operativos'),
    'launch_window_seconds' => (int) env('ODIN_LAUNCH_WINDOW_SECONDS', 3600),
    'publication_enabled' => (bool) env('ODIN_PUBLICATION_ENABLED', false),
];
