<?php
// Tenant payment: records a payment for the current plan.
// JazzCash / EasyPaisa / card: replace the "pending gateway" logic with the gateway callback.
// Bank transfer: stays pending until a super admin approves it.
require_once __DIR__ . '/bootstrap.php';

$user = current_user();
if ($user['role'] !== 'manager') json_error('Only the business manager can make payments.', 403);

$action = $_GET['action'] ?? '';
$data = input();
$pdo = db();

if ($action === 'list') {
    $stmt = $pdo->prepare(
        'SELECT p.id, p.amount_pkr, p.method, p.reference, p.status, p.created_at
         FROM payments p WHERE p.tenant_id = ? ORDER BY p.id DESC'
    );
    $stmt->execute([$user['tenant_id']]);
    json_out(['ok' => true, 'payments' => $stmt->fetchAll()]);
}

if ($action === 'pay') {
    require_csrf();
    $method = $data['method'] ?? '';
    $reference = trim($data['reference'] ?? '');
    if (!in_array($method, ['jazzcash', 'easypaisa', 'card', 'bank_transfer'], true)) json_error('Choose a payment method.');
    if ($reference === '') json_error('Enter the transaction ID or reference.');

    $sub = $pdo->prepare("SELECT id, plan_id FROM subscriptions WHERE tenant_id = ? AND status IN ('pending','expired') ORDER BY id DESC LIMIT 1");
    $sub->execute([$user['tenant_id']]);
    $subscription = $sub->fetch();
    if (!$subscription) {
        // Renewal of an active plan: create a new pending subscription.
        $planId = (int)$pdo->query('SELECT id FROM plans WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
        $pdo->prepare("INSERT INTO subscriptions (tenant_id, plan_id, status) VALUES (?,?,'pending')")
            ->execute([$user['tenant_id'], $planId]);
        $subscriptionId = (int)$pdo->lastInsertId();
    } else {
        $subscriptionId = (int)$subscription['id'];
    }

    $pdo->prepare('INSERT INTO payments (tenant_id, subscription_id, amount_pkr, method, reference, status) VALUES (?,?,?,?,?,?)')
        ->execute([$user['tenant_id'], $subscriptionId, PLAN_PRICE_PKR, $method, mb_substr($reference, 0, 120), 'pending']);

    // Mobile wallets and cards are confirmed by the gateway callback in production.
    // In this demo, wallet/card payments are approved automatically for testing.
    if (in_array($method, ['jazzcash', 'easypaisa', 'card'], true)) {
        activate_subscription($pdo, (int)$pdo->lastInsertId(), $subscriptionId, (int)$user['tenant_id']);
        json_out(['ok' => true, 'message' => 'Payment received. Your subscription is active for 30 days.']);
    }
    json_out(['ok' => true, 'message' => 'Bank transfer received. A super admin will approve it shortly.']);
}

json_error('Unknown action.', 404);

// Activates the subscription for PLAN_DAYS from now and marks payment approved.
function activate_subscription(PDO $pdo, int $paymentId, int $subscriptionId, int $tenantId): void {
    $pdo->prepare("UPDATE payments SET status='approved' WHERE id=?")->execute([$paymentId]);
    $pdo->prepare("UPDATE subscriptions SET status='expired' WHERE tenant_id=? AND status='active'")->execute([$tenantId]);
    $pdo->prepare("UPDATE subscriptions SET status='active', starts_at=NOW(), ends_at=DATE_ADD(NOW(), INTERVAL ? DAY) WHERE id=?")
        ->execute([PLAN_DAYS, $subscriptionId]);
}