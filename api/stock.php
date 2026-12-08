<?php
// Stock in, stock out, transfers, physical stock count, reports and dashboard totals.
// Stock never goes negative. Every movement is recorded in stock_movements.
require_once __DIR__ . '/bootstrap.php';

$user = current_user();
$action = $_GET['action'] ?? 'list';
$data = input();
$pdo = db();

$isWrite = in_array($action, ['in', 'out', 'transfer', 'count'], true);
$tenantId = require_role($user, $isWrite ? ['manager', 'storekeeper'] : ['manager', 'storekeeper']);

if ($isWrite) require_csrf();

switch ($action) {
    case 'list':      list_movements($pdo, $tenantId, $data); break;
    case 'in':        move_in($pdo, $tenantId, $user, $data); break;
    case 'out':       move_out($pdo, $tenantId, $user, $data); break;
    case 'transfer':  transfer($pdo, $tenantId, $user, $data); break;
    case 'count':     physical_count($pdo, $tenantId, $user, $data); break;
    case 'lookups':   lookups($pdo, $tenantId); break;
    case 'dashboard': dashboard($pdo, $tenantId); break;
    case 'report':    report($pdo, $tenantId, $data); break;
    case 'alerts':    alerts($pdo, $tenantId); break;
    default: json_error('Unknown action.', 404);
}

// Dropdown data for forms
function lookups(PDO $pdo, int $t): void {
    $items = $pdo->prepare('SELECT id, sku, name, stock_qty, unit FROM items WHERE tenant_id = ? ORDER BY name');
    $items->execute([$t]);
    $wh = $pdo->prepare('SELECT id, name FROM warehouses WHERE tenant_id = ? ORDER BY name');
    $wh->execute([$t]);
    json_out(['ok' => true, 'items' => $items->fetchAll(), 'warehouses' => $wh->fetchAll()]);
}

function list_movements(PDO $pdo, int $t, array $d): void {
    $q = '%' . trim((string)($d['q'] ?? '')) . '%';
    $type = $d['type'] ?? '';
    $sql = "SELECT m.id, m.type, m.quantity, m.note, m.created_at, i.name AS item_name, i.sku,
                   w.name AS warehouse_name, w2.name AS to_warehouse_name, u.full_name AS by_user
            FROM stock_movements m
            JOIN items i ON i.id = m.item_id
            JOIN warehouses w ON w.id = m.warehouse_id
            LEFT JOIN warehouses w2 ON w2.id = m.to_warehouse_id
            LEFT JOIN users u ON u.id = m.user_id
            WHERE m.tenant_id = ? AND (i.name LIKE ? OR i.sku LIKE ?)";
    $params = [$t, $q, $q];
    if (in_array($type, ['in', 'out', 'transfer', 'adjustment'], true)) {
        $sql .= ' AND m.type = ?';
        $params[] = $type;
    }
    $sql .= ' ORDER BY m.id DESC LIMIT 200';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_out(['ok' => true, 'movements' => $stmt->fetchAll()]);
}

// Locks an item row for update and returns it (tenant-checked).
function lock_item(PDO $pdo, int $t, int $itemId): array {
    $stmt = $pdo->prepare('SELECT * FROM items WHERE id = ? AND tenant_id = ? FOR UPDATE');
    $stmt->execute([$itemId, $t]);
    $item = $stmt->fetch();
    if (!$item) json_error('Item not found.', 404);
    return $item;
}

function check_warehouse(PDO $pdo, int $t, int $whId): void {
    $stmt = $pdo->prepare('SELECT id FROM warehouses WHERE id = ? AND tenant_id = ?');
    $stmt->execute([$whId, $t]);
    if (!$stmt->fetch()) json_error('Warehouse not found.', 404);
}

function move_in(PDO $pdo, int $t, array $user, array $d): void {
    $itemId = (int)($d['item_id'] ?? 0);
    $whId = (int)($d['warehouse_id'] ?? 0);
    $qty = (int)($d['quantity'] ?? 0);
    if ($qty <= 0) json_error('Quantity must be more than 0.');
    $pdo->beginTransaction();
    try {
        lock_item($pdo, $t, $itemId);
        check_warehouse($pdo, $t, $whId);
        $pdo->prepare('UPDATE items SET stock_qty = stock_qty + ? WHERE id = ? AND tenant_id = ?')->execute([$qty, $itemId, $t]);
        record($pdo, $t, $itemId, $whId, null, 'in', $qty, $d['note'] ?? 'Stock in', $user['id']);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    json_out(['ok' => true, 'message' => "Stock in recorded: +$qty."]);
}

function move_out(PDO $pdo, int $t, array $user, array $d): void {
    $itemId = (int)($d['item_id'] ?? 0);
    $whId = (int)($d['warehouse_id'] ?? 0);
    $qty = (int)($d['quantity'] ?? 0);
    if ($qty <= 0) json_error('Quantity must be more than 0.');
    $pdo->beginTransaction();
    try {
        $item = lock_item($pdo, $t, $itemId);
        check_warehouse($pdo, $t, $whId);
        if ($item['stock_qty'] < $qty) {
            $pdo->rollBack();
            json_error("Not enough stock. Available: {$item['stock_qty']} {$item['unit']}.");
        }
        $pdo->prepare('UPDATE items SET stock_qty = stock_qty - ? WHERE id = ? AND tenant_id = ?')->execute([$qty, $itemId, $t]);
        record($pdo, $t, $itemId, $whId, null, 'out', $qty, $d['note'] ?? 'Stock out', $user['id']);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    json_out(['ok' => true, 'message' => "Stock out recorded: -$qty."]);
}

// Transfers move stock between warehouses; the item total stays the same.
function transfer(PDO $pdo, int $t, array $user, array $d): void {
    $itemId = (int)($d['item_id'] ?? 0);
    $from = (int)($d['from_warehouse_id'] ?? 0);
    $to = (int)($d['to_warehouse_id'] ?? 0);
    $qty = (int)($d['quantity'] ?? 0);
    if ($qty <= 0) json_error('Quantity must be more than 0.');
    if ($from === $to) json_error('Choose two different warehouses.');
    $pdo->beginTransaction();
    try {
        $item = lock_item($pdo, $t, $itemId);
        check_warehouse($pdo, $t, $from);
        check_warehouse($pdo, $t, $to);
        if ($item['stock_qty'] < $qty) {
            $pdo->rollBack();
            json_error("Not enough stock to transfer. Available: {$item['stock_qty']} {$item['unit']}.");
        }
        // Item total unchanged; the movement log records the warehouses involved.
        record($pdo, $t, $itemId, $from, $to, 'transfer', $qty, $d['note'] ?? 'Transfer', $user['id']);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    json_out(['ok' => true, 'message' => "Transferred $qty units."]);
}

// Physical count: compares counted quantity with system stock and posts the difference.
function physical_count(PDO $pdo, int $t, array $user, array $d): void {
    $itemId = (int)($d['item_id'] ?? 0);
    $counted = (int)($d['counted_qty'] ?? -1);
    if ($counted < 0) json_error('Enter the counted quantity (0 or more).');
    $pdo->beginTransaction();
    try {
        $item = lock_item($pdo, $t, $itemId);
        $diff = $counted - (int)$item['stock_qty'];
        if ($diff !== 0) {
            $pdo->prepare('UPDATE items SET stock_qty = ? WHERE id = ? AND tenant_id = ?')->execute([$counted, $itemId, $t]);
            $whId = (int)$pdo->query("SELECT id FROM warehouses WHERE tenant_id = $t ORDER BY id LIMIT 1")->fetchColumn();
            record($pdo, $t, $itemId, $whId, null, 'adjustment', $diff, 'Physical count adjustment', $user['id']);
        }
        $pdo->prepare('INSERT INTO stock_counts (tenant_id, item_id, system_qty, counted_qty, difference, user_id) VALUES (?,?,?,?,?,?)')
            ->execute([$t, $itemId, $item['stock_qty'], $counted, $diff, $user['id']]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    json_out(['ok' => true, 'difference' => $diff,
        'message' => $diff === 0 ? 'Matches system stock. No change needed.' : "Adjusted by $diff to match the physical count."]);
}

function record(PDO $pdo, int $t, int $item, int $wh, ?int $toWh, string $type, int $qty, string $note, int $userId): void {
    $pdo->prepare('INSERT INTO stock_movements (tenant_id, item_id, warehouse_id, to_warehouse_id, type, quantity, note, user_id) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$t, $item, $wh, $toWh, $type, $qty, mb_substr($note, 0, 255), $userId]);
}

function dashboard(PDO $pdo, int $t): void {
    $stmt = $pdo->prepare('SELECT COUNT(*) AS items, COALESCE(SUM(stock_qty),0) AS units,
        COALESCE(SUM(stock_qty * unit_price),0) AS value,
        SUM(CASE WHEN stock_qty <= reorder_level THEN 1 ELSE 0 END) AS low
        FROM items WHERE tenant_id = ?');
    $stmt->execute([$t]);
    $totals = $stmt->fetch();

    $wh = $pdo->prepare('SELECT COUNT(*) FROM warehouses WHERE tenant_id = ?');
    $wh->execute([$t]);
    $sup = $pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE tenant_id = ?');
    $sup->execute([$t]);

    $today = $pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN type='in' THEN quantity ELSE 0 END),0) AS qty_in,
        COALESCE(SUM(CASE WHEN type='out' THEN quantity ELSE 0 END),0) AS qty_out
        FROM stock_movements WHERE tenant_id = ? AND DATE(created_at) = CURDATE()");
    $today->execute([$t]);

    json_out(['ok' => true, 'totals' => $totals + [
        'warehouses' => (int)$wh->fetchColumn(),
        'suppliers' => (int)$sup->fetchColumn(),
    ], 'today' => $today->fetch()]);
}

function alerts(PDO $pdo, int $t): void {
    $stmt = $pdo->prepare('SELECT id, sku, name, stock_qty, reorder_level, unit FROM items
        WHERE tenant_id = ? AND stock_qty <= reorder_level ORDER BY stock_qty ASC');
    $stmt->execute([$t]);
    json_out(['ok' => true, 'alerts' => $stmt->fetchAll()]);
}

// Stock report: current stock by item and warehouse-level movements, with optional date range.
function report(PDO $pdo, int $t, array $d): void {
    $from = $d['from'] ?? date('Y-m-01');
    $to = $d['to'] ?? date('Y-m-d');
    $stmt = $pdo->prepare('SELECT i.sku, i.name, i.unit, i.stock_qty, i.unit_price,
        (i.stock_qty * i.unit_price) AS value,
        (SELECT COALESCE(SUM(quantity),0) FROM stock_movements m WHERE m.item_id = i.id AND m.type = "in" AND DATE(m.created_at) BETWEEN ? AND ?) AS qty_in,
        (SELECT COALESCE(SUM(quantity),0) FROM stock_movements m WHERE m.item_id = i.id AND m.type = "out" AND DATE(m.created_at) BETWEEN ? AND ?) AS qty_out
        FROM items i WHERE i.tenant_id = ? ORDER BY i.name');
    $stmt->execute([$from, $to, $from, $to, $t]);
    json_out(['ok' => true, 'from' => $from, 'to' => $to, 'rows' => $stmt->fetchAll()]);
}