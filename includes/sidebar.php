<?php
// SIDEBAR PARTIAL
// Renders role-specific navigation

$role = $_SESSION['role'] ?? '';
$name = $_SESSION['full_name'] ?? '';
$initials = implode('', array_map(fn($w) => strtoupper($w[0]), array_slice(explode(' ', $name), 0, 2)));
$currentFile = basename($_SERVER['PHP_SELF']);
$currentDir  = basename(dirname($_SERVER['PHP_SELF']));

$base = '../';
if ($currentDir === 'hotel_system' || $currentDir === '') $base = '';
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <div class="logo-text">HotelMS</div>
        <div class="logo-sub">Management System</div>
    </div>

    <div class="sidebar-user">
        <div class="user-avatar"><?= $initials ?></div>
        <div class="user-info">
            <div class="user-name"><?= htmlspecialchars($name) ?></div>
            <div class="user-role"><?= ucfirst($role) ?></div>
        </div>
    </div>

    <nav class="sidebar-nav">

        <?php if ($role === 'admin'): ?>
        <div class="nav-section-label">Overview</div>
        <a href="<?= $base ?>admin/dashboard.php" class="nav-item <?= ($currentFile === 'dashboard.php' && $currentDir === 'admin') ? 'active' : '' ?>">
         Dashboard
        </a>
        <a href="<?= $base ?>admin/rooms.php" class="nav-item <?= ($currentFile === 'rooms.php') ? 'active' : '' ?>">
         Room Management
        </a>
        <a href="<?= $base ?>admin/users.php" class="nav-item <?= ($currentFile === 'users.php') ? 'active' : '' ?>">
         User Management
        </a>
        <div class="nav-section-label">Operations</div>
        <a href="<?= $base ?>admin/reservations.php" class="nav-item <?= ($currentFile === 'reservations.php') ? 'active' : '' ?>">
         Reservations
        </a>
        <a href="<?= $base ?>admin/guests.php" class="nav-item <?= ($currentFile === 'guests.php') ? 'active' : '' ?>">
         Guests
        </a>
        <a href="<?= $base ?>admin/billing.php" class="nav-item <?= ($currentFile === 'billing.php') ? 'active' : '' ?>">
         Billing
        </a>
        <a href="<?= $base ?>admin/housekeeping.php" class="nav-item <?= ($currentFile === 'housekeeping.php') ? 'active' : '' ?>">
         Housekeeping
        </a>
        <div class="nav-section-label">Reports</div>
        <a href="<?= $base ?>admin/reports.php" class="nav-item <?= ($currentFile === 'reports.php') ? 'active' : '' ?>">
         Reports
        </a>

        <?php elseif ($role === 'receptionist'): ?>
        <div class="nav-section-label">Overview</div>
        <a href="<?= $base ?>receptionist/dashboard.php" class="nav-item <?= ($currentFile === 'dashboard.php') ? 'active' : '' ?>">
        Dashboard
        </a>
        <div class="nav-section-label">Front Desk</div>
        <a href="<?= $base ?>receptionist/reservations.php" class="nav-item <?= ($currentFile === 'reservations.php') ? 'active' : '' ?>">
         Reservations
        </a>
        <a href="<?= $base ?>receptionist/checkin.php" class="nav-item <?= ($currentFile === 'checkin.php') ? 'active' : '' ?>">
         Check-In / Out
        </a>
        <a href="<?= $base ?>receptionist/guests.php" class="nav-item <?= ($currentFile === 'guests.php') ? 'active' : '' ?>">
         Guests
        </a>
        <a href="<?= $base ?>receptionist/billing.php" class="nav-item <?= ($currentFile === 'billing.php') ? 'active' : '' ?>">
         Billing
        </a>
        <a href="<?= $base ?>receptionist/room_status.php" class="nav-item <?= ($currentFile === 'room_status.php') ? 'active' : '' ?>">
         Room Status
        </a>

        <?php elseif ($role === 'housekeeping'): ?>
        <div class="nav-section-label">Housekeeping</div>
        <a href="<?= $base ?>housekeeping/dashboard.php" class="nav-item <?= ($currentFile === 'dashboard.php') ? 'active' : '' ?>">
         Dashboard
        </a>
        <a href="<?= $base ?>housekeeping/tasks.php" class="nav-item <?= ($currentFile === 'tasks.php') ? 'active' : '' ?>">
         My Tasks
        </a>
        <a href="<?= $base ?>housekeeping/room_status.php" class="nav-item <?= ($currentFile === 'room_status.php') ? 'active' : '' ?>">
         Room Status
        </a>
        <?php endif; ?>

    </nav>

    <div class="sidebar-footer">
        <a href="<?= $base ?>logout.php" class="btn-logout">
         Sign Out
        </a>
    </div>
</aside>
