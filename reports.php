
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// TOTAL ROOMS
$total_rooms = $conn->query(
    "SELECT COUNT(*) AS total FROM rooms"
)->fetch_assoc()["total"];

// AVAILABLE ROOMS
$available_rooms = $conn->query(
    "SELECT COUNT(*) AS total FROM rooms WHERE status = 'Available'"
)->fetch_assoc()["total"];

// OCCUPIED ROOMS
$occupied_rooms = $conn->query(
    "SELECT COUNT(*) AS total FROM rooms WHERE status = 'Occupied'"
)->fetch_assoc()["total"];

// TOTAL TENANTS
$total_tenants = $conn->query(
    "SELECT COUNT(*) AS total FROM tenants"
)->fetch_assoc()["total"];

// ACTIVE TENANTS
$active_tenants = $conn->query(
    "SELECT COUNT(DISTINCT tenant_id) AS total
     FROM rental_contracts
     WHERE status = 'Active'"
)->fetch_assoc()["total"];

// TOTAL PAYMENTS
$total_payments = $conn->query(
    "SELECT COUNT(*) AS total FROM payments"
)->fetch_assoc()["total"];

// TOTAL INCOME
$total_income = $conn->query(
    "SELECT COALESCE(SUM(amount), 0) AS total FROM payments"
)->fetch_assoc()["total"];

// UNPAID UTILITY BILLS
$unpaid_bills = $conn->query(
    "SELECT COUNT(*) AS total
     FROM utility_bills
     WHERE status = 'Unpaid'"
)->fetch_assoc()["total"];

// OVERDUE UTILITY BILLS
$overdue_bills = $conn->query(
    "SELECT COUNT(*) AS total
     FROM utility_bills
     WHERE status = 'Overdue'"
)->fetch_assoc()["total"];

// PENDING MAINTENANCE
$pending_maintenance = $conn->query(
    "SELECT COUNT(*) AS total
     FROM maintenance_requests
     WHERE status = 'Pending'"
)->fetch_assoc()["total"];

// IN PROGRESS MAINTENANCE
$in_progress = $conn->query(
    "SELECT COUNT(*) AS total
     FROM maintenance_requests
     WHERE status = 'In Progress'"
)->fetch_assoc()["total"];

// COMPLETED MAINTENANCE
$completed_maintenance = $conn->query(
    "SELECT COUNT(*) AS total
     FROM maintenance_requests
     WHERE status = 'Completed'"
)->fetch_assoc()["total"];

// MONTHLY INCOME REPORT
$monthly_income = $conn->query(
    "SELECT
        DATE_FORMAT(payment_date, '%Y-%m') AS month,
        SUM(amount) AS total_income,
        COUNT(*) AS total_transactions
     FROM payments
     GROUP BY DATE_FORMAT(payment_date, '%Y-%m')
     ORDER BY month DESC"
);

// RECENT PAYMENTS
$recent_payments = $conn->query(
    "SELECT
        p.payment_date,
        p.amount,
        p.payment_for,
        t.first_name,
        t.last_name,
        rm.room_number
     FROM payments p
     INNER JOIN rental_contracts rc ON p.contract_id = rc.contract_id
     INNER JOIN tenants t ON rc.tenant_id = t.tenant_id
     INNER JOIN rooms rm ON rc.room_id = rm.room_id
     ORDER BY p.payment_id DESC
     LIMIT 5"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Reports</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 28px;
            font-family: Arial, sans-serif;
            background: #f5f1e8;
            color: #493b2f;
        }

        .container {
            width: 100%;
            max-width: 1500px;
            margin: auto;
        }

        /* PAGE HEADER */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 28px;
        }

        .page-header h1 {
            margin: 0 0 8px;
            color: #493b2f;
            font-size: 27px;
        }

        .page-header p {
            margin: 0;
            color: #8b8175;
            font-size: 14px;
            line-height: 1.5;
        }

        .print-btn {
            display: inline-block;
            padding: 12px 18px;
            background: #77815a;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .print-btn:hover {
            background: #626d49;
        }

        /* SECTION HEADINGS */
        .section-heading {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 30px 0 16px;
            color: #493b2f;
            font-size: 18px;
            font-weight: bold;
        }

        .section-heading:first-of-type {
            margin-top: 0;
        }

        .heading-line {
            height: 1px;
            flex: 1;
            background: #e3dacb;
        }

        /* SUMMARY CARDS */
        .cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 17px;
        }

        .card {
            position: relative;
            background: #fffefa;
            padding: 22px;
            border: 1px solid #e8e0d3;
            border-radius: 13px;
            box-shadow: 0 3px 10px rgba(73, 59, 47, 0.04);
            transition: 0.2s ease;
            overflow: hidden;
        }

        .card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(73, 59, 47, 0.08);
        }

        .card-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 17px;
        }

        .card-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 43px;
            height: 43px;
            border-radius: 11px;
            background: #edf0e6;
            font-size: 21px;
        }

        .card-label {
            color: #8b8175;
            font-size: 13px;
            margin: 0 0 10px;
        }

        .card-value {
            margin: 0;
            color: #493b2f;
            font-size: 29px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .card-note {
            color: #a39a8f;
            font-size: 11px;
            margin-top: 9px;
        }

        .income-card .card-value {
            color: #626d49;
            font-size: 23px;
        }

        .income-card .card-icon {
            background: #edf0e6;
        }

        /* TABLE CARDS */
        .table-card {
            background: #fffefa;
            border: 1px solid #e8e0d3;
            border-radius: 13px;
            padding: 23px;
            margin-top: 22px;
            box-shadow: 0 3px 10px rgba(73, 59, 47, 0.04);
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }

        .table-header h3 {
            margin: 0;
            color: #493b2f;
            font-size: 17px;
        }

        .table-description {
            margin: 7px 0 0;
            color: #a39a8f;
            font-size: 12px;
        }

        .table-tag {
            padding: 7px 11px;
            border-radius: 20px;
            background: #edf0e6;
            color: #626d49;
            font-size: 11px;
            font-weight: bold;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 600px;
            border-collapse: collapse;
        }

        th {
            background: #edf0e6;
            color: #626d49;
            font-size: 12px;
            font-weight: bold;
            text-align: left;
            padding: 14px;
            border-bottom: 1px solid #dce2d1;
            white-space: nowrap;
        }

        td {
            padding: 14px;
            font-size: 13px;
            color: #665748;
            border-bottom: 1px solid #eee9e0;
        }

        tbody tr:hover {
            background: #faf9f5;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .table-amount {
            color: #626d49;
            font-weight: bold;
            white-space: nowrap;
        }

        .empty {
            text-align: center;
            padding: 28px;
            color: #a39a8f;
        }

        /* FOOTER */
        .footer {
            text-align: center;
            margin-top: 30px;
            padding: 15px 0;
            color: #a39a8f;
            font-size: 12px;
        }

        /* RESPONSIVE */
        @media (max-width: 1100px) {
            .cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .cards {
                grid-template-columns: 1fr;
            }

            .page-header h1 {
                font-size: 23px;
            }

            .print-btn {
                width: 100%;
            }

            .card {
                padding: 19px;
            }

            .table-card {
                padding: 17px;
            }

            .section-heading {
                font-size: 16px;
            }
        }

        /* PRINT SETTINGS */
        @media print {
            @page {
                size: A4;
                margin: 12mm;
            }

            body {
                background: white;
                padding: 0;
                color: #493b2f;
            }

            .container {
                max-width: 100%;
            }

            .print-btn {
                display: none !important;
            }

            .card,
            .table-card {
                box-shadow: none;
                break-inside: avoid;
                border: 1px solid #ddd;
            }

            .cards {
                gap: 10px;
            }

            .card {
                padding: 15px;
            }

            .card-value {
                font-size: 22px;
            }

            .income-card .card-value {
                font-size: 18px;
            }

            .section-heading {
                break-after: avoid;
            }

            th {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }

            .card-icon {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }

            .table-tag {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <!-- PAGE HEADER -->
    <div class="page-header">

        <div>
            <h1>System Reports</h1>
            <p>
                Overview of rooms, tenants, payments, utility bills,
                and maintenance activities.
            </p>
        </div>

        <button class="print-btn" onclick="window.print()">
            🖨 Print Reports
        </button>

    </div>

    <!-- ROOM REPORTS -->
    <h3 class="section-heading">
        🏠 Room Overview
        <span class="heading-line"></span>
    </h3>

    <div class="cards">

        <div class="card">
            <div class="card-top">
                <div class="card-icon">🏢</div>
            </div>
            <p class="card-label">Total Rooms</p>
            <h2 class="card-value">
                <?php echo number_format((int)$total_rooms); ?>
            </h2>
            <div class="card-note">All registered rooms</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">🟢</div>
            </div>
            <p class="card-label">Available Rooms</p>
            <h2 class="card-value">
                <?php echo number_format((int)$available_rooms); ?>
            </h2>
            <div class="card-note">Rooms available for tenants</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">🔵</div>
            </div>
            <p class="card-label">Occupied Rooms</p>
            <h2 class="card-value">
                <?php echo number_format((int)$occupied_rooms); ?>
            </h2>
            <div class="card-note">Currently occupied rooms</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">👥</div>
            </div>
            <p class="card-label">Total Tenants</p>
            <h2 class="card-value">
                <?php echo number_format((int)$total_tenants); ?>
            </h2>
            <div class="card-note">All registered tenants</div>
        </div>

    </div>

    <!-- PAYMENT REPORTS -->
    <h3 class="section-heading">
        💳 Payment Overview
        <span class="heading-line"></span>
    </h3>

    <div class="cards">

        <div class="card">
            <div class="card-top">
                <div class="card-icon">👤</div>
            </div>
            <p class="card-label">Active Tenants</p>
            <h2 class="card-value">
                <?php echo number_format((int)$active_tenants); ?>
            </h2>
            <div class="card-note">Tenants with active contracts</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">🧾</div>
            </div>
            <p class="card-label">Total Payments</p>
            <h2 class="card-value">
                <?php echo number_format((int)$total_payments); ?>
            </h2>
            <div class="card-note">Recorded payment transactions</div>
        </div>

        <div class="card income-card">
            <div class="card-top">
                <div class="card-icon">💰</div>
            </div>
            <p class="card-label">Total Income Collected</p>
            <h2 class="card-value">
                ₱<?php echo number_format((float)$total_income, 2); ?>
            </h2>
            <div class="card-note">Total amount from recorded payments</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">⏳</div>
            </div>
            <p class="card-label">Unpaid Utility Bills</p>
            <h2 class="card-value">
                <?php echo number_format((int)$unpaid_bills); ?>
            </h2>
            <div class="card-note">Bills not yet marked as paid</div>
        </div>

    </div>

    <!-- UTILITY AND MAINTENANCE -->
    <h3 class="section-heading">
        🔧 Utility and Maintenance Overview
        <span class="heading-line"></span>
    </h3>

    <div class="cards">

        <div class="card">
            <div class="card-top">
                <div class="card-icon">⚠️</div>
            </div>
            <p class="card-label">Overdue Utility Bills</p>
            <h2 class="card-value">
                <?php echo number_format((int)$overdue_bills); ?>
            </h2>
            <div class="card-note">Bills marked as overdue</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">🕒</div>
            </div>
            <p class="card-label">Pending Maintenance</p>
            <h2 class="card-value">
                <?php echo number_format((int)$pending_maintenance); ?>
            </h2>
            <div class="card-note">Requests waiting for action</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">🔨</div>
            </div>
            <p class="card-label">In Progress Maintenance</p>
            <h2 class="card-value">
                <?php echo number_format((int)$in_progress); ?>
            </h2>
            <div class="card-note">Requests currently being handled</div>
        </div>

        <div class="card">
            <div class="card-top">
                <div class="card-icon">✅</div>
            </div>
            <p class="card-label">Completed Maintenance</p>
            <h2 class="card-value">
                <?php echo number_format((int)$completed_maintenance); ?>
            </h2>
            <div class="card-note">Successfully completed requests</div>
        </div>

    </div>

    <!-- MONTHLY INCOME REPORT -->
    <div class="table-card">

        <div class="table-header">
            <div>
                <h3>📊 Monthly Income Report</h3>
                <p class="table-description">
                    Summary of payment transactions grouped by month.
                </p>
            </div>

            <span class="table-tag">Income Summary</span>
        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Total Transactions</th>
                        <th>Total Income</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($monthly_income && $monthly_income->num_rows > 0): ?>

                        <?php while ($row = $monthly_income->fetch_assoc()): ?>

                            <tr>
                                <td>
                                    <strong>
                                        <?php
                                        echo date(
                                            "F Y",
                                            strtotime($row["month"] . "-01")
                                        );
                                        ?>
                                    </strong>
                                </td>

                                <td>
                                    <?php echo number_format((int)$row["total_transactions"]); ?>
                                </td>

                                <td class="table-amount">
                                    ₱<?php echo number_format(
                                        (float)$row["total_income"],
                                        2
                                    ); ?>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="3" class="empty">
                                No monthly payment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- RECENT PAYMENTS -->
    <div class="table-card">

        <div class="table-header">
            <div>
                <h3>💵 Recent Payments</h3>
                <p class="table-description">
                    Displays the five most recently recorded payments.
                </p>
            </div>

            <span class="table-tag">Latest Transactions</span>
        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Tenant</th>
                        <th>Room</th>
                        <th>Payment For</th>
                        <th>Payment Date</th>
                        <th>Amount</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($recent_payments && $recent_payments->num_rows > 0): ?>

                        <?php while ($row = $recent_payments->fetch_assoc()): ?>

                            <tr>
                                <td>
                                    <strong>
                                        <?php echo htmlspecialchars(
                                            $row["first_name"] . " " . $row["last_name"]
                                        ); ?>
                                    </strong>
                                </td>

                                <td>
                                    Room <?php echo htmlspecialchars($row["room_number"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row["payment_for"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row["payment_date"]); ?>
                                </td>

                                <td class="table-amount">
                                    ₱<?php echo number_format(
                                        (float)$row["amount"],
                                        2
                                    ); ?>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="empty">
                                No payment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- FOOTER -->
    <div class="footer">
        Boarding House Room and Tenant Management System
    </div>

</div>

</body>
</html>
