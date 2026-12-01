<?php
// NoteMe: Customer Support inquiries
// Usage: support.php?action=...
//   submit  (POST, anyone)  - save a message from the About & Support page
//   list    (admin)         - all inquiries
//   update_status (admin)   - new / in_progress / resolved
//   delete  (admin)
declare(strict_types=1);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

// Store and read all dates in Philippine time
$pdo->exec("SET time_zone = '+08:00'");

const INQUIRY_TYPES = ['General Inquiry', 'Product Concern', 'Order Concern', 'Customization Request'];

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

function requireAdmin(): void
{
    if (($_SESSION['user']['role'] ?? null) !== 'admin') {
        fail('Admin access required.', 403);
    }
}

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

        case 'submit':
            $input   = jsonInput();
            $name    = textField($input, 'name');
            $email   = textField($input, 'email');
            $type    = textField($input, 'type');
            $message = textField($input, 'message');

            if ($name === '' || mb_strlen($name) > 100) {
                fail('Enter your name (100 characters or less).', 422);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
                fail('Enter a valid email address.', 422);
            }
            if (!in_array($type, INQUIRY_TYPES, true)) {
                $type = 'General Inquiry';
            }
            if ($message === '' || mb_strlen($message) > 3000) {
                fail('Enter your message (3000 characters or less).', 422);
            }

            // Link the message to the account when the sender is logged in
            $userId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;

            $pdo->prepare(
                'INSERT INTO support_inquiries (user_id, name, email, inquiry_type, message)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$userId, $name, $email, $type, $message]);

            respond(['ok' => true, 'message' => 'Your message has been submitted.'], 201);

        case 'list':
            requireAdmin();
            $rows = $pdo->query(
                "SELECT id, name, email, inquiry_type AS type, message, status,
                        DATE_FORMAT(created_at, '%Y-%m-%dT%H:%i:%s+08:00') AS createdAt
                 FROM support_inquiries
                 ORDER BY id DESC"
            )->fetchAll();
            respond(['ok' => true, 'inquiries' => $rows]);

        case 'update_status':
            requireAdmin();
            $input  = jsonInput();
            $id     = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            $status = textField($input, 'status');

            if ($id === false || !in_array($status, ['new', 'in_progress', 'resolved'], true)) {
                fail('Invalid inquiry or status.', 422);
            }

            $stmt = $pdo->prepare('UPDATE support_inquiries SET status = ? WHERE id = ?');
            $stmt->execute([$status, $id]);

            // rowCount() is 0 when the status did not change, so check the row exists
            $check = $pdo->prepare('SELECT id FROM support_inquiries WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetch()) {
                fail('Inquiry not found.', 404);
            }
            respond(['ok' => true]);

        case 'delete':
            requireAdmin();
            $input = jsonInput();
            $id    = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false) {
                fail('Invalid inquiry.', 422);
            }
            $stmt = $pdo->prepare('DELETE FROM support_inquiries WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) {
                fail('Inquiry not found.', 404);
            }
            respond(['ok' => true]);

        default:
            fail('Unknown action.', 404);
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    fail('Database error. Check that the SQL in README.md was run.', 500);
}
