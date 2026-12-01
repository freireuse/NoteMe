<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json');

require_once 'db.php';

// Largest quantity of one product a customer can hold in the cart
const MAX_QTY = 99;

// Require a logged-in customer
if (!isset($_SESSION['user']['id']) || ($_SESSION['user']['role'] ?? '') !== 'customer') {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'message' => 'Please log in as a customer.'
    ]);
    exit;
}

$userId = (int) $_SESSION['user']['id'];

try {
    // GET: Retrieve the customer's cart
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT
                p.id AS product_id,
                p.product_code,
                p.name,
                p.description,
                p.price,
                p.image_path,
                p.is_available,
                c.quantity,
                (p.price * c.quantity) AS subtotal
             FROM cart_items c
             INNER JOIN products p ON p.id = c.product_id
             WHERE c.user_id = :user_id
             ORDER BY c.id DESC'
        );

        $stmt->execute(['user_id' => $userId]);
        $items = $stmt->fetchAll();

        $total = 0;

        foreach ($items as &$item) {
            $item['product_id'] = (int) $item['product_id'];
            $item['quantity'] = (int) $item['quantity'];
            $item['price'] = (float) $item['price'];
            $item['subtotal'] = (float) $item['subtotal'];
            $total += $item['subtotal'];
        }
        unset($item);

        echo json_encode([
            'ok' => true,
            'items' => $items,
            'total_items' => array_sum(array_column($items, 'quantity')),
            'total' => round($total, 2)
        ]);
        exit;
    }

    // Only POST is allowed for cart modifications
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'ok' => false,
            'message' => 'Method not allowed.'
        ]);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'message' => 'Invalid request payload.'
        ]);
        exit;
    }

    $action = (string) ($input['action'] ?? '');

    // ADD PRODUCT
    if ($action === 'add') {
        $code = trim((string) ($input['product_code'] ?? ''));
        $quantity = filter_var(
            $input['quantity'] ?? 1,
            FILTER_VALIDATE_INT
        );

        if ($code === '' || $quantity === false || $quantity < 1 || $quantity > MAX_QTY) {
            http_response_code(422);
            echo json_encode([
                'ok' => false,
                'message' => 'Invalid product code or quantity (1 to ' . MAX_QTY . ').'
            ]);
            exit;
        }

        $stmt = $pdo->prepare(
            'SELECT id FROM products
             WHERE product_code = :code
             AND is_available = 1
             LIMIT 1'
        );
        $stmt->execute(['code' => $code]);
        $product = $stmt->fetch();

        if (!$product) {
            http_response_code(404);
            echo json_encode([
                'ok' => false,
                'message' => 'Product not found or unavailable.'
            ]);
            exit;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO cart_items (user_id, product_id, quantity)
             VALUES (:user_id, :product_id, :quantity)
             ON DUPLICATE KEY UPDATE
             quantity = LEAST(' . MAX_QTY . ', quantity + VALUES(quantity))'
        );

        $stmt->execute([
            'user_id' => $userId,
            'product_id' => (int) $product['id'],
            'quantity' => $quantity
        ]);

        echo json_encode([
            'ok' => true,
            'message' => 'Product added to cart.'
        ]);
        exit;
    }

    // UPDATE PRODUCT QUANTITY
    if ($action === 'update') {
        $code = trim((string) ($input['product_code'] ?? ''));
        $quantity = filter_var(
            $input['quantity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($code === '' || $quantity === false || $quantity < 1 || $quantity > MAX_QTY) {
            http_response_code(422);
            echo json_encode([
                'ok' => false,
                'message' => 'Invalid product code or quantity (1 to ' . MAX_QTY . ').'
            ]);
            exit;
        }

        $stmt = $pdo->prepare(
            'UPDATE cart_items c
             INNER JOIN products p ON p.id = c.product_id
             SET c.quantity = :quantity
             WHERE c.user_id = :user_id
             AND p.product_code = :code
             AND p.is_available = 1'
        );

        $stmt->execute([
            'quantity' => $quantity,
            'user_id' => $userId,
            'code' => $code
        ]);

        $check = $pdo->prepare(
    'SELECT c.id
     FROM cart_items c
     INNER JOIN products p ON p.id = c.product_id
     WHERE c.user_id = :user_id
     AND p.product_code = :code
     AND p.is_available = 1
     LIMIT 1'
);

$check->execute([
    'user_id' => $userId,
    'code' => $code
]);

if (!$check->fetch()) {
    http_response_code(404);
    echo json_encode([
        'ok' => false,
        'message' => 'Cart item not found or unavailable.'
    ]);
    exit;
}

        echo json_encode([
            'ok' => true,
            'message' => 'Cart quantity updated.'
        ]);
        exit;
    }

    // REMOVE PRODUCT
    if ($action === 'remove') {
        $code = trim((string) ($input['product_code'] ?? ''));

        if ($code === '') {
            http_response_code(422);
            echo json_encode([
                'ok' => false,
                'message' => 'Product code is required.'
            ]);
            exit;
        }

        $stmt = $pdo->prepare(
            'DELETE c FROM cart_items c
             INNER JOIN products p ON p.id = c.product_id
             WHERE c.user_id = :user_id
             AND p.product_code = :code'
        );

        $stmt->execute([
            'user_id' => $userId,
            'code' => $code
        ]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode([
                'ok' => false,
                'message' => 'Cart item not found.'
            ]);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'message' => 'Product removed from cart.'
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'message' => 'Invalid cart action.'
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'A database error occurred.'
    ]);
}
