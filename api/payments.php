<?php
require_once 'config.php';
session_start();

if (!isset($_SESSION['user_id'])) respondError('Not authenticated', 401);
$userId = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];
$id = (int)($_GET['id'] ?? 0);

switch ($method) {
    case 'GET':
        getPayments($userId);
        break;
    case 'POST':
        createPayment($userId);
        break;
    case 'DELETE':
        deletePayment($id, $userId);
        break;
    default:
        respondError('Method not allowed', 405);
}

function getPayments($userId) {
    $db = getDB();
    $invoiceId = (int)($_GET['invoice_id'] ?? 0);

    if ($invoiceId) {
        $stmt = $db->prepare('SELECT p.*, i.invoice_number, c.name as client_name FROM payments p JOIN invoices i ON p.invoice_id = i.id JOIN clients c ON i.client_id = c.id WHERE p.invoice_id = ? AND p.user_id = ? ORDER BY p.payment_date DESC');
        $stmt->bind_param('ii', $invoiceId, $userId);
    } else {
        $stmt = $db->prepare('SELECT p.*, i.invoice_number, c.name as client_name FROM payments p JOIN invoices i ON p.invoice_id = i.id JOIN clients c ON i.client_id = c.id WHERE p.user_id = ? ORDER BY p.payment_date DESC LIMIT 100');
        $stmt->bind_param('i', $userId);
    }
    $stmt->execute();
    $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(['success' => true, 'payments' => $payments]);
}

function createPayment($userId) {
    $data = getInput();
    $invoiceId = (int)($data['invoice_id'] ?? 0);
    $amount = (float)($data['amount'] ?? 0);
    $paymentDate = $data['payment_date'] ?? date('Y-m-d');
    $method = $data['method'] ?? 'bank_transfer';
    $reference = $data['reference'] ?? '';
    $notes = $data['notes'] ?? '';

    if (!$invoiceId) respondError('Invoice ID required');
    if ($amount <= 0) respondError('Valid amount required');

    $db = getDB();
    $stmt = $db->prepare('SELECT id, total FROM invoices WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $invoiceId, $userId);
    $stmt->execute();
    $invoice = $stmt->get_result()->fetch_assoc();
    if (!$invoice) respondError('Invoice not found', 404);

    $stmt2 = $db->prepare('INSERT INTO payments (invoice_id, user_id, amount, payment_date, method, reference, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt2->bind_param('iidssss', $invoiceId, $userId, $amount, $paymentDate, $method, $reference, $notes);
    if (!$stmt2->execute()) respondError('Failed to record payment');

    // Check total payments vs invoice total
    $stmt3 = $db->prepare('SELECT SUM(amount) as paid FROM payments WHERE invoice_id = ?');
    $stmt3->bind_param('i', $invoiceId);
    $stmt3->execute();
    $paid = $stmt3->get_result()->fetch_assoc()['paid'];

    if ($paid >= $invoice['total']) {
        $s = $db->prepare('UPDATE invoices SET status = "paid" WHERE id = ?');
        $s->bind_param('i', $invoiceId);
        $s->execute();
    }

    respond(['success' => true, 'message' => 'Payment recorded', 'payment_id' => $db->insert_id, 'total_paid' => $paid]);
}

function deletePayment($id, $userId) {
    if (!$id) respondError('Payment ID required');
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM payments WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $userId);
    if (!$stmt->execute() || $stmt->affected_rows === 0) respondError('Delete failed');
    respond(['success' => true]);
}
