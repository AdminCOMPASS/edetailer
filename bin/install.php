<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This installer must be run from the command line.\n");
    exit(1);
}

$root = dirname(__DIR__);
$configFile = $root . '/config/config.php';
if (!is_file($configFile)) {
    fwrite(STDERR, "Missing config/config.php. Copy config/config.example.php to config/config.php and update it first.\n");
    exit(1);
}

$config = require $configFile;
$db = $config['database'] ?? [];
try {
    $pdo = new PDO((string) ($db['dsn'] ?? ''), (string) ($db['username'] ?? ''), (string) ($db['password'] ?? ''), (array) ($db['options'] ?? []));
    $pdo->exec("SET time_zone = '+00:00'");
} catch (Throwable $e) {
    fwrite(STDERR, "Database connection failed: {$e->getMessage()}\n");
    exit(1);
}

$schema = file_get_contents($root . '/database/compass_edetailer_schema.sql');
if ($schema === false) {
    fwrite(STDERR, "Could not read database schema.\n");
    exit(1);
}

$schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
$statements = preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [];
try {
    foreach ($statements as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
    echo "Database schema installed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Schema installation failed: {$e->getMessage()}\n");
    exit(1);
}

$options = getopt('', ['admin-user::', 'admin-name::', 'admin-email::', 'admin-password::']);
$username = strtolower(trim((string) ($options['admin-user'] ?? 'admin')));
$displayName = trim((string) ($options['admin-name'] ?? 'COMPASS Administrator'));
$email = trim((string) ($options['admin-email'] ?? ''));
$password = (string) ($options['admin-password'] ?? '');
if ($password === '') {
    fwrite(STDOUT, "Enter the first administrator password: ");
    if (function_exists('shell_exec') && DIRECTORY_SEPARATOR !== '\\') {
        shell_exec('stty -echo');
    }
    $password = trim((string) fgets(STDIN));
    if (function_exists('shell_exec') && DIRECTORY_SEPARATOR !== '\\') {
        shell_exec('stty echo');
    }
    fwrite(STDOUT, "\n");
}
if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $username)) {
    fwrite(STDERR, "Invalid administrator username.\n");
    exit(1);
}
if (strlen($password) < 12 || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
    fwrite(STDERR, "Administrator password must have at least 12 characters with uppercase, lowercase, number, and symbol.\n");
    exit(1);
}
$algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
$hash = password_hash($password, $algorithm);
$now = gmdate('Y-m-d H:i:s');
$check = $pdo->prepare('SELECT id FROM users WHERE username=?');
$check->execute([$username]);
$id = $check->fetchColumn();
if ($id) {
    $update = $pdo->prepare("UPDATE users SET display_name=?,email=?,role='admin',password_hash=?,active=1,must_change_password=0,failed_attempts=0,locked_until=NULL,updated_at=? WHERE id=?");
    $update->execute([$displayName, $email, $hash, $now, (int) $id]);
    echo "Existing account {$username} was updated as an active administrator.\n";
} else {
    $insert = $pdo->prepare("INSERT INTO users(username,display_name,email,role,password_hash,active,must_change_password,created_at,updated_at) VALUES(?,?,?,'admin',?,1,0,?,?)");
    $insert->execute([$username, $displayName, $email, $hash, $now, $now]);
    echo "Administrator account {$username} was created.\n";
}

echo "Installation complete. Point the web server document root to: {$root}/public\n";
