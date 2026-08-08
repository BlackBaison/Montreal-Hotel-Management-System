<?php
// ============================================================
// ADMIN - REPORTS
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('admin');

$from = sanitize($_GET['from'] ?? date('Y-m-01'));
$to   = sanitize($_GET['to']   ?? date('Y-m-d'));
$type = sanitize($_GET['type'] ?? 'occupancy');

// ── Occupancy Report ──
$total_rooms = $conn->query("SELECT COUNT(*) as c FROM rooms")->fetch_assoc()['c'];

$occ = $conn->prepare("
    SELECT DATE(r.check_in_date) as d, COUNT(DISTINCT r.room_id) as rooms_booked
    FROM reservations r
    WHERE r.status IN ('checked_in','checked_out')
    AND r.check_in_date BETWEEN ? AND ?
    GROUP BY DATE(r.check_in_date)
    ORDER BY d
");
$occ->bind_param('ss', $from, $to);
$occ->execute();
$occ_data = $occ->get_result()->fetch_all(MYSQLI_ASSOC);

$avg_occ = 0;
if (count($occ_data) > 0) {
    $avg_occ = array_sum(array_column($occ_data, 'rooms_booked')) / count($occ_data);
}
$occ_pct = $total_rooms > 0 ? round($avg_occ / $total_rooms * 100, 1) : 0;

// ── Revenue Report ──
$rev = $conn->prepare("
    SELECT DATE(paid_at) as d, SUM(total_amount) as total
    FROM billing
    WHERE payment_status='paid' AND paid_at BETWEEN ? AND ?
    GROUP BY DATE(paid_at)
    ORDER BY d
");
$rev->bind_param('ss', $from, $to);
$rev->execute();
$rev_data = $rev->get_result()->fetch_all(MYSQLI_ASSOC);
$total_revenue = array_sum(array_column($rev_data, 'total'));

// Summary stats
$stats = [];
$r = $conn->prepare("SELECT COUNT(*) as c FROM reservations WHERE created_at BETWEEN ? AND ?"); $r->bind_param('ss',$from,$to); $r->execute(); $stats['reservations'] = $r->get_result()->fetch_assoc()['c'];
$r = $conn->prepare("SELECT COUNT(*) as c FROM check_ins WHERE check_in_time BETWEEN ? AND ?"); $r->bind_param('ss',$from,$to); $r->execute(); $stats['checkins'] = $r->get_result()->fetch_assoc()['c'];
$r = $conn->prepare("SELECT COUNT(*) as c FROM billing WHERE payment_status='paid' AND paid_at BETWEEN ? AND ?"); $r->bind_param('ss',$from,$to); $r->execute(); $stats['paid_bills'] = $r->get_result()->fetch_assoc()['c'];

// Room type popularity
$popularity = $conn->prepare("
    SELECT rt.type_name, COUNT(r.id) as bookings, SUM(b.total_amount) as revenue
    FROM reservations r
    JOIN rooms rm ON r.room_id=rm.id
    JOIN room_types rt ON rm.room_type_id=rt.id
    LEFT JOIN billing b ON b.reservation_id=r.id AND b.payment_status='paid'
    WHERE r.created_at BETWEEN ? AND ?
    GROUP BY rt.type_name
    ORDER BY bookings DESC
");
$popularity->bind_param('ss', $from, $to);
$popularity->execute();
$pop_data = $popularity->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Reports</div></div>
        <div class="page-content">

            <div class="page-header">
                <div><h2>Reports & Analytics</h2><p>Overview of hotel performance</p></div>
                <button class="btn btn-secondary no-print" onclick="window.print()">🖨️ Print Report</button>
            </div>

            <!-- Date Range Filter -->
            <form method="GET" class="card no-print" style="margin-bottom:24px">
                <div style="display:flex;gap:16px;align-items:flex-end;flex-wrap:wrap">
                    <div class="form-group" style="margin:0">
                        <label class="form-label">From Date</label>
                        <input type="date" name="from" class="form-control" value="<?= $from ?>">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">To Date</label>
                        <input type="date" name="to" class="form-control" value="<?= $to ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">Generate Report</button>
                    <a href="reports.php" class="btn btn-secondary">This Month</a>
                </div>
            </form>

            <!-- Summary Stats -->
            <div class="stats-grid" style="margin-bottom:28px">
                <div class="stat-card">
                    <div class="stat-icon gold">📅</div>
                    <div>
                        <div class="stat-value"><?= $stats['reservations'] ?></div>
                        <div class="stat-label">Reservations</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">✅</div>
                    <div>
                        <div class="stat-value"><?= $stats['checkins'] ?></div>
                        <div class="stat-label">Check-Ins</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon yellow">📊</div>
                    <div>
                        <div class="stat-value"><?= $occ_pct ?>%</div>
                        <div class="stat-label">Avg Occupancy</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon gold">💰</div>
                    <div>
                        <div class="stat-value" style="font-size:18px;color:var(--gold)"><?= formatCurrency($total_revenue) ?></div>
                        <div class="stat-label">Total Revenue</div>
                    </div>
                </div>
            </div>

            <div class="grid-2">
                <!-- Revenue by Day -->
                <div class="card">
                    <div class="card-title">💰 Revenue by Day</div>
                    <?php if ($rev_data): ?>
                    <div class="table-wrapper" style="max-height:300px;overflow-y:auto">
                        <table>
                            <thead><tr><th>Date</th><th>Revenue</th></tr></thead>
                            <tbody>
                                <?php foreach ($rev_data as $rd): ?>
                                <tr>
                                    <td><?= date('M d, Y', strtotime($rd['d'])) ?></td>
                                    <td style="color:var(--gold);font-weight:600"><?= formatCurrency($rd['total']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--border);display:flex;justify-content:space-between">
                        <span style="color:var(--text-muted)">Period Total</span>
                        <strong style="color:var(--gold)"><?= formatCurrency($total_revenue) ?></strong>
                    </div>
                    <?php else: ?>
                    <p style="color:var(--text-muted);padding:20px;text-align:center">No revenue data for this period.</p>
                    <?php endif; ?>
                </div>

                <!-- Room Type Popularity -->
                <div class="card">
                    <div class="card-title">🏨 Room Type Performance</div>
                    <?php if ($pop_data): ?>
                    <?php foreach ($pop_data as $pd): ?>
                    <div style="margin-bottom:16px">
                        <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px">
                            <span style="color:var(--text-primary);font-weight:500"><?= htmlspecialchars($pd['type_name']) ?></span>
                            <span style="color:var(--text-muted)"><?= $pd['bookings'] ?> bookings</span>
                        </div>
                        <?php
                        $max_bookings = max(array_column($pop_data, 'bookings')) ?: 1;
                        $pct = round($pd['bookings'] / $max_bookings * 100);
                        ?>
                        <div style="height:6px;background:var(--bg-input);border-radius:3px;overflow:hidden;margin-bottom:4px">
                            <div style="height:100%;width:<?= $pct ?>%;background:var(--gold);border-radius:3px"></div>
                        </div>
                        <?php if ($pd['revenue']): ?>
                        <div style="font-size:11px;color:var(--text-muted)">Revenue: <?= formatCurrency($pd['revenue']) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <p style="color:var(--text-muted);padding:20px;text-align:center">No data for this period.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Occupancy Table -->
            <div class="card" style="margin-top:24px">
                <div class="card-title">📊 Daily Occupancy</div>
                <?php if ($occ_data): ?>
                <div class="table-wrapper">
                    <table>
                        <thead><tr><th>Date</th><th>Rooms Occupied</th><th>Total Rooms</th><th>Occupancy Rate</th></tr></thead>
                        <tbody>
                            <?php foreach ($occ_data as $od): ?>
                            <?php $pct = round($od['rooms_booked'] / $total_rooms * 100); ?>
                            <tr>
                                <td><?= date('M d, Y', strtotime($od['d'])) ?></td>
                                <td><?= $od['rooms_booked'] ?></td>
                                <td><?= $total_rooms ?></td>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px">
                                        <div style="flex:1;height:6px;background:var(--bg-input);border-radius:3px;overflow:hidden">
                                            <div style="height:100%;width:<?= $pct ?>%;background:var(--green);border-radius:3px"></div>
                                        </div>
                                        <span style="font-size:13px;font-weight:600;color:var(--green);min-width:40px"><?= $pct ?>%</span>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p style="color:var(--text-muted);padding:20px;text-align:center">No occupancy data for this period.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>
<script src="../js/main.js"></script>
</body>
</html>
