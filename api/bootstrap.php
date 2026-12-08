<?php
// Shared helpers for every API endpoint: JSON output, session, auth, tenant check.
require_once __DIR__ . '/../config/db.php';

session_start();

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $msg, int $code = 400): void {
    json_out(['ok' => false, 'error' => $msg], $code);
}

// Reads JSON body if sent, otherwise form/query params.
function input(): array {
    $raw = file_get_contents('php://input');
    if ($raw && str_starts_with(trim($raw), '{')) {
        $data = json_decode($raw, true);
        if (is_array($data)) return $data;
    }
    return array_merge($_GET, $_POST);
}

function require_csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
        json_error('Invalid security token. Refresh the page and try again.', 419);
    }
}

// Returns the logged-in user or stops with 401.
function current_user(): array {
    if (empty($_SESSION['user_id'])) json_error('Please log in first.', 401);
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        session_destroy();
        json_error('Your account is no longer active.', 401);
    }
    return $user;
}

// Ensures a tenant user has an active, paid subscription and is not suspended.
function require_active_tenant(array $user): int {
    if ($user['role'] === 'super_admin') json_error('Super admins use the admin panel.', 403);
    $stmt = db()->prepare('SELECT status FROM tenants WHERE id = ?');
    $stmt->execute([$user['tenant_id']]);
    $tenant = $stmt->fetch();
    if (!$tenant || $tenant['status'] !== 'active') {
        json_error('This business account is suspended. Contact support.', 403);
    }
    $stmt = db()->prepare(
        "SELECT id, ends_at FROM subscriptions
         WHERE tenant_id = ? AND status = 'active' AND ends_at > NOW()
         ORDER BY ends_at DESC LIMIT 1"
    );
    $stmt->execute([$user['tenant_id']]);
    if (!$stmt->fetch()) {
        json_error('Your subscription is unpaid or expired. Please renew (PKR 6,000 / month).', 402);
    }
    return (int)$user['tenant_id'];
}

// Role gate: returns the tenant id if the role is allowed.
function require_role(array $user, array $roles): int {
    $tenantId = require_active_tenant($user);
    if (!in_array($user['role'], $roles, true)) json_error('You do not have permission for this page.', 403);
    return $tenantId;
}

function require_super_admin(): array {
    $user = current_user();
    if ($user['role'] !== 'super_admin') json_error('Admins only.', 403);
    return $user;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}