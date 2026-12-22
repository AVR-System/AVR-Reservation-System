<?php
session_start();
require_once 'config/db.php';

$error = "";

// Allowed colleges/departments list
$colleges = [
    "College of Engineering and Architecture",
    "College of Information Technology and Computing",
    "College of Science and Mathematics",
    "College of Science and Technology Education",
    "College of Technology",
    "College of Medicine"
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name  = trim($_POST['full_name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $role       = $_POST['role'] ?? 'Faculty';
    $password   = $_POST['password'] ?? '';
    $confirm    = $_POST['confirm_password'] ?? '';

    // Only allow Faculty or Staff roles during self-registration
    if (!in_array($role, ['Faculty', 'Staff'], true)) {
        $role = 'Faculty';
    }

    if ($full_name === '' || $email === '' || $department === '' || $password === '') {
        $error = "Please fill in all required fields.";
    } elseif (!in_array($department, $colleges, true)) {
        $error = "Please select a valid Department / College from the list.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";
    } else {
        // Check if email already exists
        $check = $conn->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error = "An account with this email already exists.";
        } else {
            // Securely hash the password using PHP's password_hash()
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $phone_val = ($phone === '') ? null : $phone;

            $insert = $conn->prepare("INSERT INTO users (full_name, email, password_hash, phone, department, role, status) VALUES (?, ?, ?, ?, ?, ?, 'Active')");
            $insert->bind_param("ssssss", $full_name, $email, $hashed_password, $phone_val, $department, $role);

            if ($insert->execute()) {
                header("Location: login.php?registered=1");
                exit();
            } else {
                $error = "Registration failed. Please try again.";
            }
            $insert->close();
        }
        $check->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - USTP AVR Reservation System</title>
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
        <div class="auth-card" style="max-width: 490px;">
            <h2>Create an account</h2>
            <p class="subtitle">Register as Faculty or Staff to request AVR reservations.</p>

            <?php if ($error !== ""): ?>
                <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="signup.php">
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" placeholder="e.g., Juan Dela Cruz" value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Institutional Email</label>
                    <input type="email" id="email" name="email" placeholder="e.g., juan.delacruz@ustp.edu.ph" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="role">Role</label>
                        <select id="role" name="role" required>
                            <option value="Faculty" <?= (($_POST['role'] ?? '') === 'Faculty') ? 'selected' : '' ?>>Faculty</option>
                            <option value="Staff" <?= (($_POST['role'] ?? '') === 'Staff') ? 'selected' : '' ?>>Staff</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number (Optional)</label>
                        <input type="text" id="phone" name="phone" placeholder="09171234567" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="department">Department / College</label>
                    <select id="department" name="department" required>
                        <option value="" disabled <?= empty($_POST['department']) ? 'selected' : '' ?>>Select your Department / College</option>
                        <?php foreach ($colleges as $college): ?>
                            <option value="<?= htmlspecialchars($college) ?>" <?= (($_POST['department'] ?? '') === $college) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($college) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Min. 6 characters" required>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required>
                    </div>
                </div>

                <button type="submit" class="btn-primary">Create Account</button>
            </form>

            <div class="auth-footer">
                Already have an account? <a href="login.php">Sign in</a>
            </div>
        </div>
    </main>

</body>
</html>