<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Check if the user is logged in at all
function require_login(string $redirect_to = '../login.php'): void {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header("Location: " . $redirect_to);
        exit();
    }
}

// 2. Check if the logged-in user has one of the allowed roles
function require_role(array $allowed_roles, string $login_path = '../login.php'): void {
    require_login($login_path);

    if (!in_array($_SESSION['role'], $allowed_roles, true)) {
        // Redirect unauthorized users back to their own proper dashboard
        if (in_array($_SESSION['role'], ['Admin', 'Approver'], true)) {
            header("Location: /avr_system/admin/dashboard.php");
        } else {
            header("Location: /avr_system/faculty/dashboard.php");
        }
        exit();
    }
}
?>