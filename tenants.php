
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

// ADD TENANT
if (isset($_POST["add_tenant"])) {
    $first_name = trim($_POST["first_name"]);
    $last_name = trim($_POST["last_name"]);
    $gender = $_POST["gender"];
    $contact_number = trim($_POST["contact_number"]);
    $email = trim($_POST["email"]);
    $address = trim($_POST["address"]);
    $emergency_contact = trim($_POST["emergency_contact"]);

    $allowed_gender = ["Male", "Female", "Other"];

    if (
        $first_name === "" ||
        $last_name === "" ||
        !in_array($gender, $allowed_gender, true)
    ) {
        $error = "Please enter valid tenant information.";
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO tenants
            (first_name, last_name, gender, contact_number, email, address, emergency_contact)
            VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "sssssss",
            $first_name,
            $last_name,
            $gender,
            $contact_number,
            $email,
            $address,
            $emergency_contact
        );

        if ($stmt->execute()) {
            header("Location: tenants.php?message=added");
            exit;
        } else {
            $error = "Unable to add tenant. Please try again.";
        }
    }
}

// DELETE TENANT
if (isset($_GET["delete"]) && is_numeric($_GET["delete"])) {
    $tenant_id = (int) $_GET["delete"];

    $stmt = $conn->prepare(
        "DELETE FROM tenants WHERE tenant_id = ?"
    );

    $stmt->bind_param("i", $tenant_id);

    if ($stmt->execute()) {
        header("Location: tenants.php?message=deleted");
        exit;
    } else {
        $error = "Cannot delete this tenant because they have existing rental records.";
    }
}

// SEARCH TENANTS
$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT * FROM tenants
         WHERE first_name LIKE ?
         OR last_name LIKE ?
         OR contact_number LIKE ?
         OR email LIKE ?
         ORDER BY tenant_id DESC"
    );

    $keyword = "%" . $search . "%";

    $stmt->bind_param(
        "ssss",
        $keyword,
        $keyword,
        $keyword,
        $keyword
    );

    $stmt->execute();
    $tenants = $stmt->get_result();

} else {
    $tenants = $conn->query(
        "SELECT * FROM tenants ORDER BY tenant_id DESC"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Tenant Management</title>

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

/* PAGE HEADER */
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

/* CARDS */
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

/* FORM */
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

/* BUTTONS */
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

/* MESSAGES */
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

/* SEARCH */
.search-form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 19px;
}

.search-form input {
    max-width: 370px;
}

/* TABLE */
.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1000px;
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
    vertical-align: middle;
}

tbody tr:hover {
    background: #faf9f5;
}

tbody tr:last-child td {
    border-bottom: none;
}

.tenant-id {
    color: #626d49;
    font-weight: bold;
}

.tenant-name {
    color: #493b2f;
    font-weight: bold;
}

/* GENDER */
.gender {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
    white-space: nowrap;
}

.gender-male {
    background: #e8edf2;
    color: #52677d;
}

.gender-female {
    background: #f5e9ed;
    color: #a65e78;
}

.gender-other {
    background: #edf0e6;
    color: #626d49;
}

/* ACTIONS */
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

/* TABLE INFO */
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

/* RESPONSIVE */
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

        <div class="heading-icon">👥</div>

        <div>
            <h1>Tenant Management</h1>
            <p>Register, view, and manage boarding house tenant records.</p>
        </div>

    </div>

</div>

<!-- SUCCESS MESSAGES -->
<?php if (isset($_GET["message"])): ?>

    <?php if ($_GET["message"] === "added"): ?>
        <div class="message">
            ✓ Tenant added successfully!
        </div>

    <?php elseif ($_GET["message"] === "updated"): ?>
        <div class="message">
            ✓ Tenant updated successfully!
        </div>

    <?php elseif ($_GET["message"] === "deleted"): ?>
        <div class="message">
            ✓ Tenant deleted successfully!
        </div>
    <?php endif; ?>

<?php endif; ?>

<!-- ERROR MESSAGE -->
<?php if ($error !== ""): ?>
    <div class="error">
        ⚠ <?php echo htmlspecialchars($error); ?>
    </div>
<?php endif; ?>


<!-- ADD TENANT FORM -->
<div class="card">

    <div class="card-header">

        <div>
            <h2>Add New Tenant</h2>
            <p>Enter the personal and contact information of the tenant.</p>
        </div>

        <div class="card-header-icon">➕</div>

    </div>

    <form method="POST">

        <div class="form-grid">

            <div class="form-group">
                <label>First Name</label>

                <input
                    type="text"
                    name="first_name"
                    placeholder="Enter first name"
                    required
                >
            </div>

            <div class="form-group">
                <label>Last Name</label>

                <input
                    type="text"
                    name="last_name"
                    placeholder="Enter last name"
                    required
                >
            </div>

            <div class="form-group">
                <label>Gender</label>

                <select name="gender" required>
                    <option value="">Select Gender</option>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label>Contact Number</label>

                <input
                    type="text"
                    name="contact_number"
                    placeholder="Enter contact number"
                >
            </div>

            <div class="form-group">
                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter email address"
                >
            </div>

            <div class="form-group">
                <label>Emergency Contact</label>

                <input
                    type="text"
                    name="emergency_contact"
                    placeholder="Enter emergency contact"
                >
            </div>

            <div class="form-group" style="grid-column: 1 / -1;">
                <label>Address</label>

                <input
                    type="text"
                    name="address"
                    placeholder="Enter complete address"
                >
            </div>

        </div>

        <div class="form-actions">
            <button type="submit" name="add_tenant" class="btn btn-primary">
                + Add Tenant
            </button>
        </div>

    </form>

</div>


<!-- TENANT LIST -->
<div class="card">

    <div class="card-header">

        <div>
            <h2>Tenant List</h2>
            <p>View, search, edit, and manage registered tenant records.</p>
        </div>

        <div class="card-header-icon">📋</div>

    </div>

    <form method="GET" class="search-form">

        <input
            type="text"
            name="search"
            placeholder="Search tenant name, contact or email..."
            value="<?php echo htmlspecialchars($search); ?>"
        >

        <button type="submit" class="btn btn-primary">
            🔍 Search
        </button>

        <a href="tenants.php" class="btn btn-clear">
            Clear
        </a>

    </form>

    <div class="table-info">
        <p>
            Showing <?php echo $tenants ? $tenants->num_rows : 0; ?> tenant record(s)
        </p>
        <p>Tenant Management</p>
    </div>

    <div class="table-wrapper">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Full Name</th>
                    <th>Gender</th>
                    <th>Contact</th>
                    <th>Email</th>
                    <th>Address</th>
                    <th>Emergency Contact</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($tenants && $tenants->num_rows > 0): ?>

                    <?php while ($tenant = $tenants->fetch_assoc()): ?>

                        <?php
                        $genderClass = "gender-other";

                        if ($tenant["gender"] === "Male") {
                            $genderClass = "gender-male";
                        } elseif ($tenant["gender"] === "Female") {
                            $genderClass = "gender-female";
                        }
                        ?>

                        <tr>

                            <td class="tenant-id">
                                #<?php echo (int)$tenant["tenant_id"]; ?>
                            </td>

                            <td class="tenant-name">
                                <?php
                                echo htmlspecialchars(
                                    $tenant["first_name"] . " " . $tenant["last_name"]
                                );
                                ?>
                            </td>

                            <td>
                                <span class="gender <?php echo $genderClass; ?>">
                                    <?php echo htmlspecialchars($tenant["gender"] ?? ""); ?>
                                </span>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($tenant["contact_number"] ?? ""); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($tenant["email"] ?? ""); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($tenant["address"] ?? ""); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($tenant["emergency_contact"] ?? ""); ?>
                            </td>

                            <td>
                                <div class="actions">

                                    <a
                                        class="btn btn-edit"
                                        href="edit_tenant.php?id=<?php echo (int)$tenant["tenant_id"]; ?>"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        class="btn btn-delete"
                                        href="tenants.php?delete=<?php echo (int)$tenant["tenant_id"]; ?>"
                                        onclick="return confirm('Are you sure you want to delete this tenant?')"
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
                            No tenants found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>
</html>
