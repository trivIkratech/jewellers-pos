<?php
/**
 * AJAX Live Metal Rates
 * Jewellery ERP Management System
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

requireApiAuth('billing');

$rates = getCurrentMetalRates();
echo json_encode(['rates' => $rates]);

