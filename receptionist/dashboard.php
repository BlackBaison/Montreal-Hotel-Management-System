<?php
// RECEPTIONIST DASHBOARD

require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('receptionist');

$r = $conn->query("SELECT COUNT(*) as c FROM rooms WHERE status='available'"); $avail = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM rooms WHERE status='occupied'"); $occ = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM reservations WHERE status IN ('confirmed','pending') AND check_in_date=CURDATE()"); $checkins = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM reservations WHERE status='checked_in' AND check_out_date=CURDATE()"); $checkouts = $r->fetch_assoc()['c'];

$today_arrivals = $conn->query("
    SELECT r.booking_ref, g.full_name, g.phone, rm.room_number, r.num_guests, r.status
    FROM reservations r
    JOIN guests g ON r.guest_id=g.id
    JOIN rooms rm ON r.room_id=rm.id
    WHERE r.check_in_date=CURDATE() AND r.status IN ('confirmed','pending','checked_in')
    ORDER BY r.status
");

$today_departures = $conn->query("
    SELECT r.booking_ref, g.full_name, rm.room_number, r.status
    FROM reservations r
    JOIN guests g ON r.guest_id=g.id
    JOIN rooms rm ON r.room_id=rm.id
    WHERE r.check_out_date=CURDATE() AND r.status='checked_in'
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reception Dashboard — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar">
            <div class="topbar-title">Reception Dashboard</div>
            <div class="topbar-right"><span id="clock"></span></div>
        </div>
        <div class="page-content">

            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon green"></div><div><div class="stat-value" style="color:var(--green)"><?= $avail ?></div><div class="stat-label">Available Rooms</div></div></div>
                <div class="stat-card"><div class="stat-icon red"></div><div><div class="stat-value" style="color:var(--red)"><?= $occ ?></div><div class="stat-label">Occupied Rooms</div></div></div>
                <div class="stat-card"><div class="stat-icon gold"></div><div><div class="stat-value" style="color:var(--gold)"><?= $checkins ?></div><div class="stat-label">Arrivals Today</div></div></div>
                <div class="stat-card"><div class="stat-icon yellow"></div><div><div class="stat-value" style="color:var(--yellow)"><?= $checkouts ?></div><div class="stat-label">Departures Today</div></div></div>
            </div>

            <div class="grid-2">
                <div class="card">
                    <div class="card-title">Today's Arrivals</div>
                    <div class="table-wrapper">
                        <table>
                            <thead><tr><th>Ref</th><th>Guest</th><th>Room</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php while ($arr = $today_arrivals->fetch_assoc()): ?>
                                <tr>
                                    <td><code style="color:var(--gold);font-size:11px"><?= $arr['booking_ref'] ?></code></td>
                                    <td><?= htmlspecialchars($arr['full_name']) ?></td>
                                    <td>Room <?= $arr['room_number'] ?></td>
                                    <td><?= getReservationStatusBadge($arr['status']) ?></td>
                                </tr>
                                <?php endwhile; ?>
                                <?php if ($today_arrivals->num_rows === 0): ?><tr><td colspan="4" style="text-align:center;color:var(--text-muted)">No arrivals today</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div style="margin-top:16px"><a href="checkin.php" class="btn btn-primary btn-sm">Go to Check-In →</a></div>
                </div>

                <div class="card">
                    <div class="card-title">Today's Departures</div>
                    <div class="table-wrapper">
                        <table>
                            <thead><tr><th>Ref</th><th>Guest</th><th>Room</th></tr></thead>
                            <tbody>
                                <?php while ($dep = $today_departures->fetch_assoc()): ?>
                                <tr>
                                    <td><code style="color:var(--gold);font-size:11px"><?= $dep['booking_ref'] ?></code></td>
                                    <td><?= htmlspecialchars($dep['full_name']) ?></td>
                                    <td>Room <?= $dep['room_number'] ?></td>
                                </tr>
                                <?php endwhile; ?>
                                <?php if ($today_departures->num_rows === 0): ?><tr><td colspan="3" style="text-align:center;color:var(--text-muted)">No departures today</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div style="margin-top:16px"><a href="billing.php" class="btn btn-warning btn-sm">Process Check-Out →</a></div>
                </div>
            </div>

        </div>
    </div>
</div>
<script>
function updateClock() {
    document.getElementById('clock').textContent = new Date().toLocaleString('en-KE');
}
updateClock(); setInterval(updateClock, 1000);
</script>
</body>
</html>
