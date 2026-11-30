<?php
declare(strict_types=1);
require_once __DIR__ . '/app.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    record_action((string)($_POST['action'] ?? ''));
}

$user = signed_in();
$isManager = can_manage();
$page = $_GET['page'] ?? 'dashboard';
$allowed = ['dashboard', 'employees', 'departments', 'payroll', 'benefits', 'leave', 'users'];
if (!in_array($page, $allowed, true) || (!$isManager && !in_array($page, ['dashboard', 'leave'], true)) || ($page === 'users' && $user['role'] !== 'admin')) {
    $page = 'dashboard';
}
$pageTitles = [
    'dashboard' => 'Overview',
    'employees' => 'Employees',
    'departments' => 'Departments',
    'payroll' => 'Payroll',
    'benefits' => 'Benefits',
    'leave' => 'Leave requests',
    'users' => 'User access',
];
$pdo = db();
$employees = [];
$departments = [];
$supervisors = [];
$rows = [];
$flashMessage = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($isManager) {
    $employees = $pdo->query('SELECT employee_id, first_name, last_name FROM employees WHERE employment_status = "Active" ORDER BY last_name, first_name')->fetchAll();
    $departments = $pdo->query('SELECT department_id, department_name FROM departments ORDER BY department_name')->fetchAll();
    $supervisors = $employees;
}

switch ($page) {
    case 'dashboard':
        if ($isManager) {
            $stats = [
                'employees' => (int)$pdo->query('SELECT COUNT(*) FROM employees WHERE employment_status = "Active"')->fetchColumn(),
                'departments' => (int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn(),
                'pending' => (int)$pdo->query('SELECT COUNT(*) FROM vacation_requests WHERE status = "Pending"')->fetchColumn(),
                'payroll' => (float)$pdo->query('SELECT COALESCE(SUM(net_pay), 0) FROM payroll WHERE DATE_FORMAT(pay_period_start, "%Y-%m") = DATE_FORMAT(CURRENT_DATE, "%Y-%m")')->fetchColumn(),
            ];
            $rows = $pdo->query(
                'SELECT e.employee_id, e.first_name, e.last_name, e.position, e.hire_date, e.employment_status, d.department_name
                 FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                 ORDER BY e.created_at DESC LIMIT 6'
            )->fetchAll();
            $activity = $pdo->query(
                'SELECT a.action, a.entity, a.created_at, u.username FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC LIMIT 5'
            )->fetchAll();
        } else {
            $employeeId = (int)($user['employee_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM vacation_requests WHERE employee_id = ? AND status = "Pending"');
            $stmt->execute([$employeeId]);
            $pendingCount = (int)$stmt->fetchColumn();
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM vacation_requests WHERE employee_id = ?');
            $stmt->execute([$employeeId]);
            $stats = [
                'employees' => $employeeId ? 1 : 0,
                'departments' => (int)$stmt->fetchColumn(),
                'pending' => $pendingCount,
                'payroll' => 0,
            ];
            $stmt = $pdo->prepare(
                'SELECT v.*, e.first_name, e.last_name, e.position FROM vacation_requests v
                 JOIN employees e ON e.employee_id = v.employee_id WHERE v.employee_id = ? ORDER BY v.request_date DESC LIMIT 5'
            );
            $stmt->execute([$employeeId]);
            $rows = $stmt->fetchAll();
            $activity = [];
        }
        break;
    case 'employees':
        $rows = $pdo->query(
            'SELECT e.employee_id, e.first_name, e.last_name, e.email, e.position, e.hire_date, e.employment_status, d.department_name
             FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
             ORDER BY e.last_name, e.first_name'
        )->fetchAll();
        break;
    case 'departments':
        $rows = $pdo->query(
            'SELECT d.department_id, d.department_name, d.location, d.description, COUNT(e.employee_id) AS staff_count
             FROM departments d LEFT JOIN employees e ON e.department_id = d.department_id
             GROUP BY d.department_id ORDER BY d.department_name'
        )->fetchAll();
        break;
    case 'payroll':
        $rows = $pdo->query(
            'SELECT p.*, e.first_name, e.last_name FROM payroll p JOIN employees e ON e.employee_id = p.employee_id
             ORDER BY p.pay_period_start DESC, p.payroll_id DESC LIMIT 100'
        )->fetchAll();
        break;
    case 'benefits':
        $rows = $pdo->query(
            'SELECT b.*, e.first_name, e.last_name FROM benefits b JOIN employees e ON e.employee_id = b.employee_id
             ORDER BY b.enrollment_date DESC LIMIT 100'
        )->fetchAll();
        break;
    case 'leave':
        if ($isManager) {
            $rows = $pdo->query(
                'SELECT v.*, e.first_name, e.last_name, e.position FROM vacation_requests v
                 JOIN employees e ON e.employee_id = v.employee_id ORDER BY v.request_date DESC, v.request_id DESC'
            )->fetchAll();
        } else {
            $stmt = $pdo->prepare(
                'SELECT v.*, e.first_name, e.last_name, e.position FROM vacation_requests v
                 JOIN employees e ON e.employee_id = v.employee_id WHERE v.employee_id = ? ORDER BY v.request_date DESC'
            );
            $stmt->execute([(int)($user['employee_id'] ?? 0)]);
            $rows = $stmt->fetchAll();
        }
        break;
    case 'users':
        $rows = $pdo->query(
            'SELECT u.id, u.username, u.role, u.created_at, e.first_name, e.last_name
             FROM users u LEFT JOIN employees e ON e.employee_id = u.employee_id ORDER BY u.created_at DESC'
        )->fetchAll();
        break;
}

$navigation = [
    ['dashboard', '⌂', 'Overview'],
    ['leave', '◷', 'Leave requests'],
];
if ($isManager) {
    $navigation = [
        ['dashboard', '⌂', 'Overview'],
        ['employees', '♙', 'Employees'],
        ['departments', '▦', 'Departments'],
        ['payroll', 'UGX', 'Payroll'],
        ['benefits', '✚', 'Benefits'],
        ['leave', '◷', 'Leave requests'],
    ];
}
if ($user['role'] === 'admin') {
    $navigation[] = ['users', '⚙', 'User access'];
}
function initials(array $record): string
{
    return strtoupper(substr((string)($record['first_name'] ?? ''), 0, 1) . substr((string)($record['last_name'] ?? ''), 0, 1));
}
function money(mixed $value): string
{
    return 'UGX ' . number_format((float)$value, 0);
}
function post_form(string $action, string $returnPage, array $fields = []): void
{
    echo '<form method="post" class="inline-form"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="return_page" value="' . e($returnPage) . '">';
    foreach ($fields as $name => $value) {
        echo '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
}
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitles[$page]) ?> | PeopleDesk HRIS</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="index.php"><span class="brand-mark">P</span><span>PeopleDesk<small>HUMAN RESOURCES</small></span></a>
        <div class="nav-label">WORKSPACE</div>
        <nav class="nav-list" aria-label="Main navigation">
            <?php foreach ($navigation as [$key, $icon, $label]): ?>
                <a class="nav-link <?= $page === $key ? 'active' : '' ?>" href="index.php?page=<?= e($key) ?>"><span class="nav-icon"><?= e($icon) ?></span><span class="nav-text"><?= e($label) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <div class="profile"><span class="avatar"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></span><div><div class="profile-name"><?= e($user['username']) ?></div><div class="profile-role"><?= e(str_replace('_', ' ', $user['role'])) ?></div></div></div>
            <a class="signout" href="logout.php">↪ <span>Sign out</span></a>
        </div>
    </aside>
    <main class="main">
        <header class="topbar">
            <div class="breadcrumb">Workspace <span aria-hidden="true">/</span> <strong><?= e($pageTitles[$page]) ?></strong></div>
            <div class="top-right"><span class="top-date"><?= e(date('D, M j, Y')) ?></span><span class="avatar"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></span></div>
        </header>
        <section class="content">
            <?php if ($flashMessage): ?><div class="alert <?= e($flashMessage['type']) ?>"><?= e($flashMessage['message']) ?></div><?php endif; ?>
            <?php if ($page === 'dashboard'): ?>
                <div class="page-heading"><div><div class="eyebrow">PEOPLE OPERATIONS</div><h1>Good <?= (int)date('G') < 12 ? 'morning' : ((int)date('G') < 18 ? 'afternoon' : 'evening') ?>, <?= e($user['username']) ?></h1><p>Here’s what’s happening across your workplace today.</p></div></div>
                <div class="stats-grid">
                    <article class="stat-card"><span class="stat-icon tint-brown">♙</span><div class="stat-label"><?= $isManager ? 'Active employees' : 'My profile' ?></div><div class="stat-number"><?= e($stats['employees']) ?></div><div class="stat-note"><?= $isManager ? 'Current workforce' : 'Linked employee record' ?></div></article>
                    <article class="stat-card"><span class="stat-icon tint-green">▦</span><div class="stat-label"><?= $isManager ? 'Departments' : 'My leave requests' ?></div><div class="stat-number"><?= e($stats['departments']) ?></div><div class="stat-note"><?= $isManager ? 'Across the organization' : 'Total submitted' ?></div></article>
                    <article class="stat-card"><span class="stat-icon tint-orange">◷</span><div class="stat-label"><?= $isManager ? 'Pending leave' : 'Leave status' ?></div><div class="stat-number"><?= e($stats['pending']) ?></div><div class="stat-note">Requests awaiting review</div></article>
                    <?php if ($isManager): ?><article class="stat-card"><span class="stat-icon tint-purple currency-mark">UGX</span><div class="stat-label">Payroll this month</div><div class="stat-number" style="font-size:23px"><?= e(money($stats['payroll'])) ?></div><div class="stat-note">Net pay recorded this month</div></article>
                    <?php else: ?><article class="stat-card"><span class="stat-icon tint-purple">✦</span><div class="stat-label">Quick action</div><div class="stat-number" style="font-size:19px">Request leave</div><div class="stat-note"><a href="index.php?page=leave">Submit a request →</a></div></article><?php endif; ?>
                </div>
                <div class="dashboard-grid">
                    <?php if ($isManager): ?>
                    <section class="panel">
                        <div class="panel-head"><h2>Recently added employees</h2><a href="index.php?page=employees">View all →</a></div>
                        <?php if ($rows): ?><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Department</th><th>Position</th><th>Start date</th><th>Status</th></tr></thead><tbody>
                            <?php foreach ($rows as $record): ?><tr><td><div class="person-cell"><span class="mini-avatar"><?= e(initials($record)) ?></span><div><div class="person-name"><?= e($record['first_name'] . ' ' . $record['last_name']) ?></div><div class="person-sub">ID #<?= e($record['employee_id']) ?></div></div></div></td><td><?= e($record['department_name'] ?: '—') ?></td><td><?= e($record['position']) ?></td><td><?= e(date('M j, Y', strtotime($record['hire_date']))) ?></td><td><span class="status <?= e(str_replace(' ', '.', $record['employment_status'])) ?>"><?= e($record['employment_status']) ?></span></td></tr><?php endforeach; ?>
                        </tbody></table></div><?php else: ?><div class="empty">No employee records yet. Add your first employee from the Employees page.</div><?php endif; ?>
                    </section>
                    <div class="panel">
                        <div class="panel-head"><h2>Recent activity</h2><span class="muted">Last 5</span></div>
                        <div class="panel-body"><?php if ($activity): foreach ($activity as $item): ?><div class="activity-item"><span class="activity-dot"></span><div><div class="activity-text"><strong><?= e($item['username'] ?: 'System') ?></strong> <?= e($item['action']) ?> <?= e(str_replace('_', ' ', $item['entity'])) ?></div><div class="activity-time"><?= e(date('M j, g:i a', strtotime($item['created_at']))) ?></div></div></div><?php endforeach; else: ?><div class="empty">Activity will appear here as records are created.</div><?php endif; ?></div>
                        <div class="panel-head"><h2>Quick actions</h2></div>
                        <div class="panel-body shortcut-grid"><a class="shortcut" href="index.php?page=employees"><span>♙</span>Add employee</a><a class="shortcut" href="index.php?page=leave"><span>◷</span>Review leave</a><a class="shortcut" href="index.php?page=payroll"><span>UGX</span>Record payroll</a><a class="shortcut" href="index.php?page=departments"><span>▦</span>Departments</a></div>
                    </div>
                    <?php else: ?>
                        <section class="panel"><div class="panel-head"><h2>My recent leave requests</h2><a href="index.php?page=leave">View all →</a></div>
                            <?php if ($rows): ?><div class="table-wrap"><table><thead><tr><th>Requested dates</th><th>Note</th><th>Status</th></tr></thead><tbody><?php foreach ($rows as $record): ?><tr><td><?= e(date('M j', strtotime($record['start_date']))) ?> – <?= e(date('M j, Y', strtotime($record['end_date']))) ?></td><td><?= e($record['comments'] ?: '—') ?></td><td><span class="status <?= e($record['status']) ?>"><?= e($record['status']) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">You have no recent activity. Use Leave requests to submit a request.</div><?php endif; ?>
                        </section>
                        <div class="panel"><div class="panel-head"><h2>My workspace</h2></div><div class="panel-body shortcut-grid"><a class="shortcut" href="index.php?page=leave"><span>◷</span>Request leave</a></div></div>
                    <?php endif; ?>
                </div>

            <?php elseif ($page === 'employees'): ?>
                <div class="page-heading"><div><div class="eyebrow">PEOPLE DIRECTORY</div><h1>Employees</h1><p>Manage employee records and workplace details.</p></div><a class="button primary" href="#add-employee">＋ Add employee</a></div>
                <div class="content-grid">
                    <section class="panel"><div class="panel-head"><h2>All employees <span class="muted">(<?= count($rows) ?>)</span></h2></div><div class="table-toolbar"><input class="search-input" type="search" placeholder="Search employees..." data-table-search></div>
                        <?php if ($rows): ?><div class="table-wrap"><table class="searchable"><thead><tr><th>Employee</th><th>Department</th><th>Position</th><th>Email</th><th>Hire date</th><th>Status</th></tr></thead><tbody><?php foreach ($rows as $record): ?><tr><td><div class="person-cell"><span class="mini-avatar"><?= e(initials($record)) ?></span><div><div class="person-name"><?= e($record['first_name'] . ' ' . $record['last_name']) ?></div><div class="person-sub">ID #<?= e($record['employee_id']) ?></div></div></div></td><td><?= e($record['department_name'] ?: 'Unassigned') ?></td><td><?= e($record['position']) ?></td><td><?= e($record['email'] ?: '—') ?></td><td><?= e(date('M j, Y', strtotime($record['hire_date']))) ?></td><td><span class="status <?= e(str_replace(' ', '.', $record['employment_status'])) ?>"><?= e($record['employment_status']) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No employees added yet. Create a record using the form.</div><?php endif; ?>
                    </section>
                    <section class="form-card" id="add-employee"><h2>Add employee</h2><p>Enter the employee’s essential information.</p>
                        <form method="post" class="stack-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="employee_create"><input type="hidden" name="return_page" value="employees">
                            <div class="form-row"><label>First name<input name="first_name" required maxlength="80"></label><label>Last name<input name="last_name" required maxlength="80"></label></div>
                            <label>Job title<input name="position" required maxlength="120"></label>
                            <label>Department<select name="department_id"><option value="">Select department</option><?php foreach ($departments as $department): ?><option value="<?= e($department['department_id']) ?>"><?= e($department['department_name']) ?></option><?php endforeach; ?></select></label>
                            <div class="form-row"><label>Hire date<input type="date" name="hire_date" required value="<?= e(date('Y-m-d')) ?>"></label><label>Date of birth<input type="date" name="date_of_birth"></label></div>
                            <label>Email<input type="email" name="email" maxlength="190"></label>
                            <div class="form-row"><label>Phone<input name="phone" maxlength="40"></label><label>Gender<select name="gender"><option value="">Prefer not to say</option><option>Female</option><option>Male</option><option>Non-binary</option><option>Other</option></select></label></div>
                            <label>Supervisor<select name="supervisor_id"><option value="">No supervisor</option><?php foreach ($supervisors as $supervisor): ?><option value="<?= e($supervisor['employee_id']) ?>"><?= e($supervisor['first_name'] . ' ' . $supervisor['last_name']) ?></option><?php endforeach; ?></select></label>
                            <label>Address<textarea name="address"></textarea></label>
                            <button class="button primary">Save employee →</button>
                        </form>
                    </section>
                </div>

            <?php elseif ($page === 'departments'): ?>
                <div class="page-heading"><div><div class="eyebrow">ORGANIZATION</div><h1>Departments</h1><p>Group your people and keep teams organized.</p></div></div>
                <div class="content-grid">
                    <section class="panel"><div class="panel-head"><h2>Departments <span class="muted">(<?= count($rows) ?>)</span></h2></div>
                        <?php if ($rows): ?><div class="table-wrap"><table><thead><tr><th>Department</th><th>Location</th><th>Team size</th><th>Description</th></tr></thead><tbody><?php foreach ($rows as $record): ?><tr><td><div class="person-cell"><span class="mini-avatar">▦</span><div class="person-name"><?= e($record['department_name']) ?></div></div></td><td><?= e($record['location'] ?: '—') ?></td><td><?= e($record['staff_count']) ?> people</td><td><?= e($record['description'] ?: '—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No departments yet. Add a department to organize employees.</div><?php endif; ?>
                    </section>
                    <section class="form-card"><h2>New department</h2><p>Create a team or business unit.</p><form method="post" class="stack-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="department_create"><input type="hidden" name="return_page" value="departments"><label>Department name<input name="department_name" required maxlength="120"></label><label>Location<input name="location" maxlength="160" placeholder="e.g. City Hall, 2nd floor"></label><label>Description<textarea name="description"></textarea></label><button class="button primary">Create department →</button></form></section>
                </div>

            <?php elseif ($page === 'payroll'): ?>
                <div class="page-heading"><div><div class="eyebrow">COMPENSATION</div><h1>Payroll</h1><p>Record pay periods and track net payments.</p></div></div>
                <div class="content-grid"><section class="panel"><div class="panel-head"><h2>Payroll records</h2></div>
                    <?php if ($rows): ?><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Pay period</th><th>Salary</th><th>Overtime</th><th>Deductions</th><th>Net pay</th><th>Method</th></tr></thead><tbody><?php foreach ($rows as $record): ?><tr><td><div class="person-name"><?= e($record['first_name'] . ' ' . $record['last_name']) ?></div></td><td><?= e(date('M j', strtotime($record['pay_period_start']))) ?> – <?= e(date('M j, Y', strtotime($record['pay_period_end']))) ?></td><td><?= e(money($record['salary'])) ?></td><td><?= e(money($record['overtime'])) ?></td><td><?= e(money($record['deductions'])) ?></td><td><strong><?= e(money($record['net_pay'])) ?></strong></td><td><?= e($record['payment_method']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No payroll records yet.</div><?php endif; ?>
                    </section><section class="form-card"><h2>Record payroll</h2><p>Net pay is calculated automatically in UGX.</p><form method="post" class="stack-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="payroll_create"><input type="hidden" name="return_page" value="payroll"><label>Employee<select name="employee_id" required><option value="">Select employee</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['employee_id']) ?>"><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach; ?></select></label><div class="form-row"><label>Period start<input type="date" name="pay_period_start" required></label><label>Period end<input type="date" name="pay_period_end" required></label></div><div class="form-row"><label>Salary (UGX)<input type="number" step="1" min="0" name="salary" required></label><label>Overtime (UGX)<input type="number" step="1" min="0" name="overtime" value="0"></label></div><label>Deductions (UGX)<input type="number" step="1" min="0" name="deductions" value="0"></label><label>Payment method<select name="payment_method"><option>Direct Deposit</option><option>Check</option><option>Other</option></select></label><button class="button primary">Save payroll entry →</button></form></section></div>

            <?php elseif ($page === 'benefits'): ?>
                <div class="page-heading"><div><div class="eyebrow">TOTAL REWARDS</div><h1>Benefits</h1><p>Manage employee benefit enrollments and premiums.</p></div></div>
                <div class="content-grid"><section class="panel"><div class="panel-head"><h2>Enrollments</h2></div>
                    <?php if ($rows): ?><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Benefit</th><th>Enrollment date</th><th>Premium</th><th>Coverage details</th></tr></thead><tbody><?php foreach ($rows as $record): ?><tr><td><div class="person-name"><?= e($record['first_name'] . ' ' . $record['last_name']) ?></div></td><td><?= e($record['benefit_type']) ?></td><td><?= e(date('M j, Y', strtotime($record['enrollment_date']))) ?></td><td><?= e(money($record['premium_amount'])) ?></td><td><?= e($record['coverage_details'] ?: '—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No benefit enrollments yet.</div><?php endif; ?>
                    </section><section class="form-card"><h2>Enroll in a benefit</h2><p>Record an employee’s coverage details.</p><form method="post" class="stack-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="benefit_create"><input type="hidden" name="return_page" value="benefits"><label>Employee<select name="employee_id" required><option value="">Select employee</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['employee_id']) ?>"><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach; ?></select></label><label>Benefit type<input name="benefit_type" required maxlength="120" placeholder="e.g. Health insurance"></label><label>Enrollment date<input type="date" name="enrollment_date" required value="<?= e(date('Y-m-d')) ?>"></label><label>Monthly premium (UGX)<input type="number" min="0" step="1" name="premium_amount" value="0"></label><label>Coverage details<textarea name="coverage_details"></textarea></label><button class="button primary">Save enrollment →</button></form></section></div>

            <?php elseif ($page === 'leave'): ?>
                <div class="page-heading"><div><div class="eyebrow">TIME OFF</div><h1>Leave requests</h1><p><?= $isManager ? 'Review and manage employee time-off requests.' : 'Submit and track your time-off requests.' ?></p></div></div>
                <div class="content-grid"><section class="panel"><div class="panel-head"><h2><?= $isManager ? 'All requests' : 'My requests' ?></h2></div>
                    <?php if ($rows): ?><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Requested</th><th>Dates</th><th>Note</th><th>Status</th><?= $isManager ? '<th>Action</th>' : '' ?></tr></thead><tbody><?php foreach ($rows as $record): ?><tr><td><div class="person-name"><?= e($record['first_name'] . ' ' . $record['last_name']) ?></div><div class="person-sub"><?= e($record['position']) ?></div></td><td><?= e(date('M j, Y', strtotime($record['request_date']))) ?></td><td><?= e(date('M j', strtotime($record['start_date']))) ?> – <?= e(date('M j, Y', strtotime($record['end_date']))) ?></td><td><?= e($record['comments'] ?: '—') ?></td><td><span class="status <?= e($record['status']) ?>"><?= e($record['status']) ?></span></td><?php if ($isManager): ?><td><?php if ($record['status'] === 'Pending'): ?><div class="table-actions"><?php post_form('leave_status', 'leave', ['request_id' => $record['request_id'], 'status' => 'Approved']); ?><button class="button small secondary">Approve</button></form><?php post_form('leave_status', 'leave', ['request_id' => $record['request_id'], 'status' => 'Denied']); ?><button class="button small" style="background:#fff0f0;color:#cb5555">Deny</button></form></div><?php else: ?><span class="muted">Reviewed</span><?php endif; ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No leave requests to show.</div><?php endif; ?>
                    </section><section class="form-card"><h2>New leave request</h2><p>Request time away from work.</p><?php if (!$isManager && empty($user['employee_id'])): ?><div class="alert error">This account is not linked to an employee record. Ask HR to link it.</div><?php else: ?><form method="post" class="stack-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="leave_create"><input type="hidden" name="return_page" value="leave"><?php if ($isManager): ?><label>Employee<select name="employee_id" required><option value="">Select employee</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['employee_id']) ?>"><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach; ?></select></label><?php endif; ?><div class="form-row"><label>Start date<input type="date" name="start_date" required></label><label>End date<input type="date" name="end_date" required></label></div><label>Note<textarea name="comments" placeholder="Add context for your request"></textarea></label><button class="button primary">Submit request →</button></form><?php endif; ?></section></div>

            <?php elseif ($page === 'users'): ?>
                <div class="page-heading"><div><div class="eyebrow">ADMINISTRATION</div><h1>User access</h1><p>Create accounts and assign the appropriate access level.</p></div></div>
                <div class="content-grid"><section class="panel"><div class="panel-head"><h2>Accounts</h2></div>
                    <?php if ($rows): ?><div class="table-wrap"><table><thead><tr><th>Username</th><th>Role</th><th>Linked employee</th><th>Created</th></tr></thead><tbody><?php foreach ($rows as $record): ?><tr><td><div class="person-name"><?= e($record['username']) ?></div></td><td><span class="status"><?= e(str_replace('_', ' ', $record['role'])) ?></span></td><td><?= e(trim(($record['first_name'] ?? '') . ' ' . ($record['last_name'] ?? '')) ?: '—') ?></td><td><?= e(date('M j, Y', strtotime($record['created_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No user accounts found.</div><?php endif; ?>
                    </section><section class="form-card"><h2>Create account</h2><p>Share credentials securely with the new user.</p><form method="post" class="stack-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="user_create"><input type="hidden" name="return_page" value="users"><label>Username<input name="username" required maxlength="80"></label><label>Password <span class="muted">(10 characters minimum)</span><input type="password" name="password" required minlength="10" autocomplete="new-password"></label><label>Role<select name="role"><option value="employee">Employee</option><option value="hr_manager">HR manager</option><option value="admin">Admin</option></select></label><label>Linked employee<select name="employee_id"><option value="">No linked employee</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['employee_id']) ?>"><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach; ?></select></label><button class="button primary">Create account →</button></form></section></div>
            <?php endif; ?>
        </section>
    </main>
</div>
<script>
document.querySelectorAll('[data-table-search]').forEach(function (input) {
    input.addEventListener('input', function () {
        var query = input.value.toLowerCase();
        document.querySelectorAll('table.searchable tbody tr').forEach(function (row) {
            row.hidden = !row.textContent.toLowerCase().includes(query);
        });
    });
});
</script>
</body>
</html>
