<?php
require_once 'auth.php';
requireAdmin();
require_once 'db.php';

$message = '';
$error = '';

$today = date('Y-m-d');
$selectedDate = $_GET['date'] ?? $today;

$dateCheck = DateTime::createFromFormat('Y-m-d', $selectedDate);

if (!$dateCheck || $dateCheck->format('Y-m-d') !== $selectedDate) {
    $selectedDate = $today;
}

// Mark attendance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_attendance'])) {

    $employeeId = (int)($_POST['employee_id'] ?? 0);
    $attendanceDate = $_POST['attendance_date'] ?? '';
    $status = $_POST['status'] ?? '';

    $validStatuses = ['Present', 'Absent', 'Late'];

    $dateCheck = DateTime::createFromFormat('Y-m-d', $attendanceDate);

    if ($employeeId <= 0 || !in_array($status, $validStatuses, true)
        || !$dateCheck || $dateCheck->format('Y-m-d') !== $attendanceDate) {

        $error = "Please enter valid attendance details.";

    } else {

        $check = $conn->prepare("SELECT id FROM employees WHERE id = ?");
        $check->bind_param("i", $employeeId);
        $check->execute();
        $employeeExists = $check->get_result()->num_rows > 0;
        $check->close();

        if (!$employeeExists) {
            $error = "Selected employee does not exist.";
        } else {

            $stmt = $conn->prepare(
                "INSERT INTO attendance (employee_id, attendance_date, status)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status)"
            );

            $stmt->bind_param("iss", $employeeId, $attendanceDate, $status);

            if ($stmt->execute()) {
                $message = "Attendance saved successfully!";
                $selectedDate = $attendanceDate;
            } else {
                $error = "Unable to save attendance.";
            }

            $stmt->close();
        }
    }
}

// Employees for dropdown
$employees = $conn->query(
    "SELECT id, name FROM employees ORDER BY name ASC"
);

// Attendance summary
$summaryStmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'Present') AS present_count,
        SUM(status = 'Absent') AS absent_count,
        SUM(status = 'Late') AS late_count
     FROM attendance
     WHERE attendance_date = ?"
);

$summaryStmt->bind_param("s", $selectedDate);
$summaryStmt->execute();
$summary = $summaryStmt->get_result()->fetch_assoc();
$summaryStmt->close();

// Attendance records
$recordsStmt = $conn->prepare(
    "SELECT a.id, a.attendance_date, a.status,
            e.id AS employee_id, e.name, e.department
     FROM attendance a
     INNER JOIN employees e ON a.employee_id = e.id
     WHERE a.attendance_date = ?
     ORDER BY e.name ASC"
);

$recordsStmt->bind_param("s", $selectedDate);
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
    <title>Attendance Management</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .attendance-page {
            max-width: 1100px;
            margin: 35px auto;
            padding: 20px;
        }

        .attendance-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
        }

        .attendance-card h2 {
            margin-top: 0;
        }

        .attendance-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
        }

        .attendance-form label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .attendance-form input,
        .attendance-form select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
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

        .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 13px;
        }

        .Present {
            background: #dcfce7;
            color: #166534;
        }

        .Absent {
            background: #fee2e2;
            color: #991b1b;
        }

        .Late {
            background: #fef3c7;
            color: #92400e;
        }

        .attendance-table {
            width: 100%;
            border-collapse: collapse;
        }

        .attendance-table th,
        .attendance-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .attendance-table th {
            background: #f8fafc;
        }

        .attendance-alert {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 7px;
            background: #dcfce7;
            color: #166534;
        }

        .attendance-error {
            background: #fee2e2;
            color: #991b1b;
        }

        .attendance-actions {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .attendance-actions a {
            text-decoration: none;
            color: #2563eb;
        }
    </style>
</head>

<body>

<div class="attendance-page">

    <div style="margin-bottom:25px;">
        <h1>Attendance Management</h1>
        <p>Mark and manage employee daily attendance.</p>
        <a href="index.php">← Back to Dashboard</a>
    </div>

    <?php if ($message): ?>
        <div class="attendance-alert"><?php echo e($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="attendance-alert attendance-error">
            <?php echo e($error); ?>
        </div>
    <?php endif; ?>

    <div class="attendance-card">
        <h2>Mark Employee Attendance</h2>

        <form method="POST" class="attendance-form">

            <div>
                <label>Employee</label>
                <select name="employee_id" required>
                    <option value="">Select Employee</option>

                    <?php while ($employee = $employees->fetch_assoc()): ?>
                        <option value="<?php echo (int)$employee['id']; ?>">
                            <?php echo e($employee['name']); ?>
                        </option>
                    <?php endwhile; ?>

                </select>
            </div>

            <div>
                <label>Attendance Date</label>
                <input type="date" name="attendance_date"
                       value="<?php echo e($selectedDate); ?>" required>
            </div>

            <div>
                <label>Status</label>
                <select name="status" required>
                    <option value="">Select Status</option>
                    <option value="Present">Present</option>
                    <option value="Absent">Absent</option>
                    <option value="Late">Late</option>
                </select>
            </div>

            <div style="align-self:end;">
                <button type="submit" name="mark_attendance"
                        class="primary-btn">
                    Save Attendance
                </button>
            </div>

        </form>
    </div>

    <div class="attendance-card">
        <h2>Attendance Date Filter</h2>

        <form method="GET" class="attendance-actions">
            <input type="date" name="date"
                   value="<?php echo e($selectedDate); ?>" required>

            <button type="submit" class="primary-btn">View Records</button>

            <a href="attendance.php">Today</a>
        </form>
    </div>

    <div class="summary-grid">

        <div class="summary-box">
            <p>Total Marked</p>
            <h2><?php echo (int)($summary['total'] ?? 0); ?></h2>
        </div>

        <div class="summary-box">
            <p>Present</p>
            <h2><?php echo (int)($summary['present_count'] ?? 0); ?></h2>
        </div>

        <div class="summary-box">
            <p>Absent</p>
            <h2><?php echo (int)($summary['absent_count'] ?? 0); ?></h2>
        </div>

        <div class="summary-box">
            <p>Late</p>
            <h2><?php echo (int)($summary['late_count'] ?? 0); ?></h2>
        </div>

    </div>

    <div class="attendance-card">
        <h2>Attendance Records</h2>

        <div style="overflow-x:auto;">
            <table class="attendance-table">

                <thead>
                    <tr>
                        <th>Employee ID</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Date</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($records->num_rows > 0): ?>

                    <?php while ($record = $records->fetch_assoc()): ?>

                        <tr>
                            <td>#<?php echo (int)$record['employee_id']; ?></td>
                            <td><?php echo e($record['name']); ?></td>
                            <td><?php echo e($record['department']); ?></td>
                            <td><?php echo e($record['attendance_date']); ?></td>
                            <td>
                                <span class="status <?php echo e($record['status']); ?>">
                                    <?php echo e($record['status']); ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">No attendance records found for this date.</td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>

</div>

</body>
</html>
