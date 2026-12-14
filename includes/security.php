<?php
/**
 * Centralized Security Helpers
 * HTTP Headers, Validation, Rate Limiting, Secure Uploads & Error Handling
 * Jewellery ERP Management System
 */

/**
 * Determine if current request is over HTTPS
 */
function isHttpsRequest(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

/**
 * Send HTTP Security Headers
 */
function sendSecurityHeaders(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    if (function_exists('header_remove')) {
        @header_remove('X-Powered-By');
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');

    $csp = implode('; ', [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
        "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com",
        "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:",
        "img-src 'self' data: blob:",
        "connect-src 'self'",
        "worker-src 'self' blob:",
        "frame-ancestors 'self'",
        "base-uri 'self'",
        "form-action 'self'"
    ]);
    header('Content-Security-Policy: ' . $csp);

    if (isHttpsRequest()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * Validate password complexity
 * Requires >= 8 chars, uppercase, lowercase, digit, and special character.
 */
function validatePasswordStrength(string $password): array {
    $errors = [];
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one special character.';
    }
    return $errors;
}

/**
 * Input validation helpers
 */
function isValidEmail(?string $email): bool {
    if ($email === null || $email === '') {
        return true; // optional unless required separately
    }
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function isValidPhone(?string $phone): bool {
    if ($phone === null || $phone === '') {
        return false;
    }
    $digits = preg_replace('/[^0-9]/', '', $phone);
    return strlen($digits) >= 7 && strlen($digits) <= 15;
}

function isValidDate(?string $date, string $format = 'Y-m-d'): bool {
    if (empty($date)) {
        return false;
    }
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

function validateSafeRedirect(string $target, string $default): string {
    $target = trim($target);
    if ($target === '') {
        return $default;
    }
    // Reject protocol-relative or external URLs and CR/LF injection
    if (preg_match('/[\r\n]/', $target) || preg_match('#^(https?:)?//#i', $target)) {
        return $default;
    }
    if ($target[0] !== '/') {
        return $default;
    }
    return $target;
}

/**
 * Neutralize spreadsheet formula injection in CSV exports
 */
function sanitizeCsvCell($value): string {
    $str = (string)$value;
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
        // Keep genuine negative numbers (e.g. -150.00) intact, escape formulas/commands
        if (!preg_match('/^-[0-9]+(\.[0-9]+)?$/', $str)) {
            return "'" . $str;
        }
    }
    return $str;
}

/**
 * Extract CSRF token from POST body or X-CSRF-Token header
 */
function getRequestCSRFToken(): string {
    if (!empty($_POST[CSRF_TOKEN_NAME])) {
        return (string)$_POST[CSRF_TOKEN_NAME];
    }
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        return (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    return '';
}

/**
 * Rotate CSRF token (call on login / password change)
 */
function rotateCSRFToken(): string {
    $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    return $_SESSION[CSRF_TOKEN_NAME];
}

/**
 * Get client IP address safely
 */
function getClientIp(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Ensure security tables exist (login_attempts) and users.force_password_change column
 */
function ensureSecuritySchema(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            username VARCHAR(100) NOT NULL DEFAULT '',
            attempts INT NOT NULL DEFAULT 0,
            locked_until DATETIME DEFAULT NULL,
            last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_ip_user (ip_address, username),
            INDEX idx_locked_until (locked_until)
        ) ENGINE=InnoDB");
    } catch (PDOException $e) {
        error_log("Security schema check (login_attempts): " . $e->getMessage());
    }
}

/**
 * Check if login is currently rate-limited / locked out
 */
function isLoginLockedOut(PDO $pdo, string $username, string $ip): array {
    ensureSecuritySchema($pdo);
    try {
        $stmt = $pdo->prepare("SELECT attempts, locked_until FROM login_attempts WHERE (ip_address = ? AND username = ?) OR (ip_address = ? AND username = '__ip__')");
        $stmt->execute([$ip, strtolower($username), $ip]);
        $rows = $stmt->fetchAll();
        $now = time();
        foreach ($rows as $row) {
            if (!empty($row['locked_until']) && strtotime($row['locked_until']) > $now) {
                $remaining = (int)ceil((strtotime($row['locked_until']) - $now) / 60);
                return ['locked' => true, 'minutes' => max(1, $remaining)];
            }
        }
    } catch (PDOException $e) {
        error_log("Rate limit check error: " . $e->getMessage());
    }
    return ['locked' => false, 'minutes' => 0];
}

/**
 * Record a failed login attempt and lock after threshold
 */
function recordFailedLogin(PDO $pdo, string $username, string $ip): void {
    ensureSecuritySchema($pdo);
    $maxAttempts = 5;
    $lockMinutes = 15;
    $keys = [strtolower($username), '__ip__'];

    try {
        foreach ($keys as $key) {
            $stmt = $pdo->prepare("SELECT id, attempts, last_attempt_at FROM login_attempts WHERE ip_address = ? AND username = ?");
            $stmt->execute([$ip, $key]);
            $row = $stmt->fetch();

            $limit = ($key === '__ip__') ? 15 : $maxAttempts;

            if ($row) {
                // Reset counter if last attempt was > 15 minutes ago
                $reset = (time() - strtotime($row['last_attempt_at'])) > ($lockMinutes * 60);
                $attempts = $reset ? 1 : ((int)$row['attempts'] + 1);
                $lockedUntil = ($attempts >= $limit) ? date('Y-m-d H:i:s', time() + ($lockMinutes * 60)) : null;

                $up = $pdo->prepare("UPDATE login_attempts SET attempts = ?, locked_until = ?, last_attempt_at = NOW() WHERE id = ?");
                $up->execute([$attempts, $lockedUntil, $row['id']]);
            } else {
                $ins = $pdo->prepare("INSERT INTO login_attempts (ip_address, username, attempts, locked_until, last_attempt_at) VALUES (?, ?, 1, NULL, NOW())");
                $ins->execute([$ip, $key]);
            }
        }
    } catch (PDOException $e) {
        error_log("Record failed login error: " . $e->getMessage());
    }
}

/**
 * Clear failed login attempts on success
 */
function clearFailedLogins(PDO $pdo, string $username, string $ip): void {
    ensureSecuritySchema($pdo);
    try {
        $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ? AND username = ?");
        $stmt->execute([$ip, strtolower($username)]);
    } catch (PDOException $e) {
        error_log("Clear failed logins error: " . $e->getMessage());
    }
}

/**
 * Detect MIME type using Fileinfo (with magic-byte fallback if finfo is unavailable)
 */
function detectFileMimeType(string $tmpPath): string {
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = finfo_file($finfo, $tmpPath);
            if (PHP_VERSION_ID < 80100 && function_exists('finfo_close')) {
                @finfo_close($finfo);
            }
            if ($mime) {
                return $mime;
            }
        }
    }
    if (function_exists('mime_content_type')) {
        $mime = @mime_content_type($tmpPath);
        if ($mime) {
            return $mime;
        }
    }
    // Magic-byte fallback
    $fh = @fopen($tmpPath, 'rb');
    if (!$fh) {
        return '';
    }
    $bytes = fread($fh, 12);
    fclose($fh);
    if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) return 'image/jpeg';
    if (strncmp($bytes, "\x89PNG\r\n\x1A\n", 8) === 0) return 'image/png';
    if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') return 'image/webp';
    if (strncmp($bytes, '%PDF-', 5) === 0) return 'application/pdf';
    return 'application/octet-stream';
}

/**
 * Securely validate and store an uploaded file
 *
 * @param array  $file         $_FILES['field']
 * @param string $targetDir    Absolute destination directory
 * @param array  $allowedMap   ['ext' => ['mime1', ...]]
 * @param int    $maxSizeBytes Maximum allowed bytes
 * @param string $prefix       Filename prefix
 * @return array ['success' => bool, 'filename' => string|null, 'error' => string|null]
 */
function handleSecureUpload(array $file, string $targetDir, array $allowedMap, int $maxSizeBytes = 5242880, string $prefix = 'file_'): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'filename' => null, 'error' => 'Invalid upload parameters.'];
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'filename' => null, 'error' => null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'filename' => null, 'error' => 'File upload failed with error code ' . (int)$file['error'] . '.'];
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return ['success' => false, 'filename' => null, 'error' => 'Invalid uploaded file source.'];
    }

    if ($file['size'] <= 0 || $file['size'] > $maxSizeBytes) {
        $maxMb = round($maxSizeBytes / 1048576, 1);
        return ['success' => false, 'filename' => null, 'error' => "File size must be between 1 byte and {$maxMb} MB."];
    }

    $originalName = basename((string)$file['name']);
    // Block double-extension or null-byte tricks
    if (strpos($originalName, "\0") !== false) {
        return ['success' => false, 'filename' => null, 'error' => 'Invalid filename.'];
    }

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!array_key_exists($ext, $allowedMap)) {
        return ['success' => false, 'filename' => null, 'error' => 'File type not allowed.'];
    }

    // Reject if any earlier segment looks like a script extension (e.g. shell.php.jpg)
    $dangerousExts = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'exe', 'sh', 'bat', 'cmd', 'js', 'html', 'htm', 'svg'];
    $parts = explode('.', strtolower($originalName));
    array_pop($parts);
    foreach ($parts as $part) {
        if (in_array($part, $dangerousExts, true)) {
            return ['success' => false, 'filename' => null, 'error' => 'Suspicious filename rejected.'];
        }
    }

    // Validate actual MIME / magic bytes
    $detectedMime = detectFileMimeType($file['tmp_name']);
    if (!in_array($detectedMime, $allowedMap[$ext], true)) {
        return ['success' => false, 'filename' => null, 'error' => 'File content does not match its extension.'];
    }

    // Extra validation for images using getimagesize()
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $imgInfo = @getimagesize($file['tmp_name']);
        if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
            return ['success' => false, 'filename' => null, 'error' => 'Uploaded file is not a valid image.'];
        }
    }

    // Ensure destination directory exists
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0750, true)) {
        return ['success' => false, 'filename' => null, 'error' => 'Unable to prepare upload directory.'];
    }

    // Generate cryptographically random server filename
    $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix);
    $newFilename = $safePrefix . bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $newFilename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'filename' => null, 'error' => 'Failed to save uploaded file.'];
    }

    @chmod($destPath, 0640);

    return ['success' => true, 'filename' => $newFilename, 'error' => null];
}
