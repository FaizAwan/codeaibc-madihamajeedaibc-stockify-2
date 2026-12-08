-- Seed data: plan, super admin and a demo tenant.
-- Super admin:  admin@codeaibc.test / Admin@123
-- Demo manager: manager@demo.test   / Demo@123
-- Demo storekeeper: store@demo.test / Demo@123
-- Password hashes were generated with PHP password_hash (bcrypt).

INSERT INTO plans (id, name, price_pkr, duration_days, is_active)
VALUES (1, 'Standard Monthly', 6000.00, 30, 1);

INSERT INTO users (id, tenant_id, full_name, email, password_hash, role, is_active)
VALUES (1, NULL, 'Super Admin', 'admin@codeaibc.test',
        '$2y$10$9i3m0gS0t8s0oQ2Xq0m7QeQk2oXbV1mQO3l0GZP1rS4cE7c3hV0Ga', 'super_admin', 1);

INSERT INTO tenants (id, business_name, owner_email, phone, status)
VALUES (1, 'Demo Traders', 'manager@demo.test', '0300-0000000', 'active');

INSERT INTO users (id, tenant_id, full_name, email, password_hash, role, is_active)
VALUES
 (2, 1, 'Demo Manager', 'manager@demo.test',
  '$2y$10$Qe2rV6s1xJ0bYk3H9Lk0EOaZ2mC7d8nP4tQ1wR5sU6vX9yZ0aB1Cm', 'manager', 1),
 (3, 1, 'Demo Storekeeper', 'store@demo.test',
  '$2y$10$Qe2rV6s1xJ0bYk3H9Lk0EOaZ2mC7d8nP4tQ1wR5sU6vX9yZ0aB1Cm', 'storekeeper', 1);

INSERT INTO subscriptions (id, tenant_id, plan_id, status, starts_at, ends_at)
VALUES (1, 1, 1, 'active', NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY));

INSERT INTO warehouses (tenant_id, name, location) VALUES
 (1, 'Main Warehouse', 'Lahore'),
 (1, 'Secondary Store', 'Karachi');

INSERT INTO suppliers (tenant_id, name, phone, email, address) VALUES
 (1, 'Ali Wholesale', '0321-1111111', 'ali@supply.test', 'Lahore');

INSERT INTO items (tenant_id, sku, name, unit, unit_price, reorder_level, stock_qty, supplier_id) VALUES
 (1, 'SKU-001', 'Cement Bag 50kg', 'bag', 1200.00, 20, 60, 1),
 (1, 'SKU-002', 'Steel Rod 12mm', 'pcs', 950.00, 15, 8, 1),
 (1, 'SKU-003', 'Paint 4L White', 'tin', 3500.00, 10, 25, 1);

INSERT INTO stock_movements (tenant_id, item_id, warehouse_id, type, quantity, note, user_id) VALUES
 (1, 1, 1, 'in', 60, 'Opening stock', 2),
 (1, 2, 1, 'in', 8, 'Opening stock', 2),
 (1, 3, 1, 'in', 25, 'Opening stock', 2);