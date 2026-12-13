<?php
/**
 * Logout
 * Jewellery ERP Management System
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken()) {
        redirect(url('modules/dashboard/index.php'), 'Invalid logout request.', 'danger');
    }
    logoutUser();
    header('Location: ' . url('login.php'));
    exit;
}

// Fallback for direct GET navigation: only log out if not logged in, otherwise redirect safely
if (!isLoggedIn()) {
    header('Location: ' . url('login.php'));
    exit;
}

redirect(url('modules/dashboard/index.php'), 'Please use the Logout button in the menu.', 'info');
