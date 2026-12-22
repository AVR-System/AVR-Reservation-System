<?php
require_once '../includes/auth_guard.php';
require_role(['Admin', 'Approver']);
require_once '../config/db.php';

$msg = "";
$error = "";

// Add Maintenance Schedule
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_maintenance'])) {
    $resource_id         = (int)($_POST['resource_id'] ?? 0);
    $maintenance_type_id = (int)($_POST['maintenance_type_id'] ?? 0);
    $start_dt            = str_replace('T', ' ', trim($_POST['start_date_time'] ?? '')) . ':00';
    $end_dt              = str_replace('T', ' ', trim($_POST['end_date_time'] ?? '')) . ':00';
    $description         = trim($_POST['description'] ?? '');

    if ($resource_id <= 0 || $maintenance_type_id <= 0 || strlen($start_dt) < 16 || strlen($end_dt) < 16 || $description === '') {
        $error = "Please complete all maintenance schedule fields.";
    } elseif (strtotime($end_dt) <= strtotime($start_dt)) {
        $error = "End date & time must be later than start date & time.";
    } else {
        $ins = $conn->prepare("
            INSERT INTO maintenance_schedule (resource_id, maintenance_type_id, start_date_time, end_date_time, description)
            VALUES (?, ?, ?, ?, ?)
        ");
        $ins->bind_param("iisss", $resource_id, $maintenance_type_id, $start_dt, $end_dt, $description);
        $ins->execute();
        $ins->close();
        $msg = "Maintenance schedule added! Faculty will be blocked from booking this room during that window.";
    }
}

// Delete Maintenance Schedule
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_maintenance_id'])) {
    $del_id = (int)$_POST['delete_maintenance_id'];
    $del = $conn->prepare("DELETE FROM maintenance_schedule WHERE maintenance_id = ?");
    $del->bind_param("i", $del_id);
    $del->execute();
    $del->close();
    $msg = "Maintenance schedule removed.";
}

$rooms = $conn->query("SELECT resource_id, resource_name FROM resource ORDER BY resource_id ASC");
$types = $conn->query("SELECT maintenance_type_id, name_type, description FROM maintenance_type ORDER BY name_type ASC");

$schedules = $conn->query("
    SELECT m.maintenance_id, m.start_date_time, m.end_date_time, m.description,
           r.resource_name, mt.name_type
    FROM maintenance_schedule m
    JOIN resource r ON m.resource_id = r.resource_id
    JOIN maintenance_type mt ON m.maintenance_type_id = mt.maintenance_type_id
    ORDER BY m.start_date_time DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance Schedules - USTP AVR Admin</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
</head>
<body>

    <?php include '../includes/admin_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>Maintenance Schedules</h1>
                <p>Schedule room inspections, cleaning, and equipment servicing.</p>
            </div>
        </div>

        <?php if ($msg !== ""): ?>
            <div style="background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 14px;">
                <?= htmlspecialchars($msg) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div style="background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 14px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Schedule New Maintenance Form -->
        <section class="panel" style="max-width: 780px;">
            <div class="panel-header">
                <h2>Schedule New Maintenance</h2>
            </div>

            <form method="POST" action="maintenance.php" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">AVR Room *</label>
                    <select name="resource_id" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                        <?php while ($rm = $rooms->fetch_assoc()): ?>
                            <option value="<?= (int)$rm['resource_id'] ?>"><?= htmlspecialchars($rm['resource_name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">Maintenance Type *</label>
                    <select name="maintenance_type_id" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                        <?php while ($tp = $types->fetch_assoc()): ?>
                            <option value="<?= (int)$tp['maintenance_type_id'] ?>"><?= htmlspecialchars($tp['name_type']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">Start Date &amp; Time *</label>
                    <input type="datetime-local" name="start_date_time" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                </div>

                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">End Date &amp; Time *</label>
                    <input type="datetime-local" name="end_date_time" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                </div>

                <div style="grid-column: span 2;">
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">Work Description *</label>
                    <input type="text" name="description" maxlength="100" placeholder="e.g., Projector bulb replacement and audio calibration" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                </div>

                <div style="grid-column: span 2;">
                    <button type="submit" name="add_maintenance" class="btn-primary">+ Save Maintenance Schedule</button>
                </div>
            </form>
        </section>

        <!-- Existing Maintenance List -->
        <section class="panel">
            <div class="panel-header">
                <h2>Scheduled Maintenance Records</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>AVR Room</th>
                            <th>Type</th>
                            <th>Start</th>
                            <th>End</th>
                            <th>Description</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($schedules->num_rows > 0): ?>
                            <?php while ($m = $schedules->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($m['resource_name']) ?></strong></td>
                                    <td><span class="badge badge-maintenance"><?= htmlspecialchars($m['name_type']) ?></span></td>
                                    <td><?= date('M d, Y g:i A', strtotime($m['start_date_time'])) ?></td>
                                    <td><?= date('M d, Y g:i A', strtotime($m['end_date_time'])) ?></td>
                                    <td><?= htmlspecialchars($m['description']) ?></td>
                                    <td>
                                        <form method="POST" action="maintenance.php" onsubmit="return confirm('Remove this maintenance schedule?');">
                                            <input type="hidden" name="delete_maintenance_id" value="<?= (int)$m['maintenance_id'] ?>">
                                            <button type="submit" class="btn-secondary" style="color: #b91c1c; border-color: #fecaca; padding: 6px 10px; font-size: 12px;">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: #64748b; padding: 24px;">No maintenance schedules recorded.</td>
                            </tr>
                        <?php endif; ?>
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