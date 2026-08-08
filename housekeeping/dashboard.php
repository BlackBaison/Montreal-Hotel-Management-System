<?php
// ============================================================
// HOUSEKEEPING DASHBOARD
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('housekeeping');

$uid = $_SESSION['user_id'];

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $task_id = (int)($_POST['task_id'] ?? 0);

    if ($action === 'start') {
        $stmt = $conn->prepare("UPDATE housekeeping_tasks SET status='in_progress', started_at=NOW() WHERE id=? AND assigned_to=?");
        $stmt->bind_param('ii', $task_id, $uid);
        $stmt->execute() ? $success = "Task started." : $error = "Could not start task.";
    } elseif ($action === 'complete') {
        // Get room_id for this task
        $tr = $conn->prepare("SELECT room_id FROM housekeeping_tasks WHERE id=?");
        $tr->bind_param('i', $task_id); $tr->execute();
        $task = $tr->get_result()->fetch_assoc();

        $stmt = $conn->prepare("UPDATE housekeeping_tasks SET status='completed', completed_at=NOW() WHERE id=? AND assigned_to=?");
        $stmt->bind_param('ii', $task_id, $uid);
        if ($stmt->execute() && $task) {
            // Update room to available
            $ru = $conn->prepare("UPDATE rooms SET status='available' WHERE id=?");
            $ru->bind_param('i', $task['room_id']); $ru->execute();
            $success = "Task completed! Room marked as Available.";
        } else { $error = "Could not complete task."; }
    }
}

// My tasks
$my_tasks = $conn->prepare("
    SELECT ht.*, rm.room_number, rt.type_name
    FROM housekeeping_tasks ht
    JOIN rooms rm ON ht.room_id=rm.id
    JOIN room_types rt ON rm.room_type_id=rt.id
    WHERE ht.assigned_to=? AND ht.status != 'completed'
    ORDER BY FIELD(ht.priority,'high','medium','low'), ht.created_at
");
$my_tasks->bind_param('i', $uid);
$my_tasks->execute();
$tasks = $my_tasks->get_result();

// Stats
$r = $conn->prepare("SELECT COUNT(*) as c FROM housekeeping_tasks WHERE assigned_to=? AND status='pending'"); $r->bind_param('i',$uid); $r->execute(); $pending = $r->get_result()->fetch_assoc()['c'];
$r = $conn->prepare("SELECT COUNT(*) as c FROM housekeeping_tasks WHERE assigned_to=? AND status='in_progress'"); $r->bind_param('i',$uid); $r->execute(); $inprog = $r->get_result()->fetch_assoc()['c'];
$r = $conn->prepare("SELECT COUNT(*) as c FROM housekeeping_tasks WHERE assigned_to=? AND status='completed' AND DATE(completed_at)=CURDATE()"); $r->bind_param('i',$uid); $r->execute(); $done_today = $r->get_result()->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Housekeeping Dashboard — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar">
            <div class="topbar-title">Housekeeping Dashboard</div>
            <div class="topbar-right"><span id="clock"></span></div>
        </div>
        <div class="page-content">

            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>

            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon red">📋</div><div><div class="stat-value" style="color:var(--red)"><?= $pending ?></div><div class="stat-label">Pending Tasks</div></div></div>
                <div class="stat-card"><div class="stat-icon yellow">⚙️</div><div><div class="stat-value" style="color:var(--yellow)"><?= $inprog ?></div><div class="stat-label">In Progress</div></div></div>
                <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-value" style="color:var(--green)"><?= $done_today ?></div><div class="stat-label">Completed Today</div></div></div>
            </div>

            <div class="page-header">
                <div><h2>My Tasks</h2><p>Assigned cleaning and maintenance tasks</p></div>
            </div>

            <?php if ($tasks->num_rows === 0): ?>
            <div class="card" style="text-align:center;padding:60px">
                <div style="font-size:48px;margin-bottom:16px">🎉</div>
                <h3 style="color:var(--green)">All caught up!</h3>
                <p style="color:var(--text-muted)">No pending tasks assigned to you.</p>
            </div>
            <?php else: ?>
            <div style="display:flex;flex-direction:column;gap:14px">
                <?php while ($task = $tasks->fetch_assoc()): ?>
                <?php
                $pc = ['high'=>['var(--red)','var(--red-dim)'],'medium'=>['var(--yellow)','var(--yellow-dim)'],'low'=>['var(--green)','var(--green-dim)']];
                [$pcol, $pbg] = $pc[$task['priority']] ?? ['var(--text-muted)','var(--grey-dim)'];
                ?>
                <div class="card" style="border-left:3px solid <?= $pcol ?>">
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
                        <div>
                            <div style="font-size:18px;font-weight:700;font-family:'Syne',sans-serif;color:var(--text-primary)">
                                Room <?= $task['room_number'] ?>
                                <small style="font-size:12px;color:var(--text-muted);font-weight:400"><?= $task['type_name'] ?></small>
                            </div>
                            <div style="margin-top:6px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                                <span style="background:<?= $pbg ?>;color:<?= $pcol ?>;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;text-transform:uppercase"><?= $task['priority'] ?> priority</span>
                                <span style="color:var(--text-muted);font-size:13px;text-transform:capitalize">🔹 <?= $task['task_type'] ?></span>
                                <?php if ($task['status']==='in_progress'): ?>
                                <span class="badge badge-cleaning">In Progress</span>
                                <?php else: ?>
                                <span class="badge badge-occupied">Pending</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($task['notes']): ?>
                            <div style="margin-top:8px;font-size:13px;color:var(--text-muted)">📝 <?= htmlspecialchars($task['notes']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex;gap:10px">
                            <?php if ($task['status'] === 'pending'): ?>
                            <form method="POST">
                                <input type="hidden" name="action" value="start">
                                <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                                <button class="btn btn-warning">▶️ Start</button>
                            </form>
                            <?php elseif ($task['status'] === 'in_progress'): ?>
                            <form method="POST" onsubmit="return confirm('Mark this room as clean and available?')">
                                <input type="hidden" name="action" value="complete">
                                <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                                <button class="btn btn-success">✅ Mark Complete</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>
<script>
function updateClock() { document.getElementById('clock').textContent = new Date().toLocaleString('en-KE'); }
updateClock(); setInterval(updateClock, 1000);
</script>
</body>
</html>
