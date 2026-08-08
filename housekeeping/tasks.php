<?php
// ============================================================
// HOUSEKEEPING - ALL TASKS
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('housekeeping');

$uid = $_SESSION['user_id'];
$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action']  ?? '';
    $task_id = (int)($_POST['task_id'] ?? 0);

    if ($action === 'start') {
        $s = $conn->prepare("UPDATE housekeeping_tasks SET status='in_progress',started_at=NOW() WHERE id=? AND assigned_to=?");
        $s->bind_param('ii',$task_id,$uid); $s->execute() ? $success="Task started." : $error="Failed.";
    } elseif ($action === 'complete') {
        $tr = $conn->prepare("SELECT room_id FROM housekeeping_tasks WHERE id=?");
        $tr->bind_param('i',$task_id); $tr->execute();
        $task = $tr->get_result()->fetch_assoc();
        $s = $conn->prepare("UPDATE housekeeping_tasks SET status='completed',completed_at=NOW() WHERE id=? AND assigned_to=?");
        $s->bind_param('ii',$task_id,$uid);
        if ($s->execute() && $task) {
            $ru=$conn->prepare("UPDATE rooms SET status='available' WHERE id=?"); $ru->bind_param('i',$task['room_id']); $ru->execute();
            $success = "Task completed! Room marked as Available.";
        } else { $error = "Failed."; }
    }
}

// All tasks for this user (including completed from today)
$all_tasks = $conn->prepare("
    SELECT ht.*, rm.room_number, rt.type_name
    FROM housekeeping_tasks ht
    JOIN rooms rm ON ht.room_id=rm.id
    JOIN room_types rt ON rm.room_type_id=rt.id
    WHERE ht.assigned_to=?
    ORDER BY FIELD(ht.status,'in_progress','pending','completed'), FIELD(ht.priority,'high','medium','low'), ht.created_at DESC
");
$all_tasks->bind_param('i',$uid);
$all_tasks->execute();
$tasks = $all_tasks->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Tasks — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">My Tasks</div></div>
        <div class="page-content">
            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>
            <div class="page-header"><div><h2>All Assigned Tasks</h2><p>Complete history of your tasks</p></div></div>
            <div class="table-wrapper">
                <table>
                    <thead><tr><th>Room</th><th>Task</th><th>Priority</th><th>Status</th><th>Started</th><th>Completed</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php while ($task=$tasks->fetch_assoc()): ?>
                        <tr>
                            <td><strong>Room <?= $task['room_number'] ?></strong></td>
                            <td style="text-transform:capitalize"><?= $task['task_type'] ?></td>
                            <td>
                                <?php $pc=['high'=>'var(--red)','medium'=>'var(--yellow)','low'=>'var(--green)'];?>
                                <span style="color:<?= $pc[$task['priority']]??'var(--text-muted)' ?>;font-weight:600;text-transform:capitalize"><?= $task['priority'] ?></span>
                            </td>
                            <td>
                                <?php if($task['status']==='completed'): ?><span class="badge badge-available">Done</span>
                                <?php elseif($task['status']==='in_progress'): ?><span class="badge badge-cleaning">In Progress</span>
                                <?php else: ?><span class="badge badge-occupied">Pending</span><?php endif; ?>
                            </td>
                            <td><?= $task['started_at'] ? date('M d, H:i',strtotime($task['started_at'])) : '—' ?></td>
                            <td><?= $task['completed_at'] ? date('M d, H:i',strtotime($task['completed_at'])) : '—' ?></td>
                            <td>
                                <?php if($task['status']==='pending'): ?>
                                <form method="POST" style="display:inline"><input type="hidden" name="action" value="start"><input type="hidden" name="task_id" value="<?= $task['id'] ?>"><button class="btn btn-sm btn-warning">▶️ Start</button></form>
                                <?php elseif($task['status']==='in_progress'): ?>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Mark complete?')"><input type="hidden" name="action" value="complete"><input type="hidden" name="task_id" value="<?= $task['id'] ?>"><button class="btn btn-sm btn-success">✅ Complete</button></form>
                                <?php else: ?><span style="color:var(--text-muted);font-size:12px">Done</span><?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script src="../js/main.js"></script>
</body>
</html>
