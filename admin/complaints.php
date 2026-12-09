<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Admin");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Administrator";

$error = "";
$success = $_SESSION["admin_complaint_success"] ?? "";

unset($_SESSION["admin_complaint_success"]);

if (empty($_SESSION["admin_complaint_csrf"])) {
    $_SESSION["admin_complaint_csrf"] =
        bin2hex(random_bytes(32));
}

$csrf = $_SESSION["admin_complaint_csrf"];

$statuses = [
    "Pending",
    "In Progress",
    "Resolved",
    "Rejected"
];

$accountStmt = sqlsrv_query($conn, "
    SELECT UserID
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Admin'
    AND AccountStatus = 'Active'
", [$userId]);

$account = $accountStmt !== false
    ? sqlsrv_fetch_array($accountStmt, SQLSRV_FETCH_ASSOC)
    : false;

if ($accountStmt !== false) {
    sqlsrv_free_stmt($accountStmt);
}

if (!$account) {
    http_response_code(403);
    exit("Administrator access unavailable.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $complaintId = filter_var(
        $_POST["complaint_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $status = (string)($_POST["status"] ?? "");

    $resolution = trim(
        (string)($_POST["resolution"] ?? "")
    );

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh.";

    } elseif (!$complaintId || $complaintId < 1) {

        $error = "Invalid complaint.";

    } elseif (!in_array($status, $statuses, true)) {

        $error = "Invalid complaint status.";

    } elseif (strlen($resolution) > 1000) {

        $error = "Resolution must not exceed 1000 bytes.";

    } elseif (
        in_array($status, ["Resolved", "Rejected"], true)
        && $resolution === ""
    ) {

        $error = "Please provide a resolution or reason.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $sql = "
                SET NOCOUNT ON;

                UPDATE dbo.Complaints
                SET
                    ComplaintStatus = ?,
                    Resolution = ?
                WHERE ComplaintID = ?
                AND EXISTS (
                    SELECT 1
                    FROM dbo.Users
                    WHERE UserID = ?
                    AND UserRole = 'Admin'
                    AND AccountStatus = 'Active'
                );

                SELECT @@ROWCOUNT AS AffectedRows;
            ";

            $stmt = sqlsrv_query($conn, $sql, [
                $status,
                $resolution === "" ? null : $resolution,
                $complaintId,
                $userId
            ]);

            if ($stmt === false) {

                error_log(print_r(sqlsrv_errors(), true));

                throw new RuntimeException(
                    "Complaint update failed."
                );
            }

            $result = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (
                !$result ||
                (int)$result["AffectedRows"] !== 1
            ) {

                throw new RuntimeException(
                    "Complaint not found or access denied."
                );
            }

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save complaint."
                );
            }

            $_SESSION["admin_complaint_success"] =
                "Complaint updated successfully!";

            header("Location: complaints.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = "Unable to update complaint.";
        }
    }
}

$complaints = [];

$sql = "
    SELECT
        cp.ComplaintID,
        cp.UserID,
        cp.AssignmentID,
        cp.ComplaintTitle,
        cp.ComplaintDescription,
        cp.ComplaintDate,
        cp.ComplaintStatus,
        cp.Resolution,
        u.FullName,
        u.UserRole,
        p.ProjectTitle
    FROM dbo.Complaints cp
    INNER JOIN dbo.Users u
        ON cp.UserID = u.UserID
    LEFT JOIN dbo.Assignments a
        ON cp.AssignmentID = a.AssignmentID
    LEFT JOIN dbo.Projects p
        ON a.ProjectID = p.ProjectID
    ORDER BY
        cp.ComplaintDate DESC,
        cp.ComplaintID DESC
";

$stmt = sqlsrv_query($conn, $sql);

if ($stmt !== false) {

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {

        $complaints[] = $row;
    }

    if ($row === false) {
        $error = "Unable to retrieve all complaints.";
    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

    $error = "Unable to retrieve complaints.";
}

$totalComplaints = count($complaints);

$statusCounts = [
    "Pending" => 0,
    "In Progress" => 0,
    "Resolved" => 0,
    "Rejected" => 0
];

foreach ($complaints as $complaint) {

    $status = $complaint["ComplaintStatus"];

    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }
}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Manage Complaints | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.complaints-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.complaints-panel h2 {
    color: white;
    margin-bottom: 10px;
}

.panel-description {
    color: #94a3b8;
    margin-bottom: 25px;
    line-height: 1.7;
}

.clickable-stat {
    cursor: pointer;
    transition: 0.2s;
}

.clickable-stat:hover {
    transform: translateY(-3px);
    border-color: #818cf8;
}

.clickable-stat.selected {
    border-color: #818cf8;
    background: #1e293b;
    box-shadow: inset 0 0 0 1px #818cf8;
}

.clickable-stat:focus-visible {
    outline: 2px solid #818cf8;
    outline-offset: 3px;
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 20px;
}

.filter-bar input,
.filter-bar select,
.form-group select,
.form-group textarea {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px;
    color: white;
    font-size: 14px;
    font-family: inherit;
    box-sizing: border-box;
}

.filter-bar input {
    flex: 1;
    min-width: 180px;
}

.filter-bar input:focus,
.filter-bar select:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: #818cf8;
}

.results-count {
    color: #94a3b8;
    font-size: 14px;
    margin-bottom: 20px;
}

.complaint-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 20px;
}

.complaint-card:hover {
    border-color: #6366f1;
}

.complaint-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 20px;
}

.complaint-header h3 {
    color: white;
    margin-bottom: 8px;
    overflow-wrap: anywhere;
}

.complaint-id {
    color: #a5b4fc;
    font-size: 13px;
}

.status-badge {
    display: inline-block;
    border-radius: 20px;
    padding: 8px 14px;
    font-size: 12px;
    font-weight: 600;
}

.status-badge.pending {
    background: #78350f;
    color: #fcd34d;
}

.status-badge.in-progress {
    background: #1e3a8a;
    color: #bfdbfe;
}

.status-badge.resolved {
    background: #064e3b;
    color: #6ee7b7;
}

.status-badge.rejected {
    background: #7f1d1d;
    color: #fca5a5;
}

.complaint-information {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 180px), 1fr)
    );
    gap: 15px;
    background: #111827;
    border-radius: 10px;
    padding: 18px;
    margin-bottom: 20px;
}

.information-item span {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-bottom: 8px;
}

.information-item strong {
    color: #e2e8f0;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.complaint-description {
    color: #cbd5e1;
    line-height: 1.8;
    margin-bottom: 20px;
    overflow-wrap: anywhere;
}

.resolution-box {
    background: #172554;
    border: 1px solid #1e40af;
    border-radius: 8px;
    padding: 16px;
    margin-bottom: 20px;
}

.resolution-box h4 {
    color: #93c5fd;
    margin-bottom: 10px;
}

.resolution-box p {
    color: #dbeafe;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.edit-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
    margin-top: 15px;
}

.edit-panel summary {
    color: #a5b4fc;
    cursor: pointer;
    font-weight: 600;
}

.edit-panel form {
    margin-top: 25px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    margin-bottom: 10px;
    font-weight: 600;
}

.form-group select,
.form-group textarea {
    width: 100%;
}

.form-group textarea {
    min-height: 120px;
    resize: vertical;
}

.primary-button {
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 13px 22px;
    font-weight: 600;
    cursor: pointer;
}

.primary-button:hover {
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

.character-count {
    display: block;
    text-align: right;
    color: #94a3b8;
    font-size: 12px;
    margin-top: 8px;
}

@media (max-width: 768px) {

    .complaints-panel,
    .complaint-card {
        padding: 18px;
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

        <a href="manage_users.php" class="sidebar-link">
            <i class="fa-solid fa-users"></i>
            Manage Users
        </a>

        <a href="manage_users.php?role=Freelancer"
           class="sidebar-link">
            <i class="fa-solid fa-laptop-code"></i>
            Freelancers
        </a>

        <a href="manage_users.php?role=Client"
           class="sidebar-link">
            <i class="fa-solid fa-building"></i>
            Clients
        </a>

        <a href="manage_users.php?role=Manager"
           class="sidebar-link">
            <i class="fa-solid fa-user-tie"></i>
            Managers
        </a>

        <a href="complaints.php"
           class="sidebar-link active">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Complaints
        </a>

        <a href="reports.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Reports
        </a>

        <a href="activity_logs.php" class="sidebar-link">
            <i class="fa-solid fa-clock-rotate-left"></i>
            Activity Logs
        </a>

        <p class="sidebar-label">ACCOUNT</p>

        <a href="profile.php" class="sidebar-link">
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

        <small>Administrator Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Manage Complaints</h2>

        <p>Workspace / Complaint Management</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user-shield"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Administrator Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">

                COMPLAINT MANAGEMENT

            </span>

            <h1>Manage Platform Complaints</h1>

            <p>

                Review user complaints, update their status
                and provide appropriate resolutions.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-headset"></i>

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

    <section class="stats-grid">

        <div class="stat-card clickable-stat selected"
             data-filter=""
             role="button"
             tabindex="0"
             aria-pressed="true">

            <div class="stat-icon purple">

                <i class="fa-solid fa-file-lines"></i>

            </div>

            <p>Total Complaints</p>

            <h2><?= $totalComplaints ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Pending"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon orange">

                <i class="fa-solid fa-clock"></i>

            </div>

            <p>Pending Complaints</p>

            <h2><?= $statusCounts["Pending"] ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="In Progress"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon blue">

                <i class="fa-solid fa-spinner"></i>

            </div>

            <p>In Progress</p>

            <h2><?= $statusCounts["In Progress"] ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Resolved"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Resolved Complaints</p>

            <h2><?= $statusCounts["Resolved"] ?></h2>

        </div>

    </section>

    <section class="complaints-panel"
             id="complaintsPanel">

        <h2>

            <i class="fa-solid fa-clipboard-list"></i>

            All User Complaints

        </h2>

        <p class="panel-description">

            Search, review and manage complaints
            submitted by platform users.

        </p>

        <div class="filter-bar">

            <input type="text"
                   id="searchInput"
                   aria-label="Search complaints"
                   placeholder="Search complaint, user or project...">

            <select id="statusFilter"
                    aria-label="Filter by status">

                <option value="">All Statuses</option>

                <?php foreach ($statuses as $status): ?>

                    <option value="<?= e($status) ?>">

                        <?= e($status) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <select id="roleFilter"
                    aria-label="Filter by user role">

                <option value="">All User Roles</option>

                <option value="Client">Client</option>

                <option value="Freelancer">Freelancer</option>

                <option value="Manager">Manager</option>

                <option value="Admin">Admin</option>

            </select>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalComplaints ?> complaints

        </p>

        <div id="complaintsList">

        <?php foreach ($complaints as $complaint): ?>

            <?php

            $complaintDate =
                $complaint["ComplaintDate"] instanceof DateTimeInterface

                ? $complaint["ComplaintDate"]->format("d M Y, h:i A")

                : (string)$complaint["ComplaintDate"];

            $statusClass = str_replace(
                " ",
                "-",
                strtolower($complaint["ComplaintStatus"])
            );

            ?>

            <article class="complaint-card"
                     data-status="<?= e($complaint["ComplaintStatus"]) ?>"
                     data-role="<?= e($complaint["UserRole"]) ?>">

                <div class="complaint-header">

                    <div>

                        <h3>

                            <?= e($complaint["ComplaintTitle"]) ?>

                        </h3>

                        <span class="complaint-id">

                            Complaint #<?= (int)$complaint["ComplaintID"] ?>

                        </span>

                    </div>

                    <span class="status-badge <?= e($statusClass) ?>">

                        <?= e($complaint["ComplaintStatus"]) ?>

                    </span>

                </div>

                <div class="complaint-information">

                    <div class="information-item">

                        <span>Submitted By</span>

                        <strong>

                            <?= e($complaint["FullName"]) ?>

                        </strong>

                    </div>

                    <div class="information-item">

                        <span>User Role</span>

                        <strong>

                            <?= e($complaint["UserRole"]) ?>

                        </strong>

                    </div>

                    <div class="information-item">

                        <span>Related Project</span>

                        <strong>

                            <?= e(
                                $complaint["ProjectTitle"]
                                ?? "Not assigned"
                            ) ?>

                        </strong>

                    </div>

                    <div class="information-item">

                        <span>Submitted Date</span>

                        <strong><?= e($complaintDate) ?></strong>

                    </div>

                </div>

                <p class="complaint-description">

                    <?= nl2br(e(
                        $complaint["ComplaintDescription"]
                    )) ?>

                </p>

                <div class="resolution-box">

                    <h4>

                        <i class="fa-solid fa-comment-dots"></i>

                        Current Resolution

                    </h4>

                    <p>

                        <?= nl2br(e(
                            $complaint["Resolution"]
                            ?: "No resolution provided yet."
                        )) ?>

                    </p>

                </div>

                <details class="edit-panel">

                    <summary>

                        <i class="fa-solid fa-pen-to-square"></i>

                        Manage Complaint

                    </summary>

                    <form method="POST">

                        <input type="hidden"
                               name="csrf"
                               value="<?= e($csrf) ?>">

                        <input type="hidden"
                               name="complaint_id"
                               value="<?= (int)$complaint["ComplaintID"] ?>">

                        <div class="form-group">

                            <label>

                                Update Complaint Status

                            </label>

                            <select name="status"
                                    aria-label="Update complaint status"
                                    required>

                                <?php foreach ($statuses as $status): ?>

                                    <option value="<?= e($status) ?>"

                                        <?= $complaint["ComplaintStatus"] === $status
                                            ? "selected"
                                            : "" ?>>

                                        <?= e($status) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>

                                Resolution / Management Response

                            </label>

                            <textarea name="resolution"
                                      aria-label="Resolution"
                                      class="resolution-input"
                                      maxlength="1000"
                                      placeholder="Enter resolution or management response..."><?= e($complaint["Resolution"]) ?></textarea>

                            <span class="character-count">

                                0 / 1000 bytes

                            </span>

                        </div>

                        <button type="submit"
                                class="primary-button">

                            <i class="fa-solid fa-floppy-disk"></i>

                            Save Complaint Update

                        </button>

                    </form>

                </details>

            </article>

        <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-clipboard-list"></i>

            <h3>No Complaints Found</h3>

            <p>

                No complaints match your current filters.

            </p>

        </div>

    </section>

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

const searchInput =
    document.getElementById("searchInput");

const statusFilter =
    document.getElementById("statusFilter");

const roleFilter =
    document.getElementById("roleFilter");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const complaintCards = Array.from(
    document.querySelectorAll(".complaint-card")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

function filterComplaints() {

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    const role = roleFilter.value;

    let visibleCount = 0;

    complaintCards.forEach(function(card) {

        const matchesSearch =
            card.textContent.toLowerCase().includes(search);

        const matchesStatus =
            status === "" ||
            card.dataset.status === status;

        const matchesRole =
            role === "" ||
            card.dataset.role === role;

        const visible =
            matchesSearch &&
            matchesStatus &&
            matchesRole;

        card.style.display = visible ? "" : "none";

        if (visible) {
            visibleCount++;
        }

    });

    resultsCount.textContent =
        "Showing " + visibleCount +
        " of " + complaintCards.length +
        " complaints";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    statCards.forEach(function(card) {

        const selected =
            card.dataset.filter === status;

        card.classList.toggle("selected", selected);

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function selectStat(filter) {

    searchInput.value = "";

    roleFilter.value = "";

    statusFilter.value = filter;

    filterComplaints();

    document.getElementById("complaintsPanel")
        .scrollIntoView({
            behavior: "smooth"
        });

}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        selectStat(card.dataset.filter);

    });

    card.addEventListener("keydown", function(event) {

        if (
            event.key === "Enter" ||
            event.key === " "
        ) {

            event.preventDefault();

            selectStat(card.dataset.filter);

        }

    });

});

searchInput.addEventListener(
    "input",
    filterComplaints
);

statusFilter.addEventListener(
    "change",
    filterComplaints
);

roleFilter.addEventListener(
    "change",
    filterComplaints
);

document.querySelectorAll(".resolution-input")
    .forEach(function(input) {

        const counter = input.parentElement
            .querySelector(".character-count");

        const form = input.closest("form");

        const status = form.querySelector(
            'select[name="status"]'
        );

        function validateResolution() {

            const length =
                new TextEncoder().encode(input.value).length;

            counter.textContent =
                length + " / 1000 bytes";

            input.required =
                status.value === "Resolved" ||
                status.value === "Rejected";

            input.setCustomValidity(
                length > 1000
                    ? "Resolution is too long."
                    : ""
            );

            counter.style.color =
                length > 1000
                    ? "#f87171"
                    : "#94a3b8";

        }

        input.addEventListener(
            "input",
            validateResolution
        );

        status.addEventListener(
            "change",
            validateResolution
        );

        validateResolution();

    });

filterComplaints();

</script>

</body>

</html>