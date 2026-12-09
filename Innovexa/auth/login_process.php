<?php

session_start();

function loginError($message)
{
    $_SESSION["login_error"] = $message;
    session_write_close();

    header("Location: ../login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../login.php");
    exit;
}

$email = trim($_POST["email"] ?? "");
$password = $_POST["password"] ?? "";

if ($email === "" || $password === "") {
    loginError("Please complete all required fields.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    loginError("Please enter a valid email address.");
}

require_once __DIR__ . "/../config/database.php";

$sql = "
    SELECT
        UserID,
        FullName,
        Email,
        PasswordHash,
        UserRole,
        AccountStatus
    FROM dbo.Users
    WHERE Email = ?
";

$stmt = sqlsrv_query($conn, $sql, [$email]);

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    loginError("Unable to process login. Please try again.");
}

$user = sqlsrv_fetch_array(
    $stmt,
    SQLSRV_FETCH_ASSOC
);

sqlsrv_free_stmt($stmt);
sqlsrv_close($conn);

if (!$user || !password_verify(
    $password,
    $user["PasswordHash"]
)) {
    loginError("Invalid email or password.");
}

if ($user["AccountStatus"] !== "Active") {
    loginError("Your account is not active.");
}

$dashboards = [
    "Client" => "../client/dashboard.php",
    "Freelancer" => "../freelancer/dashboard.php",
    "Admin" => "../admin/dashboard.php",
    "Manager" => "../manager/dashboard.php"
];

if (!isset($dashboards[$user["UserRole"]])) {
    loginError("Invalid user role.");
}

session_regenerate_id(true);

unset($_SESSION["login_error"]);

$_SESSION["user_id"] = $user["UserID"];
$_SESSION["full_name"] = $user["FullName"];
$_SESSION["email"] = $user["Email"];
$_SESSION["user_role"] = $user["UserRole"];
$_SESSION["logged_in"] = true;

session_write_close();

header("Location: " . $dashboards[$user["UserRole"]]);
exit;