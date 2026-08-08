<?php
// ============================================================
// RECEPTIONIST - CHECK-IN / CHECK-OUT
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('receptionist');

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $res_id = (int)($_POST['res_id'] ?? 0);
    $uid    = $_SESSION['user_id'];

    if ($action === 'checkin') {
        // Verify reservation exists and is confirmed
        $rs = $conn->prepare("SELECT r.*, rm.id as rm_id FROM reservations r JOIN rooms rm ON r.room_id=rm.id WHERE r.id=? AND r.status IN ('confirmed','pending')");
        $rs->bind_param('i', $res_id); $rs->execute();
        $res = $rs->get_result()->fetch_assoc();

        if (!$res) {
            $error = "Reservation not found or already checked in.";
        } else {
            // Create check-in record
            $ci = $conn->prepare("INSERT INTO check_ins (reservation_id, check_in_time, processed_by) VALUES (?, NOW(), ?)");
            $ci->bind_param('ii', $res_id, $uid);
            if ($ci->execute()) {
                // Update reservation and room
                $conn->prepare("UPDATE reservations SET status='checked_in' WHERE id=?")->bind_param('i', $res_id);
                $conn->query("UPDATE reservations SET status='checked_in' WHERE id=$res_id");
                $conn->query("UPDATE rooms SET status='occupied' WHERE id={$res['rm_id']}");
                $success = "✅ Check-in completed for reservation <strong>{$res['booking_ref']}</strong>. Room is now marked as Occupied.";
            } else { $error = "Check-in failed."; }
        }

    } elseif ($action === 'checkout') {
        // Verify billing is complete
        $bs = $conn->prepare("SELECT b.payment_status FROM billing b WHERE b.reservation_id=?");
        $bs->bind_param('i', $res_id); $bs->execute();
        $bill = $bs->get_result()->fetch_assoc();

        if (!$bill) {
            $error = "Please generate and pay the bill before checking out.";
        } elseif ($bill['payment_status'] !== 'paid') {
            $error = "Please complete payment before check-out.";
        } else {
            $conn->query("UPDATE check_ins SET check_out_time=NOW() WHERE reservation_id=$res_id AND check_out_time IS NULL");
            $success = "Guest checked out successfully.";
        }
    }
}

// Search
$q = sanitize($_GET['q'] ?? '');
$reservations = null;
if ($q) {
    $stmt = $conn->prepare("
        SELECT r.id, r.booking_ref, r.status, r.check_in_date, r.check_out_date,
               g.full_name, g.phone, rm.room_number, rt.type_name
        FROM reservations r
        JOIN guests g ON r.guest_id=g.id
        JOIN rooms rm ON r.room_id=rm.id
        JOIN room_types rt ON rm.room_type_id=rt.id
        WHERE (r.booking_ref LIKE ? OR g.full_name LIKE ?)
        AND r.status IN ('pending','confirmed','checked_in')
        ORDER BY r.check_in_date
    ");
    $s = "%$q%";
    $stmt->bind_param('ss', $s, $s);
    $stmt->execute();
    $reservations = $stmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Check-In / Check-Out — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Check-In / Check-Out</div></div>
        <div class="page-content">

            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>

            <div class="page-header">
                <div><h2>Guest Check-In / Check-Out</h2><p>Search by booking reference or guest name</p></div>
            </div>

            <form method="GET" class="search-bar">
                <div class="search-input-wrap" style="max-width:500px">
                    <span class="search-icon">🔍</span>
                    <input type="text" name="q" class="form-control"
                           placeholder="Enter booking reference or guest name..."
                           value="<?= htmlspecialchars($q) ?>" autofocus>
                </div>
                <button type="submit" class="btn btn-primary">Search</button>
            </form>

            <?php if ($reservations): ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Booking Ref</th><th>Guest</th><th>Phone</th>
                            <th>Room</th><th>Check-In</th><th>Check-Out</th>
                            <th>Status</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($res = $reservations->fetch_assoc()): ?>
                        <tr>
                            <td><code style="color:var(--gold);font-size:12px"><?= $res['booking_ref'] ?></code></td>
                            <td><?= htmlspecialchars($res['full_name']) ?></td>
                            <td><?= htmlspecialchars($res['phone']) ?></td>
                            <td>Room <?= $res['room_number'] ?> <small style="color:var(--text-muted)">(<?= $res['type_name'] ?>)</small></td>
                            <td><?= date('M d, Y', strtotime($res['check_in_date'])) ?></td>
                            <td><?= date('M d, Y', strtotime($res['check_out_date'])) ?></td>
                            <td><?= getReservationStatusBadge($res['status']) ?></td>
                            <td>
                                <?php if (in_array($res['status'], ['confirmed','pending'])): ?>
                                <form method="POST" onsubmit="return confirm('Complete check-in for <?= htmlspecialchars($res['full_name']) ?>?')">
                                    <input type="hidden" name="action" value="checkin">
                                    <input type="hidden" name="res_id" value="<?= $res['id'] ?>">
                                    <button class="btn btn-sm btn-success">✅ Check In</button>
                                </form>
                                <?php elseif ($res['status'] === 'checked_in'): ?>
                                <a href="../receptionist/billing.php" class="btn btn-sm btn-warning">💳 Bill & Check Out</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php if ($reservations->num_rows === 0): ?>
                        <tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:30px">No results found for "<?= htmlspecialchars($q) ?>"</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php elseif (!$q): ?>
            <div class="card" style="text-align:center;padding:60px 24px">
                <div style="font-size:48px;margin-bottom:16px">🔍</div>
                <h3 style="color:var(--text-secondary);margin-bottom:8px">Search for a Reservation</h3>
                <p style="color:var(--text-muted)">Enter a booking reference (e.g. BK1A2B3C4D) or guest name to get started.</p>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>
<script src="../js/main.js"></script>
</body>
</html>
