<?php
// NoteMe: Checkout, Orders and Payments Management
// Usage: orders.php?action=...
declare(strict_types=1);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

// Store and read all dates in Philippine time
$pdo->exec("SET time_zone = '+08:00'");

const PAYMENT_METHODS = ['GCash', 'Maya', 'Bank Transfer'];

function respond(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function fail(string $message, int $code): void
{
    respond(['ok' => false, 'message' => $message], $code);
}

function requireCustomer(): array
{
    $user = $_SESSION['user'] ?? null;
    if (!$user || ($user['role'] ?? '') !== 'customer') {
        fail('Please log in as a customer.', 401);
    }
    return $user;
}

function requireAdmin(): void
{
    if (($_SESSION['user']['role'] ?? null) !== 'admin') {
        fail('Admin access required.', 403);
    }
}

// Data-changing actions accept JSON POST only (also blocks cross-site form posts)
function jsonInput(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        fail('Use POST for this action.', 405);
    }
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        fail('Send the data as JSON.', 415);
    }
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        fail('Invalid request payload.', 400);
    }
    return $input;
}

function textField(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

// 1. Retrieve the shopping cart (optionally locking the rows during checkout)
function cartLines(PDO $pdo, int $userId, bool $lock = false): array
{
    $sql = 'SELECT p.id AS product_id, p.product_code, p.name, p.description,
                   p.price, p.is_available, c.quantity
            FROM cart_items c
            INNER JOIN products p ON p.id = c.product_id
            WHERE c.user_id = ?
            ORDER BY c.id DESC';
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);

    return array_map(function (array $row): array {
        $row['product_id']   = (int)$row['product_id'];
        $row['price']        = (float)$row['price'];
        $row['quantity']     = (int)$row['quantity'];
        $row['is_available'] = (int)$row['is_available'];
        $row['subtotal']     = round($row['price'] * $row['quantity'], 2);
        return $row;
    }, $stmt->fetchAll());
}

// 4. Final order total. Always computed on the server from current prices.
function cartTotal(array $lines): float
{
    return round(array_sum(array_column($lines, 'subtotal')), 2);
}

// Rows are shaped the way pending-orders.js and admin.js already read them
function listOrders(PDO $pdo, ?int $userId): array
{
    $sql = "SELECT o.id AS pk, o.order_code AS id, o.customer_name AS name,
                   o.delivery_address AS address, o.payment_method AS payment,
                   o.total_amount AS total, o.order_status AS status,
                   pay.payment_status AS paymentStatus,
                   DATE_FORMAT(o.created_at,   '%Y-%m-%dT%H:%i:%s+08:00') AS createdAt,
                   DATE_FORMAT(o.confirmed_at, '%Y-%m-%dT%H:%i:%s+08:00') AS confirmedAt,
                   DATE_FORMAT(o.completed_at, '%Y-%m-%dT%H:%i:%s+08:00') AS completedAt
            FROM orders o
            LEFT JOIN payments pay ON pay.order_id = o.id";
    if ($userId !== null) {
        $sql .= ' WHERE o.user_id = ?';
    }
    $sql .= ' ORDER BY o.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($userId !== null ? [$userId] : []);
    $orders = $stmt->fetchAll();
    if (!$orders) {
        return [];
    }

    // Load the items of all these orders in one query
    $pks = array_column($orders, 'pk');
    $in  = implode(',', array_fill(0, count($pks), '?'));
    $itemStmt = $pdo->prepare(
        "SELECT order_id, product_code AS code, product_name AS name,
                quantity AS qty, unit_price AS price
         FROM order_items WHERE order_id IN ($in) ORDER BY id"
    );
    $itemStmt->execute($pks);

    $byOrder = [];
    foreach ($itemStmt->fetchAll() as $item) {
        $byOrder[(int)$item['order_id']][] = [
            'code'  => $item['code'],
            'name'  => $item['name'],
            'qty'   => (int)$item['qty'],
            'price' => (float)$item['price'],
        ];
    }

    return array_map(function (array $row) use ($byOrder): array {
        $row['items']         = $byOrder[(int)$row['pk']] ?? [];
        $row['total']         = (float)$row['total'];
        $row['paymentStatus'] = $row['paymentStatus'] ?? 'pending';
        unset($row['pk']);
        return $row;
    }, $orders);
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {

        // Checkout summary: cart items, total, and the saved name/address to prefill
        case 'summary':
            $user  = requireCustomer();
            $lines = cartLines($pdo, (int)$user['id']);

            $stmt = $pdo->prepare('SELECT name, address FROM users WHERE id = ?');
            $stmt->execute([(int)$user['id']]);
            $profile = $stmt->fetch() ?: ['name' => '', 'address' => ''];

            respond([
                'ok'              => true,
                'items'           => $lines,
                'total_items'     => array_sum(array_column($lines, 'quantity')),
                'total'           => cartTotal($lines),
                'has_unavailable' => (bool)array_filter($lines, fn($l) => $l['is_available'] !== 1),
                'customer'        => ['name' => $profile['name'], 'address' => $profile['address']],
                'payment_methods' => PAYMENT_METHODS,
            ]);

        // Process the customer details, save the order and the chosen payment method
        case 'checkout':
            $user  = requireCustomer();
            $input = jsonInput();

            $name    = textField($input, 'name');
            $address = textField($input, 'address');
            $payment = textField($input, 'payment');

            if ($name === '' || mb_strlen($name) > 100) {
                fail('Enter your name (100 characters or less).', 422);
            }
            if ($address === '' || mb_strlen($address) > 500) {
                fail('Enter your address (500 characters or less).', 422);
            }
            if (!in_array($payment, PAYMENT_METHODS, true)) {
                fail('Choose a payment method.', 422);
            }

            // Save the order, its items, its payment and the empty cart together, or nothing
            $pdo->beginTransaction();

            $lines = cartLines($pdo, (int)$user['id'], true);
            if (!$lines) {
                $pdo->rollBack();
                fail('Your cart is empty.', 422);
            }
            foreach ($lines as $line) {
                if ($line['is_available'] !== 1) {
                    $pdo->rollBack();
                    fail($line['name'] . ' is no longer available. Remove it from your cart.', 409);
                }
            }

            $total = cartTotal($lines);
            $code  = 'NM-O-' . strtoupper(bin2hex(random_bytes(5)));

            $pdo->prepare(
                'INSERT INTO orders
                    (order_code, user_id, customer_name, delivery_address, total_amount, payment_method)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$code, (int)$user['id'], $name, $address, $total, $payment]);
            $orderId = (int)$pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items
                    (order_id, product_id, product_code, product_name, unit_price, quantity, subtotal)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($lines as $line) {
                $itemStmt->execute([
                    $orderId,
                    $line['product_id'],
                    $line['product_code'],
                    $line['name'],
                    $line['price'],
                    $line['quantity'],
                    $line['subtotal'],
                ]);
            }

            $pdo->prepare('INSERT INTO payments (order_id, method, amount) VALUES (?, ?, ?)')
                ->execute([$orderId, $payment, $total]);

            $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([(int)$user['id']]);

            $pdo->commit();

            respond([
                'ok'            => true,
                'orderId'       => $code,
                'total'         => $total,
                'status'        => 'pending',
                'paymentStatus' => 'pending',
            ], 201);

        // Customer order history, with order and payment status
        case 'my_orders':
            $user = requireCustomer();
            respond(['ok' => true, 'orders' => listOrders($pdo, (int)$user['id'])]);

        // Admin: all orders
        case 'all_orders':
            requireAdmin();
            respond(['ok' => true, 'orders' => listOrders($pdo, null)]);

        // Admin: change order status
        case 'update_status':
            requireAdmin();
            $input  = jsonInput();
            $code   = textField($input, 'orderId');
            $status = textField($input, 'status');

            // Only these fixed SQL fragments are ever placed in the query
            $dates = [
                'pending'   => 'confirmed_at = NULL, completed_at = NULL',
                'progress'  => 'confirmed_at = COALESCE(confirmed_at, NOW()), completed_at = NULL',
                'delivered' => 'confirmed_at = COALESCE(confirmed_at, NOW()), completed_at = NOW()',
            ];
            if (!isset($dates[$status])) {
                fail('Unknown status.', 422);
            }

            $find = $pdo->prepare('SELECT id FROM orders WHERE order_code = ?');
            $find->execute([$code]);
            if (!$find->fetch()) {
                fail('Order not found.', 404);
            }

            $pdo->prepare("UPDATE orders SET order_status = ?, {$dates[$status]} WHERE order_code = ?")
                ->execute([$status, $code]);
            respond(['ok' => true]);

        // Admin: change payment status
        case 'update_payment':
            requireAdmin();
            $input  = jsonInput();
            $code   = textField($input, 'orderId');
            $status = textField($input, 'paymentStatus');

            if (!in_array($status, ['pending', 'paid', 'failed'], true)) {
                fail('Unknown payment status.', 422);
            }

            $find = $pdo->prepare('SELECT id FROM orders WHERE order_code = ?');
            $find->execute([$code]);
            $order = $find->fetch();
            if (!$order) {
                fail('Order not found.', 404);
            }

            $pdo->prepare(
                "UPDATE payments
                 SET payment_status = ?, paid_at = IF(? = 'paid', COALESCE(paid_at, NOW()), NULL)
                 WHERE order_id = ?"
            )->execute([$status, $status, (int)$order['id']]);
            respond(['ok' => true]);

        // Admin: delete an order (its items and payment go with it)
        case 'delete':
            requireAdmin();
            $input = jsonInput();
            $stmt = $pdo->prepare('DELETE FROM orders WHERE order_code = ?');
            $stmt->execute([textField($input, 'orderId')]);
            if ($stmt->rowCount() === 0) {
                fail('Order not found.', 404);
            }
            respond(['ok' => true]);

        default:
            fail('Unknown action.', 404);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    fail('Database error. Check that the SQL in README.md was run.', 500);
}
