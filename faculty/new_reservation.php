<?php
require_once '../includes/auth_guard.php';
require_role(['Faculty', 'Staff']);
require_once '../config/db.php';

$user_id = (int)$_SESSION['user_id'];
$preselected_room = isset($_GET['room_id']) ? (int)$_GET['room_id'] : 0;

$error = "";
$success = "";

// Fetch all rooms for the dropdown (showing capacity and building)
$rooms_query = $conn->query("
    SELECT r.resource_id, r.resource_name, r.capacity, r.resource_status,
           l.building_name, l.floor_number
    FROM resource r
    JOIN location l ON r.location_id = l.location_id
    ORDER BY r.resource_id ASC
");
$rooms = [];
while ($rm = $rooms_query->fetch_assoc()) {
    $rooms[] = $rm;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $resource_id    = (int)($_POST['resource_id'] ?? 0);
    $res_date       = trim($_POST['res_date'] ?? '');
    $start_time     = trim($_POST['start_time'] ?? '');
    $end_time       = trim($_POST['end_time'] ?? '');
    $purpose        = trim($_POST['purpose'] ?? '');
    $attendee_count = (int)($_POST['attendee_count'] ?? 0);
    $remarks        = trim($_POST['remarks'] ?? '');

    if ($resource_id <= 0 || $res_date === '' || $start_time === '' || $end_time === '' || $purpose === '' || $attendee_count <= 0) {
        $error = "Please fill in all required reservation fields.";
    } else {
        $start_dt = $res_date . ' ' . $start_time . ':00';
        $end_dt   = $res_date . ' ' . $end_time . ':00';

        if (strtotime($end_dt) <= strtotime($start_dt)) {
            $error = "End time must be later than the start time.";
        } else {
            // 1. Check room status and capacity
            $room_stmt = $conn->prepare("SELECT resource_name, capacity, resource_status FROM resource WHERE resource_id = ? LIMIT 1");
            $room_stmt->bind_param("i", $resource_id);
            $room_stmt->execute();
            $room_info = $room_stmt->get_result()->fetch_assoc();
            $room_stmt->close();

            if (!$room_info) {
                $error = "Selected AVR room does not exist.";
            } elseif (in_array($room_info['resource_status'], ['Under Maintenance', 'Inactive'], true)) {
                $error = $room_info['resource_name'] . " is currently " . $room_info['resource_status'] . " and cannot be reserved.";
            } elseif ($attendee_count > (int)$room_info['capacity']) {
                $error = "Attendee count (" . $attendee_count . ") exceeds " . $room_info['resource_name'] . "'s maximum capacity of " . $room_info['capacity'] . " seats.";
            } else {
                // 2. Check for conflicting APPROVED reservations for the same AVR room
                $conflict_stmt = $conn->prepare("
                    SELECT reference_code, start_date_time, end_date_time
                    FROM reservation
                    WHERE resource_id = ?
                      AND reservation_status = 'Approved'
                      AND start_date_time < ?
                      AND end_date_time > ?
                    LIMIT 1
                ");
                $conflict_stmt->bind_param("iss", $resource_id, $end_dt, $start_dt);
                $conflict_stmt->execute();
                $conflict = $conflict_stmt->get_result()->fetch_assoc();
                $conflict_stmt->close();

                // 3. Check for conflicting maintenance schedules for the same AVR room
                $maint_stmt = $conn->prepare("
                    SELECT description, start_date_time, end_date_time
                    FROM maintenance_schedule
                    WHERE resource_id = ?
                      AND start_date_time < ?
                      AND end_date_time > ?
                    LIMIT 1
                ");
                $maint_stmt->bind_param("iss", $resource_id, $end_dt, $start_dt);
                $maint_stmt->execute();
                $maint_conflict = $maint_stmt->get_result()->fetch_assoc();
                $maint_stmt->close();

                if ($conflict) {
                    $c_start = date('g:i A', strtotime($conflict['start_date_time']));
                    $c_end   = date('g:i A', strtotime($conflict['end_date_time']));
                    $error = "Schedule Conflict: " . $room_info['resource_name'] . " already has an Approved reservation (" . $conflict['reference_code'] . ") from " . $c_start . " to " . $c_end . " on that date.";
                } elseif ($maint_conflict) {
                    $m_start = date('M d, g:i A', strtotime($maint_conflict['start_date_time']));
                    $m_end   = date('M d, g:i A', strtotime($maint_conflict['end_date_time']));
                    $error = "Maintenance Conflict: " . $room_info['resource_name'] . " is scheduled for maintenance (" . $maint_conflict['description'] . ") from " . $m_start . " to " . $m_end . ".";
                } else {
                    // 4. Generate a unique reference code (e.g., AVR-2026-5831)
                    $ref_code = "AVR-" . date('Y') . "-" . random_int(1000, 9999);
                    $remarks_val = ($remarks === '') ? null : $remarks;

                    // Insert into 'reservation' table
                    $ins_stmt = $conn->prepare("
                        INSERT INTO reservation (reference_code, user_id, resource_id, purpose, attendee_count, remarks, start_date_time, end_date_time, reservation_status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
                    ");
                    $ins_stmt->bind_param("siisisss", $ref_code, $user_id, $resource_id, $purpose, $attendee_count, $remarks_val, $start_dt, $end_dt);

                    if ($ins_stmt->execute()) {
                        $new_reservation_id = $conn->insert_id;

                        // Record submission in 'audit_log'
                        $log_remark = "Reservation request submitted for " . $room_info['resource_name'];
                        $log_stmt = $conn->prepare("INSERT INTO audit_log (reservation_id, log_action, remarks, user_id) VALUES (?, 'Submitted', ?, ?)");
                        $log_stmt->bind_param("isi", $new_reservation_id, $log_remark, $user_id);
                        $log_stmt->execute();
                        $log_stmt->close();

                        $success = "Reservation submitted! Your Reference Code is " . $ref_code . ". Status is currently Pending admin approval.";
                    } else {
                        $error = "Failed to save reservation. Please try again.";
                    }
                    $ins_stmt->close();
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Reservation - USTP AVR Reservation</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
    <style>
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }
        .form-group {
            margin-bottom: 16px;
        }
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #334155;
            margin-bottom: 6px;
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            color: #0f172a;
            background-color: #f8fafc;
        }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #2563eb;
            background-color: #ffffff;
        }
        .alert-box {
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.5;
        }
        .alert-error {
            background-color: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        .alert-success {
            background-color: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }
    </style>
</head>
<body>

    <?php include '../includes/faculty_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>New AVR Reservation</h1>
                <p>Fill out the details below to request an Audio-Visual Room.</p>
            </div>
            <a href="schedule.php" class="btn-secondary">Check Room Schedule</a>
        </div>

        <section class="panel" style="max-width: 780px;">
            <?php if ($error !== ""): ?>
                <div class="alert-box alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if ($success !== ""): ?>
                <div class="alert-box alert-success">
                    <?= htmlspecialchars($success) ?><br>
                    <a href="my_reservations.php" style="color: #15803d; font-weight: 700; text-decoration: underline;">View My Reservations &rarr;</a>
                </div>
            <?php endif; ?>

            <form method="POST" action="new_reservation.php">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="resource_id">Select Audio-Visual Room *</label>
                        <select name="resource_id" id="resource_id" required>
                            <option value="">-- Choose an AVR Room --</option>
                            <?php foreach ($rooms as $rm): ?>
                                <?php $disabled = in_array($rm['resource_status'], ['Under Maintenance', 'Inactive'], true); ?>
                                <option value="<?= (int)$rm['resource_id'] ?>"
                                    <?= ($preselected_room === (int)$rm['resource_id']) ? 'selected' : '' ?>
                                    <?= $disabled ? 'disabled' : '' ?>>
                                    <?= htmlspecialchars($rm['resource_name']) ?>
                                    (<?= htmlspecialchars($rm['building_name']) ?>, Flr <?= (int)$rm['floor_number'] ?> &middot; Max <?= (int)$rm['capacity'] ?>)
                                    <?= $disabled ? ' - ' . strtoupper($rm['resource_status']) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="attendee_count">Expected Number of Attendees *</label>
                        <input type="number" id="attendee_count" name="attendee_count" min="1" max="500" placeholder="e.g., 50" required>
                    </div>
                </div>

                <div class="form-grid" style="grid-template-columns: 1.2fr 1fr 1fr;">
                    <div class="form-group">
                        <label for="res_date">Reservation Date *</label>
                        <input type="date" id="res_date" name="res_date" required>
                    </div>

                    <div class="form-group">
                        <label for="start_time">Start Time *</label>
                        <input type="time" id="start_time" name="start_time" required>
                    </div>

                    <div class="form-group">
                        <label for="end_time">End Time *</label>
                        <input type="time" id="end_time" name="end_time" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="purpose">Event / Activity Purpose *</label>
                    <input type="text" id="purpose" name="purpose" maxlength="150" placeholder="e.g., Departmental Research Presentation" required>
                </div>

                <div class="form-group">
                    <label for="remarks">Equipment Needs / Remarks (Optional)</label>
                    <textarea id="remarks" name="remarks" rows="3" maxlength="255" placeholder="e.g., Need 2 wireless microphones, HDMI adapter, and podium"></textarea>
                </div>

                <div style="display: flex; gap: 12px; margin-top: 8px;">
                    <button type="submit" class="btn-primary">Submit Reservation Request</button>
                    <a href="dashboard.php" class="btn-secondary">Cancel</a>
                </div>
            </form>
        </section>
    </main>

    <footer>
        <span>&copy; 2026 AVR Reservation and Scheduling System</span>
        <span>ICT Services &middot; Help &amp; Support</span>
    </footer>
</div>

</body>
</html>