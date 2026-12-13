<?php
/**
 * Database Setup & Installation Wizard
 * Jewellery ERP Management System
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

$message = '';
$messageType = 'info';
$installed = false;

// Attempt database connection
$connected = false;
$tablesCount = 0;

try {
    $dsn = "mysql:host=" . DB_HOST . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $connected = true;

    // Check if database exists
    $stmt = $pdo->prepare("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?");
    $stmt->execute([DB_NAME]);
    if ($stmt->fetch()) {
        $pdo->exec("USE `" . str_replace('`', '', DB_NAME) . "`");
        $tStmt = $pdo->query("SHOW TABLES");
        $tables = $tStmt->fetchAll(PDO::FETCH_COLUMN);
        $tablesCount = count($tables);
        if ($tablesCount >= 10) {
            $installed = true;
        }
    }
} catch (PDOException $e) {
    error_log("Setup connection error: " . $e->getMessage());
}

// Block installation actions once installed
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'install') {
    if ($installed) {
        http_response_code(403);
        $message = "Installation is locked because the application is already initialized.";
        $messageType = 'danger';
    } elseif (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = "Invalid security token. Please refresh and try again.";
        $messageType = 'danger';
    } elseif (!$connected) {
        $message = "Cannot install: Unable to connect to the database server. Check your environment configuration.";
        $messageType = 'danger';
    } else {
        $adminUser = trim($_POST['admin_username'] ?? '');
        $adminPass = $_POST['admin_password'] ?? '';
        $adminPassConfirm = $_POST['admin_password_confirm'] ?? '';

        $pwErrors = validatePasswordStrength($adminPass);
        if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $adminUser)) {
            $message = "Admin username must be 3-50 characters (letters, numbers, underscores only).";
            $messageType = 'danger';
        } elseif (!empty($pwErrors)) {
            $message = implode(' ', $pwErrors);
            $messageType = 'danger';
        } elseif ($adminPass !== $adminPassConfirm) {
            $message = "Admin password and confirmation do not match.";
            $messageType = 'danger';
        } else {
            try {
                $sqlFile = __DIR__ . '/database/jewellery_erp.sql';
                if (!is_file($sqlFile)) {
                    throw new Exception("Schema file not found.");
                }

                $safeDbName = str_replace('`', '', DB_NAME);
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo->exec("USE `{$safeDbName}`");

                $sqlContent = file_get_contents($sqlFile);
                $pdo->exec($sqlContent);

                // Replace default admin password with the secure password chosen during setup
                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                $chk = $pdo->prepare("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
                $chk->execute();
                if ($chk->fetch()) {
                    $up = $pdo->prepare("UPDATE users SET username = ?, password = ?, role = 'super_admin', is_active = 1, force_password_change = 0 WHERE username = 'admin'");
                    $up->execute([$adminUser, $hash]);
                } else {
                    $ins = $pdo->prepare("INSERT INTO users (username, password, role, is_active, force_password_change) VALUES (?, ?, 'super_admin', 1, 0)");
                    $ins->execute([$adminUser, $hash]);
                }

                // Disable or require password rotation for any seeded demo staff accounts
                $pdo->exec("UPDATE users SET is_active = 0, force_password_change = 1 WHERE username != " . $pdo->quote($adminUser));

                $message = "Database initialized successfully and Super Admin account created.";
                $messageType = 'success';
                $installed = true;

                $tStmt = $pdo->query("SHOW TABLES");
                $tablesCount = count($tStmt->fetchAll(PDO::FETCH_COLUMN));
            } catch (Exception $e) {
                error_log("Setup installation error: " . $e->getMessage());
                $message = "Installation failed. Please check server logs for details.";
                $messageType = 'danger';
            }
        }
    }
}

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup &amp; Installation - Jewellery ERP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: #F4F6F9;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .setup-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.06);
            width: 100%;
            max-width: 600px;
            padding: 40px;
        }
    </style>
</head>
<body>

    <div class="setup-card">
        <div class="text-center mb-4">
            <div style="width: 64px; height: 64px; background: #213C72; border-radius: 16px; display: inline-flex; align-items: center; justify-content: center; color: #F4B740; font-size: 32px; margin-bottom: 16px;">
                <i class="bi bi-gem"></i>
            </div>
            <h3 class="fw-bold text-dark mb-1">Jewellery ERP System</h3>
            <p class="text-muted fs-sm">Database Setup &amp; Verification Wizard</p>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-<?php echo sanitize($messageType); ?> mb-4">
            <i class="bi bi-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?> me-2"></i>
            <?php echo sanitize($message); ?>
        </div>
        <?php endif; ?>

        <?php if ($installed): ?>
        <div class="text-center">
            <div class="alert alert-success py-3 mb-4">
                <i class="bi bi-shield-lock-fill fs-4 text-success d-block mb-1"></i>
                <strong>Setup Locked &amp; Ready</strong>
                <div class="fs-sm mt-1">The database is already initialized. Public setup access is disabled for security.</div>
            </div>

            <a href="<?php echo url('login.php'); ?>" class="btn btn-primary btn-lg w-100 shadow-sm">
                <i class="bi bi-box-arrow-in-right me-2"></i> Go to Application Login
            </a>
        </div>
        <?php else: ?>
        <!-- System Checks -->
        <div class="card mb-4 bg-light border">
            <div class="card-body">
                <h6 class="fw-bold mb-3">System &amp; Connection Status</h6>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span>PHP Version (PHP 8.0+):</span>
                    <span class="badge bg-success"><?php echo sanitize(PHP_VERSION); ?></span>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span>PDO MySQL Driver:</span>
                    <?php if (extension_loaded('pdo_mysql')): ?>
                    <span class="badge bg-success">Available</span>
                    <?php else: ?>
                    <span class="badge bg-danger">Missing</span>
                    <?php endif; ?>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span>Database Connection:</span>
                    <?php if ($connected): ?>
                    <span class="badge bg-success"><i class="bi bi-check me-1"></i>Connected</span>
                    <?php else: ?>
                    <span class="badge bg-danger"><i class="bi bi-x me-1"></i>Disconnected</span>
                    <?php endif; ?>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span>Target Database:</span>
                    <span class="badge bg-warning text-dark">Not initialized</span>
                </div>
            </div>
        </div>

        <form method="POST" action="">
            <input type="hidden" name="action" value="install">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

            <div class="card mb-3 border">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">Create Initial Super Admin Account</h6>
                    <div class="mb-3">
                        <label class="form-label">Super Admin Username</label>
                        <input type="text" class="form-control" name="admin_username" required pattern="[a-zA-Z0-9_]{3,50}" value="<?php echo sanitize($_POST['admin_username'] ?? ''); ?>" placeholder="e.g. store_owner">
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label">Password</label>
                            <input type="password" class="form-control" name="admin_password" required minlength="8" placeholder="Min 8 chars, mixed case, number &amp; symbol">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" class="form-control" name="admin_password_confirm" required minlength="8">
                        </div>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100 shadow-sm" <?php echo !$connected ? 'disabled' : ''; ?>>
                <i class="bi bi-database-check me-2"></i> Initialize Database &amp; Create Super Admin
            </button>
        </form>
        <?php endif; ?>

        <div class="text-center mt-4 fs-xs text-muted">
            Jewellery ERP Management System &bull; Core PHP 8+ &amp; MySQL
        </div>
    </div>

</body>
</html>
