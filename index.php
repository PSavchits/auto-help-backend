<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'vendor/autoload.php';
require_once 'config/Database.php';
require_once 'config/Auth.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

try {
    $conn = (new Database())->getConnection();
    
    sendNotificationEmails($conn);

    $requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $method = $_SERVER['REQUEST_METHOD'];
    $uriParts = explode('/', trim($requestUri, '/'));

    $resource = $uriParts[1] ?? '';
    $subresource = $uriParts[2] ?? '';
    $resourceId = null;
    if ($subresource && $subresource !== 'export') {
        $resourceId = is_numeric($subresource) ? (int)$subresource : null;
    }

    if ($resource === 'auth' && $method === 'POST' && $subresource === 'login') {
        handleLogin($conn);
        exit;
    }
    if ($resource === 'auth' && $method === 'POST' && $subresource === 'register') {
        handleRegister($conn);
        exit;
    }

    $userId = requireAuthAndGetUserId();

    switch ($resource) {
        case 'cars':
            handleCars($conn, $method, $userId, $resourceId);
            break;
        case 'expenses':
            handleExpenses($conn, $method, $userId, $_GET, $subresource, $resourceId);
            break;
        case 'statistics':
            handleStatistics($conn, $userId, $_GET);
            break;
        case 'notifications':
            handleNotifications($conn, $userId, $method);
            break;
        default:
            http_response_code(404);
            echo json_encode(['error' => 'Not Found']);
            break;
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal Server Error']);
}

function handleLogin($conn)
{
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    if (!$email || !$password) {
        http_response_code(400);
        echo json_encode(['error' => 'Email and password required']);
        return;
    }
    $stmt = $conn->prepare('SELECT id, password, name FROM users WHERE email = :email');
    $stmt->bindParam(':email', $email);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || !password_verify($password, $user['password'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid credentials']);
        return;
    }
    $token = createApiKeyForUser((int)$user['id']);
    echo json_encode(['token' => $token, 'user' => ['id' => (int)$user['id'], 'email' => $email, 'name' => $user['name']]]);
}

function handleRegister($conn)
{
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $name = trim($input['name'] ?? '');
    if (!$email || !$password) {
        http_response_code(400);
        echo json_encode(['error' => 'Email and password required']);
        return;
    }
    $hash = password_hash($password, PASSWORD_BCRYPT);
    try {
        $stmt = $conn->prepare('INSERT INTO users (email, password, name) VALUES (:email, :password, :name)');
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':password', $hash);
        $stmt->bindParam(':name', $name);
        $stmt->execute();
        http_response_code(201);
        echo json_encode(['message' => 'Registered']);
    } catch (Exception $e) {
        http_response_code(409);
        echo json_encode(['error' => 'Email already exists']);
    }
}

function handleCars($conn, $method, $userId, $carId = null)
{
    if ($method === 'GET') {
        if ($carId !== null) {
            $stmt = $conn->prepare('SELECT id, brand, model, year, initial_mileage, license_plate, photo FROM cars WHERE id = :id AND user_id = :user_id');
            $stmt->bindParam(':id', $carId, PDO::PARAM_INT);
            $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
            $stmt->execute();
            $car = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$car) {
                http_response_code(404);
                echo json_encode(['error' => 'Not Found']);
                return;
            }
            if ($car['photo']) {
                $car['photo'] = base64_encode($car['photo']);
            }
            echo json_encode($car);
            return;
        }
        $stmt = $conn->prepare('SELECT id, brand, model, year, initial_mileage, license_plate, photo FROM cars WHERE user_id = :user_id ORDER BY id DESC');
        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $cars = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cars as &$car) {
            if ($car['photo']) {
                $car['photo'] = base64_encode($car['photo']);
            }
        }
        echo json_encode($cars);
        return;
    }
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $brand = trim($input['brand'] ?? '');
        $model = trim($input['model'] ?? '');
        $year = isset($input['year']) ? (int)$input['year'] : null;
        $initial_mileage = isset($input['initial_mileage']) ? (int)$input['initial_mileage'] : 0;
        $license_plate = trim($input['license_plate'] ?? '');
        $photo = null;
        if (isset($input['photo']) && !empty($input['photo'])) {
            $photo = base64_decode($input['photo']);
        }
        if (!$brand || !$model) {
            http_response_code(400);
            echo json_encode(['error' => 'brand and model required']);
            return;
        }
        $stmt = $conn->prepare('INSERT INTO cars (user_id, brand, model, year, initial_mileage, license_plate, photo) VALUES (:user_id, :brand, :model, :year, :initial_mileage, :license_plate, :photo)');
        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindParam(':brand', $brand);
        $stmt->bindParam(':model', $model);
        $stmt->bindParam(':year', $year);
        $stmt->bindParam(':initial_mileage', $initial_mileage);
        $stmt->bindParam(':license_plate', $license_plate);
        $stmt->bindParam(':photo', $photo, PDO::PARAM_LOB);
        $stmt->execute();
        http_response_code(201);
        echo json_encode(['id' => (int)$conn->lastInsertId()]);
        return;
    }
    if ($method === 'PUT' && $carId !== null) {
        if (!ownsCar($conn, $userId, $carId)) {
            http_response_code(403);
            echo json_encode(['error' => 'Forbidden']);
            return;
        }
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $brand = trim($input['brand'] ?? '');
        $model = trim($input['model'] ?? '');
        $year = isset($input['year']) ? (int)$input['year'] : null;
        $initial_mileage = isset($input['initial_mileage']) ? (int)$input['initial_mileage'] : 0;
        $license_plate = trim($input['license_plate'] ?? '');
        if (!$brand || !$model) {
            http_response_code(400);
            echo json_encode(['error' => 'brand and model required']);
            return;
        }
        if (isset($input['photo'])) {
            $photo = !empty($input['photo']) ? base64_decode($input['photo']) : null;
            $stmt = $conn->prepare('UPDATE cars SET brand = :brand, model = :model, year = :year, initial_mileage = :initial_mileage, license_plate = :license_plate, photo = :photo WHERE id = :id AND user_id = :user_id');
            $stmt->bindParam(':photo', $photo, PDO::PARAM_LOB);
        } else {
            $stmt = $conn->prepare('UPDATE cars SET brand = :brand, model = :model, year = :year, initial_mileage = :initial_mileage, license_plate = :license_plate WHERE id = :id AND user_id = :user_id');
        }
        $stmt->bindParam(':id', $carId, PDO::PARAM_INT);
        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindParam(':brand', $brand);
        $stmt->bindParam(':model', $model);
        $stmt->bindParam(':year', $year);
        $stmt->bindParam(':initial_mileage', $initial_mileage);
        $stmt->bindParam(':license_plate', $license_plate);
        $stmt->execute();
        http_response_code(200);
        echo json_encode(['message' => 'Updated']);
        return;
    }
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
}

function handleExpenses($conn, $method, $userId, $query, $subresource = '', $expenseId = null)
{
    if ($subresource === 'export') {
        if ($method !== 'GET') {
            http_response_code(405);
            echo json_encode(['error' => 'Method Not Allowed']);
            return;
        }
        $carId = isset($query['car_id']) ? (int)$query['car_id'] : 0;
        if ($carId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'car_id required']);
            return;
        }
        if (!ownsCar($conn, $userId, $carId)) {
            http_response_code(403);
            echo json_encode(['error' => 'Forbidden']);
            return;
        }
        $year = isset($query['year']) ? (int)$query['year'] : null;
        $sql = 'SELECT e.id, r.name AS type, e.date, e.cost, e.mileage, e.volume, e.price_per_liter, e.notes FROM expenses e JOIN refuel_service_types r ON r.id = e.type_id WHERE e.car_id = :car_id';
        if ($year !== null) {
            $sql .= ' AND YEAR(e.date) = :year';
        }
        $sql .= ' ORDER BY e.date DESC, e.id DESC';
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
        if ($year !== null) {
            $stmt->bindParam(':year', $year, PDO::PARAM_INT);
        }
        $stmt->execute();
        $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'ID');
        $sheet->setCellValue('B1', 'Type');
        $sheet->setCellValue('C1', 'Date');
        $sheet->setCellValue('D1', 'Cost');
        $sheet->setCellValue('E1', 'Mileage');
        $sheet->setCellValue('F1', 'Volume');
        $sheet->setCellValue('G1', 'Price per liter');
        $sheet->setCellValue('H1', 'Notes');
        $row = 2;
        foreach ($expenses as $exp) {
            $sheet->setCellValue('A' . $row, $exp['id']);
            $sheet->setCellValue('B' . $row, $exp['type']);
            $sheet->setCellValue('C' . $row, $exp['date']);
            $sheet->setCellValue('D' . $row, $exp['cost']);
            $sheet->setCellValue('E' . $row, $exp['mileage']);
            $sheet->setCellValue('F' . $row, $exp['volume']);
            $sheet->setCellValue('G' . $row, $exp['price_per_liter']);
            $sheet->setCellValue('H' . $row, $exp['notes']);
            $row++;
        }
        $writer = new Xlsx($spreadsheet);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="expenses.xlsx"');
        header('Cache-Control: max-age=0');
        $writer->save('php://output');
        exit;
    } else {
        if ($method === 'GET') {
            $carId = isset($query['car_id']) ? (int)$query['car_id'] : 0;
            if ($carId <= 0) {
                http_response_code(400);
                echo json_encode(['error' => 'car_id required']);
                return;
            }
            if (!ownsCar($conn, $userId, $carId)) {
                http_response_code(403);
                echo json_encode(['error' => 'Forbidden']);
                return;
            }
            $stmt = $conn->prepare('SELECT e.id, r.name AS type, e.date, e.cost, e.mileage, e.volume, e.price_per_liter, e.notes FROM expenses e JOIN refuel_service_types r ON r.id = e.type_id WHERE e.car_id = :car_id ORDER BY e.date DESC, e.id DESC');
            $stmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
            $stmt->execute();
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            return;
        }
        if ($method === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
            $carId = isset($input['car_id']) ? (int)$input['car_id'] : 0;
            $typeId = isset($input['type_id']) ? (int)$input['type_id'] : 0;
            $date = $input['date'] ?? date('Y-m-d');
            $cost = isset($input['cost']) ? (float)$input['cost'] : null;
            $mileage = isset($input['mileage']) ? (int)$input['mileage'] : null;
            $volume = isset($input['volume']) ? (float)$input['volume'] : null;
            $ppl = isset($input['price_per_liter']) ? (float)$input['price_per_liter'] : null;
            $notes = $input['notes'] ?? null;
            if ($carId <= 0 || $typeId <= 0 || $cost === null) {
                http_response_code(400);
                echo json_encode(['error' => 'car_id, type_id, cost required']);
                return;
            }
            if (!ownsCar($conn, $userId, $carId)) {
                http_response_code(403);
                echo json_encode(['error' => 'Forbidden']);
                return;
            }
            $stmt = $conn->prepare('INSERT INTO expenses (car_id, type_id, date, cost, mileage, volume, price_per_liter, notes) VALUES (:car_id, :type_id, :date, :cost, :mileage, :volume, :ppl, :notes)');
            $stmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
            $stmt->bindParam(':type_id', $typeId, PDO::PARAM_INT);
            $stmt->bindParam(':date', $date);
            $stmt->bindParam(':cost', $cost);
            $stmt->bindParam(':mileage', $mileage);
            $stmt->bindParam(':volume', $volume);
            $stmt->bindParam(':ppl', $ppl);
            $stmt->bindParam(':notes', $notes);
            $stmt->execute();
            http_response_code(201);
            echo json_encode(['id' => (int)$conn->lastInsertId()]);
            return;
        }
        if ($method === 'PUT' && $expenseId !== null) {
            if (!ownsExpense($conn, $userId, $expenseId)) {
                http_response_code(403);
                echo json_encode(['error' => 'Forbidden']);
                return;
            }
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
            $typeId = isset($input['type_id']) ? (int)$input['type_id'] : 0;
            $date = $input['date'] ?? date('Y-m-d');
            $cost = isset($input['cost']) ? (float)$input['cost'] : null;
            $mileage = isset($input['mileage']) ? (int)$input['mileage'] : null;
            $volume = isset($input['volume']) ? (float)$input['volume'] : null;
            $ppl = isset($input['price_per_liter']) ? (float)$input['price_per_liter'] : null;
            $notes = $input['notes'] ?? null;
            if ($typeId <= 0 || $cost === null) {
                http_response_code(400);
                echo json_encode(['error' => 'type_id, cost required']);
                return;
            }
            $stmt = $conn->prepare('UPDATE expenses SET type_id = :type_id, date = :date, cost = :cost, mileage = :mileage, volume = :volume, price_per_liter = :ppl, notes = :notes WHERE id = :id');
            $stmt->bindParam(':id', $expenseId, PDO::PARAM_INT);
            $stmt->bindParam(':type_id', $typeId, PDO::PARAM_INT);
            $stmt->bindParam(':date', $date);
            $stmt->bindParam(':cost', $cost);
            $stmt->bindParam(':mileage', $mileage);
            $stmt->bindParam(':volume', $volume);
            $stmt->bindParam(':ppl', $ppl);
            $stmt->bindParam(':notes', $notes);
            $stmt->execute();
            http_response_code(200);
            echo json_encode(['message' => 'Updated']);
            return;
        }
        if ($method === 'DELETE' && $expenseId !== null) {
            if (!ownsExpense($conn, $userId, $expenseId)) {
                http_response_code(403);
                echo json_encode(['error' => 'Forbidden']);
                return;
            }
            $stmt = $conn->prepare('DELETE FROM expenses WHERE id = :id');
            $stmt->bindParam(':id', $expenseId, PDO::PARAM_INT);
            $stmt->execute();
            http_response_code(200);
            echo json_encode(['message' => 'Deleted']);
            return;
        }
        http_response_code(405);
        echo json_encode(['error' => 'Method Not Allowed']);
    }
}

function handleStatistics($conn, $userId, $query)
{
    $carId = isset($query['car_id']) ? (int)$query['car_id'] : 0;
    if ($carId <= 0 || !ownsCar($conn, $userId, $carId)) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid car_id']);
        return;
    }
    $totalStmt = $conn->prepare('SELECT SUM(cost) total_cost FROM expenses WHERE car_id = :car_id');
    $totalStmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
    $totalStmt->execute();
    $total = (float)($totalStmt->fetch(PDO::FETCH_ASSOC)['total_cost'] ?? 0);

    $catStmt = $conn->prepare('SELECT r.name category, SUM(e.cost) total FROM expenses e JOIN refuel_service_types r ON r.id = e.type_id WHERE e.car_id = :car_id GROUP BY r.name');
    $catStmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
    $catStmt->execute();
    $byCategory = $catStmt->fetchAll(PDO::FETCH_ASSOC);

    $fuelTypeStmt = $conn->prepare("SELECT id FROM refuel_service_types WHERE name = 'Заправка' LIMIT 1");
    $fuelTypeStmt->execute();
    $fuelType = $fuelTypeStmt->fetch(PDO::FETCH_ASSOC);
    $fuelEconomy = null;
    if ($fuelType) {
        $fid = (int)$fuelType['id'];
        $fuelStmt = $conn->prepare('SELECT SUM(volume) liters, MIN(mileage) min_m, MAX(mileage) max_m FROM expenses WHERE car_id = :car_id AND type_id = :fid AND volume IS NOT NULL AND mileage IS NOT NULL');
        $fuelStmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
        $fuelStmt->bindParam(':fid', $fid, PDO::PARAM_INT);
        $fuelStmt->execute();
        $f = $fuelStmt->fetch(PDO::FETCH_ASSOC);
        $distance = (int)($f['max_m'] ?? 0) - (int)($f['min_m'] ?? 0);
        if ($distance > 0 && ($f['liters'] ?? 0) > 0) {
            $fuelEconomy = round(((float)$f['liters']) / $distance * 100, 2, PHP_ROUND_HALF_UP);
        }
    }

    echo json_encode([
        'total' => $total,
        'by_category' => $byCategory,
        'fuel_economy_l_per_100km' => $fuelEconomy
    ]);
}

function handleNotifications($conn, $userId, $method)
{
    if ($method === 'GET') {
        $stmt = $conn->prepare('SELECT n.id, n.car_id, n.message, n.notification_date, n.created_at, n.is_read FROM notifications n WHERE n.user_id = :user_id ORDER BY n.notification_date ASC, n.created_at DESC');
        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($rows);
        return;
    }
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $carId = isset($input['car_id']) ? (int)$input['car_id'] : 0;
        $message = trim($input['message'] ?? '');
        $notificationDate = $input['notification_date'] ?? date('Y-m-d');
        if ($carId <= 0 || !$message) {
            http_response_code(400);
            echo json_encode(['error' => 'car_id and message required']);
            return;
        }
        if (!ownsCar($conn, $userId, $carId)) {
            http_response_code(403);
            echo json_encode(['error' => 'Forbidden']);
            return;
        }
        $stmt = $conn->prepare('INSERT INTO notifications (user_id, car_id, message, notification_date) VALUES (:user_id, :car_id, :message, :notification_date)');
        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
        $stmt->bindParam(':message', $message);
        $stmt->bindParam(':notification_date', $notificationDate);
        $stmt->execute();
        http_response_code(201);
        echo json_encode(['id' => (int)$conn->lastInsertId()]);
        return;
    }
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
}

function sendNotificationEmails($conn)
{
    $today = date('Y-m-d');
    $stmt = $conn->prepare('SELECT n.id, n.user_id, n.car_id, n.message, u.email, u.name, c.brand, c.model FROM notifications n JOIN users u ON n.user_id = u.id JOIN cars c ON n.car_id = c.id WHERE n.notification_date = :today AND n.email_sent = 0');
    $stmt->bindParam(':today', $today);
    $stmt->execute();
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($notifications as $notif) {
        $email = $notif['email'];
        $subject = 'Напоминание: ' . $notif['message'];
        $body = "Здравствуйте, " . ($notif['name'] ?: 'Пользователь') . "!\n\n";
        $body .= "Напоминание: " . $notif['message'] . "\n";
        $body .= "Автомобиль: " . $notif['brand'] . " " . $notif['model'] . "\n";
        $body .= "Дата: " . $today . "\n\n";
        $body .= "С уважением,\nСистема уведомлений Auto-Help";
        
        $headers = "From: noreply@auto-help.local\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        
        if (mail($email, $subject, $body, $headers)) {
            $updateStmt = $conn->prepare('UPDATE notifications SET email_sent = 1 WHERE id = :id');
            $updateStmt->bindParam(':id', $notif['id'], PDO::PARAM_INT);
            $updateStmt->execute();
        }
    }
}

function ownsCar($conn, $userId, $carId)
{
    $stmt = $conn->prepare('SELECT 1 FROM cars WHERE id = :car_id AND user_id = :user_id');
    $stmt->bindParam(':car_id', $carId, PDO::PARAM_INT);
    $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();
    return (bool)$stmt->fetchColumn();
}

function ownsExpense($conn, $userId, $expenseId)
{
    $stmt = $conn->prepare('SELECT 1 FROM expenses e JOIN cars c ON e.car_id = c.id WHERE e.id = :expense_id AND c.user_id = :user_id');
    $stmt->bindParam(':expense_id', $expenseId, PDO::PARAM_INT);
    $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();
    return (bool)$stmt->fetchColumn();
}

?>