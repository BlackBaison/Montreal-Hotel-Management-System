<?php
// ============================================================
// RECEPTIONIST - RESERVATIONS (mirrors admin/reservations.php)
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('receptionist');

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'create') {
        $g_name      = sanitize($_POST['guest_name'] ?? '');
        $g_email     = sanitize($_POST['guest_email'] ?? '');
        $g_phone     = sanitize($_POST['guest_phone'] ?? '');
        $g_id_type   = sanitize($_POST['id_type'] ?? '');
        $g_id_number = sanitize($_POST['id_number'] ?? '');
        $g_nationality = sanitize($_POST['nationality'] ?? '');
        $room_id     = (int)($_POST['room_id'] ?? 0);
        $check_in    = sanitize($_POST['check_in_date'] ?? '');
        $check_out   = sanitize($_POST['check_out_date'] ?? '');
        $num_guests  = (int)($_POST['num_guests'] ?? 1);
        $special_req = sanitize($_POST['special_requests'] ?? '');

        if (!$g_name || !$room_id || !$check_in || !$check_out) {
            $error = "Please fill all required fields.";
        } elseif ($check_out <= $check_in) {
            $error = "Check-out date must be after check-in date.";
        } else {
            $avail = $conn->prepare("SELECT id FROM reservations WHERE room_id=? AND status NOT IN ('cancelled','checked_out') AND check_in_date < ? AND check_out_date > ?");
            $avail->bind_param('iss', $room_id, $check_out, $check_in);
            $avail->execute();
            if ($avail->get_result()->num_rows > 0) {
                $error = "Room not available for selected dates.";
            } else {
                $gstmt = $conn->prepare("SELECT id FROM guests WHERE email=?");
                $gstmt->bind_param('s', $g_email); $gstmt->execute();
                $gres = $gstmt->get_result();
                if ($gres->num_rows > 0) { $guest_id = $gres->fetch_assoc()['id']; }
                else {
                    $ins = $conn->prepare("INSERT INTO guests (full_name, email, phone, id_type, id_number, nationality) VALUES (?,?,?,?,?,?)");
                    $ins->bind_param('ssssss', $g_name, $g_email, $g_phone, $g_id_type, $g_id_number, $g_nationality);
                    $ins->execute(); $guest_id = $conn->insert_id;
                }
                $ref = generateBookingRef();
                $user_id = $_SESSION['user_id'];
                $rstmt = $conn->prepare("INSERT INTO reservations (booking_ref, guest_id, room_id, check_in_date, check_out_date, num_guests, special_requests, created_by) VALUES (?,?,?,?,?,?,?,?)");
                $rstmt->bind_param('siissisi', $ref, $guest_id, $room_id, $check_in, $check_out, $num_guests, $special_req, $user_id);
                $rstmt->execute() ? $success = "Reservation created! Ref: <strong>$ref</strong>" : $error = "Failed to create reservation.";
            }
        }
    } elseif ($action === 'cancel') {
        $res_id = (int)($_POST['res_id'] ?? 0);
        $stmt = $conn->prepare("UPDATE reservations SET status='cancelled' WHERE id=? AND status IN ('pending','confirmed')");
        $stmt->bind_param('i', $res_id);
        $stmt->execute() ? $success = "Reservation cancelled." : $error = "Could not cancel.";
    }
}

$q = sanitize($_GET['q'] ?? '');
$where = "WHERE r.status NOT IN ('checked_out','cancelled')";
$params = []; $types = '';
if ($q) { $where .= " AND (g.full_name LIKE ? OR r.booking_ref LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; $types = 'ss'; }

$sql = "SELECT r.*, g.full_name, g.phone, rm.room_number, rt.type_name FROM reservations r JOIN guests g ON r.guest_id=g.id JOIN rooms rm ON r.room_id=rm.id JOIN room_types rt ON rm.room_type_id=rt.id $where ORDER BY r.created_at DESC";
$stmt = $conn->prepare($sql);
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$reservations = $stmt->get_result();

$avail_rooms = $conn->query("SELECT r.id, r.room_number, rt.type_name, rt.base_price FROM rooms r JOIN room_types rt ON r.room_type_id=rt.id WHERE r.status='available' ORDER BY r.room_number");
$avail_list = [];
while ($ar = $avail_rooms->fetch_assoc()) $avail_list[] = $ar;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservations — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Reservations</div></div>
        <div class="page-content">
            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>
            <div class="page-header">
                <div><h2>Reservations</h2><p>Manage room bookings</p></div>
                <button class="btn btn-primary" onclick="openModal('newResModal')">➕ New Reservation</button>
            </div>
            <form method="GET" class="search-bar">
                <div class="search-input-wrap">
                    <span class="search-icon">🔍</span>
                    <input type="text" name="q" class="form-control" placeholder="Search guest or ref..." value="<?= htmlspecialchars($q) ?>">
                </div>
                <button type="submit" class="btn btn-secondary">Search</button>
                <a href="reservations.php" class="btn btn-secondary">Clear</a>
            </form>
            <div class="table-wrapper">
                <table>
                    <thead><tr><th>Booking Ref</th><th>Guest</th><th>Room</th><th>Check-In</th><th>Check-Out</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php while ($res = $reservations->fetch_assoc()): ?>
                        <tr>
                            <td><code style="color:var(--gold);font-size:12px"><?= $res['booking_ref'] ?></code></td>
                            <td><?= htmlspecialchars($res['full_name']) ?></td>
                            <td>Room <?= $res['room_number'] ?></td>
                            <td><?= date('M d, Y', strtotime($res['check_in_date'])) ?></td>
                            <td><?= date('M d, Y', strtotime($res['check_out_date'])) ?></td>
                            <td><?= getReservationStatusBadge($res['status']) ?></td>
                            <td>
                                <?php if (in_array($res['status'],['pending','confirmed'])): ?>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Cancel this reservation?')">
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="res_id" value="<?= $res['id'] ?>">
                                    <button class="btn btn-sm btn-danger">✕ Cancel</button>
                                </form>
                                <?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- New Reservation Modal -->
<div class="modal-overlay" id="newResModal">
    <div class="modal" style="max-width:680px">
        <div class="modal-header">
            <div class="modal-title">📅 New Reservation</div>
            <div class="modal-close" onclick="closeModal('newResModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="create">
            <div class="form-row">
                <div class="form-group"><label class="form-label">Full Name *</label><input type="text" name="guest_name" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Email</label><input type="email" name="guest_email" class="form-control"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Phone</label><input type="text" name="guest_phone" class="form-control"></div>
                <div class="form-group"><label class="form-label">Nationality</label><input type="text" name="nationality" class="form-control"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">ID Type</label><select name="id_type" class="form-control"><option value="">Select</option><option>National ID</option><option>Passport</option><option>Driver's License</option></select></div>
                <div class="form-group"><label class="form-label">ID Number</label><input type="text" name="id_number" class="form-control"></div>
            </div>
            <div class="divider"></div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Check-In Date *</label><input type="date" name="check_in_date" class="form-control" min="<?= date('Y-m-d') ?>" required></div>
                <div class="form-group"><label class="form-label">Check-Out Date *</label><input type="date" name="check_out_date" class="form-control" required></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Room *</label>
                    <select name="room_id" class="form-control" required><option value="">Choose room...</option>
                        <?php foreach ($avail_list as $ar): ?><option value="<?= $ar['id'] ?>">Room <?= $ar['room_number'] ?> — <?= $ar['type_name'] ?> (<?= formatCurrency($ar['base_price']) ?>/night)</option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label class="form-label">Guests</label><input type="number" name="num_guests" class="form-control" value="1" min="1" max="10"></div>
            </div>
            <div class="form-group"><label class="form-label">Special Requests</label><textarea name="special_requests" class="form-control" rows="2"></textarea></div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('newResModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Confirm Reservation</button>
            </div>
        </form>
    </div>
</div>
<script src="../js/main.js"></script>
</body>
</html>
