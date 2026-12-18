<?php
/*
 * Car Rental System - PHP API backend
 * XAMPP: place this file in C:\xampp\htdocs\CarRental\api.php
 * Database: car_rental (import the supplied DDL and DML first)
 * Test: http://localhost/CarRental/index.php?action=health
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
session_start();
header('Content-Type: application/json; charset=utf-8');

$host = 'localhost';
$dbUser = 'root';
$dbPassword = ''; // Change if your MySQL root account has a password.
$dbName = 'car_rental';

try {
    $conn = new mysqli($host, $dbUser, $dbPassword, $dbName);
    $conn->set_charset('utf8mb4');
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed. Check XAMPP/MySQL credentials.', 'details' => $e->getMessage()]);
    exit;
}

function respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function input() {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    return is_array($json) ? $json : $_POST;
}
function required_fields($data, $fields) {
    foreach ($fields as $field) {
        if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
            respond(['success' => false, 'message' => "Missing required field: $field"], 422);
        }
    }
}
function run_query($conn, $sql, $types = '', $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $bind = [$types];
        foreach ($params as $key => $value) $bind[] = &$params[$key];
        call_user_func_array([$stmt, 'bind_param'], $bind);
    }
    $stmt->execute();
    return $stmt;
}
function current_customer_id() {
    if (empty($_SESSION['customer_id'])) respond(['success' => false, 'message' => 'Please log in first.'], 401);
    return (int)$_SESSION['customer_id'];
}
function valid_date_range($start, $end) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $end < $start) {
        respond(['success' => false, 'message' => 'Invalid date range. Use YYYY-MM-DD and ensure end_date is not before start_date.'], 422);
    }
}

$data = input();
$action = $_GET['action'] ?? $data['action'] ?? '';

if ($action !== '') {
try {
    switch ($action) {
        // 1) CONNECTION TEST
        case 'health':
            $counts = [];
            foreach (['office','car_model','car','customer','reservation','payment'] as $table) {
                $res = $conn->query("SELECT COUNT(*) AS total FROM `$table`")->fetch_assoc();
                $counts[$table] = (int)$res['total'];
            }
            respond(['success' => true, 'message' => 'PHP is connected to car_rental.', 'database' => $dbName, 'counts' => $counts]);

        // 2) BASIC LOOKUPS
        case 'offices':
            $result = $conn->query('SELECT office_id, name, country, city, address, phone FROM office ORDER BY city');
            respond(['success' => true, 'data' => $result->fetch_all(MYSQLI_ASSOC)]);

        case 'models':
            $result = $conn->query('SELECT model_id, brand, model_name, body_type, transmission, fuel_type, seats, daily_rate FROM car_model ORDER BY brand, model_name');
            respond(['success' => true, 'data' => $result->fetch_all(MYSQLI_ASSOC)]);

        // 3) CUSTOMER REGISTER / LOGIN / LOGOUT / SESSION
        case 'register':
            required_fields($data, ['first_name','last_name','email','password','national_id']);
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) respond(['success'=>false,'message'=>'Invalid email address.'], 422);
            if (strlen($data['password']) < 6) respond(['success'=>false,'message'=>'Password must be at least 6 characters.'], 422);
            $hash = password_hash($data['password'], PASSWORD_DEFAULT);
            run_query($conn, 'INSERT INTO customer (first_name,last_name,email,password_hash,phone,national_id,license_no,address) VALUES (?,?,?,?,?,?,?,?)', 'ssssssss', [
                $data['first_name'],$data['last_name'],$data['email'],$hash,$data['phone'] ?? null,$data['national_id'],$data['license_no'] ?? null,$data['address'] ?? null
            ]);
            respond(['success'=>true,'message'=>'Customer account created.','customer_id'=>$conn->insert_id], 201);

        case 'login':
            required_fields($data, ['email','password']);
            $stmt = run_query($conn, 'SELECT customer_id, first_name, last_name, email, password_hash FROM customer WHERE email = ?', 's', [$data['email']]);
            $customer = $stmt->get_result()->fetch_assoc();
            if (!$customer || !password_verify($data['password'], $customer['password_hash'])) respond(['success'=>false,'message'=>'Incorrect email or password.'], 401);
            session_regenerate_id(true);
            $_SESSION['customer_id'] = (int)$customer['customer_id'];
            unset($customer['password_hash']);
            respond(['success'=>true,'message'=>'Login successful.','customer'=>$customer]);

        case 'me':
            $id = current_customer_id();
            $stmt = run_query($conn, 'SELECT customer_id,first_name,last_name,email,phone,national_id,license_no,address,created_at FROM customer WHERE customer_id=?', 'i', [$id]);
            respond(['success'=>true,'customer'=>$stmt->get_result()->fetch_assoc()]);

        case 'logout':
            $_SESSION = [];
            session_destroy();
            respond(['success'=>true,'message'=>'Logged out.']);

        // 4) CARS: LIST / FILTER / ADD / UPDATE STATUS
        case 'cars':
            $sql = "SELECT c.car_id,c.plate_id,c.year,c.color,c.mileage,c.status,cm.brand,cm.model_name,cm.body_type,cm.transmission,cm.fuel_type,cm.seats,cm.daily_rate,o.office_id,o.name AS office_name,o.city FROM car c JOIN car_model cm ON c.model_id=cm.model_id JOIN office o ON c.office_id=o.office_id WHERE 1=1";
            $types = ''; $params = [];
            foreach (['brand'=>'cm.brand','model_name'=>'cm.model_name','body_type'=>'cm.body_type','transmission'=>'cm.transmission','fuel_type'=>'cm.fuel_type','status'=>'c.status','city'=>'o.city'] as $key=>$column) {
                if (!empty($data[$key])) { $sql .= " AND $column = ?"; $types .= 's'; $params[] = $data[$key]; }
            }
            if (!empty($data['seats'])) { $sql .= ' AND cm.seats >= ?'; $types .= 'i'; $params[] = (int)$data['seats']; }
            if (isset($data['min_rate']) && $data['min_rate'] !== '') { $sql .= ' AND cm.daily_rate >= ?'; $types .= 'd'; $params[] = (float)$data['min_rate']; }
            if (isset($data['max_rate']) && $data['max_rate'] !== '') { $sql .= ' AND cm.daily_rate <= ?'; $types .= 'd'; $params[] = (float)$data['max_rate']; }
            if (!empty($data['year'])) { $sql .= ' AND c.year = ?'; $types .= 'i'; $params[] = (int)$data['year']; }
            if (!empty($data['start_date']) && !empty($data['end_date'])) {
                valid_date_range($data['start_date'], $data['end_date']);
                $sql .= " AND c.status <> 'out_of_service' AND NOT EXISTS (SELECT 1 FROM reservation r WHERE r.car_id=c.car_id AND r.status <> 'cancelled' AND r.start_date <= ? AND r.end_date >= ?)";
                $types .= 'ss'; $params[] = $data['end_date']; $params[] = $data['start_date'];
            }
            $sql .= ' ORDER BY cm.daily_rate ASC';
            $stmt = run_query($conn, $sql, $types, $params);
            respond(['success'=>true,'data'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);

        case 'add_car':
            required_fields($data, ['brand','model_name','body_type','transmission','fuel_type','seats','daily_rate','plate_id','office_id','year']);
            $allowedTransmission = ['manual','automatic'];
            $allowedFuel = ['petrol','diesel','hybrid','electric'];
            if (!in_array($data['transmission'],$allowedTransmission,true) || !in_array($data['fuel_type'],$allowedFuel,true)) respond(['success'=>false,'message'=>'Invalid transmission or fuel_type.'],422);
            $conn->begin_transaction();
            $modelStmt = run_query($conn, 'SELECT model_id FROM car_model WHERE brand=? AND model_name=?', 'ss', [$data['brand'],$data['model_name']]);
            $model = $modelStmt->get_result()->fetch_assoc();
            if ($model) {
                $modelId = (int)$model['model_id'];
            } else {
                // Insert the model only if this brand/model pair does not already exist.
                $insertModel = $conn->prepare('INSERT INTO car_model (brand,model_name,body_type,transmission,fuel_type,seats,daily_rate) VALUES (?,?,?,?,?,?,?)');
                $brand=$data['brand']; $modelName=$data['model_name']; $body=$data['body_type']; $trans=$data['transmission']; $fuel=$data['fuel_type']; $seats=(int)$data['seats']; $rate=(float)$data['daily_rate'];
                $insertModel->bind_param('sssssid', $brand,$modelName,$body,$trans,$fuel,$seats,$rate);
                $insertModel->execute(); $modelId=$conn->insert_id;
            }
            $insertCar = $conn->prepare("INSERT INTO car (plate_id,model_id,office_id,year,color,mileage,status) VALUES (?,?,?,?,?,?,'active')");
            $plate=$data['plate_id']; $office=(int)$data['office_id']; $year=(int)$data['year']; $color=$data['color'] ?? null; $mileage=(int)($data['mileage'] ?? 0);
            $insertCar->bind_param('siiisi',$plate,$modelId,$office,$year,$color,$mileage);
            $insertCar->execute(); $carId=$conn->insert_id;
            run_query($conn, "INSERT INTO car_status_history (car_id,status,start_time,end_time) VALUES (?,'active',NOW(),NULL)", 'i', [$carId]);
            $conn->commit();
            respond(['success'=>true,'message'=>'Car registered.','car_id'=>$carId],201);

        case 'update_car_status':
            required_fields($data, ['car_id','status']);
            if (!in_array($data['status'],['active','rented','out_of_service'],true)) respond(['success'=>false,'message'=>'Invalid car status.'],422);
            $conn->begin_transaction();
            $stmt=run_query($conn,'SELECT status FROM car WHERE car_id=? FOR UPDATE','i',[(int)$data['car_id']]);
            $car=$stmt->get_result()->fetch_assoc();
            if (!$car) { $conn->rollback(); respond(['success'=>false,'message'=>'Car not found.'],404); }
            if ($car['status'] !== $data['status']) {
                run_query($conn,'UPDATE car_status_history SET end_time=NOW() WHERE car_id=? AND end_time IS NULL','i',[(int)$data['car_id']]);
                run_query($conn,'UPDATE car SET status=? WHERE car_id=?','si',[$data['status'],(int)$data['car_id']]);
                run_query($conn,'INSERT INTO car_status_history (car_id,status,start_time,end_time) VALUES (?,?,NOW(),NULL)','is',[(int)$data['car_id'],$data['status']]);
            }
            $conn->commit();
            respond(['success'=>true,'message'=>'Car status updated.']);

        // 5) RESERVATIONS / PICKUP / RETURN / CANCEL
        case 'create_reservation':
            $customerId=current_customer_id();
            required_fields($data,['car_id','pickup_office_id','return_office_id','start_date','end_date']);
            valid_date_range($data['start_date'],$data['end_date']);
            $carId=(int)$data['car_id']; $pickup=(int)$data['pickup_office_id']; $return=(int)$data['return_office_id'];
            $conn->begin_transaction();
            $carStmt=run_query($conn,'SELECT c.status,cm.daily_rate FROM car c JOIN car_model cm ON c.model_id=cm.model_id WHERE c.car_id=? FOR UPDATE','i',[$carId]);
            $car=$carStmt->get_result()->fetch_assoc();
            if (!$car || $car['status']==='out_of_service') { $conn->rollback(); respond(['success'=>false,'message'=>'Car is unavailable.'],409); }
            $overlap=run_query($conn,"SELECT reservation_id FROM reservation WHERE car_id=? AND status <> 'cancelled' AND start_date <= ? AND end_date >= ? LIMIT 1",'iss',[$carId,$data['end_date'],$data['start_date']])->get_result()->fetch_assoc();
            if ($overlap) { $conn->rollback(); respond(['success'=>false,'message'=>'Car is already reserved for these dates.'],409); }
            $days=max(1,(int)$conn->query("SELECT DATEDIFF('".$conn->real_escape_string($data['end_date'])."','".$conn->real_escape_string($data['start_date'])."') AS days")->fetch_assoc()['days']);
            $total=$days*(float)$car['daily_rate'];
            $stmt=$conn->prepare("INSERT INTO reservation (customer_id,car_id,pickup_office_id,return_office_id,start_date,end_date,total_amount,status) VALUES (?,?,?,?,?,?,?,'reserved')");
            $stmt->bind_param('iiiissd',$customerId,$carId,$pickup,$return,$data['start_date'],$data['end_date'],$total); $stmt->execute(); $reservationId=$conn->insert_id;
            $conn->commit();
            respond(['success'=>true,'message'=>'Reservation created.','reservation_id'=>$reservationId,'rental_days'=>$days,'total_amount'=>$total],201);

        case 'my_reservations':
            $customerId=current_customer_id();
            $stmt=run_query($conn,'SELECT r.*,c.plate_id,cm.brand,cm.model_name,po.name AS pickup_office,ro.name AS return_office FROM reservation r JOIN car c ON r.car_id=c.car_id JOIN car_model cm ON c.model_id=cm.model_id JOIN office po ON r.pickup_office_id=po.office_id JOIN office ro ON r.return_office_id=ro.office_id WHERE r.customer_id=? ORDER BY r.reserved_at DESC','i',[$customerId]);
            respond(['success'=>true,'data'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);

        case 'pickup':
            required_fields($data,['reservation_id']); $customerId=current_customer_id(); $id=(int)$data['reservation_id'];
            $conn->begin_transaction();
            $stmt=run_query($conn,"SELECT car_id FROM reservation WHERE reservation_id=? AND customer_id=? AND status='reserved' FOR UPDATE",'ii',[$id,$customerId]);
            $row=$stmt->get_result()->fetch_assoc();
            if (!$row) { $conn->rollback(); respond(['success'=>false,'message'=>'Reservation not found or not in reserved status.'],404); }
            run_query($conn,"UPDATE reservation SET status='picked_up',picked_up_at=NOW() WHERE reservation_id=?",'i',[$id]);
            run_query($conn,"UPDATE car_status_history SET end_time=NOW() WHERE car_id=? AND end_time IS NULL",'i',[(int)$row['car_id']]);
            run_query($conn,"UPDATE car SET status='rented' WHERE car_id=?",'i',[(int)$row['car_id']]);
            run_query($conn,"INSERT INTO car_status_history (car_id,status,start_time,end_time) VALUES (?,'rented',NOW(),NULL)",'i',[(int)$row['car_id']]);
            $conn->commit(); respond(['success'=>true,'message'=>'Car pickup recorded.']);

        case 'return_car':
            required_fields($data,['reservation_id']); $customerId=current_customer_id(); $id=(int)$data['reservation_id'];
            $conn->begin_transaction();
            $stmt=run_query($conn,"SELECT car_id FROM reservation WHERE reservation_id=? AND customer_id=? AND status='picked_up' FOR UPDATE",'ii',[$id,$customerId]);
            $row=$stmt->get_result()->fetch_assoc();
            if (!$row) { $conn->rollback(); respond(['success'=>false,'message'=>'Reservation not found or car has not been picked up.'],404); }
            run_query($conn,"UPDATE reservation SET status='returned',returned_at=NOW() WHERE reservation_id=?",'i',[$id]);
            run_query($conn,"UPDATE car_status_history SET end_time=NOW() WHERE car_id=? AND end_time IS NULL",'i',[(int)$row['car_id']]);
            run_query($conn,"UPDATE car SET status='active' WHERE car_id=?",'i',[(int)$row['car_id']]);
            run_query($conn,"INSERT INTO car_status_history (car_id,status,start_time,end_time) VALUES (?,'active',NOW(),NULL)",'i',[(int)$row['car_id']]);
            $conn->commit(); respond(['success'=>true,'message'=>'Car return recorded.']);

        case 'cancel_reservation':
            required_fields($data,['reservation_id']); $customerId=current_customer_id();
            $stmt=run_query($conn,"UPDATE reservation SET status='cancelled' WHERE reservation_id=? AND customer_id=? AND status='reserved'",'ii',[(int)$data['reservation_id'],$customerId]);
            if ($stmt->affected_rows===0) respond(['success'=>false,'message'=>'Reservation not found or cannot be cancelled.'],404);
            respond(['success'=>true,'message'=>'Reservation cancelled.']);

        // 6) PAYMENTS
        case 'add_payment':
            $customerId=current_customer_id(); required_fields($data,['reservation_id','amount','method']);
            if (!in_array($data['method'],['cash','card','online'],true)) respond(['success'=>false,'message'=>'Invalid payment method.'],422);
            $stmt=run_query($conn,'SELECT reservation_id FROM reservation WHERE reservation_id=? AND customer_id=?','ii',[(int)$data['reservation_id'],$customerId]);
            if (!$stmt->get_result()->fetch_assoc()) respond(['success'=>false,'message'=>'Reservation not found.'],404);
            $amount=(float)$data['amount']; if ($amount<=0) respond(['success'=>false,'message'=>'Payment amount must be greater than zero.'],422);
            run_query($conn,"INSERT INTO payment (reservation_id,amount,method,status) VALUES (?,?,?,'paid')",'ids',[(int)$data['reservation_id'],$amount,$data['method']]);
            respond(['success'=>true,'message'=>'Payment recorded.','payment_id'=>$conn->insert_id],201);

        // 7) FOUR REQUIRED REPORTS
        case 'report_reservations_period':
            required_fields($data,['start_date','end_date']); valid_date_range($data['start_date'],$data['end_date']);
            $stmt=run_query($conn,'SELECT r.reservation_id,r.reserved_at,r.start_date,r.end_date,r.status,r.total_amount,cu.customer_id,cu.first_name,cu.last_name,cu.email,cu.phone,cu.national_id,c.plate_id,c.year,c.color,cm.brand,cm.model_name,cm.body_type,cm.transmission,cm.fuel_type,cm.seats,cm.daily_rate,po.name AS pickup_office,ro.name AS return_office FROM reservation r JOIN customer cu ON r.customer_id=cu.customer_id JOIN car c ON r.car_id=c.car_id JOIN car_model cm ON c.model_id=cm.model_id JOIN office po ON r.pickup_office_id=po.office_id JOIN office ro ON r.return_office_id=ro.office_id WHERE r.start_date <= ? AND r.end_date >= ? ORDER BY r.start_date','ss',[$data['end_date'],$data['start_date']]);
            respond(['success'=>true,'data'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);

        case 'report_car_status_date':
            required_fields($data,['date']);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$data['date'])) respond(['success'=>false,'message'=>'Date must use YYYY-MM-DD.'],422);
            $point=$data['date'].' 23:59:59';
            $stmt=run_query($conn,'SELECT c.car_id,c.plate_id,cm.brand,cm.model_name,o.name AS office_name,h.status,h.start_time,h.end_time FROM car c JOIN car_model cm ON c.model_id=cm.model_id JOIN office o ON c.office_id=o.office_id LEFT JOIN car_status_history h ON h.car_id=c.car_id AND ? >= h.start_time AND (? < h.end_time OR h.end_time IS NULL) ORDER BY c.car_id','ss',[$point,$point]);
            respond(['success'=>true,'data'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);

        case 'report_customer_reservations':
            required_fields($data,['customer_id']);
            $stmt=run_query($conn,'SELECT cu.customer_id,cu.first_name,cu.last_name,cu.email,cu.phone,cu.national_id,r.reservation_id,r.start_date,r.end_date,r.status,r.total_amount,cm.brand,cm.model_name,c.plate_id FROM customer cu JOIN reservation r ON cu.customer_id=r.customer_id JOIN car c ON r.car_id=c.car_id JOIN car_model cm ON c.model_id=cm.model_id WHERE cu.customer_id=? ORDER BY r.start_date DESC','i',[(int)$data['customer_id']]);
            respond(['success'=>true,'data'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);

        case 'report_daily_payments':
            required_fields($data,['start_date','end_date']); valid_date_range($data['start_date'],$data['end_date']);
            $stmt=run_query($conn,"SELECT DATE(p.payment_date) AS payment_day,COUNT(*) AS payment_count,SUM(p.amount) AS daily_total FROM payment p WHERE p.payment_date >= ? AND p.payment_date < DATE_ADD(?,INTERVAL 1 DAY) AND p.status='paid' GROUP BY DATE(p.payment_date) ORDER BY payment_day",'ss',[$data['start_date'],$data['end_date']]);
            respond(['success'=>true,'data'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);

        // EXTRA SQL EXAMPLES: GROUP BY / HAVING / UNION / SUBQUERY
        case 'report_office_summary':
            $sql="SELECT o.office_id,o.name,COUNT(c.car_id) AS car_count FROM office o LEFT JOIN car c ON o.office_id=c.office_id GROUP BY o.office_id,o.name HAVING COUNT(c.car_id)>=? ORDER BY car_count DESC";
            $minimum=(int)($data['minimum_cars'] ?? 0);
            $stmt=run_query($conn,$sql,'i',[$minimum]);
            respond(['success'=>true,'data'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);

        case 'report_price_above_average':
            $sql='SELECT model_id,brand,model_name,daily_rate FROM car_model WHERE daily_rate > (SELECT AVG(daily_rate) FROM car_model) ORDER BY daily_rate DESC';
            respond(['success'=>true,'data'=>$conn->query($sql)->fetch_all(MYSQLI_ASSOC)]);

        case 'report_active_and_unavailable_cars':
            $sql="SELECT c.plate_id,cm.brand,cm.model_name,'active' AS category FROM car c JOIN car_model cm ON c.model_id=cm.model_id WHERE c.status='active' UNION SELECT c.plate_id,cm.brand,cm.model_name,'unavailable' AS category FROM car c JOIN car_model cm ON c.model_id=cm.model_id WHERE c.status='out_of_service' ORDER BY category,plate_id";
            respond(['success'=>true,'data'=>$conn->query($sql)->fetch_all(MYSQLI_ASSOC)]);

        default:
            respond(['success'=>false,'message'=>'Unknown action. Try ?action=health, offices, models, cars, register, login, etc.'],404);
    }
} catch (mysqli_sql_exception $e) {
    if ($conn->errno) { try { $conn->rollback(); } catch (Throwable $ignored) {} }
    $message = $e->getMessage();
    $status = (str_contains($message,'Car is already reserved') || str_contains($message,'Duplicate entry')) ? 409 : 400;
    respond(['success'=>false,'message'=>$message],$status);
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    respond(['success'=>false,'message'=>'Server error: '.$e->getMessage()],500);
}
}
?>
