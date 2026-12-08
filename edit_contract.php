<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: contracts.php");
    exit;
}

$contract_id = (int) $_GET["id"];

// Get existing contract
$stmt = $conn->prepare(
    "SELECT * FROM rental_contracts WHERE contract_id = ?"
);
$stmt->bind_param("i", $contract_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: contracts.php");
    exit;
}

$contract = $result->fetch_assoc();

// Update contract
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $start_date = $_POST["start_date"];
    $end_date = $_POST["end_date"] !== "" ? $_POST["end_date"] : null;
    $monthly_rent = (float) $_POST["monthly_rent"];
    $status = $_POST["status"];

    $allowed_status = ["Active", "Completed", "Terminated"];

    if (
        $start_date === "" ||
        $monthly_rent <= 0 ||
        !in_array($status, $allowed_status, true) ||
        ($end_date !== null && $end_date < $start_date)
    ) {
        $error = "Please enter valid contract information.";
    } else {
        try {
            $conn->begin_transaction();

            // Lock the room
            $stmt = $conn->prepare(
                "SELECT capacity FROM rooms WHERE room_id = ? FOR UPDATE"
            );
            $stmt->bind_param("i", $contract["room_id"]);
            $stmt->execute();
            $room = $stmt->get_result()->fetch_assoc();

            if (!$room) {
                throw new Exception("Room not found.");
            }

            // Check room capacity if contract will be active
            if ($status === "Active" && $contract["status"] !== "Active") {
                $stmt = $conn->prepare(
                    "SELECT COUNT(*) AS total
                     FROM rental_contracts
                     WHERE room_id = ?
                     AND status = 'Active'
                     AND contract_id != ?"
                );

                $stmt->bind_param(
                    "ii",
                    $contract["room_id"],
                    $contract_id
                );

                $stmt->execute();
                $activeCount = (int) $stmt->get_result()->fetch_assoc()["total"];

                if ($activeCount >= (int) $room["capacity"]) {
                    throw new Exception("This room has reached its maximum capacity.");
                }
            }

            $stmt = $conn->prepare(
                "UPDATE rental_contracts
                 SET start_date = ?,
                     end_date = ?,
                     monthly_rent = ?,
                     status = ?
                 WHERE contract_id = ?"
            );

            $stmt->bind_param(
                "ssdsi",
                $start_date,
                $end_date,
                $monthly_rent,
                $status,
                $contract_id
            );

            $stmt->execute();

            // Update room status based on active contracts
            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS total
                 FROM rental_contracts
                 WHERE room_id = ? AND status = 'Active'"
            );

            $stmt->bind_param("i", $contract["room_id"]);
            $stmt->execute();

            $activeCount = (int) $stmt->get_result()->fetch_assoc()["total"];

            $newStatus = $activeCount > 0 ? "Occupied" : "Available";

            $stmt = $conn->prepare(
                "UPDATE rooms
                 SET status = ?
                 WHERE room_id = ? AND status != 'Maintenance'"
            );

            $stmt->bind_param(
                "si",
                $newStatus,
                $contract["room_id"]
            );

            $stmt->execute();

            $conn->commit();

            header("Location: contracts.php?message=updated");
            exit;

        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }

    $contract["start_date"] = $start_date;
    $contract["end_date"] = $end_date;
    $contract["monthly_rent"] = $monthly_rent;
    $contract["status"] = $status;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Rental Contract</title>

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
    padding: 25px;
}

.container {
    max-width: 780px;
    margin: 0 auto;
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
    padding: 28px;
    border: 1px solid #e8e0d3;
    border-radius: 15px;
    box-shadow: 0 3px 12px rgba(73, 59, 47, 0.04);
}

.card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 22px;
}

.card-title {
    color: #493b2f;
    font-size: 18px;
}

.card-description {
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

.info-box {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    background: #f4f2e9;
    border: 1px solid #e8e0d3;
    padding: 17px;
    border-radius: 11px;
    margin-bottom: 25px;
}

.info-item {
    min-width: 0;
}

.info-item small {
    display: block;
    color: #8b8175;
    font-size: 11px;
    margin-bottom: 7px;
}

.info-item strong {
    color: #626d49;
    font-size: 14px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 19px 20px;
}

.form-group {
    min-width: 0;
}

label {
    display: block;
    color: #625548;
    font-size: 12px;
    font-weight: bold;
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
    transition: .2s;
}

input:focus,
select:focus {
    border-color: #77815a;
    box-shadow: 0 0 0 3px rgba(119, 129, 90, .12);
}

.error {
    background: #f8e9e4;
    color: #a34f3d;
    border: 1px solid #efd5cc;
    padding: 13px 15px;
    border-radius: 9px;
    font-size: 13px;
    margin-bottom: 20px;
}

.button-group {
    display: flex;
    gap: 10px;
    margin-top: 27px;
    flex-wrap: wrap;
}

button,
.btn {
    display: inline-block;
    padding: 12px 19px;
    border: none;
    border-radius: 8px;
    font-size: 12px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    text-align: center;
    transition: .2s;
}

button {
    background: #77815a;
    color: #fff;
}

button:hover {
    background: #626d49;
}

.btn-back {
    background: #eee9df;
    color: #625548;
}

.btn-back:hover {
    background: #e3dccf;
}

@media(max-width: 600px) {
    body {
        padding: 15px;
    }

    .card {
        padding: 19px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .info-box {
        grid-template-columns: 1fr;
        gap: 15px;
    }

    .button-group {
        flex-direction: column;
    }

    button,
    .btn {
        width: 100%;
    }

    .page-header h1 {
        font-size: 21px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <div class="heading-icon">✏️</div>

        <div>
            <h1>Edit Rental Contract</h1>
            <p>Update the rental contract information below.</p>
        </div>
    </div>

    <div class="card">

        <div class="card-header">
            <div>
                <h2 class="card-title">Contract Information</h2>
                <p class="card-description">
                    Review and update the details of this rental contract.
                </p>
            </div>

            <div class="card-icon">📄</div>
        </div>

        <div class="info-box">

            <div class="info-item">
                <small>Contract ID</small>
                <strong>#<?php echo (int) $contract["contract_id"]; ?></strong>
            </div>

            <div class="info-item">
                <small>Tenant ID</small>
                <strong>#<?php echo (int) $contract["tenant_id"]; ?></strong>
            </div>

            <div class="info-item">
                <small>Room ID</small>
                <strong>#<?php echo (int) $contract["room_id"]; ?></strong>
            </div>

        </div>

        <?php if ($error !== ""): ?>
            <div class="error">
                ⚠ <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Start Date</label>
                    <input
                        type="date"
                        name="start_date"
                        value="<?php echo htmlspecialchars($contract["start_date"]); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>End Date (Optional)</label>
                    <input
                        type="date"
                        name="end_date"
                        value="<?php echo htmlspecialchars($contract["end_date"] ?? ""); ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Monthly Rent (₱)</label>
                    <input
                        type="number"
                        name="monthly_rent"
                        min="0.01"
                        step="0.01"
                        value="<?php echo htmlspecialchars($contract["monthly_rent"]); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Contract Status</label>

                    <select name="status" required>

                        <option value="Active"
                            <?php echo $contract["status"] === "Active" ? "selected" : ""; ?>>
                            Active
                        </option>

                        <option value="Completed"
                            <?php echo $contract["status"] === "Completed" ? "selected" : ""; ?>>
                            Completed
                        </option>

                        <option value="Terminated"
                            <?php echo $contract["status"] === "Terminated" ? "selected" : ""; ?>>
                            Terminated
                        </option>

                    </select>
                </div>

            </div>

            <div class="button-group">

                <button type="submit">
                    ✓ Save Changes
                </button>

                <a href="contracts.php" class="btn btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>