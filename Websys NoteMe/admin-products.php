<?php
// NoteMe: Admin product management
// Usage: admin-products.php?action=...   (admin only)
//   list    - every product (also hidden ones) with units sold
//   save    - create a product, or update it when "id" is sent
//   toggle  - show / hide a product in the store
//   delete  - remove a product (past orders keep their copy of the name and price)
declare(strict_types=1);
session_start();
header('Content-Type: application/json');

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

// Server-side guard: only a logged-in admin may use this file.
if (($_SESSION['user']['role'] ?? null) !== 'admin') {
    fail('Admin access required.', 403);
}

require_once 'db.php';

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

$action = $_GET['action'] ?? '';

try {
    switch ($action) {

        case 'list':
            $rows = $pdo->query(
                'SELECT p.id, p.product_code, p.name, p.description, p.price, p.category,
                        p.image_path, p.is_available,
                        COALESCE(SUM(oi.quantity), 0) AS units_sold,
                        COUNT(DISTINCT oi.order_id)   AS order_count
                 FROM products p
                 LEFT JOIN order_items oi ON oi.product_id = p.id
                 GROUP BY p.id
                 ORDER BY p.id ASC'
            )->fetchAll();

            $rows = array_map(function (array $r): array {
                $r['id']           = (int)$r['id'];
                $r['price']        = (float)$r['price'];
                $r['is_available'] = (int)$r['is_available'];
                $r['units_sold']   = (int)$r['units_sold'];
                $r['order_count']  = (int)$r['order_count'];
                return $r;
            }, $rows);

            respond(['ok' => true, 'products' => $rows]);

        case 'save':
            $input = jsonInput();

            $id          = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            $code        = strtolower(textField($input, 'product_code'));
            $name        = textField($input, 'name');
            $description = textField($input, 'description');
            $category    = textField($input, 'category');
            $image       = textField($input, 'image_path');
            $available   = !empty($input['is_available']) ? 1 : 0;
            $price       = filter_var($input['price'] ?? null, FILTER_VALIDATE_FLOAT);

            if (!preg_match('/^[a-z0-9][a-z0-9-]{1,49}$/', $code)) {
                fail('Product code must be 2-50 characters: lowercase letters, numbers and dashes.', 422);
            }
            if ($name === '' || mb_strlen($name) > 150) {
                fail('Enter a product name (150 characters or less).', 422);
            }
            if ($price === false || $price < 0 || $price > 100000) {
                fail('Enter a price between 0 and 100000.', 422);
            }
            if (mb_strlen($description) > 2000) {
                fail('Description must be 2000 characters or less.', 422);
            }
            if ($category === '' || mb_strlen($category) > 100) {
                fail('Enter a category (100 characters or less).', 422);
            }
            // Image is optional: a file name in the project folder, e.g. page-01.jpg
            if ($image !== '' && !preg_match('/^[A-Za-z0-9._-]{1,255}$/', $image)) {
                fail('Image must be a file name such as page-01.jpg.', 422);
            }
            $image = $image === '' ? null : $image;
            $price = round($price, 2);

            // The product code must stay unique
            $dupe = $pdo->prepare('SELECT id FROM products WHERE product_code = ? AND id <> ?');
            $dupe->execute([$code, $id === false || $id === null ? 0 : $id]);
            if ($dupe->fetch()) {
                fail('That product code is already used by another product.', 409);
            }

            if ($id !== false && $id !== null) {
                $exists = $pdo->prepare('SELECT id FROM products WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetch()) {
                    fail('Product not found.', 404);
                }
                $pdo->prepare(
                    'UPDATE products
                     SET product_code = ?, name = ?, description = ?, price = ?,
                         category = ?, image_path = ?, is_available = ?
                     WHERE id = ?'
                )->execute([$code, $name, $description, $price, $category, $image, $available, $id]);
                respond(['ok' => true, 'id' => $id]);
            }

            $pdo->prepare(
                'INSERT INTO products
                    (product_code, name, description, price, category, image_path, is_available)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$code, $name, $description, $price, $category, $image, $available]);
            respond(['ok' => true, 'id' => (int)$pdo->lastInsertId()], 201);

        case 'toggle':
            $input = jsonInput();
            $id    = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false) {
                fail('Invalid product.', 422);
            }
            $available = !empty($input['is_available']) ? 1 : 0;

            $exists = $pdo->prepare('SELECT id FROM products WHERE id = ?');
            $exists->execute([$id]);
            if (!$exists->fetch()) {
                fail('Product not found.', 404);
            }
            $pdo->prepare('UPDATE products SET is_available = ? WHERE id = ?')->execute([$available, $id]);
            respond(['ok' => true]);

        case 'delete':
            $input = jsonInput();
            $id    = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false) {
                fail('Invalid product.', 422);
            }
            // Cart rows go with it; order_items.product_id becomes NULL but keeps name and price.
            $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) {
                fail('Product not found.', 404);
            }
            respond(['ok' => true]);

        default:
            fail('Unknown action.', 404);
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    fail('Database error. Check that the SQL in README.md was run.', 500);
}
