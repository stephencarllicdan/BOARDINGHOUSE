
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

// Validate bill ID
if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: utility_bills.php");
    exit;
}

$bill_id = (int) $_GET["id"];

// Get bill details, tenant, and room
$stmt = $conn->prepare(
    "SELECT ub.*,
            t.first_name,
            t.last_name,
            rm.room_number,
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM payment_utility_bills pub
                    WHERE pub.bill_id = ub.bill_id
                ) THEN 1
                ELSE 0
            END AS has_payment
     FROM utility_bills ub
     INNER JOIN rental_contracts rc
        ON ub.contract_id = rc.contract_id
     INNER JOIN tenants t
        ON rc.tenant_id = t.tenant_id
     INNER JOIN rooms rm
        ON rc.room_id = rm.room_id
     WHERE ub.bill_id = ?"
);

$stmt->bind_param("i", $bill_id);
$stmt->execute();

$bill = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$bill) {
    header("Location: utility_bills.php");
    exit;
}

// Automatically update overdue status
if (
    $bill["status"] === "Unpaid" &&
    !empty($bill["due_date"]) &&
    $bill["due_date"] < date("Y-m-d")
) {
    $stmt = $conn->prepare(
        "UPDATE utility_bills
         SET status = 'Overdue'
         WHERE bill_id = ? AND status = 'Unpaid'"
    );

    $stmt->bind_param("i", $bill_id);
    $stmt->execute();
    $stmt->close();

    $bill["status"] = "Overdue";
}

$has_payment = (int) $bill["has_payment"] === 1;

// Update bill
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if ($has_payment || $bill["status"] === "Paid") {
        $error = "This bill is already paid or included in a payment. Its details can no longer be changed.";
    } else {
        $bill_type = trim($_POST["bill_type"] ?? "");
        $billing_month = trim($_POST["billing_month"] ?? "");
        $amount = (float) ($_POST["amount"] ?? 0);
        $due_date = trim($_POST["due_date"] ?? "");

        $allowed_types = [
            "Electricity",
            "Water",
            "Internet",
            "Other"
        ];

        if (
            !in_array($bill_type, $allowed_types, true) ||
            $billing_month === "" ||
            $due_date === "" ||
            $amount <= 0
        ) {
            $error = "Please enter valid utility bill information.";
        } elseif ($due_date < $billing_month . "-01") {
            $error = "The due date cannot be earlier than the billing month.";
        } else {
            // Determine status automatically
            $new_status = (
                $due_date < date("Y-m-d")
            ) ? "Overdue" : "Unpaid";

            $stmt = $conn->prepare(
                "UPDATE utility_bills
                 SET bill_type = ?,
                     billing_month = ?,
                     amount = ?,
                     due_date = ?,
                     status = ?
                 WHERE bill_id = ?
                   AND status IN ('Unpaid', 'Overdue')
                   AND NOT EXISTS (
                       SELECT 1
                       FROM payment_utility_bills
                       WHERE payment_utility_bills.bill_id = utility_bills.bill_id
                   )"
            );

            $stmt->bind_param(
                "ssdssi",
                $bill_type,
                $billing_month,
                $amount,
                $due_date,
                $new_status,
                $bill_id
            );

            if ($stmt->execute() && $stmt->affected_rows >= 0) {
                $stmt->close();

                header("Location: utility_bills.php?success=updated");
                exit;
            } else {
                $error = "Unable to update utility bill. Please try again.";
                $stmt->close();
            }
        }

        // Keep entered values if validation fails
        $bill["bill_type"] = $bill_type;
        $bill["billing_month"] = $billing_month;
        $bill["amount"] = $amount;
        $bill["due_date"] = $due_date;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Utility Bill</title>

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
    max-width: 850px;
    margin: auto;
}

.page-header {
    margin-bottom: 24px;
}

.page-header h1 {
    font-size: 25px;
    margin-bottom: 7px;
}

.page-header p {
    color: #8b8175;
    font-size: 13px;
}

.card {
    background: #fffefa;
    padding: 30px;
    border: 1px solid #e8e0d3;
    border-radius: 15px;
    box-shadow: 0 5px 18px rgba(73,59,47,.05);
}

.card-title {
    font-size: 18px;
    margin-bottom: 7px;
}

.card-description {
    color: #8b8175;
    font-size: 13px;
    margin-bottom: 24px;
}

.tenant-info {
    background: #edf0e6;
    border: 1px solid #dce2d0;
    padding: 17px;
    border-radius: 10px;
    margin-bottom: 23px;
}

.tenant-info small {
    display: block;
    color: #77815a;
    font-size: 11px;
    font-weight: bold;
    margin-bottom: 6px;
}

.tenant-info strong {
    color: #52603e;
    font-size: 15px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-top: 12px;
    font-size: 12px;
    color: #665748;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 19px;
}

.form-group {
    min-width: 0;
}

.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    color: #625548;
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 8px;
}

input, select {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #e2d9cb;
    border-radius: 9px;
    background: #fffefa;
    color: #493b2f;
    font-size: 13px;
    outline: none;
}

input:focus, select:focus {
    border-color: #77815a;
    box-shadow: 0 0 0 3px rgba(119,129,90,.12);
}

input[readonly], input:disabled, select:disabled {
    background: #f0eee7;
    color: #81796d;
    cursor: not-allowed;
}

.hint {
    color: #8b8175;
    font-size: 11px;
    margin-top: 7px;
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

.notice {
    background: #f5edda;
    color: #92733c;
    border: 1px solid #e9ddbd;
    padding: 13px 15px;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.5;
    margin-bottom: 20px;
}

.button-group {
    display: flex;
    gap: 11px;
    margin-top: 27px;
    flex-wrap: wrap;
}

button, .btn {
    display: inline-block;
    padding: 12px 20px;
    border: none;
    border-radius: 9px;
    font-size: 13px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    text-align: center;
}

.btn-save {
    background: #77815a;
    color: white;
}

.btn-save:hover {
    background: #626d49;
}

.btn-back {
    background: #eee9df;
    color: #625548;
}

.btn-back:hover {
    background: #e4dccf;
}

@media(max-width:600px) {
    body {
        padding: 16px;
    }

    .card {
        padding: 20px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .button-group {
        flex-direction: column;
    }

    .button-group button,
    .button-group a {
        width: 100%;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <h1>Edit Utility Bill</h1>
        <p>Update the utility bill information for the selected tenant.</p>
    </div>

    <div class="card">

        <h2 class="card-title">Utility Bill Information</h2>

        <p class="card-description">
            Review the tenant and update the bill details.
        </p>

        <div class="tenant-info">
            <small>TENANT / ROOM</small>

            <strong>
                <?= htmlspecialchars(
                    $bill["first_name"] . " " . $bill["last_name"]
                ) ?>
                — Room <?= htmlspecialchars($bill["room_number"]) ?>
            </strong>

            <div class="info-row">
                <span>Bill ID: #<?= $bill_id ?></span>
                <span>
                    Current Status:
                    <?= htmlspecialchars($bill["status"]) ?>
                </span>
            </div>
        </div>

        <?php if ($error !== ""): ?>
            <div class="error">
                ⚠ <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($has_payment || $bill["status"] === "Paid"): ?>
            <div class="notice">
                This utility bill is already paid or included in a payment.
                Editing is disabled to protect the payment and receipt records.
            </div>
        <?php else: ?>
            <div class="notice">
                The bill status is automatically determined using the due date.
                Bills past their due date become Overdue.
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Bill Type</label>

                    <select name="bill_type"
                        <?= ($has_payment || $bill["status"] === "Paid") ? "disabled" : "" ?>
                        required>

                        <?php
                        $types = [
                            "Electricity",
                            "Water",
                            "Internet",
                            "Other"
                        ];
                        ?>

                        <?php foreach ($types as $type): ?>
                            <option value="<?= $type ?>"
                                <?= $bill["bill_type"] === $type ? "selected" : "" ?>>
                                <?= $type ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Billing Month</label>

                    <input
                        type="month"
                        name="billing_month"
                        value="<?= htmlspecialchars($bill["billing_month"]) ?>"
                        <?= ($has_payment || $bill["status"] === "Paid") ? "disabled" : "" ?>
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Amount (₱)</label>

                    <input
                        type="number"
                        name="amount"
                        min="0.01"
                        step="0.01"
                        value="<?= htmlspecialchars((string)$bill["amount"]) ?>"
                        <?= ($has_payment || $bill["status"] === "Paid") ? "disabled" : "" ?>
                        required
                    >

                    <p class="hint">
                        Enter the actual amount from the electricity,
                        water, or internet bill.
                    </p>
                </div>

                <div class="form-group">
                    <label>Due Date</label>

                    <input
                        type="date"
                        name="due_date"
                        value="<?= htmlspecialchars($bill["due_date"]) ?>"
                        <?= ($has_payment || $bill["status"] === "Paid") ? "disabled" : "" ?>
                        required
                    >
                </div>

                <div class="form-group full">
                    <label>Payment Status</label>

                    <input
                        type="text"
                        value="<?= htmlspecialchars($bill["status"]) ?>"
                        readonly
                    >

                    <p class="hint">
                        Status is managed automatically. It changes to Overdue
                        when the due date has passed and the bill remains unpaid.
                        Payment Tracking changes it to Paid after payment.
                    </p>
                </div>

            </div>

            <div class="button-group">

                <?php if (!$has_payment && $bill["status"] !== "Paid"): ?>
                    <button type="submit" class="btn-save">
                        Save Changes
                    </button>
                <?php endif; ?>

                <a href="utility_bills.php" class="btn-back">
                    Back to Utility Bills
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>
