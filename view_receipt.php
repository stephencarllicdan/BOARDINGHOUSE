
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$receipt_id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

if ($receipt_id <= 0) {
    die("Invalid receipt ID.");
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}

function monthLabel($date) {
    if (!$date) {
        return "N/A";
    }

    $timestamp = strtotime($date);
    return $timestamp ? date("F Y", $timestamp) : "N/A";
}

function safeDate($date) {
    if (!$date) {
        return "N/A";
    }

    $timestamp = strtotime($date);
    return $timestamp ? date("F d, Y", $timestamp) : "N/A";
}

/* GET RECEIPT DETAILS */
$sql = "SELECT
            r.receipt_id,
            r.receipt_number,
            r.issued_at,
            p.payment_id,
            p.payment_date,
            p.amount,
            p.rent_amount,
            p.payment_for,
            p.payment_method,
            p.reference_number,
            p.remarks,
            t.first_name,
            t.last_name,
            t.contact_number,
            t.email,
            t.address,
            rm.room_number,
            a.full_name AS received_by
        FROM receipts r
        INNER JOIN payments p ON r.payment_id = p.payment_id
        INNER JOIN rental_contracts rc ON p.contract_id = rc.contract_id
        INNER JOIN tenants t ON rc.tenant_id = t.tenant_id
        INNER JOIN rooms rm ON rc.room_id = rm.room_id
        LEFT JOIN admin_users a ON r.received_by = a.admin_id
        WHERE r.receipt_id = ?";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Unable to load receipt.");
}

$stmt->bind_param("i", $receipt_id);
$stmt->execute();

$receipt = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$receipt) {
    die("Receipt not found.");
}

/* GET UTILITY BILLS */
$billSql = "SELECT
                ub.bill_type,
                ub.billing_month,
                ub.consumption,
                pub.amount_paid
            FROM payment_utility_bills pub
            INNER JOIN utility_bills ub ON pub.bill_id = ub.bill_id
            WHERE pub.payment_id = ?
            ORDER BY ub.bill_type ASC, ub.billing_month ASC";

$billStmt = $conn->prepare($billSql);

if (!$billStmt) {
    die("Unable to load payment breakdown.");
}

$billStmt->bind_param("i", $receipt["payment_id"]);
$billStmt->execute();

$billResult = $billStmt->get_result();

$utilityBills = [];

while ($bill = $billResult->fetch_assoc()) {
    $utilityBills[] = $bill;
}

$billStmt->close();

/* TOTALS */
$rentAmount = (float)($receipt["rent_amount"] ?? 0);
$totalAmount = (float)$receipt["amount"];

/* SUPPORT OLD PAYMENTS */
if ($rentAmount == 0 && empty($utilityBills) && $totalAmount > 0) {
    $rentAmount = $totalAmount;
}

$paymentMonth = monthLabel($receipt["payment_date"]);
$issuedDate = safeDate($receipt["issued_at"]);
$paymentDate = safeDate($receipt["payment_date"]);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>View Receipt - <?= e($receipt["receipt_number"]) ?></title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 30px 15px;
    font-family: Arial, sans-serif;
    background: #f5f1e8;
    color: #493b2f;
}

.actions {
    display: flex;
    justify-content: center;
    margin-bottom: 25px;
}

.btn {
    display: inline-block;
    padding: 11px 18px;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
    cursor: pointer;
    transition: 0.2s;
}

.btn-secondary {
    background: #e8e0d3;
    color: #493b2f;
}

.btn-secondary:hover {
    background: #d9cfbf;
}

.receipt {
    width: 700px;
    max-width: 100%;
    margin: auto;
    padding: 45px;
    background: #fffefa;
    border: 1px solid #e8e0d3;
    border-radius: 14px;
    box-shadow: 0 5px 20px rgba(73, 59, 47, 0.07);
}

.receipt-header {
    text-align: center;
    border-bottom: 2px solid #77815a;
    padding-bottom: 22px;
    margin-bottom: 25px;
}

.house-icon {
    width: 48px;
    height: 48px;
    margin-bottom: 10px;
    color: #77815a;
}

.receipt-header h1 {
    color: #493b2f;
    font-size: 25px;
    letter-spacing: 1px;
    margin: 0 0 8px;
}

.receipt-header p {
    color: #8b8175;
    font-size: 13px;
    margin: 5px 0;
}

.receipt-title {
    text-align: center;
    color: #626d49;
    font-size: 21px;
    font-weight: bold;
    letter-spacing: 1.5px;
    margin: 25px 0;
}

.receipt-number {
    text-align: center;
    margin-bottom: 28px;
}

.receipt-number span {
    display: inline-block;
    padding: 9px 17px;
    background: #edf0e6;
    color: #626d49;
    border: 1px solid #dce2d1;
    border-radius: 7px;
    font-size: 13px;
    font-weight: bold;
}

.section {
    margin-bottom: 26px;
}

.section-title {
    font-size: 13px;
    font-weight: bold;
    color: #626d49;
    text-transform: uppercase;
    letter-spacing: 0.7px;
    padding-bottom: 10px;
    border-bottom: 1px solid #e8e0d3;
    margin-bottom: 12px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 20px;
    padding: 10px 0;
    font-size: 13px;
    border-bottom: 1px solid #f0ece4;
}

.detail-label {
    color: #8b8175;
    font-weight: 600;
    min-width: 135px;
}

.detail-value {
    color: #493b2f;
    text-align: right;
    overflow-wrap: anywhere;
}

.bill-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.bill-table th,
.bill-table td {
    padding: 12px 8px;
    border-bottom: 1px solid #f0ece4;
    text-align: left;
}

.bill-table th {
    color: #626d49;
    background: #edf0e6;
    font-size: 11px;
    text-transform: uppercase;
}

.bill-table td:last-child,
.bill-table th:last-child {
    text-align: right;
}

.bill-table tfoot td {
    font-weight: bold;
    color: #493b2f;
    border-top: 1px solid #dce2d1;
}

.amount-box {
    background: #edf0e6;
    border: 1px solid #dce2d1;
    border-radius: 11px;
    padding: 24px;
    text-align: center;
    margin: 30px 0;
}

.amount-label {
    color: #665748;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 9px;
    letter-spacing: 0.5px;
}

.amount-value {
    color: #626d49;
    font-size: 31px;
    font-weight: bold;
}

.thank-you {
    text-align: center;
    color: #665748;
    font-size: 14px;
    margin: 28px 0 40px;
}

.footer {
    display: flex;
    justify-content: space-between;
    gap: 30px;
    margin-top: 55px;
}

.signature {
    width: 50%;
    text-align: center;
    padding-top: 10px;
    border-top: 1px solid #8b8175;
    font-size: 12px;
    color: #8b8175;
}

.signature strong {
    display: block;
    color: #493b2f;
    margin-bottom: 5px;
}

.receipt-footer {
    text-align: center;
    margin-top: 35px;
    padding-top: 16px;
    border-top: 1px solid #e8e0d3;
    color: #a39a8f;
    font-size: 11px;
    line-height: 1.7;
}

@media (max-width: 600px) {
    body {
        padding: 15px 8px;
    }

    .receipt {
        padding: 25px 18px;
    }

    .detail-row {
        flex-direction: column;
        gap: 5px;
    }

    .detail-value {
        text-align: left;
    }

    .footer {
        gap: 15px;
    }

    .amount-value {
        font-size: 25px;
    }

    .bill-table {
        font-size: 11px;
    }

    .bill-table th,
    .bill-table td {
        padding: 9px 5px;
    }
}
</style>
</head>

<body>

<div class="actions">
    <a href="receipts.php" class="btn btn-secondary">
        ← Back to Receipts
    </a>
</div>

<div class="receipt">

    <div class="receipt-header">
        <svg class="house-icon" viewBox="0 0 24 24"
             fill="none" stroke="currentColor"
             stroke-width="1.7" stroke-linecap="round"
             stroke-linejoin="round">
            <path d="m3 10 9-7 9 7"/>
            <path d="M5 9v12h14V9"/>
            <path d="M9 21v-7h6v7"/>
        </svg>

        <h1>BOARDING HOUSE</h1>
        <p>Room and Tenant Management System</p>
        <p>Payment Record</p>
    </div>

    <div class="receipt-title">PAYMENT RECEIPT</div>

    <div class="receipt-number">
        <span>
            RECEIPT NO.: <?= e($receipt["receipt_number"]) ?>
        </span>
    </div>

    <div class="section">
        <div class="section-title">Receipt Information</div>

        <div class="detail-row">
            <span class="detail-label">Issued Date</span>
            <span class="detail-value"><?= e($issuedDate) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Payment Date</span>
            <span class="detail-value"><?= e($paymentDate) ?></span>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Tenant Information</div>

        <div class="detail-row">
            <span class="detail-label">Received From</span>
            <span class="detail-value">
                <?= e($receipt["first_name"] . " " . $receipt["last_name"]) ?>
            </span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Email Address</span>
            <span class="detail-value"><?= e($receipt["email"] ?: "N/A") ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Contact Number</span>
            <span class="detail-value"><?= e($receipt["contact_number"] ?: "N/A") ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Address</span>
            <span class="detail-value"><?= e($receipt["address"] ?: "N/A") ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Room Number</span>
            <span class="detail-value"><?= e($receipt["room_number"]) ?></span>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Payment Information</div>

        <div class="detail-row">
            <span class="detail-label">Payment For</span>
            <span class="detail-value"><?= e($receipt["payment_for"]) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Payment Method</span>
            <span class="detail-value"><?= e($receipt["payment_method"]) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Reference Number</span>
            <span class="detail-value"><?= e($receipt["reference_number"] ?: "N/A") ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Remarks</span>
            <span class="detail-value"><?= e($receipt["remarks"] ?: "N/A") ?></span>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Payment Breakdown</div>

        <table class="bill-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Billing Month</th>
                    <th>Amount</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($rentAmount > 0): ?>
                <tr>
                    <td>Room Rent</td>
                    <td><?= e($paymentMonth) ?></td>
                    <td><?= peso($rentAmount) ?></td>
                </tr>
                <?php endif; ?>

                <?php foreach ($utilityBills as $bill): ?>
                <tr>
                    <td>
                        <?= e($bill["bill_type"]) ?>

                        <?php if ($bill["consumption"] !== null): ?>
                            <br>
                            <small>
                                <?= e(number_format((float)$bill["consumption"], 2)) ?>
                                <?= $bill["bill_type"] === "Electricity" ? "kWh" : ($bill["bill_type"] === "Water" ? "m³" : "") ?>
                            </small>
                        <?php endif; ?>
                    </td>

                    <td><?= e(monthLabel($bill["billing_month"])) ?></td>
                    <td><?= peso($bill["amount_paid"]) ?></td>
                </tr>
                <?php endforeach; ?>

                <?php if ($rentAmount <= 0 && empty($utilityBills)): ?>
                <tr>
                    <td>Payment Amount</td>
                    <td><?= e($paymentMonth) ?></td>
                    <td><?= peso($totalAmount) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>

            <tfoot>
                <tr>
                    <td colspan="2">Total Amount</td>
                    <td><?= peso($totalAmount) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="amount-box">
        <div class="amount-label">TOTAL AMOUNT PAID</div>
        <div class="amount-value"><?= peso($totalAmount) ?></div>
    </div>

    <div class="thank-you">
        Thank you for your payment!
    </div>

    <div class="footer">
        <div class="signature">
            <strong>Tenant's Signature</strong>
            Signature
        </div>

        <div class="signature">
            <strong><?= e($receipt["received_by"] ?? "Administrator") ?></strong>
            Received By
        </div>
    </div>

    <div class="receipt-footer">
        Boarding House Room and Tenant Management System
        <br>
        This receipt was generated electronically.
        <br>
        Please keep this receipt for your records.
    </div>

</div>

</body>
</html>
