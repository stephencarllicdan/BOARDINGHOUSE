
<?php
use PHPMailer\PHPMailer\PHPMailer;

session_start();

require_once "config.php";
require_once __DIR__ . "/vendor/autoload.php";
require_once __DIR__ . "/mail_config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

function paymentPeso($amount) {
    return "₱" . number_format((float)$amount, 2);
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function sendPaymentReceiptEmail(
    $tenantEmail,
    $tenantName,
    $roomNumber,
    $receiptNumber,
    $paymentDate,
    $paymentFor,
    $paymentMethod,
    $rentAmount,
    $billDetails,
    $totalAmount
) {
    if (
        empty($tenantEmail) ||
        !filter_var($tenantEmail, FILTER_VALIDATE_EMAIL)
    ) {
        return "no_email";
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = MAIL_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = MAIL_USERNAME;
        $mail->Password = MAIL_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = MAIL_PORT;
        $mail->CharSet = "UTF-8";

        $mail->setFrom(MAIL_USERNAME, MAIL_FROM_NAME);
        $mail->addAddress($tenantEmail, $tenantName);

        $mail->isHTML(true);
        $mail->Subject = "Payment Receipt - " . $receiptNumber;

        $billRows = "";

        foreach ($billDetails as $bill) {
            $type = e($bill["bill_type"]);

            $month = e(
                date("F Y", strtotime($bill["billing_month"]))
            );

            $amount = number_format((float)$bill["amount"], 2);

            $billRows .= "
                <tr>
                    <td style='padding:12px;border-bottom:1px solid #eee'>
                        {$type}<br>
                        <small style='color:#888'>{$month}</small>
                    </td>
                    <td style='padding:12px;text-align:right;border-bottom:1px solid #eee'>
                        ₱{$amount}
                    </td>
                </tr>
            ";
        }

        $safeTenant = e($tenantName);
        $safeReceipt = e($receiptNumber);
        $safeRoom = e($roomNumber);
        $safeDate = e($paymentDate);
        $safeFor = e($paymentFor);
        $safeMethod = e($paymentMethod);

        $rentDisplay = number_format((float)$rentAmount, 2);
        $totalDisplay = number_format((float)$totalAmount, 2);

        $mail->Body = "
        <!DOCTYPE html>
        <html>
        <body style='margin:0;background:#f5f1e8;padding:25px;font-family:Arial,sans-serif;color:#493b2f'>
            <div style='max-width:620px;margin:auto;background:#fff;border-radius:12px;padding:28px'>

                <div style='text-align:center;border-bottom:2px solid #77815a;padding-bottom:20px'>
                    <h2 style='margin:0;color:#493b2f'>BOARDING HOUSE</h2>
                    <p style='color:#888;font-size:13px'>Room and Tenant Management System</p>
                    <h3>PAYMENT RECEIPT</h3>
                </div>

                <p>Hello <strong>{$safeTenant}</strong>,</p>
                <p>Your payment has been successfully recorded.</p>

                <div style='background:#f5f1e8;padding:16px;border-radius:8px;margin:20px 0'>
                    <p><strong>Receipt Number:</strong> {$safeReceipt}</p>
                    <p><strong>Room:</strong> {$safeRoom}</p>
                    <p><strong>Payment Date:</strong> {$safeDate}</p>
                    <p><strong>Payment For:</strong> {$safeFor}</p>
                    <p><strong>Payment Method:</strong> {$safeMethod}</p>
                </div>

                <table style='width:100%;border-collapse:collapse'>
                    <thead>
                        <tr style='background:#edf0e6'>
                            <th style='padding:12px;text-align:left'>Description</th>
                            <th style='padding:12px;text-align:right'>Amount</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr>
                            <td style='padding:12px;border-bottom:1px solid #eee'>Room Rent</td>
                            <td style='padding:12px;text-align:right;border-bottom:1px solid #eee'>₱{$rentDisplay}</td>
                        </tr>

                        {$billRows}

                        <tr>
                            <td style='padding:15px 12px;font-weight:bold'>TOTAL AMOUNT PAID</td>
                            <td style='padding:15px 12px;text-align:right;font-weight:bold;color:#626d49'>₱{$totalDisplay}</td>
                        </tr>
                    </tbody>
                </table>

                <p style='margin-top:25px'>Thank you for your payment!</p>

                <div style='border-top:1px solid #eee;margin-top:25px;padding-top:15px;text-align:center;color:#999;font-size:12px'>
                    Boarding House Room and Tenant Management System<br>
                    This is an electronically generated receipt.
                </div>
            </div>
        </body>
        </html>
        ";

        $mail->AltBody =
            "PAYMENT RECEIPT\n" .
            "Receipt Number: {$receiptNumber}\n" .
            "Tenant: {$tenantName}\n" .
            "Room: {$roomNumber}\n" .
            "Payment Date: {$paymentDate}\n" .
            "Rent: PHP {$rentDisplay}\n" .
            "Total Paid: PHP {$totalDisplay}";

        $mail->send();

        return "sent";

    } catch (Throwable $e) {
        error_log(
            "PHPMailer error for receipt {$receiptNumber}: " .
            $e->getMessage()
        );

        return "failed";
    }
}

/* =========================================================
   ADD PAYMENT
========================================================= */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_payment"])) {

    $contract_id = (int)($_POST["contract_id"] ?? 0);
    $payment_date = trim($_POST["payment_date"] ?? "");
    $payment_for = trim($_POST["payment_for"] ?? "");
    $payment_method = trim($_POST["payment_method"] ?? "");
    $reference_number = trim($_POST["reference_number"] ?? "");
    $remarks = trim($_POST["remarks"] ?? "");

    $selected_bills = array_values(array_unique(array_filter(
        array_map("intval", $_POST["bill_ids"] ?? []),
        fn($id) => $id > 0
    )));

    $allowed_methods = ["Cash", "GCash", "Bank Transfer", "Other"];

    if (
        $contract_id <= 0 ||
        $payment_date === "" ||
        $payment_for === "" ||
        !in_array($payment_method, $allowed_methods, true)
    ) {
        $error = "Please enter valid payment information.";
    } elseif (
        !DateTime::createFromFormat("Y-m-d", $payment_date) ||
        DateTime::createFromFormat("Y-m-d", $payment_date)->format("Y-m-d") !== $payment_date
    ) {
        $error = "Please enter a valid payment date.";
    } else {

        $payment_id = 0;
        $bill_details = [];

        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT
                    rc.contract_id,
                    rc.monthly_rent,
                    rc.status,
                    t.first_name,
                    t.last_name,
                    t.email,
                    r.room_number
                 FROM rental_contracts rc
                 INNER JOIN tenants t ON rc.tenant_id = t.tenant_id
                 INNER JOIN rooms r ON rc.room_id = r.room_id
                 WHERE rc.contract_id = ?
                 FOR UPDATE"
            );

            if (!$stmt) {
                throw new RuntimeException("Unable to prepare contract query.");
            }

            $stmt->bind_param("i", $contract_id);
            $stmt->execute();

            $contract = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$contract) {
                throw new RuntimeException("Rental contract not found.");
            }

            if ($contract["status"] !== "Active") {
                throw new RuntimeException("Only active rental contracts can receive payments.");
            }

            $rent_amount = (float)$contract["monthly_rent"];
            $tenant_name = $contract["first_name"] . " " . $contract["last_name"];
            $tenant_email = trim($contract["email"] ?? "");
            $room_number = $contract["room_number"];

            if ($rent_amount < 0) {
                throw new RuntimeException("Invalid monthly rent amount.");
            }

            /* VALIDATE SELECTED UTILITY BILLS */
            $total_bills = 0;

            if (!empty($selected_bills)) {

                $placeholders = implode(
                    ",",
                    array_fill(0, count($selected_bills), "?")
                );

                $types = str_repeat("i", count($selected_bills));

                $sql = "SELECT
                            bill_id,
                            contract_id,
                            bill_type,
                            billing_month,
                            amount,
                            status
                        FROM utility_bills
                        WHERE bill_id IN ($placeholders)
                        FOR UPDATE";

                $stmt = $conn->prepare($sql);

                if (!$stmt) {
                    throw new RuntimeException("Unable to prepare utility bill query.");
                }

                $stmt->bind_param($types, ...$selected_bills);
                $stmt->execute();

                $result = $stmt->get_result();

                while ($bill = $result->fetch_assoc()) {

                    if (
                        (int)$bill["contract_id"] !== $contract_id ||
                        !in_array($bill["status"], ["Unpaid", "Overdue"], true)
                    ) {
                        throw new RuntimeException(
                            "One of the selected bills is invalid or already paid."
                        );
                    }

                    $total_bills += (float)$bill["amount"];
                    $bill_details[] = $bill;
                }

                $stmt->close();

                if (count($bill_details) !== count($selected_bills)) {
                    throw new RuntimeException(
                        "One or more selected bills were not found."
                    );
                }
            }

            $total_amount = $rent_amount + $total_bills;

            if ($total_amount <= 0) {
                throw new RuntimeException(
                    "The total payment must be greater than zero."
                );
            }

            /* INSERT PAYMENT */
            $stmt = $conn->prepare(
                "INSERT INTO payments
                    (
                        contract_id,
                        rent_amount,
                        payment_date,
                        amount,
                        payment_for,
                        payment_method,
                        reference_number,
                        remarks
                    )
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );

            if (!$stmt) {
                throw new RuntimeException("Unable to prepare payment insertion.");
            }

            $stmt->bind_param(
                "idsdssss",
                $contract_id,
                $rent_amount,
                $payment_date,
                $total_amount,
                $payment_for,
                $payment_method,
                $reference_number,
                $remarks
            );

            $stmt->execute();
            $payment_id = $conn->insert_id;
            $stmt->close();

            /* LINK UTILITY BILLS AND MARK AS PAID */
            foreach ($bill_details as $bill) {

                $bill_id = (int)$bill["bill_id"];
                $bill_amount = (float)$bill["amount"];

                $stmt = $conn->prepare(
                    "INSERT INTO payment_utility_bills
                        (payment_id, bill_id, amount_paid)
                     VALUES (?, ?, ?)"
                );

                if (!$stmt) {
                    throw new RuntimeException("Unable to prepare bill payment insertion.");
                }

                $stmt->bind_param(
                    "iid",
                    $payment_id,
                    $bill_id,
                    $bill_amount
                );

                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare(
                    "UPDATE utility_bills
                     SET status = 'Paid'
                     WHERE bill_id = ?"
                );

                if (!$stmt) {
                    throw new RuntimeException("Unable to prepare bill status update.");
                }

                $stmt->bind_param("i", $bill_id);
                $stmt->execute();
                $stmt->close();
            }

            /* GENERATE RECEIPT */
            $receipt_number = "BH-" . date("Ymd") . "-" .
                str_pad($payment_id, 6, "0", STR_PAD_LEFT);

            $admin_id = (int)$_SESSION["admin_id"];

            $stmt = $conn->prepare(
                "INSERT INTO receipts
                    (payment_id, receipt_number, received_by)
                 VALUES (?, ?, ?)"
            );

            if (!$stmt) {
                throw new RuntimeException("Unable to prepare receipt insertion.");
            }

            $stmt->bind_param(
                "isi",
                $payment_id,
                $receipt_number,
                $admin_id
            );

            $stmt->execute();
            $stmt->close();

            $conn->commit();

        } catch (Throwable $e) {

            $conn->rollback();
            $error = $e->getMessage();
        }

        /* SEND EMAIL AFTER DATABASE COMMIT */
        if ($error === "" && $payment_id > 0) {

            $emailStatus = sendPaymentReceiptEmail(
                $tenant_email,
                $tenant_name,
                $room_number,
                $receipt_number,
                $payment_date,
                $payment_for,
                $payment_method,
                $rent_amount,
                $bill_details,
                $total_amount
            );

            if ($emailStatus === "sent") {
                header("Location: payments.php?message=added_email");
            } elseif ($emailStatus === "failed") {
                header("Location: payments.php?message=added_email_failed");
            } else {
                header("Location: payments.php?message=added_no_email");
            }

            exit;
        }
    }
}

/* =========================================================
   DELETE PAYMENT
========================================================= */
if (isset($_GET["delete"]) && ctype_digit((string)$_GET["delete"])) {

    $payment_id = (int)$_GET["delete"];

    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare(
            "SELECT bill_id
             FROM payment_utility_bills
             WHERE payment_id = ?
             FOR UPDATE"
        );

        if (!$stmt) {
            throw new RuntimeException("Unable to prepare bill lookup.");
        }

        $stmt->bind_param("i", $payment_id);
        $stmt->execute();

        $billsToRestore = $stmt->get_result();

        while ($bill = $billsToRestore->fetch_assoc()) {

            $bill_id = (int)$bill["bill_id"];

            $stmt2 = $conn->prepare(
                "UPDATE utility_bills
                 SET status = CASE
                    WHEN due_date IS NOT NULL AND due_date < CURDATE()
                    THEN 'Overdue'
                    ELSE 'Unpaid'
                 END
                 WHERE bill_id = ?"
            );

            if (!$stmt2) {
                throw new RuntimeException("Unable to prepare bill restoration.");
            }

            $stmt2->bind_param("i", $bill_id);
            $stmt2->execute();
            $stmt2->close();
        }

        $stmt->close();

        $stmt = $conn->prepare(
            "DELETE FROM receipts WHERE payment_id = ?"
        );

        if (!$stmt) {
            throw new RuntimeException("Unable to prepare receipt deletion.");
        }

        $stmt->bind_param("i", $payment_id);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare(
            "DELETE FROM payments WHERE payment_id = ?"
        );

        if (!$stmt) {
            throw new RuntimeException("Unable to prepare payment deletion.");
        }

        $stmt->bind_param("i", $payment_id);
        $stmt->execute();

        if ($stmt->affected_rows === 0) {
            throw new RuntimeException("Payment not found.");
        }

        $stmt->close();

        $conn->commit();

        header("Location: payments.php?message=deleted");
        exit;

    } catch (Throwable $e) {

        $conn->rollback();
        $error = $e->getMessage();
    }
}

/* =========================================================
   CONTRACTS
========================================================= */
$contracts = $conn->query(
    "SELECT
        rc.contract_id,
        rc.monthly_rent,
        rc.status,
        t.first_name,
        t.last_name,
        r.room_number
     FROM rental_contracts rc
     INNER JOIN tenants t ON rc.tenant_id = t.tenant_id
     INNER JOIN rooms r ON rc.room_id = r.room_id
     WHERE rc.status = 'Active'
     ORDER BY rc.contract_id DESC"
);

/* =========================================================
   AVAILABLE UTILITY BILLS
========================================================= */
$bills = $conn->query(
    "SELECT
        ub.bill_id,
        ub.contract_id,
        ub.bill_type,
        ub.billing_month,
        ub.amount,
        ub.due_date,
        ub.status
     FROM utility_bills ub
     WHERE ub.status IN ('Unpaid', 'Overdue')
     ORDER BY ub.billing_month ASC"
);

/* =========================================================
   PAYMENT HISTORY
========================================================= */
$search = trim($_GET["search"] ?? "");

$sql = "SELECT
            p.*,
            CONCAT(t.first_name, ' ', t.last_name) AS tenant_name,
            r.room_number,
            rec.receipt_number
        FROM payments p
        INNER JOIN rental_contracts rc ON p.contract_id = rc.contract_id
        INNER JOIN tenants t ON rc.tenant_id = t.tenant_id
        INNER JOIN rooms r ON rc.room_id = r.room_id
        LEFT JOIN receipts rec ON p.payment_id = rec.payment_id";

if ($search !== "") {
    $sql .= " WHERE
                CONCAT(t.first_name, ' ', t.last_name) LIKE ?
                OR r.room_number LIKE ?
                OR p.payment_for LIKE ?
                OR p.payment_method LIKE ?
                OR rec.receipt_number LIKE ?";
}

$sql .= " ORDER BY p.payment_id DESC";

if ($search !== "") {

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        die("Payment history query failed: " . e($conn->error));
    }

    $keyword = "%" . $search . "%";

    $stmt->bind_param(
        "sssss",
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    );

    $stmt->execute();
    $payments = $stmt->get_result();

} else {
    $payments = $conn->query($sql);

    if (!$payments) {
        die("Payment history query failed: " . e($conn->error));
    }
}

/* =========================================================
   PAYMENT SUMMARY
========================================================= */
$summary = $conn->query(
    "SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(amount), 0) AS total_amount
     FROM payments"
)->fetch_assoc();

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Payment Tracking</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>
:root {
    --cream: #f5f1e8;
    --white: #fffefa;
    --brown: #493b2f;
    --brown-dark: #382d24;
    --brown-light: #766352;
    --olive: #77815a;
    --olive-dark: #626d49;
    --border: #e8e0d3;
    --muted: #948879;
    --red: #a65345;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 32px;
    background: var(--cream);
    color: var(--brown);
    font-family: 'DM Sans', sans-serif;
}

.container {
    width: 100%;
    max-width: 1500px;
    margin: auto;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
}

.page-header h1 {
    margin: 0;
    font-family: 'Playfair Display', serif;
    font-size: 32px;
}

.page-header p {
    margin: 7px 0 0;
    color: var(--muted);
    font-size: 14px;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}

.summary-card,
.card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: 0 5px 18px rgba(73,59,47,.045);
}

.summary-card {
    padding: 24px;
    position: relative;
    overflow: hidden;
}

.summary-card::after {
    content: "";
    position: absolute;
    right: -25px;
    top: -35px;
    width: 110px;
    height: 110px;
    border-radius: 50%;
    background: rgba(119,129,90,.08);
}

.summary-label {
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
}

.summary-value {
    margin-top: 12px;
    color: var(--olive-dark);
    font-size: 29px;
    font-weight: 800;
}

.card {
    padding: 25px;
    margin-bottom: 22px;
}

.card-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 7px;
}

.card-heading h2 {
    margin: 0;
    font-size: 19px;
}

.card-description {
    margin: 0 0 23px;
    color: var(--muted);
    font-size: 13px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.form-group {
    min-width: 0;
}

.full-width {
    grid-column: 1 / -1;
}

label {
    display: block;
    margin-bottom: 8px;
    color: var(--brown-light);
    font-size: 12px;
    font-weight: 700;
}

input,
select {
    width: 100%;
    min-height: 45px;
    padding: 11px 13px;
    border: 1px solid #ded6c9;
    border-radius: 9px;
    outline: none;
    background: #fff;
    color: var(--brown);
    font-family: inherit;
    font-size: 13px;
    transition: .2s;
}

input:focus,
select:focus {
    border-color: var(--olive);
    box-shadow: 0 0 0 3px rgba(119,129,90,.12);
}

input[readonly] {
    background: #edf0e6;
    color: var(--olive-dark);
    font-weight: 700;
}

.rent-note {
    margin-top: 7px;
    color: var(--olive);
    font-size: 11px;
}

.bill-list {
    max-height: 250px;
    overflow-y: auto;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: #fff;
}

.bill-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px;
    margin: 0;
    border-bottom: 1px solid #eee9e0;
    cursor: pointer;
}

.bill-item:last-child {
    border-bottom: 0;
}

.bill-item input {
    width: 17px;
    min-height: 17px;
    height: 17px;
    accent-color: var(--olive);
    cursor: pointer;
}

.bill-info {
    flex: 1;
    color: var(--brown);
    font-size: 13px;
}

.bill-info small {
    display: block;
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
    font-weight: 400;
}

.bill-amount {
    color: var(--olive-dark);
    font-size: 13px;
    font-weight: 800;
    white-space: nowrap;
}

.total-box {
    margin-top: 22px;
    padding: 20px;
    border: 1px solid #dce2d1;
    border-radius: 11px;
    background: #edf0e6;
}

.total-line {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin: 9px 0;
    color: var(--brown-light);
    font-size: 13px;
}

.total-line strong {
    color: var(--brown);
}

.total-final {
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px solid #d5dcc8;
    color: var(--brown);
    font-size: 17px;
    font-weight: 800;
}

.total-final strong {
    color: var(--olive-dark);
    font-size: 20px;
}

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 6px;
    min-height: 36px;
    padding: 9px 13px;
    border: 0;
    border-radius: 8px;
    color: white;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: .2s;
}

.btn:hover {
    filter: brightness(.93);
    transform: translateY(-1px);
}

.submit-btn,
.search-btn,
.edit-btn {
    background: var(--olive);
}

.submit-btn {
    margin-top: 20px;
    min-height: 45px;
    padding: 12px 21px;
}

.delete-btn {
    background: var(--red);
}

.reset-btn {
    background: var(--brown-light);
}

.search-form {
    display: flex;
    gap: 10px;
    margin: 20px 0;
}

.search-form input {
    max-width: 420px;
    flex: 1;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--border);
    border-radius: 10px;
}

table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

th {
    padding: 15px 14px;
    background: #edf0e6;
    color: var(--olive-dark);
    text-align: left;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .4px;
}

td {
    padding: 14px;
    border-bottom: 1px solid #eee9e0;
    color: var(--brown-light);
    font-size: 12px;
}

tbody tr:hover {
    background: #faf8f2;
}

.amount,
.receipt-number {
    color: var(--olive-dark);
    font-weight: 800;
    white-space: nowrap;
}

.method {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    background: #f0eee6;
    color: var(--brown-light);
    font-size: 11px;
    font-weight: 700;
}

.actions {
    display: flex;
    gap: 6px;
}

.message,
.error {
    margin-bottom: 20px;
    padding: 14px 17px;
    border-radius: 9px;
    font-size: 13px;
}

.message {
    border: 1px solid #dce2d1;
    background: #edf0e6;
    color: #52603e;
}

.error {
    border: 1px solid #efd2cb;
    background: #f8e9e5;
    color: #943f34;
}

.empty {
    padding: 28px;
    color: var(--muted);
    text-align: center;
}

.footer {
    margin-top: 28px;
    color: #a39a8f;
    text-align: center;
    font-size: 11px;
}

@media(max-width: 750px) {
    body {
        padding: 16px;
    }

    .page-header h1 {
        font-size: 26px;
    }

    .summary-grid,
    .form-grid {
        grid-template-columns: 1fr;
    }

    .full-width {
        grid-column: auto;
    }

    .card {
        padding: 17px;
    }

    .search-form {
        flex-wrap: wrap;
    }

    .search-form input {
        max-width: 100%;
        flex-basis: 100%;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <div>
            <h1>Payment Tracking</h1>
            <p>Record tenant payments and manage payment history.</p>
        </div>
    </div>

    <?php if (isset($_GET["message"])): ?>
        <div class="message">
            <?php
            $messages = [
                "added_email" => "Payment recorded and email receipt sent successfully!",
                "added_email_failed" => "Payment recorded, but the email could not be sent. Check your SMTP configuration.",
                "added_no_email" => "Payment recorded, but the tenant has no valid registered email address.",
                "deleted" => "Payment and associated receipt deleted successfully."
            ];

            echo e($messages[$_GET["message"]] ?? "Operation completed.");
            ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="summary-grid">

        <div class="summary-card">
            <div class="summary-label">Total Payments Recorded</div>
            <div class="summary-value">
                <?= number_format((int)$summary["total_payments"]) ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Total Payment Amount</div>
            <div class="summary-value">
                <?= paymentPeso($summary["total_amount"]) ?>
            </div>
        </div>

    </div>

    <div class="card">

        <div class="card-heading">
            <h2>💳 Record New Payment</h2>
        </div>

        <p class="card-description">
            Select an active rental contract. Rent is automatically retrieved from the database.
            You can also include unpaid utility bills.
        </p>

        <form method="POST" id="paymentForm">

            <div class="form-grid">

                <div class="form-group full-width">
                    <label>Select Tenant / Rental Contract</label>

                    <select name="contract_id" id="contract_id" required>
                        <option value="">Select Tenant and Room</option>

                        <?php if ($contracts): ?>
                            <?php while ($contract = $contracts->fetch_assoc()): ?>
                                <option
                                    value="<?= (int)$contract["contract_id"] ?>"
                                    data-rent="<?= e($contract["monthly_rent"]) ?>"
                                >
                                    Contract #<?= (int)$contract["contract_id"] ?>
                                    -
                                    <?= e($contract["first_name"] . " " . $contract["last_name"]) ?>
                                    - Room <?= e($contract["room_number"]) ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Payment Date</label>
                    <input
                        type="date"
                        name="payment_date"
                        value="<?= date("Y-m-d") ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Monthly Rent (Automatic)</label>
                    <input
                        type="number"
                        id="rent_amount"
                        min="0"
                        step="0.01"
                        value="0.00"
                        readonly
                    >
                    <div class="rent-note">
                        Automatically based on the selected rental contract.
                    </div>
                </div>

                <div class="form-group full-width">
                    <label>Select Utility Bills to Include</label>

                    <div class="bill-list" id="billList">

                        <?php if ($bills && $bills->num_rows > 0): ?>

                            <?php while ($bill = $bills->fetch_assoc()): ?>

                                <label
                                    class="bill-item"
                                    data-contract="<?= (int)$bill["contract_id"] ?>"
                                >

                                    <input
                                        type="checkbox"
                                        name="bill_ids[]"
                                        value="<?= (int)$bill["bill_id"] ?>"
                                        data-amount="<?= e($bill["amount"]) ?>"
                                        class="bill-checkbox"
                                    >

                                    <span class="bill-info">
                                        <?= e($bill["bill_type"]) ?>

                                        <small>
                                            Billing month:
                                            <?= e($bill["billing_month"]) ?>

                                            · Due:
                                            <?= e($bill["due_date"] ?? "Not set") ?>

                                            · <?= e($bill["status"]) ?>
                                        </small>
                                    </span>

                                    <span class="bill-amount">
                                        <?= paymentPeso($bill["amount"]) ?>
                                    </span>

                                </label>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <div class="empty">
                                No unpaid utility bills available.
                            </div>

                        <?php endif; ?>

                    </div>
                </div>

                <div class="form-group">
                    <label>Payment For</label>
                    <input
                        type="text"
                        name="payment_for"
                        placeholder="Example: November 2026 Rent"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Payment Method</label>

                    <select name="payment_method" required>
                        <option value="">Select Payment Method</option>
                        <option value="Cash">Cash</option>
                        <option value="GCash">GCash</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Reference Number (Optional)</label>
                    <input
                        type="text"
                        name="reference_number"
                        placeholder="Enter reference number"
                    >
                </div>

                <div class="form-group">
                    <label>Remarks (Optional)</label>
                    <input
                        type="text"
                        name="remarks"
                        placeholder="Additional notes"
                    >
                </div>

            </div>

            <div class="total-box">

                <div class="total-line">
                    <span>Monthly Rent</span>
                    <strong id="rentDisplay">₱0.00</strong>
                </div>

                <div class="total-line">
                    <span>Selected Utility Bills</span>
                    <strong id="billsDisplay">₱0.00</strong>
                </div>

                <div class="total-line total-final">
                    <span>Total Payment</span>
                    <strong id="totalDisplay">₱0.00</strong>
                </div>

            </div>

            <button
                type="submit"
                name="add_payment"
                class="btn submit-btn"
                onclick="return confirm('Are you sure you want to record this payment?')"
            >
                + Record Payment
            </button>

        </form>

    </div>

    <div class="card">

        <div class="card-heading">
            <h2>📋 Payment History</h2>
        </div>

        <p class="card-description">
            View, search, and manage recorded tenant payments.
        </p>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search tenant, room, method or receipt..."
                value="<?= e($search) ?>"
            >

            <button type="submit" class="btn search-btn">
                Search
            </button>

            <a href="payments.php" class="btn reset-btn">
                Clear
            </a>

        </form>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Receipt No.</th>
                        <th>Tenant</th>
                        <th>Room</th>
                        <th>Payment Date</th>
                        <th>Payment For</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($payments && $payments->num_rows > 0): ?>

                        <?php while ($payment = $payments->fetch_assoc()): ?>

                            <tr>

                                <td><?= (int)$payment["payment_id"] ?></td>

                                <td class="receipt-number">
                                    <?= e($payment["receipt_number"] ?? "No receipt") ?>
                                </td>

                                <td><?= e($payment["tenant_name"]) ?></td>

                                <td>
                                    Room <?= e($payment["room_number"]) ?>
                                </td>

                                <td><?= e($payment["payment_date"]) ?></td>

                                <td><?= e($payment["payment_for"]) ?></td>

                                <td class="amount">
                                    <?= paymentPeso($payment["amount"]) ?>
                                </td>

                                <td>
                                    <span class="method">
                                        <?= e($payment["payment_method"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="actions">

                                        <a
                                            class="btn edit-btn"
                                            href="edit_payment.php?id=<?= (int)$payment["payment_id"] ?>"
                                        >
                                            Edit
                                        </a>

                                        <a
                                            class="btn delete-btn"
                                            href="payments.php?delete=<?= (int)$payment["payment_id"] ?>"
                                            onclick="return confirm('Delete this payment and its receipt?')"
                                        >
                                            Delete
                                        </a>

                                    </div>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="empty">
                                No payment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <div class="footer">
        Boarding House Room and Tenant Management System
    </div>

</div>

<script>
const contractSelect = document.getElementById("contract_id");
const rentInput = document.getElementById("rent_amount");

const billCheckboxes = document.querySelectorAll(".bill-checkbox");

function money(value) {
    return "₱" + Number(value).toLocaleString("en-PH", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function updateTotal() {

    const rent = parseFloat(rentInput.value) || 0;
    let bills = 0;

    billCheckboxes.forEach(box => {
        if (box.checked) {
            bills += parseFloat(box.dataset.amount) || 0;
        }
    });

    document.getElementById("rentDisplay").textContent = money(rent);
    document.getElementById("billsDisplay").textContent = money(bills);
    document.getElementById("totalDisplay").textContent = money(rent + bills);
}

function filterBills() {

    const selectedContract = contractSelect.value;

    const selectedOption =
        contractSelect.options[contractSelect.selectedIndex];

    const rent = selectedOption
        ? parseFloat(selectedOption.dataset.rent) || 0
        : 0;

    rentInput.value = rent.toFixed(2);

    billCheckboxes.forEach(box => {

        const row = box.closest(".bill-item");

        const matches =
            selectedContract !== "" &&
            row.dataset.contract === selectedContract;

        row.style.display = matches ? "flex" : "none";

        if (!matches) {
            box.checked = false;
        }

    });

    updateTotal();
}

contractSelect.addEventListener("change", filterBills);

billCheckboxes.forEach(box => {
    box.addEventListener("change", updateTotal);
});

filterBills();
</script>

</body>
</html>
