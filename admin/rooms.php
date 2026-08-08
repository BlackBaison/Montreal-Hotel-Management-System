<?php
// ============================================================
// ADMIN - ROOM MANAGEMENT
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('admin');

$success = $error = '';

// Handle Add/Edit Room
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'] ?? '';
    $room_number = sanitize($_POST['room_number'] ?? '');
    $room_type   = (int)($_POST['room_type_id'] ?? 0);
    $floor       = (int)($_POST['floor'] ?? 1);
    $status      = sanitize($_POST['status'] ?? 'available');
    $description = sanitize($_POST['description'] ?? '');

    if ($action === 'add') {
        $check = $conn->prepare("SELECT id FROM rooms WHERE room_number=?");
        $check->bind_param('s', $room_number);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Room number '$room_number' already exists.";
        } else {
            $stmt = $conn->prepare("INSERT INTO rooms (room_number, room_type_id, floor, status, description) VALUES (?,?,?,?,?)");
            $stmt->bind_param('siiss', $room_number, $room_type, $floor, $status, $description);
            $stmt->execute() ? $success = "Room $room_number added successfully." : $error = "Failed to add room.";
        }
    } elseif ($action === 'edit') {
        $room_id = (int)($_POST['room_id'] ?? 0);
        $stmt = $conn->prepare("UPDATE rooms SET room_number=?, room_type_id=?, floor=?, status=?, description=? WHERE id=?");
        $stmt->bind_param('siissi', $room_number, $room_type, $floor, $status, $description, $room_id);
        $stmt->execute() ? $success = "Room updated successfully." : $error = "Failed to update room.";
    } elseif ($action === 'delete') {
        $room_id = (int)($_POST['room_id'] ?? 0);
        // Check if room has active reservations
        $chk = $conn->prepare("SELECT id FROM reservations WHERE room_id=? AND status IN ('confirmed','pending','checked_in')");
        $chk->bind_param('i', $room_id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = "Cannot delete room with active reservations.";
        } else {
            $stmt = $conn->prepare("DELETE FROM rooms WHERE id=?");
            $stmt->bind_param('i', $room_id);
            $stmt->execute() ? $success = "Room deleted." : $error = "Failed to delete room.";
        }
    }
}

// Fetch rooms
$rooms = $conn->query("
    SELECT r.*, rt.type_name, rt.base_price
    FROM rooms r
    JOIN room_types rt ON r.room_type_id = rt.id
    ORDER BY r.floor, r.room_number
");

// Fetch room types for dropdown
$types = $conn->query("SELECT * FROM room_types ORDER BY type_name");
$type_list = [];
while ($t = $types->fetch_assoc()) $type_list[] = $t;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Management — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar">
            <div class="topbar-title">Room Management</div>
        </div>
        <div class="page-content">

            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>

            <div class="page-header">
                <div><h2>All Rooms</h2><p>Manage hotel rooms and their status</p></div>
                <button class="btn btn-primary" onclick="openModal('addModal')">➕ Add Room</button>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Room #</th><th>Type</th><th>Floor</th>
                            <th>Base Price</th><th>Status</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($room = $rooms->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= $room['room_number'] ?></strong></td>
                            <td><?= htmlspecialchars($room['type_name']) ?></td>
                            <td>Floor <?= $room['floor'] ?></td>
                            <td><?= formatCurrency($room['base_price']) ?>/night</td>
                            <td><?= getRoomStatusBadge($room['status']) ?></td>
                            <td>
                                <button class="btn btn-sm btn-secondary"
                                    onclick="editRoom(<?= htmlspecialchars(json_encode($room)) ?>)">✏️ Edit</button>
                                <form method="POST" style="display:inline"
                                    onsubmit="return confirm('Delete Room <?= $room['room_number'] ?>? This cannot be undone.')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="room_id" value="<?= $room['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">🗑 Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<!-- Add Room Modal -->
<div class="modal-overlay" id="addModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">➕ Add New Room</div>
            <div class="modal-close" onclick="closeModal('addModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Room Number *</label>
                    <input type="text" name="room_number" class="form-control" placeholder="e.g. 101" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Floor *</label>
                    <input type="number" name="floor" class="form-control" value="1" min="1" max="20" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Room Type *</label>
                    <select name="room_type_id" class="form-control" required>
                        <option value="">Select Type</option>
                        <?php foreach ($type_list as $t): ?>
                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['type_name']) ?> — <?= formatCurrency($t['base_price']) ?>/night</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <option value="available">Available</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
            </div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Add Room</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Room Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">✏️ Edit Room</div>
            <div class="modal-close" onclick="closeModal('editModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="room_id" id="edit_room_id">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Room Number *</label>
                    <input type="text" name="room_number" id="edit_room_number" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Floor *</label>
                    <input type="number" name="floor" id="edit_floor" class="form-control" min="1" max="20" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Room Type *</label>
                    <select name="room_type_id" id="edit_room_type" class="form-control" required>
                        <?php foreach ($type_list as $t): ?>
                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['type_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" id="edit_status" class="form-control">
                        <option value="available">Available</option>
                        <option value="occupied">Occupied</option>
                        <option value="cleaning">Cleaning</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Description</label>
                <textarea name="description" id="edit_description" class="form-control" rows="2"></textarea>
            </div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script src="../js/main.js"></script>
<script>
function editRoom(room) {
    document.getElementById('edit_room_id').value     = room.id;
    document.getElementById('edit_room_number').value = room.room_number;
    document.getElementById('edit_floor').value       = room.floor;
    document.getElementById('edit_room_type').value   = room.room_type_id;
    document.getElementById('edit_status').value      = room.status;
    document.getElementById('edit_description').value = room.description || '';
    openModal('editModal');
}
</script>
</body>
</html>
