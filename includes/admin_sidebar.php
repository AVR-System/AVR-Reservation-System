<?php
// Requires $conn and $_SESSION to already be initialized
$current_page = basename($_SERVER['PHP_SELF']);
$admin_name = $_SESSION['full_name'] ?? 'Administrator';
$admin_role = $_SESSION['role'] ?? 'Admin';

// Count pending reservations for the sidebar badge
$pending_q = $conn->query("SELECT COUNT(*) AS cnt FROM reservation WHERE reservation_status = 'Pending'");
$pending_badge_count = (int)$pending_q->fetch_assoc()['cnt'];
?>

<aside class="sidebar">
    <div class="side-logo">
        <div class="side-logo-badge" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: #0f172a;">ADM</div>
        <div class="side-logo-text">
            <strong>USTP AVR Admin</strong>
            <span>Management Console</span>
        </div>
    </div>

    <nav class="side-nav">
        <a href="dashboard.php" class="<?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
            <span>Approvals &amp; Dashboard</span>
            <?php if ($pending_badge_count > 0): ?>
                <span class="nav-badge"><?= $pending_badge_count ?></span>
            <?php endif; ?>
        </a>
        <a href="rooms.php" class="<?= $current_page === 'rooms.php' ? 'active' : '' ?>">
            <span>Manage AVR Rooms</span>
        </a>
        <a href="maintenance.php" class="<?= $current_page === 'maintenance.php' ? 'active' : '' ?>">
            <span>Maintenance Schedules</span>
        </a>
        <a href="reports.php" class="<?= $current_page === 'reports.php' ? 'active' : '' ?>">
            <span>Records &amp; Reports</span>
        </a>
    </nav>

    <div class="side-footer">
        <div class="user-mini">
            <div class="avatar" style="background-color: #f59e0b; color: #0f172a;">AD</div>
            <div>
                <strong><?= htmlspecialchars($admin_name) ?></strong>
                <span><?= htmlspecialchars($admin_role) ?></span>
            </div>
        </div>
        <a href="../logout.php" class="logout-btn">Log out</a>
    </div>
</aside>

<div class="main-area">
    <header class="topbar">
        <div class="topbar-title">
            <span>Administrator Control Panel</span>
            <strong>AVR Reservation and Scheduling System</strong>
        </div>
        <div class="topbar-right">
            <span style="background: #fef3c7; color: #92400e; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 700;">
                <?= htmlspecialchars($admin_role) ?> Mode
            </span>
            <div style="font-size: 13px; color: #475569;">
                Signed in as <strong><?= htmlspecialchars($admin_name) ?></strong>
            </div>
        </div>
    </header>