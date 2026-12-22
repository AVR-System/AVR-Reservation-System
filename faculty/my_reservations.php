<?php
require_once '../includes/auth_guard.php';
require_role(['Faculty', 'Staff']);
require_once '../config/db.php';

$user_id = (int)$_SESSION['user_id'];
$msg = "";

// Handle Cancel Request for Pending reservations owned by this user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_reservation_id'])) {
    $cancel_id = (int)$_POST['cancel_reservation_id'];

    $cancel_stmt = $conn->prepare("
        UPDATE reservation
        SET reservation_status = 'Cancelled'
        WHERE reservation_id = ? AND user_id = ? AND reservation_status = 'Pending'
    ");
    $cancel_stmt->bind_param("ii", $cancel_id, $user_id);
    $cancel_stmt->execute();

    if ($cancel_stmt->affected_rows > 0) {
        $log_stmt = $conn->prepare("
            INSERT INTO audit_log (reservation_id, log_action, remarks, user_id)
            VALUES (?, 'Cancelled', 'Cancelled by requester', ?)
        ");
        $log_stmt->bind_param("ii", $cancel_id, $user_id);
        $log_stmt->execute();
        $log_stmt->close();

        $msg = "Your pending reservation has been cancelled.";
    }
    $cancel_stmt->close();
}

// Status Filter
$status_filter = $_GET['status'] ?? 'All';
$allowed_statuses = ['All', 'Pending', 'Approved', 'Denied', 'Cancelled'];
if (!in_array($status_filter, $allowed_statuses, true)) {
    $status_filter = 'All';
}

$sql = "
    SELECT res.reservation_id, res.reference_code, res.purpose, res.attendee_count,
           res.remarks, res.start_date_time, res.end_date_time, res.reservation_status,
           r.resource_name, l.building_name, l.floor_number
    FROM reservation res
    JOIN resource r ON res.resource_id = r.resource_id
    JOIN location l ON r.location_id = l.location_id
    WHERE res.user_id = ?
";
if ($status_filter !== 'All') {
    $sql .= " AND res.reservation_status = ?";
}
$sql .= " ORDER BY res.start_date_time DESC";

$stmt = $conn->prepare($sql);
if ($status_filter !== 'All') {
    $stmt->bind_param("is", $user_id, $status_filter);
} else {
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$my_reservations = $stmt->get_result();
$stmt->close();

// Fetch Notifications / Activity Updates from audit_log for this user's reservations
$notif_query = $conn->prepare("
    SELECT al.log_action, al.remarks, al.action_timestamp,
           res.reference_code, res.purpose, r.resource_name,
           actor.full_name AS action_by
    FROM audit_log al
    JOIN reservation res ON al.reservation_id = res.reservation_id
    JOIN resource r ON res.resource_id = r.resource_id
    JOIN users actor ON al.user_id = actor.user_id
    WHERE res.user_id = ?
    ORDER BY al.action_timestamp DESC
    LIMIT 10
");
$notif_query->bind_param("i", $user_id);
$notif_query->execute();
$notifications = $notif_query->get_result();
$notif_query->close();

function res_badge(string $status): string {
    return match ($status) {
        'Approved' => 'badge-available',
        'Pending'  => 'badge-pending',
        'Denied'   => 'badge-maintenance',
        default    => 'badge-cancelled',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reservations - USTP AVR Reservation</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
    <style>
        .tab-bar {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .tab-btn {
            padding: 7px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            color: #475569;
            background-color: #f1f5f9;
            border: 1px solid #e2e8f0;
        }
        .tab-btn.active {
            background-color: #1d4ed8;
            color: #ffffff;
            border-color: #1d4ed8;
        }
        .notif-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .notif-item {
            padding: 14px 16px;
            border-radius: 10px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
        }
        .btn-cancel-sm {
            padding: 6px 12px;
            background-color: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-cancel-sm:hover {
            background-color: #fecaca;
        }
    </style>
</head>
<body>

    <?php include '../includes/faculty_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>My Reservations &amp; Notifications</h1>
                <p>Track your submitted requests, approval statuses, and administrator remarks.</p>
            </div>
            <a href="new_reservation.php" class="btn-primary">+ New Reservation</a>
        </div>

        <?php if ($msg !== ""): ?>
            <div style="background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px;">
                <?= htmlspecialchars($msg) ?>
            </div>
        <?php endif; ?>

        <!-- Submitted Reservations Table -->
        <section class="panel">
            <div class="panel-header">
                <h2>Submitted Reservations</h2>
                <div class="tab-bar">
                    <?php foreach ($allowed_statuses as $st): ?>
                        <a href="my_reservations.php?status=<?= $st ?>" class="tab-btn <?= $status_filter === $st ? 'active' : '' ?>">
                            <?= $st ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>AVR Room</th>
                            <th>Schedule</th>
                            <th>Purpose &amp; Attendees</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($my_reservations->num_rows > 0): ?>
                            <?php while ($row = $my_reservations->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['reference_code']) ?></strong></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['resource_name']) ?></strong><br>
                                        <small style="color: #64748b;"><?= htmlspecialchars($row['building_name']) ?>, Flr <?= (int)$row['floor_number'] ?></small>
                                    </td>
                                    <td>
                                        <?= date('M d, Y', strtotime($row['start_date_time'])) ?><br>
                                        <small style="color: #64748b;">
                                            <?= date('g:i A', strtotime($row['start_date_time'])) ?> &ndash; <?= date('g:i A', strtotime($row['end_date_time'])) ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['purpose']) ?><br>
                                        <small style="color: #64748b;"><?= (int)$row['attendee_count'] ?> attendees<?= $row['remarks'] ? ' &middot; ' . htmlspecialchars($row['remarks']) : '' ?></small>
                                    </td>
                                    <td>
                                        <span class="badge <?= res_badge($row['reservation_status']) ?>">
                                            <?= htmlspecialchars($row['reservation_status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($row['reservation_status'] === 'Pending'): ?>
                                            <form method="POST" action="my_reservations.php" onsubmit="return confirm('Cancel this pending reservation?');">
                                                <input type="hidden" name="cancel_reservation_id" value="<?= (int)$row['reservation_id'] ?>">
                                                <button type="submit" class="btn-cancel-sm">Cancel Request</button>
                                            </form>
                                        <?php else: ?>
                                            <span style="font-size: 12px; color: #94a3b8;">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: #64748b; padding: 24px;">
                                    No reservations found under <strong><?= htmlspecialchars($status_filter) ?></strong>.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Reservation Status Notifications -->
        <section class="panel">
            <div class="panel-header">
                <h2>Status Updates &amp; Notifications</h2>
            </div>

            <div class="notif-list">
                <?php if ($notifications->num_rows > 0): ?>
                    <?php while ($n = $notifications->fetch_assoc()): ?>
                        <div class="notif-item">
                            <div>
                                <div style="margin-bottom: 4px;">
                                    <span class="badge <?= res_badge($n['log_action']) ?>" style="margin-right: 6px;">
                                        <?= htmlspecialchars($n['log_action']) ?>
                                    </span>
                                    <strong><?= htmlspecialchars($n['reference_code']) ?></strong> &mdash; <?= htmlspecialchars($n['resource_name']) ?> (<?= htmlspecialchars($n['purpose']) ?>)
                                </div>
                                <div style="font-size: 13px; color: #475569;">
                                    <?= htmlspecialchars($n['remarks'] ?? 'Status updated.') ?>
                                    <span style="color: #64748b;">(by <?= htmlspecialchars($n['action_by']) ?>)</span>
                                </div>
                            </div>
                            <small style="color: #64748b; white-space: nowrap;">
                                <?= date('M d, Y g:i A', strtotime($n['action_timestamp'])) ?>
                            </small>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p style="color: #64748b; font-size: 14px;">No status notifications yet.</p>
                <?php endif; ?>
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