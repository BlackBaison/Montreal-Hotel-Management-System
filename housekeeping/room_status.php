<?php

require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('housekeeping');

$rooms = $conn->query("
    SELECT r.*, rt.type_name
    FROM rooms r JOIN room_types rt ON r.room_type_id=rt.id
    ORDER BY r.floor, r.room_number
");
$room_list = [];
while ($r = $rooms->fetch_assoc()) $room_list[] = $r;
$counts = ['available'=>0,'occupied'=>0,'cleaning'=>0,'maintenance'=>0];
foreach ($room_list as $rm) $counts[$rm['status']] = ($counts[$rm['status']]??0)+1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Status — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Room Status</div></div>
        <div class="page-content">
            <div class="page-header"><div><h2>Room Status</h2><p>Overview of all rooms</p></div></div>
            <div class="stats-grid" style="margin-bottom:24px">
                <div class="stat-card"><div class="stat-icon green"></div><div><div class="stat-value" style="color:var(--green)"><?= $counts['available'] ?></div><div class="stat-label">Available</div></div></div>
                <div class="stat-card"><div class="stat-icon red"></div><div><div class="stat-value" style="color:var(--red)"><?= $counts['occupied'] ?></div><div class="stat-label">Occupied</div></div></div>
                <div class="stat-card"><div class="stat-icon yellow"></div><div><div class="stat-value" style="color:var(--yellow)"><?= $counts['cleaning'] ?></div><div class="stat-label">Needs Cleaning</div></div></div>
                <div class="stat-card"><div class="stat-icon gold"></div><div><div class="stat-value" style="color:var(--text-muted)"><?= $counts['maintenance'] ?></div><div class="stat-label">Maintenance</div></div></div>
            </div>
            <div class="legend">
                <div class="legend-item"><div class="legend-dot" style="background:var(--green)"></div> Available</div>
                <div class="legend-item"><div class="legend-dot" style="background:var(--red)"></div> Occupied</div>
                <div class="legend-item"><div class="legend-dot" style="background:var(--yellow)"></div> Cleaning</div>
                <div class="legend-item"><div class="legend-dot" style="background:var(--text-muted)"></div> Maintenance</div>
            </div>
            <div class="room-grid">
                <?php foreach ($room_list as $rm): ?>
                <div class="room-tile <?= $rm['status'] ?>">
                    <div class="room-number"><?= $rm['room_number'] ?></div>
                    <div class="room-type"><?= htmlspecialchars($rm['type_name']) ?></div>
                    <div style="font-size:10px;margin-top:4px;opacity:0.7;text-transform:capitalize"><?= $rm['status'] ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
