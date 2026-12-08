
    <?php
    session_start();
    require_once "config.php";

    if (!isset($_SESSION["admin_id"])) {
        header("Location: login.php");
        exit;
    }

    /* BILLING RATES */
    define("ELECTRICITY_RATE", 15.00);
    define("WATER_RATE", 30.00);
    define("INTERNET_MONTHLY_FEE", 500.00);

    $error = "";

    /* AUTOMATIC OVERDUE STATUS */
    $conn->query("
        UPDATE utility_bills
        SET status = 'Overdue'
        WHERE status = 'Unpaid'
        AND due_date < CURDATE()
    ");

    /* AJAX: GET PREVIOUS METER READING */
    if (isset($_GET["get_previous"])) {
        header("Content-Type: application/json");

        $contract_id = (int)($_GET["contract_id"] ?? 0);
        $bill_type = $_GET["bill_type"] ?? "";
        $billing_month = $_GET["billing_month"] ?? "";

        if (
            $contract_id <= 0 ||
            !in_array($bill_type, ["Electricity", "Water"], true) ||
            !preg_match('/^\d{4}-\d{2}$/', $billing_month)
        ) {
            echo json_encode(["success" => false]);
            exit;
        }

        $check = $conn->prepare("
            SELECT room_id
            FROM rental_contracts
            WHERE contract_id = ?
            AND status = 'Active'
            LIMIT 1
        ");

        $check->bind_param("i", $contract_id);
        $check->execute();
        $contract = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$contract) {
            echo json_encode(["success" => false]);
            exit;
        }

        $room_id = (int)$contract["room_id"];

        $stmt = $conn->prepare("
            SELECT ub.current_reading
            FROM utility_bills ub
            INNER JOIN rental_contracts rc
                ON ub.contract_id = rc.contract_id
            WHERE rc.room_id = ?
            AND ub.bill_type = ?
            AND ub.billing_month < ?
            AND ub.current_reading IS NOT NULL
            ORDER BY ub.billing_month DESC, ub.bill_id DESC
            LIMIT 1
        ");

        $stmt->bind_param("iss", $room_id, $bill_type, $billing_month);
        $stmt->execute();
        $previous = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($previous) {
            echo json_encode([
                "success" => true,
                "has_previous" => true,
                "previous_reading" => (float)$previous["current_reading"]
            ]);
        } else {
            echo json_encode([
                "success" => true,
                "has_previous" => false
            ]);
        }

        exit;
    }

    /* ADD UTILITY BILL */
    if (isset($_POST["add_bill"])) {

        $contract_id = (int)($_POST["contract_id"] ?? 0);
        $bill_type = $_POST["bill_type"] ?? "";
        $billing_month = $_POST["billing_month"] ?? "";
        $due_date = $_POST["due_date"] ?? "";

        $allowed_types = [
            "Electricity",
            "Water",
            "Internet",
            "Other"
        ];

        $amount = 0;
        $previous_reading = null;
        $current_reading = null;
        $consumption = null;
        $rate_per_unit = null;

        if (
            $contract_id <= 0 ||
            !in_array($bill_type, $allowed_types, true) ||
            !preg_match('/^\d{4}-\d{2}$/', $billing_month) ||
            $due_date === ""
        ) {
            $error = "Please enter valid utility bill information.";
        } else {

            /* CHECK ACTIVE CONTRACT */
            $check = $conn->prepare("
                SELECT room_id
                FROM rental_contracts
                WHERE contract_id = ?
                AND status = 'Active'
                LIMIT 1
            ");

            $check->bind_param("i", $contract_id);
            $check->execute();
            $contract = $check->get_result()->fetch_assoc();
            $check->close();

            if (!$contract) {
                $error = "Selected rental contract is not active.";
            } else {

                $room_id = (int)$contract["room_id"];

                /* PREVENT DUPLICATE BILL */
                $check = $conn->prepare("
                    SELECT bill_id
                    FROM utility_bills
                    WHERE contract_id = ?
                    AND bill_type = ?
                    AND billing_month = ?
                    LIMIT 1
                ");

                $check->bind_param(
                    "iss",
                    $contract_id,
                    $bill_type,
                    $billing_month
                );

                $check->execute();
                $duplicate = $check->get_result()->fetch_assoc();
                $check->close();

                if ($duplicate) {
                    $error = "A bill for this utility type and month already exists.";
                } else {

                    /* ELECTRICITY OR WATER */
                    if (
                        $bill_type === "Electricity" ||
                        $bill_type === "Water"
                    ) {

                        $rate_per_unit = (
                            $bill_type === "Electricity"
                        ) ? ELECTRICITY_RATE : WATER_RATE;

                        /* GET PREVIOUS READING FROM SAME ROOM */
                        $check = $conn->prepare("
                            SELECT ub.current_reading
                            FROM utility_bills ub
                            INNER JOIN rental_contracts rc
                                ON ub.contract_id = rc.contract_id
                            WHERE rc.room_id = ?
                            AND ub.bill_type = ?
                            AND ub.billing_month < ?
                            AND ub.current_reading IS NOT NULL
                            ORDER BY ub.billing_month DESC, ub.bill_id DESC
                            LIMIT 1
                        ");

                        $check->bind_param(
                            "iss",
                            $room_id,
                            $bill_type,
                            $billing_month
                        );

                        $check->execute();
                        $previous = $check->get_result()->fetch_assoc();
                        $check->close();

                        if ($previous) {
                            // AUTOMATIC PREVIOUS READING
                            $previous_reading = (float)$previous["current_reading"];
                        } else {
                            // FIRST BILLING
                            $previous_reading = (float)(
                                $_POST["previous_reading"] ?? -1
                            );
                        }

                        $current_reading = (float)(
                            $_POST["current_reading"] ?? -1
                        );

                        if (
                            $previous_reading < 0 ||
                            $current_reading < 0
                        ) {
                            $error = "Please enter valid meter readings.";
                        } elseif (
                            $current_reading < $previous_reading
                        ) {
                            $error = "Current reading cannot be lower than previous reading.";
                        } else {

                            $consumption = round(
                                $current_reading - $previous_reading,
                                2
                            );

                            $amount = round(
                                $consumption * $rate_per_unit,
                                2
                            );
                        }

                    } elseif ($bill_type === "Internet") {

                        $amount = INTERNET_MONTHLY_FEE;

                    } else {

                        $amount = (float)($_POST["amount"] ?? 0);

                        if ($amount <= 0) {
                            $error = "Please enter a valid amount for Other charges.";
                        }
                    }

                    /* INSERT BILL */
                    if ($error === "") {

                        $status = (
                            $due_date < date("Y-m-d")
                        ) ? "Overdue" : "Unpaid";

                        $stmt = $conn->prepare("
                            INSERT INTO utility_bills (
                                contract_id,
                                bill_type,
                                billing_month,
                                amount,
                                due_date,
                                status,
                                previous_reading,
                                current_reading,
                                consumption,
                                rate_per_unit
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->bind_param(
                            "issdssdddd",
                            $contract_id,
                            $bill_type,
                            $billing_month,
                            $amount,
                            $due_date,
                            $status,
                            $previous_reading,
                            $current_reading,
                            $consumption,
                            $rate_per_unit
                        );

                        if ($stmt->execute()) {
                            header("Location: utility_bills.php?success=added");
                            exit;
                        } else {
                            $error = "Error adding utility bill: " . $stmt->error;
                        }

                        $stmt->close();
                    }
                }
            }
        }
    }

    /* DELETE UTILITY BILL */
    if (isset($_GET["delete"]) && is_numeric($_GET["delete"])) {

        $bill_id = (int)$_GET["delete"];

        $check = $conn->prepare("
            SELECT payment_utility_id
            FROM payment_utility_bills
            WHERE bill_id = ?
            LIMIT 1
        ");

        $check->bind_param("i", $bill_id);
        $check->execute();
        $linked = $check->get_result()->fetch_assoc();
        $check->close();

        if ($linked) {
            header("Location: utility_bills.php?success=linked");
            exit;
        }

        $stmt = $conn->prepare("
            DELETE FROM utility_bills
            WHERE bill_id = ?
        ");

        $stmt->bind_param("i", $bill_id);

        if ($stmt->execute()) {
            header("Location: utility_bills.php?success=deleted");
            exit;
        } else {
            $error = "Unable to delete bill.";
        }

        $stmt->close();
    }

    /* GET ACTIVE CONTRACTS */
    $contracts = $conn->query("
        SELECT
            rc.contract_id,
            t.first_name,
            t.last_name,
            rm.room_number
        FROM rental_contracts rc
        INNER JOIN tenants t
            ON rc.tenant_id = t.tenant_id
        INNER JOIN rooms rm
            ON rc.room_id = rm.room_id
        WHERE rc.status = 'Active'
        ORDER BY rm.room_number ASC
    ");

    /* SEARCH BILLS */
    $search = trim($_GET["search"] ?? "");

    $sql = "
        SELECT
            ub.bill_id,
            ub.bill_type,
            ub.billing_month,
            ub.amount,
            ub.due_date,
            ub.status,
            ub.previous_reading,
            ub.current_reading,
            ub.consumption,
            ub.rate_per_unit,
            t.first_name,
            t.last_name,
            rm.room_number
        FROM utility_bills ub
        INNER JOIN rental_contracts rc
            ON ub.contract_id = rc.contract_id
        INNER JOIN tenants t
            ON rc.tenant_id = t.tenant_id
        INNER JOIN rooms rm
            ON rc.room_id = rm.room_id
    ";

    if ($search !== "") {
        $sql .= "
            WHERE ub.bill_type LIKE ?
            OR ub.billing_month LIKE ?
            OR ub.status LIKE ?
            OR t.first_name LIKE ?
            OR t.last_name LIKE ?
            OR rm.room_number LIKE ?
        ";
    }

    $sql .= " ORDER BY ub.bill_id DESC";

    $stmt = $conn->prepare($sql);

    if ($search !== "") {
        $keyword = "%" . $search . "%";

        $stmt->bind_param(
            "ssssss",
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword
        );
    }

    $stmt->execute();
    $result = $stmt->get_result();
    ?>

    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Utility Bills Management</title>

    <style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: Arial, sans-serif;
        background: #f5f1e8;
        color: #493b2f;
        padding: 25px;
    }

    .page-heading {
        display: flex;
        align-items: center;
        gap: 14px;
        margin-bottom: 22px;
    }

    .heading-icon {
        width: 50px;
        height: 50px;
        border-radius: 14px;
        background: #e6eadc;
        color: #626d49;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
    }

    .page-heading h1 {
        font-size: 24px;
        margin-bottom: 6px;
    }

    .page-heading p,
    .card-header p {
        color: #8b8175;
        font-size: 13px;
    }

    .card {
        background: #fffefa;
        padding: 24px;
        border-radius: 15px;
        border: 1px solid #e8e0d3;
        box-shadow: 0 3px 12px rgba(73,59,47,.04);
        margin-bottom: 22px;
    }

    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 22px;
    }

    .card-header h2 {
        font-size: 17px;
    }

    .card-header p {
        margin-top: 5px;
    }

    .card-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #edf0e6;
        color: #626d49;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 21px;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 17px 20px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
    }

    label {
        font-size: 12px;
        font-weight: bold;
        color: #625548;
        margin-bottom: 8px;
    }

    input, select {
        width: 100%;
        padding: 12px 13px;
        border: 1px solid #e2d9ca;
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

    input[readonly] {
        background: #edf0e6;
        color: #52613c;
        font-weight: bold;
    }

    .helper-text {
        font-size: 11px;
        color: #8b8175;
        margin-top: 6px;
    }

    .calculation-box {
        grid-column: 1 / -1;
        background: #f4f2e9;
        border: 1px solid #e8e0d3;
        border-radius: 10px;
        padding: 16px;
        display: none;
    }

    .calculation-box h3 {
        font-size: 13px;
        margin-bottom: 10px;
    }

    .calculation-row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        margin: 7px 0;
        font-size: 13px;
    }

    .calculation-total {
        border-top: 1px solid #ded7c9;
        padding-top: 10px;
        margin-top: 10px;
        font-weight: bold;
        color: #626d49;
    }

    .btn {
        display: inline-block;
        border: none;
        border-radius: 8px;
        padding: 11px 16px;
        text-decoration: none;
        font-size: 12px;
        font-weight: bold;
        cursor: pointer;
    }

    .btn-primary {
        background: #77815a;
        color: white;
    }

    .btn-primary:hover {
        background: #626d49;
    }

    .btn-edit {
        background: #e6eadc;
        color: #626d49;
    }

    .btn-delete {
        background: #f5e5df;
        color: #a34f3d;
    }

    .btn-clear {
        background: #eee9df;
        color: #625548;
    }

    .form-actions {
        margin-top: 21px;
    }

    .message, .error {
        padding: 13px 16px;
        border-radius: 9px;
        margin-bottom: 18px;
        font-size: 13px;
    }

    .message {
        background: #edf0e6;
        color: #52613c;
        border: 1px solid #dce3d0;
    }

    .error {
        background: #f8e9e4;
        color: #a34f3d;
        border: 1px solid #efd5cc;
    }

    .search-form {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 19px;
    }

    .search-form input {
        max-width: 350px;
    }

    .table-wrapper {
        width: 100%;
        overflow-x: auto;
        border: 1px solid #eee8dd;
        border-radius: 10px;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        min-width: 1150px;
    }

    th {
        background: #f4f2e9;
        color: #746858;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: .4px;
        text-align: left;
        padding: 15px 13px;
        border-bottom: 1px solid #e8e0d3;
        white-space: nowrap;
    }

    td {
        padding: 14px 13px;
        border-bottom: 1px solid #eee8dd;
        font-size: 12px;
        color: #746858;
        vertical-align: middle;
    }

    tbody tr:last-child td {
        border-bottom: none;
    }

    tbody tr:hover {
        background: #faf8f1;
    }

    .tenant-name {
        color: #493b2f;
        font-weight: bold;
    }

    .room-number {
        color: #626d49;
        font-weight: bold;
    }

    .amount {
        font-weight: bold;
        color: #493b2f;
        white-space: nowrap;
    }

    .status {
        display: inline-block;
        padding: 6px 11px;
        border-radius: 20px;
        font-size: 10px;
        font-weight: bold;
    }

    .status-paid {
        background: #e5eddf;
        color: #557047;
    }

    .status-unpaid {
        background: #f5edda;
        color: #92733c;
    }

    .status-overdue {
        background: #f5e5df;
        color: #a34f3d;
    }

    .actions {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
    }

    .actions .btn {
        padding: 8px 11px;
        font-size: 11px;
    }

    .empty {
        text-align: center;
        padding: 35px;
        color: #a49a8c;
    }

    .rate-info {
        background: #edf0e6;
        color: #52613c;
        border-radius: 10px;
        padding: 13px 15px;
        font-size: 12px;
        margin-bottom: 18px;
    }

    @media(max-width:700px) {
        body {
            padding: 15px;
        }

        .form-grid {
            grid-template-columns: 1fr;
        }

        .card {
            padding: 17px;
        }

        .calculation-box {
            grid-column: auto;
        }

        .search-form input {
            max-width: 100%;
            flex: 1 1 100%;
        }
    }
    </style>
    </head>

    <body>

    <div class="page-heading">
        <div class="heading-icon">💡</div>
        <div>
            <h1>Utility Bills Management</h1>
            <p>Manage meter readings and automatically calculate utility bills.</p>
        </div>
    </div>

    <div class="rate-info">
        <strong>Current rates:</strong>
        Electricity ₱15.00/kWh |
        Water ₱30.00/m³ |
        Internet ₱500.00/month
    </div>

    <?php if (isset($_GET["success"])): ?>

        <?php if ($_GET["success"] === "added"): ?>
            <div class="message">✓ Utility bill added successfully!</div>

        <?php elseif ($_GET["success"] === "deleted"): ?>
            <div class="message">✓ Utility bill deleted successfully!</div>

        <?php elseif ($_GET["success"] === "linked"): ?>
            <div class="error">
                This utility bill is already linked to a payment and cannot be deleted.
            </div>
        <?php endif; ?>

    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="error">
            ⚠ <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- ADD BILL -->
    <div class="card">

        <div class="card-header">
            <div>
                <h2>Add New Utility Bill</h2>
                <p>Enter meter readings to automatically calculate the bill.</p>
            </div>
            <div class="card-icon">＋</div>
        </div>

        <form method="POST" id="billForm">

            <div class="form-grid">

                <div class="form-group">
                    <label>Tenant / Room</label>

                    <select name="contract_id" id="contract_id" required>
                        <option value="">Select Tenant and Room</option>

                        <?php if ($contracts && $contracts->num_rows > 0): ?>
                            <?php while ($contract = $contracts->fetch_assoc()): ?>
                                <option value="<?= (int)$contract["contract_id"] ?>">
                                    <?= htmlspecialchars(
                                        $contract["first_name"] . " " .
                                        $contract["last_name"] .
                                        " - Room " . $contract["room_number"]
                                    ) ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Bill Type</label>

                    <select name="bill_type" id="bill_type" required>
                        <option value="">Select Bill Type</option>
                        <option value="Electricity">Electricity</option>
                        <option value="Water">Water</option>
                        <option value="Internet">Internet</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Billing Month</label>
                    <input type="month" name="billing_month" id="billing_month" required>
                </div>

                <div class="form-group" id="previousGroup" style="display:none;">
                    <label>Previous Meter Reading</label>

                    <input
                        type="number"
                        name="previous_reading"
                        id="previous_reading"
                        min="0"
                        step="0.01"
                    >

                    <div class="helper-text" id="previousHelp">
                        Enter the initial meter reading.
                    </div>
                </div>

                <div class="form-group" id="currentGroup" style="display:none;">
                    <label>Current Meter Reading</label>

                    <input
                        type="number"
                        name="current_reading"
                        id="current_reading"
                        min="0"
                        step="0.01"
                    >

                    <div class="helper-text">
                        Enter the latest meter reading.
                    </div>
                </div>

                <div class="form-group" id="amountGroup" style="display:none;">
                    <label>Amount (₱)</label>

                    <input
                        type="number"
                        name="amount"
                        id="amount"
                        min="0.01"
                        step="0.01"
                    >

                    <div class="helper-text">
                        Enter the additional charge.
                    </div>
                </div>

                <div class="form-group">
                    <label>Due Date</label>
                    <input type="date" name="due_date" required>
                </div>

                <div class="calculation-box" id="calculationBox">
                    <h3>Automatic Bill Computation</h3>

                    <div class="calculation-row">
                        <span>Previous reading</span>
                        <strong id="displayPrevious">0</strong>
                    </div>

                    <div class="calculation-row">
                        <span>Current reading</span>
                        <strong id="displayCurrent">0</strong>
                    </div>

                    <div class="calculation-row">
                        <span>Consumption</span>
                        <strong id="displayConsumption">0</strong>
                    </div>

                    <div class="calculation-row">
                        <span>Rate</span>
                        <strong id="displayRate">₱0.00</strong>
                    </div>

                    <div class="calculation-row calculation-total">
                        <span>Total Bill</span>
                        <strong id="displayTotal">₱0.00</strong>
                    </div>
                </div>

                <div class="calculation-box" id="fixedBox">
                    <h3>Fixed Monthly Internet Charge</h3>

                    <div class="calculation-row calculation-total">
                        <span>Total Bill</span>
                        <strong>₱500.00</strong>
                    </div>
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" name="add_bill" class="btn btn-primary">
                    + Add Utility Bill
                </button>
            </div>

        </form>
    </div>

    <!-- BILL LIST -->
    <div class="card">

        <div class="card-header">
            <div>
                <h2>Utility Bills List</h2>
                <p>View and manage tenant utility bills and meter readings.</p>
            </div>
            <div class="card-icon">📋</div>
        </div>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search tenant, room, bill type..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <button type="submit" class="btn btn-primary">
                Search
            </button>

            <a href="utility_bills.php" class="btn btn-clear">
                Clear
            </a>

        </form>

        <div class="table-wrapper">

            <table>
                <thead>
                    <tr>
                        <th>Tenant</th>
                        <th>Room</th>
                        <th>Bill Type</th>
                        <th>Billing Month</th>
                        <th>Previous</th>
                        <th>Current</th>
                        <th>Consumption</th>
                        <th>Rate</th>
                        <th>Amount</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($result && $result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <?php
                            $statusClass = "status-unpaid";

                            if ($row["status"] === "Paid") {
                                $statusClass = "status-paid";
                            } elseif ($row["status"] === "Overdue") {
                                $statusClass = "status-overdue";
                            }
                            ?>

                            <tr>
                                <td class="tenant-name">
                                    <?= htmlspecialchars(
                                        $row["first_name"] . " " . $row["last_name"]
                                    ) ?>
                                </td>

                                <td class="room-number">
                                    <?= htmlspecialchars($row["room_number"]) ?>
                                </td>

                                <td><?= htmlspecialchars($row["bill_type"]) ?></td>
                                <td><?= htmlspecialchars($row["billing_month"]) ?></td>

                                <td>
                                    <?= $row["previous_reading"] !== null
                                        ? number_format((float)$row["previous_reading"], 2)
                                        : "—" ?>
                                </td>

                                <td>
                                    <?= $row["current_reading"] !== null
                                        ? number_format((float)$row["current_reading"], 2)
                                        : "—" ?>
                                </td>

                                <td>
                                    <?= $row["consumption"] !== null
                                        ? number_format((float)$row["consumption"], 2)
                                        : "—" ?>
                                </td>

                                <td>
                                    <?= $row["rate_per_unit"] !== null
                                        ? "₱" . number_format((float)$row["rate_per_unit"], 2)
                                        : "—" ?>
                                </td>

                                <td class="amount">
                                    ₱<?= number_format((float)$row["amount"], 2) ?>
                                </td>

                                <td><?= htmlspecialchars($row["due_date"]) ?></td>

                                <td>
                                    <span class="status <?= $statusClass ?>">
                                        <?= htmlspecialchars($row["status"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="actions">
                                        <a
                                            href="edit_utility_bill.php?id=<?= (int)$row["bill_id"] ?>"
                                            class="btn btn-edit"
                                        >
                                            Edit
                                        </a>

                                        <a
                                            href="utility_bills.php?delete=<?= (int)$row["bill_id"] ?>"
                                            class="btn btn-delete"
                                            onclick="return confirm('Are you sure you want to delete this bill?')"
                                        >
                                            Delete
                                        </a>
                                    </div>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="12" class="empty">
                                No utility bills found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </div>
    </div>

    <script>
    const contractInput = document.getElementById("contract_id");
    const billTypeInput = document.getElementById("bill_type");
    const monthInput = document.getElementById("billing_month");

    const previousInput = document.getElementById("previous_reading");
    const currentInput = document.getElementById("current_reading");

    const previousGroup = document.getElementById("previousGroup");
    const currentGroup = document.getElementById("currentGroup");
    const amountGroup = document.getElementById("amountGroup");

    const amountInput = document.getElementById("amount");
    const calculationBox = document.getElementById("calculationBox");
    const fixedBox = document.getElementById("fixedBox");

    const rates = {
        Electricity: 15,
        Water: 30
    };

    function money(value) {
        return "₱" + Number(value).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function resetFields() {
        previousInput.value = "";
        currentInput.value = "";
        previousInput.readOnly = false;

        document.getElementById("previousHelp").textContent =
            "Enter the initial meter reading.";

        document.getElementById("displayPrevious").textContent = "0";
        document.getElementById("displayCurrent").textContent = "0";
        document.getElementById("displayConsumption").textContent = "0";
        document.getElementById("displayRate").textContent = "₱0.00";
        document.getElementById("displayTotal").textContent = "₱0.00";
    }

    function calculateBill() {
        const type = billTypeInput.value;

        if (!rates[type]) return;

        const previous = parseFloat(previousInput.value);
        const current = parseFloat(currentInput.value);

        if (
            !Number.isFinite(previous) ||
            !Number.isFinite(current) ||
            previous < 0 ||
            current < previous
        ) {
            document.getElementById("displayTotal").textContent =
                "Invalid reading";
            return;
        }

        const consumption = current - previous;
        const rate = rates[type];
        const total = consumption * rate;

        document.getElementById("displayPrevious").textContent =
            previous.toFixed(2);

        document.getElementById("displayCurrent").textContent =
            current.toFixed(2);

        document.getElementById("displayConsumption").textContent =
            consumption.toFixed(2) +
            (type === "Electricity" ? " kWh" : " m³");

        document.getElementById("displayRate").textContent = money(rate);
        document.getElementById("displayTotal").textContent = money(total);
    }

    async function loadPreviousReading() {
        resetFields();

        const type = billTypeInput.value;

        previousGroup.style.display = "none";
        currentGroup.style.display = "none";
        amountGroup.style.display = "none";
        calculationBox.style.display = "none";
        fixedBox.style.display = "none";

        if (type === "Electricity" || type === "Water") {

            previousGroup.style.display = "flex";
            currentGroup.style.display = "flex";
            calculationBox.style.display = "block";

            if (!contractInput.value || !monthInput.value) {
                document.getElementById("previousHelp").textContent =
                    "Select a tenant, room, and billing month first.";
                return;
            }

            document.getElementById("previousHelp").textContent =
                "Checking previous meter reading...";

            const params = new URLSearchParams({
                get_previous: "1",
                contract_id: contractInput.value,
                bill_type: type,
                billing_month: monthInput.value
            });

            try {
                const response = await fetch(
                    "utility_bills.php?" + params.toString()
                );

                const data = await response.json();

                if (data.success && data.has_previous) {
                    previousInput.value =
                        Number(data.previous_reading).toFixed(2);

                    previousInput.readOnly = true;

                    document.getElementById("previousHelp").textContent =
                        "Automatically retrieved from previous billing.";

                    calculateBill();
                } else {
                    previousInput.readOnly = false;

                    document.getElementById("previousHelp").textContent =
                        "First billing. Enter the initial previous reading.";
                }

            } catch (error) {
                document.getElementById("previousHelp").textContent =
                    "Unable to retrieve previous reading. Please refresh.";
            }

        } else if (type === "Internet") {

            fixedBox.style.display = "block";

        } else if (type === "Other") {

            amountGroup.style.display = "flex";
            amountInput.value = "";
        }
    }

    billTypeInput.addEventListener("change", loadPreviousReading);
    contractInput.addEventListener("change", loadPreviousReading);
    monthInput.addEventListener("change", loadPreviousReading);

    previousInput.addEventListener("input", calculateBill);
    currentInput.addEventListener("input", calculateBill);

    document.getElementById("billForm").addEventListener("submit", function(event) {

        const type = billTypeInput.value;

        if (type === "Electricity" || type === "Water") {

            const previous = parseFloat(previousInput.value);
            const current = parseFloat(currentInput.value);

            if (
                !Number.isFinite(previous) ||
                !Number.isFinite(current) ||
                previous < 0 ||
                current < previous
            ) {
                event.preventDefault();
                alert("Please enter valid meter readings. Current reading cannot be lower than previous reading.");
            }
        }

        if (type === "Other" && parseFloat(amountInput.value) <= 0) {
            event.preventDefault();
            alert("Please enter a valid amount.");
        }
    });
    </script>

    </body>
    </html>

    <?php
    $stmt->close();
    ?>
