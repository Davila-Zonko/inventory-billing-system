<?php
require_once 'config.php';
session_start();

if (!isset($_SESSION['user_id'])) respondError('Not authenticated', 401);
$userId = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];
$id = (int)($_GET['id'] ?? 0);

switch ($method) {
    case 'GET':
        $id ? getInvoice($id, $userId) : getInvoices($userId);
        break;
    case 'POST':
        createInvoice($userId);
        break;
    case 'PUT':
        updateInvoice($id, $userId);
        break;
    case 'DELETE':
        deleteInvoice($id, $userId);
        break;
    default:
        respondError('Method not allowed', 405);
}

function generateInvoiceNumber($db, $userId) {
    $year = date('Y');
    $stmt = $db->prepare('SELECT COUNT(*) as cnt FROM invoices WHERE user_id = ? AND YEAR(created_at) = ?');
    $stmt->bind_param('ii', $userId, $year);
    $stmt->execute();
    $cnt = $stmt->get_result()->fetch_assoc()['cnt'] + 1;
    return 'INV-' . $year . '-' . str_pad($cnt, 4, '0', STR_PAD_LEFT);
}

function getInvoices($userId) {
    $db = getDB();
    $status = $_GET['status'] ?? '';
    $search = $_GET['search'] ?? '';

    $sql = 'SELECT i.*, c.name as client_name, c.email as client_email 
            FROM invoices i LEFT JOIN clients c ON i.client_id = c.id 
            WHERE i.user_id = ?';
    $params = [$userId];
    $types = 'i';

    if ($status) { $sql .= ' AND i.status = ?'; $params[] = $status; $types .= 's'; }
    if ($search) { 
        $like = "%$search%";
        $sql .= ' AND (i.invoice_number LIKE ? OR c.name LIKE ?)'; 
        $params[] = $like; $params[] = $like; $types .= 'ss'; 
    }
    $sql .= ' ORDER BY i.created_at DESC';

    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(['success' => true, 'invoices' => $invoices]);
}

function getInvoice($id, $userId) {
    $db = getDB();
    $stmt = $db->prepare('SELECT i.*, c.name as client_name, c.email as client_email, c.phone as client_phone, c.company as client_company, c.address as client_address, c.city as client_city, c.country as client_country FROM invoices i LEFT JOIN clients c ON i.client_id = c.id WHERE i.id = ? AND i.user_id = ?');
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    $invoice = $stmt->get_result()->fetch_assoc();
    if (!$invoice) respondError('Invoice not found', 404);

    $stmt2 = $db->prepare('SELECT * FROM invoice_items WHERE invoice_id = ?');
    $stmt2->bind_param('i', $id);
    $stmt2->execute();
    $invoice['items'] = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt3 = $db->prepare('SELECT * FROM payments WHERE invoice_id = ? ORDER BY payment_date DESC');
    $stmt3->bind_param('i', $id);
    $stmt3->execute();
    $invoice['payments'] = $stmt3->get_result()->fetch_all(MYSQLI_ASSOC);

    respond(['success' => true, 'invoice' => $invoice]);
}

function createInvoice($userId) {
    $data = getInput();
    if (!($data['client_id'] ?? 0)) respondError('Client is required');
    if (empty($data['items'])) respondError('At least one item is required');

    $db = getDB();
    $invoiceNum = generateInvoiceNumber($db, $userId);
    $issueDate = $data['issue_date'] ?? date('Y-m-d');
    $dueDate = $data['due_date'] ?? date('Y-m-d', strtotime('+30 days'));
    $taxRate = (float)($data['tax_rate'] ?? 0);
    $discount = (float)($data['discount'] ?? 0);
    $notes = $data['notes'] ?? '';
    $status = $data['status'] ?? 'draft';
    $clientId = (int)$data['client_id'];

    $subtotal = 0;
    foreach ($data['items'] as $item) {
        $subtotal += (float)$item['quantity'] * (float)$item['unit_price'];
    }
    $taxAmount = $subtotal * $taxRate / 100;
    $total = $subtotal + $taxAmount - $discount;

    $stmt = $db->prepare('INSERT INTO invoices (user_id, client_id, invoice_number, issue_date, due_date, status, subtotal, tax_rate, tax_amount, discount, total, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iissssddddds', $userId, $clientId, $invoiceNum, $issueDate, $dueDate, $status, $subtotal, $taxRate, $taxAmount, $discount, $total, $notes);
    if (!$stmt->execute()) respondError('Failed to create invoice');
    $invoiceId = $db->insert_id;

    foreach ($data['items'] as $item) {
        $itemTotal = (float)$item['quantity'] * (float)$item['unit_price'];
        $stmt2 = $db->prepare('INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, total) VALUES (?, ?, ?, ?, ?)');
        $stmt2->bind_param('isddd', $invoiceId, $item['description'], $item['quantity'], $item['unit_price'], $itemTotal);
        $stmt2->execute();
    }

    getInvoice($invoiceId, $userId);
}

function updateInvoice($id, $userId) {
    if (!$id) respondError('Invoice ID required');
    $data = getInput();
    $db = getDB();

    $stmt = $db->prepare('SELECT id FROM invoices WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) respondError('Invoice not found', 404);

    $taxRate = (float)($data['tax_rate'] ?? 0);
    $discount = (float)($data['discount'] ?? 0);
    $subtotal = 0;
    if (!empty($data['items'])) {
        foreach ($data['items'] as $item) $subtotal += (float)$item['quantity'] * (float)$item['unit_price'];
    }
    $taxAmount = $subtotal * $taxRate / 100;
    $total = $subtotal + $taxAmount - $discount;

    $stmt = $db->prepare('UPDATE invoices SET client_id=?, issue_date=?, due_date=?, status=?, subtotal=?, tax_rate=?, tax_amount=?, discount=?, total=?, notes=? WHERE id=? AND user_id=?');
    $stmt->bind_param('isssdddddsi i', $data['client_id'], $data['issue_date'], $data['due_date'], $data['status'], $subtotal, $taxRate, $taxAmount, $discount, $total, $data['notes'], $id, $userId);
    $stmt->bind_param('isssdddddsii', $data['client_id'], $data['issue_date'], $data['due_date'], $data['status'], $subtotal, $taxRate, $taxAmount, $discount, $total, $data['notes'], $id, $userId);
    $stmt->execute();

    if (!empty($data['items'])) {
        $db->prepare('DELETE FROM invoice_items WHERE invoice_id = ?')->bind_param('i', $id) && $db->prepare('DELETE FROM invoice_items WHERE invoice_id = ?')->execute();
        $del = $db->prepare('DELETE FROM invoice_items WHERE invoice_id = ?');
        $del->bind_param('i', $id);
        $del->execute();
        foreach ($data['items'] as $item) {
            $itemTotal = (float)$item['quantity'] * (float)$item['unit_price'];
            $ins = $db->prepare('INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, total) VALUES (?, ?, ?, ?, ?)');
            $ins->bind_param('isddd', $id, $item['description'], $item['quantity'], $item['unit_price'], $itemTotal);
            $ins->execute();
        }
    }
    getInvoice($id, $userId);
}

function deleteInvoice($id, $userId) {
    if (!$id) respondError('Invoice ID required');
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM invoices WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $userId);
    if (!$stmt->execute() || $stmt->affected_rows === 0) respondError('Delete failed or invoice not found');
    respond(['success' => true, 'message' => 'Invoice deleted']);
}
