<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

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

function fetchRows($conn, $sql, $params = []) {

    $stmt = runQuery($conn, $sql, $params);
    $rows = [];

    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $rows[] = $row;
    }

    sqlsrv_free_stmt($stmt);

    if ($row === false) {
        throw new RuntimeException("Data retrieval failed.");
    }

    return $rows;
}

function executeUpdate($conn, $sql, $params) {

    $stmt = runQuery($conn, $sql, $params);

    while (($next = sqlsrv_next_result($stmt)) === true) {
    }

    sqlsrv_free_stmt($stmt);

    if ($next === false) {
        throw new RuntimeException("Update failed.");
    }
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$profile = [];
$error = "";

$success = $_SESSION["profile_success"] ?? "";

unset($_SESSION["profile_success"]);

if (empty($_SESSION["profile_csrf"])) {
    $_SESSION["profile_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["profile_csrf"];

try {

    $rows = fetchRows($conn, "
        SELECT
            u.UserID,
            u.FullName,
            u.Email,
            u.PhoneNumber,
            u.UserRole,
            u.AccountStatus,
            u.CreatedAt,
            f.FreelancerID,
            f.ProfessionalTitle,
            f.Biography,
            f.ExperienceYears,
            f.HourlyRate,
            f.AvailabilityStatus,
            f.Country
        FROM dbo.Users u
        INNER JOIN dbo.Freelancers f
            ON u.UserID = f.UserID
        WHERE u.UserID = ?
        AND u.UserRole = 'Freelancer'
        AND u.AccountStatus = 'Active'
    ", [$userId]);

    if (empty($rows)) {
        throw new RuntimeException("Profile unavailable.");
    }

    $profile = $rows[0];

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve profile information.";
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    !empty($profile)
) {

    $name = trim((string)($_POST["full_name"] ?? ""));

    $phone = trim((string)($_POST["phone"] ?? ""));

    $professionalTitle = trim(
        (string)($_POST["professional_title"] ?? "")
    );

    $biography = trim(
        (string)($_POST["biography"] ?? "")
    );

    $country = trim(
        (string)($_POST["country"] ?? "")
    );

    $experience = filter_var(
        $_POST["experience_years"] ?? "",
        FILTER_VALIDATE_INT
    );

    $hourlyRate = trim(
        (string)($_POST["hourly_rate"] ?? "")
    );

    $availability = (string)(
        $_POST["availability"] ?? ""
    );

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh.";

    } elseif (
        $name === "" ||
        strlen($name) > 100
    ) {

        $error = "Please enter a valid full name.";

    } elseif (
        strlen($phone) > 20 ||
        (
            $phone !== "" &&
            !preg_match('/^[0-9+() .-]+$/D', $phone)
        )
    ) {

        $error = "Please enter a valid phone number.";

    } elseif (
        $professionalTitle === "" ||
        strlen($professionalTitle) > 100
    ) {

        $error = "Please enter a valid professional title.";

    } elseif (strlen($biography) > 1000) {

        $error = "Biography is too long.";

    } elseif (strlen($country) > 100) {

        $error = "Country name is too long.";

    } elseif (
        $experience === false ||
        $experience < 0 ||
        $experience > 2147483647
    ) {

        $error = "Please enter valid experience years.";

    } elseif (
        !preg_match(
            '/^\d{1,8}(\.\d{1,2})?$/D',
            $hourlyRate
        )
    ) {

        $error = "Please enter a valid hourly rate.";

    } elseif (
        !in_array(
            $availability,
            ["Available", "Busy", "Unavailable"],
            true
        )
    ) {

        $error = "Invalid availability status.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $account = fetchRows($conn, "
                SELECT u.UserID, f.FreelancerID
                FROM dbo.Users u
                    WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Freelancers f
                    WITH (UPDLOCK, HOLDLOCK)
                    ON u.UserID = f.UserID
                WHERE u.UserID = ?
                AND u.UserRole = 'Freelancer'
                AND u.AccountStatus = 'Active'
            ", [$userId]);

            if (empty($account)) {

                throw new RuntimeException(
                    "Account unavailable."
                );
            }

            executeUpdate($conn, "
                UPDATE dbo.Users
                SET
                    FullName = ?,
                    PhoneNumber = ?
                WHERE UserID = ?
                AND UserRole = 'Freelancer'
                AND AccountStatus = 'Active'
            ", [
                $name,
                $phone === "" ? null : $phone,
                $userId
            ]);

            executeUpdate($conn, "
                UPDATE dbo.Freelancers
                SET
                    ProfessionalTitle = ?,
                    Biography = ?,
                    ExperienceYears = ?,
                    HourlyRate = ?,
                    AvailabilityStatus = ?,
                    Country = ?
                WHERE FreelancerID = ?
                AND UserID = ?
            ", [
                $professionalTitle,
                $biography === "" ? null : $biography,
                $experience,
                $hourlyRate,
                $availability,
                $country === "" ? null : $country,
                (int)$account[0]["FreelancerID"],
                $userId
            ]);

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

            $error = "Unable to update profile. Please try again.";
        }
    }
}

$memberSince = "";

if (!empty($profile["CreatedAt"])) {

    $memberSince =
        $profile["CreatedAt"] instanceof DateTimeInterface

        ? $profile["CreatedAt"]->format("F Y")

        : (string)$profile["CreatedAt"];
}

sqlsrv_close($conn);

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

.profile-overview {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 25px;
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 30px;
    margin-top: 25px;
}

.profile-avatar {
    width: 100px;
    height: 100px;
    background: linear-gradient(
        135deg,
        #6366f1,
        #4338ca
    );
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 42px;
    flex-shrink: 0;
}

.profile-information {
    flex: 1;
}

.profile-information h2 {
    color: white;
    font-size: 27px;
    margin-bottom: 8px;
}

.profile-information p {
    color: #94a3b8;
    margin-bottom: 12px;
}

.availability-badge {
    display: inline-block;
    padding: 7px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.availability-badge.available {
    background: #064e3b;
    color: #6ee7b7;
}

.availability-badge.busy {
    background: #78350f;
    color: #fcd34d;
}

.availability-badge.unavailable {
    background: #7f1d1d;
    color: #fca5a5;
}

.member-information {
    background: #0f172a;
    border-radius: 10px;
    padding: 20px;
}

.member-information p {
    color: #94a3b8;
    font-size: 13px;
    margin-bottom: 8px;
}

.member-information strong {
    color: #e2e8f0;
}

.profile-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.profile-panel h2 {
    color: white;
    margin-bottom: 12px;
}

.profile-panel h2 i {
    color: #818cf8;
    margin-right: 8px;
}

.panel-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 260px), 1fr)
    );
    gap: 20px;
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
    box-sizing: border-box;
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 14px;
    font-size: 14px;
    font-family: inherit;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: #818cf8;
}

.form-group input[readonly] {
    background: #1e293b;
    color: #94a3b8;
    cursor: not-allowed;
}

.form-group textarea {
    min-height: 150px;
    resize: vertical;
    line-height: 1.7;
}

.field-help {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-top: 8px;
    line-height: 1.5;
}

.character-count {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    text-align: right;
    margin-top: 8px;
}

.primary-button {
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 14px 24px;
    font-weight: 600;
    cursor: pointer;
}

.primary-button:hover {
    background: #4f46e5;
}

.secondary-button {
    display: inline-block;
    background: #1e293b;
    color: #cbd5e1;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px 24px;
    text-decoration: none;
    font-weight: 600;
}

.secondary-button:hover {
    background: #334155;
}

.form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-top: 15px;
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

.security-notice {
    background: #172554;
    color: #bfdbfe;
    border: 1px solid #1e40af;
    border-radius: 10px;
    padding: 18px;
    margin-top: 25px;
    font-size: 14px;
    line-height: 1.7;
}

.security-notice a {
    color: #a5b4fc;
    font-weight: 600;
}

@media (max-width: 768px) {

    .profile-overview {
        padding: 20px;
    }

    .profile-panel {
        padding: 18px;
    }

    .profile-avatar {
        width: 75px;
        height: 75px;
        font-size: 30px;
    }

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

        <a href="browse_projects.php" class="sidebar-link">
            <i class="fa-solid fa-magnifying-glass"></i>
            Browse Projects
        </a>

        <a href="my_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-lines"></i>
            My Proposals
        </a>

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            My Projects
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Project Progress
        </a>

        <a href="my_skills.php" class="sidebar-link">
            <i class="fa-solid fa-code"></i>
            My Skills
        </a>

        <a href="my_services.php" class="sidebar-link">
            <i class="fa-solid fa-briefcase"></i>
            My Services
        </a>

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-wallet"></i>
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

        <small>Freelancer Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>My Profile</h2>

        <p>Account / Professional Profile</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Freelancer Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">

                PROFESSIONAL PROFILE

            </span>

            <h1>Manage Your Profile</h1>

            <p>
                Keep your personal and professional
                information up to date.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-user-gear"></i>

        </div>

    </section>

    <?php if ($success !== ""): ?>

        <div class="success-message">

            <i class="fa-solid fa-circle-check"></i>

            <?= e($success) ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <?php if (!empty($profile)): ?>

    <section class="profile-overview">

        <div class="profile-avatar">

            <i class="fa-solid fa-user"></i>

        </div>

        <div class="profile-information">

            <h2>

                <?= e($profile["FullName"]) ?>

            </h2>

            <p>

                <?= e($profile["ProfessionalTitle"]) ?>

            </p>

            <span class="availability-badge <?= e(
                strtolower($profile["AvailabilityStatus"])
            ) ?>">

                <i class="fa-solid fa-circle"></i>

                <?= e($profile["AvailabilityStatus"]) ?>

            </span>

        </div>

        <div class="member-information">

            <p>Member Since</p>

            <strong><?= e($memberSince) ?></strong>

            <p style="margin-top:15px;">

                Freelancer ID

            </p>

            <strong>

                #<?= (int)$profile["FreelancerID"] ?>

            </strong>

        </div>

    </section>

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon purple">

                <i class="fa-solid fa-briefcase"></i>

            </div>

            <p>Experience</p>

            <h2>

                <?= (int)$profile["ExperienceYears"] ?>

                Years

            </h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon green">

                <i class="fa-solid fa-coins"></i>

            </div>

            <p>Hourly Rate</p>

            <h2>

                LKR <?= number_format(
                    (float)$profile["HourlyRate"],
                    2
                ) ?>

            </h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon blue">

                <i class="fa-solid fa-earth-asia"></i>

            </div>

            <p>Country</p>

            <h2>

                <?= e(
                    $profile["Country"]
                    ?: "Not specified"
                ) ?>

            </h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-shield-halved"></i>

            </div>

            <p>Account Status</p>

            <h2>

                <?= e($profile["AccountStatus"]) ?>

            </h2>

        </div>

    </section>

    <form method="POST">

        <input type="hidden"
               name="csrf"
               value="<?= e($csrf) ?>">

        <section class="profile-panel">

            <h2>

                <i class="fa-solid fa-address-card"></i>

                Personal Information

            </h2>

            <p class="panel-description">

                Manage your basic account and contact details.

            </p>

            <div class="form-grid">

                <div class="form-group">

                    <label for="full_name">

                        Full Name

                    </label>

                    <input type="text"
                           name="full_name"
                           id="full_name"
                           maxlength="100"
                           value="<?= e($profile["FullName"]) ?>"
                           required>

                </div>

                <div class="form-group">

                    <label for="email">

                        Email Address

                    </label>

                    <input type="email"
                           id="email"
                           value="<?= e($profile["Email"]) ?>"
                           readonly>

                    <small class="field-help">

                        Registered email cannot be changed here.

                    </small>

                </div>

                <div class="form-group">

                    <label for="phone">

                        Phone Number

                    </label>

                    <input type="tel"
                           name="phone"
                           id="phone"
                           maxlength="20"
                           value="<?= e($profile["PhoneNumber"]) ?>"
                           placeholder="Enter phone number">

                </div>

                <div class="form-group">

                    <label for="country">

                        Country

                    </label>

                    <input type="text"
                           name="country"
                           id="country"
                           maxlength="100"
                           value="<?= e($profile["Country"]) ?>"
                           placeholder="Enter your country">

                </div>

            </div>

        </section>

        <section class="profile-panel">

            <h2>

                <i class="fa-solid fa-briefcase"></i>

                Professional Information

            </h2>

            <p class="panel-description">

                Update your professional background,
                experience and service availability.

            </p>

            <div class="form-group">

                <label for="professional_title">

                    Professional Title

                </label>

                <input type="text"
                       name="professional_title"
                       id="professional_title"
                       maxlength="100"
                       value="<?= e($profile["ProfessionalTitle"]) ?>"
                       placeholder="Example: AI Developer"
                       required>

            </div>

            <div class="form-group">

                <label for="biography">

                    Professional Biography

                </label>

                <textarea name="biography"
                          id="biography"
                          maxlength="1000"
                          placeholder="Describe your professional background..."><?= e($profile["Biography"]) ?></textarea>

                <span class="character-count"
                      id="biographyCount">

                    0 / 1000 bytes

                </span>

            </div>

            <div class="form-grid">

                <div class="form-group">

                    <label for="experience_years">

                        Experience Years

                    </label>

                    <input type="number"
                           name="experience_years"
                           id="experience_years"
                           min="0"
                           max="2147483647"
                           step="1"
                           value="<?= (int)$profile["ExperienceYears"] ?>"
                           required>

                </div>

                <div class="form-group">

                    <label for="hourly_rate">

                        Hourly Rate (LKR)

                    </label>

                    <input type="number"
                           name="hourly_rate"
                           id="hourly_rate"
                           min="0"
                           max="99999999.99"
                           step="0.01"
                           value="<?= e($profile["HourlyRate"]) ?>"
                           required>

                </div>

            </div>

            <div class="form-group">

                <label for="availability">

                    Availability Status

                </label>

                <select name="availability"
                        id="availability"
                        required>

                    <?php foreach (
                        ["Available", "Busy", "Unavailable"]
                        as $status
                    ): ?>

                        <option value="<?= e($status) ?>"

                            <?= $profile["AvailabilityStatus"] === $status
                                ? "selected"
                                : "" ?>>

                            <?= e($status) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <small class="field-help">

                    Let clients know whether you are
                    available for new projects.

                </small>

            </div>

            <div class="form-actions">

                <button type="submit"
                        class="primary-button">

                    <i class="fa-solid fa-floppy-disk"></i>

                    Save Profile Changes

                </button>

                <a href="profile.php"
                   class="secondary-button">

                    <i class="fa-solid fa-rotate-left"></i>

                    Reset Changes

                </a>

            </div>

        </section>

    </form>

    <div class="security-notice">

        <i class="fa-solid fa-shield-halved"></i>

        Your account information is protected.
        To change your password, visit

        <a href="settings.php">

            Account Settings

        </a>.

    </div>

    <?php endif; ?>

</main>

<footer class="dashboard-footer">

    <p>

        &copy; <?= date("Y") ?>

        Innovexa. All rights reserved.

    </p>

</footer>

</div>

</div>

<script>

function setupByteValidation(id, maximum, counterId = null) {

    const field = document.getElementById(id);

    if (!field) {
        return;
    }

    const counter = counterId
        ? document.getElementById(counterId)
        : null;

    function validate() {

        const length =
            new TextEncoder().encode(field.value).length;

        field.setCustomValidity(
            length > maximum
                ? "Please shorten your text."
                : ""
        );

        if (counter) {

            counter.textContent =
                length + " / " + maximum + " bytes";

            counter.style.color =
                length > maximum
                    ? "#f87171"
                    : "#94a3b8";
        }
    }

    field.addEventListener("input", validate);

    validate();
}

setupByteValidation("full_name", 100);

setupByteValidation("professional_title", 100);

setupByteValidation("country", 100);

setupByteValidation(
    "biography",
    1000,
    "biographyCount"
);

</script>

</body>

</html>