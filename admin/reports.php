<?php
require_once '../includes/auth_guard.php';
require_role(['Admin', 'Approver']);
require_once '../config/db.php';

// 1. Room Utilization Summary Report
$room_report = $conn->query("
    SELECT r.resource_name, l.building_name, r.capacity,
           COUNT(res.reservation_id) AS total_bookings,
           SUM(CASE WHEN res.reservation_status = 'Approved' THEN 1 ELSE 0 END) AS approved_bookings,
           SUM(CASE WHEN res.reservation_status = 'Pending' THEN 1 ELSE 0 END) AS pending_bookings
    FROM resource r
    JOIN location l ON r.location_id = l.location_id
    LEFT JOIN reservation res ON r.resource_id = res.resource_id
    GROUP BY r.resource_id, r.resource_name, l.building_name, r.capacity
    ORDER BY r.resource_id ASC
");

// 2. All Reservation Records (with optional status filter)
$status_filter = $_GET['status'] ?? 'All';
$allowed = ['All', 'Pending', 'Approved', 'Denied', 'Cancelled'];
if (!in_array($status_filter, $allowed, true)) {
    $status_filter = 'All';
}

$all_sql = "
    SELECT res.reference_code, res.purpose, res.attendee_count, res.start_date_time, res.end_date_time, res.reservation_status,
           u.full_name, u.department, r.resource_name
    FROM reservation res
    JOIN users u ON res.user_id = u.user_id
    JOIN resource r ON res.resource_id = r.resource_id
";
if ($status_filter !== 'All') {
    $all_sql .= " WHERE res.reservation_status = ?";
}
$all_sql .= " ORDER BY res.start_date_time DESC";

$stmt = $conn->prepare($all_sql);
if ($status_filter !== 'All') {
    $stmt->bind_param("s", $status_filter);
}
$stmt->execute();
$all_records = $stmt->get_result();
$stmt->close();

// 3. System Audit Log
$audit_logs = $conn->query("
    SELECT al.log_action, al.remarks, al.action_timestamp,
           res.reference_code, r.resource_name, u.full_name AS actor_name, u.role AS actor_role
    FROM audit_log al
    JOIN reservation res ON al.reservation_id = res.reservation_id
    JOIN resource r ON res.resource_id = r.resource_id
    JOIN users u ON al.user_id = u.user_id
    ORDER BY al.action_timestamp DESC
    LIMIT 20
");

function badge_for(string $s): string {
    return match ($s) {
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
    <title>Records &amp; Reports - USTP AVR Admin</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
</head>
<body>

    <?php include '../includes/admin_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>Reservation Records &amp; Reports</h1>
                <p>Room utilization analytics, complete booking history, and system audit trail.</p>
            </div>
            <button onclick="window.print()" class="btn-secondary">&#128424; Print Report</button>
        </div>

        <!-- Room Utilization Summary -->
        <section class="panel">
            <div class="panel-header">
                <h2>AVR Room Utilization Summary</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>AVR Room</th>
                            <th>Building</th>
                            <th>Capacity</th>
                            <th>Total Requests</th>
                            <th>Approved</th>
                            <th>Pending</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($rep = $room_report->fetch_assoc()): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($rep['resource_name']) ?></strong></td>
                                <td><?= htmlspecialchars($rep['building_name']) ?></td>
                                <td><?= (int)$rep['capacity'] ?> seats</td>
                                <td><?= (int)$rep['total_bookings'] ?></td>
                                <td><span class="badge badge-approved"><?= (int)($rep['approved_bookings'] ?? 0) ?></span></td>
                                <td><span class="badge badge-pending"><?= (int)($rep['pending_bookings'] ?? 0) ?></span></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- All Reservation Records -->
        <section class="panel">
            <div class="panel-header">
                <h2>Complete Reservation History</h2>
                <form method="GET" action="reports.php" class="filter-bar">
                    <select name="status" onchange="this.form.submit()">
                        <?php foreach ($allowed as $st): ?>
                            <option value="<?= $st ?>" <?= $status_filter === $st ? 'selected' : '' ?>>Status: <?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Requester</th>
                            <th>AVR Room</th>
                            <th>Date &amp; Time</th>
                            <th>Purpose</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($all_records->num_rows > 0): ?>
                            <?php while ($rec = $all_records->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($rec['reference_code']) ?></strong></td>
                                    <td>
                                        <?= htmlspecialchars($rec['full_name']) ?><br>
                                        <small style="color: #64748b;"><?= htmlspecialchars($rec['department'] ?? '') ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($rec['resource_name']) ?></td>
                                    <td>
                                        <?= date('M d, Y', strtotime($rec['start_date_time'])) ?><br>
                                        <small style="color: #64748b;">
                                            <?= date('g:i A', strtotime($rec['start_date_time'])) ?> &ndash; <?= date('g:i A', strtotime($rec['end_date_time'])) ?>
                                        </small>
                                    </td>
                                    <td><?= htmlspecialchars($rec['purpose']) ?> (<?= (int)$rec['attendee_count'] ?> pax)</td>
                                    <td><span class="badge <?= badge_for($rec['reservation_status']) ?>"><?= htmlspecialchars($rec['reservation_status']) ?></span></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: #64748b; padding: 20px;">No records match this status.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- System Audit Log -->
        <section class="panel">
            <div class="panel-header">
                <h2>System Activity Audit Log</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Reference</th>
                            <th>Room</th>
                            <th>Action</th>
                            <th>Performed By</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($log = $audit_logs->fetch_assoc()): ?>
                            <tr>
                                <td><?= date('M d, Y g:i A', strtotime($log['action_timestamp'])) ?></td>
                                <td><strong><?= htmlspecialchars($log['reference_code']) ?></strong></td>
                                <td><?= htmlspecialchars($log['resource_name']) ?></td>
                                <td><span class="badge <?= badge_for($log['log_action']) ?>"><?= htmlspecialchars($log['log_action']) ?></span></td>
                                <td><?= htmlspecialchars($log['actor_name']) ?> <small style="color: #64748b;">(<?= htmlspecialchars($log['actor_role']) ?>)</small></td>
                                <td><?= htmlspecialchars($log['remarks'] ?? '') ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <footer>
        <span>&copy; 2026 AVR Reservation and Scheduling System</span>
        <span>Administrator Portal</span>
    </footer>
</div>

</body>
</html>