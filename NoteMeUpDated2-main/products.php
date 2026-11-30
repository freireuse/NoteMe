<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once 'db.php';

try {
    $code = trim((string)($_GET['code'] ?? ''));

    // Retrieve one product
    if ($code !== '') {
        $stmt = $pdo->prepare(
            'SELECT id, product_code, name, description,
                    price, category, image_path, is_available
             FROM products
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

        echo json_encode([
            'ok' => true,
            'product' => $product
        ]);
        exit;
    }

    // Retrieve all available products
    $stmt = $pdo->query(
        'SELECT id, product_code, name, description,
                price, category, image_path, is_available
         FROM products
         WHERE is_available = 1
         ORDER BY id ASC'
    );

    $products = $stmt->fetchAll();

    echo json_encode([
        'ok' => true,
        'total' => count($products),
        'products' => $products
    ]);

} catch (PDOException $e) {
    http_response_code(500);

    echo json_encode([
        'ok' => false,
        'message' => 'Unable to retrieve products.'
    ]);
}
