<?php
require_once 'config.php';
session_start();

if (!isset($_SESSION['user_id'])) respondError('Not authenticated', 401);
$userId = $_SESSION['user_id'];
$action = $_GET['action'] ?? 'dashboard';

switch ($action) {
    case 'dashboard': getDashboard($userId); break;
    case 'monthly': getMonthlyReport($userId); break;
    case 'clients': getClientReport($userId); break;
    default: respondError('Invalid action', 404);
}

function getDashboard($userId) {
    $db = getDB();

    // Total invoices by status
    $stmt = $db->prepare('SELECT status, COUNT(*) as count, SUM(total) as total FROM invoices WHERE user_id = ? GROUP BY status');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $statusData = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Total revenue (paid invoices)
    $stmt2 = $db->prepare('SELECT COALESCE(SUM(amount),0) as total_received FROM payments WHERE user_id = ?');
    $stmt2->bind_param('i', $userId);
    $stmt2->execute();
    $totalReceived = $stmt2->get_result()->fetch_assoc()['total_received'];

    // Overdue invoices
    $stmt3 = $db->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(total),0) as total FROM invoices WHERE user_id = ? AND status NOT IN ('paid','cancelled') AND due_date < CURDATE()");
    $stmt3->bind_param('i', $userId);
    $stmt3->execute();
    $overdue = $stmt3->get_result()->fetch_assoc();

    // Total clients
    $stmt4 = $db->prepare('SELECT COUNT(*) as cnt FROM clients WHERE user_id = ?');
    $stmt4->bind_param('i', $userId);
    $stmt4->execute();
    $totalClients = $stmt4->get_result()->fetch_assoc()['cnt'];

    // Recent invoices
    $stmt5 = $db->prepare('SELECT i.id, i.invoice_number, i.total, i.status, i.due_date, c.name as client_name FROM invoices i LEFT JOIN clients c ON i.client_id = c.id WHERE i.user_id = ? ORDER BY i.created_at DESC LIMIT 5');
    $stmt5->bind_param('i', $userId);
    $stmt5->execute();
    $recentInvoices = $stmt5->get_result()->fetch_all(MYSQLI_ASSOC);

    // Monthly revenue last 6 months
    $stmt6 = $db->prepare('SELECT DATE_FORMAT(payment_date, "%Y-%m") as month, SUM(amount) as total FROM payments WHERE user_id = ? AND payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY month ORDER BY month');
    $stmt6->bind_param('i', $userId);
    $stmt6->execute();
    $monthlyRevenue = $stmt6->get_result()->fetch_all(MYSQLI_ASSOC);

    respond([
        'success' => true,
        'stats' => [
            'status_breakdown' => $statusData,
            'total_received' => $totalReceived,
            'overdue_count' => $overdue['cnt'],
            'overdue_amount' => $overdue['total'],
            'total_clients' => $totalClients,
        ],
        'recent_invoices' => $recentInvoices,
        'monthly_revenue' => $monthlyRevenue
    ]);
}

function getMonthlyReport($userId) {
    $db = getDB();
    $year = (int)($_GET['year'] ?? date('Y'));

    $stmt = $db->prepare('SELECT MONTH(issue_date) as month, COUNT(*) as invoice_count, SUM(total) as invoiced, SUM(CASE WHEN status="paid" THEN total ELSE 0 END) as paid FROM invoices WHERE user_id = ? AND YEAR(issue_date) = ? GROUP BY month ORDER BY month');
    $stmt->bind_param('ii', $userId, $year);
    $stmt->execute();
    $monthly = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(['success' => true, 'year' => $year, 'data' => $monthly]);
}

function getClientReport($userId) {
    $db = getDB();
    $stmt = $db->prepare('SELECT c.id, c.name, c.company, COUNT(i.id) as invoice_count, COALESCE(SUM(i.total),0) as total_invoiced, COALESCE(SUM(CASE WHEN i.status="paid" THEN i.total ELSE 0 END),0) as total_paid FROM clients c LEFT JOIN invoices i ON c.id = i.client_id WHERE c.user_id = ? GROUP BY c.id ORDER BY total_invoiced DESC');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $clients = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(['success' => true, 'clients' => $clients]);
}
