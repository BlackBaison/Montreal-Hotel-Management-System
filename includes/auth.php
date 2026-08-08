<?php
// ============================================================
// AUTH HELPER
// Handles session management and role-based access control
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Session timeout: 15 minutes of inactivity
define('SESSION_TIMEOUT', 900);

/**
 * Check if user is logged in; redirect to login if not.
 */
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . getBaseUrl() . '/index.php');
        exit();
    }
    // Check session timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        header('Location: ' . getBaseUrl() . '/index.php?timeout=1');
        exit();
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Require a specific role. Redirect to dashboard if unauthorized.
 */
function requireRole($allowedRoles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$allowedRoles)) {
        redirectToDashboard();
    }
}

/**
 * Redirect user to their role-specific dashboard.
 */
function redirectToDashboard() {
    $base = getBaseUrl();
    switch ($_SESSION['role']) {
        case 'admin':
            header("Location: $base/admin/dashboard.php");
            break;
        case 'receptionist':
            header("Location: $base/receptionist/dashboard.php");
            break;
        case 'housekeeping':
            header("Location: $base/housekeeping/dashboard.php");
            break;
        default:
            header("Location: $base/index.php");
    }
    exit();
}

/**
 * Get base URL dynamically.
 */
function getBaseUrl() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $script = dirname($_SERVER['SCRIPT_NAME']);
    // Normalize to project root
    $parts = explode('/', trim($script, '/'));
    // Walk up to find root (where index.php lives)
    $root = '';
    for ($i = 0; $i < count($parts); $i++) {
        if (in_array($parts[$i], ['admin', 'receptionist', 'housekeeping', 'includes'])) {
            break;
        }
        $root .= '/' . $parts[$i];
    }
    return $protocol . '://' . $host . $root;
}

/**
 * Sanitize input to prevent XSS.
 */
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate a unique booking reference.
 */
function generateBookingRef() {
    return 'BK' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));
}

/**
 * Generate a unique invoice number.
 */
function generateInvoiceNumber() {
    return 'INV' . date('Ymd') . rand(100, 999);
}

/**
 * Format currency in KES.
 */
function formatCurrency($amount) {
    return 'KES ' . number_format($amount, 2);
}

/**
 * Get status badge HTML for room status.
 */
function getRoomStatusBadge($status) {
    $badges = [
        'available'   => '<span class="badge badge-available">Available</span>',
        'occupied'    => '<span class="badge badge-occupied">Occupied</span>',
        'cleaning'    => '<span class="badge badge-cleaning">Cleaning</span>',
        'maintenance' => '<span class="badge badge-maintenance">Maintenance</span>',
    ];
    return $badges[$status] ?? '<span class="badge">Unknown</span>';
}

/**
 * Get reservation status badge HTML.
 */
function getReservationStatusBadge($status) {
    $badges = [
        'pending'     => '<span class="badge badge-cleaning">Pending</span>',
        'confirmed'   => '<span class="badge badge-available">Confirmed</span>',
        'checked_in'  => '<span class="badge badge-occupied">Checked In</span>',
        'checked_out' => '<span class="badge badge-maintenance">Checked Out</span>',
        'cancelled'   => '<span class="badge" style="background:#555;">Cancelled</span>',
    ];
    return $badges[$status] ?? '<span class="badge">Unknown</span>';
}
