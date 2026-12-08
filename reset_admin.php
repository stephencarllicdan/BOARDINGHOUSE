
<?php
require_once "config.php";

$username = "admin";
$newPassword = "admin123";

// Generate password hash
$hash = password_hash($newPassword, PASSWORD_DEFAULT);

// Update admin password
$stmt = $conn->prepare(
    "UPDATE admin_users SET password = ? WHERE username = ?"
);

$stmt->bind_param("ss", $hash, $username);
$stmt->execute();
$stmt->close();

// Retrieve the updated password
$stmt = $conn->prepare(
    "SELECT password FROM admin_users WHERE username = ?"
);

$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $admin = $result->fetch_assoc();

    if (password_verify($newPassword, $admin["password"])) {
        echo "SUCCESS! Password has been reset and verified.";
        echo "<br>Username: admin";
        echo "<br>Password: admin123";
    } else {
        echo "ERROR: Password verification failed.";
    }
} else {
    echo "ERROR: Admin account not found.";
}

$stmt->close();
$conn->close();
?>
