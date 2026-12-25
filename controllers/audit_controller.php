<?php
require_once __DIR__ . '/../includes/db.php';

function logAudit(string $action, string $entity_type, ?int $entity_id = null, ?array $old_value = null, ?array $new_value = null): void {
    global $pdo;
    try {
        $stmt = $pdo->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
                               VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $action,
            $entity_type,
            $entity_id,
            $old_value ? json_encode($old_value, JSON_UNESCAPED_UNICODE) : null,
            $new_value ? json_encode($new_value, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Exception $e) {
        error_log('Audit log error: ' . $e->getMessage());
    }
}

function getAuditLog(?string $from = null, ?string $to = null, ?string $entity_type = null, ?int $limit = 100): array {
    global $pdo;
    $sql = 'SELECT a.*, u.username
            FROM audit_log a
            LEFT JOIN users u ON a.user_id = u.user_id
            WHERE 1=1';
    $params = [];
    if ($from) {
        $sql .= ' AND DATE(a.created_at) >= :from';
        $params[':from'] = $from;
    }
    if ($to) {
        $sql .= ' AND DATE(a.created_at) <= :to';
        $params[':to'] = $to;
    }
    if ($entity_type) {
        $sql .= ' AND a.entity_type = :entity_type';
        $params[':entity_type'] = $entity_type;
    }
    $sql .= ' ORDER BY a.created_at DESC LIMIT :limit';
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function getAuditEntityTypes(): array {
    global $pdo;
    $stmt = $pdo->query('SELECT DISTINCT entity_type FROM audit_log ORDER BY entity_type');
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
