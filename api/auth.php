<?php
require_once 'config.php';
session_start();

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'register':
        handleRegister();
        break;
    case 'login':
        handleLogin();
        break;
    case 'logout':
        handleLogout();
        break;
    case 'me':
        handleMe();
        break;
    default:
        respondError('Invalid action', 404);
}

function handleRegister() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respondError('Method not allowed', 405);
    $data = getInput();
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    $company = trim($data['company_name'] ?? '');

    if (!$name || !$email || !$password) respondError('Name, email and password are required');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respondError('Invalid email address');
    if (strlen($password) < 6) respondError('Password must be at least 6 characters');

    $db = getDB();
    $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) respondError('Email already registered');

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare('INSERT INTO users (name, email, password, company_name) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('ssss', $name, $email, $hash, $company);
    if (!$stmt->execute()) respondError('Registration failed');

    $userId = $db->insert_id;
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_name'] = $name;
    $_SESSION['user_email'] = $email;

    respond(['success' => true, 'user' => ['id' => $userId, 'name' => $name, 'email' => $email, 'company_name' => $company]]);
}

function handleLogin() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respondError('Method not allowed', 405);
    $data = getInput();
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    if (!$email || !$password) respondError('Email and password are required');

    $db = getDB();
    $stmt = $db->prepare('SELECT id, name, email, password, company_name FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if (!$user || !password_verify($password, $user['password'])) respondError('Invalid email or password');

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email'] = $user['email'];

    respond(['success' => true, 'user' => [
        'id' => $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'company_name' => $user['company_name']
    ]]);
}

function handleLogout() {
    session_destroy();
    respond(['success' => true]);
}

function handleMe() {
    if (!isset($_SESSION['user_id'])) respondError('Not authenticated', 401);
    $db = getDB();
    $stmt = $db->prepare('SELECT id, name, email, company_name, company_address, phone FROM users WHERE id = ?');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user) respondError('User not found', 404);
    respond(['success' => true, 'user' => $user]);
}
