<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// Check whether the logged-in user is an admin
function isAdmin() {
    return isset($_SESSION["role"]) && $_SESSION["role"] === "admin";
}

// Restrict admin-only pages
function requireAdmin() {
    if (!isAdmin()) {
        http_response_code(403);
        exit("Access Denied: Admin privileges required.");
    }
}
