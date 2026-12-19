<?php
require_once 'auth.php';
require_once 'db.php';

// Admin users should use the admin dashboard
if (isAdmin()) {
    header("Location: index.php");
    exit;
}

// Get logged-in employee ID
$employee_id = $_SESSION['employee_id'] ?? null;

if (!$employee_id) {
    exit("Your account is not linked to an employee record. Please contact the administrator.");
}

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// Handle leave application
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["apply_leave"])) {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = "Invalid form submission. Please try again.";
    } else {

        $leave_type = trim($_POST['leave_type'] ?? '');
        $start_date = $_POST['start_date'] ?? '';
        $end_date = $_POST['end_date'] ?? '';
        $reason = trim($_POST['reason'] ?? '');

        $allowed_types = [
            'Sick Leave',
            'Casual Leave',
            'Annual Leave',
            'Emergency Leave'
        ];

        // Validate leave type
        if (!in_array($leave_type, $allowed_types, true)) {
            $error = "Please select a valid leave type.";
        }

        // Validate dates
        elseif (
            !$start_date ||
            !$end_date ||
            !DateTime::createFromFormat('!Y-m-d', $start_date) ||
            !DateTime::createFromFormat('!Y-m-d', $end_date)
        ) {
            $error = "Please enter valid leave dates.";
        }

        elseif ($start_date > $end_date) {
            $error = "End date cannot be before start date.";
        }

        // Validate reason
        elseif (empty($reason)) {
            $error = "Please enter a reason for leave.";
        }

        else {

            // Insert leave request for logged-in employee only
            $stmt = $conn->prepare(
                "INSERT INTO leave_requests
                (employee_id, leave_type, start_date, end_date, reason)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "issss",
                $employee_id,
                $leave_type,
                $start_date,
                $end_date,
                $reason
            );

            if ($stmt->execute()) {

                // Prevent duplicate form submission
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header("Location: employee_portal.php?leave=success");
                exit;

            } else {
                $error = "Unable to submit leave request. Please try again.";
            }
        }
    }
}

// Display success message after redirect
if (isset($_GET['leave']) && $_GET['leave'] === 'success') {
    $message = "Your leave request was submitted successfully!";
}

// Fetch employee profile
$stmt = $conn->prepare(
    "SELECT * FROM employees WHERE id = ?"
);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$employee = $stmt->get_result()->fetch_assoc();

if (!$employee) {
    exit("Employee record not found.");
}

// Fetch attendance records
$stmt = $conn->prepare(
    "SELECT attendance_date, status
     FROM attendance
     WHERE employee_id = ?
     ORDER BY attendance_date DESC"
);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$attendance = $stmt->get_result();

// Attendance statistics
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_days,
        SUM(status = 'Present') AS present_days,
        SUM(status = 'Absent') AS absent_days,
        SUM(status = 'Late') AS late_days
     FROM attendance
     WHERE employee_id = ?"
);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$attendance_stats = $stmt->get_result()->fetch_assoc();

// Fetch payroll records
$stmt = $conn->prepare(
    "SELECT salary_month, amount, status, paid_at
     FROM payroll
     WHERE employee_id = ?
     ORDER BY salary_month DESC"
);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$payroll = $stmt->get_result();

// Fetch leave requests
$stmt = $conn->prepare(
    "SELECT leave_type, start_date, end_date, reason, status
     FROM leave_requests
     WHERE employee_id = ?
     ORDER BY applied_at DESC"
);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$leaves = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Employee Portal</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .portal-section {
            background: #fff;
            padding: 20px;
            margin: 20px 0;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .portal-section h2 {
            margin-bottom: 15px;
        }

        .portal-table {
            width: 100%;
            border-collapse: collapse;
        }

        .portal-table th,
        .portal-table td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        .portal-table th {
            background: #f2f2f2;
        }

        .stats {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin: 15px 0;
        }

        .stat-card {
            flex: 1;
            min-width: 120px;
            padding: 15px;
            background: #f2f6fc;
            border-radius: 8px;
        }

        .logout-link {
            display: inline-block;
            margin-top: 20px;
            padding: 10px 20px;
            background: #dc3545;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .portal-form input,
        .portal-form select,
        .portal-form textarea {
            width: 100%;
            padding: 10px;
            margin: 8px 0 15px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
        }

        .success-message {
            padding: 12px;
            background: #d4edda;
            color: #155724;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        .error-message {
            padding: 12px;
            background: #f8d7da;
            color: #721c24;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        @media (max-width: 600px) {
            .portal-section {
                padding: 12px;
            }

            .portal-table th,
            .portal-table td {
                padding: 8px;
                font-size: 13px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <h1>My Employee Portal</h1>

    <p>
        Welcome,
        <strong><?= htmlspecialchars($employee['name']) ?></strong>
    </p>

    <?php if ($message): ?>
        <div class="success-message">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- MY PROFILE -->
    <div class="portal-section">

        <h2>My Profile</h2>

        <p><strong>Name:</strong>
            <?= htmlspecialchars($employee['name']) ?>
        </p>

        <p><strong>Email:</strong>
            <?= htmlspecialchars($employee['email'] ?? '') ?>
        </p>

        <p><strong>Phone:</strong>
            <?= htmlspecialchars($employee['phone'] ?? '') ?>
        </p>

        <p><strong>Department:</strong>
            <?= htmlspecialchars($employee['department'] ?? '') ?>
        </p>

        <p><strong>Designation:</strong>
            <?= htmlspecialchars($employee['designation'] ?? '') ?>
        </p>

    </div>

    <!-- MY ATTENDANCE -->
    <div class="portal-section">

        <h2>My Attendance</h2>

        <div class="stats">

            <div class="stat-card">
                <h3>Total Days</h3>
                <p><?= (int)($attendance_stats['total_days'] ?? 0) ?></p>
            </div>

            <div class="stat-card">
                <h3>Present</h3>
                <p><?= (int)($attendance_stats['present_days'] ?? 0) ?></p>
            </div>

            <div class="stat-card">
                <h3>Absent</h3>
                <p><?= (int)($attendance_stats['absent_days'] ?? 0) ?></p>
            </div>

            <div class="stat-card">
                <h3>Late</h3>
                <p><?= (int)($attendance_stats['late_days'] ?? 0) ?></p>
            </div>

        </div>

        <div class="table-wrapper">

            <table class="portal-table">

                <tr>
                    <th>Date</th>
                    <th>Status</th>
                </tr>

                <?php if ($attendance->num_rows > 0): ?>

                    <?php while ($row = $attendance->fetch_assoc()): ?>

                        <tr>
                            <td>
                                <?= htmlspecialchars($row['attendance_date']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['status']) ?>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="2">No attendance records found.</td>
                    </tr>

                <?php endif; ?>

            </table>

        </div>

    </div>

    <!-- MY PAYROLL -->
    <div class="portal-section">

        <h2>My Payroll</h2>

        <div class="table-wrapper">

            <table class="portal-table">

                <tr>
                    <th>Salary Month</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Paid Date</th>
                </tr>

                <?php if ($payroll->num_rows > 0): ?>

                    <?php while ($row = $payroll->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars($row['salary_month']) ?>
                            </td>

                            <td>
                                ₹<?= number_format((float)$row['amount'], 2) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['status']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['paid_at'] ?? 'Not Paid') ?>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4">No payroll records found.</td>
                    </tr>

                <?php endif; ?>

            </table>

        </div>

    </div>

    <!-- APPLY FOR LEAVE -->
    <div class="portal-section">

        <h2>Apply for Leave</h2>

        <form method="POST" class="portal-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
            >

            <label>Leave Type</label>

            <select name="leave_type" required>
                <option value="">Select Leave Type</option>
                <option value="Sick Leave">Sick Leave</option>
                <option value="Casual Leave">Casual Leave</option>
                <option value="Annual Leave">Annual Leave</option>
                <option value="Emergency Leave">Emergency Leave</option>
            </select>

            <label>Start Date</label>

            <input
                type="date"
                name="start_date"
                required
            >

            <label>End Date</label>

            <input
                type="date"
                name="end_date"
                required
            >

            <label>Reason</label>

            <textarea
                name="reason"
                rows="4"
                placeholder="Enter your reason for leave..."
                required
            ></textarea>

            <button type="submit" name="apply_leave">
                Submit Leave Request
            </button>

        </form>

    </div>

    <!-- MY LEAVE REQUESTS -->
    <div class="portal-section">

        <h2>My Leave Requests</h2>

        <div class="table-wrapper">

            <table class="portal-table">

                <tr>
                    <th>Leave Type</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Reason</th>
                    <th>Status</th>
                </tr>

                <?php if ($leaves->num_rows > 0): ?>

                    <?php while ($row = $leaves->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars($row['leave_type']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['start_date']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['end_date']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['reason'] ?? '') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['status']) ?>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">No leave requests found.</td>
                    </tr>

                <?php endif; ?>

            </table>

        </div>

    </div>

    <a href="logout.php" class="logout-link">Logout</a>

</div>

</body>
</html>

