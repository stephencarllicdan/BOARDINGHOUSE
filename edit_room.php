<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

// Get room ID
if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: rooms.php");
    exit;
}

$room_id = (int) $_GET["id"];

// Get existing room information
$stmt = $conn->prepare("SELECT * FROM rooms WHERE room_id = ?");
$stmt->bind_param("i", $room_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: rooms.php");
    exit;
}

$room = $result->fetch_assoc();
$stmt->close();

// Update room information
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $room_number = trim($_POST["room_number"]);
    $room_type_id = (int) $_POST["room_type_id"];
    $monthly_rate = (float) $_POST["monthly_rate"];
    $capacity = (int) $_POST["capacity"];
    $status = $_POST["status"];

    $allowed_status = ["Available", "Occupied", "Maintenance"];

    if (
        $room_number === "" ||
        $room_type_id <= 0 ||
        $monthly_rate <= 0 ||
        $capacity <= 0 ||
        !in_array($status, $allowed_status, true)
    ) {
        $error = "Please enter valid room information.";
    } else {
        $stmt = $conn->prepare(
            "UPDATE rooms
             SET room_number = ?,
                 room_type_id = ?,
                 monthly_rate = ?,
                 capacity = ?,
                 status = ?
             WHERE room_id = ?"
        );

        $stmt->bind_param(
            "sidisi",
            $room_number,
            $room_type_id,
            $monthly_rate,
            $capacity,
            $status,
            $room_id
        );

        if ($stmt->execute()) {
            $stmt->close();

            header("Location: rooms.php?message=updated");
            exit;
        } else {
            if ($stmt->errno == 1062) {
                $error = "That room number already exists.";
            } else {
                $error = "Unable to update room. Please try again.";
            }

            $stmt->close();
        }
    }

    // Keep entered values if validation or update fails
    $room["room_number"] = $room_number;
    $room["room_type_id"] = $room_type_id;
    $room["monthly_rate"] = $monthly_rate;
    $room["capacity"] = $capacity;
    $room["status"] = $status;
}

// Get room types
$roomTypes = $conn->query(
    "SELECT * FROM room_types ORDER BY type_name"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Room</title>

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

        .room-info {
            background: #edf0e6;
            border: 1px solid #dce2d0;
            padding: 16px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .room-info small {
            display: block;
            color: #77815a;
            font-size: 12px;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .room-info strong {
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
        select {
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
        select:focus {
            border-color: #77815a;
            box-shadow: 0 0 0 3px rgba(119, 129, 90, 0.12);
        }

        input::placeholder {
            color: #aaa094;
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

        @media (max-width: 600px) {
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

            button,
            .btn {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <h2>Edit Room</h2>
        <p>Update and manage the room information.</p>
    </div>

    <div class="card">

        <h3 class="card-title">Room Information</h3>

        <p class="card-description">
            Review and update the details of this room.
        </p>

        <div class="room-info">
            <small>Room ID</small>
            <strong>#<?php echo (int) $room_id; ?></strong>
        </div>

        <?php if ($error !== ""): ?>
            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Room Number</label>

                    <input
                        type="text"
                        name="room_number"
                        placeholder="Enter room number"
                        value="<?php echo htmlspecialchars($room["room_number"]); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Room Type</label>

                    <select name="room_type_id" required>
                        <?php while ($type = $roomTypes->fetch_assoc()): ?>
                            <option
                                value="<?php echo (int) $type["room_type_id"]; ?>"
                                <?php echo ($room["room_type_id"] == $type["room_type_id"]) ? "selected" : ""; ?>
                            >
                                <?php echo htmlspecialchars($type["type_name"]); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Monthly Rate (₱)</label>

                    <input
                        type="number"
                        name="monthly_rate"
                        min="0.01"
                        step="0.01"
                        value="<?php echo htmlspecialchars($room["monthly_rate"]); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Capacity</label>

                    <input
                        type="number"
                        name="capacity"
                        min="1"
                        value="<?php echo htmlspecialchars($room["capacity"]); ?>"
                        required
                    >
                </div>

                <div class="form-group full">
                    <label>Room Status</label>

                    <select name="status" required>
                        <?php
                        $statuses = ["Available", "Occupied", "Maintenance"];

                        foreach ($statuses as $statusOption):
                        ?>
                            <option
                                value="<?php echo htmlspecialchars($statusOption); ?>"
                                <?php echo ($room["status"] === $statusOption) ? "selected" : ""; ?>
                            >
                                <?php echo htmlspecialchars($statusOption); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </div>

            <div class="button-group">

                <button type="submit">
                    Save Changes
                </button>

                <a href="rooms.php" class="btn btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>