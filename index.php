<?php
// LOGIN PAGE
require_once 'includes/auth.php';
require_once 'includes/db.php';

// If already logged in, redirect
if (isset($_SESSION['user_id'])) {
    redirectToDashboard();
}

$error = '';
$timeout = isset($_GET['timeout']) ? true : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $conn->prepare("SELECT id, full_name, email, password, role FROM users WHERE email = ? AND is_active = 1");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email']     = $user['email'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['last_activity'] = time();
            redirectToDashboard();
        } else {
            $error = 'Invalid email or password. Please try again.';
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — MONTREAL HOTEL</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="login-page">
    <div class="login-card">
        <div class="login-logo">
            <div class="logo-icon">🏨</div>
            <h1>MONTREAL</h1>
            <p>Hotel Management System</p>
        </div>

        <?php if ($timeout): ?>
            <div class="alert alert-warning">⏱ Session expired due to inactivity. Please log in again.</div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">⚠️ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <div class="form-group">
                <label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-control"
                       placeholder="your@email.com"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       required autofocus>
            </div>

            <div class="form-group">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control"
                       placeholder="••••••••" required>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="width:100%; justify-content:center; margin-top:8px;">
                🔐 Sign In
            </button>
        </form>

        <div class="divider"></div>

        <div style="font-size:12px; color:var(--text-muted); text-align:center; line-height:1.8;">
            <strong style="color:var(--text-secondary);">Demo Credentials</strong><br>
            Admin: admin@hotel.com<br>
            Reception: reception@hotel.com<br>
            Housekeeping: housekeeping@hotel.com<br>
            <em>Password: password</em>
        </div>
    </div>
</div>
</body>
</html>
