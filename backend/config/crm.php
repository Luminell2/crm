<?php

return [
    // Disk for task files. "s3" points at MinIO in docker-compose.
    'attachments_disk' => env('ATTACHMENTS_DISK', 's3'),

    'max_upload_kb' => (int) env('MAX_UPLOAD_KB', 51200),

    // Local hour (app timezone) from which "tomorrow"/"today" reminders go out,
    // so nobody gets pinged at midnight. Deadlines earlier than this hour get
    // their "today" reminder two hours before the deadline instead.
    'reminder_hour' => (int) env('REMINDER_HOUR', 9),

    // Where links in e-mails point to (Flutter web build or admin panel).
    'frontend_url' => env('FRONTEND_URL', env('APP_URL')),

    // Optional user email for local stdio MCP sessions (`php artisan mcp:start crm`).
    'mcp_user_email' => env('MCP_USER_EMAIL'),
];
