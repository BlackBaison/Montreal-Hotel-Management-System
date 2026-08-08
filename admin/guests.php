<?php
// ============================================================
// ADMIN/RECEPTIONIST - GUEST MANAGEMENT
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole(['admin','receptionist']);

$q = sanitize($_GET['q'] ?? '');
$where = $q ? "WHERE full_name LIKE ? OR email LIKE ? OR phone LIKE ?" : "";
$stmt = $conn->prepare("SELECT g.*, COUNT(r.id) as total_stays FROM guests g LEFT JOIN reservations r ON r.guest_id=g.id $where GROUP BY g.id ORDER BY g.created_at DESC");
if ($q) { $s="%$q%"; $stmt->bind_param('sss',$s,$s,$s); }
$stmt->execute();
$guests = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guests — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Guest Management</div></div>
        <div class="page-content">
            <div class="page-header"><div><h2>All Guests</h2><p>Guest records and history</p></div></div>
            <form method="GET" class="search-bar">
                <div class="search-input-wrap">
                    <span class="search-icon">🔍</span>
                    <input type="text" name="q" class="form-control" placeholder="Search by name, email, or phone..." value="<?= htmlspecialchars($q) ?>">
                </div>
                <button type="submit" class="btn btn-secondary">Search</button>
                <a href="guests.php" class="btn btn-secondary">Clear</a>
            </form>
            <div class="table-wrapper">
                <table>
                    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Nationality</th><th>ID</th><th>Stays</th><th>Registered</th></tr></thead>
                    <tbody>
                        <?php while ($guest = $guests->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($guest['full_name']) ?></strong></td>
                            <td><?= htmlspecialchars($guest['email']) ?></td>
                            <td><?= htmlspecialchars($guest['phone']) ?></td>
                            <td><?= htmlspecialchars($guest['nationality'] ?: '—') ?></td>
                            <td style="font-size:12px;color:var(--text-muted)"><?= $guest['id_type'] ? $guest['id_type'].' · '.$guest['id_number'] : '—' ?></td>
                            <td><span class="badge badge-available"><?= $guest['total_stays'] ?> stay(s)</span></td>
                            <td><?= date('M d, Y',strtotime($guest['created_at'])) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</body>
</html>
