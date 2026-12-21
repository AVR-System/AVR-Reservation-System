<?php
session_start();
require_once 'config/db.php';
require_once 'config/admin_config.php';

// Only allow POST requests from the login portal when admin access is enabled
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['enter_admin']) || !defined('ADMIN_PORTAL_ENABLED') || ADMIN_PORTAL_ENABLED !== true) {
    header("Location: login.php");
    exit();
}

// Fetch the active Administrator account directly from your existing 'users' table
$stmt = $conn->prepare("SELECT user_id, full_name, email, department, role FROM users WHERE role = 'Admin' AND status = 'Active' ORDER BY user_id ASC LIMIT 1");
$stmt->execute();
$result = $stmt->get_result();

if ($admin = $result->fetch_assoc()) {
    // Regenerate session ID for security
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$admin['user_id'];
    $_SESSION['full_name'] = $admin['full_name'];
    $_SESSION['email'] = $admin['email'];
    $_SESSION['department'] = $admin['department'];
    $_SESSION['role'] = $admin['role'];
    $_SESSION['admin_auth_token'] = hash('sha256', ADMIN_SERVER_SECRET . session_id());

    header("Location: admin/dashboard.php");
    exit();
} else {
    die("No active Administrator account found in the 'users' table.");
}
?>