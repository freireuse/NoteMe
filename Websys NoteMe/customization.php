<?php
// NoteMe: Design Customization Management
// Usage: customization.php?action=...
declare(strict_types=1);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

// Store and read all dates in Philippine time
$pdo->exec("SET time_zone = '+08:00'");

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

function requireLogin(): array
{
    $user = $_SESSION['user'] ?? null;
    if (!$user) {
        fail('Please log in first.', 401);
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

function findTemplate(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare(
        'SELECT id, name, description, cover_title, tagline, color_class, base_price
         FROM design_templates WHERE id = ? AND is_active = 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Design template not found.', 404);
    }
    return $row;
}

function findPalette(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare(
        'SELECT id, name, colors, extra_fee, is_custom
         FROM color_palettes WHERE id = ? AND is_active = 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Color palette not found.', 404);
    }
    return $row;
}

// Price = template base price + palette extra fee. Always computed on the server.
function priceFor(array $template, array $palette): array
{
    $base = (float)$template['base_price'];
    $fee  = (float)$palette['extra_fee'];
    return ['basePrice' => $base, 'paletteFee' => $fee, 'total' => $base + $fee];
}

// Rows are shaped the way pending-orders.js and admin.js already read them
function listRequests(PDO $pdo, ?int $userId): array
{
    $sql = "SELECT r.request_code AS id, COALESCE(r.customer_name, u.name) AS name,
                   r.delivery_address AS address, r.payment_method AS payment,
                   t.name AS template,
                   p.name AS paletteName, p.is_custom, r.custom_palette,
                   r.instructions AS notes, r.total_price AS startingPrice, r.status,
                   r.payment_status AS paymentStatus,
                   DATE_FORMAT(r.created_at,   '%Y-%m-%dT%H:%i:%s+08:00') AS createdAt,
                   DATE_FORMAT(r.confirmed_at, '%Y-%m-%dT%H:%i:%s+08:00') AS confirmedAt,
                   DATE_FORMAT(r.completed_at, '%Y-%m-%dT%H:%i:%s+08:00') AS completedAt
            FROM customization_requests r
            JOIN design_templates t ON t.id = r.template_id
            JOIN color_palettes p ON p.id = r.palette_id
            LEFT JOIN users u ON u.id = r.user_id";
    if ($userId !== null) {
        $sql .= ' WHERE r.user_id = ?';
    }
    $sql .= ' ORDER BY r.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($userId !== null ? [$userId] : []);

    return array_map(function (array $row): array {
        $row['palette'] = $row['is_custom'] ? $row['custom_palette'] : $row['paletteName'];
        $row['startingPrice'] = (float)$row['startingPrice'];
        unset($row['paletteName'], $row['is_custom'], $row['custom_palette']);
        return $row;
    }, $stmt->fetchAll());
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {

        // 1. Display available design templates
        case 'templates':
            $rows = $pdo->query(
                'SELECT id, name, description, cover_title, tagline, color_class, base_price
                 FROM design_templates WHERE is_active = 1 ORDER BY id'
            )->fetchAll();
            respond(['ok' => true, 'templates' => $rows]);

        // 2 and 3. Retrieve details of the selected template
        case 'template':
            respond(['ok' => true, 'template' => findTemplate($pdo, (int)($_GET['id'] ?? 0))]);

        // 4. Display available color palettes
        case 'palettes':
            $rows = $pdo->query(
                'SELECT id, name, colors, extra_fee, is_custom
                 FROM color_palettes WHERE is_active = 1 ORDER BY id'
            )->fetchAll();
            respond(['ok' => true, 'palettes' => $rows]);

        // 7. Calculate customization pricing
        case 'quote':
            $template = findTemplate($pdo, (int)($_GET['template_id'] ?? 0));
            $palette  = findPalette($pdo, (int)($_GET['palette_id'] ?? 0));
            respond(['ok' => true] + priceFor($template, $palette));

        // 5 and 6. Submit the customization requests in the cart, with checkout details
        case 'checkout':
            $user  = requireLogin();
            $input = jsonInput();

            $name    = textField($input, 'name');
            $address = textField($input, 'address');
            $payment = textField($input, 'payment');
            $items   = $input['items'] ?? null;

            if ($name === '' || mb_strlen($name) > 100) {
                fail('Enter your name (100 characters or less).', 422);
            }
            if ($address === '' || mb_strlen($address) > 500) {
                fail('Enter your address (500 characters or less).', 422);
            }
            if (!in_array($payment, ['GCash', 'Maya', 'Bank Transfer'], true)) {
                fail('Choose a payment method.', 422);
            }
            if (!is_array($items) || count($items) < 1 || count($items) > 20) {
                fail('Send between 1 and 20 customization items.', 422);
            }

            // Check every item before saving any of them
            $rows = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    fail('Invalid cart item.', 422);
                }
                $template = findTemplate($pdo, (int)($item['templateId'] ?? 0));
                $palette  = findPalette($pdo, (int)($item['paletteId'] ?? 0));
                $custom   = textField($item, 'customPalette');
                $notes    = textField($item, 'instructions');

                if ($palette['is_custom'] && $custom === '') {
                    fail('Please type your preferred colors.', 422);
                }
                if (mb_strlen($custom) > 150) {
                    fail('Color description must be 150 characters or less.', 422);
                }
                if (mb_strlen($notes) > 2000) {
                    fail('Instructions must be 2000 characters or less.', 422);
                }

                $rows[] = [$template, $palette, $palette['is_custom'] ? $custom : null, $notes];
            }

            $stmt = $pdo->prepare(
                'INSERT INTO customization_requests
                    (request_code, user_id, template_id, palette_id, custom_palette,
                     instructions, customer_name, delivery_address, payment_method,
                     base_price, palette_fee, total_price)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            // Save all items together, or none of them
            $pdo->beginTransaction();
            $codes = [];
            $total = 0;
            foreach ($rows as [$template, $palette, $custom, $notes]) {
                $price = priceFor($template, $palette);
                $code  = 'NM-C-' . strtoupper(bin2hex(random_bytes(5)));
                $stmt->execute([
                    $code,
                    (int)$user['id'],
                    (int)$template['id'],
                    (int)$palette['id'],
                    $custom,
                    $notes,
                    $name,
                    $address,
                    $payment,
                    $price['basePrice'],
                    $price['paletteFee'],
                    $price['total'],
                ]);
                $codes[] = $code;
                $total  += $price['total'];
            }
            $pdo->commit();

            respond(['ok' => true, 'requestIds' => $codes, 'total' => $total], 201);

        // 8. Track status: the logged-in customer's own requests
        case 'my_requests':
            $user = requireLogin();
            respond(['ok' => true, 'requests' => listRequests($pdo, (int)$user['id'])]);

        // Admin: all requests
        case 'all_requests':
            requireAdmin();
            respond(['ok' => true, 'requests' => listRequests($pdo, null)]);

        // Admin: change status
        case 'update_status':
            requireAdmin();
            $input  = jsonInput();
            $code   = textField($input, 'requestId');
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

            $find = $pdo->prepare('SELECT id FROM customization_requests WHERE request_code = ?');
            $find->execute([$code]);
            if (!$find->fetch()) {
                fail('Request not found.', 404);
            }

            $stmt = $pdo->prepare(
                "UPDATE customization_requests SET status = ?, {$dates[$status]} WHERE request_code = ?"
            );
            $stmt->execute([$status, $code]);
            respond(['ok' => true]);

        // Admin: change payment status of a customization request
        case 'update_payment':
            requireAdmin();
            $input  = jsonInput();
            $code   = textField($input, 'requestId');
            $status = textField($input, 'paymentStatus');

            if (!in_array($status, ['pending', 'paid', 'failed'], true)) {
                fail('Unknown payment status.', 422);
            }

            $find = $pdo->prepare('SELECT id FROM customization_requests WHERE request_code = ?');
            $find->execute([$code]);
            if (!$find->fetch()) {
                fail('Request not found.', 404);
            }

            $pdo->prepare('UPDATE customization_requests SET payment_status = ? WHERE request_code = ?')
                ->execute([$status, $code]);
            respond(['ok' => true]);

        // Admin: delete a request
        case 'delete':
            requireAdmin();
            $input = jsonInput();
            $stmt = $pdo->prepare('DELETE FROM customization_requests WHERE request_code = ?');
            $stmt->execute([textField($input, 'requestId')]);
            if ($stmt->rowCount() === 0) {
                fail('Request not found.', 404);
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
