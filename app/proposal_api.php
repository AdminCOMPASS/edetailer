<?php
declare(strict_types=1);

require_once __DIR__ . '/proposal_helpers.php';

function proposal_api_route(string $route, string $method): bool
{
    if ($route === 'proposals' && $method === 'GET') {
        $auth = require_auth();
        require_password_ready($auth);
        if ($auth['user']['role'] === 'presenter') {
            throw new HttpError(403, 'Presenter accounts do not have access to formal proposal records.');
        }
        $limit = min(200, max(1, (int) ($_GET['limit'] ?? 100)));
        $search = trim((string) ($_GET['search'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? ''));
        $type = trim((string) ($_GET['type'] ?? ''));
        $conditions = ['p.deleted_at IS NULL'];
        $params = [];
        $visibleIds = visible_user_ids($auth);
        $placeholders = implode(',', array_fill(0, count($visibleIds), '?'));
        $conditions[] = 'p.owner_user_id IN (' . $placeholders . ')';
        array_push($params, ...$visibleIds);
        if ($search !== '') {
            $conditions[] = '(p.document_id LIKE ? OR p.title LIKE ? OR p.client_company LIKE ? OR p.client_representative LIKE ?)';
            $term = '%' . $search . '%';
            array_push($params, $term, $term, $term, $term);
        }
        if (in_array($status, proposal_statuses(), true)) {
            $conditions[] = 'p.status=?';
            $params[] = $status;
        }
        if (in_array($type, ['course', 'facility'], true)) {
            $conditions[] = 'p.template_type=?';
            $params[] = $type;
        }
        $sql = 'SELECT p.*,u.display_name AS owner_name,u.username AS owner_username,a.display_name AS approved_by_name FROM service_proposals p LEFT JOIN users u ON u.id=p.owner_user_id LEFT JOIN users a ON a.id=p.approved_by_user_id WHERE ' . implode(' AND ', $conditions) . ' ORDER BY p.updated_at DESC LIMIT ' . $limit;
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        json_response(['proposals' => array_map(static fn(array $row): array => proposal_public($row), $stmt->fetchAll())]);
    }

    if ($route === 'proposals' && $method === 'POST') {
        $auth = require_auth();
        require_password_ready($auth);
        require_csrf($auth);
        if (!sales_edit_role((string) $auth['user']['role'])) {
            throw new HttpError(403, 'This account cannot create formal proposals.');
        }
        $body = json_body();
        $type = ($body['templateType'] ?? '') === 'facility' ? 'facility' : 'course';
        $visitId = isset($body['visitRecordId']) && (int) $body['visitRecordId'] > 0 ? (int) $body['visitRecordId'] : null;
        $state = null;
        $ownerUserId = (int) $auth['user']['id'];
        if ($visitId !== null) {
            $visit = visit_accessible($auth, $visitId);
            $decoded = json_decode((string) $visit['state_json'], true);
            $state = is_array($decoded) ? $decoded : null;
            $ownerUserId = $visit['owner_user_id'] === null ? $ownerUserId : (int) $visit['owner_user_id'];
        } else {
            $stmt = db()->prepare('SELECT state_json FROM workspaces WHERE user_id=? LIMIT 1');
            $stmt->execute([(int) $auth['user']['id']]);
            $row = $stmt->fetch();
            $decoded = $row ? json_decode((string) $row['state_json'], true) : null;
            $state = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($state) || array_is_list($state)) {
            throw new HttpError(400, 'No valid client visit or current workspace data is available.');
        }
        $data = normalize_proposal_data(proposal_defaults_from_state($state, $type, $auth));
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            $company = trim((string) ($data['meta']['clientCompany'] ?? ''));
            $title = proposal_type_label($type) . ($company !== '' ? ' for ' . $company : '');
        }
        if (mb_strlen($title) > 190) {
            throw new HttpError(400, 'Proposal title is too long.');
        }
        $totals = proposal_totals($data);
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $now = utc_now();
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare('INSERT INTO service_proposals(visit_record_id,owner_user_id,template_type,document_id,title,client_company,client_representative,status,proposal_json,php_total,usd_total,version,created_by_user_id,updated_by_user_id,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,1,?,?,?,?)');
            $temporaryDocumentId = 'TMP-' . bin2hex(random_bytes(12));
            $insert->execute([$visitId, $ownerUserId, $type, $temporaryDocumentId, $title, (string) $data['meta']['clientCompany'], (string) $data['meta']['clientRepresentative'], 'draft', $json, $totals['PHP'], $totals['USD'], (int) $auth['user']['id'], (int) $auth['user']['id'], $now, $now]);
            $id = (int) $pdo->lastInsertId();
            $prefix = $type === 'facility' ? 'SA' : 'SP';
            $documentId = $prefix . '-' . gmdate('Y') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
            $data['meta']['documentId'] = $documentId;
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $update = $pdo->prepare('UPDATE service_proposals SET document_id=?,proposal_json=? WHERE id=?');
            $update->execute([$documentId, $json, $id]);
            $version = $pdo->prepare('INSERT INTO service_proposal_versions(service_proposal_id,version,proposal_json,title,status,changed_by_user_id,changed_at) VALUES(?,1,?,?,?,?,?)');
            $version->execute([$id, $json, $title, 'draft', (int) $auth['user']['id'], $now]);
            $pdo->commit();
            audit('proposal_created', $auth, null, $visitId, $documentId . '; proposal_id=' . $id);
            json_response(['ok' => true, 'id' => $id, 'documentId' => $documentId, 'version' => 1, 'redirect' => '/proposal-editor?id=' . $id], 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    if (preg_match('#^proposals/(\d+)$#', $route, $match) === 1) {
        $id = (int) $match[1];
        if ($method === 'GET') {
            $auth = require_auth();
            require_password_ready($auth);
            if ($auth['user']['role'] === 'presenter') {
                throw new HttpError(403, 'Presenter accounts do not have access to formal proposal records.');
            }
            $proposal = proposal_accessible($auth, $id);
            json_response(['proposal' => proposal_public($proposal, true), 'allowedStatuses' => proposal_statuses()]);
        }
        if ($method === 'PATCH') {
            $auth = require_auth();
            require_password_ready($auth);
            require_csrf($auth);
            $proposal = proposal_accessible($auth, $id, true);
            $body = json_body();
            $expectedVersion = max(1, (int) ($body['version'] ?? 0));
            if ($expectedVersion !== (int) $proposal['version']) {
                json_response(['error' => 'A newer copy of this proposal exists.', 'currentVersion' => (int) $proposal['version']], 409);
            }
            $currentStatus = (string) $proposal['status'];
            $canApprove = in_array((string) $auth['user']['role'], ['admin','executive','sales_manager'], true);
            if (!$canApprove && in_array($currentStatus, ['approved', 'issued', 'accepted', 'archived'], true)) {
                throw new HttpError(403, 'Approved, issued, accepted, or archived proposals can only be changed by an administrator.');
            }
            $data = normalize_proposal_data(is_array($body['data'] ?? null) ? $body['data'] : (json_decode((string) $proposal['proposal_json'], true) ?: []));
            $data['meta']['templateType'] = (string) $proposal['template_type'];
            $data['meta']['documentId'] = (string) $proposal['document_id'];
            $title = trim((string) ($body['title'] ?? $proposal['title']));
            if ($title === '' || mb_strlen($title) > 190) {
                throw new HttpError(400, 'Enter a proposal title of up to 190 characters.');
            }
            $requestedStatus = (string) ($body['status'] ?? $currentStatus);
            if (!in_array($requestedStatus, proposal_statuses(), true)) {
                throw new HttpError(400, 'Invalid proposal status.');
            }
            if (!$canApprove && !in_array($requestedStatus, ['draft', 'for_review'], true)) {
                throw new HttpError(403, 'Only Sales Managers, Executive Management, or System Administrators can approve, issue, accept, decline, or archive a proposal.');
            }
            $approvedBy = $proposal['approved_by_user_id'];
            $approvedAt = $proposal['approved_at'];
            $issuedAt = $proposal['issued_at'];
            if ($requestedStatus === 'approved' && $canApprove) {
                $approvedBy = (int) $auth['user']['id'];
                $approvedAt = utc_now();
            }
            if ($requestedStatus === 'issued' && $canApprove) {
                if ($approvedAt === null) {
                    $approvedBy = (int) $auth['user']['id'];
                    $approvedAt = utc_now();
                }
                $issuedAt = utc_now();
            }
            if ($requestedStatus === 'draft' || $requestedStatus === 'for_review') {
                $approvedBy = null;
                $approvedAt = null;
                $issuedAt = null;
            }
            $totals = proposal_totals($data);
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (strlen($json) > 4000000) {
                throw new HttpError(413, 'Proposal data is too large.');
            }
            $nextVersion = (int) $proposal['version'] + 1;
            $now = utc_now();
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $update = $pdo->prepare('UPDATE service_proposals SET title=?,client_company=?,client_representative=?,status=?,proposal_json=?,php_total=?,usd_total=?,version=?,approved_by_user_id=?,approved_at=?,issued_at=?,updated_by_user_id=?,updated_at=? WHERE id=? AND version=?');
                $update->execute([$title, (string) $data['meta']['clientCompany'], (string) $data['meta']['clientRepresentative'], $requestedStatus, $json, $totals['PHP'], $totals['USD'], $nextVersion, $approvedBy, $approvedAt, $issuedAt, (int) $auth['user']['id'], $now, $id, (int) $proposal['version']]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    json_response(['error' => 'A newer copy of this proposal exists.'], 409);
                }
                $version = $pdo->prepare('INSERT INTO service_proposal_versions(service_proposal_id,version,proposal_json,title,status,changed_by_user_id,changed_at) VALUES(?,?,?,?,?,?,?)');
                $version->execute([$id, $nextVersion, $json, $title, $requestedStatus, (int) $auth['user']['id'], $now]);
                $pdo->commit();
                audit('proposal_updated', $auth, null, $proposal['visit_record_id'] === null ? null : (int) $proposal['visit_record_id'], (string) $proposal['document_id'] . '; proposal_id=' . $id . '; status=' . $requestedStatus);
                json_response(['ok' => true, 'version' => $nextVersion, 'status' => $requestedStatus, 'phpTotal' => $totals['PHP'], 'usdTotal' => $totals['USD'], 'updatedAt' => db_to_iso($now)]);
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
            $proposal = proposal_accessible($auth, $id, true);
            if (!in_array((string) $auth['user']['role'], ['admin','executive','sales_manager'], true) && !in_array((string) $proposal['status'], ['draft', 'for_review', 'declined'], true)) {
                throw new HttpError(403, 'Only authorized management can remove this proposal.');
            }
            $stmt = db()->prepare('UPDATE service_proposals SET deleted_at=?,updated_by_user_id=?,updated_at=? WHERE id=?');
            $stmt->execute([utc_now(), (int) $auth['user']['id'], utc_now(), $id]);
            audit('proposal_deleted', $auth, null, $proposal['visit_record_id'] === null ? null : (int) $proposal['visit_record_id'], (string) $proposal['document_id'] . '; proposal_id=' . $id);
            json_response(['ok' => true]);
        }
    }

    return false;
}
