<?php
require_once __DIR__ . '/../includes/db.php';

function getInventoryItems(?string $category = null, bool $lowStockOnly = false): array {
    global $pdo;
    $sql = 'SELECT * FROM inventory_items WHERE is_active = 1';
    $params = [];
    if ($category) {
        $sql .= ' AND category = :cat';
        $params[':cat'] = $category;
    }
    if ($lowStockOnly) {
        $sql .= ' AND quantity <= min_quantity';
    }
    $sql .= ' ORDER BY category, name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getInventoryItem(int $id): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM inventory_items WHERE item_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function createInventoryItem(array $data): int {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO inventory_items (name, category, unit, quantity, min_quantity, cost_per_unit, supplier, notes)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $data['name'],
        $data['category'] ?? null,
        $data['unit'] ?? 'عدد',
        $data['quantity'] ?? 0,
        $data['min_quantity'] ?? 0,
        $data['cost_per_unit'] ?? 0,
        $data['supplier'] ?? null,
        $data['notes'] ?? null
    ]);
    return (int)$pdo->lastInsertId();
}

function updateInventoryItem(int $id, array $data): bool {
    global $pdo;
    $sets = [];
    $params = [];
    $fields = ['name', 'category', 'unit', 'quantity', 'min_quantity', 'cost_per_unit', 'supplier', 'notes'];
    foreach ($fields as $f) {
        if (isset($data[$f])) {
            $sets[] = "{$f} = ?";
            $params[] = $data[$f];
        }
    }
    if (empty($sets)) return false;
    $params[] = $id;
    $sql = 'UPDATE inventory_items SET ' . implode(', ', $sets) . ' WHERE item_id = ?';
    return $pdo->prepare($sql)->execute($params);
}

function addInventoryTransaction(int $item_id, string $type, float $quantity, ?string $notes = null): int {
    global $pdo;
    $pdo->beginTransaction();
    try {
        // Update item quantity
        if ($type === 'purchase' || $type === 'adjustment') {
            $pdo->prepare('UPDATE inventory_items SET quantity = quantity + ? WHERE item_id = ?')->execute([$quantity, $item_id]);
        } elseif ($type === 'usage') {
            $pdo->prepare('UPDATE inventory_items SET quantity = GREATEST(0, quantity - ?) WHERE item_id = ?')->execute([$quantity, $item_id]);
        }

        // Get new balance
        $stmt = $pdo->prepare('SELECT quantity FROM inventory_items WHERE item_id = ?');
        $stmt->execute([$item_id]);
        $balance = (float)$stmt->fetchColumn();

        // Record transaction
        $stmt = $pdo->prepare('INSERT INTO inventory_transactions (item_id, type, quantity, notes, created_by)
                               VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$item_id, $type, $quantity, $notes, $_SESSION['user_id'] ?? null]);

        $pdo->commit();
        return (int)$pdo->lastInsertId();
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function getInventoryTransactions(int $item_id, int $limit = 50): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT t.*, u.username
                           FROM inventory_transactions t
                           LEFT JOIN users u ON t.created_by = u.user_id
                           WHERE t.item_id = ?
                           ORDER BY t.created_at DESC LIMIT ?');
    $stmt->bindValue(1, $item_id);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function getLowStockCount(): int {
    global $pdo;
    $stmt = $pdo->query('SELECT COUNT(*) FROM inventory_items WHERE is_active = 1 AND quantity <= min_quantity AND min_quantity > 0');
    return (int)$stmt->fetchColumn();
}

function getInventoryCategories(): array {
    global $pdo;
    $stmt = $pdo->query('SELECT DISTINCT category FROM inventory_items WHERE is_active = 1 AND category IS NOT NULL ORDER BY category');
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function deleteInventoryItem(int $id): bool {
    global $pdo;
    $stmt = $pdo->prepare('UPDATE inventory_items SET is_active = 0 WHERE item_id = ?');
    return $stmt->execute([$id]);
}
