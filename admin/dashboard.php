<?php
require_once '../includes/auth_guard.php';
require_role(['Admin', 'Approver']);
require_once '../config/db.php';

$admin_id = (int)$_SESSION['user_id'];
$msg = "";
$error = "";

// Handle Approve or Deny action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reservation_id'], $_POST['action'])) {
    $res_id = (int)$_POST['reservation_id'];
    $action = $_POST['action']; // 'Approve' or 'Deny'
    $admin_remarks = trim($_POST['admin_remarks'] ?? '');

    if ($res_id > 0 && in_array($action, ['Approve', 'Deny'], true)) {
        // Fetch the reservation details first
        $fetch = $conn->prepare("
            SELECT res.reference_code, res.resource_id, res.start_date_time, res.end_date_time, res.reservation_status, r.resource_name
            FROM reservation res
            JOIN resource r ON res.resource_id = r.resource_id
            WHERE res.reservation_id = ? LIMIT 1
        ");
        $fetch->bind_param("i", $res_id);
        $fetch->execute();
        $target = $fetch->get_result()->fetch_assoc();
        $fetch->close();

        if (!$target) {
            $error = "Reservation record not found.";
        } elseif ($target['reservation_status'] !== 'Pending') {
            $error = "This reservation has already been processed (" . $target['reservation_status'] . ").";
        } else {
            if ($action === 'Approve') {
                // Re-check for any Approved conflict before confirming approval
                $chk = $conn->prepare("
                    SELECT reference_code FROM reservation
                    WHERE resource_id = ?
                      AND reservation_id != ?
                      AND reservation_status = 'Approved'
                      AND start_date_time < ?
                      AND end_date_time > ?
                    LIMIT 1
                ");
                $chk->bind_param("iiss", $target['resource_id'], $res_id, $target['end_date_time'], $target['start_date_time']);
                $chk->execute();
                $conflict = $chk->get_result()->fetch_assoc();
                $chk->close();

                if ($conflict) {
                    $error = "Cannot approve " . $target['reference_code'] . ": conflicts with already approved booking " . $conflict['reference_code'] . ".";
                } else {
                    $new_status = 'Approved';
                    $remark_text = $admin_remarks !== '' ? $admin_remarks : 'Approved by administrator';

                    $upd = $conn->prepare("UPDATE reservation SET reservation_status = 'Approved' WHERE reservation_id = ?");
                    $upd->bind_param("i", $res_id);
                    $upd->execute();
                    $upd->close();

                    $log = $conn->prepare("INSERT INTO audit_log (reservation_id, log_action, remarks, user_id) VALUES (?, 'Approved', ?, ?)");
                    $log->bind_param("isi", $res_id, $remark_text, $admin_id);
                    $log->execute();
                    $log->close();

                    $msg = "Reservation " . $target['reference_code'] . " (" . $target['resource_name'] . ") has been APPROVED.";
                }
            } else {
                // Deny reservation
                $remark_text = $admin_remarks !== '' ? $admin_remarks : 'Denied by administrator';

                $upd = $conn->prepare("UPDATE reservation SET reservation_status = 'Denied' WHERE reservation_id = ?");
                $upd->bind_param("i", $res_id);
                $upd->execute();
                $upd->close();

                $log = $conn->prepare("INSERT INTO audit_log (reservation_id, log_action, remarks, user_id) VALUES (?, 'Denied', ?, ?)");
                $log->bind_param("isi", $res_id, $remark_text, $admin_id);
                $log->execute();
                $log->close();

                $msg = "Reservation " . $target['reference_code'] . " has been DENIED.";
            }
        }
    }
}

// Fetch overall KPI counts
$kpi_q = $conn->query("
    SELECT
        COUNT(*) AS total_all,
        SUM(CASE WHEN reservation_status = 'Pending' THEN 1 ELSE 0 END) AS total_pending,
        SUM(CASE WHEN reservation_status = 'Approved' THEN 1 ELSE 0 END) AS total_approved,
        SUM(CASE WHEN reservation_status = 'Denied' THEN 1 ELSE 0 END) AS total_denied
    FROM reservation
");
$kpi = $kpi_q->fetch_assoc();

// Fetch all Pending reservations for review
$pending_list = $conn->query("
    SELECT res.reservation_id, res.reference_code, res.purpose, res.attendee_count,
           res.remarks, res.start_date_time, res.end_date_time,
           u.full_name, u.department, u.role, r.resource_name, r.capacity
    FROM reservation res
    JOIN users u ON res.user_id = u.user_id
    JOIN resource r ON res.resource_id = r.resource_id
    WHERE res.reservation_status = 'Pending'
    ORDER BY res.start_date_time ASC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Approvals &amp; Dashboard - USTP AVR</title>
    <link rel="stylesheet" href="../assets/css/portal.css">
    <style>
        .action-form {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 210px;
        }
        .action-form input[type="text"] {
            padding: 7px 10px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 12px;
        }
        .action-btns {
            display: flex;
            gap: 6px;
        }
        .btn-approve {
            flex: 1;
            padding: 7px 10px;
            background-color: #16a34a;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-approve:hover { background-color: #15803d; }
        .btn-deny {
            flex: 1;
            padding: 7px 10px;
            background-color: #dc2626;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-deny:hover { background-color: #b91c1c; }
    </style>
</head>
<body>

    <?php include '../includes/admin_sidebar.php'; ?>

    <main class="content">
        <div class="page-header">
            <div>
                <h1>Reservation Approvals</h1>
                <p>Review, approve, or deny Audio-Visual Room requests submitted by faculty and staff.</p>
            </div>
            <a href="reports.php" class="btn-secondary">View All Records &amp; Reports &rarr;</a>
        </div>

        <?php if ($msg !== ""): ?>
            <div style="background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 13px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px;">
                <?= htmlspecialchars($msg) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div style="background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 13px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Admin KPI Summary Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <span>Pending Requests</span>
                <h2 style="color: #d97706;"><?= (int)($kpi['total_pending'] ?? 0) ?></h2>
                <small>Needs administrator action</small>
            </div>
            <div class="kpi-card">
                <span>Approved Bookings</span>
                <h2 style="color: #16a34a;"><?= (int)($kpi['total_approved'] ?? 0) ?></h2>
                <small>Confirmed AVR schedules</small>
            </div>
            <div class="kpi-card">
                <span>Denied Requests</span>
                <h2 style="color: #dc2626;"><?= (int)($kpi['total_denied'] ?? 0) ?></h2>
                <small>Declined bookings</small>
            </div>
            <div class="kpi-card">
                <span>Total Records</span>
                <h2><?= (int)($kpi['total_all'] ?? 0) ?></h2>
                <small>All-time reservation logs</small>
            </div>
        </div>

        <!-- Pending Approval Queue -->
        <section class="panel">
            <div class="panel-header">
                <h2>Pending Reservation Requests</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Requester</th>
                            <th>AVR Room</th>
                            <th>Requested Schedule</th>
                            <th>Purpose &amp; Notes</th>
                            <th>Decision &amp; Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($pending_list->num_rows > 0): ?>
                            <?php while ($row = $pending_list->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['reference_code']) ?></strong></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['full_name']) ?></strong><br>
                                        <small style="color: #64748b;"><?= htmlspecialchars($row['role']) ?> &middot; <?= htmlspecialchars($row['department'] ?? '') ?></small>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['resource_name']) ?></strong><br>
                                        <small style="color: #64748b;">Cap: <?= (int)$row['capacity'] ?> seats</small>
                                    </td>
                                    <td>
                                        <?= date('M d, Y', strtotime($row['start_date_time'])) ?><br>
                                        <small style="color: #64748b;">
                                            <?= date('g:i A', strtotime($row['start_date_time'])) ?> &ndash; <?= date('g:i A', strtotime($row['end_date_time'])) ?>
                                        </small>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['purpose']) ?></strong> (<?= (int)$row['attendee_count'] ?> pax)<br>
                                        <small style="color: #64748b;"><?= $row['remarks'] ? htmlspecialchars($row['remarks']) : 'No extra remarks' ?></small>
                                    </td>
                                    <td>
                                        <form method="POST" action="dashboard.php" class="action-form">
                                            <input type="hidden" name="reservation_id" value="<?= (int)$row['reservation_id'] ?>">
                                            <input type="text" name="admin_remarks" placeholder="Optional remarks for requester..." maxlength="150">
                                            <div class="action-btns">
                                                <button type="submit" name="action" value="Approve" class="btn-approve">Approve</button>
                                                <button type="submit" name="action" value="Deny" class="btn-deny">Deny</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: #64748b; padding: 28px;">
                                    All caught up! There are no pending reservation requests right now.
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
        <span>Administrator Portal</span>
    </footer>
</div>

</body>
</html>