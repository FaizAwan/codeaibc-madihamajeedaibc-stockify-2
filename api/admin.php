<?php
// Super admin API: manage tenants, plans and payments.
require_once __DIR__ . '/bootstrap.php';

$admin = require_super_admin();
$action = $_GET['action'] ?? 'overview';
$data = input();
$pdo = db();

if (in_array($action, ['tenant_status', 'payment_approve', 'payment_reject', 'plan_save'], true)) {
    require_csrf();
}

switch ($action) {
    case 'overview':
        $totals = $pdo->query("SELECT
            (SELECT COUNT(*) FROM tenants) AS tenants,
            (SELECT COUNT(*) FROM tenants t WHERE EXISTS (SELECT 1 FROM subscriptions s WHERE s.tenant_id=t.id AND s.status='active' AND s.ends_at > NOW())) AS paid_tenants,
            (SELECT COALESCE(SUM(amount_pkr),0) FROM payments WHERE status='approved') AS revenue,
            (SELECT COUNT(*) FROM payments WHERE status='pending') AS pending_payments")->fetch();
        json_out(['ok' => true, 'totals' => $totals]);

    case 'tenants':
        $q = '%' . trim((string)($data['q'] ?? '')) . '%';
        $stmt = $pdo->prepare("SELECT t.id, t.business_name, t.owner_email, t.phone, t.status, t.created_at,
            (SELECT MAX(s.ends_at) FROM subscriptions s WHERE s.tenant_id = t.id AND s.status='active') AS paid_until
            FROM tenants t WHERE t.business_name LIKE ? OR t.owner_email LIKE ? ORDER BY t.id DESC");
        $stmt->execute([$q, $q]);
        json_out(['ok' => true, 'tenants' => $stmt->fetchAll()]);

    case 'tenant_status':
        $status = ($data['status'] ?? '') === 'suspended' ? 'suspended' : 'active';
        $pdo->prepare('UPDATE tenants SET status = ? WHERE id = ?')->execute([$status, (int)($data['id'] ?? 0)]);
        json_out(['ok' => true, 'message' => "Tenant $status."]);

    case 'plans':
        json_out(['ok' => true, 'plans' => $pdo->query('SELECT * FROM plans ORDER BY id')->fetchAll()]);

    case 'plan_save':
        $name = trim($data['name'] ?? '');
        $price = (float)($data['price_pkr'] ?? 0);
        $days = max(1, (int)($data['duration_days'] ?? 30));
        if ($name === '' || $price <= 0) json_error('Plan name and a price above 0 are required.');
        if (!empty($data['id'])) {
            $pdo->prepare('UPDATE plans SET name=?, price_pkr=?, duration_days=?, is_active=? WHERE id=?')
                ->execute([$name, $price, $days, empty($data['is_active']) ? 0 : 1, (int)$data['id']]);
        } else {
            $pdo->prepare('INSERT INTO plans (name, price_pkr, duration_days, is_active) VALUES (?,?,?,1)')
                ->execute([$name, $price, $days]);
        }
        json_out(['ok' => true, 'message' => 'Plan saved.']);

    case 'payments':
        $status = $data['status'] ?? 'pending';
        $sql = "SELECT p.id, p.tenant_id, t.business_name, p.amount_pkr, p.method, p.reference, p.status, p.subscription_id, p.created_at
                FROM payments p JOIN tenants t ON t.id = p.tenant_id";
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $stmt = $pdo->prepare("$sql WHERE p.status = ? ORDER BY p.id DESC");
            $stmt->execute([$status]);
        } else {
            $stmt = $pdo->query("$sql ORDER BY p.id DESC LIMIT 200");
        }
        json_out(['ok' => true, 'payments' => $stmt->fetchAll()]);

    case 'payment_approve':
        $paymentId = (int)($data['id'] ?? 0);
        $p = $pdo->prepare("SELECT * FROM payments WHERE id = ? AND status = 'pending'");
        $p->execute([$paymentId]);
        $payment = $p->fetch();
        if (!$payment) json_error('Payment not found or already processed.', 404);
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE payments SET status='approved' WHERE id=?")->execute([$paymentId]);
            $pdo->prepare("UPDATE subscriptions SET status='expired' WHERE tenant_id=? AND status='active'")->execute([$payment['tenant_id']]);
            $pdo->prepare("UPDATE subscriptions SET status='active', starts_at=NOW(), ends_at=DATE_ADD(NOW(), INTERVAL ? DAY) WHERE id=?")
                ->execute([PLAN_DAYS, $payment['subscription_id']]);
            $pdo->prepare("UPDATE tenants SET status='active' WHERE id=?")->execute([$payment['tenant_id']]);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        json_out(['ok' => true, 'message' => 'Payment approved. Subscription activated for 30 days.']);

    case 'payment_reject':
        $pdo->prepare("UPDATE payments SET status='rejected' WHERE id=? AND status='pending'")->execute([(int)($data['id'] ?? 0)]);
        json_out(['ok' => true, 'message' => 'Payment rejected.']);

    case 'messages':
        json_out(['ok' => true, 'messages' => $pdo->query('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 100')->fetchAll()]);

    default:
        json_error('Unknown action.', 404);
}