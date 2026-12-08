<?php
// Login, logout, signup, session info. Passwords are verified with password_verify (bcrypt).
require_once __DIR__ . '/bootstrap.php';

$action = $_GET['action'] ?? '';
$data = input();

switch ($action) {
    case 'session':
        if (empty($_SESSION['user_id'])) json_out(['ok' => true, 'user' => null, 'csrf' => csrf_token()]);
        $user = current_user();
        json_out(['ok' => true, 'user' => [
            'id' => $user['id'], 'name' => $user['full_name'], 'email' => $user['email'],
            'role' => $user['role'], 'tenant_id' => $user['tenant_id'],
        ], 'csrf' => csrf_token()]);

    case 'login':
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') json_error('Enter a valid email and password.');

        $stmt = db()->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            json_error('Wrong email or password.', 401);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $redirect = $user['role'] === 'super_admin' ? 'admin/index.html' : 'app/index.html';
        json_out(['ok' => true, 'redirect' => $redirect, 'role' => $user['role']]);

    case 'signup':
        // Creates tenant + manager user + pending subscription. Payment activates it.
        $business = trim($data['business_name'] ?? '');
        $name = trim($data['full_name'] ?? '');
        $email = trim($data['email'] ?? '');
        $phone = trim($data['phone'] ?? '');
        $password = $data['password'] ?? '';
        if ($business === '' || $name === '') json_error('Business name and your name are required.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Enter a valid email address.');
        if (strlen($password) < 8) json_error('Password must be at least 8 characters.');

        $pdo = db();
        $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $exists->execute([$email]);
        if ($exists->fetch()) json_error('This email is already registered.', 409);

        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO tenants (business_name, owner_email, phone, status) VALUES (?,?,?,?)')
                ->execute([$business, $email, $phone, 'active']);
            $tenantId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO users (tenant_id, full_name, email, password_hash, role) VALUES (?,?,?,?,?)')
                ->execute([$tenantId, $name, $email, password_hash($password, PASSWORD_BCRYPT), 'manager']);

            $planId = (int)$pdo->query('SELECT id FROM plans WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
            $pdo->prepare('INSERT INTO subscriptions (tenant_id, plan_id, status) VALUES (?,?,?)')
                ->execute([$tenantId, $planId, 'pending']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            json_error('Could not create your account. Please try again.', 500);
        }
        json_out(['ok' => true, 'message' => 'Account created. Please complete your payment of PKR 6,000 to activate the system.']);

    case 'logout':
        $_SESSION = [];
        session_destroy();
        json_out(['ok' => true]);

    default:
        json_error('Unknown action.', 404);
}