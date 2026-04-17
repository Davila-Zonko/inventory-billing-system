<?php
require_once 'config.php';
session_start();

if (!isset($_SESSION['user_id'])) respondError('Not authenticated', 401);
$userId = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$id = (int)($_GET['id'] ?? 0);

switch ($method) {
    case 'GET':
        $id ? getClient($id, $userId) : getClients($userId);
        break;
    case 'POST':
        createClient($userId);
        break;
    case 'PUT':
        updateClient($id, $userId);
        break;
    case 'DELETE':
        deleteClient($id, $userId);
        break;
    default:
        respondError('Method not allowed', 405);
}

function getClients($userId) {
    $db = getDB();
    $search = $_GET['search'] ?? '';
    if ($search) {
        $like = "%$search%";
        $stmt = $db->prepare('SELECT * FROM clients WHERE user_id = ? AND (name LIKE ? OR email LIKE ? OR company LIKE ?) ORDER BY name');
        $stmt->bind_param('isss', $userId, $like, $like, $like);
    } else {
        $stmt = $db->prepare('SELECT * FROM clients WHERE user_id = ? ORDER BY name');
        $stmt->bind_param('i', $userId);
    }
    $stmt->execute();
    $clients = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(['success' => true, 'clients' => $clients]);
}

function getClient($id, $userId) {
    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM clients WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    $client = $stmt->get_result()->fetch_assoc();
    if (!$client) respondError('Client not found', 404);
    respond(['success' => true, 'client' => $client]);
}

function createClient($userId) {
    $data = getInput();
    $name = trim($data['name'] ?? '');
    if (!$name) respondError('Client name is required');

    $db = getDB();
    $stmt = $db->prepare('INSERT INTO clients (user_id, name, email, phone, company, address, city, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $email = $data['email'] ?? '';
    $phone = $data['phone'] ?? '';
    $company = $data['company'] ?? '';
    $address = $data['address'] ?? '';
    $city = $data['city'] ?? '';
    $country = $data['country'] ?? '';
    $stmt->bind_param('issssss s', $userId, $name, $email, $phone, $company, $address, $city, $country);
    $stmt->bind_param('isssssss', $userId, $name, $email, $phone, $company, $address, $city, $country);
    if (!$stmt->execute()) respondError('Failed to create client');
    $clientId = $db->insert_id;
    
    $stmt2 = $db->prepare('SELECT * FROM clients WHERE id = ?');
    $stmt2->bind_param('i', $clientId);
    $stmt2->execute();
    $client = $stmt2->get_result()->fetch_assoc();
    respond(['success' => true, 'client' => $client], 201);
}

function updateClient($id, $userId) {
    if (!$id) respondError('Client ID required');
    $data = getInput();
    $name = trim($data['name'] ?? '');
    if (!$name) respondError('Client name is required');

    $db = getDB();
    $stmt = $db->prepare('UPDATE clients SET name=?, email=?, phone=?, company=?, address=?, city=?, country=? WHERE id=? AND user_id=?');
    $stmt->bind_param('sssssssii', $data['name'], $data['email'], $data['phone'], $data['company'], $data['address'], $data['city'], $data['country'], $id, $userId);
    if (!$stmt->execute() || $stmt->affected_rows === 0) respondError('Update failed or client not found');

    $stmt2 = $db->prepare('SELECT * FROM clients WHERE id = ?');
    $stmt2->bind_param('i', $id);
    $stmt2->execute();
    respond(['success' => true, 'client' => $stmt2->get_result()->fetch_assoc()]);
}

function deleteClient($id, $userId) {
    if (!$id) respondError('Client ID required');
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM clients WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $userId);
    if (!$stmt->execute() || $stmt->affected_rows === 0) respondError('Delete failed or client not found');
    respond(['success' => true, 'message' => 'Client deleted']);
}
