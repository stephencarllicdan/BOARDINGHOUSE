<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: maintenance.php");
    exit;
}

$request_id = (int) $_GET["id"];
$message = "";

// GET EXISTING REQUEST
$stmt = $conn->prepare(
    "SELECT * FROM maintenance_requests WHERE request_id = ?"
);
$stmt->bind_param("i", $request_id);
$stmt->execute();

$result = $stmt->get_result();
$request = $result->fetch_assoc();
$stmt->close();

if (!$request) {
    header("Location: maintenance.php");
    exit;
}

// UPDATE REQUEST
if (isset($_POST["update_request"])) {
    $room_id = (int) $_POST["room_id"];

    $tenant_id = !empty($_POST["tenant_id"])
        ? (int) $_POST["tenant_id"]
        : null;

    $issue_title = trim($_POST["issue_title"]);
    $description = trim($_POST["description"]);
    $request_date = $_POST["request_date"];
    $status = $_POST["status"];
    $remarks = trim($_POST["remarks"]);

    $allowed_status = ["Pending", "In Progress", "Completed"];

    if (
        $room_id <= 0 ||
        $issue_title === "" ||
        $description === "" ||
        $request_date === "" ||
        !in_array($status, $allowed_status, true)
    ) {
        $message = "Please complete all required fields correctly.";
    } else {
        $stmt = $conn->prepare(
            "UPDATE maintenance_requests
             SET room_id = ?, tenant_id = ?, issue_title = ?,
                 description = ?, request_date = ?, status = ?, remarks = ?
             WHERE request_id = ?"
        );

        $stmt->bind_param(
            "iisssssi",
            $room_id,
            $tenant_id,
            $issue_title,
            $description,
            $request_date,
            $status,
            $remarks,
            $request_id
        );

        if ($stmt->execute()) {
            $stmt->close();

            header("Location: maintenance.php?success=updated");
            exit;
        } else {
            $message = "Error updating request: " . $stmt->error;
            $stmt->close();
        }
    }

    // Keep submitted values if validation or update fails
    $request["room_id"] = $room_id;
    $request["tenant_id"] = $tenant_id;
    $request["issue_title"] = $issue_title;
    $request["description"] = $description;
    $request["request_date"] = $request_date;
    $request["status"] = $status;
    $request["remarks"] = $remarks;
}

// GET ROOMS
$rooms = $conn->query(
    "SELECT room_id, room_number
     FROM rooms
     ORDER BY room_number ASC"
);

// GET TENANTS
$tenants = $conn->query(
    "SELECT tenant_id, first_name, last_name
     FROM tenants
     ORDER BY first_name ASC"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Maintenance Request</title>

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
            margin: 0 auto;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h2 {
            color: #493b2f;
            font-size: 25px;
            margin-bottom: 7px;
            font-weight: 700;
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
        }

        .card-title {
            color: #493b2f;
            font-size: 19px;
            margin-bottom: 8px;
        }

        .card-description {
            color: #8b8175;
            font-size: 13px;
            margin-bottom: 25px;
        }

        .request-info {
            background: #edf0e6;
            border: 1px solid #dce2d0;
            padding: 16px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .request-info small {
            display: block;
            color: #77815a;
            font-size: 12px;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .request-info strong {
            color: #626d49;
            font-size: 16px;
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
            color: #493b2f;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #e2d9cb;
            border-radius: 9px;
            font-size: 14px;
            color: #493b2f;
            background: #fffefa;
            outline: none;
            transition: 0.2s;
            font-family: Arial, sans-serif;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #77815a;
            box-shadow: 0 0 0 3px rgba(119, 129, 90, 0.12);
        }

        input::placeholder,
        textarea::placeholder {
            color: #aaa094;
        }

        textarea {
            resize: vertical;
            min-height: 105px;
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

        button,
        .btn {
            display: inline-block;
            padding: 12px 21px;
            border: none;
            border-radius: 9px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: 0.2s;
            text-align: center;
        }

        button {
            background: #77815a;
            color: #ffffff;
        }

        button:hover {
            background: #626d49;
            transform: translateY(-1px);
        }

        .btn-back {
            background: #eee9df;
            color: #62574a;
        }

        .btn-back:hover {
            background: #e4dccf;
        }

        .form-note {
            font-size: 12px;
            color: #958a7d;
            margin-top: 7px;
        }

        @media (max-width: 600px) {
            body {
                padding: 18px;
            }

            .card {
                padding: 22px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 17px;
            }

            .form-group.full {
                grid-column: auto;
            }

            .button-group {
                flex-direction: column;
            }

            button,
            .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <h2>Edit Maintenance Request</h2>
        <p>Update and manage the maintenance request information.</p>
    </div>

    <div class="card">

        <h3 class="card-title">Maintenance Information</h3>

        <p class="card-description">
            Review and update the details of this maintenance request.
        </p>

        <div class="request-info">
            <small>Maintenance Request ID</small>
            <strong>#<?php echo (int) $request["request_id"]; ?></strong>
        </div>

        <?php if ($message !== ""): ?>
            <div class="error">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Room</label>

                    <select name="room_id" required>
                        <?php while ($room = $rooms->fetch_assoc()): ?>
                            <option
                                value="<?php echo (int) $room["room_id"]; ?>"
                                <?php echo ((int) $room["room_id"] === (int) $request["room_id"]) ? "selected" : ""; ?>
                            >
                                Room <?php echo htmlspecialchars($room["room_number"]); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Tenant (Optional)</label>

                    <select name="tenant_id">
                        <option value="">Not specified</option>

                        <?php while ($tenant = $tenants->fetch_assoc()): ?>
                            <option
                                value="<?php echo (int) $tenant["tenant_id"]; ?>"
                                <?php echo ((int) $tenant["tenant_id"] === (int) $request["tenant_id"]) ? "selected" : ""; ?>
                            >
                                <?php
                                echo htmlspecialchars(
                                    $tenant["first_name"] . " " . $tenant["last_name"]
                                );
                                ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group full">
                    <label>Issue Title</label>

                    <input
                        type="text"
                        name="issue_title"
                        placeholder="Enter maintenance issue"
                        value="<?php echo htmlspecialchars($request["issue_title"]); ?>"
                        required
                    >
                </div>

                <div class="form-group full">
                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Describe the maintenance issue"
                        required
                    ><?php echo htmlspecialchars($request["description"]); ?></textarea>
                </div>

                <div class="form-group">
                    <label>Request Date</label>

                    <input
                        type="date"
                        name="request_date"
                        value="<?php echo htmlspecialchars($request["request_date"]); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Status</label>

                    <select name="status" required>
                        <option value="Pending"
                            <?php echo $request["status"] === "Pending" ? "selected" : ""; ?>>
                            Pending
                        </option>

                        <option value="In Progress"
                            <?php echo $request["status"] === "In Progress" ? "selected" : ""; ?>>
                            In Progress
                        </option>

                        <option value="Completed"
                            <?php echo $request["status"] === "Completed" ? "selected" : ""; ?>>
                            Completed
                        </option>
                    </select>
                </div>

                <div class="form-group full">
                    <label>Remarks (Optional)</label>

                    <textarea
                        name="remarks"
                        placeholder="Enter additional remarks"
                    ><?php echo htmlspecialchars($request["remarks"] ?? ""); ?></textarea>
                </div>

            </div>

            <div class="button-group">

                <button type="submit" name="update_request">
                    Update Request
                </button>

                <a href="maintenance.php" class="btn btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>