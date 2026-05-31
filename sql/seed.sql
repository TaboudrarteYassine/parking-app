-- =============================================================
-- Parking Management System — Seed Data
-- Default password for all users: password
-- bcrypt hash of "password"
-- =============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ─────────────────────────────────────────
-- Settings
-- ─────────────────────────────────────────
INSERT INTO settings (setting_key, setting_value) VALUES
('parking_name',    'ParkEase Management'),
('parking_address', '123 Avenue Hassan II, Casablanca, Morocco'),
('hourly_rate',     '15.00'),
('currency',        'MAD');

-- ─────────────────────────────────────────
-- Pricing
-- ─────────────────────────────────────────
INSERT INTO pricing (subscription_type, price) VALUES
('monthly',   350.00),
('quarterly', 950.00),
('annual',    3500.00);

-- ─────────────────────────────────────────
-- Users (password = "password")
-- ─────────────────────────────────────────
INSERT INTO users (name, email, password, role, status, last_login) VALUES
('Super Admin',   'admin@parking.com',   '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin',      'active', NOW()),
('Manager Admin', 'manager@parking.com', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin',      'active', NOW()),
('Ahmed Agent',   'agent@parking.com',   '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'agent',      'active', NULL),
('Karim Alaoui',  'karim@example.com',   '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'subscriber', 'active', NULL),
('Fatima Zahra',  'fatima@example.com',  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'subscriber', 'active', NULL),
('Youssef Benali','youssef@example.com', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'subscriber', 'active', NULL),
('Sara Idrissi',  'sara@example.com',    '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'subscriber', 'active', NULL),
('Omar Tazi',     'omar@example.com',    '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'subscriber', 'active', NULL);

-- ─────────────────────────────────────────
-- Levels
-- ─────────────────────────────────────────
INSERT INTO levels (name, capacity, description) VALUES
('Niveau 1',   50, 'Ground floor — main entrance access'),
('Niveau 2',   50, 'Second floor — elevator and staircase access'),
('Niveau -1',  50, 'Underground floor — reserved and VIP spots');

-- ─────────────────────────────────────────
-- Spots — Level 1 (50 spots: A01–A50)
-- ─────────────────────────────────────────
INSERT INTO spots (level_id, code, type, status) VALUES
(1,'A01','handicap','free'),(1,'A02','handicap','free'),
(1,'A03','vip','free'),(1,'A04','vip','free'),(1,'A05','vip','free'),
(1,'A06','standard','free'),(1,'A07','standard','free'),(1,'A08','standard','free'),
(1,'A09','standard','free'),(1,'A10','standard','free'),(1,'A11','standard','free'),
(1,'A12','standard','free'),(1,'A13','standard','free'),(1,'A14','standard','free'),
(1,'A15','standard','free'),(1,'A16','standard','free'),(1,'A17','standard','free'),
(1,'A18','standard','free'),(1,'A19','standard','free'),(1,'A20','standard','free'),
(1,'A21','standard','free'),(1,'A22','standard','free'),(1,'A23','standard','free'),
(1,'A24','standard','free'),(1,'A25','standard','free'),(1,'A26','standard','free'),
(1,'A27','standard','free'),(1,'A28','standard','free'),(1,'A29','standard','free'),
(1,'A30','standard','free'),(1,'A31','standard','free'),(1,'A32','standard','free'),
(1,'A33','standard','free'),(1,'A34','standard','free'),(1,'A35','standard','free'),
(1,'A36','standard','free'),(1,'A37','standard','free'),(1,'A38','standard','free'),
(1,'A39','standard','free'),(1,'A40','standard','free'),(1,'A41','standard','free'),
(1,'A42','standard','free'),(1,'A43','standard','free'),(1,'A44','standard','free'),
(1,'A45','standard','free'),(1,'A46','standard','free'),(1,'A47','standard','free'),
(1,'A48','standard','free'),(1,'A49','standard','free'),(1,'A50','standard','free');

-- ─────────────────────────────────────────
-- Spots — Level 2 (50 spots: B01–B50)
-- ─────────────────────────────────────────
INSERT INTO spots (level_id, code, type, status) VALUES
(2,'B01','handicap','free'),(2,'B02','handicap','free'),
(2,'B03','vip','free'),(2,'B04','vip','free'),(2,'B05','vip','free'),
(2,'B06','standard','free'),(2,'B07','standard','free'),(2,'B08','standard','free'),
(2,'B09','standard','free'),(2,'B10','standard','free'),(2,'B11','standard','free'),
(2,'B12','standard','free'),(2,'B13','standard','free'),(2,'B14','standard','free'),
(2,'B15','standard','free'),(2,'B16','standard','free'),(2,'B17','standard','free'),
(2,'B18','standard','free'),(2,'B19','standard','free'),(2,'B20','standard','free'),
(2,'B21','standard','free'),(2,'B22','standard','free'),(2,'B23','standard','free'),
(2,'B24','standard','free'),(2,'B25','standard','free'),(2,'B26','standard','free'),
(2,'B27','standard','free'),(2,'B28','standard','free'),(2,'B29','standard','free'),
(2,'B30','standard','free'),(2,'B31','standard','free'),(2,'B32','standard','free'),
(2,'B33','standard','free'),(2,'B34','standard','free'),(2,'B35','standard','free'),
(2,'B36','standard','free'),(2,'B37','standard','free'),(2,'B38','standard','free'),
(2,'B39','standard','free'),(2,'B40','standard','free'),(2,'B41','standard','free'),
(2,'B42','standard','free'),(2,'B43','standard','free'),(2,'B44','standard','free'),
(2,'B45','standard','free'),(2,'B46','standard','free'),(2,'B47','standard','free'),
(2,'B48','standard','free'),(2,'B49','standard','free'),(2,'B50','standard','free');

-- ─────────────────────────────────────────
-- Spots — Level -1 (50 spots: C01–C50)
-- ─────────────────────────────────────────
INSERT INTO spots (level_id, code, type, status) VALUES
(3,'C01','handicap','free'),(3,'C02','handicap','free'),
(3,'C03','vip','free'),(3,'C04','vip','free'),(3,'C05','vip','free'),
(3,'C06','standard','free'),(3,'C07','standard','free'),(3,'C08','standard','free'),
(3,'C09','standard','free'),(3,'C10','standard','free'),(3,'C11','standard','free'),
(3,'C12','standard','free'),(3,'C13','standard','free'),(3,'C14','standard','free'),
(3,'C15','standard','free'),(3,'C16','standard','free'),(3,'C17','standard','free'),
(3,'C18','standard','free'),(3,'C19','standard','free'),(3,'C20','standard','free'),
(3,'C21','standard','free'),(3,'C22','standard','free'),(3,'C23','standard','free'),
(3,'C24','standard','free'),(3,'C25','standard','free'),(3,'C26','standard','free'),
(3,'C27','standard','free'),(3,'C28','standard','free'),(3,'C29','standard','free'),
(3,'C30','standard','free'),(3,'C31','standard','free'),(3,'C32','standard','free'),
(3,'C33','standard','free'),(3,'C34','standard','free'),(3,'C35','standard','free'),
(3,'C36','standard','free'),(3,'C37','standard','free'),(3,'C38','standard','free'),
(3,'C39','standard','free'),(3,'C40','standard','free'),(3,'C41','standard','free'),
(3,'C42','standard','free'),(3,'C43','standard','free'),(3,'C44','standard','free'),
(3,'C45','standard','free'),(3,'C46','standard','free'),(3,'C47','standard','free'),
(3,'C48','standard','free'),(3,'C49','standard','free'),(3,'C50','standard','free');

-- ─────────────────────────────────────────
-- Subscribers
-- ─────────────────────────────────────────
INSERT INTO subscribers (user_id, full_name, email, phone, vehicle_plate, address, notes) VALUES
(4, 'Karim Alaoui',   'karim@example.com',   '+212 661-234567', '12345-A-1', '15 Rue Ibn Batouta, Casablanca',  'Regular client'),
(5, 'Fatima Zahra',   'fatima@example.com',  '+212 662-345678', '67890-B-2', '7 Avenue Mohammed V, Rabat',      NULL),
(6, 'Youssef Benali', 'youssef@example.com', '+212 663-456789', '11111-C-3', '22 Boulevard Zerktouni, Casablanca', 'VIP client'),
(7, 'Sara Idrissi',   'sara@example.com',    '+212 664-567890', '22222-D-4', '5 Rue Tarik Ibn Ziad, Fes',       NULL),
(8, 'Omar Tazi',      'omar@example.com',    '+212 665-678901', '33333-E-5', '10 Avenue Hassan II, Marrakech',  'Prefers underground');

-- ─────────────────────────────────────────
-- Update spots status for subscriptions
-- ─────────────────────────────────────────
UPDATE spots SET status = 'reserved', vehicle_plate = '12345-A-1' WHERE code = 'A06';
UPDATE spots SET status = 'reserved', vehicle_plate = '67890-B-2' WHERE code = 'A07';
UPDATE spots SET status = 'reserved', vehicle_plate = '11111-C-3' WHERE code = 'C03';
UPDATE spots SET status = 'reserved', vehicle_plate = '22222-D-4' WHERE code = 'B10';
UPDATE spots SET status = 'reserved', vehicle_plate = '33333-E-5' WHERE code = 'C06';

-- ─────────────────────────────────────────
-- Subscriptions
-- ─────────────────────────────────────────
INSERT INTO subscriptions (subscriber_id, spot_id, type, price, start_date, end_date, status, created_by) VALUES
(1, (SELECT id FROM spots WHERE code='A06'), 'monthly',   350.00, '2026-05-01', '2026-05-31', 'active',  1),
(2, (SELECT id FROM spots WHERE code='A07'), 'quarterly', 950.00, '2026-04-01', '2026-06-30', 'active',  1),
(3, (SELECT id FROM spots WHERE code='C03'), 'annual',   3500.00, '2026-01-01', '2026-12-31', 'active',  2),
(4, (SELECT id FROM spots WHERE code='B10'), 'monthly',   350.00, '2026-05-01', '2026-05-31', 'active',  3),
(5, (SELECT id FROM spots WHERE code='C06'), 'quarterly', 950.00, '2026-03-01', '2026-05-31', 'active',  1);

-- ─────────────────────────────────────────
-- Payments (10 records)
-- ─────────────────────────────────────────
INSERT INTO payments (subscription_id, amount, method, status, invoice_number, paid_at, recorded_by) VALUES
(1, 350.00, 'cash',     'paid',    'INV-2026-0001', '2026-05-01 10:15:00', 1),
(2, 950.00, 'card',     'paid',    'INV-2026-0002', '2026-04-01 09:30:00', 1),
(3, 3500.00,'transfer', 'paid',    'INV-2026-0003', '2026-01-02 11:00:00', 2),
(4, 350.00, 'cash',     'paid',    'INV-2026-0004', '2026-05-02 14:20:00', 3),
(5, 950.00, 'card',     'paid',    'INV-2026-0005', '2026-03-01 08:45:00', 1),
(1, 350.00, 'cash',     'pending', NULL,             NULL,                  1),
(2, 950.00, 'transfer', 'pending', NULL,             NULL,                  1),
(3, 350.00, 'cash',     'failed',  NULL,             NULL,                  2),
(4, 350.00, 'card',     'paid',    'INV-2026-0006', '2026-04-02 16:00:00', 3),
(5, 950.00, 'cash',     'pending', NULL,             NULL,                  1);

-- ─────────────────────────────────────────
-- Sessions (hourly parking)
-- ─────────────────────────────────────────
INSERT INTO sessions (spot_id, vehicle_plate, entry_time, exit_time, duration_minutes, amount_charged, paid) VALUES
((SELECT id FROM spots WHERE code='A08'), 'TMP-001', '2026-05-30 08:00:00', '2026-05-30 10:30:00', 150, 37.50, 1),
((SELECT id FROM spots WHERE code='A09'), 'TMP-002', '2026-05-30 09:15:00', '2026-05-30 11:00:00', 105, 26.25, 1),
((SELECT id FROM spots WHERE code='A10'), 'TMP-003', '2026-05-30 10:00:00', NULL,                  NULL, NULL,  0),
((SELECT id FROM spots WHERE code='B06'), 'TMP-004', '2026-05-29 14:00:00', '2026-05-29 16:00:00', 120, 30.00, 1),
((SELECT id FROM spots WHERE code='B07'), 'TMP-005', '2026-05-29 08:30:00', '2026-05-29 09:30:00', 60,  15.00, 0);

-- Update spot status for active session
UPDATE spots SET status='occupied', vehicle_plate='TMP-003' WHERE code='A10';

-- ─────────────────────────────────────────
-- Activity Log (initial entries)
-- ─────────────────────────────────────────
INSERT INTO activity_log (user_id, action, target_table, target_id, details, ip_address) VALUES
(1, 'create', 'subscriptions', 1, 'Created monthly subscription for Karim Alaoui on spot A06', '127.0.0.1'),
(1, 'create', 'subscriptions', 2, 'Created quarterly subscription for Fatima Zahra on spot A07', '127.0.0.1'),
(2, 'create', 'subscriptions', 3, 'Created annual subscription for Youssef Benali on spot C03', '127.0.0.1'),
(3, 'create', 'subscriptions', 4, 'Created monthly subscription for Sara Idrissi on spot B10', '127.0.0.1'),
(1, 'create', 'subscriptions', 5, 'Created quarterly subscription for Omar Tazi on spot C06', '127.0.0.1'),
(1, 'create', 'payments', 1, 'Recorded payment INV-2026-0001 — 350.00 MAD cash', '127.0.0.1'),
(1, 'create', 'payments', 2, 'Recorded payment INV-2026-0002 — 950.00 MAD card', '127.0.0.1'),
(2, 'create', 'payments', 3, 'Recorded payment INV-2026-0003 — 3500.00 MAD transfer', '127.0.0.1'),
(3, 'create', 'payments', 4, 'Recorded payment INV-2026-0004 — 350.00 MAD cash', '127.0.0.1'),
(1, 'create', 'sessions',  1, 'Registered entry for TMP-001 on spot A08', '127.0.0.1');

SET FOREIGN_KEY_CHECKS = 1;
