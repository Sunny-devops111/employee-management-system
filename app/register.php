<?php
session_start();
require_once "db.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($username === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid username and email.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        $check = $conn->prepare(
            "SELECT id FROM users WHERE username = ? OR email = ?"
        );
        $check->bind_param("ss", $username, $email);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $error = "Username or email already exists.";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = "user";

            $stmt = $conn->prepare(
                "INSERT INTO users (username, email, password, role)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->bind_param(
                "ssss",
                $username,
                $email,
                $hashed_password,
                $role
            );

            if ($stmt->execute()) {
                $success = "User account created successfully! You can now login.";
            } else {
                $error = "Registration failed. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Registration</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="container">
    <div class="card">
        <h1>Create User Account</h1>

        <?php if ($error): ?>
            <p style="color:red;">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if ($success): ?>
            <p style="color:green;">
                <?php echo htmlspecialchars($success); ?>
            </p>
            <a href="login.php">Go to Login</a>
        <?php else: ?>

        <form method="POST">
            <label>Username</label>
            <input type="text" name="username" required>

            <br><br>

            <label>Email</label>
            <input type="email" name="email" required>

            <br><br>

            <label>Password (minimum 8 characters)</label>
            <input type="password" name="password" minlength="8" required>

            <br><br>

            <label>Confirm Password</label>
            <input type="password" name="confirm_password" minlength="8" required>

            <br><br>

            <button type="submit">Register</button>
        </form>

        <?php endif; ?>
    </div>
</div>

</body>
</html>

