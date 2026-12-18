-- =====================================================================
--  Car Rental System - DML (sample data)
--  Introduction to Database Systems - Final Project
--  Run AFTER the DDL script. Order matters because of foreign keys:
--  office -> car_model -> car -> car_status_history -> customer
--  -> reservation -> payment
--
--  "Today" in this sample data is 2026-12-18.
--  All customers share the same password: "password"
--  (the hash below is a valid PHP password_hash / bcrypt output).
--  Reservations never overlap on the same car (except cancelled ones),
--  so the double-booking triggers accept every row.
-- =====================================================================

USE car_rental;

-- ---------------------------------------------------------------------
-- 1. OFFICE
-- ---------------------------------------------------------------------
INSERT INTO office (office_id, name, country, city, address, phone) VALUES
(1, 'Alexandria Main Office', 'Egypt', 'Alexandria',    '25 Corniche St, Smouha',        '034200001'),
(2, 'Cairo Downtown Office',  'Egypt', 'Cairo',         '10 Tahrir Square',               '022500002'),
(3, 'Sharm Airport Office',   'Egypt', 'Sharm El Sheikh','Sharm El Sheikh Intl Airport', '069360003'),
(4, 'Hurghada Marina Office', 'Egypt', 'Hurghada',      'Sheraton Rd, Marina District',   '065340004');

-- ---------------------------------------------------------------------
-- 2. CAR_MODEL
-- ---------------------------------------------------------------------
INSERT INTO car_model (model_id, brand, model_name, body_type, transmission, fuel_type, seats, daily_rate) VALUES
(1,  'Toyota',    'Corolla',       'sedan',     'automatic', 'petrol',   5,  700.00),
(2,  'Hyundai',   'Elantra',       'sedan',     'automatic', 'petrol',   5,  750.00),
(3,  'Kia',       'Sportage',      'SUV',       'automatic', 'petrol',   5, 1100.00),
(4,  'Nissan',    'Sunny',         'sedan',     'manual',    'petrol',   5,  450.00),
(5,  'Chevrolet', 'Optra',         'sedan',     'manual',    'petrol',   5,  400.00),
(6,  'Mercedes',  'C200',          'sedan',     'automatic', 'petrol',   5, 2200.00),
(7,  'Toyota',    'Hiace',         'van',       'manual',    'diesel',  14, 1500.00),
(8,  'Tesla',     'Model 3',       'sedan',     'automatic', 'electric', 5, 2500.00),
(9,  'Toyota',    'Yaris',         'hatchback', 'manual',    'petrol',   5,  380.00),
(10, 'Toyota',    'Corolla Cross', 'SUV',       'automatic', 'hybrid',   5, 1300.00);

-- ---------------------------------------------------------------------
-- 3. CAR
--    status here = CURRENT status (must match the open row in history)
-- ---------------------------------------------------------------------
INSERT INTO car (car_id, plate_id, model_id, office_id, year, color, mileage, status) VALUES
(1,  'ALX-1001', 1,  1, 2022, 'White',  45200, 'active'),
(2,  'ALX-1002', 2,  1, 2023, 'Black',  28100, 'rented'),
(3,  'ALX-1003', 3,  1, 2023, 'Silver', 31500, 'active'),
(4,  'ALX-1004', 4,  1, 2021, 'Grey',   67800, 'out_of_service'),
(5,  'CAI-2001', 5,  2, 2020, 'White',  98000, 'active'),
(6,  'CAI-2002', 6,  2, 2024, 'Black',  12400, 'rented'),
(7,  'CAI-2003', 7,  2, 2022, 'White',  54300, 'active'),
(8,  'CAI-2004', 8,  2, 2024, 'Red',     9800, 'active'),
(9,  'SSH-3001', 9,  3, 2023, 'Blue',   22100, 'active'),
(10, 'SSH-3002', 3,  3, 2022, 'White',  48900, 'rented'),
(11, 'SSH-3003', 10, 3, 2024, 'Grey',   15600, 'active'),
(12, 'HRG-4001', 1,  4, 2021, 'Silver', 72300, 'active'),
(13, 'HRG-4002', 4,  4, 2022, 'White',  59000, 'out_of_service'),
(14, 'HRG-4003', 2,  4, 2023, 'Blue',   33700, 'active');

-- ---------------------------------------------------------------------
-- 4. CAR_STATUS_HISTORY  (end_time NULL = current status)
-- ---------------------------------------------------------------------
INSERT INTO car_status_history (car_id, status, start_time, end_time) VALUES
-- car 1
(1,  'active',         '2026-01-01 00:00:00', '2026-10-05 10:00:00'),
(1,  'rented',         '2026-10-05 10:00:00', '2026-10-08 12:00:00'),
(1,  'active',         '2026-10-08 12:00:00', NULL),
-- car 2
(2,  'active',         '2026-01-01 00:00:00', '2026-11-10 09:00:00'),
(2,  'rented',         '2026-11-10 09:00:00', '2026-11-14 11:00:00'),
(2,  'active',         '2026-11-14 11:00:00', '2026-12-16 10:00:00'),
(2,  'rented',         '2026-12-16 10:00:00', NULL),
-- car 3
(3,  'active',         '2026-01-01 00:00:00', '2026-11-20 10:00:00'),
(3,  'rented',         '2026-11-20 10:00:00', '2026-11-23 12:00:00'),
(3,  'active',         '2026-11-23 12:00:00', NULL),
-- car 4
(4,  'active',         '2026-01-01 00:00:00', '2026-12-01 08:00:00'),
(4,  'out_of_service', '2026-12-01 08:00:00', NULL),
-- car 5
(5,  'active',         '2026-01-01 00:00:00', '2026-11-25 09:00:00'),
(5,  'rented',         '2026-11-25 09:00:00', '2026-11-27 17:00:00'),
(5,  'active',         '2026-11-27 17:00:00', NULL),
-- car 6
(6,  'active',         '2026-01-01 00:00:00', '2026-12-15 09:30:00'),
(6,  'rented',         '2026-12-15 09:30:00', NULL),
-- cars 7, 8, 9, 11 (always active)
(7,  'active',         '2026-01-01 00:00:00', NULL),
(8,  'active',         '2026-01-01 00:00:00', NULL),
(9,  'active',         '2026-01-01 00:00:00', NULL),
-- car 10
(10, 'active',         '2026-01-01 00:00:00', '2026-12-17 11:00:00'),
(10, 'rented',         '2026-12-17 11:00:00', NULL),
(11, 'active',         '2026-01-01 00:00:00', NULL),
-- car 12
(12, 'active',         '2026-01-01 00:00:00', '2026-11-01 10:00:00'),
(12, 'rented',         '2026-11-01 10:00:00', '2026-11-04 14:00:00'),
(12, 'active',         '2026-11-04 14:00:00', NULL),
-- car 13
(13, 'active',         '2026-01-01 00:00:00', '2026-11-15 08:00:00'),
(13, 'out_of_service', '2026-11-15 08:00:00', NULL),
-- car 14
(14, 'active',         '2026-01-01 00:00:00', '2026-12-10 10:00:00'),
(14, 'rented',         '2026-12-10 10:00:00', '2026-12-13 16:00:00'),
(14, 'active',         '2026-12-13 16:00:00', NULL);

-- ---------------------------------------------------------------------
-- 5. CUSTOMER
--    password_hash = bcrypt hash of the word "password"
-- ---------------------------------------------------------------------
INSERT INTO customer (customer_id, first_name, last_name, email, password_hash, phone, national_id, license_no, address, created_at) VALUES
(1, 'Ahmed',   'Hassan',  'ahmed.hassan@example.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01012345678', '29801011234567', 'LIC-100001', 'Alexandria, Smouha',      '2026-01-15 10:00:00'),
(2, 'Mona',    'Ibrahim', 'mona.ibrahim@example.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01123456789', '29905151234568', 'LIC-100002', 'Cairo, Nasr City',        '2026-02-03 11:30:00'),
(3, 'Omar',    'Khaled',  'omar.khaled@example.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01234567890', '29503201234569', 'LIC-100003', 'Alexandria, Miami',       '2026-03-20 09:15:00'),
(4, 'Sara',    'Mostafa', 'sara.mostafa@example.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01098765432', '30001101234570', 'LIC-100004', 'Giza, Dokki',            '2026-04-08 14:45:00'),
(5, 'Youssef', 'Adel',    'youssef.adel@example.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01187654321', '29707251234571', 'LIC-100005', 'Cairo, Maadi',           '2026-05-12 16:20:00'),
(6, 'Nour',    'Salah',   'nour.salah@example.com',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01276543210', '30102141234572', 'LIC-100006', 'Sharm El Sheikh',        '2026-06-30 12:00:00'),
(7, 'Karim',   'Fathy',   'karim.fathy@example.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01055566677', '29609091234573', NULL,         'Hurghada, Al Ahyaa',     '2026-08-18 18:10:00'),
(8, 'Hana',    'Tarek',   'hana.tarek@example.com',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01166677788', '30008301234574', 'LIC-100008', 'Cairo, Heliopolis',      '2026-10-02 13:40:00');

-- ---------------------------------------------------------------------
-- 6. RESERVATION
--    total_amount = number of days (end - start) x model daily_rate
--    Cancelled reservations (14, 15) may overlap others: triggers skip them.
-- ---------------------------------------------------------------------
INSERT INTO reservation
(reservation_id, customer_id, car_id, pickup_office_id, return_office_id, reserved_at, start_date, end_date, picked_up_at, returned_at, total_amount, status) VALUES
-- finished rentals
(1,  1, 1,  1, 1, '2026-10-01 12:00:00', '2026-10-05', '2026-10-08', '2026-10-05 10:00:00', '2026-10-08 12:00:00', 2100.00, 'returned'),
(2,  2, 2,  1, 2, '2026-11-05 09:30:00', '2026-11-10', '2026-11-14', '2026-11-10 09:00:00', '2026-11-14 11:00:00', 3000.00, 'returned'),
(3,  3, 3,  1, 1, '2026-11-15 15:00:00', '2026-11-20', '2026-11-23', '2026-11-20 10:00:00', '2026-11-23 12:00:00', 3300.00, 'returned'),
(4,  4, 5,  2, 2, '2026-11-20 10:20:00', '2026-11-25', '2026-11-27', '2026-11-25 09:00:00', '2026-11-27 17:00:00',  800.00, 'returned'),
(12, 4, 12, 4, 4, '2026-10-28 17:00:00', '2026-11-01', '2026-11-04', '2026-11-01 10:00:00', '2026-11-04 14:00:00', 2100.00, 'returned'),
(13, 5, 14, 4, 4, '2026-12-05 11:00:00', '2026-12-10', '2026-12-13', '2026-12-10 10:00:00', '2026-12-13 16:00:00', 2250.00, 'returned'),
-- currently picked up (today = 2026-12-18)
(5,  5, 6,  2, 2, '2026-12-10 13:00:00', '2026-12-15', '2026-12-20', '2026-12-15 09:30:00', NULL, 11000.00, 'picked_up'),
(6,  1, 2,  1, 1, '2026-12-12 10:00:00', '2026-12-16', '2026-12-21', '2026-12-16 10:00:00', NULL,  3750.00, 'picked_up'),
(7,  6, 10, 3, 3, '2026-12-14 19:30:00', '2026-12-17', '2026-12-22', '2026-12-17 11:00:00', NULL,  5500.00, 'picked_up'),
-- upcoming
(8,  7, 9,  3, 3, '2026-12-18 09:00:00', '2026-12-24', '2026-12-28', NULL, NULL, 1520.00, 'reserved'),
(9,  8, 8,  2, 2, '2026-12-17 20:00:00', '2027-01-02', '2027-01-05', NULL, NULL, 7500.00, 'reserved'),
(10, 3, 1,  1, 1, '2026-12-12 14:00:00', '2026-12-26', '2026-12-30', NULL, NULL, 2800.00, 'reserved'),
(11, 2, 11, 3, 4, '2026-12-16 16:45:00', '2026-12-20', '2026-12-23', NULL, NULL, 3900.00, 'reserved'),
(16, 8, 3,  1, 1, '2026-12-18 08:30:00', '2026-12-30', '2027-01-03', NULL, NULL, 4400.00, 'reserved'),
(17, 1, 7,  2, 2, '2026-12-18 12:15:00', '2027-01-10', '2027-01-12', NULL, NULL, 3000.00, 'reserved'),
-- cancelled
(14, 6, 7,  2, 2, '2026-12-01 10:00:00', '2026-12-22', '2026-12-25', NULL, NULL, 4500.00, 'cancelled'),
(15, 7, 1,  1, 1, '2026-12-08 18:00:00', '2026-12-27', '2026-12-29', NULL, NULL, 1400.00, 'cancelled');

-- ---------------------------------------------------------------------
-- 7. PAYMENT
-- ---------------------------------------------------------------------
INSERT INTO payment (reservation_id, amount, payment_date, method, status) VALUES
(1,  2100.00, '2026-10-05 10:00:00', 'card',   'paid'),
(2,  3000.00, '2026-11-10 09:00:00', 'cash',   'paid'),
(3,  1500.00, '2026-11-18 12:00:00', 'online', 'paid'),
(3,  1800.00, '2026-11-23 12:00:00', 'card',   'paid'),
(4,   800.00, '2026-11-25 09:00:00', 'cash',   'paid'),
(5, 11000.00, '2026-12-15 09:30:00', 'card',   'paid'),
(6,  3750.00, '2026-12-14 10:00:00', 'online', 'paid'),
(7,  2000.00, '2026-12-17 11:00:00', 'cash',   'paid'),
(7,  3500.00, '2026-12-22 12:00:00', 'card',   'pending'),
(8,   500.00, '2026-12-18 09:05:00', 'online', 'paid'),
(9,  2000.00, '2026-12-17 20:10:00', 'card',   'paid'),
(10, 1000.00, '2026-12-12 14:10:00', 'online', 'paid'),
(11, 1000.00, '2026-12-20 10:00:00', 'cash',   'pending'),
(12, 2100.00, '2026-11-01 10:00:00', 'card',   'paid'),
(13, 2250.00, '2026-12-10 10:00:00', 'online', 'paid'),
(14, 1500.00, '2026-12-01 10:05:00', 'card',   'refunded'),
(15,  700.00, '2026-12-08 18:05:00', 'online', 'refunded'),
(16, 1100.00, '2026-12-18 08:35:00', 'card',   'paid');

-- =====================================================================
-- Quick sanity checks (optional)
-- =====================================================================
-- SELECT COUNT(*) FROM car;           -- 14
-- SELECT COUNT(*) FROM reservation;   -- 17
-- SELECT COUNT(*) FROM payment;       -- 18

-- Status of every car on a specific day (report example):
-- SELECT c.plate_id, h.status
-- FROM car c
-- JOIN car_status_history h ON h.car_id = c.car_id
-- WHERE '2026-11-12 12:00:00' >= h.start_time
--   AND (h.end_time IS NULL OR '2026-11-12 12:00:00' < h.end_time)
-- ORDER BY c.car_id;

-- Cars available for a date range (no active overlapping reservation):
-- SELECT c.car_id, c.plate_id
-- FROM car c
-- WHERE c.status <> 'out_of_service'
--   AND NOT EXISTS (
--     SELECT 1 FROM reservation r
--     WHERE r.car_id = c.car_id AND r.status <> 'cancelled'
--       AND r.start_date <= '2026-12-28' AND r.end_date >= '2026-12-24');
