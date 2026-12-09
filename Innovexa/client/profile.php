<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function runQuery($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database operation failed.");
    }

    return $stmt;
}

function validLength($value, $limit) {
    return strlen($value) <= $limit;
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$error = "";
$success = $_SESSION["profile_success"] ?? "";

unset($_SESSION["profile_success"]);

$profile = [];

if (empty($_SESSION["profile_csrf"])) {
    $_SESSION["profile_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim((string)($_POST["full_name"] ?? ""));
    $phone = trim((string)($_POST["phone"] ?? ""));
    $organization = trim((string)($_POST["organization"] ?? ""));
    $industry = trim((string)($_POST["industry"] ?? ""));
    $country = trim((string)($_POST["country"] ?? ""));
    $address = trim((string)($_POST["address"] ?? ""));
    $clientType = trim((string)($_POST["client_type"] ?? ""));

    if (
        !hash_equals(
            $_SESSION["profile_csrf"],
            (string)($_POST["csrf"] ?? "")
        ) ||
        $name === "" ||
        !validLength($name, 100) ||
        !validLength($phone, 20) ||
        !validLength($organization, 150) ||
        !validLength($industry, 100) ||
        !validLength($country, 100) ||
        !validLength($address, 255) ||
        !in_array(
            $clientType,
            ["Individual", "Organization"],
            true
        )
    ) {

        $error = "Please enter valid profile details.";

    } elseif (
        $phone !== "" &&
        !preg_match('/^[0-9+() -]{5,20}$/', $phone)
    ) {

        $error = "Please enter a valid phone number.";

    } elseif (
        $clientType === "Organization" &&
        $organization === ""
    ) {

        $error = "Organization name is required.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $stmt = runQuery($conn, "
                SELECT c.ClientID
                FROM dbo.Clients c WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Users u WITH (UPDLOCK, HOLDLOCK)
                    ON c.UserID = u.UserID
                WHERE c.UserID = ?
                AND u.UserRole = 'Client'
                AND u.AccountStatus = 'Active'
            ", [$userId]);

            $client = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (!$client) {

                throw new RuntimeException(
                    "Client account unavailable."
                );
            }

            $stmt = runQuery($conn, "
                UPDATE dbo.Users
                SET FullName = ?,
                    PhoneNumber = ?
                WHERE UserID = ?
                AND UserRole = 'Client'
                AND AccountStatus = 'Active'
            ", [
                $name,
                $phone !== "" ? $phone : null,
                $userId
            ]);

            while (($next = sqlsrv_next_result($stmt)) === true) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {

                throw new RuntimeException(
                    "User update failed."
                );
            }

            $stmt = runQuery($conn, "
                UPDATE dbo.Clients
                SET OrganizationName = ?,
                    Industry = ?,
                    Country = ?,
                    Address = ?,
                    ClientType = ?
                WHERE UserID = ?
            ", [
                $organization !== "" ? $organization : null,
                $industry !== "" ? $industry : null,
                $country !== "" ? $country : null,
                $address !== "" ? $address : null,
                $clientType,
                $userId
            ]);

            while (($next = sqlsrv_next_result($stmt)) === true) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {

                throw new RuntimeException(
                    "Client update failed."
                );
            }

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save profile."
                );
            }

            $_SESSION["full_name"] = $name;

            $_SESSION["profile_success"] =
                "Profile updated successfully!";

            header("Location: profile.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = "Unable to update your profile.";
        }
    }
}

try {

    $stmt = runQuery($conn, "
        SELECT
            u.UserID,
            u.FullName,
            u.Email,
            u.PhoneNumber,
            u.UserRole,
            u.AccountStatus,
            u.CreatedAt,
            c.ClientID,
            c.OrganizationName,
            c.Industry,
            c.Country,
            c.Address,
            c.ClientType
        FROM dbo.Users u
        INNER JOIN dbo.Clients c
            ON u.UserID = c.UserID
        WHERE u.UserID = ?
        AND u.UserRole = 'Client'
        AND u.AccountStatus = 'Active'
    ", [$userId]);

    $profile = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    );

    sqlsrv_free_stmt($stmt);

    if (!$profile) {

        $profile = [];

        $error = "Client profile could not be found.";
    }

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve profile details.";
}

sqlsrv_close($conn);

$memberSince = "Not available";

if (
    isset($profile["CreatedAt"]) &&
    $profile["CreatedAt"] instanceof DateTimeInterface
) {

    $memberSince = $profile["CreatedAt"]->format("d M Y");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>My Profile | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.profile-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 28px;
    margin-top: 25px;
}

.profile-panel h2 {
    color: white;
    margin-bottom: 22px;
}

.profile-overview {
    display: flex;
    align-items: center;
    gap: 25px;
    flex-wrap: wrap;
}

.profile-avatar {
    width: 100px;
    height: 100px;
    background: linear-gradient(
        135deg,
        #6366f1,
        #9333ea
    );
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 40px;
}

.profile-overview h2 {
    margin-bottom: 8px;
}

.profile-overview p {
    color: #94a3b8;
    margin-bottom: 10px;
}

.account-badge {
    display: inline-block;
    background: #064e3b;
    color: #6ee7b7;
    padding: 7px 15px;
    border-radius: 20px;
    font-size: 13px;
}

.account-details {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(180px, 1fr)
    );
    gap: 18px;
    margin-top: 25px;
}

.account-detail {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 18px;
}

.account-detail span {
    color: #94a3b8;
    font-size: 13px;
}

.account-detail h4 {
    color: white;
    margin-top: 10px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 260px), 1fr)
    );
    gap: 22px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    font-weight: 600;
    margin-bottom: 10px;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 14px;
    font-size: 15px;
    box-sizing: border-box;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: #6366f1;
}

.form-group input[readonly] {
    background: #1e293b;
    color: #94a3b8;
    cursor: not-allowed;
}

.form-group textarea {
    min-height: 100px;
    resize: vertical;
}

.form-hint {
    color: #94a3b8;
    font-size: 12px;
    margin-top: 8px;
}

.section-title {
    color: white;
    font-size: 19px;
    margin-bottom: 25px;
}

.form-divider {
    border: none;
    border-top: 1px solid #334155;
    margin: 25px 0;
}

.save-button {
    background: #6366f1;
    color: white;
    border: none;
    padding: 14px 26px;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
}

.save-button:hover {
    background: #4f46e5;
}

.success-message {
    background: #064e3b;
    color: #a7f3d0;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

</style>

</head>

<body class="workspace-page">

<div class="client-layout">

<aside class="client-sidebar">

    <div class="sidebar-logo">

        <img src="../assets/images/innovexa-logo.png"
             alt="Innovexa">

    </div>

    <div class="sidebar-menu">

        <p class="sidebar-label">WORKSPACE</p>

        <a href="dashboard.php" class="sidebar-link">
            <i class="fa-solid fa-table-columns"></i>
            Dashboard
        </a>

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            My Projects
        </a>

        <a href="create_project.php" class="sidebar-link">
            <i class="fa-solid fa-circle-plus"></i>
            Create Project
        </a>

        <a href="browse_freelancers.php" class="sidebar-link">
            <i class="fa-solid fa-users"></i>
            Browse Freelancers
        </a>

        <a href="manage_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-lines"></i>
            Manage Proposals
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Project Progress
        </a>

        <a href="payments.php" class="sidebar-link">
            <i class="fa-solid fa-credit-card"></i>
            Payments
        </a>

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-clock-rotate-left"></i>
            Payment History
        </a>

        <a href="reviews.php" class="sidebar-link">
            <i class="fa-solid fa-star"></i>
            Reviews &amp; Ratings
        </a>

        <a href="submit_complaint.php" class="sidebar-link">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Submit Complaint
        </a>

        <p class="sidebar-label">ACCOUNT</p>

        <a href="profile.php" class="sidebar-link active">
            <i class="fa-solid fa-user"></i>
            My Profile
        </a>

        <a href="settings.php" class="sidebar-link">
            <i class="fa-solid fa-gear"></i>
            Settings
        </a>

        <form action="../auth/logout.php" method="POST">

            <button type="submit"
                    class="sidebar-link logout-link">

                <i class="fa-solid fa-right-from-bracket"></i>
                Sign Out

            </button>

        </form>

    </div>

    <div class="sidebar-footer">

        <p>INNOVEXA PLATFORM</p>

        <small>Client Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>My Profile</h2>

        <p>Account / Profile Management</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user"></i>

        </div>

        <div>

            <strong><?php echo e($fullName); ?></strong>

            <p>Client Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">
                ACCOUNT MANAGEMENT
            </span>

            <h1>Manage Your Profile</h1>

            <p>
                View and update your personal and
                organization information.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-id-card"></i>

        </div>

    </section>

    <?php if ($success !== ""): ?>

        <div class="success-message">

            <i class="fa-solid fa-circle-check"></i>

            <?php echo e($success); ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?php echo e($error); ?>

        </div>

    <?php endif; ?>

    <?php if (!empty($profile)): ?>

    <section class="profile-panel">

        <div class="profile-overview">

            <div class="profile-avatar">

                <i class="fa-solid fa-user"></i>

            </div>

            <div>

                <h2>

                    <?php echo e($profile["FullName"]); ?>

                </h2>

                <p>

                    <?php echo e($profile["Email"]); ?>

                </p>

                <span class="account-badge">

                    <i class="fa-solid fa-circle-check"></i>

                    <?php echo e(
                        $profile["AccountStatus"]
                    ); ?> Account

                </span>

            </div>

        </div>

        <div class="account-details">

            <div class="account-detail">

                <span>Client ID</span>

                <h4>

                    #<?php echo (int)$profile["ClientID"]; ?>

                </h4>

            </div>

            <div class="account-detail">

                <span>Account Role</span>

                <h4>

                    <?php echo e($profile["UserRole"]); ?>

                </h4>

            </div>

            <div class="account-detail">

                <span>Client Type</span>

                <h4>

                    <?php echo e($profile["ClientType"]); ?>

                </h4>

            </div>

            <div class="account-detail">

                <span>Member Since</span>

                <h4><?php echo e($memberSince); ?></h4>

            </div>

        </div>

    </section>

    <section class="profile-panel">

        <h2>Edit Profile Information</h2>

        <form method="POST">

            <input type="hidden"
                   name="csrf"
                   value="<?php echo e($_SESSION["profile_csrf"]); ?>">

            <h3 class="section-title">

                <i class="fa-solid fa-user"></i>

                Personal Information

            </h3>

            <div class="form-grid">

                <div class="form-group">

                    <label for="full_name">
                        Full Name
                    </label>

                    <input type="text"
                           name="full_name"
                           id="full_name"
                           maxlength="100"
                           value="<?php echo e($profile["FullName"]); ?>"
                           required>

                </div>

                <div class="form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <input type="email"
                           id="email"
                           value="<?php echo e($profile["Email"]); ?>"
                           readonly>

                    <p class="form-hint">

                        Your registered login email.

                    </p>

                </div>

                <div class="form-group">

                    <label for="phone">
                        Phone Number
                    </label>

                    <input type="tel"
                           name="phone"
                           id="phone"
                           maxlength="20"
                           value="<?php echo e($profile["PhoneNumber"]); ?>"
                           placeholder="Enter phone number">

                </div>

            </div>

            <hr class="form-divider">

            <h3 class="section-title">

                <i class="fa-solid fa-building"></i>

                Organization Information

            </h3>

            <div class="form-grid">

                <div class="form-group">

                    <label for="client_type">
                        Client Type
                    </label>

                    <select name="client_type"
                            id="client_type"
                            required>

                        <option value="Individual"

                            <?php echo
                                $profile["ClientType"] === "Individual"
                                ? "selected"
                                : "";
                            ?>>

                            Individual

                        </option>

                        <option value="Organization"

                            <?php echo
                                $profile["ClientType"] === "Organization"
                                ? "selected"
                                : "";
                            ?>>

                            Organization

                        </option>

                    </select>

                </div>

                <div class="form-group">

                    <label for="organization">
                        Organization Name
                    </label>

                    <input type="text"
                           name="organization"
                           id="organization"
                           maxlength="150"
                           value="<?php echo e($profile["OrganizationName"]); ?>"
                           placeholder="Enter organization name">

                </div>

                <div class="form-group">

                    <label for="industry">
                        Industry
                    </label>

                    <input type="text"
                           name="industry"
                           id="industry"
                           maxlength="100"
                           value="<?php echo e($profile["Industry"]); ?>"
                           placeholder="Enter industry">

                </div>

                <div class="form-group">

                    <label for="country">
                        Country
                    </label>

                    <input type="text"
                           name="country"
                           id="country"
                           maxlength="100"
                           value="<?php echo e($profile["Country"]); ?>"
                           placeholder="Enter country">

                </div>

            </div>

            <div class="form-group">

                <label for="address">
                    Address
                </label>

                <textarea name="address"
                          id="address"
                          maxlength="255"
                          placeholder="Enter address"><?php echo e($profile["Address"]); ?></textarea>

            </div>

            <button type="submit" class="save-button">

                <i class="fa-solid fa-floppy-disk"></i>

                Save Changes

            </button>

        </form>

    </section>

    <?php endif; ?>

</main>

<footer class="dashboard-footer">

    <p>

        &copy; <?php echo date("Y"); ?>

        Innovexa. All rights reserved.

    </p>

</footer>

</div>

</div>

<script>

const clientType =
    document.getElementById("client_type");

const organization =
    document.getElementById("organization");

function updateOrganizationRequirement() {

    if (clientType && organization) {

        organization.required =
            clientType.value === "Organization";
    }
}

if (clientType && organization) {

    clientType.addEventListener(
        "change",
        updateOrganizationRequirement
    );

    updateOrganizationRequirement();
}

</script>

</body>

</html>