<?php
/*
 * Car Rental System - simple PHP backend (one file)
 * Put it in:  C:\xampp\htdocs\CarRental\api.php
 * Test it:    http://localhost/CarRental/api.php?action=health
 *
 * The file has 3 parts:
 *   1. Connect to the database
 *   2. Small helper functions
 *   3. A switch that handles each action (login, cars, reservations, reports...)
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
session_start();
header('Content-Type: application/json; charset=utf-8');


// ====================== 1. CONNECT TO THE DATABASE ======================

try {
    $conn = new mysqli('localhost', 'root', '', 'car_rental'); // host, user, password, database
    $conn->set_charset('utf8mb4');
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed. Is MySQL running in XAMPP?']);
    exit;
}


// ========================= 2. HELPER FUNCTIONS ==========================

// Send a JSON answer to the browser and stop.
function respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Send an error answer. It also cancels any transaction that was started.
function fail($message, $status = 400) {
    global $conn;
    $conn->rollback();
    respond(['success' => false, 'message' => $message], $status);
}

// Check that all the required fields were sent.
function need($data, $fields) {
    foreach ($fields as $field) {
        if (!isset($data[$field]) || trim($data[$field]) === '') {
            fail("Missing required field: $field", 422);
        }
    }
}

// Run an SQL query safely. Use ? in the SQL and put the values in $params.
function query($sql, $params = []) {
    global $conn;
    $stmt = $conn->prepare($sql);
    if (count($params) > 0) {
        $stmt->execute($params);
    } else {
        $stmt->execute();
    }
    return $stmt;
}

// Run a SELECT and get ALL rows.
function get_rows($sql, $params = []) {
    return query($sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Run a SELECT and get ONE row (or null if nothing found).
function get_row($sql, $params = []) {
    return query($sql, $params)->get_result()->fetch_assoc();
}

// Return the logged-in customer's id, or stop with an error.
function login_required() {
    if (empty($_SESSION['customer_id'])) {
        fail('Please log in first.', 401);
    }
    return (int)$_SESSION['customer_id'];
}

// Check that both dates look like 2026-12-31 and that end is not before start.
function check_dates($start, $end) {
    $ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end);
    if (!$ok || $end < $start) {
        fail('Invalid date range. Use YYYY-MM-DD and make sure end_date is not before start_date.', 422);
    }
}

// Change a car's status and keep the status history table up to date.
function change_car_status($car_id, $new_status) {
    query('UPDATE car_status_history SET end_time = NOW() WHERE car_id = ? AND end_time IS NULL', [$car_id]);
    query('UPDATE car SET status = ? WHERE car_id = ?', [$new_status, $car_id]);
    query('INSERT INTO car_status_history (car_id, status, start_time, end_time) VALUES (?, ?, NOW(), NULL)', [$car_id, $new_status]);
}


// ============================ 3. THE ACTIONS ============================

// Read the data sent by the browser (JSON), and find out which action it wants.
$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}
$action = $_GET['action'] ?? $data['action'] ?? '';

try {
    switch ($action) {

        // ---------- Connection test ----------
        case 'health':
            $counts = [];
            foreach (['office', 'car_model', 'car', 'customer', 'reservation', 'payment'] as $table) {
                $row = get_row("SELECT COUNT(*) AS total FROM $table");
                $counts[$table] = (int)$row['total'];
            }
            respond(['success' => true, 'message' => 'PHP is connected to car_rental.', 'counts' => $counts]);
            break;

        // ---------- Offices and car models ----------
        case 'offices':
            $rows = get_rows('SELECT office_id, name, country, city, address, phone FROM office ORDER BY city');
            respond(['success' => true, 'data' => $rows]);
            break;

        case 'models':
            $rows = get_rows('SELECT model_id, brand, model_name, body_type, transmission, fuel_type, seats, daily_rate
                              FROM car_model ORDER BY brand, model_name');
            respond(['success' => true, 'data' => $rows]);
            break;

        // ---------- Customer account ----------
        case 'register':
            need($data, ['first_name', 'last_name', 'email', 'password', 'national_id']);
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                fail('Invalid email address.', 422);
            }
            if (strlen($data['password']) < 6) {
                fail('Password must be at least 6 characters.', 422);
            }
            $hash = password_hash($data['password'], PASSWORD_DEFAULT); // never store the real password
            query('INSERT INTO customer (first_name, last_name, email, password_hash, phone, national_id, license_no, address)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                  [$data['first_name'], $data['last_name'], $data['email'], $hash,
                   $data['phone'] ?? null, $data['national_id'], $data['license_no'] ?? null, $data['address'] ?? null]);
            respond(['success' => true, 'message' => 'Customer account created.', 'customer_id' => $conn->insert_id], 201);
            break;

        case 'login':
            need($data, ['email', 'password']);
            $customer = get_row('SELECT customer_id, first_name, last_name, email, password_hash FROM customer WHERE email = ?',
                                [$data['email']]);
            if (!$customer || !password_verify($data['password'], $customer['password_hash'])) {
                fail('Incorrect email or password.', 401);
            }
            $_SESSION['customer_id'] = (int)$customer['customer_id']; // this "remembers" the user
            unset($customer['password_hash']);
            respond(['success' => true, 'message' => 'Login successful.', 'customer' => $customer]);
            break;

        case 'me':
            $id = login_required();
            $customer = get_row('SELECT customer_id, first_name, last_name, email, phone, national_id, license_no, address, created_at
                                 FROM customer WHERE customer_id = ?', [$id]);
            respond(['success' => true, 'customer' => $customer]);
            break;

        case 'logout':
            session_destroy();
            respond(['success' => true, 'message' => 'Logged out.']);
            break;

        // ---------- Cars ----------
        case 'cars':
            // Start with all cars, then add one condition for every filter the user filled in.
            $sql = 'SELECT c.car_id, c.plate_id, c.year, c.color, c.mileage, c.status,
                           cm.brand, cm.model_name, cm.body_type, cm.transmission, cm.fuel_type, cm.seats, cm.daily_rate,
                           o.office_id, o.name AS office_name, o.city
                    FROM car c
                    JOIN car_model cm ON c.model_id = cm.model_id
                    JOIN office o ON c.office_id = o.office_id
                    WHERE 1 = 1';
            $params = [];

            if (!empty($data['brand']))        { $sql .= ' AND cm.brand = ?';        $params[] = $data['brand']; }
            if (!empty($data['model_name']))   { $sql .= ' AND cm.model_name = ?';   $params[] = $data['model_name']; }
            if (!empty($data['body_type']))    { $sql .= ' AND cm.body_type = ?';    $params[] = $data['body_type']; }
            if (!empty($data['transmission'])) { $sql .= ' AND cm.transmission = ?'; $params[] = $data['transmission']; }
            if (!empty($data['fuel_type']))    { $sql .= ' AND cm.fuel_type = ?';    $params[] = $data['fuel_type']; }
            if (!empty($data['status']))       { $sql .= ' AND c.status = ?';        $params[] = $data['status']; }
            if (!empty($data['city']))         { $sql .= ' AND o.city = ?';          $params[] = $data['city']; }
            if (!empty($data['seats']))        { $sql .= ' AND cm.seats >= ?';       $params[] = $data['seats']; }
            if (!empty($data['year']))         { $sql .= ' AND c.year = ?';          $params[] = $data['year']; }
            if (($data['min_rate'] ?? '') !== '') { $sql .= ' AND cm.daily_rate >= ?'; $params[] = $data['min_rate']; }
            if (($data['max_rate'] ?? '') !== '') { $sql .= ' AND cm.daily_rate <= ?'; $params[] = $data['max_rate']; }

            // If dates were chosen: show only cars with NO reservation overlapping those dates.
            if (!empty($data['start_date']) && !empty($data['end_date'])) {
                check_dates($data['start_date'], $data['end_date']);
                $sql .= " AND c.status <> 'out_of_service'
                          AND NOT EXISTS (SELECT 1 FROM reservation r
                                          WHERE r.car_id = c.car_id AND r.status <> 'cancelled'
                                          AND r.start_date <= ? AND r.end_date >= ?)";
                $params[] = $data['end_date'];
                $params[] = $data['start_date'];
            }

            $sql .= ' ORDER BY cm.daily_rate ASC';
            respond(['success' => true, 'data' => get_rows($sql, $params)]);
            break;

        case 'add_car':
            need($data, ['brand', 'model_name', 'body_type', 'transmission', 'fuel_type', 'seats', 'daily_rate', 'plate_id', 'office_id', 'year']);
            if (!in_array($data['transmission'], ['manual', 'automatic'])) {
                fail('Invalid transmission.', 422);
            }
            if (!in_array($data['fuel_type'], ['petrol', 'diesel', 'hybrid', 'electric'])) {
                fail('Invalid fuel type.', 422);
            }

            $conn->begin_transaction(); // so everything below is saved together, or not at all

            // Does this brand + model already exist? If not, create it.
            $model = get_row('SELECT model_id FROM car_model WHERE brand = ? AND model_name = ?', [$data['brand'], $data['model_name']]);
            if ($model) {
                $model_id = $model['model_id'];
            } else {
                query('INSERT INTO car_model (brand, model_name, body_type, transmission, fuel_type, seats, daily_rate)
                       VALUES (?, ?, ?, ?, ?, ?, ?)',
                      [$data['brand'], $data['model_name'], $data['body_type'], $data['transmission'],
                       $data['fuel_type'], $data['seats'], $data['daily_rate']]);
                $model_id = $conn->insert_id;
            }

            // Add the car itself, then its first status history row.
            query("INSERT INTO car (plate_id, model_id, office_id, year, color, mileage, status) VALUES (?, ?, ?, ?, ?, ?, 'active')",
                  [$data['plate_id'], $model_id, $data['office_id'], $data['year'], $data['color'] ?? null, $data['mileage'] ?? 0]);
            $car_id = $conn->insert_id;
            query("INSERT INTO car_status_history (car_id, status, start_time, end_time) VALUES (?, 'active', NOW(), NULL)", [$car_id]);

            $conn->commit();
            respond(['success' => true, 'message' => 'Car registered.', 'car_id' => $car_id], 201);
            break;

        case 'update_car_status':
            need($data, ['car_id', 'status']);
            if (!in_array($data['status'], ['active', 'rented', 'out_of_service'])) {
                fail('Invalid car status.', 422);
            }
            $conn->begin_transaction();
            $car = get_row('SELECT status FROM car WHERE car_id = ? FOR UPDATE', [$data['car_id']]);
            if (!$car) {
                fail('Car not found.', 404);
            }
            if ($car['status'] != $data['status']) {
                change_car_status($data['car_id'], $data['status']);
            }
            $conn->commit();
            respond(['success' => true, 'message' => 'Car status updated.']);
            break;

        // ---------- Reservations ----------
        case 'create_reservation':
            $customer_id = login_required();
            need($data, ['car_id', 'pickup_office_id', 'return_office_id', 'start_date', 'end_date']);
            check_dates($data['start_date'], $data['end_date']);

            $conn->begin_transaction();

            // Lock the car row so two people can't book it at the same moment.
            $car = get_row('SELECT c.status, cm.daily_rate FROM car c
                            JOIN car_model cm ON c.model_id = cm.model_id
                            WHERE c.car_id = ? FOR UPDATE', [$data['car_id']]);
            if (!$car || $car['status'] == 'out_of_service') {
                fail('Car is unavailable.', 409);
            }

            // Is the car already booked in these dates?
            $overlap = get_row("SELECT reservation_id FROM reservation
                                WHERE car_id = ? AND status <> 'cancelled' AND start_date <= ? AND end_date >= ? LIMIT 1",
                               [$data['car_id'], $data['end_date'], $data['start_date']]);
            if ($overlap) {
                fail('Car is already reserved for these dates.', 409);
            }

            // Number of days (at least 1) x price per day
            $days = (strtotime($data['end_date']) - strtotime($data['start_date'])) / 86400;
            if ($days < 1) {
                $days = 1;
            }
            $total = $days * $car['daily_rate'];

            query("INSERT INTO reservation (customer_id, car_id, pickup_office_id, return_office_id, start_date, end_date, total_amount, status)
                   VALUES (?, ?, ?, ?, ?, ?, ?, 'reserved')",
                  [$customer_id, $data['car_id'], $data['pickup_office_id'], $data['return_office_id'],
                   $data['start_date'], $data['end_date'], $total]);
            $reservation_id = $conn->insert_id;

            $conn->commit();
            respond(['success' => true, 'message' => 'Reservation created.', 'reservation_id' => $reservation_id,
                     'rental_days' => $days, 'total_amount' => $total], 201);
            break;

        case 'my_reservations':
            $customer_id = login_required();
            $rows = get_rows('SELECT r.*, c.plate_id, cm.brand, cm.model_name, po.name AS pickup_office, ro.name AS return_office
                              FROM reservation r
                              JOIN car c ON r.car_id = c.car_id
                              JOIN car_model cm ON c.model_id = cm.model_id
                              JOIN office po ON r.pickup_office_id = po.office_id
                              JOIN office ro ON r.return_office_id = ro.office_id
                              WHERE r.customer_id = ?
                              ORDER BY r.reserved_at DESC', [$customer_id]);
            respond(['success' => true, 'data' => $rows]);
            break;

        case 'pickup':
            need($data, ['reservation_id']);
            $customer_id = login_required();
            $conn->begin_transaction();
            $res = get_row("SELECT car_id FROM reservation WHERE reservation_id = ? AND customer_id = ? AND status = 'reserved' FOR UPDATE",
                           [$data['reservation_id'], $customer_id]);
            if (!$res) {
                fail('Reservation not found or not in reserved status.', 404);
            }
            query("UPDATE reservation SET status = 'picked_up', picked_up_at = NOW() WHERE reservation_id = ?", [$data['reservation_id']]);
            change_car_status($res['car_id'], 'rented');
            $conn->commit();
            respond(['success' => true, 'message' => 'Car pickup recorded.']);
            break;

        case 'return_car':
            need($data, ['reservation_id']);
            $customer_id = login_required();
            $conn->begin_transaction();
            $res = get_row("SELECT car_id FROM reservation WHERE reservation_id = ? AND customer_id = ? AND status = 'picked_up' FOR UPDATE",
                           [$data['reservation_id'], $customer_id]);
            if (!$res) {
                fail('Reservation not found or car has not been picked up.', 404);
            }
            query("UPDATE reservation SET status = 'returned', returned_at = NOW() WHERE reservation_id = ?", [$data['reservation_id']]);
            change_car_status($res['car_id'], 'active');
            $conn->commit();
            respond(['success' => true, 'message' => 'Car return recorded.']);
            break;

        case 'cancel_reservation':
            need($data, ['reservation_id']);
            $customer_id = login_required();
            $stmt = query("UPDATE reservation SET status = 'cancelled'
                           WHERE reservation_id = ? AND customer_id = ? AND status = 'reserved'",
                          [$data['reservation_id'], $customer_id]);
            if ($stmt->affected_rows == 0) {
                fail('Reservation not found or cannot be cancelled.', 404);
            }
            respond(['success' => true, 'message' => 'Reservation cancelled.']);
            break;

        // ---------- Payments ----------
        case 'add_payment':
            $customer_id = login_required();
            need($data, ['reservation_id', 'amount', 'method']);
            if (!in_array($data['method'], ['cash', 'card', 'online'])) {
                fail('Invalid payment method.', 422);
            }
            if ($data['amount'] <= 0) {
                fail('Payment amount must be greater than zero.', 422);
            }
            // The reservation must belong to the logged-in customer.
            $res = get_row('SELECT reservation_id FROM reservation WHERE reservation_id = ? AND customer_id = ?',
                           [$data['reservation_id'], $customer_id]);
            if (!$res) {
                fail('Reservation not found.', 404);
            }
            query("INSERT INTO payment (reservation_id, amount, method, status) VALUES (?, ?, ?, 'paid')",
                  [$data['reservation_id'], $data['amount'], $data['method']]);
            respond(['success' => true, 'message' => 'Payment recorded.', 'payment_id' => $conn->insert_id], 201);
            break;

        // ---------- The 4 required reports ----------

        // Report 1: all reservations that overlap a date period
        case 'report_reservations_period':
            need($data, ['start_date', 'end_date']);
            check_dates($data['start_date'], $data['end_date']);
            $rows = get_rows('SELECT r.reservation_id, r.reserved_at, r.start_date, r.end_date, r.status, r.total_amount,
                                     cu.customer_id, cu.first_name, cu.last_name, cu.email, cu.phone, cu.national_id,
                                     c.plate_id, c.year, c.color,
                                     cm.brand, cm.model_name, cm.body_type, cm.transmission, cm.fuel_type, cm.seats, cm.daily_rate,
                                     po.name AS pickup_office, ro.name AS return_office
                              FROM reservation r
                              JOIN customer cu ON r.customer_id = cu.customer_id
                              JOIN car c ON r.car_id = c.car_id
                              JOIN car_model cm ON c.model_id = cm.model_id
                              JOIN office po ON r.pickup_office_id = po.office_id
                              JOIN office ro ON r.return_office_id = ro.office_id
                              WHERE r.start_date <= ? AND r.end_date >= ?
                              ORDER BY r.start_date', [$data['end_date'], $data['start_date']]);
            respond(['success' => true, 'data' => $rows]);
            break;

        // Report 2: the status of every car on a chosen date
        case 'report_car_status_date':
            need($data, ['date']);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date'])) {
                fail('Date must use YYYY-MM-DD.', 422);
            }
            $point = $data['date'] . ' 23:59:59'; // end of that day
            $rows = get_rows('SELECT c.car_id, c.plate_id, cm.brand, cm.model_name, o.name AS office_name,
                                     h.status, h.start_time, h.end_time
                              FROM car c
                              JOIN car_model cm ON c.model_id = cm.model_id
                              JOIN office o ON c.office_id = o.office_id
                              LEFT JOIN car_status_history h ON h.car_id = c.car_id
                                   AND ? >= h.start_time AND (? < h.end_time OR h.end_time IS NULL)
                              ORDER BY c.car_id', [$point, $point]);
            respond(['success' => true, 'data' => $rows]);
            break;

        // Report 3: all reservations of one customer
        case 'report_customer_reservations':
            need($data, ['customer_id']);
            $rows = get_rows('SELECT cu.customer_id, cu.first_name, cu.last_name, cu.email, cu.phone, cu.national_id,
                                     r.reservation_id, r.start_date, r.end_date, r.status, r.total_amount,
                                     cm.brand, cm.model_name, c.plate_id
                              FROM customer cu
                              JOIN reservation r ON cu.customer_id = r.customer_id
                              JOIN car c ON r.car_id = c.car_id
                              JOIN car_model cm ON c.model_id = cm.model_id
                              WHERE cu.customer_id = ?
                              ORDER BY r.start_date DESC', [$data['customer_id']]);
            respond(['success' => true, 'data' => $rows]);
            break;

        // Report 4: payments grouped by day
        case 'report_daily_payments':
            need($data, ['start_date', 'end_date']);
            check_dates($data['start_date'], $data['end_date']);
            $rows = get_rows("SELECT DATE(payment_date) AS payment_day, COUNT(*) AS payment_count, SUM(amount) AS daily_total
                              FROM payment
                              WHERE payment_date >= ? AND payment_date < DATE_ADD(?, INTERVAL 1 DAY) AND status = 'paid'
                              GROUP BY DATE(payment_date)
                              ORDER BY payment_day", [$data['start_date'], $data['end_date']]);
            respond(['success' => true, 'data' => $rows]);
            break;

        // ---------- Extra SQL examples: GROUP BY + HAVING, subquery, UNION ----------
        case 'report_office_summary':
            $minimum = $data['minimum_cars'] ?? 0;
            $rows = get_rows('SELECT o.office_id, o.name, COUNT(c.car_id) AS car_count
                              FROM office o
                              LEFT JOIN car c ON o.office_id = c.office_id
                              GROUP BY o.office_id, o.name
                              HAVING COUNT(c.car_id) >= ?
                              ORDER BY car_count DESC', [$minimum]);
            respond(['success' => true, 'data' => $rows]);
            break;

        case 'report_price_above_average':
            $rows = get_rows('SELECT model_id, brand, model_name, daily_rate
                              FROM car_model
                              WHERE daily_rate > (SELECT AVG(daily_rate) FROM car_model)
                              ORDER BY daily_rate DESC');
            respond(['success' => true, 'data' => $rows]);
            break;

        case 'report_active_and_unavailable_cars':
            $rows = get_rows("SELECT c.plate_id, cm.brand, cm.model_name, 'active' AS category
                              FROM car c JOIN car_model cm ON c.model_id = cm.model_id
                              WHERE c.status = 'active'
                              UNION
                              SELECT c.plate_id, cm.brand, cm.model_name, 'unavailable' AS category
                              FROM car c JOIN car_model cm ON c.model_id = cm.model_id
                              WHERE c.status = 'out_of_service'
                              ORDER BY category, plate_id");
            respond(['success' => true, 'data' => $rows]);
            break;

        default:
            fail('Unknown action.', 404);
    }

} catch (mysqli_sql_exception $e) {
    // A database error happened (for example: duplicate email or plate number).
    if ($e->getCode() == 1062) {
        fail('This record already exists (duplicate email, national ID or plate).', 409);
    }
    fail('Database error: ' . $e->getMessage(), 400);
}
