<?php
session_start();
require_once "db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    // Get user details from database
    $stmt = $conn->prepare(
        "SELECT id, username, password, role, employee_id
         FROM users
         WHERE username = ?"
    );

    $stmt->bind_param("s", $username);
    $stmt->execute();

    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    // Verify login credentials
    if ($user && password_verify($password, $user["password"])) {

        // Regenerate session ID for security
        session_regenerate_id(true);

        // Store user information in session
        $_SESSION["user_id"] = $user["id"];
        $_SESSION["username"] = $user["username"];
        $_SESSION["role"] = $user["role"];
        $_SESSION["employee_id"] = $user["employee_id"];

        // Redirect based on user role
        if ($user["role"] === "admin") {

            header("Location: index.php");

        } else {

            if (empty($user["employee_id"])) {
                exit("Your account is not linked to an employee record. Please contact the administrator.");
            }

            header("Location: employee_portal.php");
        }

        exit;

    } else {
        $error = "Invalid username or password!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Employee Management System Login</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

<div class="container">

    <div class="card">

        <h1>Login</h1>

        <?php if ($error): ?>
            <p style="color:red;">
                <?= htmlspecialchars($error) ?>
            </p>
        <?php endif; ?>

        <form method="POST">

            <label>Username</label>
            <input
                type="text"
                name="username"
                required
            >

            <br><br>

            <label>Password</label>
            <input
                type="password"
                name="password"
                required
            >

            <br><br>

            <button type="submit">Login</button>

        </form>

    </div>

</div>

</body>
</html>

