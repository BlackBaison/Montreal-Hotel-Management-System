<?php
// ============================================================
// ADMIN - USER MANAGEMENT
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('admin');

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name  = sanitize($_POST['full_name'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $pass  = $_POST['password'] ?? '';
        $role  = sanitize($_POST['role'] ?? '');

        if (!$name || !$email || !$pass || !$role) {
            $error = "Please fill all required fields.";
        } elseif (strlen($pass) < 6) {
            $error = "Password must be at least 6 characters.";
        } else {
            $chk = $conn->prepare("SELECT id FROM users WHERE email=?");
            $chk->bind_param('s', $email); $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $error = "Email already exists.";
            } else {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?,?,?,?)");
                $stmt->bind_param('ssss', $name, $email, $hash, $role);
                $stmt->execute() ? $success = "User '$name' added successfully." : $error = "Failed to add user.";
            }
        }
    } elseif ($action === 'toggle') {
        $uid    = (int)($_POST['user_id'] ?? 0);
        $active = (int)($_POST['is_active'] ?? 0);
        $new    = $active ? 0 : 1;
        if ($uid === $_SESSION['user_id']) { $error = "Cannot deactivate your own account."; }
        else {
            $stmt = $conn->prepare("UPDATE users SET is_active=? WHERE id=?");
            $stmt->bind_param('ii', $new, $uid);
            $stmt->execute() ? $success = "User status updated." : $error = "Failed to update user.";
        }
    } elseif ($action === 'reset_password') {
        $uid  = (int)($_POST['user_id'] ?? 0);
        $pass = $_POST['new_password'] ?? '';
        if (strlen($pass) < 6) { $error = "Password must be at least 6 characters."; }
        else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $stmt->bind_param('si', $hash, $uid);
            $stmt->execute() ? $success = "Password reset successfully." : $error = "Failed to reset password.";
        }
    }
}

$users = $conn->query("SELECT * FROM users ORDER BY role, full_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">User Management</div></div>
        <div class="page-content">

            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>

            <div class="page-header">
                <div><h2>System Users</h2><p>Manage staff accounts and access</p></div>
                <button class="btn btn-primary" onclick="openModal('addUserModal')">➕ Add User</button>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Created</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php while ($user = $users->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px">
                                    <div style="width:32px;height:32px;border-radius:50%;background:var(--gold-dim);border:1px solid var(--gold);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:var(--gold)">
                                        <?= strtoupper(substr($user['full_name'],0,1)) ?>
                                    </div>
                                    <?= htmlspecialchars($user['full_name']) ?>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($user['email']) ?></td>
                            <td>
                                <?php
                                $rc = ['admin'=>'var(--gold)','receptionist'=>'var(--green)','housekeeping'=>'var(--yellow)'];
                                $col = $rc[$user['role']] ?? 'var(--text-muted)';
                                ?>
                                <span style="color:<?= $col ?>;font-weight:600;text-transform:capitalize"><?= $user['role'] ?></span>
                            </td>
                            <td>
                                <?= $user['is_active']
                                    ? '<span class="badge badge-available">Active</span>'
                                    : '<span class="badge badge-maintenance">Inactive</span>' ?>
                            </td>
                            <td><?= date('M d, Y', strtotime($user['created_at'])) ?></td>
                            <td>
                                <form method="POST" style="display:inline">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= $user['is_active'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $user['is_active'] ? 'btn-warning' : 'btn-success' ?>"
                                        onclick="return confirm('<?= $user['is_active'] ? 'Deactivate' : 'Activate' ?> this user?')">
                                        <?= $user['is_active'] ? '🚫 Deactivate' : '✅ Activate' ?>
                                    </button>
                                </form>
                                <button class="btn btn-sm btn-secondary"
                                    onclick="resetPass(<?= $user['id'] ?>, '<?= htmlspecialchars($user['full_name']) ?>')">
                                    🔑 Reset Password
                                </button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal-overlay" id="addUserModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">➕ Add New User</div>
            <div class="modal-close" onclick="closeModal('addUserModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="form-group">
                <label class="form-label">Full Name *</label>
                <input type="text" name="full_name" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Email *</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Password * (min 6 characters)</label>
                <input type="password" name="password" class="form-control" minlength="6" required>
            </div>
            <div class="form-group">
                <label class="form-label">Role *</label>
                <select name="role" class="form-control" required>
                    <option value="">Select Role</option>
                    <option value="admin">Administrator</option>
                    <option value="receptionist">Receptionist</option>
                    <option value="housekeeping">Housekeeping Staff</option>
                </select>
            </div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addUserModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Add User</button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal-overlay" id="resetPassModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">🔑 Reset Password</div>
            <div class="modal-close" onclick="closeModal('resetPassModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="reset_user_id">
            <div class="form-group">
                <label class="form-label">New Password for <span id="reset_user_name" style="color:var(--gold)"></span></label>
                <input type="password" name="new_password" class="form-control" minlength="6" required placeholder="Min 6 characters">
            </div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('resetPassModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Reset Password</button>
            </div>
        </form>
    </div>
</div>

<script src="../js/main.js"></script>
<script>
function resetPass(id, name) {
    document.getElementById('reset_user_id').value = id;
    document.getElementById('reset_user_name').textContent = name;
    openModal('resetPassModal');
}
</script>
</body>
</html>
