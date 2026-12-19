
<?php
require_once 'auth.php';
requireAdmin();
require_once 'db.php';

$message = '';
$error = '';

$currentMonth = date('Y-m');
$selectedMonth = $_GET['month'] ?? $currentMonth;

$monthCheck = DateTime::createFromFormat('!Y-m', $selectedMonth);
if (!$monthCheck || $monthCheck->format('Y-m') !== $selectedMonth) {
    $selectedMonth = $currentMonth;
}

// Save payroll
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payroll'])) {

    $employeeId = (int)($_POST['employee_id'] ?? 0);
    $month = $_POST['salary_month'] ?? '';
    $amount = (float)($_POST['amount'] ?? 0);
    $status = $_POST['status'] ?? '';

    $validStatuses = ['Paid', 'Pending'];
    $monthCheck = DateTime::createFromFormat('!Y-m', $month);

    if (
        $employeeId <= 0 ||
        $amount <= 0 ||
        !in_array($status, $validStatuses, true) ||
        !$monthCheck ||
        $monthCheck->format('Y-m') !== $month
    ) {
        $error = "Please enter valid payroll details.";
    } else {

        $check = $conn->prepare("SELECT id FROM employees WHERE id = ?");
        $check->bind_param("i", $employeeId);
        $check->execute();
        $employeeExists = $check->get_result()->num_rows > 0;
        $check->close();

        if (!$employeeExists) {
            $error = "Selected employee does not exist.";
        } else {

            $paidAt = $status === 'Paid' ? date('Y-m-d') : null;

            $stmt = $conn->prepare(
                "INSERT INTO payroll
                (employee_id, salary_month, amount, status, paid_at)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                amount = VALUES(amount),
                status = VALUES(status),
                paid_at = VALUES(paid_at)"
            );

            $stmt->bind_param(
                "isdss",
                $employeeId,
                $month,
                $amount,
                $status,
                $paidAt
            );

            if ($stmt->execute()) {
                $message = "Payroll saved successfully!";
                $selectedMonth = $month;
            } else {
                $error = "Unable to save payroll.";
            }

            $stmt->close();
        }
    }
}

// Employee list
$employees = $conn->query(
    "SELECT id, name, salary FROM employees ORDER BY name ASC"
);

// Payroll summary
$summaryStmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(amount), 0) AS total_amount,
        COALESCE(SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END), 0) AS paid_amount,
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN amount ELSE 0 END), 0) AS pending_amount
     FROM payroll
     WHERE salary_month = ?"
);

$summaryStmt->bind_param("s", $selectedMonth);
$summaryStmt->execute();
$summary = $summaryStmt->get_result()->fetch_assoc();
$summaryStmt->close();

// Payroll records
$recordsStmt = $conn->prepare(
    "SELECT p.id, p.salary_month, p.amount, p.status, p.paid_at,
            e.id AS employee_id, e.name, e.department
     FROM payroll p
     INNER JOIN employees e ON p.employee_id = e.id
     WHERE p.salary_month = ?
     ORDER BY e.name ASC"
);

$recordsStmt->bind_param("s", $selectedMonth);
$recordsStmt->execute();
$records = $recordsStmt->get_result();
$recordsStmt->close();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll Management</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .payroll-page {
            max-width: 1100px;
            margin: 35px auto;
            padding: 20px;
        }

        .payroll-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
        }

        .payroll-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
        }

        .payroll-form label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .payroll-form input,
        .payroll-form select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
        }

        .payroll-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .summary-box {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,.05);
        }

        .summary-box h2 {
            margin: 8px 0 0;
        }

        .payroll-table {
            width: 100%;
            border-collapse: collapse;
        }

        .payroll-table th,
        .payroll-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .payroll-table th {
            background: #f8fafc;
        }

        .payment-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .Paid {
            background: #dcfce7;
            color: #166534;
        }

        .Pending {
            background: #fef3c7;
            color: #92400e;
        }

        .payroll-alert {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 7px;
            background: #dcfce7;
            color: #166534;
        }

        .payroll-error {
            background: #fee2e2;
            color: #991b1b;
        }
    </style>
</head>

<body>

<div class="payroll-page">

    <div style="margin-bottom:25px;">
        <h1>Payroll Management</h1>
        <p>Manage employee salaries and monthly payments.</p>
        <a href="index.php">← Back to Dashboard</a>
    </div>

    <?php if ($message): ?>
        <div class="payroll-alert"><?php echo e($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="payroll-alert payroll-error">
            <?php echo e($error); ?>
        </div>
    <?php endif; ?>

    <div class="payroll-card">
        <h2>Add Monthly Payroll</h2>

        <form method="POST" class="payroll-form">

            <div>
                <label>Employee</label>
                <select name="employee_id" required>
                    <option value="">Select Employee</option>

                    <?php while ($employee = $employees->fetch_assoc()): ?>
                        <option value="<?php echo (int)$employee['id']; ?>">
                            <?php echo e($employee['name']); ?>
                            (₹<?php echo number_format((float)$employee['salary'], 2); ?>)
                        </option>
                    <?php endwhile; ?>

                </select>
            </div>

            <div>
                <label>Salary Month</label>
                <input type="month" name="salary_month"
                       value="<?php echo e($selectedMonth); ?>" required>
            </div>

            <div>
                <label>Salary Amount (₹)</label>
                <input type="number" name="amount"
                       min="0.01" step="0.01"
                       placeholder="Enter salary" required>
            </div>

            <div>
                <label>Payment Status</label>
                <select name="status" required>
                    <option value="">Select Status</option>
                    <option value="Paid">Paid</option>
                    <option value="Pending">Pending</option>
                </select>
            </div>

            <div style="align-self:end;">
                <button type="submit" name="save_payroll"
                        class="primary-btn">
                    Save Payroll
                </button>
            </div>

        </form>
    </div>

    <div class="payroll-card">
        <h2>Filter Payroll Month</h2>

        <form method="GET">
            <input type="month" name="month"
                   value="<?php echo e($selectedMonth); ?>" required>

            <button type="submit" class="primary-btn">View Payroll</button>
        </form>
    </div>

    <div class="payroll-summary">

        <div class="summary-box">
            <p>Total Payroll Records</p>
            <h2><?php echo (int)$summary['total']; ?></h2>
        </div>

        <div class="summary-box">
            <p>Total Salary</p>
            <h2>₹<?php echo number_format((float)$summary['total_amount'], 2); ?></h2>
        </div>

        <div class="summary-box">
            <p>Paid Amount</p>
            <h2>₹<?php echo number_format((float)$summary['paid_amount'], 2); ?></h2>
        </div>

        <div class="summary-box">
            <p>Pending Amount</p>
            <h2>₹<?php echo number_format((float)$summary['pending_amount'], 2); ?></h2>
        </div>

    </div>

    <div class="payroll-card">
        <h2>Monthly Payroll Records</h2>

        <div style="overflow-x:auto;">
            <table class="payroll-table">

                <thead>
                    <tr>
                        <th>Employee ID</th>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Month</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Paid Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($records->num_rows > 0): ?>

                    <?php while ($record = $records->fetch_assoc()): ?>

                        <tr>
                            <td>#<?php echo (int)$record['employee_id']; ?></td>
                            <td><?php echo e($record['name']); ?></td>
                            <td><?php echo e($record['department']); ?></td>
                            <td><?php echo e($record['salary_month']); ?></td>
                            <td>₹<?php echo number_format((float)$record['amount'], 2); ?></td>

                            <td>
                                <span class="payment-status <?php echo e($record['status']); ?>">
                                    <?php echo e($record['status']); ?>
                                </span>
                            </td>

                            <td><?php echo e($record['paid_at'] ?? 'Not paid'); ?></td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7">No payroll records found for this month.</td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>

</div>

</body>
</html>
