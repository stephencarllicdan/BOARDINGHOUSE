
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

// ADD RENTAL CONTRACT
if (isset($_POST["add_contract"])) {
    $tenant_id = (int)($_POST["tenant_id"] ?? 0);
    $room_id = (int)($_POST["room_id"] ?? 0);
    $start_date = $_POST["start_date"] ?? "";
    $end_date = !empty($_POST["end_date"]) ? $_POST["end_date"] : null;

    if (
        $tenant_id <= 0 ||
        $room_id <= 0 ||
        $start_date === "" ||
        ($end_date !== null && $end_date < $start_date)
    ) {
        $error = "Please enter valid contract information.";
    } else {
        try {
            $conn->begin_transaction();

            // GET ROOM INFORMATION
            $stmt = $conn->prepare(
                "SELECT monthly_rate, status
                 FROM rooms
                 WHERE room_id = ?
                 FOR UPDATE"
            );
            $stmt->bind_param("i", $room_id);
            $stmt->execute();
            $roomResult = $stmt->get_result();

            if ($roomResult->num_rows === 0) {
                throw new Exception("Selected room does not exist.");
            }

            $room = $roomResult->fetch_assoc();

            if ($room["status"] !== "Available") {
                throw new Exception("This room is not available.");
            }

            // GET MONTHLY RENT FROM ROOM
            $monthly_rent = (float)$room["monthly_rate"];

            if ($monthly_rent <= 0) {
                throw new Exception("This room has no valid monthly rate.");
            }

            // CHECK TENANT ACTIVE CONTRACT
            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS total
                 FROM rental_contracts
                 WHERE tenant_id = ? AND status = 'Active'"
            );
            $stmt->bind_param("i", $tenant_id);
            $stmt->execute();

            $tenantActive = (int)$stmt->get_result()->fetch_assoc()["total"];

            if ($tenantActive > 0) {
                throw new Exception("This tenant already has an active contract.");
            }

            // INSERT CONTRACT
            $stmt = $conn->prepare(
                "INSERT INTO rental_contracts
                (tenant_id, room_id, start_date, end_date, monthly_rent, status)
                VALUES (?, ?, ?, ?, ?, 'Active')"
            );

            $stmt->bind_param(
                "iissd",
                $tenant_id,
                $room_id,
                $start_date,
                $end_date,
                $monthly_rent
            );

            $stmt->execute();

            // UPDATE ROOM STATUS
            $stmt = $conn->prepare(
                "UPDATE rooms
                 SET status = 'Occupied'
                 WHERE room_id = ?"
            );
            $stmt->bind_param("i", $room_id);
            $stmt->execute();

            $conn->commit();

            header("Location: contracts.php?message=added");
            exit;

        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

// DELETE RENTAL CONTRACT
if (isset($_GET["delete"]) && is_numeric($_GET["delete"])) {
    $contract_id = (int)$_GET["delete"];

    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare(
            "SELECT room_id
             FROM rental_contracts
             WHERE contract_id = ?
             FOR UPDATE"
        );
        $stmt->bind_param("i", $contract_id);
        $stmt->execute();

        $contractResult = $stmt->get_result();

        if ($contractResult->num_rows === 0) {
            throw new Exception("Contract not found.");
        }

        $contract = $contractResult->fetch_assoc();
        $room_id = (int)$contract["room_id"];

        // CHECK LINKED RECORDS
        $stmt = $conn->prepare(
            "SELECT
                (SELECT COUNT(*) FROM payments WHERE contract_id = ?) AS payment_count,
                (SELECT COUNT(*) FROM utility_bills WHERE contract_id = ?) AS bill_count"
        );
        $stmt->bind_param("ii", $contract_id, $contract_id);
        $stmt->execute();

        $linkedRecords = $stmt->get_result()->fetch_assoc();

        if (
            $linkedRecords["payment_count"] > 0 ||
            $linkedRecords["bill_count"] > 0
        ) {
            throw new Exception(
                "This contract has payment or utility records and cannot be deleted."
            );
        }

        // DELETE CONTRACT
        $stmt = $conn->prepare(
            "DELETE FROM rental_contracts
             WHERE contract_id = ?"
        );
        $stmt->bind_param("i", $contract_id);
        $stmt->execute();

        // CHECK REMAINING ACTIVE CONTRACTS
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total
             FROM rental_contracts
             WHERE room_id = ? AND status = 'Active'"
        );
        $stmt->bind_param("i", $room_id);
        $stmt->execute();

        $activeCount = (int)$stmt->get_result()->fetch_assoc()["total"];

        $newStatus = $activeCount > 0 ? "Occupied" : "Available";

        // RESTORE ROOM STATUS
        $stmt = $conn->prepare(
            "UPDATE rooms
             SET status = ?
             WHERE room_id = ? AND status != 'Maintenance'"
        );
        $stmt->bind_param("si", $newStatus, $room_id);
        $stmt->execute();

        $conn->commit();

        header("Location: contracts.php?message=deleted");
        exit;

    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
    }
}

// GET TENANTS WITHOUT ACTIVE CONTRACTS
$tenants = $conn->query(
    "SELECT t.tenant_id, t.first_name, t.last_name
     FROM tenants t
     WHERE NOT EXISTS (
         SELECT 1
         FROM rental_contracts rc
         WHERE rc.tenant_id = t.tenant_id
         AND rc.status = 'Active'
     )
     ORDER BY t.first_name"
);

// GET AVAILABLE ROOMS ONLY
$rooms = $conn->query(
    "SELECT room_id, room_number, monthly_rate
     FROM rooms
     WHERE status = 'Available'
     ORDER BY room_number"
);

// SEARCH CONTRACTS
$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT rc.*,
                CONCAT(t.first_name, ' ', t.last_name) AS tenant_name,
                r.room_number
         FROM rental_contracts rc
         JOIN tenants t ON rc.tenant_id = t.tenant_id
         JOIN rooms r ON rc.room_id = r.room_id
         WHERE CONCAT(t.first_name, ' ', t.last_name) LIKE ?
            OR r.room_number LIKE ?
            OR rc.status LIKE ?
         ORDER BY rc.contract_id DESC"
    );

    $keyword = "%" . $search . "%";
    $stmt->bind_param("sss", $keyword, $keyword, $keyword);
    $stmt->execute();
    $contracts = $stmt->get_result();

} else {
    $contracts = $conn->query(
        "SELECT rc.*,
                CONCAT(t.first_name, ' ', t.last_name) AS tenant_name,
                r.room_number
         FROM rental_contracts rc
         JOIN tenants t ON rc.tenant_id = t.tenant_id
         JOIN rooms r ON rc.room_id = r.room_id
         ORDER BY rc.contract_id DESC"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Rental Contract Management</title>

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

.container {
    max-width: 1400px;
    margin: auto;
}

.page-header {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 23px;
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
    flex-shrink: 0;
}

.page-header h1 {
    color: #493b2f;
    font-size: 24px;
    margin-bottom: 6px;
}

.page-header p {
    color: #8b8175;
    font-size: 13px;
}

.card {
    background: #fffefa;
    border: 1px solid #e8e0d3;
    border-radius: 15px;
    padding: 24px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px rgba(73, 59, 47, 0.04);
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 22px;
}

.card-header h2 {
    color: #493b2f;
    font-size: 17px;
}

.subtitle {
    color: #8b8175;
    font-size: 12px;
    margin-top: 6px;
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
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px 20px;
}

.form-group {
    min-width: 0;
}

label {
    display: block;
    font-size: 12px;
    font-weight: bold;
    color: #625548;
    margin-bottom: 8px;
}

input,
select {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #e2d9ca;
    border-radius: 9px;
    font-size: 13px;
    color: #493b2f;
    background: #fffefa;
    outline: none;
    font-family: Arial, sans-serif;
    transition: .2s;
}

input:focus,
select:focus {
    border-color: #77815a;
    box-shadow: 0 0 0 3px rgba(119, 129, 90, .12);
}

input::placeholder {
    color: #aaa092;
}

input[readonly] {
    background: #f4f2e9;
    cursor: not-allowed;
}

.btn {
    display: inline-block;
    padding: 11px 16px;
    border: none;
    border-radius: 8px;
    font-size: 12px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    text-align: center;
    transition: .2s;
}

.btn-primary {
    background: #77815a;
    color: #ffffff;
}

.btn-primary:hover {
    background: #626d49;
}

.btn-secondary {
    background: #eee9df;
    color: #625548;
}

.btn-secondary:hover {
    background: #e3dccf;
}

.btn-edit {
    background: #e6eadc;
    color: #626d49;
    padding: 8px 11px;
}

.btn-edit:hover {
    background: #d9e0cb;
}

.btn-delete {
    background: #f5e5df;
    color: #a34f3d;
    padding: 8px 11px;
}

.btn-delete:hover {
    background: #efd5cc;
}

.form-actions {
    margin-top: 21px;
}

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
}

.success {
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
    margin: 20px 0;
    flex-wrap: wrap;
}

.search-form input {
    max-width: 380px;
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
    min-width: 950px;
}

th {
    background: #f4f2e9;
    color: #746858;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .4px;
    font-weight: bold;
    padding: 15px 13px;
    text-align: left;
    border-bottom: 1px solid #e8e0d3;
    white-space: nowrap;
}

td {
    padding: 14px 13px;
    border-bottom: 1px solid #eee8dd;
    font-size: 13px;
    color: #746858;
    vertical-align: middle;
}

tbody tr:last-child td {
    border-bottom: none;
}

tbody tr:hover {
    background: #faf8f1;
}

.contract-id {
    color: #8b8175;
    font-weight: bold;
}

.tenant-name {
    color: #493b2f;
    font-weight: bold;
}

.room-number {
    color: #626d49;
    font-weight: bold;
}

.rent {
    color: #493b2f;
    font-weight: bold;
    white-space: nowrap;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
    white-space: nowrap;
}

.active {
    background: #e5eddf;
    color: #557047;
}

.completed {
    background: #e6ebf1;
    color: #5c7188;
}

.terminated {
    background: #f5e5df;
    color: #a34f3d;
}

.actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #a49a8c;
}

@media(max-width: 700px) {
    body {
        padding: 15px;
    }

    .card {
        padding: 17px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .page-header h1 {
        font-size: 21px;
    }

    .search-form input {
        max-width: 100%;
        flex: 1 1 100%;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <div class="heading-icon">📄</div>

        <div>
            <h1>Rental Contract Management</h1>
            <p>Create and manage rental agreements between tenants and boarding house rooms.</p>
        </div>
    </div>

    <?php if (isset($_GET["message"])): ?>
        <div class="alert success">
            <?php
            $messages = [
                "added" => "Rental contract added successfully!",
                "updated" => "Rental contract updated successfully!",
                "deleted" => "Rental contract deleted successfully!"
            ];

            echo htmlspecialchars(
                $messages[$_GET["message"]] ?? "Operation completed."
            );
            ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert error">
            ⚠ <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <!-- ADD CONTRACT -->
    <div class="card">

        <div class="card-header">
            <div>
                <h2>Add New Rental Contract</h2>
                <div class="subtitle">
                    Enter the tenant, room, and rental agreement information.
                </div>
            </div>

            <div class="card-icon">＋</div>
        </div>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Select Tenant</label>

                    <select name="tenant_id" required>
                        <option value="">Select Tenant</option>

                        <?php while ($tenant = $tenants->fetch_assoc()): ?>
                            <option value="<?php echo (int)$tenant["tenant_id"]; ?>">
                                <?php echo htmlspecialchars(
                                    $tenant["first_name"] . " " . $tenant["last_name"]
                                ); ?>
                            </option>
                        <?php endwhile; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Select Available Room</label>

                    <select name="room_id" id="room_id" required>
                        <option value="">Select Available Room</option>

                        <?php while ($room = $rooms->fetch_assoc()): ?>
                            <option
                                value="<?php echo (int)$room["room_id"]; ?>"
                                data-rate="<?php echo htmlspecialchars($room["monthly_rate"]); ?>"
                            >
                                Room <?php echo htmlspecialchars($room["room_number"]); ?>
                                - ₱<?php echo number_format((float)$room["monthly_rate"], 2); ?>
                            </option>
                        <?php endwhile; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Start Date</label>
                    <input type="date" name="start_date" required>
                </div>

                <div class="form-group">
                    <label>End Date (Optional)</label>
                    <input type="date" name="end_date">
                </div>

                <div class="form-group">
                    <label>Monthly Rent (₱)</label>
                    <input
                        type="number"
                        name="monthly_rent"
                        id="monthly_rent"
                        min="0.01"
                        step="0.01"
                        placeholder="Automatically set based on selected room"
                        readonly
                        required
                    >
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" name="add_contract" class="btn btn-primary">
                    + Add Contract
                </button>
            </div>

        </form>

    </div>

    <!-- CONTRACT LIST -->
    <div class="card">

        <div class="card-header">
            <div>
                <h2>Rental Contract List</h2>
                <div class="subtitle">
                    View, search, edit, and manage all rental contracts.
                </div>
            </div>

            <div class="card-icon">📋</div>
        </div>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search tenant, room or status..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button type="submit" class="btn btn-primary">
                🔍 Search
            </button>

            <a href="contracts.php" class="btn btn-secondary">
                Reset
            </a>

        </form>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Contract ID</th>
                        <th>Tenant</th>
                        <th>Room No.</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Monthly Rent</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($contracts && $contracts->num_rows > 0): ?>

                        <?php while ($contract = $contracts->fetch_assoc()): ?>

                            <tr>
                                <td class="contract-id">
                                    #<?php echo (int)$contract["contract_id"]; ?>
                                </td>

                                <td class="tenant-name">
                                    <?php echo htmlspecialchars($contract["tenant_name"]); ?>
                                </td>

                                <td class="room-number">
                                    <?php echo htmlspecialchars($contract["room_number"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($contract["start_date"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($contract["end_date"] ?: "Ongoing"); ?>
                                </td>

                                <td class="rent">
                                    ₱<?php echo number_format((float)$contract["monthly_rent"], 2); ?>
                                </td>

                                <td>
                                    <?php
                                    $statusClass = "active";

                                    if ($contract["status"] === "Completed") {
                                        $statusClass = "completed";
                                    } elseif ($contract["status"] === "Terminated") {
                                        $statusClass = "terminated";
                                    }
                                    ?>

                                    <span class="status <?php echo $statusClass; ?>">
                                        <?php echo htmlspecialchars($contract["status"]); ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="actions">

                                        <a
                                            class="btn btn-edit"
                                            href="edit_contract.php?id=<?php echo (int)$contract["contract_id"]; ?>"
                                        >
                                            Edit
                                        </a>

                                        <a
                                            class="btn btn-delete"
                                            href="contracts.php?delete=<?php echo (int)$contract["contract_id"]; ?>"
                                            onclick="return confirm('Are you sure you want to delete this contract?')"
                                        >
                                            Delete
                                        </a>

                                    </div>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty">
                                No rental contracts found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<script>
const roomSelect = document.getElementById("room_id");
const rentInput = document.getElementById("monthly_rent");

roomSelect.addEventListener("change", function () {
    const selectedOption = this.options[this.selectedIndex];
    const rate = selectedOption.getAttribute("data-rate");

    rentInput.value = rate || "";
});
</script>

</body>
</html>
