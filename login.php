<?php
session_start();
require_once 'config/db.php';

// If already logged in, redirect straight to the right dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if (in_array($_SESSION['role'], ['Admin', 'Approver'], true)) {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: faculty/dashboard.php");
    }
    exit();
}

$error = "";
$success = "";

if (isset($_GET['registered']) && $_GET['registered'] === '1') {
    $success = "Account created successfully! Please sign in with your email and password.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['faculty_login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = "Please enter both your email address and password.";
    } else {
        // Prepared statement to prevent SQL injection
        $stmt = $conn->prepare("SELECT user_id, full_name, email, password_hash, department, role, status FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($user = $result->fetch_assoc()) {
            if ($user['status'] !== 'Active') {
                $error = "Your account is currently inactive. Please contact the administrator.";
            } elseif (!in_array($user['role'], ['Faculty', 'Staff'], true)) {
                $error = "Please use the Administrator Portal button below for admin access.";
            } elseif (password_verify($password, $user['password_hash'])) {
                // Prevent session fixation attacks
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int)$user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['department'] = $user['department'];
                $_SESSION['role'] = $user['role'];

                header("Location: faculty/dashboard.php");
                exit();
            } else {
                $error = "Incorrect email or password.";
            }
        } else {
            $error = "No account found with that email address.";
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - USTP AVR Reservation System</title>
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

    <header class="top-brand">
        <div class="brand-icon">AVR</div>
        <div class="brand-text">
            <h1>USTP AVR Reservation</h1>
            <span>Audio-Visual Room Scheduling System</span>
        </div>
    </header>

    <main class="auth-wrapper">
        <div class="auth-card">
            <h2>Welcome back</h2>
            <p class="subtitle">Sign in to reserve Audio-Visual Rooms and manage schedules.</p>

            <?php if ($error !== ""): ?>
                <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if ($success !== ""): ?>
                <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <!-- Faculty & Staff Login Form -->
            <form method="POST" action="login.php">
                <div class="form-group">
                    <label for="email">Institutional Email</label>
                    <input type="email" id="email" name="email" placeholder="e.g., maria.santos@ustp.edu.ph" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                </div>

                <button type="submit" name="faculty_login" class="btn-primary">Sign In as Faculty / Staff</button>
            </form>

            <div class="divider"><span>OR</span></div>

            <!-- Protected Server-Side Admin Entry (Zero credentials in frontend) -->
            <form method="POST" action="admin_access.php">
                <button type="submit" name="enter_admin" class="btn-admin">
                    <span>&#128274;</span> Enter Administrator Portal
                </button>
            </form>

            <div class="auth-footer">
                Don't have a Faculty/Staff account? <a href="signup.php">Create an account</a>
            </div>
        </div>
    </main>

</body>
</html>