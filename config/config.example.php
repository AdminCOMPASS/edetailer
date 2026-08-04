<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => 'COMPASS Sales E-Detailer',
        'environment' => getenv('APP_ENV') ?: 'production',
        'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'app_key' => getenv('APP_KEY') ?: 'CHANGE_THIS_TO_A_RANDOM_SECRET_WITH_AT_LEAST_32_CHARACTERS',
        'cookie_name' => getenv('COOKIE_NAME') ?: 'compass_edetailer_session',
        'session_ttl_hours' => (int) (getenv('SESSION_TTL_HOURS') ?: 8),
        'idle_timeout_minutes' => (int) (getenv('IDLE_TIMEOUT_MINUTES') ?: 30),
        'lockout_minutes' => (int) (getenv('LOCKOUT_MINUTES') ?: 15),
        'max_failed_logins' => (int) (getenv('MAX_FAILED_LOGINS') ?: 5),
        'max_json_bytes' => 2500000,
        'force_https' => filter_var(getenv('FORCE_HTTPS') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'trust_proxy_headers' => filter_var(getenv('TRUST_PROXY_HEADERS') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'timezone' => 'UTC',
        'temp_dir' => getenv('APP_TEMP_DIR') ?: sys_get_temp_dir(),
    ],
    'database' => [
        'dsn' => getenv('DB_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=compass_edetailer;charset=utf8mb4',
        'username' => getenv('DB_USERNAME') ?: 'compass_app',
        'password' => getenv('DB_PASSWORD') ?: 'CHANGE_THIS_DATABASE_PASSWORD',
        'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    ],
];
