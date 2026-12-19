
<?php
require_once 'auth.php';
requireAdmin();
require_once 'db.php';

// Employee statistics
$employeeStats = $conn->query("
    SELECT
        COUNT(*) AS total_employees,
        COUNT(DISTINCT department) AS total_departments,
        COALESCE(SUM(salary), 0) AS total_salary,
        COALESCE(AVG(salary), 0) AS average_salary
    FROM employees
")->fetch_assoc();

// Department-wise employee report
$departmentResult = $conn->query("
    SELECT department, COUNT(*) AS total
    FROM employees
    GROUP BY department
    ORDER BY total DESC
");

$departments = [];
while ($row = $departmentResult->fetch_assoc()) {
    $departments[] = $row;
}

// Attendance summary
$attendanceResult = $conn->query("
    SELECT status, COUNT(*) AS total
    FROM attendance
    GROUP BY status
");

$attendance = [
    'Present' => 0,
    'Absent' => 0,
    'Late' => 0
];

while ($row = $attendanceResult->fetch_assoc()) {
    $attendance[$row['status']] = (int)$row['total'];
}

// Payroll summary for current month
$currentMonth = date('Y-m');

$payrollStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_records,
        COALESCE(SUM(amount), 0) AS total_amount,
        COALESCE(SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END), 0) AS paid_amount,
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN amount ELSE 0 END), 0) AS pending_amount
    FROM payroll
    WHERE salary_month = ?
");

$payrollStmt->bind_param("s", $currentMonth);
$payrollStmt->execute();
$payroll = $payrollStmt->get_result()->fetch_assoc();
$payrollStmt->close();

// Leave summary
$leave = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Pending') AS pending,
        SUM(status = 'Approved') AS approved,
        SUM(status = 'Rejected') AS rejected
    FROM leave_requests
")->fetch_assoc();

// Recent employees
$recentEmployees = $conn->query("
    SELECT id, name, department, designation, salary, created_at
    FROM employees
    ORDER BY id DESC
    LIMIT 10
");

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Prepare chart data
$departmentLabels = array_column($departments, 'department');
$departmentValues = array_map('intval', array_column($departments, 'total'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Employee Reports & Analytics</title>
<link rel="stylesheet" href="style.css">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
.report-page {
    max-width: 1200px;
    margin: 35px auto;
    padding: 20px;
}
.report-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(210px,1fr));
    gap: 18px;
    margin-bottom: 25px;
}
.report-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 15px rgba(0,0,0,.06);
}
.report-card p {
    color: #64748b;
    margin: 0;
}
.report-card h2 {
    margin: 10px 0 0;
    font-size: 27px;
}
.report-section {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 15px rgba(0,0,0,.06);
}
.chart-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(280px,1fr));
    gap: 25px;
}
.chart-container {
    position: relative;
    height: 300px;
}
.report-table {
    width: 100%;
    border-collapse: collapse;
}
.report-table th,
.report-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}
.report-table th {
    background: #f8fafc;
}
@media print {
    .no-print {
        display: none !important;
    }
    .report-page {
        margin: 0;
        max-width: none;
    }
    .report-section,
    .report-card {
        box-shadow: none;
        border: 1px solid #ddd;
    }
}
</style>
</head>

<body>

<div class="report-page">

    <div class="no-print" style="margin-bottom:25px;">
        <h1>Employee Reports & Analytics</h1>
        <p>View employee, attendance, payroll and leave statistics.</p>

        <a href="index.php">← Back to Dashboard</a>

        <button onclick="window.print()" class="primary-btn"
                style="float:right;">
            Download / Print Report
        </button>
    </div>

    <h2>Employee Overview</h2>

    <div class="report-grid">

        <div class="report-card">
            <p>Total Employees</p>
            <h2><?php echo (int)$employeeStats['total_employees']; ?></h2>
        </div>

        <div class="report-card">
            <p>Total Departments</p>
            <h2><?php echo (int)$employeeStats['total_departments']; ?></h2>
        </div>

        <div class="report-card">
            <p>Total Monthly Salary</p>
            <h2>₹<?php echo number_format((float)$employeeStats['total_salary'], 2); ?></h2>
        </div>

        <div class="report-card">
            <p>Average Salary</p>
            <h2>₹<?php echo number_format((float)$employeeStats['average_salary'], 2); ?></h2>
        </div>

    </div>

    <div class="report-section">
        <h2>Department-wise Employee Report</h2>

        <div class="chart-grid">
            <div class="chart-container">
                <canvas id="departmentChart"></canvas>
            </div>

            <div>
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Employees</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($departments) > 0): ?>
                        <?php foreach ($departments as $department): ?>
                            <tr>
                                <td><?php echo e($department['department'] ?? 'Unassigned'); ?></td>
                                <td><?php echo (int)$department['total']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="2">No department records found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="report-section">
        <h2>Attendance Report</h2>

        <div class="chart-grid">

            <div class="chart-container">
                <canvas id="attendanceChart"></canvas>
            </div>

            <div class="report-grid">
                <div class="report-card">
                    <p>Present</p>
                    <h2><?php echo $attendance['Present']; ?></h2>
                </div>

                <div class="report-card">
                    <p>Absent</p>
                    <h2><?php echo $attendance['Absent']; ?></h2>
                </div>

                <div class="report-card">
                    <p>Late</p>
                    <h2><?php echo $attendance['Late']; ?></h2>
                </div>
            </div>

        </div>
    </div>

    <div class="report-section">
        <h2>Payroll Report — <?php echo e($currentMonth); ?></h2>

        <div class="report-grid">

            <div class="report-card">
                <p>Payroll Records</p>
                <h2><?php echo (int)$payroll['total_records']; ?></h2>
            </div>

            <div class="report-card">
                <p>Total Payroll</p>
                <h2>₹<?php echo number_format((float)$payroll['total_amount'], 2); ?></h2>
            </div>

            <div class="report-card">
                <p>Paid Amount</p>
                <h2>₹<?php echo number_format((float)$payroll['paid_amount'], 2); ?></h2>
            </div>

            <div class="report-card">
                <p>Pending Amount</p>
                <h2>₹<?php echo number_format((float)$payroll['pending_amount'], 2); ?></h2>
            </div>

        </div>
    </div>

    <div class="report-section">
        <h2>Leave Management Report</h2>

        <div class="report-grid">

            <div class="report-card">
                <p>Total Leave Requests</p>
                <h2><?php echo (int)$leave['total']; ?></h2>
            </div>

            <div class="report-card">
                <p>Pending</p>
                <h2><?php echo (int)$leave['pending']; ?></h2>
            </div>

            <div class="report-card">
                <p>Approved</p>
                <h2><?php echo (int)$leave['approved']; ?></h2>
            </div>

            <div class="report-card">
                <p>Rejected</p>
                <h2><?php echo (int)$leave['rejected']; ?></h2>
            </div>

        </div>
    </div>

    <div class="report-section">
        <h2>Recent Employees</h2>

        <div style="overflow-x:auto;">
            <table class="report-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Designation</th>
                        <th>Salary</th>
                        <th>Joined Date</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($recentEmployees->num_rows > 0): ?>

                    <?php while ($employee = $recentEmployees->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo (int)$employee['id']; ?></td>
                            <td><?php echo e($employee['name']); ?></td>
                            <td><?php echo e($employee['department']); ?></td>
                            <td><?php echo e($employee['designation']); ?></td>
                            <td>₹<?php echo number_format((float)$employee['salary'], 2); ?></td>
                            <td><?php echo e($employee['created_at']); ?></td>
                        </tr>
                    <?php endwhile; ?>

                <?php else: ?>
                    <tr><td colspan="6">No employees found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
const departmentLabels = <?php echo json_encode($departmentLabels); ?>;
const departmentValues = <?php echo json_encode($departmentValues); ?>;

new Chart(document.getElementById('departmentChart'), {
    type: 'bar',
    data: {
        labels: departmentLabels,
        datasets: [{
            label: 'Employees',
            data: departmentValues
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                ticks: { precision: 0 }
            }
        }
    }
});

new Chart(document.getElementById('attendanceChart'), {
    type: 'doughnut',
    data: {
        labels: ['Present', 'Absent', 'Late'],
        datasets: [{
            data: [
                <?php echo $attendance['Present']; ?>,
                <?php echo $attendance['Absent']; ?>,
                <?php echo $attendance['Late']; ?>
            ]
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false
    }
});
</script>

</body>
</html>
