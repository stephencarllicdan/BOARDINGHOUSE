
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

// ADD NEW ROOM
if (isset($_POST["add_room"])) {
    $room_number = trim($_POST["room_number"] ?? "");
    $room_type_id = (int)($_POST["room_type_id"] ?? 0);
    $status = $_POST["status"] ?? "Available";

    // Get automatic capacity and monthly rate from room_types.
    $typeStmt = $conn->prepare(
        "SELECT default_capacity, default_rate
         FROM room_types
         WHERE room_type_id = ?"
    );

    $typeStmt->bind_param("i", $room_type_id);
    $typeStmt->execute();
    $typeResult = $typeStmt->get_result();

    if ($typeResult && $typeResult->num_rows === 1) {
        $typeData = $typeResult->fetch_assoc();

        $capacity = (int)$typeData["default_capacity"];
        $monthly_rate = (float)$typeData["default_rate"];

        if ($monthly_rate <= 0) {
            $error = "Please set the monthly rate for this room type first.";
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO rooms
                (room_type_id, room_number, monthly_rate, capacity, status)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "isdis",
                $room_type_id,
                $room_number,
                $monthly_rate,
                $capacity,
                $status
            );

            if ($stmt->execute()) {
                header("Location: rooms.php?message=added");
                exit;
            } else {
                $error = "Unable to add room. Room number may already exist.";
            }
        }
    } else {
        $error = "Please select a valid room type.";
    }
}

// DELETE ROOM
if (isset($_GET["delete"])) {
    $room_id = (int)$_GET["delete"];

    $stmt = $conn->prepare(
        "DELETE FROM rooms WHERE room_id = ?"
    );

    $stmt->bind_param("i", $room_id);

    if ($stmt->execute()) {
        header("Location: rooms.php?message=deleted");
        exit;
    } else {
        $error = "Cannot delete this room because it is being used in another record.";
    }
}

// ROOM TYPES
$roomTypes = $conn->query(
    "SELECT room_type_id, type_name, default_capacity, default_rate
     FROM room_types
     ORDER BY type_name"
);

$roomTypeOptions = [];

if ($roomTypes) {
    while ($type = $roomTypes->fetch_assoc()) {
        $roomTypeOptions[] = $type;
    }
}

// SEARCH ROOMS
$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT rooms.*, room_types.type_name
         FROM rooms
         JOIN room_types
         ON rooms.room_type_id = room_types.room_type_id
         WHERE rooms.room_number LIKE ?
         OR room_types.type_name LIKE ?
         OR rooms.status LIKE ?
         ORDER BY rooms.room_id DESC"
    );

    $keyword = "%" . $search . "%";
    $stmt->bind_param("sss", $keyword, $keyword, $keyword);
    $stmt->execute();
    $rooms = $stmt->get_result();

} else {
    $rooms = $conn->query(
        "SELECT rooms.*, room_types.type_name
         FROM rooms
         JOIN room_types
         ON rooms.room_type_id = room_types.room_type_id
         ORDER BY rooms.room_id DESC"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Room Management</title>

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
    padding: 28px;
}

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 25px;
}

.heading-left {
    display: flex;
    align-items: center;
    gap: 14px;
}

.heading-icon {
    background: #edf0e6;
    color: #626d49;
    width: 49px;
    height: 49px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
}

.page-heading h1 {
    font-size: 25px;
    color: #493b2f;
    margin-bottom: 7px;
}

.page-heading p {
    color: #8b8175;
    font-size: 13px;
    line-height: 1.5;
}

.card {
    background: #fffefa;
    padding: 24px;
    border-radius: 13px;
    border: 1px solid #e8e0d3;
    box-shadow: 0 3px 10px rgba(73, 59, 47, .04);
    margin-bottom: 22px;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 21px;
}

.card-header h2 {
    font-size: 17px;
    color: #493b2f;
}

.card-header p {
    font-size: 12px;
    color: #a39a8f;
    margin-top: 6px;
}

.card-header-icon {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    background: #edf0e6;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

label {
    font-size: 12px;
    font-weight: bold;
    color: #665748;
    margin-bottom: 9px;
}

input,
select {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #ded6c9;
    border-radius: 8px;
    background: #fffefa;
    color: #493b2f;
    font-size: 13px;
    outline: none;
    transition: .2s;
}

input::placeholder {
    color: #b2a99d;
}

input:focus,
select:focus {
    border-color: #77815a;
    box-shadow: 0 0 0 3px rgba(119, 129, 90, .12);
}

input[readonly] {
    background: #f5f3ed;
    cursor: not-allowed;
}

.form-actions {
    margin-top: 21px;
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
    transition: .2s;
}

.btn-primary {
    background: #77815a;
    color: white;
}

.btn-primary:hover {
    background: #626d49;
}

.btn-edit {
    background: #edf0e6;
    color: #626d49;
}

.btn-edit:hover {
    background: #dfe5d4;
}

.btn-delete {
    background: #f7e8e4;
    color: #a34e3f;
}

.btn-delete:hover {
    background: #f0d8d1;
}

.btn-clear {
    background: #eee8dd;
    color: #665748;
}

.btn-clear:hover {
    background: #e3dacb;
}

.message,
.error {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 13px;
}

.message {
    background: #edf0e6;
    color: #626d49;
    border: 1px solid #dce2d1;
}

.error {
    background: #f7e8e4;
    color: #a34e3f;
    border: 1px solid #ecd0c8;
}

.search-form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 19px;
}

.search-form input {
    max-width: 370px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th {
    background: #edf0e6;
    color: #626d49;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .4px;
    text-align: left;
    padding: 15px 13px;
    border-bottom: 1px solid #dce2d1;
    white-space: nowrap;
}

td {
    padding: 14px 13px;
    border-bottom: 1px solid #eee9e0;
    font-size: 13px;
    color: #665748;
}

tbody tr:hover {
    background: #faf9f5;
}

tbody tr:last-child td {
    border-bottom: none;
}

.room-number {
    color: #493b2f;
    font-weight: bold;
}

.room-rate {
    color: #626d49;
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

.status-available {
    background: #edf0e6;
    color: #626d49;
}

.status-occupied {
    background: #e8edf2;
    color: #52677d;
}

.status-maintenance {
    background: #f7edda;
    color: #92703a;
}

.actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
}

.actions .btn {
    padding: 8px 12px;
    font-size: 11px;
}

.empty {
    text-align: center;
    padding: 30px;
    color: #a39a8f;
}

.table-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 15px;
}

.table-info p {
    color: #a39a8f;
    font-size: 12px;
}

@media(max-width: 700px) {
    body {
        padding: 15px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .card {
        padding: 18px;
    }

    .page-heading h1 {
        font-size: 21px;
    }

    .search-form {
        flex-direction: column;
    }

    .search-form input {
        max-width: 100%;
    }

    .search-form .btn {
        text-align: center;
    }
}
</style>
</head>

<body>

<div class="page-heading">
    <div class="heading-left">
        <div class="heading-icon">🚪</div>

        <div>
            <h1>Room Management</h1>
            <p>Manage and monitor your boarding house rooms.</p>
        </div>
    </div>
</div>

<!-- SUCCESS MESSAGES -->
<?php if (isset($_GET["message"])): ?>

    <?php if ($_GET["message"] === "added"): ?>
        <div class="message">
            ✓ Room added successfully!
        </div>

    <?php elseif ($_GET["message"] === "deleted"): ?>
        <div class="message">
            ✓ Room deleted successfully!
        </div>
    <?php endif; ?>

<?php endif; ?>

<!-- ERROR MESSAGE -->
<?php if (!empty($error)): ?>
    <div class="error">
        ⚠ <?php echo htmlspecialchars($error); ?>
    </div>
<?php endif; ?>


<!-- ADD ROOM FORM -->
<div class="card">

    <div class="card-header">
        <div>
            <h2>Add New Room</h2>
            <p>Enter the room information below.</p>
        </div>

        <div class="card-header-icon">➕</div>
    </div>

    <form method="POST">

        <div class="form-grid">

            <div class="form-group">
                <label>Room Number</label>

                <input
                    type="text"
                    name="room_number"
                    placeholder="Example: 105"
                    required
                >
            </div>

            <div class="form-group">
                <label>Room Type</label>

                <select name="room_type_id" id="room_type_id" required>
                    <option value="">Select Room Type</option>

                    <?php foreach ($roomTypeOptions as $type): ?>
                        <option
                            value="<?php echo (int)$type["room_type_id"]; ?>"
                            data-capacity="<?php echo (int)$type["default_capacity"]; ?>"
                            data-rate="<?php echo htmlspecialchars($type["default_rate"]); ?>"
                        >
                            <?php echo htmlspecialchars($type["type_name"]); ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="form-group">
                <label>Monthly Rate (₱)</label>

                <input
                    type="number"
                    name="monthly_rate_display"
                    id="monthly_rate"
                    min="0.01"
                    step="0.01"
                    placeholder="Select a room type first"
                    readonly
                    required
                >

                <small style="color:#a39a8f; margin-top:6px; font-size:11px;">
                    Monthly rate is automatically set based on the selected room type.
                </small>
            </div>

            <div class="form-group">
                <label>Room Capacity</label>

                <input
                    type="number"
                    name="capacity_display"
                    id="capacity"
                    min="1"
                    placeholder="Select a room type first"
                    readonly
                    required
                >

                <small style="color:#a39a8f; margin-top:6px; font-size:11px;">
                    Capacity is automatically set based on the selected room type.
                </small>
            </div>

            <div class="form-group">
                <label>Room Status</label>

                <select name="status" required>
                    <option value="Available">Available</option>
                    <option value="Occupied">Occupied</option>
                    <option value="Maintenance">Maintenance</option>
                </select>
            </div>

        </div>

        <div class="form-actions">
            <button type="submit" name="add_room" class="btn btn-primary">
                + Add Room
            </button>
        </div>

    </form>

</div>


<!-- ROOM LIST -->
<div class="card">

    <div class="card-header">
        <div>
            <h2>Room List</h2>
            <p>View, search, edit, and manage room records.</p>
        </div>

        <div class="card-header-icon">📋</div>
    </div>

    <form method="GET" class="search-form">

        <input
            type="text"
            name="search"
            placeholder="Search room number, type or status..."
            value="<?php echo htmlspecialchars($search); ?>"
        >

        <button type="submit" class="btn btn-primary">
            🔍 Search
        </button>

        <a href="rooms.php" class="btn btn-clear">
            Clear
        </a>

    </form>

    <div class="table-info">
        <p>
            Showing <?php echo $rooms ? $rooms->num_rows : 0; ?> room record(s)
        </p>

        <p>Room Management</p>
    </div>

    <div class="table-wrapper">

        <table>

            <thead>
                <tr>
                    <th>Room No.</th>
                    <th>Room Type</th>
                    <th>Monthly Rate</th>
                    <th>Capacity</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($rooms && $rooms->num_rows > 0): ?>

                    <?php while ($room = $rooms->fetch_assoc()): ?>

                        <tr>

                            <td class="room-number">
                                <?php echo htmlspecialchars($room["room_number"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($room["type_name"]); ?>
                            </td>

                            <td class="room-rate">
                                ₱<?php echo number_format((float)$room["monthly_rate"], 2); ?>
                            </td>

                            <td>
                                <?php echo (int)$room["capacity"]; ?> Person(s)
                            </td>

                            <td>

                                <?php
                                $statusClass = "status-available";

                                if ($room["status"] === "Occupied") {
                                    $statusClass = "status-occupied";
                                } elseif ($room["status"] === "Maintenance") {
                                    $statusClass = "status-maintenance";
                                }
                                ?>

                                <span class="status <?php echo $statusClass; ?>">
                                    <?php echo htmlspecialchars($room["status"]); ?>
                                </span>

                            </td>

                            <td>
                                <div class="actions">

                                    <a
                                        class="btn btn-edit"
                                        href="edit_room.php?id=<?php echo (int)$room["room_id"]; ?>"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        class="btn btn-delete"
                                        href="rooms.php?delete=<?php echo (int)$room["room_id"]; ?>"
                                        onclick="return confirm('Are you sure you want to delete this room?')"
                                    >
                                        Delete
                                    </a>

                                </div>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No rooms found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<script>
const roomTypeSelect = document.getElementById("room_type_id");
const capacityInput = document.getElementById("capacity");
const rateInput = document.getElementById("monthly_rate");

roomTypeSelect.addEventListener("change", function () {

    const selectedOption = this.options[this.selectedIndex];

    const defaultCapacity = selectedOption.getAttribute("data-capacity");
    const defaultRate = selectedOption.getAttribute("data-rate");

    capacityInput.value = defaultCapacity || "";
    rateInput.value = defaultRate || "";

});
</script>

</body>
</html>
