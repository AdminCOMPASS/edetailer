<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This tool must be run from the command line.\n");
    exit(1);
}
require_once dirname(__DIR__) . '/app/bootstrap.php';
$options = getopt('', ['username:', 'name:', 'email::', 'password::']);
$username = normalize_username($options['username'] ?? '');
$name = trim((string) ($options['name'] ?? ''));
$email = trim((string) ($options['email'] ?? ''));
$password = (string) ($options['password'] ?? '');
if ($password === '') {
    fwrite(STDOUT, "Enter the administrator password: " );
    if (function_exists('shell_exec') && DIRECTORY_SEPARATOR !== '\\') { shell_exec('stty -echo'); }
    $password = trim((string) fgets(STDIN));
    if (function_exists('shell_exec') && DIRECTORY_SEPARATOR !== '\\') { shell_exec('stty echo'); }
    fwrite(STDOUT, PHP_EOL);
}
if (!valid_username($username) || mb_strlen($name) < 2) {
    fwrite(STDERR, "Usage: php bin/create_admin.php --username=admin2 --name=\"Admin Name\" --email=admin@example.com --password=\"StrongPassword!123\"\n");
    exit(1);
}
$issue = password_issue($password);
if ($issue !== '') {
    fwrite(STDERR, $issue . "\n");
    exit(1);
}
$check = db()->prepare('SELECT id FROM users WHERE username=?');
$check->execute([$username]);
if ($check->fetch()) {
    fwrite(STDERR, "Username already exists.\n");
    exit(1);
}
$now = utc_now();
$stmt = db()->prepare("INSERT INTO users(username,display_name,email,role,password_hash,active,must_change_password,created_at,updated_at) VALUES(?,?,?,'admin',?,1,1,?,?)");
$stmt->execute([$username, $name, $email, secure_password_hash($password), $now, $now]);
echo "Administrator {$username} created. The account must change its password after first sign-in.\n";
