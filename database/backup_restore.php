<?php
/**
 * Encrypted Database Backup & Restore Utility (CLI Only)
 * Uses AES-256-GCM authenticated encryption with PBKDF2 key derivation.
 * Jewellery ERP Management System
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI execution only.');
}

require_once __DIR__ . '/../config/database.php';

function printUsage(): void {
    fwrite(STDERR, "Usage:\n");
    fwrite(STDERR, "  php database/backup_restore.php backup <output_file.sql.enc> <passphrase>\n");
    fwrite(STDERR, "  php database/backup_restore.php restore <input_file.sql.enc> <passphrase>\n");
}

if ($argc < 4) {
    printUsage();
    exit(1);
}

$command = $argv[1];
$filePath = $argv[2];
$passphrase = $argv[3];

if (strlen($passphrase) < 12) {
    fwrite(STDERR, "Error: Passphrase must be at least 12 characters long.\n");
    exit(1);
}

$cipher = 'aes-256-gcm';
if (!in_array($cipher, openssl_get_cipher_methods(), true)) {
    fwrite(STDERR, "Error: AES-256-GCM cipher is not available in OpenSSL.\n");
    exit(1);
}

/**
 * Derive 256-bit key using PBKDF2-HMAC-SHA256
 */
function deriveEncryptionKey(string $passphrase, string $salt): string {
    return hash_pbkdf2('sha256', $passphrase, $salt, 100000, 32, true);
}

if ($command === 'backup') {
    $dir = dirname($filePath);
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
        fwrite(STDERR, "Error: Unable to create backup directory.\n");
        exit(1);
    }

    $pdo = getDBConnection();
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    $sqlOut = "-- Jewellery ERP Encrypted SQL Backup\n";
    $sqlOut .= "-- Generated: " . date('c') . "\n\n";
    $sqlOut .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        $safeTable = str_replace('`', '', $table);
        $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_ASSOC);
        $createSql = $createRow['Create Table'] ?? '';
        $sqlOut .= "DROP TABLE IF EXISTS `{$safeTable}`;\n";
        $sqlOut .= $createSql . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `{$safeTable}`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = array_map(static fn($c) => '`' . str_replace('`', '', $c) . '`', array_keys($row));
            $vals = array_map(static function ($v) use ($pdo) {
                return $v === null ? 'NULL' : $pdo->quote((string)$v);
            }, array_values($row));
            $sqlOut .= "INSERT INTO `{$safeTable}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        $sqlOut .= "\n";
    }
    $sqlOut .= "SET FOREIGN_KEY_CHECKS=1;\n";

    $compressed = gzencode($sqlOut, 9);
    $salt = random_bytes(16);
    $iv = random_bytes(12);
    $key = deriveEncryptionKey($passphrase, $salt);
    $tag = '';

    $ciphertext = openssl_encrypt($compressed, $cipher, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($ciphertext === false) {
        fwrite(STDERR, "Error: Encryption failed.\n");
        exit(1);
    }

    $payload = "JERPENC1" . $salt . $iv . $tag . $ciphertext;
    if (file_put_contents($filePath, $payload) === false) {
        fwrite(STDERR, "Error: Failed to write backup file.\n");
        exit(1);
    }
    @chmod($filePath, 0600);
    echo "Backup written & encrypted successfully: {$filePath} (" . strlen($payload) . " bytes)\n";
    exit(0);
}

if ($command === 'restore') {
    if (!is_file($filePath)) {
        fwrite(STDERR, "Error: Backup file not found.\n");
        exit(1);
    }

    $raw = file_get_contents($filePath);
    if ($raw === false || strlen($raw) < 52 || substr($raw, 0, 8) !== 'JERPENC1') {
        fwrite(STDERR, "Error: Invalid encrypted backup format.\n");
        exit(1);
    }

    $salt = substr($raw, 8, 16);
    $iv = substr($raw, 24, 12);
    $tag = substr($raw, 36, 16);
    $ciphertext = substr($raw, 52);

    $key = deriveEncryptionKey($passphrase, $salt);
    $compressed = openssl_decrypt($ciphertext, $cipher, $key, OPENSSL_RAW_DATA, $iv, $tag, '');
    if ($compressed === false) {
        fwrite(STDERR, "Error: Decryption failed (wrong passphrase or corrupted/tampered backup).\n");
        exit(1);
    }

    $sql = gzdecode($compressed);
    if ($sql === false) {
        fwrite(STDERR, "Error: Failed to decompress backup payload.\n");
        exit(1);
    }

    // Use administrative credentials if provided (since runtime DB_USER is least-privilege without DROP/CREATE)
    $restoreUser = getenv('JEWELLERY_DB_ADMIN_USER') ?: DB_USER;
    $restorePass = getenv('JEWELLERY_DB_ADMIN_PASS');
    if ($restorePass === false) {
        $restorePass = DB_PASS;
    }
    $restoreDb = getenv('JEWELLERY_DB_RESTORE_NAME') ?: DB_NAME;

    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . $restoreDb . ";charset=" . DB_CHARSET;
    $restorePdo = new PDO($dsn, $restoreUser, $restorePass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => true,
    ]);
    $restorePdo->exec($sql);
    echo "Database restored successfully from encrypted backup: {$filePath}\n";
    exit(0);
}

printUsage();
exit(1);
