<?php
/**
 * Authentication & Centralized RBAC Helper
 * Jewellery ERP Management System
 */

require_once __DIR__ . '/../config/database.php';

/**
 * Start a hardened PHP session if not already started
 */
function startSecureSession(): void {
    if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_NONE || headers_sent()) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    $isHttps = isHttpsRequest();
    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

startSecureSession();

/**
 * Destroy session completely including cookie
 */
function destroySessionCompletely(): void {
    if (session_status() === PHP_SESSION_NONE) {
        return;
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Check if user is logged in
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Validate active session against hijacking, timeouts, and DB status
 */
function validateSessionSecurity(): ?string {
    if (!isLoggedIn()) {
        return null;
    }

    // 1. User-Agent binding check (mitigates session hijacking)
    $currentUaHash = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    if (empty($_SESSION['user_agent_hash']) || !hash_equals($_SESSION['user_agent_hash'], $currentUaHash)) {
        logAudit($_SESSION['user_id'] ?? null, 'session_hijack_suspected', 'auth');
        return 'Your session was terminated for security reasons. Please login again.';
    }

    // 2. Idle timeout (fail closed if missing)
    if (empty($_SESSION['last_activity']) || (time() - $_SESSION['last_activity']) >= SESSION_TIMEOUT) {
        return 'Your session has expired due to inactivity. Please login again.';
    }

    // 3. Absolute session lifetime (fail closed if missing)
    if (empty($_SESSION['session_created_at']) || (time() - $_SESSION['session_created_at']) >= SESSION_ABSOLUTE_TIMEOUT) {
        return 'Your session has reached its maximum lifetime. Please login again.';
    }

    // 4. Periodic DB verification (every 60 seconds) to catch deactivated/demoted accounts
    $lastSync = $_SESSION['last_db_sync'] ?? 0;
    if ((time() - $lastSync) >= 60) {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT role, is_active, force_password_change FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $row = $stmt->fetch();
            if (!$row || (int)$row['is_active'] !== 1) {
                return 'Your account is inactive or unavailable. Please contact an administrator.';
            }
            $_SESSION['user_role'] = $row['role'];
            $_SESSION['force_password_change'] = (int)($row['force_password_change'] ?? 0);
            $_SESSION['last_db_sync'] = time();
        } catch (PDOException $e) {
            // If force_password_change column doesn't exist yet on unmigrated DB, fallback gracefully
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare("SELECT role, is_active FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $row = $stmt->fetch();
                if (!$row || (int)$row['is_active'] !== 1) {
                    return 'Your account is inactive or unavailable. Please contact an administrator.';
                }
                $_SESSION['user_role'] = $row['role'];
                $_SESSION['last_db_sync'] = time();
            } catch (PDOException $e2) {
                error_log("Session DB sync error: " . $e2->getMessage());
            }
        }
    }

    $_SESSION['last_activity'] = time();
    return null;
}

/**
 * Require login - redirect to login page if not authenticated
 */
function requireLogin(): void {
    $invalidReason = validateSessionSecurity();
    if ($invalidReason !== null) {
        destroySessionCompletely();
        startSecureSession();
        $_SESSION['flash_message'] = $invalidReason;
        $_SESSION['flash_type'] = 'warning';
        header('Location: ' . url('login.php'));
        exit;
    }

    if (!isLoggedIn()) {
        header('Location: ' . url('login.php'));
        exit;
    }

    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    // Enforce forced password change for default/demo accounts
    if (!empty($_SESSION['force_password_change'])) {
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if (strpos($script, 'profile.php') === false && strpos($script, 'logout.php') === false) {
            $_SESSION['flash_message'] = 'You must change your default password before continuing.';
            $_SESSION['flash_type'] = 'warning';
            header('Location: ' . url('modules/settings/profile.php?force_change=1'));
            exit;
        }
    }
}

/**
 * Check if user has specific role
 */
function hasRole(string $role): bool {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Check if user is Super Admin
 */
function isSuperAdmin(): bool {
    return hasRole('super_admin');
}

/**
 * Check if user is Admin or Super Admin
 */
function isAdmin(): bool {
    return hasRole('admin') || hasRole('super_admin');
}

/**
 * Require admin or super_admin role
 */
function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        logAudit(getCurrentUserId(), 'unauthorized_access', 'auth', null, null, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        $_SESSION['flash_message'] = 'Access denied. Administrator privileges required.';
        $_SESSION['flash_type'] = 'danger';
        header('Location: ' . url('modules/dashboard/index.php'));
        exit;
    }
}

/**
 * Require super_admin role
 */
function requireSuperAdmin(): void {
    requireLogin();
    if (!isSuperAdmin()) {
        logAudit(getCurrentUserId(), 'unauthorized_access', 'auth', null, null, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        $_SESSION['flash_message'] = 'Access denied. Super Admin privileges required.';
        $_SESSION['flash_type'] = 'danger';
        header('Location: ' . url('modules/dashboard/index.php'));
        exit;
    }
}

/**
 * Check module access permission (Centralized RBAC Matrix)
 */
function hasModuleAccess(string $module): bool {
    if (isSuperAdmin()) {
        return true;
    }

    $permissions = [
        'admin' => [
            'dashboard',
            'billing',
            'customers',
            'bill-history',
            'inventory',
            'inventory_view',
            'employees',
            'finance',
            'settings',
            'metal_rates',
            'audit_logs',
        ],
        'employee' => [
            'dashboard',
            'billing',
            'customers',
            'bill-history',
            'inventory_view',
        ],
    ];

    $role = $_SESSION['user_role'] ?? '';
    return in_array($module, $permissions[$role] ?? [], true);
}

/**
 * Require access to a specific module
 */
function requireModuleAccess(string $module): void {
    requireLogin();
    if (!hasModuleAccess($module)) {
        logAudit(getCurrentUserId(), 'unauthorized_module_access', $module, null, null, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        $_SESSION['flash_message'] = 'Access denied. You do not have permission to access this module.';
        $_SESSION['flash_type'] = 'danger';
        header('Location: ' . url('modules/dashboard/index.php'));
        exit;
    }
}

/**
 * Centralized API/AJAX authentication, RBAC, method & CSRF guard
 */
function requireApiAuth(?string $module = null, bool $requirePost = false, bool $verifyCsrf = false): void {
    $invalidReason = validateSessionSecurity();
    if ($invalidReason !== null || !isLoggedIn()) {
        if ($invalidReason !== null) {
            destroySessionCompletely();
        }
        jsonResponse(['success' => false, 'error' => 'Unauthorized', 'message' => 'Authentication required.'], 401);
    }

    if (!empty($_SESSION['force_password_change'])) {
        jsonResponse(['success' => false, 'error' => 'Password change required', 'message' => 'Please change your default password first.'], 403);
    }

    if ($module !== null && !hasModuleAccess($module)) {
        logAudit(getCurrentUserId(), 'unauthorized_api_access', $module, null, null, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        jsonResponse(['success' => false, 'error' => 'Forbidden', 'message' => 'Insufficient permissions.'], 403);
    }

    if ($requirePost && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Method Not Allowed', 'message' => 'POST method required.'], 405);
    }

    if ($verifyCsrf && !verifyCSRFToken()) {
        logAudit(getCurrentUserId(), 'csrf_failure', $module ?? 'api', null, null, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        jsonResponse(['success' => false, 'error' => 'Invalid CSRF token', 'message' => 'Security token expired or invalid.'], 403);
    }
}

/**
 * Get current user ID
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user info
 */
function getCurrentUser(): array {
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? '',
        'role' => $_SESSION['user_role'] ?? '',
        'name' => $_SESSION['user_name'] ?? '',
    ];
}

/**
 * Authenticate user with rate limiting & account lockout
 * Returns ['success' => bool, 'error' => string]
 */
function authenticateUser(string $username, string $password): array {
    $pdo = getDBConnection();
    $ip = getClientIp();

    $lockStatus = isLoginLockedOut($pdo, $username, $ip);
    if ($lockStatus['locked']) {
        logAudit(null, 'login_blocked_lockout', 'auth', null, null, ['username' => $username]);
        return [
            'success' => false,
            'error' => "Too many failed login attempts. Please try again in {$lockStatus['minutes']} minute(s)."
        ];
    }

    $stmt = $pdo->prepare("SELECT u.*, e.first_name, e.last_name
                           FROM users u
                           LEFT JOIN employees e ON u.employee_id = e.id
                           WHERE (u.username = ? OR e.email = ?) AND u.is_active = 1
                           LIMIT 1");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        // Rehash password if algorithm/cost is outdated
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$newHash, $user['id']]);
        }

        clearFailedLogins($pdo, $username, $ip);

        // Prevent session fixation
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        // Set session variables
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_name'] = $user['first_name'] ? $user['first_name'] . ' ' . $user['last_name'] : $user['username'];
        $_SESSION['last_activity'] = time();
        $_SESSION['session_created_at'] = time();
        $_SESSION['last_db_sync'] = time();
        $_SESSION['user_agent_hash'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION['force_password_change'] = (int)($user['force_password_change'] ?? 0);

        rotateCSRFToken();

        // Update last login
        $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);

        // Log the login
        logAudit($user['id'], 'login', 'auth');

        return ['success' => true, 'error' => ''];
    }

    recordFailedLogin($pdo, $username, $ip);
    logAudit(null, 'failed_login', 'auth', null, null, ['username' => $username]);

    return ['success' => false, 'error' => 'Invalid username or password.'];
}

/**
 * Logout user
 */
function logoutUser(): void {
    if (isset($_SESSION['user_id'])) {
        logAudit($_SESSION['user_id'], 'logout', 'auth');
    }
    destroySessionCompletely();
}
