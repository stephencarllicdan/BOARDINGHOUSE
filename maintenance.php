
<?php
session_start();
include 'config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$message = "";

// ADD MAINTENANCE REQUEST
if (isset($_POST['add_request'])) {
    $room_id = (int) $_POST['room_id'];
    $tenant_id = !empty($_POST['tenant_id']) ? (int) $_POST['tenant_id'] : null;
    $issue_title = trim($_POST['issue_title']);
    $description = trim($_POST['description']);
    $request_date = $_POST['request_date'];
    $status = $_POST['status'];
    $remarks = trim($_POST['remarks']);

    $stmt = $conn->prepare(
        "INSERT INTO maintenance_requests
        (room_id, tenant_id, issue_title, description, request_date, status, remarks)
        VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "iisssss",
        $room_id,
        $tenant_id,
        $issue_title,
        $description,
        $request_date,
        $status,
        $remarks
    );

    if ($stmt->execute()) {
        $stmt->close();
        header("Location: maintenance.php?success=added");
        exit();
    } else {
        $message = "Error adding request: " . $stmt->error;
    }

    $stmt->close();
}

// DELETE REQUEST
if (isset($_GET['delete'])) {
    $request_id = (int) $_GET['delete'];

    $stmt = $conn->prepare(
        "DELETE FROM maintenance_requests WHERE request_id = ?"
    );

    $stmt->bind_param("i", $request_id);

    if ($stmt->execute()) {
        $stmt->close();
        header("Location: maintenance.php?success=deleted");
        exit();
    } else {
        $message = "Unable to delete request.";
    }

    $stmt->close();
}

// GET ROOMS
$rooms = $conn->query(
    "SELECT room_id, room_number FROM rooms ORDER BY room_number ASC"
);

// GET TENANTS
$tenants = $conn->query(
    "SELECT tenant_id, first_name, last_name
     FROM tenants ORDER BY first_name ASC"
);

// SEARCH REQUESTS
$search = trim($_GET['search'] ?? '');

$sql = "SELECT
            mr.request_id,
            mr.issue_title,
            mr.description,
            mr.request_date,
            mr.status,
            mr.remarks,
            rm.room_number,
            t.first_name,
            t.last_name
        FROM maintenance_requests mr
        INNER JOIN rooms rm ON mr.room_id = rm.room_id
        LEFT JOIN tenants t ON mr.tenant_id = t.tenant_id";

if ($search !== '') {
    $sql .= " WHERE mr.issue_title LIKE ?
              OR mr.description LIKE ?
              OR mr.status LIKE ?
              OR rm.room_number LIKE ?
              OR t.first_name LIKE ?
              OR t.last_name LIKE ?";
}

$sql .= " ORDER BY mr.request_id DESC";

$stmt = $conn->prepare($sql);

if ($search !== '') {
    $keyword = "%$search%";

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

<title>Maintenance Requests</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

:root {
    --cream: #f5f1e8;
    --brown: #493b2f;
    --brown-light: #766352;
    --olive: #77815a;
    --olive-dark: #626d49;
    --white: #ffffff;
    --border: #e9e2d7;
    --muted: #93897d;
    --soft-green: #edf0e6;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--brown);
    padding: 28px;
}

.container {
    max-width: 1450px;
    margin: auto;
}

/* PAGE HEADER */

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.page-header h2 {
    font-family: 'Playfair Display', serif;
    color: var(--brown);
    font-size: 27px;
    margin-bottom: 7px;
}

.page-header p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.6;
}

.header-icon {
    width: 52px;
    height: 52px;
    background: var(--soft-green);
    border: 1px solid #dfe4d4;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

/* CARDS */

.card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 23px;
    box-shadow: 0 4px 14px rgba(73, 59, 47, .035);
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 22px;
}

.card-header h3 {
    color: var(--brown);
    font-size: 17px;
    margin-bottom: 6px;
}

.subtitle {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.6;
}

.card-heading-icon {
    width: 40px;
    height: 40px;
    border-radius: 11px;
    background: var(--soft-green);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.form-group {
    min-width: 0;
}

label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: var(--brown);
    margin-bottom: 8px;
}

input,
select,
textarea {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid var(--border);
    border-radius: 9px;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    color: var(--brown);
    background: #fcfbf8;
    outline: none;
    transition: .2s;
}

input:focus,
select:focus,
textarea:focus {
    border-color: var(--olive);
    box-shadow: 0 0 0 3px rgba(119, 129, 90, .10);
    background: white;
}

textarea {
    resize: vertical;
    min-height: 100px;
}

.full-width {
    grid-column: 1 / -1;
}

.form-actions {
    margin-top: 21px;
    display: flex;
    gap: 10px;
}

/* BUTTONS */

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    padding: 10px 15px;
    border: none;
    border-radius: 8px;
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: .2s;
    white-space: nowrap;
}

.btn-primary {
    background: var(--olive);
    color: white;
}

.btn-primary:hover {
    background: var(--olive-dark);
    transform: translateY(-1px);
}

.btn-secondary {
    background: #f2eee6;
    color: var(--brown-light);
    border: 1px solid var(--border);
}

.btn-secondary:hover {
    background: #e9e2d7;
}

.btn-edit {
    background: #edf0e6;
    color: var(--olive-dark);
    padding: 7px 11px;
}

.btn-edit:hover {
    background: #dfe5d1;
}

.btn-delete {
    background: #faece8;
    color: #a34e43;
    padding: 7px 11px;
}

.btn-delete:hover {
    background: #f5dcd6;
}

/* ALERTS */

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
}

.success {
    background: #edf0e6;
    color: #52623c;
    border: 1px solid #d9e0c9;
}

.error {
    background: #faece8;
    color: #a34e43;
    border: 1px solid #efd3cb;
}

/* SEARCH */

.search-form {
    display: flex;
    gap: 10px;
    margin-bottom: 21px;
}

.search-form input {
    max-width: 390px;
}

/* TABLE */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

th {
    background: #f7f5ef;
    color: var(--brown-light);
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .7px;
    font-weight: 800;
    padding: 15px 13px;
    text-align: left;
    border-bottom: 1px solid var(--border);
}

td {
    padding: 15px 13px;
    border-bottom: 1px solid #f0ece5;
    font-size: 12px;
    color: var(--brown-light);
    vertical-align: middle;
    line-height: 1.6;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: #fcfbf8;
}

.room-name {
    color: var(--brown);
    font-weight: 800;
}

.issue-name {
    color: var(--brown);
    font-weight: 700;
}

.actions {
    display: flex;
    gap: 7px;
    white-space: nowrap;
}

/* STATUS BADGES */

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.pending {
    background: #f7efda;
    color: #92702e;
}

.in-progress {
    background: #e7edf3;
    color: #526c83;
}

.completed {
    background: #e8eee1;
    color: #5c7045;
}

.empty {
    text-align: center;
    padding: 35px;
    color: var(--muted);
    font-size: 13px;
}

/* TABLE INFO */

.list-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}

.list-info p {
    font-size: 12px;
    color: var(--muted);
}

@media(max-width: 700px) {

    body {
        padding: 16px;
    }

    .card {
        padding: 18px;
    }

    .page-header h2 {
        font-size: 23px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full-width {
        grid-column: auto;
    }

    .search-form {
        flex-wrap: wrap;
    }

    .search-form input {
        max-width: 100%;
        flex: 1 1 100%;
    }

    .form-actions {
        flex-wrap: wrap;
    }
}

</style>
</head>

<body>

<div class="container">

    <!-- PAGE HEADER -->

    <div class="page-header">

        <div>
            <h2>Maintenance Requests</h2>
            <p>Monitor room repairs and maintenance concerns in your boarding house.</p>
        </div>

        <div class="header-icon">🔧</div>

    </div>


    <!-- ALERT MESSAGES -->

    <?php if (isset($_GET['success'])): ?>

        <div class="alert success">

            <?php
            if ($_GET['success'] === 'added') {
                echo "✓ Maintenance request added successfully!";
            } elseif ($_GET['success'] === 'deleted') {
                echo "✓ Maintenance request deleted successfully!";
            } elseif ($_GET['success'] === 'updated') {
                echo "✓ Maintenance request updated successfully!";
            }
            ?>

        </div>

    <?php endif; ?>


    <?php if ($message !== ''): ?>

        <div class="alert error">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>


    <!-- ADD MAINTENANCE REQUEST -->

    <div class="card">

        <div class="card-header">

            <div>
                <h3>Add Maintenance Request</h3>
                <div class="subtitle">
                    Enter the details of the room maintenance issue.
                </div>
            </div>

            <div class="card-heading-icon">🛠️</div>

        </div>


        <form method="POST">

            <div class="form-grid">

                <div class="form-group">

                    <label>Room</label>

                    <select name="room_id" required>

                        <option value="">Select Room</option>

                        <?php while ($room = $rooms->fetch_assoc()): ?>

                            <option value="<?php echo (int)$room['room_id']; ?>">
                                Room <?php echo htmlspecialchars($room['room_number']); ?>
                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Tenant (Optional)</label>

                    <select name="tenant_id">

                        <option value="">Select Tenant (Optional)</option>

                        <?php while ($tenant = $tenants->fetch_assoc()): ?>

                            <option value="<?php echo (int)$tenant['tenant_id']; ?>">
                                <?php echo htmlspecialchars(
                                    $tenant['first_name'] . ' ' . $tenant['last_name']
                                ); ?>
                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Issue Title</label>

                    <input
                        type="text"
                        name="issue_title"
                        placeholder="Example: Broken water pipe"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Request Date</label>

                    <input
                        type="date"
                        name="request_date"
                        value="<?php echo date('Y-m-d'); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Status</label>

                    <select name="status" required>
                        <option value="Pending">Pending</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Completed">Completed</option>
                    </select>

                </div>


                <div class="form-group">

                    <label>Remarks</label>

                    <input
                        type="text"
                        name="remarks"
                        placeholder="Optional remarks"
                    >

                </div>


                <div class="form-group full-width">

                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Describe the maintenance issue..."
                        required
                    ></textarea>

                </div>

            </div>


            <div class="form-actions">

                <button type="submit" name="add_request" class="btn btn-primary">
                    + Add Maintenance Request
                </button>

            </div>

        </form>

    </div>


    <!-- MAINTENANCE REQUESTS LIST -->

    <div class="card">

        <div class="card-header">

            <div>
                <h3>Maintenance Requests List</h3>
                <div class="subtitle">
                    View, search, edit, and manage all maintenance requests.
                </div>
            </div>

            <div class="card-heading-icon">📋</div>

        </div>


        <!-- SEARCH -->

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search tenant, room, or issue..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button type="submit" class="btn btn-primary">
                🔍 Search
            </button>

            <a href="maintenance.php" class="btn btn-secondary">
                Reset
            </a>

        </form>


        <div class="list-info">

            <p>Maintenance records and current status</p>

        </div>


        <!-- TABLE -->

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>Room</th>
                        <th>Tenant</th>
                        <th>Issue Title</th>
                        <th>Description</th>
                        <th>Request Date</th>
                        <th>Status</th>
                        <th>Remarks</th>
                        <th>Actions</th>
                    </tr>

                </thead>


                <tbody>

                <?php if ($result->num_rows > 0): ?>

                    <?php while ($row = $result->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <span class="room-name">
                                    Room <?php echo htmlspecialchars($row['room_number']); ?>
                                </span>
                            </td>


                            <td>
                                <?php
                                echo htmlspecialchars(
                                    $row['first_name']
                                        ? $row['first_name'] . ' ' . $row['last_name']
                                        : 'Not specified'
                                );
                                ?>
                            </td>


                            <td>
                                <span class="issue-name">
                                    <?php echo htmlspecialchars($row['issue_title']); ?>
                                </span>
                            </td>


                            <td>
                                <?php echo htmlspecialchars($row['description']); ?>
                            </td>


                            <td>
                                <?php echo htmlspecialchars($row['request_date']); ?>
                            </td>


                            <td>

                                <?php
                                $statusClass = 'pending';

                                if ($row['status'] === 'In Progress') {
                                    $statusClass = 'in-progress';
                                } elseif ($row['status'] === 'Completed') {
                                    $statusClass = 'completed';
                                }
                                ?>

                                <span class="status <?php echo $statusClass; ?>">
                                    <?php echo htmlspecialchars($row['status']); ?>
                                </span>

                            </td>


                            <td>
                                <?php echo htmlspecialchars($row['remarks'] ?: 'N/A'); ?>
                            </td>


                            <td>

                                <div class="actions">

                                    <a
                                        href="edit_maintenance.php?id=<?php echo (int)$row['request_id']; ?>"
                                        class="btn btn-edit"
                                    >
                                        Edit
                                    </a>


                                    <a
                                        href="maintenance.php?delete=<?php echo (int)$row['request_id']; ?>"
                                        class="btn btn-delete"
                                        onclick="return confirm('Are you sure you want to delete this request?')"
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
                            No maintenance requests found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>

<?php
$stmt->close();
?>
