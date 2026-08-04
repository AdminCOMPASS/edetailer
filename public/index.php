<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

try {
    if ((bool) config('app.force_https', true) && !is_https() && (string) config('app.environment', 'production') === 'production') {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host !== '') {
            redirect_to('https://' . $host . (string) ($_SERVER['REQUEST_URI'] ?? '/'), 301);
        }
    }

    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    $path = '/' . trim($path, '/');
    if ($path === '//') {
        $path = '/';
    }
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if (str_starts_with($path, '/api/')) {
        require_once dirname(__DIR__) . '/app/api.php';
        api_route(substr($path, 5), $method);
    }

    if ($method !== 'GET') {
        throw new HttpError(405, 'Method not allowed.');
    }

    if ($path === '/') {
        $auth = current_auth();
        if (!$auth) {
            redirect_to('/login');
        }
        redirect_to((bool) $auth['user']['mustChangePassword'] ? '/change-password' : '/app');
    }

    if ($path === '/login') {
        $auth = current_auth();
        if ($auth) {
            redirect_to((bool) $auth['user']['mustChangePassword'] ? '/change-password' : '/app');
        }
        security_headers();
        require dirname(__DIR__) . '/app/views/login.php';
        exit;
    }

    if ($path === '/change-password') {
        require_auth(null, false);
        security_headers();
        require dirname(__DIR__) . '/app/views/change-password.php';
        exit;
    }

    if ($path === '/app') {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        security_headers();
        require dirname(__DIR__) . '/app/views/app.php';
        exit;
    }


    if ($path === '/tnas') {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        if ($auth['user']['role'] === 'presenter') {
            text_response('Presenter accounts do not have access to TNA records.', 403);
        }
        security_headers();
        require dirname(__DIR__) . '/app/views/tnas.php';
        exit;
    }

    if ($path === '/proposals') {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        if ($auth['user']['role'] === 'presenter') {
            text_response('Presenter accounts do not have access to formal proposal records.', 403);
        }
        security_headers();
        require dirname(__DIR__) . '/app/views/proposals.php';
        exit;
    }

    if ($path === '/proposal-editor') {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        if ($auth['user']['role'] === 'presenter') {
            text_response('Presenter accounts do not have access to formal proposal records.', 403);
        }
        security_headers();
        require dirname(__DIR__) . '/app/views/proposal-editor.php';
        exit;
    }

    if (preg_match('#^/proposal/(\d+)/download$#', $path, $match) === 1) {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        if ($auth['user']['role'] === 'presenter') {
            text_response('Presenter accounts cannot download formal proposal files.', 403);
        }
        require_once dirname(__DIR__) . '/app/proposal_helpers.php';
        require_once dirname(__DIR__) . '/app/proposal_docx.php';
        $proposal = proposal_accessible($auth, (int) $match[1]);
        $mode = ((string) ($_GET['mode'] ?? 'draft')) === 'final' ? 'final' : 'draft';
        if ($mode === 'final' && !in_array((string) $proposal['status'], ['approved', 'issued', 'accepted'], true)) {
            text_response('Final DOCX download is available only after administrator approval.', 403);
        }
        $data = json_decode((string) $proposal['proposal_json'], true);
        if (!is_array($data)) {
            throw new RuntimeException('The saved proposal data is invalid.');
        }
        $file = proposal_create_docx($data, $proposal, $mode === 'final');
        $log = db()->prepare('INSERT INTO proposal_downloads(service_proposal_id,user_id,document_id,download_mode,downloaded_at,ip_address) VALUES(?,?,?,?,?,?)');
        $log->execute([(int) $proposal['id'], (int) $auth['user']['id'], (string) $proposal['document_id'], $mode, utc_now(), request_ip()]);
        audit('proposal_docx_downloaded', $auth, null, $proposal['visit_record_id'] === null ? null : (int) $proposal['visit_record_id'], (string) $proposal['document_id'] . '; proposal_id=' . (int) $proposal['id'] . '; mode=' . $mode);
        $filename = basename($file);
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . addslashes($filename) . '"');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, no-store');
        readfile($file);
        @unlink($file);
        exit;
    }

    if ($path === '/performance') {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        if ($auth['user']['role'] === 'presenter') {
            text_response('Presenter accounts do not have access to sales performance records.', 403);
        }
        security_headers();
        require dirname(__DIR__) . '/app/views/performance.php';
        exit;
    }

    if ($path === '/hierarchy') {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        if (!management_role((string) $auth['user']['role'])) {
            text_response('Management access is required for team and quota administration.', 403);
        }
        security_headers();
        require dirname(__DIR__) . '/app/views/hierarchy.php';
        exit;
    }

    if ($path === '/records') {
        $auth = require_auth(null, false);
        require_password_ready($auth, false);
        if ($auth['user']['role'] === 'presenter') {
            text_response('Presenter accounts do not have access to saved client records.', 403);
        }
        security_headers();
        require dirname(__DIR__) . '/app/views/records.php';
        exit;
    }

    if ($path === '/admin') {
        $auth = require_auth('admin', false);
        require_password_ready($auth, false);
        security_headers();
        require dirname(__DIR__) . '/app/views/admin.php';
        exit;
    }

    throw new HttpError(404, 'Page not found.');
} catch (HttpError $e) {
    if (str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/')) {
        json_response(['error' => $e->getMessage()], $e->status);
    }
    text_response($e->getMessage(), $e->status);
} catch (Throwable $e) {
    error_log((string) $e);
    $message = (bool) config('app.debug', false) ? $e->getMessage() : 'Unexpected server error.';
    if (str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/')) {
        json_response(['error' => $message], 500);
    }
    text_response($message, 500);
}
