<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/proposal_api.php';
require_once __DIR__ . '/performance_api.php';

function api_route(string $route, string $method): never
{
    require_once __DIR__ . '/tna_api.php';
    if (tna_api_route($route, $method)) { exit; }
    if (performance_api_route($route, $method)) { exit; }
    $route = trim($route, '/');

    if ($route === 'health' && $method === 'GET') {
        db()->query('SELECT 1');
        json_response(['ok' => true, 'service' => 'COMPASS E-Detailer PHP/MySQL', 'time' => gmdate('c')]);
    }

    if ($route === 'auth/login' && $method === 'POST') {
        if (login_rate_limited()) {
            json_response(['error' => 'Too many sign-in attempts. Please try again later.'], 429);
        }
        $body = json_body();
        $username = normalize_username($body['username'] ?? '');
        $password = (string) ($body['password'] ?? '');
        $stmt = db()->prepare('SELECT * FROM users WHERE username=? LIMIT 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        $generic = static function (): never {
            json_response(['error' => 'The username or password is incorrect.'], 401);
        };
        if (!$row) {
            audit('login_failed', null, null, null, 'Unknown username: ' . $username);
            $generic();
        }
        $now = time();
        $expired = $row['expires_at'] && (strtotime((string) $row['expires_at'] . ' UTC') ?: 0) <= $now;
        if (!(bool) $row['active'] || $expired) {
            audit('login_denied', ['user' => user_public($row)], (int) $row['id'], null, 'Inactive or expired account');
            $generic();
        }
        $locked = $row['locked_until'] && (strtotime((string) $row['locked_until'] . ' UTC') ?: 0) > $now;
        if ($locked) {
            json_response(['error' => 'This account is temporarily locked. Try again later.'], 423);
        }
        if (!password_verify($password, (string) $row['password_hash'])) {
            $attempts = (int) $row['failed_attempts'] + 1;
            $lockedUntil = null;
            if ($attempts >= (int) config('app.max_failed_logins', 5)) {
                $lockedUntil = gmdate('Y-m-d H:i:s', time() + max(1, (int) config('app.lockout_minutes', 15)) * 60);
                $attempts = 0;
            }
            $update = db()->prepare('UPDATE users SET failed_attempts=?,locked_until=?,updated_at=? WHERE id=?');
            $update->execute([$attempts, $lockedUntil, utc_now(), (int) $row['id']]);
            audit('login_failed', ['user' => user_public($row)], (int) $row['id'], null, $lockedUntil ? 'Account locked after repeated failures' : 'Failed attempt ' . $attempts);
            $generic();
        }
        if (password_needs_rehash((string) $row['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            $newHash = secure_password_hash($password);
            $rehash = db()->prepare('UPDATE users SET password_hash=?,updated_at=? WHERE id=?');
            $rehash->execute([$newHash, utc_now(), (int) $row['id']]);
        }
        $update = db()->prepare('UPDATE users SET failed_attempts=0,locked_until=NULL,updated_at=? WHERE id=?');
        $update->execute([utc_now(), (int) $row['id']]);
        create_auth_session((int) $row['id']);
        $stmt->execute([$username]);
        $fresh = $stmt->fetch();
        audit('login_success', ['user' => user_public($fresh)], (int) $fresh['id'], null, '');
        json_response([
            'ok' => true,
            'user' => user_public($fresh),
            'redirect' => (bool) $fresh['must_change_password'] ? '/change-password' : '/app',
        ]);
    }

    if ($route === 'auth/me' && $method === 'GET') {
        $auth = require_auth();
        json_response([
            'user' => $auth['user'],
            'csrfToken' => $auth['csrfToken'],
            'session' => [
                'idleTimeoutMinutes' => (int) config('app.idle_timeout_minutes', 30),
                'expiresInHours' => (int) config('app.session_ttl_hours', 8),
            ],
        ]);
    }

    if ($route === 'auth/logout' && $method === 'POST') {
        $auth = require_auth();
        require_csrf($auth);
        $stmt = db()->prepare('DELETE FROM user_sessions WHERE token_hash=?');
        $stmt->execute([$auth['tokenHash']]);
        audit('logout', $auth, (int) $auth['user']['id'], null, '');
        clear_session_cookie();
        json_response(['ok' => true]);
    }

    if ($route === 'auth/change-password' && $method === 'POST') {
        $auth = require_auth();
        require_csrf($auth);
        $body = json_body();
        $current = (string) ($body['currentPassword'] ?? '');
        $new = (string) ($body['newPassword'] ?? '');
        $issue = password_issue($new);
        if ($issue !== '') {
            throw new HttpError(400, $issue);
        }
        $stmt = db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
        $stmt->execute([(int) $auth['user']['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($current, (string) $row['password_hash'])) {
            throw new HttpError(400, 'Current password is incorrect.');
        }
        if (password_verify($new, (string) $row['password_hash'])) {
            throw new HttpError(400, 'New password must be different from the current password.');
        }
        $hash = secure_password_hash($new);
        $update = db()->prepare('UPDATE users SET password_hash=?,must_change_password=0,failed_attempts=0,locked_until=NULL,updated_at=? WHERE id=?');
        $update->execute([$hash, utc_now(), (int) $row['id']]);
        invalidate_user_sessions((int) $row['id']);
        create_auth_session((int) $row['id']);
        audit('password_changed', $auth, (int) $row['id'], null, '');
        json_response(['ok' => true, 'redirect' => '/app']);
    }

    if ($route === 'workspace' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        $stmt = db()->prepare('SELECT state_json,version,updated_at FROM workspaces WHERE user_id=? LIMIT 1');
        $stmt->execute([(int) $auth['user']['id']]);
        $row = $stmt->fetch();
        if (!$row) {
            json_response(['state' => null, 'version' => 0, 'updatedAt' => null, 'readOnly' => $auth['user']['role'] === 'presenter']);
        }
        $state = json_decode((string) $row['state_json'], true);
        json_response([
            'state' => is_array($state) ? $state : null,
            'version' => (int) $row['version'],
            'updatedAt' => db_to_iso((string) $row['updated_at']),
            'readOnly' => $auth['user']['role'] === 'presenter',
        ]);
    }

    if ($route === 'workspace' && $method === 'PUT') {
        $auth = require_auth();
        require_password_ready($auth);
        require_csrf($auth);
        if (!sales_edit_role((string) $auth['user']['role'])) {
            throw new HttpError(403, 'This account has read-only presentation access.');
        }
        $body = json_body();
        $state = $body['state'] ?? null;
        if (!is_array($state) || array_is_list($state)) {
            throw new HttpError(400, 'Invalid workspace state.');
        }
        $stateJson = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($stateJson) > 2000000) {
            throw new HttpError(413, 'Workspace is too large.');
        }
        $expectedVersion = max(0, (int) ($body['version'] ?? 0));
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $select = $pdo->prepare('SELECT version FROM workspaces WHERE user_id=? FOR UPDATE');
            $select->execute([(int) $auth['user']['id']]);
            $existing = $select->fetch();
            $currentVersion = $existing ? (int) $existing['version'] : 0;
            if ($expectedVersion !== $currentVersion) {
                $pdo->rollBack();
                json_response(['error' => 'A newer server copy exists.', 'currentVersion' => $currentVersion], 409);
            }
            $nextVersion = $currentVersion + 1;
            $updatedAt = utc_now();
            if ($existing) {
                $update = $pdo->prepare('UPDATE workspaces SET state_json=?,version=?,updated_at=? WHERE user_id=?');
                $update->execute([$stateJson, $nextVersion, $updatedAt, (int) $auth['user']['id']]);
            } else {
                $insert = $pdo->prepare('INSERT INTO workspaces(user_id,state_json,version,updated_at) VALUES(?,?,?,?)');
                $insert->execute([(int) $auth['user']['id'], $stateJson, $nextVersion, $updatedAt]);
            }
            $pdo->commit();
            json_response(['ok' => true, 'version' => $nextVersion, 'updatedAt' => db_to_iso($updatedAt)]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    if ($route === 'visits' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        if ($auth['user']['role'] === 'presenter') {
            throw new HttpError(403, 'Presenter accounts do not have access to saved client records.');
        }
        $limit = min(200, max(1, (int) ($_GET['limit'] ?? 100)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $search = trim((string) ($_GET['search'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? ''));
        $conditions = ['v.deleted_at IS NULL'];
        $params = [];
        $visibleIds = visible_user_ids($auth);
        $placeholders = implode(',', array_fill(0, count($visibleIds), '?'));
        $conditions[] = 'v.owner_user_id IN (' . $placeholders . ')';
        array_push($params, ...$visibleIds);
        if ($search !== '') {
            $conditions[] = '(v.title LIKE ? OR v.company_name LIKE ? OR v.representative LIKE ?)';
            $term = '%' . $search . '%';
            array_push($params, $term, $term, $term);
        }
        if (in_array($status, ['draft', 'follow_up', 'proposal', 'won', 'lost', 'archived'], true)) {
            $conditions[] = 'v.status=?';
            $params[] = $status;
        }
        $sql = 'SELECT v.id,v.owner_user_id,v.title,v.company_name,v.representative,v.visit_date,v.status,v.php_total,v.usd_total,v.version,v.created_at,v.updated_at,u.display_name AS owner_name,u.username AS owner_username FROM visit_records v LEFT JOIN users u ON u.id=v.owner_user_id WHERE ' . implode(' AND ', $conditions) . ' ORDER BY v.updated_at DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $records = [];
        foreach ($stmt->fetchAll() as $row) {
            $records[] = [
                'id' => (int) $row['id'],
                'ownerUserId' => $row['owner_user_id'] === null ? null : (int) $row['owner_user_id'],
                'ownerName' => $row['owner_name'] !== null ? (string) $row['owner_name'] : 'Deleted account',
                'ownerUsername' => $row['owner_username'] !== null ? (string) $row['owner_username'] : '',
                'title' => (string) $row['title'],
                'companyName' => (string) $row['company_name'],
                'representative' => (string) $row['representative'],
                'visitDate' => $row['visit_date'],
                'status' => (string) $row['status'],
                'phpTotal' => (float) $row['php_total'],
                'usdTotal' => (float) $row['usd_total'],
                'version' => (int) $row['version'],
                'createdAt' => db_to_iso((string) $row['created_at']),
                'updatedAt' => db_to_iso((string) $row['updated_at']),
            ];
        }
        json_response(['records' => $records]);
    }

    if ($route === 'visits' && $method === 'POST') {
        $auth = require_auth();
        require_password_ready($auth);
        require_csrf($auth);
        if (!sales_edit_role((string) $auth['user']['role'])) {
            throw new HttpError(403, 'Presenter accounts cannot save client records.');
        }
        $body = json_body();
        $state = $body['state'] ?? null;
        if (!is_array($state)) {
            $stmt = db()->prepare('SELECT state_json FROM workspaces WHERE user_id=? LIMIT 1');
            $stmt->execute([(int) $auth['user']['id']]);
            $row = $stmt->fetch();
            $state = $row ? json_decode((string) $row['state_json'], true) : null;
        }
        if (!is_array($state) || array_is_list($state)) {
            throw new HttpError(400, 'No valid workspace data is available to save.');
        }
        $stateJson = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($stateJson) > 2000000) {
            throw new HttpError(413, 'Visit record is too large.');
        }
        [$company, $representative, $visitDate] = extract_visit_metadata($state);
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            $title = $company !== '' ? $company . ' Client Visit' : 'Untitled Client Visit';
        }
        if (mb_strlen($title) > 190) {
            throw new HttpError(400, 'Visit title is too long.');
        }
        $status = (string) ($body['status'] ?? 'draft');
        if (!in_array($status, ['draft', 'follow_up', 'proposal', 'won', 'lost', 'archived'], true)) {
            $status = 'draft';
        }
        [$statePhpTotal, $stateUsdTotal] = extract_billing_totals($state);
        $phpTotal = array_key_exists('phpTotal', $body) ? max(0, (float) $body['phpTotal']) : $statePhpTotal;
        $usdTotal = array_key_exists('usdTotal', $body) ? max(0, (float) $body['usdTotal']) : $stateUsdTotal;
        $ownerUserId = (int) $auth['user']['id'];
        if ($auth['user']['role'] === 'admin' && isset($body['ownerUserId'])) {
            $ownerUserId = max(1, (int) $body['ownerUserId']);
            $check = db()->prepare("SELECT id FROM users WHERE id=? AND active=1 AND role IN ('admin','executive','sales_manager','team_leader','ae')");
            $check->execute([$ownerUserId]);
            if (!$check->fetch()) {
                throw new HttpError(400, 'The selected record owner is not an active sales user.');
            }
        }
        $now = utc_now();
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare('INSERT INTO visit_records(owner_user_id,title,company_name,representative,visit_date,status,state_json,php_total,usd_total,version,created_by_user_id,updated_by_user_id,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,1,?,?,?,?)');
            $insert->execute([$ownerUserId, $title, $company, $representative, $visitDate, $status, $stateJson, $phpTotal, $usdTotal, (int) $auth['user']['id'], (int) $auth['user']['id'], $now, $now]);
            $id = (int) $pdo->lastInsertId();
            $version = $pdo->prepare('INSERT INTO visit_record_versions(visit_record_id,version,state_json,title,status,changed_by_user_id,changed_at) VALUES(?,1,?,?,?,?,?)');
            $version->execute([$id, $stateJson, $title, $status, (int) $auth['user']['id'], $now]);
            $pdo->commit();
            audit('visit_created', $auth, null, $id, $title);
            json_response(['ok' => true, 'id' => $id, 'version' => 1, 'updatedAt' => db_to_iso($now)], 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    if (preg_match('#^visits/(\d+)$#', $route, $match) === 1) {
        $visitId = (int) $match[1];
        if ($method === 'GET') {
            $auth = require_auth();
            require_password_ready($auth);
            if ($auth['user']['role'] === 'presenter') {
                throw new HttpError(403, 'Presenter accounts do not have access to saved client records.');
            }
            $visit = visit_accessible($auth, $visitId);
            $state = json_decode((string) $visit['state_json'], true);
            json_response(['record' => [
                'id' => (int) $visit['id'],
                'ownerUserId' => $visit['owner_user_id'] === null ? null : (int) $visit['owner_user_id'],
                'title' => (string) $visit['title'],
                'companyName' => (string) $visit['company_name'],
                'representative' => (string) $visit['representative'],
                'visitDate' => $visit['visit_date'],
                'status' => (string) $visit['status'],
                'phpTotal' => (float) $visit['php_total'],
                'usdTotal' => (float) $visit['usd_total'],
                'version' => (int) $visit['version'],
                'state' => is_array($state) ? $state : null,
                'createdAt' => db_to_iso((string) $visit['created_at']),
                'updatedAt' => db_to_iso((string) $visit['updated_at']),
            ]]);
        }
        if ($method === 'PATCH') {
            $auth = require_auth();
            require_password_ready($auth);
            require_csrf($auth);
            $visit = visit_accessible($auth, $visitId, true);
            $body = json_body();
            $expectedVersion = max(1, (int) ($body['version'] ?? 0));
            if ($expectedVersion !== (int) $visit['version']) {
                json_response(['error' => 'A newer copy of this visit record exists.', 'currentVersion' => (int) $visit['version']], 409);
            }
            if (!empty($body['fromWorkspace'])) {
                $workspaceStmt = db()->prepare('SELECT state_json FROM workspaces WHERE user_id=? LIMIT 1');
                $workspaceStmt->execute([(int) $auth['user']['id']]);
                $workspaceRow = $workspaceStmt->fetch();
                $state = $workspaceRow ? json_decode((string) $workspaceRow['state_json'], true) : null;
            } else {
                $state = $body['state'] ?? json_decode((string) $visit['state_json'], true);
            }
            if (!is_array($state) || array_is_list($state)) {
                throw new HttpError(400, 'Invalid visit record state.');
            }
            $stateJson = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            [$company, $representative, $visitDate] = extract_visit_metadata($state);
            $title = trim((string) ($body['title'] ?? $visit['title']));
            $status = (string) ($body['status'] ?? $visit['status']);
            if (!in_array($status, ['draft', 'follow_up', 'proposal', 'won', 'lost', 'archived'], true)) {
                throw new HttpError(400, 'Invalid visit status.');
            }
            [$statePhpTotal, $stateUsdTotal] = extract_billing_totals($state);
            $phpTotal = array_key_exists('phpTotal', $body) ? max(0, (float) $body['phpTotal']) : $statePhpTotal;
            $usdTotal = array_key_exists('usdTotal', $body) ? max(0, (float) $body['usdTotal']) : $stateUsdTotal;
            $nextVersion = (int) $visit['version'] + 1;
            $now = utc_now();
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $update = $pdo->prepare('UPDATE visit_records SET title=?,company_name=?,representative=?,visit_date=?,status=?,state_json=?,php_total=?,usd_total=?,version=?,updated_by_user_id=?,updated_at=? WHERE id=? AND version=?');
                $update->execute([$title, $company, $representative, $visitDate, $status, $stateJson, $phpTotal, $usdTotal, $nextVersion, (int) $auth['user']['id'], $now, $visitId, (int) $visit['version']]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    json_response(['error' => 'A newer copy of this visit record exists.'], 409);
                }
                $version = $pdo->prepare('INSERT INTO visit_record_versions(visit_record_id,version,state_json,title,status,changed_by_user_id,changed_at) VALUES(?,?,?,?,?,?,?)');
                $version->execute([$visitId, $nextVersion, $stateJson, $title, $status, (int) $auth['user']['id'], $now]);
                $pdo->commit();
                audit('visit_updated', $auth, null, $visitId, $title . '; status=' . $status);
                json_response(['ok' => true, 'version' => $nextVersion, 'updatedAt' => db_to_iso($now)]);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }
        if ($method === 'DELETE') {
            $auth = require_auth();
            require_password_ready($auth);
            require_csrf($auth);
            $visit = visit_accessible($auth, $visitId, true);
            $stmt = db()->prepare('UPDATE visit_records SET deleted_at=?,updated_by_user_id=?,updated_at=? WHERE id=?');
            $stmt->execute([utc_now(), (int) $auth['user']['id'], utc_now(), $visitId]);
            audit('visit_deleted', $auth, null, $visitId, (string) $visit['title']);
            json_response(['ok' => true]);
        }
    }

    if (preg_match('#^visits/(\d+)/open$#', $route, $match) === 1 && $method === 'POST') {
        $auth = require_auth();
        require_password_ready($auth);
        require_csrf($auth);
        if (!sales_edit_role((string) $auth['user']['role'])) {
            throw new HttpError(403, 'Presenter accounts cannot open saved records into a workspace.');
        }
        $visitId = (int) $match[1];
        $visit = visit_accessible($auth, $visitId);
        $state = json_decode((string) $visit['state_json'], true);
        if (!is_array($state)) {
            throw new HttpError(500, 'The saved record contains invalid data.');
        }
        $stateJson = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $select = $pdo->prepare('SELECT version FROM workspaces WHERE user_id=? FOR UPDATE');
            $select->execute([(int) $auth['user']['id']]);
            $existing = $select->fetch();
            $nextVersion = ($existing ? (int) $existing['version'] : 0) + 1;
            $now = utc_now();
            if ($existing) {
                $update = $pdo->prepare('UPDATE workspaces SET state_json=?,version=?,updated_at=? WHERE user_id=?');
                $update->execute([$stateJson, $nextVersion, $now, (int) $auth['user']['id']]);
            } else {
                $insert = $pdo->prepare('INSERT INTO workspaces(user_id,state_json,version,updated_at) VALUES(?,?,?,?)');
                $insert->execute([(int) $auth['user']['id'], $stateJson, $nextVersion, $now]);
            }
            $pdo->commit();
            audit('visit_opened', $auth, null, $visitId, (string) $visit['title']);
            json_response(['ok' => true, 'redirect' => '/app']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    proposal_api_route($route, $method);

    if ($route === 'admin/users' && $method === 'GET') {
        $auth = require_auth('admin');
        require_password_ready($auth);
        $rows = db()->query('SELECT * FROM users ORDER BY active DESC,role,display_name')->fetchAll();
        json_response(['users' => array_map('user_public', $rows)]);
    }

    if ($route === 'admin/users' && $method === 'POST') {
        $auth = require_auth('admin');
        require_password_ready($auth);
        require_csrf($auth);
        $body = json_body();
        $username = normalize_username($body['username'] ?? '');
        $displayName = trim((string) ($body['displayName'] ?? ''));
        $email = trim((string) ($body['email'] ?? ''));
        $role = in_array($body['role'] ?? '', ['admin', 'executive', 'sales_manager', 'team_leader', 'ae', 'presenter'], true) ? (string) $body['role'] : 'ae';
        $expiresAt = iso_to_db(isset($body['expiresAt']) ? (string) $body['expiresAt'] : null);
        if (!valid_username($username)) {
            throw new HttpError(400, 'Username must be 3 to 40 characters and use letters, numbers, periods, underscores, or hyphens.');
        }
        if (mb_strlen($displayName) < 2 || mb_strlen($displayName) > 100) {
            throw new HttpError(400, 'Display name must be 2 to 100 characters.');
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new HttpError(400, 'Enter a valid email address.');
        }
        $check = db()->prepare('SELECT id FROM users WHERE username=? LIMIT 1');
        $check->execute([$username]);
        if ($check->fetch()) {
            throw new HttpError(409, 'Username already exists.');
        }
        $temporaryPassword = (string) ($body['temporaryPassword'] ?? '');
        if ($temporaryPassword === '') {
            $temporaryPassword = random_password();
        }
        $issue = password_issue($temporaryPassword);
        if ($issue !== '') {
            throw new HttpError(400, $issue);
        }
        $now = utc_now();
        $stmt = db()->prepare('INSERT INTO users(username,display_name,email,role,password_hash,active,must_change_password,expires_at,created_at,updated_at,created_by) VALUES(?,?,?,?,?,1,1,?,?,?,?)');
        $stmt->execute([$username, $displayName, $email, $role, secure_password_hash($temporaryPassword), $expiresAt, $now, $now, (int) $auth['user']['id']]);
        $id = (int) db()->lastInsertId();
        $select = db()->prepare('SELECT * FROM users WHERE id=?');
        $select->execute([$id]);
        $created = $select->fetch();
        audit('user_created', $auth, $id, null, $username . ' (' . $role . ')');
        json_response(['user' => user_public($created), 'temporaryPassword' => $temporaryPassword], 201);
    }

    if (preg_match('#^admin/users/(\d+)$#', $route, $match) === 1) {
        $id = (int) $match[1];
        if ($method === 'PATCH') {
            $auth = require_auth('admin');
            require_password_ready($auth);
            require_csrf($auth);
            $select = db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
            $select->execute([$id]);
            $row = $select->fetch();
            if (!$row) {
                throw new HttpError(404, 'User not found.');
            }
            $body = json_body();
            $displayName = array_key_exists('displayName', $body) ? trim((string) $body['displayName']) : (string) $row['display_name'];
            $email = array_key_exists('email', $body) ? trim((string) $body['email']) : (string) $row['email'];
            $role = array_key_exists('role', $body) ? (string) $body['role'] : (string) $row['role'];
            $active = array_key_exists('active', $body) ? (bool) $body['active'] : (bool) $row['active'];
            $expiresAt = array_key_exists('expiresAt', $body) ? iso_to_db($body['expiresAt'] === null ? null : (string) $body['expiresAt']) : $row['expires_at'];
            if (mb_strlen($displayName) < 2 || mb_strlen($displayName) > 100) {
                throw new HttpError(400, 'Display name must be 2 to 100 characters.');
            }
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new HttpError(400, 'Enter a valid email address.');
            }
            if (!in_array($role, ['admin', 'executive', 'sales_manager', 'team_leader', 'ae', 'presenter'], true)) {
                throw new HttpError(400, 'Invalid role.');
            }
            if ($id === (int) $auth['user']['id'] && (!$active || $role !== 'admin')) {
                throw new HttpError(400, 'You cannot deactivate or remove administrator access from your current account.');
            }
            if ($row['role'] === 'admin' && (bool) $row['active'] && (!$active || $role !== 'admin') && count_active_admins($id) < 1) {
                throw new HttpError(400, 'At least one active administrator must remain.');
            }
            $update = db()->prepare('UPDATE users SET display_name=?,email=?,role=?,active=?,expires_at=?,updated_at=? WHERE id=?');
            $update->execute([$displayName, $email, $role, $active ? 1 : 0, $expiresAt, utc_now(), $id]);
            if (!$active) {
                invalidate_user_sessions($id);
            }
            $select->execute([$id]);
            $updated = $select->fetch();
            audit('user_updated', $auth, $id, null, 'role=' . $role . '; active=' . ($active ? 'true' : 'false') . '; expires=' . ($expiresAt ?: 'none'));
            json_response(['user' => user_public($updated)]);
        }
        if ($method === 'DELETE') {
            $auth = require_auth('admin');
            require_password_ready($auth);
            require_csrf($auth);
            if ($id === (int) $auth['user']['id']) {
                throw new HttpError(400, 'You cannot delete your current account.');
            }
            $select = db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
            $select->execute([$id]);
            $row = $select->fetch();
            if (!$row) {
                throw new HttpError(404, 'User not found.');
            }
            if ($row['role'] === 'admin' && (bool) $row['active'] && count_active_admins($id) < 1) {
                throw new HttpError(400, 'At least one active administrator must remain.');
            }
            $username = (string) $row['username'];
            $delete = db()->prepare('DELETE FROM users WHERE id=?');
            $delete->execute([$id]);
            audit('user_deleted', $auth, null, null, $username);
            json_response(['ok' => true]);
        }
    }

    if (preg_match('#^admin/users/(\d+)/reset-password$#', $route, $match) === 1 && $method === 'POST') {
        $auth = require_auth('admin');
        require_password_ready($auth);
        require_csrf($auth);
        $id = (int) $match[1];
        $select = db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
        $select->execute([$id]);
        $row = $select->fetch();
        if (!$row) {
            throw new HttpError(404, 'User not found.');
        }
        $body = json_body();
        $temporaryPassword = (string) ($body['temporaryPassword'] ?? '');
        if ($temporaryPassword === '') {
            $temporaryPassword = random_password();
        }
        $issue = password_issue($temporaryPassword);
        if ($issue !== '') {
            throw new HttpError(400, $issue);
        }
        $update = db()->prepare('UPDATE users SET password_hash=?,must_change_password=1,failed_attempts=0,locked_until=NULL,updated_at=? WHERE id=?');
        $update->execute([secure_password_hash($temporaryPassword), utc_now(), $id]);
        invalidate_user_sessions($id);
        audit('password_reset', $auth, $id, null, (string) $row['username']);
        json_response(['ok' => true, 'temporaryPassword' => $temporaryPassword]);
    }

    if ($route === 'admin/audit' && $method === 'GET') {
        $auth = require_auth('admin');
        require_password_ready($auth);
        $limit = min(500, max(1, (int) ($_GET['limit'] ?? 150)));
        $rows = db()->query('SELECT id,user_id,username,action,target_user_id,target_visit_id,details,ip_address,user_agent,created_at FROM audit_logs ORDER BY id DESC LIMIT ' . $limit)->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['user_id'] = $row['user_id'] === null ? null : (int) $row['user_id'];
            $row['target_user_id'] = $row['target_user_id'] === null ? null : (int) $row['target_user_id'];
            $row['target_visit_id'] = $row['target_visit_id'] === null ? null : (int) $row['target_visit_id'];
            $row['created_at'] = db_to_iso((string) $row['created_at']);
        }
        unset($row);
        json_response(['logs' => $rows]);
    }

    throw new HttpError(404, 'API endpoint not found.');
}
