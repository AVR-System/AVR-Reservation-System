<?php
require_once '../includes/auth_guard.php';
require_role(['Faculty', 'Staff']);
require_once '../config/db.php';

$selected_room = isset($_GET['room_id']) && $_GET['room_id'] !== '' ? (int)$_GET['room_id'] : 0;
$selected_date = trim($_GET['date'] ?? '');

// Load rooms for the filter dropdown
$rooms_list = $conn->query("SELECT resource_id, resource_name FROM resource ORDER BY resource_id ASC");

// Build query for active reservations (Approved & Pending)
$sql = "
    SELECT res.reference_code, res.purpose, res.start_date_time, res.end_date_time,
           res.reservation_status, r.resource_name, u.full_name, u.department
    FROM reservation res
    JOIN resource r ON res.resource_id = r.resource_id
    JOIN users u ON res.user_id = u.user_id
    WHERE res.reservation_status IN ('Approved', 'Pending')
";

$params = [];
$types = "";

if ($selected_room > 0) {
    $sql .= " AND res.resource_id = ?";
    $params[] = $selected_room;
    $types .= "i";
}

if ($selected_date !== '') {
    $sql .= " AND DATE(res.start_date_time) = ?";
    $params[] = $selected_date;
    $types .= "s";
}

$sql .= " ORDER BY res.start_date_time ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$schedule_rows = $stmt->get_result();
$stmt->close();

// Also load upcoming/active maintenance schedules so faculty see blocked maintenance times
$maint_sql = "
    SELECT m.start_date_time, m.end_date_time, m.description,
           r.resource_name, mt.name_type
    FROM maintenance_schedule m
    JOIN resource r ON m.resource_id = r.resource_id
    JOIN maintenance_type mt ON m.maintenance_type_id = mt.maintenance_type_id
    ORDER BY m.start_date_time ASC
";
$maint_rows = $conn->query($maint_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AVR Scheduling - USTP AVR Reservation</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
</head>
<body>

    <?php include '../includes/faculty_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>AVR Reservation Schedule</h1>
                <p>Check occupied time slots and scheduled maintenance before submitting a booking.</p>
            </div>
            <a href="new_reservation.php<?= $selected_room > 0 ? '?room_id=' . $selected_room : '' ?>" class="btn-primary">
                + Book This Room
            </a>
        </div>

        <!-- Filter Controls -->
        <section class="panel">
            <form method="GET" action="schedule.php" class="filter-bar">
                <div>
                    <label for="room_id" style="font-size: 12px; font-weight: 600; display: block; margin-bottom: 4px;">Filter by AVR Room</label>
                    <select name="room_id" id="room_id">
                        <option value="">All AVR Rooms</option>
                        <?php while ($rm = $rooms_list->fetch_assoc()): ?>
                            <option value="<?= (int)$rm['resource_id'] ?>" <?= $selected_room === (int)$rm['resource_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($rm['resource_name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label for="date" style="font-size: 12px; font-weight: 600; display: block; margin-bottom: 4px;">Filter by Date</label>
                    <input type="date" name="date" id="date" value="<?= htmlspecialchars($selected_date) ?>">
                </div>

                <div style="align-self: flex-end; display: flex; gap: 8px;">
                    <button type="submit" class="btn-primary">Apply Filter</button>
                    <a href="schedule.php" class="btn-secondary">Reset</a>
                </div>
            </form>
        </section>

        <!-- Reserved Time Slots Table -->
        <section class="panel">
            <div class="panel-header">
                <h2>Reserved &amp; Pending Time Slots</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>AVR Room</th>
                            <th>Date</th>
                            <th>Time Slot</th>
                            <th>Reserved By</th>
                            <th>Purpose</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($schedule_rows->num_rows > 0): ?>
                            <?php while ($row = $schedule_rows->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['resource_name']) ?></strong></td>
                                    <td><?= date('M d, Y', strtotime($row['start_date_time'])) ?></td>
                                    <td>
                                        <?= date('g:i A', strtotime($row['start_date_time'])) ?> &ndash;
                                        <?= date('g:i A', strtotime($row['end_date_time'])) ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['full_name']) ?><br>
                                        <small style="color: #64748b;"><?= htmlspecialchars($row['department'] ?? '') ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($row['purpose']) ?></td>
                                    <td>
                                        <span class="badge <?= $row['reservation_status'] === 'Approved' ? 'badge-approved' : 'badge-pending' ?>">
                                            <?= htmlspecialchars($row['reservation_status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: #64748b; padding: 24px;">
                                    No reservations found for the selected filter. The schedule is open!
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Maintenance Schedules -->
        <section class="panel">
            <div class="panel-header">
                <h2>Scheduled AVR Maintenance (Unavailable Slots)</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>AVR Room</th>
                            <th>Maintenance Type</th>
                            <th>Start Date &amp; Time</th>
                            <th>End Date &amp; Time</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($maint_rows->num_rows > 0): ?>
                            <?php while ($m = $maint_rows->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($m['resource_name']) ?></strong></td>
                                    <td><span class="badge badge-maintenance"><?= htmlspecialchars($m['name_type']) ?></span></td>
                                    <td><?= date('M d, Y g:i A', strtotime($m['start_date_time'])) ?></td>
                                    <td><?= date('M d, Y g:i A', strtotime($m['end_date_time'])) ?></td>
                                    <td><?= htmlspecialchars($m['description']) ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: #64748b; padding: 20px;">
                                    No maintenance schedules currently posted.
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