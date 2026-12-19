<?php
require_once 'auth.php';
requireAdmin();
require_once 'db.php';

$message = '';
$error = '';

// Add employee and automatically create a linked employee login account.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_employee'])) {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $designation = trim($_POST['designation'] ?? '');
    $salary = (float)($_POST['salary'] ?? 0);
    $temporaryPassword = $_POST['account_password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid name and email address.";
    } elseif ($salary < 0) {
        $error = "Salary cannot be negative.";
    } elseif (strlen($temporaryPassword) < 8) {
        $error = "Temporary password must be at least 8 characters.";
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $userExists = $check->get_result()->num_rows > 0;
        $check->close();

        if ($userExists) {
            $error = "A login account already exists for this email address.";
        } else {
            $conn->begin_transaction();

            try {
                $stmt = $conn->prepare(
                    "INSERT INTO employees
                    (name, email, phone, department, designation, salary)
                    VALUES (?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param(
                    "sssssd",
                    $name, $email, $phone, $department, $designation, $salary
                );

                if (!$stmt->execute()) {
                    throw new Exception("Could not create employee. The email may already exist.");
                }

                $employeeId = (int)$conn->insert_id;
                $stmt->close();

                // Use the email prefix as username; add a number if already taken.
                $parts = explode('@', $email);
                $baseUsername = strtolower(preg_replace('/[^a-z0-9_]/', '', $parts[0]));
                if ($baseUsername === '') {
                    $baseUsername = 'employee';
                }

                $username = $baseUsername;
                $suffix = 1;
                $checkUsername = $conn->prepare("SELECT id FROM users WHERE username = ?");

                do {
                    $checkUsername->bind_param("s", $username);
                    $checkUsername->execute();
                    $taken = $checkUsername->get_result()->num_rows > 0;
                    if ($taken) {
                        $suffix++;
                        $username = $baseUsername . $suffix;
                    }
                } while ($taken);

                $checkUsername->close();

                $passwordHash = password_hash($temporaryPassword, PASSWORD_DEFAULT);

                $account = $conn->prepare(
                    "INSERT INTO users (username, email, password, role, employee_id)
                     VALUES (?, ?, ?, 'user', ?)"
                );
                $account->bind_param("sssi", $username, $email, $passwordHash, $employeeId);

                if (!$account->execute()) {
                    throw new Exception("Could not create the employee login account.");
                }
                $account->close();

                $conn->commit();

                $_SESSION['new_employee_username'] = $username;
                header("Location: index.php?status=added");
                exit;

            } catch (Throwable $exception) {
                $conn->rollback();
                $error = $exception->getMessage();
            }
        }
    }
}

// Delete employee
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_employee'])) {
    $id = (int)($_POST['id'] ?? 0);

    $stmt = $conn->prepare("DELETE FROM employees WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    header("Location: index.php?status=deleted");
    exit;
}

// Notifications
if (($_GET['status'] ?? '') === 'added') {
    $newUsername = $_SESSION['new_employee_username'] ?? '';
    unset($_SESSION['new_employee_username']);
    $message = "Employee and login account created successfully!" .
        ($newUsername !== '' ? " Login username: " . $newUsername : '');
} elseif (($_GET['status'] ?? '') === 'deleted') {
    $message = "Employee deleted successfully!";
}

// Search employees
$search = trim($_GET['search'] ?? '');
$searchTerm = "%" . $search . "%";

$stmt = $conn->prepare(
    "SELECT * FROM employees
     WHERE name LIKE ?
        OR email LIKE ?
        OR department LIKE ?
     ORDER BY id DESC"
);

$stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

// Dashboard statistics
$total = (int)$conn->query(
    "SELECT COUNT(*) AS total FROM employees"
)->fetch_assoc()['total'];

$departments = (int)$conn->query(
    "SELECT COUNT(DISTINCT department) AS total
     FROM employees
     WHERE department IS NOT NULL AND department != ''"
)->fetch_assoc()['total'];

$totalSalary = (float)$conn->query(
    "SELECT COALESCE(SUM(salary), 0) AS total FROM employees"
)->fetch_assoc()['total'];

$averageSalary = $total > 0 ? $totalSalary / $total : 0;

// Department summary
$departmentResult = $conn->query(
    "SELECT department, COUNT(*) AS employee_count
     FROM employees
     WHERE department IS NOT NULL AND department != ''
     GROUP BY department
     ORDER BY employee_count DESC"
);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management | Admin Dashboard</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .sidebar nav .nav-link {
            display: block;
            text-decoration: none;
        }

        .sidebar nav .nav-link:hover {
            opacity: 0.85;
        }

        .nav-section-title {
            color: #94a3b8;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 18px 12px 8px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logout-btn {
            display: inline-block;
            padding: 9px 14px;
            background: #dc2626;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
        }

        .logout-btn:hover {
            background: #b91c1c;
        }
    </style>
</head>

<body>

<div class="layout">

    <aside class="sidebar">

        <div class="brand">
            <div class="brand-icon">EMS</div>
            <div>
                <h2>EmployeePro</h2>
                <small>Management System</small>
            </div>
        </div>

        <nav>
            <a class="nav-link active" href="index.php">▦ Dashboard</a>
            <a class="nav-link" href="#employees">♙ Employees</a>
            <a class="nav-link" href="#add-employee">＋ Add Employee</a>
            <a class="nav-link" href="#departments">▤ Departments</a>

            <div class="nav-section-title">Management</div>

            <a class="nav-link" href="attendance.php">📅 Attendance</a>
            <a class="nav-link" href="payroll.php">💰 Payroll</a>
            <a class="nav-link" href="leave.php">📝 Leave Management</a>

            <div class="nav-section-title">Analytics</div>

            <a class="nav-link" href="reports.php">📊 Reports & Analytics</a>
        </nav>

        <div class="sidebar-footer">
            <span class="status-dot"></span>
            System Online
        </div>

    </aside>

    <main class="main-content">

        <header class="topbar">

            <div>
                <h1>Admin Dashboard</h1>
                <p>Welcome, <?php echo e($_SESSION['username']); ?>! Manage your employee information.</p>
            </div>

            <div class="admin-profile">

                <div class="avatar">A</div>

                <div>
                    <strong><?php echo e($_SESSION['username']); ?></strong>
                    <small>Admin Panel</small>
                </div>

                <a href="logout.php" class="logout-btn">Logout</a>

            </div>

        </header>

        <?php if ($message): ?>
            <div class="alert success">
                <?php echo e($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <!-- Dashboard Statistics -->
        <section class="stats-grid">

            <div class="stat-card blue">
                <div class="stat-icon">♙</div>
                <p>Total Employees</p>
                <h2><?php echo $total; ?></h2>
                <small>Registered employees</small>
            </div>

            <div class="stat-card purple">
                <div class="stat-icon">▤</div>
                <p>Departments</p>
                <h2><?php echo $departments; ?></h2>
                <small>Active department groups</small>
            </div>

            <div class="stat-card green">
                <div class="stat-icon">₹</div>
                <p>Total Salary</p>
                <h2>₹<?php echo number_format($totalSalary, 2); ?></h2>
                <small>Combined salary records</small>
            </div>

            <div class="stat-card orange">
                <div class="stat-icon">◈</div>
                <p>Average Salary</p>
                <h2>₹<?php echo number_format($averageSalary, 2); ?></h2>
                <small>Average per employee</small>
            </div>

        </section>

        <!-- Add Employee and Department Overview -->
        <section class="content-grid">

            <div class="panel" id="add-employee">

                <div class="section-heading">
                    <div>
                        <h2>Add New Employee</h2>
                        <p>Enter employee information below.</p>
                    </div>
                    <span class="heading-icon">＋</span>
                </div>

                <form method="POST" class="employee-form">

                    <div class="field">
                        <label>Employee Name *</label>
                        <input type="text" name="name"
                               placeholder="Enter full name" required>
                    </div>

                    <div class="field">
                        <label>Email Address *</label>
                        <input type="email" name="email"
                               placeholder="employee@example.com" required>
                    </div>

                    <div class="field">
                        <label>Phone Number</label>
                        <input type="text" name="phone"
                               placeholder="Enter phone number">
                    </div>

                    <div class="field">
                        <label>Department</label>
                        <input type="text" name="department"
                               placeholder="e.g. IT, HR, Finance">
                    </div>

                    <div class="field">
                        <label>Designation</label>
                        <input type="text" name="designation"
                               placeholder="e.g. Developer">
                    </div>

                    <div class="field">
                        <label>Monthly Salary (₹)</label>
                        <input type="number" step="0.01" min="0"
                               name="salary" placeholder="Enter salary">
                    </div>

                    <div class="field">
                        <label>Employee Temporary Password *</label>
                        <input type="password" name="account_password"
                               minlength="8" autocomplete="new-password"
                               placeholder="At least 8 characters" required>
                        <small>Share this temporary password securely with the employee.</small>
                    </div>

                    <button type="submit" name="add_employee" class="primary-btn">
                        + Add Employee
                    </button>

                </form>

            </div>

            <div class="panel" id="departments">

                <div class="section-heading">
                    <div>
                        <h2>Department Overview</h2>
                        <p>Employees by department.</p>
                    </div>
                </div>

                <?php if ($departmentResult->num_rows > 0): ?>

                    <?php while ($dept = $departmentResult->fetch_assoc()): ?>

                        <div class="department-row">

                            <div>
                                <strong><?php echo e($dept['department']); ?></strong>
                                <small>
                                    <?php echo (int)$dept['employee_count']; ?>
                                    employees
                                </small>
                            </div>

                            <span class="department-count">
                                <?php echo (int)$dept['employee_count']; ?>
                            </span>

                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <p class="empty-state">No departments added yet.</p>

                <?php endif; ?>

            </div>

        </section>

        <!-- Employee Records -->
        <section class="panel employee-panel" id="employees">

            <div class="section-heading employee-heading">

                <div>
                    <h2>Employee Records</h2>
                    <p>View, search, edit and delete employees.</p>
                </div>

                <span class="record-count">
                    <?php echo $result->num_rows; ?> Records
                </span>

            </div>

            <form method="GET" class="search-form">

                <input type="text" name="search"
                       placeholder="Search name, email or department..."
                       value="<?php echo e($search); ?>">

                <button type="submit" class="primary-btn">Search</button>
                <a href="index.php" class="clear-btn">Clear</a>

            </form>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Employee</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Department</th>
                            <th>Designation</th>
                            <th>Salary</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <tr>

                                <td>#<?php echo (int)$row['id']; ?></td>

                                <td>
                                    <strong><?php echo e($row['name']); ?></strong>
                                </td>

                                <td><?php echo e($row['email']); ?></td>
                                <td><?php echo e($row['phone']); ?></td>

                                <td>
                                    <span class="department-tag">
                                        <?php echo e($row['department']); ?>
                                    </span>
                                </td>

                                <td><?php echo e($row['designation']); ?></td>

                                <td>
                                    ₹<?php echo number_format((float)$row['salary'], 2); ?>
                                </td>

                                <td>

                                    <div class="actions">

                                        <a class="edit-btn"
                                           href="employee.php?id=<?php echo (int)$row['id']; ?>">
                                            View
                                        </a>

                                        <a class="edit-btn"
                                           href="edit.php?id=<?php echo (int)$row['id']; ?>">
                                            Edit
                                        </a>

                                        <form method="POST"
                                              onsubmit="return confirm('Delete this employee?');">

                                            <input type="hidden" name="id"
                                                   value="<?php echo (int)$row['id']; ?>">

                                            <button type="submit"
                                                    name="delete_employee"
                                                    class="delete-btn">
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty-state">
                                No employees found. Add your first employee above.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer>
            EmployeePro © <?php echo date('Y'); ?> |
            Employee Management System
        </footer>

    </main>

</div>

</body>
</html>
