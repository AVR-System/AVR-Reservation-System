<?php
require_once '../includes/auth_guard.php';
require_role(['Admin', 'Approver']);
require_once '../config/db.php';

$msg = "";
$error = "";

// 1. Add New AVR Room
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_room'])) {
    $resource_name   = trim($_POST['resource_name'] ?? '');
    $resource_type   = trim($_POST['resource_type'] ?? 'Audio-Visual Room');
    $capacity        = (int)($_POST['capacity'] ?? 50);
    $resource_status = $_POST['resource_status'] ?? 'Available';
    $location_id     = (int)($_POST['location_id'] ?? 0);

    if ($resource_name === '' || $capacity <= 0 || $location_id <= 0) {
        $error = "Please provide a valid room name, capacity, and building location.";
    } else {
        try {
            $ins = $conn->prepare("INSERT INTO resource (resource_name, resource_type, capacity, resource_status, location_id) VALUES (?, ?, ?, ?, ?)");
            $ins->bind_param("ssisi", $resource_name, $resource_type, $capacity, $resource_status, $location_id);
            $ins->execute();
            $ins->close();
            $msg = "New room '" . $resource_name . "' added successfully!";
        } catch (mysqli_sql_exception $e) {
            $error = "Could not add room (name may already exist): " . $e->getMessage();
        }
    }
}

// 2. Update Existing Room Capacity & Status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_room'])) {
    $resource_id     = (int)($_POST['resource_id'] ?? 0);
    $capacity        = (int)($_POST['capacity'] ?? 50);
    $resource_status = $_POST['resource_status'] ?? 'Available';
    $allowed_st      = ['Available', 'Reserved', 'Under Maintenance', 'Inactive'];

    if ($resource_id > 0 && $capacity > 0 && in_array($resource_status, $allowed_st, true)) {
        $upd = $conn->prepare("UPDATE resource SET capacity = ?, resource_status = ? WHERE resource_id = ?");
        $upd->bind_param("isi", $capacity, $resource_status, $resource_id);
        $upd->execute();
        $upd->close();
        $msg = "AVR room details updated successfully!";
    }
}

// Fetch locations for dropdown
$locations = $conn->query("SELECT location_id, building_name, floor_number FROM location ORDER BY building_name ASC");

// Fetch all rooms
$rooms = $conn->query("
    SELECT r.resource_id, r.resource_name, r.resource_type, r.capacity, r.resource_status,
           l.building_name, l.floor_number
    FROM resource r
    JOIN location l ON r.location_id = l.location_id
    ORDER BY r.resource_id ASC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage AVR Rooms - USTP AVR Admin</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
</head>
<body>

    <?php include '../includes/admin_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>Manage AVR Rooms</h1>
                <p>Update room capacities, change availability statuses, or register new Audio-Visual Rooms.</p>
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

        <!-- Existing Rooms Table -->
        <section class="panel">
            <div class="panel-header">
                <h2>Registered Audio-Visual Rooms</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Room Name</th>
                            <th>Building &amp; Floor</th>
                            <th>Capacity</th>
                            <th>Room Status</th>
                            <th>Save Changes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($rm = $rooms->fetch_assoc()): ?>
                            <tr>
                                <form method="POST" action="rooms.php">
                                    <td><?= (int)$rm['resource_id'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($rm['resource_name']) ?></strong><br>
                                        <small style="color: #64748b;"><?= htmlspecialchars($rm['resource_type']) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($rm['building_name']) ?>, Floor <?= (int)$rm['floor_number'] ?></td>
                                    <td>
                                        <input type="hidden" name="resource_id" value="<?= (int)$rm['resource_id'] ?>">
                                        <input type="number" name="capacity" value="<?= (int)$rm['capacity'] ?>" min="1" max="1000" style="width: 85px; padding: 7px; border: 1px solid #cbd5e1; border-radius: 6px;">
                                    </td>
                                    <td>
                                        <select name="resource_status" style="padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 6px;">
                                            <?php foreach (['Available', 'Reserved', 'Under Maintenance', 'Inactive'] as $st): ?>
                                                <option value="<?= $st ?>" <?= $rm['resource_status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <button type="submit" name="update_room" class="btn-primary" style="padding: 7px 14px; font-size: 13px;">Update</button>
                                    </td>
                                </form>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Add New AVR Room -->
        <section class="panel" style="max-width: 720px;">
            <div class="panel-header">
                <h2>Add New AVR Room</h2>
            </div>

            <form method="POST" action="rooms.php" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">Room Name *</label>
                    <input type="text" name="resource_name" placeholder="e.g., AVR 5" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                </div>

                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">Building &amp; Floor *</label>
                    <select name="location_id" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                        <?php while ($loc = $locations->fetch_assoc()): ?>
                            <option value="<?= (int)$loc['location_id'] ?>">
                                <?= htmlspecialchars($loc['building_name']) ?> &mdash; Floor <?= (int)$loc['floor_number'] ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">Seating Capacity *</label>
                    <input type="number" name="capacity" value="60" min="1" max="1000" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                </div>

                <div>
                    <label style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 5px;">Initial Status *</label>
                    <select name="resource_status" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                        <option value="Available">Available</option>
                        <option value="Under Maintenance">Under Maintenance</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>

                <div style="grid-column: span 2;">
                    <input type="hidden" name="resource_type" value="Audio-Visual Room">
                    <button type="submit" name="add_room" class="btn-primary">+ Add AVR Room</button>
                </div>
            </form>
        </section>
    </main>

    <footer>
        <span>&copy; 2026 AVR Reservation and Scheduling System</span>
        <span>Administrator Portal</span>
    </footer>
</div>

</body>
</html>