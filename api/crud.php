<?php
// Generic tenant-scoped CRUD for: items, warehouses, suppliers, users (manager only).
// Every query is filtered by tenant_id taken from the session user, never from the request.
require_once __DIR__ . '/bootstrap.php';

$user = current_user();
$resource = $_GET['resource'] ?? '';
$action = $_GET['action'] ?? 'list';
$data = input();
$pdo = db();

// Which roles may touch which resource
$allowed = [
    'items'      => ['manager'],
    'warehouses' => ['manager'],
    'suppliers'  => ['manager'],
    'users'      => ['manager'],
];
if (!isset($allowed[$resource])) json_error('Unknown resource.', 404);
$tenantId = require_role($user, $allowed[$resource]);

// Mutating actions require CSRF token
if (in_array($action, ['create', 'update', 'delete'], true)) require_csrf();

switch ($resource) {
    case 'items':      handle_items($pdo, $tenantId, $action, $data); break;
    case 'warehouses': handle_warehouses($pdo, $tenantId, $action, $data); break;
    case 'suppliers':  handle_suppliers($pdo, $tenantId, $action, $data); break;
    case 'users':      handle_users($pdo, $tenantId, $action, $data, $user); break;
}
json_error('Unknown action.', 404);

function search_term(array $d): string {
    return '%' . trim((string)($d['q'] ?? '')) . '%';
}

function handle_items(PDO $pdo, int $t, string $action, array $d): void {
    if ($action === 'list') {
        $stmt = $pdo->prepare(
            'SELECT i.*, s.name AS supplier_name FROM items i
             LEFT JOIN suppliers s ON s.id = i.supplier_id
             WHERE i.tenant_id = ? AND (i.name LIKE ? OR i.sku LIKE ?) ORDER BY i.name'
        );
        $q = search_term($d);
        $stmt->execute([$t, $q, $q]);
        json_out(['ok' => true, 'items' => $stmt->fetchAll()]);
    }
    if ($action === 'get') {
        $stmt = $pdo->prepare('SELECT * FROM items WHERE id = ? AND tenant_id = ?');
        $stmt->execute([(int)($d['id'] ?? 0), $t]);
        $row = $stmt->fetch();
        if (!$row) json_error('Item not found.', 404);
        json_out(['ok' => true, 'item' => $row]);
    }
    $id = (int)($d['id'] ?? 0);
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM items WHERE id = ? AND tenant_id = ?')->execute([$id, $t]);
        json_out(['ok' => true, 'message' => 'Item deleted.']);
    }
    $sku = trim($d['sku'] ?? '');
    $name = trim($d['name'] ?? '');
    if ($sku === '' || $name === '') json_error('SKU and name are required.');
    $supplier = !empty($d['supplier_id']) ? (int)$d['supplier_id'] : null;
    $unit = trim($d['unit'] ?? 'pcs') ?: 'pcs';
    $price = (float)($d['unit_price'] ?? 0);
    $reorder = max(0, (int)($d['reorder_level'] ?? 0));

    try {
        if ($action === 'create') {
            $opening = max(0, (int)($d['stock_qty'] ?? 0));
            $pdo->prepare('INSERT INTO items (tenant_id, sku, name, unit, unit_price, reorder_level, stock_qty, supplier_id) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$t, $sku, $name, $unit, $price, $reorder, $opening, $supplier]);
            json_out(['ok' => true, 'message' => 'Item added.']);
        }
        if ($action === 'update') {
            // stock_qty is NOT changed here: stock only moves through stock in/out/transfer/count.
            $pdo->prepare('UPDATE items SET sku=?, name=?, unit=?, unit_price=?, reorder_level=?, supplier_id=? WHERE id=? AND tenant_id=?')
                ->execute([$sku, $name, $unit, $price, $reorder, $supplier, $id, $t]);
            json_out(['ok' => true, 'message' => 'Item updated.']);
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') json_error('SKU already exists for your business.', 409);
        throw $e;
    }
}

function handle_warehouses(PDO $pdo, int $t, string $action, array $d): void {
    if ($action === 'list') {
        $stmt = $pdo->prepare('SELECT * FROM warehouses WHERE tenant_id = ? AND name LIKE ? ORDER BY name');
        $stmt->execute([$t, search_term($d)]);
        json_out(['ok' => true, 'warehouses' => $stmt->fetchAll()]);
    }
    $id = (int)($d['id'] ?? 0);
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM warehouses WHERE id = ? AND tenant_id = ?')->execute([$id, $t]);
        json_out(['ok' => true, 'message' => 'Warehouse deleted.']);
    }
    $name = trim($d['name'] ?? '');
    if ($name === '') json_error('Warehouse name is required.');
    $location = trim($d['location'] ?? '');
    if ($action === 'create') {
        $pdo->prepare('INSERT INTO warehouses (tenant_id, name, location) VALUES (?,?,?)')->execute([$t, $name, $location]);
        json_out(['ok' => true, 'message' => 'Warehouse added.']);
    }
    if ($action === 'update') {
        $pdo->prepare('UPDATE warehouses SET name=?, location=? WHERE id=? AND tenant_id=?')->execute([$name, $location, $id, $t]);
        json_out(['ok' => true, 'message' => 'Warehouse updated.']);
    }
}

function handle_suppliers(PDO $pdo, int $t, string $action, array $d): void {
    if ($action === 'list') {
        $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE tenant_id = ? AND name LIKE ? ORDER BY name');
        $stmt->execute([$t, search_term($d)]);
        json_out(['ok' => true, 'suppliers' => $stmt->fetchAll()]);
    }
    $id = (int)($d['id'] ?? 0);
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM suppliers WHERE id = ? AND tenant_id = ?')->execute([$id, $t]);
        json_out(['ok' => true, 'message' => 'Supplier deleted.']);
    }
    $name = trim($d['name'] ?? '');
    if ($name === '') json_error('Supplier name is required.');
    $phone = trim($d['phone'] ?? '');
    $email = trim($d['email'] ?? '');
    $address = trim($d['address'] ?? '');
    if ($action === 'create') {
        $pdo->prepare('INSERT INTO suppliers (tenant_id, name, phone, email, address) VALUES (?,?,?,?,?)')
            ->execute([$t, $name, $phone, $email, $address]);
        json_out(['ok' => true, 'message' => 'Supplier added.']);
    }
    if ($action === 'update') {
        $pdo->prepare('UPDATE suppliers SET name=?, phone=?, email=?, address=? WHERE id=? AND tenant_id=?')
            ->execute([$name, $phone, $email, $address, $id, $t]);
        json_out(['ok' => true, 'message' => 'Supplier updated.']);
    }
}

// Manager creates storekeeper accounts for their own tenant only.
function handle_users(PDO $pdo, int $t, string $action, array $d, array $me): void {
    if ($action === 'list') {
        $stmt = $pdo->prepare("SELECT id, full_name, email, role, is_active FROM users WHERE tenant_id = ? AND role <> 'super_admin' AND full_name LIKE ? ORDER BY full_name");
        $stmt->execute([$t, search_term($d)]);
        json_out(['ok' => true, 'users' => $stmt->fetchAll()]);
    }
    $id = (int)($d['id'] ?? 0);
    if ($action === 'delete') {
        if ($id === (int)$me['id']) json_error('You cannot delete yourself.');
        $pdo->prepare("DELETE FROM users WHERE id = ? AND tenant_id = ? AND role = 'storekeeper'")->execute([$id, $t]);
        json_out(['ok' => true, 'message' => 'User deleted.']);
    }
    $name = trim($d['full_name'] ?? '');
    $email = trim($d['email'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Name and a valid email are required.');
    if ($action === 'create') {
        $password = $d['password'] ?? '';
        if (strlen($password) < 8) json_error('Password must be at least 8 characters.');
        try {
            $pdo->prepare("INSERT INTO users (tenant_id, full_name, email, password_hash, role) VALUES (?,?,?,?, 'storekeeper')")
                ->execute([$t, $name, $email, password_hash($password, PASSWORD_BCRYPT)]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') json_error('This email is already in use.', 409);
            throw $e;
        }
        json_out(['ok' => true, 'message' => 'Storekeeper account created.']);
    }
    if ($action === 'update') {
        $pdo->prepare("UPDATE users SET full_name=?, email=?, is_active=? WHERE id=? AND tenant_id=? AND role='storekeeper'")
            ->execute([$name, $email, empty($d['is_active']) ? 0 : 1, $id, $t]);
        if (!empty($d['password'])) {
            if (strlen($d['password']) < 8) json_error('Password must be at least 8 characters.');
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND tenant_id=? AND role='storekeeper'")
                ->execute([password_hash($d['password'], PASSWORD_BCRYPT), $id, $t]);
        }
        json_out(['ok' => true, 'message' => 'User updated.']);
    }
}