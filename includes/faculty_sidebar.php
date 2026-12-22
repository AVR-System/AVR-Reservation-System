<?php
// Requires $conn and $_SESSION to already be initialized
$current_page = basename($_SERVER['PHP_SELF']);
$user_id = (int)$_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Faculty User';
$role = $_SESSION['role'] ?? 'Faculty';
$department = $_SESSION['department'] ?? 'USTP';

// Build user initials (e.g., "Maria Santos" -> "MS")
$parts = explode(' ', trim($full_name));
$initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));

// Count recent status updates (Approved / Denied) for this user's reservations
$notif_stmt = $conn->prepare("
    SELECT COUNT(*) AS update_count
    FROM audit_log al
    JOIN reservation r ON al.reservation_id = r.reservation_id
    WHERE r.user_id = ? AND al.log_action IN ('Approved', 'Denied')
");
$notif_stmt->bind_param("i", $user_id);
$notif_stmt->execute();
$notif_count = (int)$notif_stmt->get_result()->fetch_assoc()['update_count'];
$notif_stmt->close();
?>

<aside class="sidebar">
    <div class="side-logo">
        <div class="side-logo-badge">AVR</div>
        <div class="side-logo-text">
            <strong>USTP AVR</strong>
            <span>Reservation &amp; Scheduling</span>
        </div>
    </div>

    <nav class="side-nav">
        <a href="dashboard.php" class="<?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
            <span>Dashboard</span>
        </a>
        <a href="schedule.php" class="<?= $current_page === 'schedule.php' ? 'active' : '' ?>">
            <span>AVR Scheduling</span>
        </a>
        <a href="new_reservation.php" class="<?= $current_page === 'new_reservation.php' ? 'active' : '' ?>">
            <span>New Reservation</span>
        </a>
        <a href="my_reservations.php" class="<?= $current_page === 'my_reservations.php' ? 'active' : '' ?>">
            <span>My Reservations</span>
            <?php if ($notif_count > 0): ?>
                <span class="nav-badge"><?= $notif_count ?></span>
            <?php endif; ?>
        </a>
    </nav>

    <div class="side-footer">
        <div class="user-mini">
            <div class="avatar"><?= htmlspecialchars($initials) ?></div>
            <div>
                <strong><?= htmlspecialchars($full_name) ?></strong>
                <span><?= htmlspecialchars($role) ?></span>
            </div>
        </div>
        <a href="../logout.php" class="logout-btn">Log out</a>
    </div>
</aside>

<div class="main-area">
    <header class="topbar">
        <div class="topbar-title">
            <span>Campus Facilities Services</span>
            <strong>AVR Reservation and Scheduling System</strong>
        </div>
        <div class="topbar-right">
            <a href="my_reservations.php" class="notif-link">
                Notifications
                <?php if ($notif_count > 0): ?>
                    <span class="notif-dot"><?= $notif_count ?></span>
                <?php endif; ?>
            </a>
            <div style="font-size: 13px; color: #475569;">
                <strong><?= htmlspecialchars($full_name) ?></strong> &middot; <?= htmlspecialchars($department) ?>
            </div>
        </div>
    </header>