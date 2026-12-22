<?php
require_once '../includes/auth_guard.php';
require_role(['Faculty', 'Staff']);
require_once '../config/db.php';

$user_id = (int)$_SESSION['user_id'];

// 1. Fetch summary counts for this Faculty/Staff member
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) AS total_res,
        SUM(CASE WHEN reservation_status = 'Pending' THEN 1 ELSE 0 END) AS pending_res,
        SUM(CASE WHEN reservation_status = 'Approved' THEN 1 ELSE 0 END) AS approved_res
    FROM reservation
    WHERE user_id = ?
");
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();
$stats_stmt->close();

// 2. Fetch all AVR rooms with building & floor info
$rooms_sql = "
    SELECT r.resource_id, r.resource_name, r.capacity, r.resource_status,
           l.building_name, l.floor_number
    FROM resource r
    JOIN location l ON r.location_id = l.location_id
    ORDER BY r.resource_id ASC
";
$rooms_result = $conn->query($rooms_sql);
$available_rooms_count = 0;
$rooms = [];
while ($row = $rooms_result->fetch_assoc()) {
    if ($row['resource_status'] === 'Available') {
        $available_rooms_count++;
    }
    $rooms[] = $row;
}

// 3. Fetch this user's recent reservations
$recent_stmt = $conn->prepare("
    SELECT res.reference_code, res.purpose, res.start_date_time, res.end_date_time,
           res.reservation_status, r.resource_name
    FROM reservation res
    JOIN resource r ON res.resource_id = r.resource_id
    WHERE res.user_id = ?
    ORDER BY res.start_date_time DESC
    LIMIT 5
");
$recent_stmt->bind_param("i", $user_id);
$recent_stmt->execute();
$recent_reservations = $recent_stmt->get_result();
$recent_stmt->close();

function status_badge_class(string $status): string {
    return match ($status) {
        'Available', 'Approved' => 'badge-available',
        'Pending', 'Reserved'   => 'badge-pending',
        'Under Maintenance', 'Denied' => 'badge-maintenance',
        default => 'badge-cancelled',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Dashboard - USTP AVR Reservation</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
</head>
<body>

    <?php include '../includes/faculty_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></h1>
                <p>Overview of Audio-Visual Room availability and your reservation requests.</p>
            </div>
            <a href="new_reservation.php" class="btn-primary">+ New Reservation</a>
        </div>

        <!-- KPI Summary Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <span>Available AVR Rooms</span>
                <h2><?= $available_rooms_count ?> / <?= count($rooms) ?></h2>
                <small>Ready for scheduling</small>
            </div>
            <div class="kpi-card">
                <span>My Total Requests</span>
                <h2><?= (int)($stats['total_res'] ?? 0) ?></h2>
                <small>All submitted bookings</small>
            </div>
            <div class="kpi-card">
                <span>Pending Approval</span>
                <h2><?= (int)($stats['pending_res'] ?? 0) ?></h2>
                <small>Awaiting admin review</small>
            </div>
            <div class="kpi-card">
                <span>Approved Schedules</span>
                <h2><?= (int)($stats['approved_res'] ?? 0) ?></h2>
                <small>Confirmed AVR bookings</small>
            </div>
        </div>

        <!-- AVR Room Status Overview -->
        <section class="panel">
            <div class="panel-header">
                <h2>Audio-Visual Rooms Overview</h2>
                <a href="schedule.php" class="btn-secondary">View Full Schedule &rarr;</a>
            </div>

            <div class="room-grid">
                <?php foreach ($rooms as $room): ?>
                    <div class="room-card">
                        <div>
                            <div class="room-card-top">
                                <h3><?= htmlspecialchars($room['resource_name']) ?></h3>
                                <span class="badge <?= status_badge_class($room['resource_status']) ?>">
                                    <?= htmlspecialchars($room['resource_status']) ?>
                                </span>
                            </div>
                            <div class="room-meta">
                                <div><strong>Location:</strong> <?= htmlspecialchars($room['building_name']) ?>, Floor <?= (int)$room['floor_number'] ?></div>
                                <div><strong>Capacity:</strong> <?= (int)$room['capacity'] ?> seats</div>
                            </div>
                        </div>

                        <?php if ($room['resource_status'] !== 'Under Maintenance' && $room['resource_status'] !== 'Inactive'): ?>
                            <a href="new_reservation.php?room_id=<?= (int)$room['resource_id'] ?>" class="btn-primary" style="justify-content: center;">
                                Reserve Room
                            </a>
                        <?php else: ?>
                            <button class="btn-secondary" disabled style="opacity: 0.6; cursor: not-allowed; justify-content: center;">
                                Unavailable
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Recent Reservations -->
        <section class="panel">
            <div class="panel-header">
                <h2>My Recent Reservations</h2>
                <a href="my_reservations.php" class="btn-secondary">View All &rarr;</a>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Reference Code</th>
                            <th>AVR Room</th>
                            <th>Date &amp; Time</th>
                            <th>Purpose</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recent_reservations->num_rows > 0): ?>
                            <?php while ($res = $recent_reservations->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($res['reference_code']) ?></strong></td>
                                    <td><?= htmlspecialchars($res['resource_name']) ?></td>
                                    <td>
                                        <?= date('M d, Y', strtotime($res['start_date_time'])) ?><br>
                                        <small style="color: #64748b;">
                                            <?= date('g:i A', strtotime($res['start_date_time'])) ?> &ndash; <?= date('g:i A', strtotime($res['end_date_time'])) ?>
                                        </small>
                                    </td>
                                    <td><?= htmlspecialchars($res['purpose']) ?></td>
                                    <td>
                                        <span class="badge <?= status_badge_class($res['reservation_status']) ?>">
                                            <?= htmlspecialchars($res['reservation_status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: #64748b; padding: 24px;">
                                    You have not submitted any reservations yet. Click <strong>+ New Reservation</strong> to book a room.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <footer>
        <span>&copy; 2026 AVR Reservation and Scheduling System</span>
        <span>ICT Services &middot; Help &amp; Support</span>
    </footer>
</div>

</body>
</html>