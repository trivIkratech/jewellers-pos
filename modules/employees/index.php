<?php
/**
 * Employee Management - Directory
 * Jewellery ERP Management System
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();

$pageTitle = 'Employee Management';
$pdo = getDBConnection();

$today = date('Y-m-d');

// Fetch employees with linked user accounts
$sql = "SELECT e.*, u.username, u.role as user_role, u.last_login, a.status as today_attendance 
        FROM employees e 
        LEFT JOIN users u ON e.id = u.employee_id 
        LEFT JOIN attendance a ON e.id = a.employee_id AND a.attendance_date = ? 
        ORDER BY e.status ASC, e.first_name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$today]);
$employees = $stmt->fetchAll();

// Statistics
$totalEmp = count($employees);
$activeEmp = 0;
$todayPresent = 0;
$totalSalary = 0.00;

foreach ($employees as $e) {
    if ($e['status'] === 'active') {
        $activeEmp++;
        $totalSalary += (float)$e['salary'];
    }
    if ($e['today_attendance'] === 'present') {
        $todayPresent++;
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<!-- Metrics -->
<div class="row g-2 g-md-3 mb-3 mb-md-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card emp-stat-card h-100">
            <div class="stat-icon primary">
                <i class="bi bi-people"></i>
            </div>
            <div class="stat-details">
                <h3><?php echo $totalEmp; ?></h3>
                <p>Total Staff</p>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card emp-stat-card h-100">
            <div class="stat-icon success">
                <i class="bi bi-person-check"></i>
            </div>
            <div class="stat-details">
                <h3 class="text-success"><?php echo $activeEmp; ?> Active</h3>
                <p>Active Staff</p>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card emp-stat-card h-100">
            <div class="stat-icon info">
                <i class="bi bi-calendar-check"></i>
            </div>
            <div class="stat-details">
                <h3><?php echo $todayPresent; ?> Present</h3>
                <p>Today (<?php echo date('d M'); ?>)</p>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card emp-stat-card h-100">
            <div class="stat-icon warning">
                <i class="bi bi-cash-stack"></i>
            </div>
            <div class="stat-details">
                <h3><?php echo formatCurrency($totalSalary); ?></h3>
                <p>Monthly Payroll</p>
            </div>
        </div>
    </div>
</div>

<!-- Controls -->
<div class="card mb-3 mb-md-4">
    <div class="card-body p-3">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-3">
            <div>
                <h5 class="mb-0 fw-bold text-dark">Staff &amp; Users Directory</h5>
                <small class="text-muted">Manage staff credentials, role-based access, and salary details</small>
            </div>
            <div class="d-flex gap-2">
                <a href="<?php echo url('modules/employees/attendance.php'); ?>" class="btn btn-outline-secondary flex-fill flex-md-grow-0 text-nowrap">
                    <i class="bi bi-calendar-check me-1"></i> Today's Attendance
                </a>
                <a href="<?php echo url('modules/employees/add.php'); ?>" class="btn btn-primary flex-fill flex-md-grow-0 text-nowrap">
                    <i class="bi bi-person-plus-fill me-1"></i> Add Employee
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Employee Directory -->
<div class="card">
    <div class="card-body p-0">
        <!-- Mobile Card List (< 768px) -->
        <div class="d-md-none">
            <?php if (empty($employees)): ?>
            <div class="text-center py-5 text-muted">No employees found.</div>
            <?php else: ?>
            <?php foreach ($employees as $e): ?>
            <div class="p-3 border-bottom emp-mobile-card">
                <!-- Header: Avatar + Name + Role/Status -->
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <div class="user-avatar flex-shrink-0" style="width: 38px; height: 38px;">
                            <?php echo strtoupper(substr($e['first_name'], 0, 1)); ?>
                        </div>
                        <div class="min-w-0">
                            <strong class="text-dark d-block text-truncate"><?php echo sanitize($e['first_name'] . ' ' . $e['last_name']); ?></strong>
                            <div class="fs-xs text-muted text-truncate">
                                <?php echo sanitize($e['designation'] ?: 'Staff'); ?> • <?php echo sanitize($e['department'] ?: 'Showroom'); ?>
                                <?php if ($e['username']): ?>
                                <span class="ms-1 text-primary">@<?php echo sanitize($e['username']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-column align-items-end gap-1 flex-shrink-0">
                        <?php if ($e['user_role'] === 'super_admin'): ?>
                        <span class="badge bg-dark"><i class="bi bi-shield-fill-check me-1 text-warning"></i>Super Admin</span>
                        <?php elseif ($e['user_role'] === 'admin'): ?>
                        <span class="badge bg-danger"><i class="bi bi-shield-lock-fill me-1"></i>Admin</span>
                        <?php elseif ($e['user_role'] === 'employee'): ?>
                        <span class="badge bg-primary"><i class="bi bi-person-fill me-1"></i>Employee</span>
                        <?php else: ?>
                        <span class="badge bg-light text-muted border">No Login</span>
                        <?php endif; ?>
                        <span class="status-badge <?php echo $e['status'] === 'active' ? 'active' : 'inactive'; ?>">
                            <?php echo ucfirst($e['status']); ?>
                        </span>
                    </div>
                </div>

                <!-- Contact Row -->
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2 fs-xs text-muted">
                    <a href="tel:<?php echo sanitize($e['phone']); ?>" class="text-dark text-decoration-none fw-semibold">
                        <i class="bi bi-telephone text-muted me-1"></i><?php echo sanitize($e['phone']); ?>
                    </a>
                    <?php if ($e['email']): ?>
                    <span class="text-truncate"><i class="bi bi-envelope text-muted me-1"></i><?php echo sanitize($e['email']); ?></span>
                    <?php endif; ?>
                </div>

                <!-- Footer: Salary + Attendance + Actions -->
                <div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top border-light-subtle">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <div>
                            <span class="text-muted fs-xs d-block lh-1">Salary</span>
                            <strong class="text-dark fs-sm"><?php echo formatCurrency($e['salary']); ?></strong>
                        </div>
                        <?php if ($e['today_attendance'] === 'present'): ?>
                        <span class="badge bg-success">Present</span>
                        <?php elseif ($e['today_attendance'] === 'absent'): ?>
                        <span class="badge bg-danger">Absent</span>
                        <?php elseif ($e['today_attendance'] === 'half_day'): ?>
                        <span class="badge bg-warning text-dark">Half Day</span>
                        <?php elseif ($e['today_attendance'] === 'leave'): ?>
                        <span class="badge bg-secondary">On Leave</span>
                        <?php else: ?>
                        <span class="badge bg-light text-muted border">Not Marked</span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex gap-1 flex-shrink-0">
                        <a href="<?php echo url('modules/employees/edit.php?id=' . $e['id']); ?>" class="btn btn-sm btn-outline-secondary" title="Edit Employee">
                            <i class="bi bi-pencil"></i> Edit
                        </a>
                        <?php if ($e['id'] != 1 && !($e['user_role'] === 'super_admin' && !isSuperAdmin())): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return confirmDelete(<?php echo htmlspecialchars(json_encode('Remove employee ' . $e['first_name'] . '?'), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode(url('modules/employees/delete.php?id=' . (int)$e['id'])), ENT_QUOTES, 'UTF-8'); ?>);">
                            <i class="bi bi-trash"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Desktop Table (>= 768px) -->
        <div class="table-container d-none d-md-block">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Designation & Dept</th>
                        <th>Contact</th>
                        <th>Role & Access</th>
                        <th>Monthly Salary</th>
                        <th>Today's Attendance</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($employees)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            No employees found.
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($employees as $e): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="user-avatar" style="width: 36px; height: 36px;">
                                    <?php echo strtoupper(substr($e['first_name'], 0, 1)); ?>
                                </div>
                                <div>
                                    <strong class="text-dark d-block"><?php echo sanitize($e['first_name'] . ' ' . $e['last_name']); ?></strong>
                                    <?php if ($e['username']): ?>
                                    <small class="text-muted"><i class="bi bi-person-badge"></i> @<?php echo sanitize($e['username']); ?></small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold text-dark"><?php echo sanitize($e['designation'] ?: 'Staff'); ?></div>
                            <small class="text-muted"><?php echo sanitize($e['department'] ?: 'Showroom'); ?></small>
                        </td>
                        <td>
                            <div class="text-dark"><i class="bi bi-telephone text-muted me-1"></i><?php echo sanitize($e['phone']); ?></div>
                            <?php if ($e['email']): ?>
                            <small class="text-muted"><?php echo sanitize($e['email']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($e['user_role'] === 'super_admin'): ?>
                            <span class="badge bg-dark"><i class="bi bi-shield-fill-check me-1 text-warning"></i>Super Admin</span>
                            <?php elseif ($e['user_role'] === 'admin'): ?>
                            <span class="badge bg-danger"><i class="bi bi-shield-lock-fill me-1"></i>Admin</span>
                            <?php elseif ($e['user_role'] === 'employee'): ?>
                            <span class="badge bg-primary"><i class="bi bi-person-fill me-1"></i>Employee</span>
                            <?php else: ?>
                            <span class="badge bg-light text-muted border">No Login</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong class="text-dark"><?php echo formatCurrency($e['salary']); ?></strong>
                        </td>
                        <td>
                            <?php if ($e['today_attendance'] === 'present'): ?>
                            <span class="badge bg-success">Present</span>
                            <?php elseif ($e['today_attendance'] === 'absent'): ?>
                            <span class="badge bg-danger">Absent</span>
                            <?php elseif ($e['today_attendance'] === 'half_day'): ?>
                            <span class="badge bg-warning text-dark">Half Day</span>
                            <?php elseif ($e['today_attendance'] === 'leave'): ?>
                            <span class="badge bg-secondary">On Leave</span>
                            <?php else: ?>
                            <span class="badge bg-light text-muted border">Not Marked</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="status-badge <?php echo $e['status'] === 'active' ? 'active' : 'inactive'; ?>">
                                <?php echo ucfirst($e['status']); ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-flex justify-content-end gap-1">
                                <a href="<?php echo url('modules/employees/edit.php?id=' . $e['id']); ?>" class="btn btn-sm btn-outline-secondary" title="Edit Employee">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <?php if ($e['id'] != 1 && !($e['user_role'] === 'super_admin' && !isSuperAdmin())): // Protect main admin ?>
                                <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return confirmDelete(<?php echo htmlspecialchars(json_encode('Remove employee ' . $e['first_name'] . '?'), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode(url('modules/employees/delete.php?id=' . (int)$e['id'])), ENT_QUOTES, 'UTF-8'); ?>);">
                                    <i class="bi bi-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.emp-mobile-card:last-child {
    border-bottom: none !important;
}
@media (max-width: 767.98px) {
    .emp-stat-card {
        padding: 12px !important;
        gap: 10px !important;
    }
    .emp-stat-card .stat-icon {
        width: 38px !important;
        height: 38px !important;
        font-size: 1rem !important;
    }
    .emp-stat-card .stat-details h3 {
        font-size: 0.95rem !important;
    }
    .emp-stat-card .stat-details p {
        font-size: 11px !important;
    }
}
</style>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

