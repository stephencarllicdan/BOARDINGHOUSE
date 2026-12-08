<?php
session_start();

unset(
    $_SESSION["tenant_account_id"],
    $_SESSION["tenant_id"],
    $_SESSION["tenant_name"]
);

session_regenerate_id(true);

header("Location: tenant_login.php");
exit;