<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json');

// Server-side guard: only a logged-in admin may list customers.
if (($_SESSION['user']['role'] ?? null) !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Admin access required.']);
    exit;
}

require_once 'db.php';

// Never select password_hash.
// order_count = ready-made orders + customization requests placed by that account.
$stmt = $pdo->query(
    'SELECT u.id, u.username, u.name, u.age, u.email, u.address, u.role,
            (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id)
          + (SELECT COUNT(*) FROM customization_requests r WHERE r.user_id = u.id) AS order_count
     FROM users u
     ORDER BY u.id DESC'
);
$users = array_map(function (array $row): array {
    $row['order_count'] = (int)$row['order_count'];
    return $row;
}, $stmt->fetchAll());

echo json_encode(['ok' => true, 'users' => $users]);
