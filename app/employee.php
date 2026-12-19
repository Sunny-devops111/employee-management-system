
<?php
require_once "auth.php";
requireAdmin();
require_once "db.php";

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("Invalid employee ID");
}

$id = (int) $_GET['id'];

$stmt = $conn->prepare("SELECT * FROM employees WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

$result = $stmt->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    die("Employee not found");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Profile</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="container">
    <h1>Employee Profile</h1>

    <div class="card">
        <h2><?php echo htmlspecialchars($employee['name']); ?></h2>

        <p><strong>Employee ID:</strong>
            <?php echo $employee['id']; ?></p>

        <p><strong>Email:</strong>
            <?php echo htmlspecialchars($employee['email']); ?></p>

        <p><strong>Phone:</strong>
            <?php echo htmlspecialchars($employee['phone'] ?? 'N/A'); ?></p>

        <p><strong>Department:</strong>
            <?php echo htmlspecialchars($employee['department'] ?? 'N/A'); ?></p>

        <p><strong>Designation:</strong>
            <?php echo htmlspecialchars($employee['designation'] ?? 'N/A'); ?></p>

        <p><strong>Salary:</strong>
            <?php echo htmlspecialchars($employee['salary'] ?? 'N/A'); ?></p>

        <p><strong>Joined:</strong>
            <?php echo htmlspecialchars($employee['created_at'] ?? 'N/A'); ?></p>
    </div>

    <a href="index.php">Back to Dashboard</a>
</div>

</body>
</html>
