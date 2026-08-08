<?php
// ============================================================
// ADMIN - HOUSEKEEPING MANAGEMENT
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('admin');

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'assign') {
        $room_id   = (int)($_POST['room_id'] ?? 0);
        $assign_to = (int)($_POST['assigned_to'] ?? 0);
        $task_type = sanitize($_POST['task_type'] ?? 'cleaning');
        $priority  = sanitize($_POST['priority'] ?? 'medium');
        $notes     = sanitize($_POST['notes'] ?? '');

        $stmt = $conn->prepare("INSERT INTO housekeeping_tasks (room_id, assigned_to, task_type, priority, notes) VALUES (?,?,?,?,?)");
        $stmt->bind_param('iisss', $room_id, $assign_to, $task_type, $priority, $notes);
        $stmt->execute() ? $success = "Task assigned successfully." : $error = "Failed to assign task.";

        // Update room status
        if ($task_type === 'cleaning') {
            $upd = $conn->prepare("UPDATE rooms SET status='cleaning' WHERE id=?");
            $upd->bind_param('i', $room_id); $upd->execute();
        } elseif ($task_type === 'maintenance') {
            $upd = $conn->prepare("UPDATE rooms SET status='maintenance' WHERE id=?");
            $upd->bind_param('i', $room_id); $upd->execute();
        }
    }
}

// Fetch tasks
$tasks = $conn->query("
    SELECT ht.*, rm.room_number, u.full_name as assigned_name, rt.type_name
    FROM housekeeping_tasks ht
    JOIN rooms rm ON ht.room_id=rm.id
    JOIN room_types rt ON rm.room_type_id=rt.id
    LEFT JOIN users u ON ht.assigned_to=u.id
    ORDER BY
        FIELD(ht.priority,'high','medium','low'),
        FIELD(ht.status,'pending','in_progress','completed'),
        ht.created_at DESC
");

// Rooms for assignment
$rooms = $conn->query("SELECT r.id, r.room_number, r.status FROM rooms r ORDER BY r.room_number");
$room_list = [];
while ($r = $rooms->fetch_assoc()) $room_list[] = $r;

// Housekeeping staff
$staff = $conn->query("SELECT id, full_name FROM users WHERE role='housekeeping' AND is_active=1");
$staff_list = [];
while ($s = $staff->fetch_assoc()) $staff_list[] = $s;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Housekeeping — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Housekeeping Management</div></div>
        <div class="page-content">

            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>

            <div class="page-header">
                <div><h2>Housekeeping Tasks</h2><p>Assign and track cleaning & maintenance tasks</p></div>
                <button class="btn btn-primary" onclick="openModal('assignModal')">➕ Assign Task</button>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Room</th><th>Task</th><th>Priority</th>
                            <th>Assigned To</th><th>Status</th><th>Started</th><th>Completed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($task = $tasks->fetch_assoc()): ?>
                        <tr>
                            <td><strong>Room <?= $task['room_number'] ?></strong><br><small style="color:var(--text-muted)"><?= $task['type_name'] ?></small></td>
                            <td style="text-transform:capitalize"><?= $task['task_type'] ?></td>
                            <td>
                                <?php
                                $pc = ['high'=>'var(--red)','medium'=>'var(--yellow)','low'=>'var(--green)'];
                                $col = $pc[$task['priority']] ?? 'var(--text-muted)';
                                ?>
                                <span style="color:<?= $col ?>;font-weight:600;text-transform:capitalize"><?= $task['priority'] ?></span>
                            </td>
                            <td><?= $task['assigned_name'] ? htmlspecialchars($task['assigned_name']) : '<em style="color:var(--text-muted)">Unassigned</em>' ?></td>
                            <td>
                                <?php if ($task['status']==='completed'): ?>
                                    <span class="badge badge-available">Completed</span>
                                <?php elseif ($task['status']==='in_progress'): ?>
                                    <span class="badge badge-cleaning">In Progress</span>
                                <?php else: ?>
                                    <span class="badge badge-occupied">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $task['started_at'] ? date('M d, H:i', strtotime($task['started_at'])) : '—' ?></td>
                            <td><?= $task['completed_at'] ? date('M d, H:i', strtotime($task['completed_at'])) : '—' ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<!-- Assign Task Modal -->
<div class="modal-overlay" id="assignModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">➕ Assign Housekeeping Task</div>
            <div class="modal-close" onclick="closeModal('assignModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="assign">
            <div class="form-group">
                <label class="form-label">Room *</label>
                <select name="room_id" class="form-control" required>
                    <option value="">Select Room</option>
                    <?php foreach ($room_list as $rm): ?>
                    <option value="<?= $rm['id'] ?>">Room <?= $rm['id'] ?> — <?= $rm['room_number'] ?> (<?= ucfirst($rm['status']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Task Type</label>
                    <select name="task_type" class="form-control">
                        <option value="cleaning">🧹 Cleaning</option>
                        <option value="maintenance">🔧 Maintenance</option>
                        <option value="inspection">🔍 Inspection</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Priority</label>
                    <select name="priority" class="form-control">
                        <option value="high">🔴 High</option>
                        <option value="medium" selected>🟡 Medium</option>
                        <option value="low">🟢 Low</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Assign To (Staff)</label>
                <select name="assigned_to" class="form-control">
                    <option value="">Unassigned</option>
                    <?php foreach ($staff_list as $st): ?>
                    <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-control" rows="2" placeholder="Any specific instructions..."></textarea>
            </div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('assignModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Assign Task</button>
            </div>
        </form>
    </div>
</div>

<script src="../js/main.js"></script>
</body>
</html>
