<?php

session_start();

function redirectError($message)
{
    $_SESSION["register_error"] = $message;
    header("Location: ../register.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../register.php");
    exit;
}

$fullName = trim($_POST["fullName"] ?? "");
$email = trim($_POST["email"] ?? "");
$password = $_POST["password"] ?? "";
$confirmPassword = $_POST["confirmPassword"] ?? "";
$role = $_POST["role"] ?? "";

if (
    $fullName === "" ||
    $email === "" ||
    $password === "" ||
    $confirmPassword === ""
) {
    redirectError("Please complete all required fields.");
}

if (mb_strlen($fullName) > 100) {
    redirectError("Full name is too long.");
}

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 150
) {
    redirectError("Please enter a valid email address.");
}

if (strlen($password) < 8 || strlen($password) > 72) {
    redirectError("Password must contain between 8 and 72 bytes.");
}

if ($password !== $confirmPassword) {
    redirectError("Passwords do not match.");
}

if (!in_array($role, ["Client", "Freelancer"], true)) {
    redirectError("Invalid user role.");
}

require_once __DIR__ . "/../config/database.php";

$checkSql = "SELECT UserID FROM dbo.Users WHERE Email = ?";

$checkStmt = sqlsrv_query(
    $conn,
    $checkSql,
    [$email]
);

if ($checkStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    redirectError("Unable to verify email address.");
}

$existingUser = sqlsrv_fetch_array(
    $checkStmt,
    SQLSRV_FETCH_ASSOC
);

sqlsrv_free_stmt($checkStmt);

if ($existingUser === false) {
    redirectError("Unable to verify email address.");
}

if ($existingUser !== null) {
    redirectError("This email address is already registered.");
}

$passwordHash = password_hash(
    $password,
    PASSWORD_DEFAULT
);

if ($passwordHash === false) {
    redirectError("Unable to secure password.");
}

if (!sqlsrv_begin_transaction($conn)) {
    redirectError("Unable to start registration.");
}

try {

    $userSql = "
        INSERT INTO dbo.Users
        (
            FullName,
            Email,
            PasswordHash,
            UserRole
        )
        OUTPUT INSERTED.UserID
        VALUES (?, ?, ?, ?)
    ";

    $userStmt = sqlsrv_query(
        $conn,
        $userSql,
        [$fullName, $email, $passwordHash, $role]
    );

    if ($userStmt === false) {
        throw new Exception("User creation failed.");
    }

    $user = sqlsrv_fetch_array(
        $userStmt,
        SQLSRV_FETCH_ASSOC
    );

    if (!$user) {
        throw new Exception("User ID retrieval failed.");
    }

    $userID = $user["UserID"];

    sqlsrv_free_stmt($userStmt);

    if ($role === "Client") {

        $profileSql = "
            INSERT INTO dbo.Clients
            (UserID, ClientType)
            VALUES (?, ?)
        ";

        $profileParams = [
            $userID,
            "Individual"
        ];

    } else {

        $profileSql = "
            INSERT INTO dbo.Freelancers
            (
                UserID,
                ProfessionalTitle,
                ExperienceYears,
                HourlyRate,
                AvailabilityStatus
            )
            VALUES (?, ?, ?, ?, ?)
        ";

        $profileParams = [
            $userID,
            "Not specified",
            0,
            0.00,
            "Available"
        ];
    }

    $profileStmt = sqlsrv_query(
        $conn,
        $profileSql,
        $profileParams
    );

    if ($profileStmt === false) {
        throw new Exception("Profile creation failed.");
    }

    sqlsrv_free_stmt($profileStmt);

    if (!sqlsrv_commit($conn)) {
        throw new Exception("Registration commit failed.");
    }

    sqlsrv_close($conn);

    $_SESSION["register_success"] =
        "Account created successfully. You can now sign in.";

    header("Location: ../register.php");
    exit;

} catch (Throwable $error) {

    error_log($error->getMessage());
    error_log(print_r(sqlsrv_errors(), true));

    sqlsrv_rollback($conn);
    sqlsrv_close($conn);

    redirectError("Registration failed. Please try again.");
}