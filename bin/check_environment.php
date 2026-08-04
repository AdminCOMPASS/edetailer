<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run this check from the command line.\n");
    exit(1);
}

$root = dirname(__DIR__);
$checks = [];
$checks[] = ['PHP 8.2 or newer', version_compare(PHP_VERSION, '8.2.0', '>=')];
foreach (['PDO', 'pdo_mysql', 'mbstring', 'openssl', 'json', 'zip'] as $extension) {
    $checks[] = ["PHP extension: {$extension}", extension_loaded($extension)];
}
$checks[] = ['config/config.php exists', is_file($root . '/config/config.php')];
$checks[] = ['public/.htaccess exists', is_file($root . '/public/.htaccess')];
$checks[] = ['database schema exists', is_file($root . '/database/compass_edetailer_schema.sql')];
$checks[] = ['proposal header asset exists', is_file($root . '/public/assets/compass-proposal-header.png')];
$checks[] = ['proposal migration exists', is_file($root . '/database/migrations/5.5.0_secure_proposals.sql')];
$checks[] = ['adaptive TNA migration exists', is_file($root . '/database/migrations/5.9.0_central_adaptive_tna.sql')];
$checks[] = ['v6.2 hierarchy and performance migration exists', is_file($root . '/database/migrations/6.2.0_sales_hierarchy_performance.sql')];

$failed = false;
foreach ($checks as [$label, $ok]) {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}

if (is_file($root . '/config/config.php')) {
    try {
        $config = require $root . '/config/config.php';
        $key = (string) ($config['app']['app_key'] ?? '');
        $keyOk = strlen($key) >= 32 && !str_starts_with($key, 'CHANGE_THIS');
        echo ($keyOk ? '[PASS] ' : '[FAIL] ') . 'APP_KEY is customized and at least 32 characters' . PHP_EOL;
        $failed = $failed || !$keyOk;
        $tempDir = (string) ($config['app']['temp_dir'] ?? sys_get_temp_dir());
        $tempOk = is_dir($tempDir) && is_writable($tempDir);
        echo ($tempOk ? '[PASS] ' : '[FAIL] ') . 'DOCX temporary directory is writable: ' . $tempDir . PHP_EOL;
        $failed = $failed || !$tempOk;
        if (extension_loaded('pdo_mysql')) {
            $db = $config['database'] ?? [];
            $pdo = new PDO((string) ($db['dsn'] ?? ''), (string) ($db['username'] ?? ''), (string) ($db['password'] ?? ''), (array) ($db['options'] ?? []));
            $pdo->query('SELECT 1');
            echo '[PASS] Database connection' . PHP_EOL;
            $requiredTables = ['users','user_sessions','workspaces','visit_records','audit_logs','service_proposals','service_proposal_versions','proposal_downloads','tna_records','tna_record_versions','sales_teams','user_team_memberships','sales_quotas','performance_reviews'];
            $quoted = implode(',', array_map(static fn(string $name): string => $pdo->quote($name), $requiredTables));
            $tables = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ($quoted)")->fetchColumn();
            $schemaOk = (int) $tables === count($requiredTables);
            echo ($schemaOk ? '[PASS] ' : '[FAIL] ') . 'Core, TNA, hierarchy, quota, and performance tables are installed' . PHP_EOL;
            $failed = $failed || !$schemaOk;
        }
    } catch (Throwable $e) {
        echo '[FAIL] Configuration or database check: ' . $e->getMessage() . PHP_EOL;
        $failed = true;
    }
}

exit($failed ? 1 : 0);
