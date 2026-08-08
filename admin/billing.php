<?php
// ============================================================
// ADMIN - BILLING & PAYMENT
// ============================================================
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireRole('admin');

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'generate_bill') {
        $res_id     = (int)($_POST['res_id'] ?? 0);
        $service_ids= $_POST['service_ids'] ?? [];
        $qty        = $_POST['quantities'] ?? [];

        // Get reservation details
        $rs = $conn->prepare("
            SELECT r.*, rm.id as rm_id, rt.base_price, r.check_in_date, r.check_out_date
            FROM reservations r
            JOIN rooms rm ON r.room_id=rm.id
            JOIN room_types rt ON rm.room_type_id=rt.id
            WHERE r.id=?
        ");
        $rs->bind_param('i', $res_id);
        $rs->execute();
        $res = $rs->get_result()->fetch_assoc();

        if (!$res) { $error = "Reservation not found."; }
        else {
            // Check not already billed
            $bc = $conn->prepare("SELECT id FROM billing WHERE reservation_id=?");
            $bc->bind_param('i', $res_id);
            $bc->execute();
            if ($bc->get_result()->num_rows > 0) {
                $error = "Bill already generated for this reservation.";
            } else {
                $nights = max(1, (strtotime($res['check_out_date']) - strtotime($res['check_in_date'])) / 86400);
                $room_charges = $res['base_price'] * $nights;
                $service_total = 0;

                // Calculate services
                $svc_data = [];
                foreach ($service_ids as $i => $sid) {
                    $sid = (int)$sid; $q = max(1,(int)($qty[$i] ?? 1));
                    $sr = $conn->prepare("SELECT price FROM additional_services WHERE id=?");
                    $sr->bind_param('i', $sid); $sr->execute();
                    $srow = $sr->get_result()->fetch_assoc();
                    if ($srow) { $svc_data[] = ['id'=>$sid,'qty'=>$q,'price'=>$srow['price']]; $service_total += $srow['price']*$q; }
                }

                $tax = ($room_charges + $service_total) * 0.16; // 16% VAT
                $total = $room_charges + $service_total + $tax;
                $inv = generateInvoiceNumber();
                $uid = $_SESSION['user_id'];

                $bi = $conn->prepare("INSERT INTO billing (invoice_number,reservation_id,room_charges,service_charges,tax_amount,total_amount,generated_by) VALUES (?,?,?,?,?,?,?)");
                $bi->bind_param('sidddddi',$inv,$res_id,$room_charges,$service_total,$tax,$total,$uid);

                // Fix bind - use correct types
                $bi = $conn->prepare("INSERT INTO billing (invoice_number,reservation_id,room_charges,service_charges,tax_amount,total_amount,generated_by) VALUES (?,?,?,?,?,?,?)");
                $bi->bind_param('sidddd i',$inv,$res_id,$room_charges,$service_total,$tax,$total,$uid);

                $bi = $conn->prepare("INSERT INTO billing (invoice_number, reservation_id, room_charges, service_charges, tax_amount, total_amount, generated_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $bi->bind_param('siidddi', $inv, $res_id, $room_charges, $service_total, $tax, $total, $uid);
                if ($bi->execute()) {
                    $bill_id = $conn->insert_id;
                    foreach ($svc_data as $sd) {
                        $si = $conn->prepare("INSERT INTO billing_services (billing_id,service_id,quantity,unit_price) VALUES (?,?,?,?)");
                        $si->bind_param('iiid', $bill_id, $sd['id'], $sd['qty'], $sd['price']);
                        $si->execute();
                    }
                    $success = "Bill generated! Invoice: <strong>$inv</strong> | Total: <strong>" . formatCurrency($total) . "</strong>";
                } else { $error = "Failed to generate bill."; }
            }
        }

    } elseif ($action === 'process_payment') {
        $bill_id   = (int)($_POST['bill_id'] ?? 0);
        $amount    = (float)($_POST['amount_paid'] ?? 0);
        $method    = sanitize($_POST['payment_method'] ?? 'cash');

        $bi = $conn->prepare("SELECT total_amount, amount_paid, reservation_id FROM billing WHERE id=?");
        $bi->bind_param('i', $bill_id); $bi->execute();
        $bill = $bi->get_result()->fetch_assoc();

        if (!$bill) { $error = "Bill not found."; }
        elseif ($amount < $bill['total_amount']) {
            $error = "Please complete full payment before check-out. Total due: " . formatCurrency($bill['total_amount']);
        } else {
            $status = 'paid';
            $up = $conn->prepare("UPDATE billing SET amount_paid=?, payment_method=?, payment_status=?, paid_at=NOW() WHERE id=?");
            $up->bind_param('dssi', $amount, $method, $status, $bill_id);
            if ($up->execute()) {
                // Update room status
                $ru = $conn->prepare("UPDATE rooms r JOIN reservations res ON res.room_id=r.id SET r.status='cleaning', res.status='checked_out' WHERE res.id=?");
                $ru->bind_param('i', $bill['reservation_id']);
                $ru->execute();
                // Create housekeeping task
                $room_r = $conn->prepare("SELECT room_id FROM reservations WHERE id=?");
                $room_r->bind_param('i', $bill['reservation_id']); $room_r->execute();
                $room_row = $room_r->get_result()->fetch_assoc();
                if ($room_row) {
                    $ht = $conn->prepare("INSERT INTO housekeeping_tasks (room_id, task_type, priority, status) VALUES (?, 'cleaning', 'high', 'pending')");
                    $ht->bind_param('i', $room_row['room_id']); $ht->execute();
                }
                $success = "Payment of " . formatCurrency($amount) . " recorded. Room updated for cleaning.";
            } else { $error = "Payment processing failed."; }
        }
    }
}

// Fetch bills
$bills = $conn->query("
    SELECT b.*, r.booking_ref, g.full_name, rm.room_number
    FROM billing b
    JOIN reservations r ON b.reservation_id=r.id
    JOIN guests g ON r.guest_id=g.id
    JOIN rooms rm ON r.room_id=rm.id
    ORDER BY b.created_at DESC
");

// Reservations eligible for billing (checked_in, no bill yet)
$billable = $conn->query("
    SELECT r.id, r.booking_ref, g.full_name, rm.room_number, r.check_in_date, r.check_out_date
    FROM reservations r
    JOIN guests g ON r.guest_id=g.id
    JOIN rooms rm ON r.room_id=rm.id
    WHERE r.status='checked_in'
    AND r.id NOT IN (SELECT reservation_id FROM billing)
    ORDER BY r.check_in_date
");
$billable_list = [];
while ($b = $billable->fetch_assoc()) $billable_list[] = $b;

// Services
$services = $conn->query("SELECT * FROM additional_services ORDER BY service_name");
$svc_list = [];
while ($s = $services->fetch_assoc()) $svc_list[] = $s;

// Bills awaiting payment
$unpaid = $conn->query("
    SELECT b.id, b.invoice_number, b.total_amount, b.amount_paid, b.payment_status, g.full_name, rm.room_number
    FROM billing b
    JOIN reservations r ON b.reservation_id=r.id
    JOIN guests g ON r.guest_id=g.id
    JOIN rooms rm ON r.room_id=rm.id
    WHERE b.payment_status != 'paid'
    ORDER BY b.created_at DESC
");
$unpaid_list = [];
while ($u = $unpaid->fetch_assoc()) $unpaid_list[] = $u;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing — HotelMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="topbar"><div class="topbar-title">Billing & Payments</div></div>
        <div class="page-content">

            <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>

            <div class="page-header">
                <div><h2>Billing & Payments</h2><p>Generate invoices and process payments</p></div>
                <div style="display:flex;gap:10px">
                    <?php if ($billable_list): ?>
                    <button class="btn btn-primary" onclick="openModal('genBillModal')">🧾 Generate Bill</button>
                    <?php endif; ?>
                    <?php if ($unpaid_list): ?>
                    <button class="btn btn-success" onclick="openModal('payModal')">💳 Process Payment</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Invoice #</th><th>Guest</th><th>Room</th>
                            <th>Room Charges</th><th>Services</th><th>Tax (16%)</th>
                            <th>Total</th><th>Status</th><th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($bill = $bills->fetch_assoc()): ?>
                        <tr>
                            <td><code style="color:var(--gold);font-size:12px"><?= $bill['invoice_number'] ?></code></td>
                            <td><?= htmlspecialchars($bill['full_name']) ?></td>
                            <td>Room <?= $bill['room_number'] ?></td>
                            <td><?= formatCurrency($bill['room_charges']) ?></td>
                            <td><?= formatCurrency($bill['service_charges']) ?></td>
                            <td><?= formatCurrency($bill['tax_amount']) ?></td>
                            <td><strong style="color:var(--gold)"><?= formatCurrency($bill['total_amount']) ?></strong></td>
                            <td>
                                <?php if ($bill['payment_status']==='paid'): ?>
                                <span class="badge badge-available">Paid</span>
                                <?php elseif ($bill['payment_status']==='partial'): ?>
                                <span class="badge badge-cleaning">Partial</span>
                                <?php else: ?>
                                <span class="badge badge-occupied">Unpaid</span>
                                <?php endif; ?>
                            </td>
                            <td><?= date('M d, Y', strtotime($bill['created_at'])) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<!-- Generate Bill Modal -->
<div class="modal-overlay" id="genBillModal">
    <div class="modal" style="max-width:640px">
        <div class="modal-header">
            <div class="modal-title">🧾 Generate Bill</div>
            <div class="modal-close" onclick="closeModal('genBillModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="generate_bill">
            <div class="form-group">
                <label class="form-label">Select Reservation (Checked-In Guests) *</label>
                <select name="res_id" class="form-control" required>
                    <option value="">Choose a reservation...</option>
                    <?php foreach ($billable_list as $bl): ?>
                    <option value="<?= $bl['id'] ?>">
                        <?= $bl['booking_ref'] ?> — <?= htmlspecialchars($bl['full_name']) ?> (Room <?= $bl['room_number'] ?>)
                        | <?= date('M d', strtotime($bl['check_in_date'])) ?> – <?= date('M d, Y', strtotime($bl['check_out_date'])) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Additional Services (Optional)</label>
                <?php foreach ($svc_list as $svc): ?>
                <div style="display:flex;align-items:center;gap:12px;padding:8px;background:var(--bg-input);border-radius:8px;margin-bottom:6px">
                    <input type="checkbox" name="service_ids[]" value="<?= $svc['id'] ?>" id="svc_<?= $svc['id'] ?>" style="width:16px;height:16px;cursor:pointer">
                    <label for="svc_<?= $svc['id'] ?>" style="flex:1;font-size:13px;cursor:pointer">
                        <?= htmlspecialchars($svc['service_name']) ?>
                        <span style="color:var(--text-muted)"> — <?= formatCurrency($svc['price']) ?></span>
                    </label>
                    <input type="number" name="quantities[]" value="1" min="1" max="20" style="width:60px" class="form-control">
                </div>
                <?php endforeach; ?>
            </div>
            <div class="alert alert-info" style="font-size:13px">ℹ️ Room charges are calculated automatically based on nightly rate × number of nights. 16% VAT is applied.</div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('genBillModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">🧾 Generate Bill</button>
            </div>
        </form>
    </div>
</div>

<!-- Process Payment Modal -->
<div class="modal-overlay" id="payModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">💳 Process Payment</div>
            <div class="modal-close" onclick="closeModal('payModal')">✕</div>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="process_payment">
            <div class="form-group">
                <label class="form-label">Select Bill *</label>
                <select name="bill_id" class="form-control" required id="bill_select" onchange="updateTotal(this)">
                    <option value="">Choose a bill...</option>
                    <?php foreach ($unpaid_list as $ul): ?>
                    <option value="<?= $ul['id'] ?>" data-total="<?= $ul['total_amount'] ?>">
                        <?= $ul['invoice_number'] ?> — <?= htmlspecialchars($ul['full_name']) ?> (Room <?= $ul['room_number'] ?>) | Due: <?= formatCurrency($ul['total_amount']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Amount to Pay (KES) *</label>
                <input type="number" name="amount_paid" id="pay_amount" class="form-control" step="0.01" min="0" required placeholder="0.00">
            </div>
            <div class="form-group">
                <label class="form-label">Payment Method</label>
                <select name="payment_method" class="form-control">
                    <option value="cash">💵 Cash</option>
                    <option value="card">💳 Card</option>
                    <option value="mobile_money">📱 Mobile Money (M-Pesa)</option>
                    <option value="bank_transfer">🏦 Bank Transfer</option>
                </select>
            </div>
            <div class="alert alert-warning" style="font-size:13px">⚠️ Full payment is required to complete check-out. Guest room will be marked for cleaning.</div>
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" class="btn btn-secondary" onclick="closeModal('payModal')">Cancel</button>
                <button type="submit" class="btn btn-success">💳 Process Payment</button>
            </div>
        </form>
    </div>
</div>

<script src="../js/main.js"></script>
<script>
function updateTotal(sel) {
    const opt = sel.options[sel.selectedIndex];
    const total = opt.dataset.total || '';
    document.getElementById('pay_amount').value = total;
}
</script>
</body>
</html>
