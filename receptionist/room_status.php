<?php
// ============================================================
// ROOM STATUS - RECEPTIONIST & ADMIN VIEW
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole(['receptionist', 'admin']);

$rooms = $conn->query("
    SELECT r.*, rt.type_name, rt.base_price,
           g.full_name as current_guest,
           res.check_out_date, res.booking_ref
    FROM rooms r
    JOIN room_types rt ON r.room_type_id=rt.id
    LEFT JOIN reservations res ON res.room_id=r.id AND res.status='checked_in'
    LEFT JOIN guests g ON res.guest_id=g.id
    ORDER BY r.floor, r.room_number
");
$room_list = [];
while ($r = $rooms->fetch_assoc()) $room_list[] = $r;

$counts = ['available'=>0,'occupied'=>0,'cleaning'=>0,'maintenance'=>0];
foreach ($room_list as $rm) $counts[$rm['status']] = ($counts[$rm['status']] ?? 0) + 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Status — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Room Status</div></div>
        <div class="page-content">

            <div class="page-header">
                <div><h2>Room Availability</h2><p>Real-time status of all hotel rooms</p></div>
            </div>

            <!-- Stats -->
            <div class="stats-grid" style="margin-bottom:24px">
                <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-value" style="color:var(--green)"><?= $counts['available'] ?></div><div class="stat-label">Available</div></div></div>
                <div class="stat-card"><div class="stat-icon red">🔴</div><div><div class="stat-value" style="color:var(--red)"><?= $counts['occupied'] ?></div><div class="stat-label">Occupied</div></div></div>
                <div class="stat-card"><div class="stat-icon yellow">🧹</div><div><div class="stat-value" style="color:var(--yellow)"><?= $counts['cleaning'] ?></div><div class="stat-label">Cleaning</div></div></div>
                <div class="stat-card"><div class="stat-icon gold">🔧</div><div><div class="stat-value" style="color:var(--text-muted)"><?= $counts['maintenance'] ?></div><div class="stat-label">Maintenance</div></div></div>
            </div>

            <!-- Legend -->
            <div class="legend">
                <div class="legend-item"><div class="legend-dot" style="background:var(--green)"></div> Available</div>
                <div class="legend-item"><div class="legend-dot" style="background:var(--red)"></div> Occupied</div>
                <div class="legend-item"><div class="legend-dot" style="background:var(--yellow)"></div> Cleaning</div>
                <div class="legend-item"><div class="legend-dot" style="background:var(--text-muted)"></div> Maintenance</div>
            </div>

            <!-- Room Grid -->
            <div class="room-grid">
                <?php foreach ($room_list as $rm): ?>
                <div class="room-tile <?= $rm['status'] ?>"
                     onclick="showRoomDetail(<?= htmlspecialchars(json_encode($rm)) ?>)"
                     title="Room <?= $rm['room_number'] ?> - <?= ucfirst($rm['status']) ?>">
                    <div class="room-number"><?= $rm['room_number'] ?></div>
                    <div class="room-type"><?= htmlspecialchars($rm['type_name']) ?></div>
                    <div style="font-size:9px;margin-top:4px;color:inherit;opacity:0.7">Floor <?= $rm['floor'] ?></div>
                </div>
                <?php endforeach; ?>
            </div>

        </div>
    </div>
</div>

<!-- Room Detail Modal -->
<div class="modal-overlay" id="roomDetailModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title" id="detail_title">Room Details</div>
            <div class="modal-close" onclick="closeModal('roomDetailModal')">✕</div>
        </div>
        <div id="room_detail_content"></div>
    </div>
</div>

<script src="../js/main.js"></script>
<script>
function showRoomDetail(room) {
    document.getElementById('detail_title').textContent = 'Room ' + room.room_number;
    let html = `
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px">
            <div style="background:var(--bg-input);padding:14px;border-radius:8px">
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">ROOM TYPE</div>
                <div style="font-weight:600">${room.type_name}</div>
            </div>
            <div style="background:var(--bg-input);padding:14px;border-radius:8px">
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">FLOOR</div>
                <div style="font-weight:600">Floor ${room.floor}</div>
            </div>
            <div style="background:var(--bg-input);padding:14px;border-radius:8px">
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">STATUS</div>
                <div style="font-weight:600;text-transform:capitalize">${room.status}</div>
            </div>
            <div style="background:var(--bg-input);padding:14px;border-radius:8px">
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">RATE</div>
                <div style="font-weight:600;color:var(--gold)">KES ${parseFloat(room.base_price).toLocaleString()}/night</div>
            </div>
        </div>
    `;
    if (room.current_guest) {
        html += `
        <div style="background:var(--red-dim);border:1px solid rgba(240,82,82,0.2);border-radius:8px;padding:14px">
            <div style="font-size:11px;color:var(--text-muted);margin-bottom:8px">CURRENT GUEST</div>
            <div style="font-weight:600;margin-bottom:4px">${room.current_guest}</div>
            <div style="font-size:13px;color:var(--text-muted)">Ref: ${room.booking_ref}</div>
            <div style="font-size:13px;color:var(--text-muted)">Check-Out: ${new Date(room.check_out_date).toLocaleDateString('en-KE',{month:'short',day:'numeric',year:'numeric'})}</div>
        </div>`;
    }
    document.getElementById('room_detail_content').innerHTML = html;
    openModal('roomDetailModal');
}
</script>
</body>
</html>
