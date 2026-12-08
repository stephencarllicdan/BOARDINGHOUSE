
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: payments.php");
    exit;
}

$payment_id = (int)$_GET["id"];
$error = "";

/* GET PAYMENT DETAILS */
$stmt = $conn->prepare(
    "SELECT
        p.*,
        CONCAT(t.first_name, ' ', t.last_name) AS tenant_name,
        rm.room_number
     FROM payments p
     INNER JOIN rental_contracts rc
        ON p.contract_id = rc.contract_id
     INNER JOIN tenants t
        ON rc.tenant_id = t.tenant_id
     INNER JOIN rooms rm
        ON rc.room_id = rm.room_id
     WHERE p.payment_id = ?"
);

$stmt->bind_param("i", $payment_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: payments.php");
    exit;
}

$payment = $result->fetch_assoc();
$stmt->close();

/* GET UTILITY BILLS INCLUDED IN PAYMENT */
$billStmt = $conn->prepare(
    "SELECT
        ub.bill_type,
        ub.billing_month,
        pub.amount_paid
     FROM payment_utility_bills pub
     INNER JOIN utility_bills ub
        ON pub.bill_id = ub.bill_id
     WHERE pub.payment_id = ?
     ORDER BY ub.bill_type ASC"
);

$billStmt->bind_param("i", $payment_id);
$billStmt->execute();

$billResult = $billStmt->get_result();

$utilityBills = [];
$utilityTotal = 0;

while ($bill = $billResult->fetch_assoc()) {
    $utilityBills[] = $bill;
    $utilityTotal += (float)$bill["amount_paid"];
}

$billStmt->close();

$rentAmount = (float)($payment["rent_amount"] ?? 0);
$totalAmount = (float)$payment["amount"];

/* SUPPORT OLD PAYMENTS */
$isLegacyPayment = (
    $rentAmount == 0 &&
    empty($utilityBills) &&
    $totalAmount > 0
);

if ($isLegacyPayment) {
    $rentAmount = $totalAmount;
}

/* UPDATE PAYMENT DETAILS */
if (isset($_POST["update_payment"])) {

    $payment_date = trim($_POST["payment_date"] ?? "");
    $payment_for = trim($_POST["payment_for"] ?? "");
    $payment_method = trim($_POST["payment_method"] ?? "");
    $reference_number = trim($_POST["reference_number"] ?? "");
    $remarks = trim($_POST["remarks"] ?? "");

    $allowed_methods = [
        "Cash",
        "GCash",
        "Bank Transfer",
        "Other"
    ];

    if (
        $payment_date === "" ||
        $payment_for === "" ||
        !in_array($payment_method, $allowed_methods, true)
    ) {
        $error = "Please enter valid payment information.";
    } else {

        $stmt = $conn->prepare(
            "UPDATE payments
             SET payment_date = ?,
                 payment_for = ?,
                 payment_method = ?,
                 reference_number = ?,
                 remarks = ?
             WHERE payment_id = ?"
        );

        $stmt->bind_param(
            "sssssi",
            $payment_date,
            $payment_for,
            $payment_method,
            $reference_number,
            $remarks,
            $payment_id
        );

        if ($stmt->execute()) {
            $stmt->close();

            header("Location: payments.php?message=updated");
            exit;
        } else {
            $error = "Unable to update payment.";
            $stmt->close();
        }
    }

    // Keep entered values if validation fails
    $payment["payment_date"] = $payment_date;
    $payment["payment_for"] = $payment_for;
    $payment["payment_method"] = $payment_method;
    $payment["reference_number"] = $reference_number;
    $payment["remarks"] = $remarks;
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Payment</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f5f1e8;
    color: #493b2f;
    padding: 30px;
}

.container {
    max-width: 760px;
    margin: 0 auto;
}

.page-header {
    margin-bottom: 25px;
}

.page-header h2 {
    font-size: 25px;
    margin-bottom: 7px;
}

.page-header p {
    color: #8b8175;
    font-size: 14px;
}

.card {
    background: #fffefa;
    padding: 30px;
    border: 1px solid #e8e0d3;
    border-radius: 15px;
    box-shadow: 0 5px 18px rgba(73, 59, 47, 0.05);
    margin-bottom: 20px;
}

.card-title {
    font-size: 19px;
    margin-bottom: 8px;
}

.card-description {
    color: #8b8175;
    font-size: 13px;
    margin-bottom: 25px;
}

.payment-info {
    background: #edf0e6;
    border: 1px solid #dce2d0;
    padding: 16px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.payment-info small {
    display: block;
    color: #77815a;
    font-size: 12px;
    margin-bottom: 6px;
    font-weight: 600;
}

.payment-info strong {
    color: #626d49;
    font-size: 16px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 11px 0;
    border-bottom: 1px solid #e5e9dc;
    font-size: 13px;
}

.info-row span:first-child {
    color: #8b8175;
}

.info-row strong {
    text-align: right;
}

.bill-list {
    border: 1px solid #e8e0d3;
    border-radius: 9px;
    overflow: hidden;
    margin-top: 10px;
}

.bill-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 13px;
    border-bottom: 1px solid #eee9e0;
    font-size: 13px;
}

.bill-row:last-child {
    border-bottom: none;
}

.bill-row small {
    display: block;
    color: #8b8175;
    margin-top: 5px;
}

.bill-row strong {
    color: #626d49;
    white-space: nowrap;
}

.total-box {
    background: #edf0e6;
    border: 1px solid #dce2d0;
    padding: 17px;
    border-radius: 10px;
    margin-top: 18px;
}

.total-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin: 8px 0;
    font-size: 14px;
}

.total-final {
    border-top: 1px solid #dce2d0;
    padding-top: 13px;
    margin-top: 13px;
    font-size: 19px;
    font-weight: bold;
    color: #626d49;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.form-group {
    margin-bottom: 5px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 8px;
}

input, select {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #e2d9cb;
    border-radius: 9px;
    font-size: 14px;
    color: #493b2f;
    background: #fffefa;
    outline: none;
    font-family: Arial, sans-serif;
}

input:focus, select:focus {
    border-color: #77815a;
    box-shadow: 0 0 0 3px rgba(119,129,90,.12);
}

.readonly-note {
    font-size: 12px;
    color: #77815a;
    margin-top: 8px;
    line-height: 1.5;
}

.error {
    background: #f8e9e5;
    color: #a34839;
    border: 1px solid #edcfc7;
    padding: 13px 15px;
    border-radius: 9px;
    font-size: 13px;
    margin-bottom: 20px;
}

.button-group {
    display: flex;
    gap: 12px;
    margin-top: 28px;
    flex-wrap: wrap;
}

button, .btn {
    display: inline-block;
    padding: 12px 21px;
    border: none;
    border-radius: 9px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    text-align: center;
}

button {
    background: #77815a;
    color: white;
}

button:hover {
    background: #626d49;
}

.btn-back {
    background: #eee9df;
    color: #62574a;
}

@media(max-width:600px) {
    body {
        padding: 18px;
    }

    .card {
        padding: 22px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .button-group {
        flex-direction: column;
    }

    button, .btn {
        width: 100%;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <h2>Edit Payment</h2>
        <p>Update payment details while preserving its itemized breakdown.</p>
    </div>

    <!-- PAYMENT BREAKDOWN -->
    <div class="card">

        <h3 class="card-title">Payment Summary</h3>

        <p class="card-description">
            Review the original rent and utility bills included in this payment.
        </p>

        <div class="payment-info">
            <small>Payment ID</small>
            <strong>#<?= (int)$payment_id ?></strong>
        </div>

        <div class="info-row">
            <span>Tenant</span>
            <strong><?= htmlspecialchars($payment["tenant_name"]) ?></strong>
        </div>

        <div class="info-row">
            <span>Room</span>
            <strong><?= htmlspecialchars($payment["room_number"]) ?></strong>
        </div>

        <div class="info-row">
            <span>Monthly Rent</span>
            <strong><?= peso($rentAmount) ?></strong>
        </div>

        <div class="bill-list">

            <?php if (!empty($utilityBills)): ?>

                <?php foreach ($utilityBills as $bill): ?>
                <div class="bill-row">
                    <div>
                        <strong><?= htmlspecialchars($bill["bill_type"]) ?></strong>
                        <small>
                            Billing Month:
                            <?= htmlspecialchars(date(
                                "F Y",
                                strtotime($bill["billing_month"])
                            )) ?>
                        </small>
                    </div>

                    <strong><?= peso($bill["amount_paid"]) ?></strong>
                </div>
                <?php endforeach; ?>

            <?php else: ?>

                <div class="bill-row">
                    <span>No utility bills included.</span>
                    <strong>₱0.00</strong>
                </div>

            <?php endif; ?>

        </div>

        <div class="total-box">

            <div class="total-row">
                <span>Rent</span>
                <strong><?= peso($rentAmount) ?></strong>
            </div>

            <div class="total-row">
                <span>Utility Bills</span>
                <strong><?= peso($utilityTotal) ?></strong>
            </div>

            <div class="total-row total-final">
                <span>Total Paid</span>
                <strong><?= peso($totalAmount) ?></strong>
            </div>

        </div>

        <p class="readonly-note">
            The original rent, selected utility bills, and total amount
            are protected from manual changes.
        </p>

    </div>

    <!-- EDIT PAYMENT DETAILS -->
    <div class="card">

        <h3 class="card-title">Payment Information</h3>

        <p class="card-description">
            Update the payment date, method, and other details.
        </p>

        <?php if ($error !== ""): ?>
            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Payment Date</label>

                    <input
                        type="date"
                        name="payment_date"
                        value="<?= htmlspecialchars($payment["payment_date"]) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Payment Method</label>

                    <select name="payment_method" required>
                        <?php
                        $methods = [
                            "Cash",
                            "GCash",
                            "Bank Transfer",
                            "Other"
                        ];

                        foreach ($methods as $method):
                        ?>
                            <option
                                value="<?= htmlspecialchars($method) ?>"
                                <?= ($payment["payment_method"] === $method)
                                    ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($method) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group full">
                    <label>Payment For</label>

                    <input
                        type="text"
                        name="payment_for"
                        placeholder="Enter payment description"
                        value="<?= htmlspecialchars($payment["payment_for"]) ?>"
                        required
                    >
                </div>

                <div class="form-group full">
                    <label>Reference Number (Optional)</label>

                    <input
                        type="text"
                        name="reference_number"
                        placeholder="Enter reference number"
                        value="<?= htmlspecialchars($payment["reference_number"] ?? "") ?>"
                    >
                </div>

                <div class="form-group full">
                    <label>Remarks (Optional)</label>

                    <input
                        type="text"
                        name="remarks"
                        placeholder="Enter additional remarks"
                        value="<?= htmlspecialchars($payment["remarks"] ?? "") ?>"
                    >
                </div>

            </div>

            <div class="button-group">

                <button type="submit" name="update_payment">
                    Update Payment
                </button>

                <a href="payments.php" class="btn btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>
