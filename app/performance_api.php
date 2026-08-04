<?php
declare(strict_types=1);

require_once __DIR__ . '/hierarchy.php';

const COMPASS_QUOTA_UNITS = ['Maritime','Offshore','PeopleSkills','Technical Skills','Safety Institute','IMP','Overall COMPASS'];
const COMPASS_CURRENCIES = ['PHP','USD'];

function valid_year(mixed $value): int
{
    $year = (int) $value;
    $current = (int) gmdate('Y');
    if ($year < 2020 || $year > $current + 15) {
        throw new HttpError(400, 'Invalid reporting year.');
    }
    return $year;
}

function quota_public(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'userId' => (int) $row['user_id'],
        'quotaCategory' => (string) ($row['quota_category'] ?? 'sales'),
        'year' => (int) $row['quota_year'],
        'periodType' => (string) $row['period_type'],
        'periodKey' => (string) $row['period_key'],
        'businessUnit' => (string) $row['business_unit'],
        'currency' => (string) $row['currency'],
        'amount' => (float) $row['amount'],
        'notes' => (string) ($row['notes'] ?? ''),
        'assignedByUserId' => $row['assigned_by_user_id'] === null ? null : (int) $row['assigned_by_user_id'],
        'updatedAt' => db_to_iso($row['updated_at'] ?? null),
    ];
}

function workspace_state_for_user(int $userId): array
{
    $stmt = db()->prepare('SELECT state_json FROM workspaces WHERE user_id=? LIMIT 1');
    $stmt->execute([$userId]);
    $json = $stmt->fetchColumn();
    if (!is_string($json) || $json === '') {
        return [];
    }
    $state = json_decode($json, true);
    return is_array($state) ? $state : [];
}

function sales_tools_from_state(array $state): array
{
    $tools = isset($state['salesTools']) && is_array($state['salesTools']) ? $state['salesTools'] : [];
    foreach (['closedSales','opportunities','activities','collections','receivables','accounts'] as $key) {
        if (!isset($tools[$key]) || !is_array($tools[$key])) {
            $tools[$key] = [];
        }
    }
    $tools['settings'] = isset($tools['settings']) && is_array($tools['settings']) ? $tools['settings'] : [];
    return $tools;
}

function money_value(mixed $value): float
{
    $number = is_numeric($value) ? (float) $value : 0.0;
    return max(0.0, $number);
}

function date_in_year(mixed $value, int $year): bool
{
    return is_string($value) && str_starts_with($value, sprintf('%04d-', $year));
}

function date_in_month(mixed $value, int $year, int $month): bool
{
    return is_string($value) && str_starts_with($value, sprintf('%04d-%02d-', $year, $month));
}

function quota_rows_for_users(array $userIds, int $year): array
{
    if (!$userIds) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($userIds), '?'));
    $stmt = db()->prepare("SELECT q.*,u.display_name,u.username FROM sales_quotas q JOIN users u ON u.id=q.user_id WHERE q.user_id IN ($ph) AND q.quota_year=? ORDER BY u.display_name,q.quota_category,q.period_type,q.period_key,q.business_unit,q.currency");
    $stmt->execute(array_merge($userIds, [$year]));
    return $stmt->fetchAll();
}

function quota_amount(array $quotaRows, int $userId, string $category, string $periodType, string $periodKey, string $unit, string $currency): float
{
    foreach ($quotaRows as $row) {
        if ((int) $row['user_id'] === $userId && (string) ($row['quota_category'] ?? 'sales') === $category && (string) $row['period_type'] === $periodType && (string) $row['period_key'] === $periodKey && (string) $row['business_unit'] === $unit && (string) $row['currency'] === $currency) {
            return (float) $row['amount'];
        }
    }
    return 0.0;
}

function record_currency(array $row): string
{
    return in_array((string) ($row['currency'] ?? ''), COMPASS_CURRENCIES, true) ? (string) $row['currency'] : 'PHP';
}

function record_unit(array $row): string
{
    $unit = (string) ($row['bu'] ?? $row['businessUnit'] ?? 'Overall COMPASS');
    return in_array($unit, COMPASS_QUOTA_UNITS, true) ? $unit : 'Overall COMPASS';
}

function performance_metrics_for_user(array $user, array $state, array $quotaRows, int $year, string $currency): array
{
    $userId = (int) $user['id'];
    $tools = sales_tools_from_state($state);
    $yearKey = (string) $year;
    $sales = 0.0;
    $collections = 0.0;
    $weighted = 0.0;
    $openPipeline = 0.0;
    $won = 0;
    $lost = 0;
    $completed = 0;
    $planned = 0;
    $outstanding = 0.0;
    $overdue = 0.0;
    $today = gmdate('Y-m-d');
    $monthly = array_fill(1, 12, ['sales' => 0.0, 'collections' => 0.0, 'salesQuota' => 0.0, 'collectionQuota' => 0.0]);
    $byUnit = [];
    foreach (COMPASS_QUOTA_UNITS as $unit) {
        $byUnit[$unit] = ['actual' => 0.0, 'quota' => quota_amount($quotaRows, $userId, 'sales', 'year', $yearKey, $unit, $currency)];
    }
    foreach ($tools['closedSales'] as $row) {
        if (!is_array($row) || record_currency($row) !== $currency || !date_in_year($row['date'] ?? '', $year)) {
            continue;
        }
        $amount = money_value($row['amount'] ?? 0);
        $sales += $amount;
        $month = (int) substr((string) $row['date'], 5, 2);
        if ($month >= 1 && $month <= 12) {
            $monthly[$month]['sales'] += $amount;
        }
        $unit = record_unit($row);
        if (isset($byUnit[$unit])) {
            $byUnit[$unit]['actual'] += $amount;
        }
        $byUnit['Overall COMPASS']['actual'] += $unit === 'Overall COMPASS' ? $amount : 0.0;
    }
    $byUnit['Overall COMPASS']['actual'] = $sales;
    foreach ($tools['collections'] as $row) {
        if (!is_array($row) || record_currency($row) !== $currency || !date_in_year($row['date'] ?? '', $year)) {
            continue;
        }
        $amount = money_value($row['amount'] ?? 0);
        $collections += $amount;
        $month = (int) substr((string) $row['date'], 5, 2);
        if ($month >= 1 && $month <= 12) {
            $monthly[$month]['collections'] += $amount;
        }
    }
    foreach ($tools['opportunities'] as $row) {
        if (!is_array($row) || record_currency($row) !== $currency) {
            continue;
        }
        $stage = (string) ($row['stage'] ?? 'registered');
        $closeDate = (string) ($row['expectedClose'] ?? $row['updatedAt'] ?? '');
        if (!date_in_year($closeDate, $year)) {
            continue;
        }
        if ($stage === 'won') {
            $won++;
        } elseif ($stage === 'lost') {
            $lost++;
        } else {
            $amount = money_value($row['amount'] ?? 0);
            $probability = min(100.0, max(0.0, (float) ($row['probability'] ?? 0)));
            $openPipeline += $amount;
            $weighted += $amount * ($probability / 100.0);
        }
    }
    foreach ($tools['activities'] as $row) {
        if (!is_array($row) || !date_in_year($row['date'] ?? '', $year) || (string) ($row['status'] ?? '') === 'Cancelled') {
            continue;
        }
        $planned++;
        if ((string) ($row['status'] ?? '') === 'Completed') {
            $completed++;
        }
    }
    foreach ($tools['receivables'] as $row) {
        if (!is_array($row) || record_currency($row) !== $currency || (string) ($row['status'] ?? '') === 'Paid') {
            continue;
        }
        $amount = money_value($row['outstanding'] ?? 0);
        $outstanding += $amount;
        $due = (string) ($row['dueDate'] ?? '');
        if ($due !== '' && $due < $today) {
            $overdue += $amount;
        }
    }
    for ($month = 1; $month <= 12; $month++) {
        $periodKey = sprintf('%04d-%02d', $year, $month);
        $monthly[$month]['salesQuota'] = quota_amount($quotaRows, $userId, 'sales', 'month', $periodKey, 'Overall COMPASS', $currency);
        $monthly[$month]['collectionQuota'] = quota_amount($quotaRows, $userId, 'collection', 'month', $periodKey, 'Overall COMPASS', $currency);
    }
    $salesQuota = quota_amount($quotaRows, $userId, 'sales', 'year', $yearKey, 'Overall COMPASS', $currency);
    $collectionQuota = quota_amount($quotaRows, $userId, 'collection', 'year', $yearKey, 'Overall COMPASS', $currency);
    return [
        'user' => hierarchy_user_public($user),
        'year' => $year,
        'currency' => $currency,
        'sales' => $sales,
        'salesQuota' => $salesQuota,
        'salesAttainment' => $salesQuota > 0 ? round($sales / $salesQuota * 100, 1) : 0,
        'collections' => $collections,
        'collectionQuota' => $collectionQuota,
        'collectionAttainment' => $collectionQuota > 0 ? round($collections / $collectionQuota * 100, 1) : 0,
        'openPipeline' => $openPipeline,
        'weightedForecast' => $weighted,
        'won' => $won,
        'lost' => $lost,
        'winRate' => ($won + $lost) > 0 ? round($won / ($won + $lost) * 100, 1) : 0,
        'activitiesCompleted' => $completed,
        'activitiesPlanned' => $planned,
        'activityCompletion' => $planned > 0 ? round($completed / $planned * 100, 1) : 0,
        'outstandingAR' => $outstanding,
        'overdueAR' => $overdue,
        'accountCount' => count($tools['accounts']),
        'monthly' => array_values($monthly),
        'byUnit' => $byUnit,
    ];
}

function performance_users(array $auth): array
{
    $ids = visible_user_ids($auth);
    if (!$ids) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT id,username,display_name,email,role,active FROM users WHERE id IN ($ph) ORDER BY FIELD(role,'executive','sales_manager','team_leader','ae','presenter','admin'),display_name");
    $stmt->execute($ids);
    return $stmt->fetchAll();
}

function performance_api_route(string $route, string $method): bool
{
    $route = trim($route, '/');

    if ($route === 'performance/my-quotas' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        if ($auth['user']['role'] === 'presenter') {
            throw new HttpError(403, 'Presenter accounts do not have quota access.');
        }
        $year = valid_year($_GET['year'] ?? gmdate('Y'));
        $stmt = db()->prepare('SELECT * FROM sales_quotas WHERE user_id=? AND quota_year=? ORDER BY quota_category,period_type,period_key,business_unit,currency');
        $stmt->execute([(int) $auth['user']['id'], $year]);
        json_response(['quotas' => array_map('quota_public', $stmt->fetchAll())]);
    }

    if ($route === 'performance/users' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        if ($auth['user']['role'] === 'presenter') {
            throw new HttpError(403, 'Presenter accounts do not have performance access.');
        }
        json_response(['users' => array_map('hierarchy_user_public', performance_users($auth)), 'scopeLabel' => scope_label_for_auth($auth)]);
    }

    if ($route === 'performance/quotas' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        if ($auth['user']['role'] === 'presenter') {
            throw new HttpError(403, 'Presenter accounts do not have quota access.');
        }
        $year = valid_year($_GET['year'] ?? gmdate('Y'));
        $requested = isset($_GET['userId']) ? (int) $_GET['userId'] : 0;
        $ids = $requested > 0 ? [$requested] : visible_user_ids($auth);
        foreach ($ids as $id) {
            if (!can_view_user($auth, $id)) {
                throw new HttpError(403, 'The requested quota record is outside your assigned scope.');
            }
        }
        $rows = quota_rows_for_users($ids, $year);
        json_response(['quotas' => array_map('quota_public', $rows)]);
    }

    if ($route === 'performance/quotas' && in_array($method, ['POST','PUT'], true)) {
        $auth = require_auth();
        require_password_ready($auth);
        require_csrf($auth);
        $body = json_body();
        $targetUserId = (int) ($body['userId'] ?? $auth['user']['id']);
        if (!can_assign_quota($auth, $targetUserId)) {
            throw new HttpError(403, 'You cannot assign quotas to this user.');
        }
        $year = valid_year($body['year'] ?? gmdate('Y'));
        $category = in_array((string) ($body['quotaCategory'] ?? 'sales'), ['sales','collection'], true) ? (string) ($body['quotaCategory'] ?? 'sales') : 'sales';
        $periodType = (string) ($body['periodType'] ?? 'year');
        if (!in_array($periodType, ['week','month','year'], true)) {
            throw new HttpError(400, 'Invalid quota period.');
        }
        $periodKey = trim((string) ($body['periodKey'] ?? ($periodType === 'year' ? (string) $year : '')));
        $validKey = match ($periodType) {
            'year' => preg_match('/^\d{4}$/', $periodKey) === 1,
            'month' => preg_match('/^\d{4}-\d{2}$/', $periodKey) === 1,
            'week' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodKey) === 1,
        };
        if (!$validKey || (int) substr($periodKey, 0, 4) !== $year) {
            throw new HttpError(400, 'Invalid quota period key.');
        }
        $unit = (string) ($body['businessUnit'] ?? 'Overall COMPASS');
        $currency = (string) ($body['currency'] ?? 'PHP');
        if (!in_array($unit, COMPASS_QUOTA_UNITS, true) || !in_array($currency, COMPASS_CURRENCIES, true)) {
            throw new HttpError(400, 'Invalid business unit or currency.');
        }
        $amount = money_value($body['amount'] ?? 0);
        $notes = substr(trim((string) ($body['notes'] ?? '')), 0, 500);
        $now = utc_now();
        $stmt = db()->prepare('INSERT INTO sales_quotas(user_id,quota_year,quota_category,period_type,period_key,business_unit,currency,amount,assigned_by_user_id,notes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),assigned_by_user_id=VALUES(assigned_by_user_id),notes=VALUES(notes),updated_at=VALUES(updated_at)');
        $stmt->execute([$targetUserId,$year,$category,$periodType,$periodKey,$unit,$currency,$amount,(int) $auth['user']['id'],$notes,$now,$now]);
        audit('quota_assigned', $auth, $targetUserId, null, "$category; $periodType=$periodKey; $unit; $currency $amount");
        $stmt = db()->prepare('SELECT * FROM sales_quotas WHERE user_id=? AND quota_category=? AND period_type=? AND period_key=? AND business_unit=? AND currency=? LIMIT 1');
        $stmt->execute([$targetUserId,$category,$periodType,$periodKey,$unit,$currency]);
        json_response(['ok' => true, 'quota' => quota_public($stmt->fetch())]);
    }

    if ($route === 'performance/summary' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        if ($auth['user']['role'] === 'presenter') {
            throw new HttpError(403, 'Presenter accounts do not have performance access.');
        }
        $year = valid_year($_GET['year'] ?? gmdate('Y'));
        $currency = in_array((string) ($_GET['currency'] ?? 'PHP'), COMPASS_CURRENCIES, true) ? (string) ($_GET['currency'] ?? 'PHP') : 'PHP';
        $requestedUserId = isset($_GET['userId']) ? (int) $_GET['userId'] : 0;
        $users = performance_users($auth);
        if ($requestedUserId > 0) {
            if (!can_view_user($auth, $requestedUserId)) {
                throw new HttpError(403, 'The requested user is outside your assigned scope.');
            }
            $users = array_values(array_filter($users, static fn(array $u): bool => (int) $u['id'] === $requestedUserId));
        }
        $ids = array_map(static fn(array $u): int => (int) $u['id'], $users);
        $quotaRows = quota_rows_for_users($ids, $year);
        $metrics = [];
        foreach ($users as $user) {
            $metrics[] = performance_metrics_for_user($user, workspace_state_for_user((int) $user['id']), $quotaRows, $year, $currency);
        }
        $department = [
            'sales' => array_sum(array_column($metrics, 'sales')),
            'salesQuota' => array_sum(array_column($metrics, 'salesQuota')),
            'collections' => array_sum(array_column($metrics, 'collections')),
            'collectionQuota' => array_sum(array_column($metrics, 'collectionQuota')),
            'openPipeline' => array_sum(array_column($metrics, 'openPipeline')),
            'weightedForecast' => array_sum(array_column($metrics, 'weightedForecast')),
            'outstandingAR' => array_sum(array_column($metrics, 'outstandingAR')),
            'overdueAR' => array_sum(array_column($metrics, 'overdueAR')),
            'activitiesCompleted' => array_sum(array_column($metrics, 'activitiesCompleted')),
            'activitiesPlanned' => array_sum(array_column($metrics, 'activitiesPlanned')),
        ];
        $department['salesAttainment'] = $department['salesQuota'] > 0 ? round($department['sales'] / $department['salesQuota'] * 100, 1) : 0;
        $department['collectionAttainment'] = $department['collectionQuota'] > 0 ? round($department['collections'] / $department['collectionQuota'] * 100, 1) : 0;
        $department['activityCompletion'] = $department['activitiesPlanned'] > 0 ? round($department['activitiesCompleted'] / $department['activitiesPlanned'] * 100, 1) : 0;
        $teamRollups = [];
        $metricMap = [];
        foreach ($metrics as $metric) { $metricMap[(int) $metric['user']['id']] = $metric; }
        foreach (team_ids_for_user($auth, false) as $teamId) {
            $teamStmt = db()->prepare('SELECT id,name,code,team_leader_user_id,sales_manager_user_id FROM sales_teams WHERE id=? AND active=1 LIMIT 1');
            $teamStmt->execute([$teamId]); $team = $teamStmt->fetch(); if (!$team) continue;
            $memberStmt = db()->prepare('SELECT user_id FROM user_team_memberships WHERE team_id=? AND active=1'); $memberStmt->execute([$teamId]);
            $memberIds = array_map(static fn(array $r): int => (int) $r['user_id'], $memberStmt->fetchAll());
            if ($team['team_leader_user_id'] !== null) $memberIds[] = (int) $team['team_leader_user_id'];
            $memberIds = array_values(array_unique($memberIds));
            $tm = array_values(array_filter($metricMap, static fn(array $m): bool => in_array((int) $m['user']['id'], $memberIds, true)));
            $roll = ['id'=>(int)$team['id'],'name'=>(string)$team['name'],'code'=>(string)$team['code'],'memberCount'=>count($tm),'sales'=>0.0,'salesQuota'=>0.0,'collections'=>0.0,'collectionQuota'=>0.0,'weightedForecast'=>0.0,'overdueAR'=>0.0,'activitiesCompleted'=>0,'activitiesPlanned'=>0];
            foreach ($tm as $m) { foreach (['sales','salesQuota','collections','collectionQuota','weightedForecast','overdueAR'] as $k) $roll[$k] += (float) $m[$k]; $roll['activitiesCompleted'] += (int) $m['activitiesCompleted']; $roll['activitiesPlanned'] += (int) $m['activitiesPlanned']; }
            $roll['salesAttainment'] = $roll['salesQuota'] > 0 ? round($roll['sales']/$roll['salesQuota']*100,1) : 0;
            $roll['collectionAttainment'] = $roll['collectionQuota'] > 0 ? round($roll['collections']/$roll['collectionQuota']*100,1) : 0;
            $roll['activityCompletion'] = $roll['activitiesPlanned'] > 0 ? round($roll['activitiesCompleted']/$roll['activitiesPlanned']*100,1) : 0;
            $teamRollups[] = $roll;
        }
        json_response(['year' => $year, 'currency' => $currency, 'scopeLabel' => scope_label_for_auth($auth), 'department' => $department, 'teams' => $teamRollups, 'users' => $metrics]);
    }

    if ($route === 'hierarchy/teams' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        if (!management_role((string) $auth['user']['role'])) {
            throw new HttpError(403, 'Management access is required for team and quota administration.');
        }
        $teamIds = team_ids_for_user($auth, false);
        if (!$teamIds) {
            json_response(['teams' => [], 'users' => array_map('hierarchy_user_public', hierarchy_candidate_users($auth))]);
        }
        $ph = implode(',', array_fill(0, count($teamIds), '?'));
        $stmt = db()->prepare("SELECT t.*,tl.display_name AS leader_name,sm.display_name AS manager_name FROM sales_teams t LEFT JOIN users tl ON tl.id=t.team_leader_user_id LEFT JOIN users sm ON sm.id=t.sales_manager_user_id WHERE t.id IN ($ph) ORDER BY t.name");
        $stmt->execute($teamIds);
        $teams = [];
        foreach ($stmt->fetchAll() as $row) {
            $members = db()->prepare('SELECT u.id,u.username,u.display_name,u.email,u.role,u.active,m.role_in_team FROM user_team_memberships m JOIN users u ON u.id=m.user_id WHERE m.team_id=? AND m.active=1 ORDER BY u.display_name');
            $members->execute([(int) $row['id']]);
            $teams[] = [
                'id' => (int) $row['id'], 'name' => (string) $row['name'], 'code' => (string) $row['code'], 'active' => (bool) $row['active'],
                'teamLeaderUserId' => $row['team_leader_user_id'] === null ? null : (int) $row['team_leader_user_id'],
                'salesManagerUserId' => $row['sales_manager_user_id'] === null ? null : (int) $row['sales_manager_user_id'],
                'teamLeaderName' => (string) ($row['leader_name'] ?? ''), 'salesManagerName' => (string) ($row['manager_name'] ?? ''),
                'members' => array_map(static function (array $member): array { $u = hierarchy_user_public($member); $u['roleInTeam'] = (string) $member['role_in_team']; return $u; }, $members->fetchAll()),
                'canManage' => can_manage_team($auth, (int) $row['id']),
            ];
        }
        json_response(['teams' => $teams, 'users' => array_map('hierarchy_user_public', hierarchy_candidate_users($auth)), 'canCreate' => can_manage_team($auth, 0)]);
    }

    if ($route === 'hierarchy/teams' && $method === 'POST') {
        $auth = require_auth(); require_password_ready($auth); require_csrf($auth);
        if (!can_manage_team($auth, 0)) {
            throw new HttpError(403, 'Only Sales Managers, Executives, or Administrators can create sales teams.');
        }
        $body = json_body();
        $name = trim((string) ($body['name'] ?? ''));
        $code = strtoupper(trim((string) ($body['code'] ?? '')));
        if ($name === '' || preg_match('/^[A-Z0-9_-]{2,40}$/', $code) !== 1) {
            throw new HttpError(400, 'Team name and a valid 2 to 40 character team code are required.');
        }
        $managerId = isset($body['salesManagerUserId']) ? (int) $body['salesManagerUserId'] : ((string) $auth['user']['role'] === 'sales_manager' ? (int) $auth['user']['id'] : null);
        $leaderId = isset($body['teamLeaderUserId']) && (int) $body['teamLeaderUserId'] > 0 ? (int) $body['teamLeaderUserId'] : null;
        $now = utc_now();
        $stmt = db()->prepare('INSERT INTO sales_teams(name,code,active,team_leader_user_id,sales_manager_user_id,created_by_user_id,created_at,updated_at) VALUES(?,?,1,?,?,?,?,?)');
        $stmt->execute([$name,$code,$leaderId,$managerId,(int) $auth['user']['id'],$now,$now]);
        $teamId = (int) db()->lastInsertId();
        audit('sales_team_created', $auth, null, null, "$name; team_id=$teamId");
        json_response(['ok' => true, 'id' => $teamId], 201);
    }

    if (preg_match('#^hierarchy/teams/(\d+)$#', $route, $m) === 1 && $method === 'PATCH') {
        $auth = require_auth(); require_password_ready($auth); require_csrf($auth);
        $teamId = (int) $m[1];
        if (!can_manage_team($auth, $teamId)) {
            throw new HttpError(403, 'You cannot manage this team.');
        }
        $body = json_body();
        $stmt = db()->prepare('SELECT * FROM sales_teams WHERE id=? LIMIT 1'); $stmt->execute([$teamId]); $row = $stmt->fetch();
        if (!$row) throw new HttpError(404, 'Sales team not found.');
        $name = trim((string) ($body['name'] ?? $row['name']));
        $leaderId = array_key_exists('teamLeaderUserId', $body) && (int) $body['teamLeaderUserId'] > 0 ? (int) $body['teamLeaderUserId'] : null;
        $managerId = array_key_exists('salesManagerUserId', $body) && (int) $body['salesManagerUserId'] > 0 ? (int) $body['salesManagerUserId'] : ($row['sales_manager_user_id'] === null ? null : (int) $row['sales_manager_user_id']);
        if ((string) $auth['user']['role'] === 'sales_manager') $managerId = (int) $auth['user']['id'];
        $active = array_key_exists('active', $body) ? (int) (bool) $body['active'] : (int) $row['active'];
        $u = db()->prepare('UPDATE sales_teams SET name=?,team_leader_user_id=?,sales_manager_user_id=?,active=?,updated_at=? WHERE id=?');
        $u->execute([$name,$leaderId,$managerId,$active,utc_now(),$teamId]);
        audit('sales_team_updated', $auth, null, null, "$name; team_id=$teamId");
        json_response(['ok' => true]);
    }

    if ($route === 'hierarchy/memberships' && $method === 'POST') {
        $auth = require_auth(); require_password_ready($auth); require_csrf($auth);
        $body = json_body(); $teamId = (int) ($body['teamId'] ?? 0); $userId = (int) ($body['userId'] ?? 0);
        if ($teamId < 1 || $userId < 1 || !can_manage_team($auth, $teamId) || !can_manage_user($auth, $userId)) {
            throw new HttpError(403, 'You cannot assign this user to the selected team.');
        }
        $roleInTeam = in_array((string) ($body['roleInTeam'] ?? 'member'), ['member','team_leader','sales_manager'], true) ? (string) ($body['roleInTeam'] ?? 'member') : 'member';
        $stmt = db()->prepare('INSERT INTO user_team_memberships(team_id,user_id,role_in_team,active,assigned_by_user_id,assigned_at) VALUES(?,?,?,1,?,?) ON DUPLICATE KEY UPDATE role_in_team=VALUES(role_in_team),active=1,assigned_by_user_id=VALUES(assigned_by_user_id),assigned_at=VALUES(assigned_at)');
        $stmt->execute([$teamId,$userId,$roleInTeam,(int) $auth['user']['id'],utc_now()]);
        audit('team_member_assigned', $auth, $userId, null, "team_id=$teamId; role=$roleInTeam");
        json_response(['ok' => true]);
    }

    if ($route === 'hierarchy/memberships' && $method === 'DELETE') {
        $auth = require_auth(); require_password_ready($auth); require_csrf($auth);
        $body = json_body(); $teamId = (int) ($body['teamId'] ?? 0); $userId = (int) ($body['userId'] ?? 0);
        if (!can_manage_team($auth, $teamId)) throw new HttpError(403, 'You cannot manage this team.');
        $stmt = db()->prepare('UPDATE user_team_memberships SET active=0,assigned_by_user_id=?,assigned_at=? WHERE team_id=? AND user_id=?');
        $stmt->execute([(int) $auth['user']['id'],utc_now(),$teamId,$userId]);
        audit('team_member_removed', $auth, $userId, null, "team_id=$teamId");
        json_response(['ok' => true]);
    }

    if ($route === 'performance/reviews' && $method === 'GET') {
        $auth = require_auth(); require_password_ready($auth);
        if ($auth['user']['role'] === 'presenter') throw new HttpError(403, 'Presenter accounts do not have performance review access.');
        $ids = visible_user_ids($auth); $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare("SELECT r.*,u.display_name AS subject_name,rv.display_name AS reviewer_name FROM performance_reviews r JOIN users u ON u.id=r.subject_user_id LEFT JOIN users rv ON rv.id=r.reviewer_user_id WHERE r.subject_user_id IN ($ph) ORDER BY r.review_year DESC,r.review_month DESC,r.updated_at DESC");
        $stmt->execute($ids);
        json_response(['reviews' => $stmt->fetchAll()]);
    }

    if ($route === 'performance/reviews' && $method === 'POST') {
        $auth = require_auth(); require_password_ready($auth); require_csrf($auth);
        if (!management_role((string) $auth['user']['role'])) throw new HttpError(403, 'Management access is required to create a performance review.');
        $body = json_body(); $subject = (int) ($body['subjectUserId'] ?? 0);
        if (!$subject || !can_view_user($auth, $subject)) throw new HttpError(403, 'The user is outside your assigned scope.');
        $year = valid_year($body['year'] ?? gmdate('Y')); $month = isset($body['month']) && (int) $body['month'] >= 1 && (int) $body['month'] <= 12 ? (int) $body['month'] : null;
        $status = in_array((string) ($body['status'] ?? 'draft'), ['draft','reviewed','acknowledged','archived'], true) ? (string) ($body['status'] ?? 'draft') : 'draft';
        $now = utc_now();
        $stmt = db()->prepare('INSERT INTO performance_reviews(subject_user_id,reviewer_user_id,review_year,review_month,status,rating,strengths,risks,agreed_actions,review_json,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$subject,(int) $auth['user']['id'],$year,$month,$status,substr((string) ($body['rating'] ?? ''),0,40),(string) ($body['strengths'] ?? ''),(string) ($body['risks'] ?? ''),(string) ($body['agreedActions'] ?? ''),json_encode($body['metrics'] ?? null),$now,$now]);
        audit('performance_review_created', $auth, $subject, null, "year=$year; month=" . ($month ?? 'annual'));
        json_response(['ok' => true, 'id' => (int) db()->lastInsertId()], 201);
    }

    return false;
}
