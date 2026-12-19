<?php
require_once 'auth.php';
requireAdmin();
require_once 'db.php';

if (!isset($_GET['id'])) {
    die("Employee ID missing");
}

$id = (int) $_GET['id'];

$stmt = $conn->prepare("SELECT * FROM employees WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

$employee = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$employee) {
    die("Employee not found");
}

if (isset($_POST['update_employee'])) {

    $name = $_POST['name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $department = $_POST['department'];
    $designation = $_POST['designation'];
    $salary = $_POST['salary'];

    $stmt = $conn->prepare(
        "UPDATE employees
         SET name=?, email=?, phone=?, department=?,
             designation=?, salary=?
         WHERE id=?"
    );

    $stmt->bind_param(
        "sssssdi",
        $name,
        $email,
        $phone,
        $department,
        $designation,
        $salary,
        $id
    );

    $stmt->execute();
    $stmt->close();

    header("Location: index.php");
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Edit Employee</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="container">

    <h1>Edit Employee</h1>

    <form method="POST">

        <input type="text" name="name"
               value="<?php echo htmlspecialchars($employee['name']); ?>"
               required>

        <input type="email" name="email"
               value="<?php echo htmlspecialchars($employee['email']); ?>"
               required>

        <input type="text" name="phone"
               value="<?php echo htmlspecialchars($employee['phone'] ?? ''); ?>">

        <input type="text" name="department"
               value="<?php echo htmlspecialchars($employee['department'] ?? ''); ?>">

        <input type="text" name="designation"
               value="<?php echo htmlspecialchars($employee['designation'] ?? ''); ?>">

        <input type="number" step="0.01" name="salary"
               value="<?php echo htmlspecialchars($employee['salary'] ?? ''); ?>">

        <button type="submit" name="update_employee">
            Update Employee
        </button>

    </form>

    <a href="index.php">Back to Employees</a>

</div>

</body>
</html>
