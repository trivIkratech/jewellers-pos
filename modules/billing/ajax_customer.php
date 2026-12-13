<?php
/**
 * AJAX Customer Search & Quick Add
 * Jewellery ERP Management System
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

requireApiAuth('billing');

$pdo = getDBConnection();
$action = $_GET['action'] ?? 'search';

if ($action === 'lookup_phone') {
    $phone = trim($_GET['phone'] ?? '');
    $digitsOnly = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($digitsOnly) < 4) {
        echo json_encode(['found' => false]);
        exit;
    }
    // Search by exact phone, or ending with the digits
    $stmt = $pdo->prepare("SELECT id, name, phone, email, address, gstin, city, outstanding_balance, total_purchases 
                           FROM customers 
                           WHERE phone = ? OR phone LIKE ? 
                           ORDER BY id DESC LIMIT 1");
    $stmt->execute([$phone, '%' . $digitsOnly]);
    $cust = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($cust) {
        echo json_encode(['found' => true, 'customer' => $cust]);
    } else {
        echo json_encode(['found' => false]);
    }
    exit;
}

if ($action === 'quick_add') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['success' => false, 'message' => 'POST method required.'], 405);
    }
    if (!verifyCSRFToken()) {
        jsonResponse(['success' => false, 'message' => 'Invalid security token.'], 403);
    }
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $gstin = trim($_POST['gstin'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    
    if (empty($name) || !isValidPhone($phone)) {
        echo json_encode(['success' => false, 'message' => 'Valid customer name and phone number are required.']);
        exit;
    }
    if (!isValidEmail($email)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email address format.']);
        exit;
    }
    
    // Check if customer with phone already exists
    $stmt = $pdo->prepare("SELECT id, name, phone, gstin, address, outstanding_balance FROM customers WHERE phone = ?");
    $stmt->execute([$phone]);
    $existing = $stmt->fetch();
    if ($existing) {
        echo json_encode(['success' => true, 'customer' => $existing, 'message' => 'Existing customer selected.']);
        exit;
    }
    
    $stmt = $pdo->prepare("INSERT INTO customers (name, phone, email, address, city, state, pincode, gstin) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$name, $phone, $email, $address, $city, $state, $pincode, $gstin]);
    $customerId = $pdo->lastInsertId();
    
    logAudit(getCurrentUserId(), 'create', 'customers', $customerId, null, ['name' => $name, 'phone' => $phone]);
    
    $customer = [
        'id' => $customerId,
        'name' => $name,
        'phone' => $phone,
        'email' => $email,
        'address' => $address,
        'gstin' => $gstin,
        'outstanding_balance' => 0.00
    ];
    
    echo json_encode(['success' => true, 'customer' => $customer, 'message' => 'Customer added successfully.']);
    exit;
}

// Search
$query = trim($_GET['q'] ?? '');
if (empty($query)) {
    $stmt = $pdo->query("SELECT id, name, phone, email, address, gstin, outstanding_balance 
                         FROM customers WHERE is_active = 1 ORDER BY name ASC LIMIT 10");
    $customers = $stmt->fetchAll();
} else {
    $searchTerm = '%' . $query . '%';
    $stmt = $pdo->prepare("SELECT id, name, phone, email, address, gstin, outstanding_balance 
                           FROM customers 
                           WHERE is_active = 1 AND (name LIKE ? OR phone LIKE ? OR gstin LIKE ?) 
                           ORDER BY name ASC LIMIT 15");
    $stmt->execute([$searchTerm, $searchTerm, $searchTerm]);
    $customers = $stmt->fetchAll();
}

echo json_encode(['customers' => $customers]);

