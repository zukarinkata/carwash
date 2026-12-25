<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';

function createAppointment(array $data): int {
    global $pdo;

    if (empty($data['car_id']) && !empty($data['plate_number'])) {
        $stmtCar = $pdo->prepare('SELECT car_id FROM cars WHERE plate_number = ?');
        $stmtCar->execute([trim($data['plate_number'])]);
        $carId = $stmtCar->fetchColumn();
        if ($carId) {
            $data['car_id'] = (int)$carId;
        }
    }

    $stmt = $pdo->prepare('INSERT INTO appointments (car_id, customer_name, phone, service_ids, appointment_date, appointment_time, lane, notes, created_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $data['car_id'] ?? null,
        $data['customer_name'] ?? null,
        $data['phone'] ?? null,
        !empty($data['service_ids']) ? json_encode($data['service_ids']) : null,
        $data['appointment_date'],
        $data['appointment_time'],
        $data['lane'] ?? 1,
        $data['notes'] ?? null,
        $_SESSION['user_id'] ?? null
    ]);
    return (int)$pdo->lastInsertId();
}

function getAppointments(string $date): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT a.*, c.plate_number, c.model
                           FROM appointments a
                           LEFT JOIN cars c ON a.car_id = c.car_id
                           WHERE a.appointment_date = ?
                           ORDER BY a.appointment_time ASC');
    $stmt->execute([$date]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['appointment_time_fmt'] = substr($r['appointment_time'], 0, 5);
        if ($r['service_ids']) {
            $r['service_ids_arr'] = json_decode($r['service_ids'], true);
        }
    }
    return $rows;
}

function getAppointmentById(int $id): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT a.*, c.plate_number, c.model
                           FROM appointments a
                           LEFT JOIN cars c ON a.car_id = c.car_id
                           WHERE a.appointment_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function updateAppointmentStatus(int $id, string $status): bool {
    global $pdo;
    $allowed = ['pending', 'confirmed', 'arrived', 'canceled'];
    if (!in_array($status, $allowed)) return false;
    $stmt = $pdo->prepare('UPDATE appointments SET status = ? WHERE appointment_id = ?');
    return $stmt->execute([$status, $id]);
}

function deleteAppointment(int $id): bool {
    global $pdo;
    $stmt = $pdo->prepare('DELETE FROM appointments WHERE appointment_id = ?');
    return $stmt->execute([$id]);
}

function getUpcomingAppointments(int $limit = 5): array {
    global $pdo;
    $today = date('Y-m-d');
    $stmt = $pdo->prepare('SELECT a.*, c.plate_number, c.model
                           FROM appointments a
                           LEFT JOIN cars c ON a.car_id = c.car_id
                           WHERE a.appointment_date >= ? AND a.status IN ("pending","confirmed")
                           ORDER BY a.appointment_date, a.appointment_time
                           LIMIT ?');
    $stmt->bindValue(1, $today);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
