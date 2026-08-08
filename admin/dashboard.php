<?php
// ============================================================
// ADMIN DASHBOARD
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('admin');

// ── Stats ──
$stats = [];

// Total rooms
$r = $conn->query("SELECT COUNT(*) as c FROM rooms"); $stats['total_rooms'] = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM rooms WHERE status='available'"); $stats['available'] = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM rooms WHERE status='occupied'"); $stats['occupied'] = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM reservations WHERE status IN ('confirmed','pending') AND check_in_date = CURDATE()"); $stats['checkins_today'] = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM reservations WHERE status='checked_in' AND check_out_date = CURDATE()"); $stats['checkouts_today'] = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COALESCE(SUM(total_amount),0) as c FROM billing WHERE payment_status='paid' AND DATE(paid_at)=CURDATE()"); $stats['revenue_today'] = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COALESCE(SUM(total_amount),0) as c FROM billing WHERE payment_status='paid' AND MONTH(paid_at)=MONTH(NOW()) AND YEAR(paid_at)=YEAR(NOW())"); $stats['revenue_month'] = $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) as c FROM housekeeping_tasks WHERE status='pending'"); $stats['pending_tasks'] = $r->fetch_assoc()['c'];

// ── Recent Reservations ──
$recent = $conn->query("
    SELECT r.booking_ref, g.full_name, rm.room_number, r.check_in_date, r.check_out_date, r.status
    FROM reservations r
    JOIN guests g ON r.guest_id = g.id
    JOIN rooms rm ON r.room_id = rm.id
    ORDER BY r.created_at DESC
    LIMIT 8
");

// ── Room breakdown ──
$room_status = $conn->query("SELECT status, COUNT(*) as cnt FROM rooms GROUP BY status");
$room_counts = [];
while ($row = $room_status->fetch_assoc()) $room_counts[$row['status']] = $row['cnt'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="topbar">
            <div class="topbar-title">Dashboard</div>
            <div class="topbar-right">
                <span class="topbar-date" id="clock"></span>
                <span>👋 Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>

        <div class="page-content">

            <!-- Stat Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon gold">🏨</div>
                    <div>
                        <div class="stat-value"><?= $stats['total_rooms'] ?></div>
                        <div class="stat-label">Total Rooms</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">✅</div>
                    <div>
                        <div class="stat-value" style="color:var(--green)"><?= $stats['available'] ?></div>
                        <div class="stat-label">Available</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon red">🔴</div>
                    <div>
                        <div class="stat-value" style="color:var(--red)"><?= $stats['occupied'] ?></div>
                        <div class="stat-label">Occupied</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon yellow">📅</div>
                    <div>
                        <div class="stat-value" style="color:var(--yellow)"><?= $stats['checkins_today'] ?></div>
                        <div class="stat-label">Check-ins Today</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon gold">💰</div>
                    <div>
                        <div class="stat-value" style="color:var(--gold); font-size:20px"><?= formatCurrency($stats['revenue_today']) ?></div>
                        <div class="stat-label">Revenue Today</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">📈</div>
                    <div>
                        <div class="stat-value" style="color:var(--gold); font-size:18px"><?= formatCurrency($stats['revenue_month']) ?></div>
                        <div class="stat-label">Revenue This Month</div>
                    </div>
                </div>
            </div>

            <div class="grid-2">
                <!-- Recent Reservations -->
                <div class="card" style="grid-column: span 2;">
                    <div class="card-title">📅 Recent Reservations</div>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Booking Ref</th>
                                    <th>Guest</th>
                                    <th>Room</th>
                                    <th>Check-In</th>
                                    <th>Check-Out</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $recent->fetch_assoc()): ?>
                                <tr>
                                    <td><code style="color:var(--gold);font-size:12px"><?= $row['booking_ref'] ?></code></td>
                                    <td><?= htmlspecialchars($row['full_name']) ?></td>
                                    <td>Room <?= $row['room_number'] ?></td>
                                    <td><?= date('M d, Y', strtotime($row['check_in_date'])) ?></td>
                                    <td><?= date('M d, Y', strtotime($row['check_out_date'])) ?></td>
                                    <td><?= getReservationStatusBadge($row['status']) ?></td>
                                </tr>
                                <?php endwhile; ?>
                                <?php if ($recent->num_rows === 0): ?>
                                <tr><td colspan="6" style="text-align:center;color:var(--text-muted);padding:30px">No reservations yet</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Room Status Summary -->
                <div class="card">
                    <div class="card-title">🚪 Room Status Summary</div>
                    <?php
                    $statuses = ['available'=>'var(--green)','occupied'=>'var(--red)','cleaning'=>'var(--yellow)','maintenance'=>'var(--text-secondary)'];
                    foreach ($statuses as $s => $color):
                        $cnt = $room_counts[$s] ?? 0;
                        $pct = $stats['total_rooms'] > 0 ? round($cnt/$stats['total_rooms']*100) : 0;
                    ?>
                    <div style="margin-bottom:16px">
                        <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px">
                            <span style="text-transform:capitalize;color:var(--text-secondary)"><?= ucfirst($s) ?></span>
                            <span style="color:<?= $color ?>;font-weight:600"><?= $cnt ?> (<?= $pct ?>%)</span>
                        </div>
                        <div style="height:6px;background:var(--bg-input);border-radius:3px;overflow:hidden">
                            <div style="height:100%;width:<?= $pct ?>%;background:<?= $color ?>;border-radius:3px;transition:width 0.6s ease"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Quick Actions -->
                <div class="card">
                    <div class="card-title">⚡ Quick Actions</div>
                    <div style="display:flex;flex-direction:column;gap:10px">
                        <a href="reservations.php" class="btn btn-primary"><span>📅</span> New Reservation</a>
                        <a href="rooms.php" class="btn btn-secondary"><span>🚪</span> Manage Rooms</a>
                        <a href="housekeeping.php" class="btn btn-warning"><span>🧹</span> Housekeeping Tasks</a>
                        <a href="reports.php" class="btn btn-success"><span>📈</span> View Reports</a>
                        <a href="users.php" class="btn btn-secondary"><span>👥</span> Manage Users</a>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function updateClock() {
    const now = new Date();
    document.getElementById('clock').textContent = now.toLocaleDateString('en-KE', {weekday:'short', year:'numeric', month:'short', day:'numeric'}) + ' ' + now.toLocaleTimeString('en-KE');
}
updateClock();
setInterval(updateClock, 1000);
</script>
</body>
</html>
