<?php
require_once 'auth.php';
requireAdmin();
require_once 'db.php';

$message = '';
$error = '';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = "Invalid form submission. Please try again.";
    }

    // Admin applies leave for an employee
    elseif (isset($_POST['apply_leave'])) {

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $leaveType = trim($_POST['leave_type'] ?? '');
        $startDate = $_POST['start_date'] ?? '';
        $endDate = $_POST['end_date'] ?? '';
        $reason = trim($_POST['reason'] ?? '');

        $validTypes = [
            'Casual Leave',
            'Sick Leave',
            'Earned Leave',
            'Annual Leave',
            'Emergency Leave'
        ];

        $start = DateTime::createFromFormat('!Y-m-d', $startDate);
        $end = DateTime::createFromFormat('!Y-m-d', $endDate);

        if (
            $employeeId <= 0 ||
            !in_array($leaveType, $validTypes, true) ||
            !$start || !$end ||
            $start->format('Y-m-d') !== $startDate ||
            $end->format('Y-m-d') !== $endDate ||
            $end < $start ||
            $reason === ''
        ) {
            $error = "Please enter valid leave details.";
        } else {

            $check = $conn->prepare(
                "SELECT id FROM employees WHERE id = ?"
            );
            $check->bind_param("i", $employeeId);
            $check->execute();

            $exists = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$exists) {
                $error = "Selected employee does not exist.";
            } else {

                $stmt = $conn->prepare(
                    "INSERT INTO leave_requests
                    (employee_id, leave_type, start_date, end_date, reason)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "issss",
                    $employeeId,
                    $leaveType,
                    $startDate,
                    $endDate,
                    $reason
                );

                if ($stmt->execute()) {
                    $stmt->close();
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    header("Location: leave.php?success=applied");
                    exit;
                } else {
                    $error = "Unable to submit leave application.";
                    $stmt->close();
                }
            }
        }
    }

    // Approve or reject leave
    elseif (isset($_POST['update_status'])) {

        $leaveId = (int)($_POST['leave_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        if (
            $leaveId <= 0 ||
            !in_array($status, ['Approved', 'Rejected'], true)
        ) {
            $error = "Invalid leave status.";
        } else {

            $stmt = $conn->prepare(
                "UPDATE leave_requests
                 SET status = ?
                 WHERE id = ? AND status = 'Pending'"
            );

            $stmt->bind_param("si", $status, $leaveId);

            if ($stmt->execute() && $stmt->affected_rows > 0) {
                $stmt->close();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header("Location: leave.php?success=updated");
                exit;
            } else {
                $error = "Leave request not found or already processed.";
                $stmt->close();
            }
        }
    }
}

// Success messages
if (isset($_GET['success'])) {
    if ($_GET['success'] === 'updated') {
        $message = "Leave status updated successfully!";
    } elseif ($_GET['success'] === 'applied') {
        $message = "Leave application submitted successfully!";
    }
}

// Employee list
$employees = $conn->query(
    "SELECT id, name FROM employees ORDER BY name ASC"
);

// Leave summary
$summary = $conn->query(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'Pending'), 0) AS pending,
        COALESCE(SUM(status = 'Approved'), 0) AS approved,
        COALESCE(SUM(status = 'Rejected'), 0) AS rejected
     FROM leave_requests"
)->fetch_assoc();

// All leave records
$records = $conn->query(
    "SELECT l.*, e.name, e.department
     FROM leave_requests l
     INNER JOIN employees e ON l.employee_id = e.id
     ORDER BY l.applied_at DESC"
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

<title>Leave Management</title>

<link rel="stylesheet" href="style.css">

<style>
.leave-page {
    max-width: 1150px;
    margin: 35px auto;
    padding: 20px;
}

.leave-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 15px rgba(0,0,0,.06);
}

.leave-form {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(190px,1fr));
    gap: 15px;
}

.leave-form label {
    display: block;
    margin-bottom: 7px;
    font-weight: 600;
}

.leave-form input,
.leave-form select,
.leave-form textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 7px;
    box-sizing: border-box;
}

.leave-form textarea {
    min-height: 45px;
}

.leave-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(160px,1fr));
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

.leave-table {
    width: 100%;
    border-collapse: collapse;
}

.leave-table th,
.leave-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.leave-table th {
    background: #f8fafc;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.Pending {
    background: #fef3c7;
    color: #92400e;
}

.Approved {
    background: #dcfce7;
    color: #166534;
}

.Rejected {
    background: #fee2e2;
    color: #991b1b;
}

.alert {
    padding: 12px;
    margin-bottom: 15px;
    border-radius: 7px;
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.action-form {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.action-form button {
    padding: 7px 10px;
    border: none;
    border-radius: 5px;
    cursor: pointer;
}

.approve-btn {
    background: #16a34a;
    color: white;
}

.reject-btn {
    background: #dc2626;
    color: white;
}

@media(max-width: 600px) {
    .leave-page {
        padding: 10px;
    }

    .leave-card {
        padding: 15px;
    }

    .leave-table {
        min-width: 850px;
    }
}
</style>
</head>

<body>

<div class="leave-page">

    <div style="margin-bottom:25px;">
        <h1>Leave Management</h1>
        <p>Apply for leave and manage employee leave requests.</p>
        <a href="index.php">← Back to Dashboard</a>
    </div>

    <?php if ($message): ?>
        <div class="alert">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error">
            <?php echo e($error); ?>
        </div>
    <?php endif; ?>

    <!-- Admin Leave Application -->
    <div class="leave-card">

        <h2>Apply for Leave</h2>

        <form method="POST" class="leave-form">

            <input type="hidden" name="csrf_token"
                   value="<?php echo e($_SESSION['csrf_token']); ?>">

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
                <label>Leave Type</label>

                <select name="leave_type" required>
                    <option value="">Select Leave Type</option>
                    <option value="Casual Leave">Casual Leave</option>
                    <option value="Sick Leave">Sick Leave</option>
                    <option value="Earned Leave">Earned Leave</option>
                    <option value="Annual Leave">Annual Leave</option>
                    <option value="Emergency Leave">Emergency Leave</option>
                </select>
            </div>

            <div>
                <label>Start Date</label>
                <input type="date" name="start_date" required>
            </div>

            <div>
                <label>End Date</label>
                <input type="date" name="end_date" required>
            </div>

            <div>
                <label>Reason</label>
                <textarea name="reason"
                          placeholder="Enter reason for leave"
                          required></textarea>
            </div>

            <div style="align-self:end;">
                <button type="submit"
                        name="apply_leave"
                        class="primary-btn">
                    Submit Leave
                </button>
            </div>

        </form>
    </div>

    <!-- Leave Summary -->
    <div class="leave-summary">

        <div class="summary-box">
            <p>Total Requests</p>
            <h2><?php echo (int)$summary['total']; ?></h2>
        </div>

        <div class="summary-box">
            <p>Pending</p>
            <h2><?php echo (int)$summary['pending']; ?></h2>
        </div>

        <div class="summary-box">
            <p>Approved</p>
            <h2><?php echo (int)$summary['approved']; ?></h2>
        </div>

        <div class="summary-box">
            <p>Rejected</p>
            <h2><?php echo (int)$summary['rejected']; ?></h2>
        </div>

    </div>

    <!-- Employee Leave Requests -->
    <div class="leave-card">

        <h2>Employee Leave Requests</h2>

        <div style="overflow-x:auto;">

            <table class="leave-table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Leave Type</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($records->num_rows > 0): ?>

                    <?php while ($record = $records->fetch_assoc()): ?>

                        <tr>

                            <td>#<?php echo (int)$record['id']; ?></td>

                            <td><?php echo e($record['name']); ?></td>

                            <td><?php echo e($record['department']); ?></td>

                            <td><?php echo e($record['leave_type']); ?></td>

                            <td><?php echo e($record['start_date']); ?></td>

                            <td><?php echo e($record['end_date']); ?></td>

                            <td><?php echo e($record['reason']); ?></td>

                            <td>
                                <span class="status <?php echo e($record['status']); ?>">
                                    <?php echo e($record['status']); ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($record['status'] === 'Pending'): ?>

                                    <form method="POST" class="action-form">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?php echo e($_SESSION['csrf_token']); ?>">

                                        <input type="hidden"
                                               name="leave_id"
                                               value="<?php echo (int)$record['id']; ?>">

                                        <button type="submit"
                                                name="status"
                                                value="Approved"
                                                class="approve-btn"
                                                onclick="return confirm('Approve this leave request?')">
                                            Approve
                                        </button>

                                        <button type="submit"
                                                name="status"
                                                value="Rejected"
                                                class="reject-btn"
                                                onclick="return confirm('Reject this leave request?')">
                                            Reject
                                        </button>

                                        <input type="hidden"
                                               name="update_status"
                                               value="1">

                                    </form>

                                <?php else: ?>

                                    Completed

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9">No leave requests found.</td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>
    </div>

</div>

</body>
</html>

