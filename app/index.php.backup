<?php
require_once 'db.php';

// Add employee
if (isset($_POST['add_employee'])) {

    $name = $_POST['name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $department = $_POST['department'];
    $designation = $_POST['designation'];
    $salary = $_POST['salary'];

    $stmt = $conn->prepare(
        "INSERT INTO employees
        (name, email, phone, department, designation, salary)
        VALUES (?, ?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "sssssd",
        $name,
        $email,
        $phone,
        $department,
        $designation,
        $salary
    );

    $stmt->execute();
    $stmt->close();

    header("Location: index.php");
    exit;
}

// Delete employee
if (isset($_GET['delete'])) {

    $id = (int) $_GET['delete'];

    $stmt = $conn->prepare(
        "DELETE FROM employees WHERE id = ?"
    );

    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    header("Location: index.php");
    exit;
}

// Update employee
if (isset($_POST['update_employee'])) {

    $id = (int) $_POST['id'];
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
        "ssss sdi",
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
// Search employees
$search = $_GET['search'] ?? '';

$stmt = $conn->prepare(
    "SELECT * FROM employees
     WHERE name LIKE ?
     OR email LIKE ?
     OR department LIKE ?
     ORDER BY id DESC"
);

$searchTerm = "%" . $search . "%";

$stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
$stmt->execute();

$result = $stmt->get_result();
$stmt->close();

// Count employees
$total = $conn->query(
    "SELECT COUNT(*) AS total FROM employees"
)->fetch_assoc()['total'];

?>



<!DOCTYPE html>
<html>
<head>
    <title>Employee Management System</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="container">

    <h1>Employee Management System</h1>
    <p>Manage your employees in one place.</p>

    <div class="dashboard">
        <h2>Total Employees: <?php echo $total; ?></h2>
    </div>

    <h2>Add New Employee</h2>

    <form method="POST">

        <input type="text" name="name"
               placeholder="Employee Name" required>

        <input type="email" name="email"
               placeholder="Email Address" required>

        <input type="text" name="phone"
               placeholder="Phone Number">

        <input type="text" name="department"
               placeholder="Department">

        <input type="text" name="designation"
               placeholder="Designation">

        <input type="number" step="0.01" name="salary"
               placeholder="Salary">

        <button type="submit" name="add_employee">
            Add Employee
        </button>

    </form>

    <h2>Employee Records</h2>
<form method="GET">
    <input
        type="text"
        name="search"
        placeholder="Search by name, email or department"
        value="<?php echo htmlspecialchars($search); ?>"
    >

    <button type="submit">Search</button>

    <a href="index.php">Clear Search</a>
</form>

    <table>
        <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Department</th>
            <th>Designation</th>
            <th>Salary</th>
            <th>Action</th>
        </tr>

        <?php while ($row = $result->fetch_assoc()) { ?>

        <tr>
            <td><?php echo htmlspecialchars($row['id']); ?></td>
            <td><?php echo htmlspecialchars($row['name']); ?></td>
            <td><?php echo htmlspecialchars($row['email']); ?></td>
            <td><?php echo htmlspecialchars($row['phone'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($row['department'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($row['designation'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($row['salary'] ?? ''); ?></td>

<td>
    <a href="edit.php?id=<?php echo (int)$row['id']; ?>">Edit</a>

    |

    <a href="?delete=<?php echo (int)$row['id']; ?>"
       onclick="return confirm('Delete this employee?')">
       Delete
    </a>
</td>
        </tr>

        <?php } ?>

    </table>

</div>

</body>
</html>
