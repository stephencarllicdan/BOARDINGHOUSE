<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

// Check tenant ID
if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: tenants.php");
    exit;
}

$tenant_id = (int) $_GET["id"];

// Get tenant information
$stmt = $conn->prepare(
    "SELECT * FROM tenants WHERE tenant_id = ?"
);
$stmt->bind_param("i", $tenant_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: tenants.php");
    exit;
}

$tenant = $result->fetch_assoc();
$stmt->close();

// Update tenant
if ($_SERVER["REQUEST_METHOD"] === "POST") {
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
        !in_array($gender, $allowed_gender, true) ||
        ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL))
    ) {
        $error = "Please enter valid tenant information.";
    } else {
        $stmt = $conn->prepare(
            "UPDATE tenants SET
                first_name = ?,
                last_name = ?,
                gender = ?,
                contact_number = ?,
                email = ?,
                address = ?,
                emergency_contact = ?
             WHERE tenant_id = ?"
        );

        $stmt->bind_param(
            "sssssssi",
            $first_name,
            $last_name,
            $gender,
            $contact_number,
            $email,
            $address,
            $emergency_contact,
            $tenant_id
        );

        if ($stmt->execute()) {
            $stmt->close();

            header("Location: tenants.php?message=updated");
            exit;
        } else {
            $error = "Unable to update tenant. Please try again.";
            $stmt->close();
        }
    }

    // Keep entered values if validation fails
    $tenant["first_name"] = $first_name;
    $tenant["last_name"] = $last_name;
    $tenant["gender"] = $gender;
    $tenant["contact_number"] = $contact_number;
    $tenant["email"] = $email;
    $tenant["address"] = $address;
    $tenant["emergency_contact"] = $emergency_contact;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Tenant</title>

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

        .tenant-info {
            background: #edf0e6;
            border: 1px solid #dce2d0;
            padding: 16px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .tenant-info small {
            display: block;
            color: #77815a;
            font-size: 12px;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .tenant-info strong {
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
        <h2>Edit Tenant</h2>
        <p>Update and manage the tenant's personal information.</p>
    </div>

    <div class="card">

        <h3 class="card-title">Tenant Information</h3>

        <p class="card-description">
            Review and update the details of this tenant.
        </p>

        <div class="tenant-info">
            <small>Tenant ID</small>
            <strong>#<?php echo (int) $tenant_id; ?></strong>
        </div>

        <?php if ($error !== ""): ?>
            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>First Name</label>

                    <input
                        type="text"
                        name="first_name"
                        placeholder="Enter first name"
                        value="<?php echo htmlspecialchars($tenant["first_name"]); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Last Name</label>

                    <input
                        type="text"
                        name="last_name"
                        placeholder="Enter last name"
                        value="<?php echo htmlspecialchars($tenant["last_name"]); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Gender</label>

                    <select name="gender" required>
                        <option value="Male"
                            <?php echo $tenant["gender"] === "Male" ? "selected" : ""; ?>>
                            Male
                        </option>

                        <option value="Female"
                            <?php echo $tenant["gender"] === "Female" ? "selected" : ""; ?>>
                            Female
                        </option>

                        <option value="Other"
                            <?php echo $tenant["gender"] === "Other" ? "selected" : ""; ?>>
                            Other
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Contact Number</label>

                    <input
                        type="text"
                        name="contact_number"
                        placeholder="Enter contact number"
                        value="<?php echo htmlspecialchars($tenant["contact_number"] ?? ""); ?>"
                    >
                </div>

                <div class="form-group full">
                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter email address"
                        value="<?php echo htmlspecialchars($tenant["email"] ?? ""); ?>"
                    >
                </div>

                <div class="form-group full">
                    <label>Address</label>

                    <input
                        type="text"
                        name="address"
                        placeholder="Enter complete address"
                        value="<?php echo htmlspecialchars($tenant["address"] ?? ""); ?>"
                    >
                </div>

                <div class="form-group full">
                    <label>Emergency Contact</label>

                    <input
                        type="text"
                        name="emergency_contact"
                        placeholder="Enter emergency contact"
                        value="<?php echo htmlspecialchars($tenant["emergency_contact"] ?? ""); ?>"
                    >
                </div>

            </div>

            <div class="button-group">

                <button type="submit">
                    Save Changes
                </button>

                <a href="tenants.php" class="btn btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>