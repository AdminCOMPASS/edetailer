<?php
declare(strict_types=1);

function role_rank(string $role): int
{
    return match ($role) {
        'admin' => 60,
        'executive' => 50,
        'sales_manager' => 40,
        'team_leader' => 30,
        'ae' => 20,
        'presenter' => 10,
        default => 0,
    };
}

function role_label(string $role): string
{
    return match ($role) {
        'admin' => 'System Administrator',
        'executive' => 'General Manager / Executive Management',
        'sales_manager' => 'Sales Manager',
        'team_leader' => 'Team Leader',
        'ae' => 'Account Executive',
        'presenter' => 'Presenter, read-only',
        default => ucfirst(str_replace('_', ' ', $role)),
    };
}

function management_role(string $role): bool
{
    return in_array($role, ['admin', 'executive', 'sales_manager', 'team_leader'], true);
}

function sales_edit_role(string $role): bool
{
    return in_array($role, ['admin', 'executive', 'sales_manager', 'team_leader', 'ae'], true);
}

function team_ids_for_user(array $auth, bool $managedOnly = false): array
{
    $role = (string) $auth['user']['role'];
    $userId = (int) $auth['user']['id'];
    if (in_array($role, ['admin', 'executive'], true)) {
        $rows = db()->query('SELECT id FROM sales_teams WHERE active=1 ORDER BY id')->fetchAll();
        return array_map(static fn(array $row): int => (int) $row['id'], $rows);
    }
    if ($role === 'sales_manager') {
        $stmt = db()->prepare('SELECT id FROM sales_teams WHERE active=1 AND sales_manager_user_id=? ORDER BY id');
        $stmt->execute([$userId]);
        return array_map(static fn(array $row): int => (int) $row['id'], $stmt->fetchAll());
    }
    if ($role === 'team_leader') {
        $stmt = db()->prepare('SELECT id FROM sales_teams WHERE active=1 AND team_leader_user_id=? ORDER BY id');
        $stmt->execute([$userId]);
        return array_map(static fn(array $row): int => (int) $row['id'], $stmt->fetchAll());
    }
    if ($managedOnly) {
        return [];
    }
    $stmt = db()->prepare('SELECT team_id AS id FROM user_team_memberships WHERE active=1 AND user_id=? ORDER BY team_id');
    $stmt->execute([$userId]);
    return array_map(static fn(array $row): int => (int) $row['id'], $stmt->fetchAll());
}

function visible_user_ids(array $auth): array
{
    $role = (string) $auth['user']['role'];
    $userId = (int) $auth['user']['id'];
    if (in_array($role, ['admin', 'executive'], true)) {
        $rows = db()->query("SELECT id FROM users WHERE active=1 AND role IN ('executive','sales_manager','team_leader','ae') ORDER BY id")->fetchAll();
        $ids = array_map(static fn(array $row): int => (int) $row['id'], $rows);
        if (!in_array($userId, $ids, true)) {
            $ids[] = $userId;
        }
        return array_values(array_unique($ids));
    }
    $teamIds = team_ids_for_user($auth, true);
    if (!$teamIds) {
        return [$userId];
    }
    $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
    $sql = "SELECT DISTINCT user_id AS id FROM user_team_memberships WHERE active=1 AND team_id IN ($placeholders)";
    $stmt = db()->prepare($sql);
    $stmt->execute($teamIds);
    $ids = array_map(static fn(array $row): int => (int) $row['id'], $stmt->fetchAll());
    if ($role === 'team_leader') {
        $teamSql = "SELECT team_leader_user_id AS id FROM sales_teams WHERE active=1 AND id IN ($placeholders)";
        $stmt = db()->prepare($teamSql);
        $stmt->execute($teamIds);
    } else {
        $teamSql = "SELECT team_leader_user_id AS id FROM sales_teams WHERE active=1 AND id IN ($placeholders)
                    UNION SELECT sales_manager_user_id AS id FROM sales_teams WHERE active=1 AND id IN ($placeholders)";
        $stmt = db()->prepare($teamSql);
        $stmt->execute(array_merge($teamIds, $teamIds));
    }
    foreach ($stmt->fetchAll() as $row) {
        if ($row['id'] !== null) {
            $ids[] = (int) $row['id'];
        }
    }
    $ids[] = $userId;
    return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
}

function scope_label_for_auth(array $auth): string
{
    return match ((string) $auth['user']['role']) {
        'admin' => 'System-wide access',
        'executive' => 'Department-wide performance access',
        'sales_manager' => 'Own accounts and managed sales teams',
        'team_leader' => 'Own accounts and assigned team performance',
        'ae' => 'Own accounts and personal performance',
        'presenter' => 'Presentation access only',
        default => 'Assigned access',
    };
}

function can_view_user(array $auth, int $targetUserId): bool
{
    return in_array($targetUserId, visible_user_ids($auth), true);
}

function can_manage_user(array $auth, int $targetUserId): bool
{
    $role = (string) $auth['user']['role'];
    $self = (int) $auth['user']['id'] === $targetUserId;
    if ($role === 'admin') {
        return true;
    }
    if ($self) {
        return true;
    }
    $stmt = db()->prepare('SELECT role FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$targetUserId]);
    $targetRole = (string) ($stmt->fetchColumn() ?: '');
    return match ($role) {
        'executive' => !in_array($targetRole, ['admin', 'executive'], true),
        'sales_manager' => in_array($targetRole, ['team_leader', 'ae', 'presenter'], true),
        'team_leader' => can_view_user($auth, $targetUserId) && in_array($targetRole, ['ae', 'presenter'], true),
        default => false,
    };
}

function can_assign_quota(array $auth, int $targetUserId): bool
{
    if ((int) $auth['user']['id'] === $targetUserId) {
        return sales_edit_role((string) $auth['user']['role']);
    }
    return management_role((string) $auth['user']['role']) && can_view_user($auth, $targetUserId) && can_manage_user($auth, $targetUserId);
}

function hierarchy_candidate_users(array $auth): array
{
    $role = (string) $auth['user']['role'];
    if (in_array($role, ['admin','executive','sales_manager'], true)) {
        $allowed = $role === 'sales_manager' ? "('team_leader','ae','presenter')" : "('executive','sales_manager','team_leader','ae','presenter')";
        return db()->query("SELECT id,username,display_name,email,role,active FROM users WHERE active=1 AND role IN $allowed ORDER BY display_name")->fetchAll();
    }
    return performance_users($auth);
}

function can_manage_team(array $auth, int $teamId = 0): bool
{
    $role = (string) $auth['user']['role'];
    if (in_array($role, ['admin', 'executive'], true)) {
        return true;
    }
    if ($teamId < 1) {
        return $role === 'sales_manager';
    }
    return in_array($teamId, team_ids_for_user($auth, true), true) && in_array($role, ['sales_manager', 'team_leader'], true);
}

function hierarchy_user_public(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'displayName' => (string) $row['display_name'],
        'email' => (string) ($row['email'] ?? ''),
        'role' => (string) $row['role'],
        'roleLabel' => role_label((string) $row['role']),
        'active' => (bool) $row['active'],
    ];
}
