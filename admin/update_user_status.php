<?php

require_once __DIR__ . "/../includes/auth_check.php";

requireRole("Admin");

function redirectWithMessage($message, $type)
{
    $_SESSION["status_message"] = $message;
    $_SESSION["status_message_type"] = $type;

    header("Location: manage_users.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: manage_users.php");
    exit;
}

$token = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !is_string($token) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    redirectWithMessage(
        "Invalid security token.",
        "error"
    );
}

$userId = filter_var(
    $_POST["user_id"] ?? "",
    FILTER_VALIDATE_INT
);

$newStatus = $_POST["account_status"] ?? "";

$allowedStatuses = [
    "Active",
    "Inactive",
    "Suspended"
];

if (
    !$userId ||
    $userId <= 0 ||
    !in_array($newStatus, $allowedStatuses, true)
) {
    redirectWithMessage(
        "Invalid user or account status.",
        "error"
    );
}

if ($userId === (int)$_SESSION["user_id"]) {
    redirectWithMessage(
        "You cannot change your own account status.",
        "error"
    );
}

require_once __DIR__ . "/../config/database.php";

$sql = "
    UPDATE dbo.Users
    SET AccountStatus = ?
    WHERE UserID = ?
    AND UserRole <> 'Admin'
";

$params = [
    $newStatus,
    $userId
];

$stmt = sqlsrv_query(
    $conn,
    $sql,
    $params
);

if ($stmt === false) {

    error_log(print_r(sqlsrv_errors(), true));

    sqlsrv_close($conn);

    redirectWithMessage(
        "Unable to update account status.",
        "error"
    );
}

$affectedRows = sqlsrv_rows_affected($stmt);

sqlsrv_free_stmt($stmt);

sqlsrv_close($conn);

if ($affectedRows !== 1) {
    redirectWithMessage(
        "User not found or status change not permitted.",
        "error"
    );
}

redirectWithMessage(
    "Account status updated successfully.",
    "success"
);