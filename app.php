<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function signed_in(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): void
{
    if (!signed_in()) {
        header('Location: login.php');
        exit;
    }
}

function can_manage(): bool
{
    return in_array(signed_in()['role'] ?? '', ['admin', 'hr_manager'], true);
}

function require_manager(): void
{
    require_login();
    if (!can_manage()) {
        http_response_code(403);
        exit('You do not have permission to perform this action.');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh the page, and try again.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function redirect(string $url = 'index.php'): never
{
    header('Location: ' . $url);
    exit;
}

function remember_cookie_options(int $expires): array
{
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function clear_remember_cookie(): void
{
    setcookie('remember_me', '', remember_cookie_options(time() - 3600));
    unset($_COOKIE['remember_me']);
}

function revoke_remember_token(): void
{
    $cookie = $_COOKIE['remember_me'] ?? '';
    if (is_string($cookie) && preg_match('/^([a-f0-9]{32}):[a-f0-9]{64}$/D', $cookie, $matches)) {
        $stmt = db()->prepare('DELETE FROM remember_tokens WHERE selector = ?');
        $stmt->execute([$matches[1]]);
    }
    clear_remember_cookie();
}

function create_remember_token(int $userId): void
{
    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + 60 * 60 * 24 * 30;
    $stmt = db()->prepare('INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([
        $userId,
        $selector,
        hash('sha256', $validator),
        gmdate('Y-m-d H:i:s', $expires),
    ]);
    setcookie('remember_me', $selector . ':' . $validator, remember_cookie_options($expires));
}

function restore_remembered_session(): void
{
    if (signed_in()) {
        return;
    }

    $cookie = $_COOKIE['remember_me'] ?? '';
    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D', $cookie, $matches)) {
        if ($cookie !== '') {
            clear_remember_cookie();
        }
        return;
    }

    $stmt = db()->prepare(
        'SELECT rt.token_hash, rt.expires_at, u.id, u.username, u.role, u.employee_id
         FROM remember_tokens rt JOIN users u ON u.id = rt.user_id WHERE rt.selector = ?'
    );
    $stmt->execute([$matches[1]]);
    $record = $stmt->fetch();
    if (!$record || strtotime($record['expires_at'] . ' UTC') <= time()
        || !hash_equals($record['token_hash'], hash('sha256', $matches[2]))) {
        if ($record && strtotime($record['expires_at'] . ' UTC') <= time()) {
            $delete = db()->prepare('DELETE FROM remember_tokens WHERE selector = ?');
            $delete->execute([$matches[1]]);
        }
        clear_remember_cookie();
        return;
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => $record['id'],
        'username' => $record['username'],
        'role' => $record['role'],
        'employee_id' => $record['employee_id'],
    ];
}

function audit(string $action, string $entity, ?int $entityId = null): void
{
    $stmt = db()->prepare('INSERT INTO audit_logs (user_id, action, entity, entity_id, ip_address) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        signed_in()['id'] ?? null,
        $action,
        $entity,
        $entityId,
        substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
    ]);
}

restore_remembered_session();

function record_action(string $action): void
{
    require_login();
    verify_csrf();
    if ($action !== 'leave_create' || can_manage()) {
        require_manager();
    }

    try {
        $pdo = db();
        switch ($action) {
            case 'employee_create':
                $stmt = $pdo->prepare(
                    'INSERT INTO employees (first_name, last_name, date_of_birth, gender, email, phone, address, department_id, position, hire_date, supervisor_id)
                     VALUES (:first_name, :last_name, :date_of_birth, :gender, :email, :phone, :address, :department_id, :position, :hire_date, :supervisor_id)'
                );
                $stmt->execute([
                    'first_name' => trim($_POST['first_name'] ?? ''),
                    'last_name' => trim($_POST['last_name'] ?? ''),
                    'date_of_birth' => $_POST['date_of_birth'] ?: null,
                    'gender' => $_POST['gender'] ?: null,
                    'email' => trim($_POST['email'] ?? '') ?: null,
                    'phone' => trim($_POST['phone'] ?? '') ?: null,
                    'address' => trim($_POST['address'] ?? '') ?: null,
                    'department_id' => $_POST['department_id'] ?: null,
                    'position' => trim($_POST['position'] ?? ''),
                    'hire_date' => $_POST['hire_date'] ?? '',
                    'supervisor_id' => $_POST['supervisor_id'] ?: null,
                ]);
                audit('created', 'employee', (int)$pdo->lastInsertId());
                flash('Employee record created.');
                break;

            case 'department_create':
                $stmt = $pdo->prepare('INSERT INTO departments (department_name, location, description) VALUES (?, ?, ?)');
                $stmt->execute([
                    trim($_POST['department_name'] ?? ''),
                    trim($_POST['location'] ?? '') ?: null,
                    trim($_POST['description'] ?? '') ?: null,
                ]);
                audit('created', 'department', (int)$pdo->lastInsertId());
                flash('Department created.');
                break;

            case 'payroll_create':
                $salary = (float)($_POST['salary'] ?? 0);
                $overtime = (float)($_POST['overtime'] ?? 0);
                $deductions = (float)($_POST['deductions'] ?? 0);
                if ($salary < 0 || $overtime < 0 || $deductions < 0 || $deductions > $salary + $overtime) {
                    throw new DomainException('Enter valid amounts; deductions cannot exceed gross pay.');
                }
                if (($_POST['pay_period_end'] ?? '') < ($_POST['pay_period_start'] ?? '')) {
                    throw new DomainException('The pay period end date must be on or after the start date.');
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO payroll (employee_id, pay_period_start, pay_period_end, salary, overtime, deductions, net_pay, payment_method)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    (int)($_POST['employee_id'] ?? 0),
                    $_POST['pay_period_start'] ?? '',
                    $_POST['pay_period_end'] ?? '',
                    $salary,
                    $overtime,
                    $deductions,
                    $salary + $overtime - $deductions,
                    $_POST['payment_method'] ?? 'Direct Deposit',
                ]);
                audit('created', 'payroll', (int)$pdo->lastInsertId());
                flash('Payroll entry added.');
                break;

            case 'benefit_create':
                $stmt = $pdo->prepare(
                    'INSERT INTO benefits (employee_id, benefit_type, enrollment_date, coverage_details, premium_amount) VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    (int)($_POST['employee_id'] ?? 0),
                    trim($_POST['benefit_type'] ?? ''),
                    $_POST['enrollment_date'] ?? '',
                    trim($_POST['coverage_details'] ?? '') ?: null,
                    max(0, (float)($_POST['premium_amount'] ?? 0)),
                ]);
                audit('created', 'benefit', (int)$pdo->lastInsertId());
                flash('Benefit enrollment added.');
                break;

            case 'leave_create':
                $employeeId = can_manage()
                    ? (int)($_POST['employee_id'] ?? 0)
                    : (int)(signed_in()['employee_id'] ?? 0);
                if (!$employeeId) {
                    throw new DomainException('Your account is not linked to an employee record. Ask HR to link it.');
                }
                if (($_POST['end_date'] ?? '') < ($_POST['start_date'] ?? '')) {
                    throw new DomainException('The leave end date must be on or after the start date.');
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO vacation_requests (employee_id, start_date, end_date, comments) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([
                    $employeeId,
                    $_POST['start_date'] ?? '',
                    $_POST['end_date'] ?? '',
                    trim($_POST['comments'] ?? '') ?: null,
                ]);
                audit('created', 'leave_request', (int)$pdo->lastInsertId());
                flash('Leave request submitted.');
                break;

            case 'leave_status':
                $status = $_POST['status'] ?? '';
                if (!in_array($status, ['Approved', 'Denied'], true)) {
                }
                $stmt = $pdo->prepare('UPDATE vacation_requests SET status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP WHERE request_id = ?');
                $stmt->execute([$status, signed_in()['id'], (int)($_POST['request_id'] ?? 0)]);
                audit(strtolower($status), 'leave_request', (int)($_POST['request_id'] ?? 0));
                flash('Leave request ' . strtolower($status) . '.');
                break;

            case 'user_create':
                $password = (string)($_POST['password'] ?? '');
                if (strlen($password) < 10) {
                    throw new DomainException('Use a password with at least 10 characters.');
                }
                $role = $_POST['role'] ?? '';
                if (!in_array($role, ['admin', 'hr_manager', 'employee'], true)) {
                    throw new DomainException('Choose a valid role.');
                }
                $employeeId = $_POST['employee_id'] ?: null;
                if ($role === 'employee' && !$employeeId) {
                    throw new DomainException('Link employee accounts to an employee record.');
                }
                $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, role, employee_id) VALUES (?, ?, ?, ?)');
                $stmt->execute([
                    trim($_POST['username'] ?? ''),
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                    $employeeId,
                ]);
                audit('created', 'user', (int)$pdo->lastInsertId());
                flash('User account created.');
                break;

            default:
                throw new DomainException('Unknown action.');
        }
    } catch (DomainException $exception) {
        flash($exception->getMessage(), 'error');
    } catch (PDOException $exception) {
        $message = $exception->getCode() === '23000'
            ? 'That value conflicts with an existing record or a required linked record.'
            : 'The record could not be saved. Check the information and try again.';
        flash($message, 'error');
    }
    redirect('index.php?page=' . urlencode($_POST['return_page'] ?? 'dashboard'));
}

