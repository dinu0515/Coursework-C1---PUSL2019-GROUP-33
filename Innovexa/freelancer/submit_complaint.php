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

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $rows[] = $row;
    }

    sqlsrv_free_stmt($stmt);

    if ($row === false) {
        throw new RuntimeException("Data retrieval failed.");
    }

    return $rows;
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$freelancerId = 0;

$assignments = [];
$complaints = [];

$error = "";
$success = $_SESSION["complaint_success"] ?? "";

unset($_SESSION["complaint_success"]);

if (empty($_SESSION["complaint_csrf"])) {
    $_SESSION["complaint_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["complaint_csrf"];

$title = "";
$description = "";
$assignmentId = 0;

try {

    $account = fetchRows($conn, "
        SELECT f.FreelancerID
        FROM dbo.Freelancers f
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        WHERE f.UserID = ?
        AND u.UserRole = 'Freelancer'
        AND u.AccountStatus = 'Active'
    ", [$userId]);

    if (empty($account)) {
        throw new RuntimeException(
            "Freelancer account unavailable."
        );
    }

    $freelancerId = (int)$account[0]["FreelancerID"];

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve freelancer account.";
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    $freelancerId > 0
) {

    $assignmentId = filter_var(
        $_POST["assignment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $title = trim(
        (string)($_POST["complaint_title"] ?? "")
    );

    $description = trim(
        (string)($_POST["complaint_description"] ?? "")
    );

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (!$assignmentId || $assignmentId < 1) {

        $error = "Please select an assigned project.";

    } elseif ($title === "" || strlen($title) > 100) {

        $error = "Enter a complaint title within 100 bytes.";

    } elseif (
        $description === "" ||
        strlen($description) > 1000
    ) {

        $error = "Enter a description within 1000 bytes.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $validAssignment = fetchRows($conn, "
                SELECT a.AssignmentID
                FROM dbo.Assignments a
                    WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Freelancers f
                    WITH (UPDLOCK, HOLDLOCK)
                    ON a.FreelancerID = f.FreelancerID
                INNER JOIN dbo.Users u
                    WITH (UPDLOCK, HOLDLOCK)
                    ON f.UserID = u.UserID
                WHERE a.AssignmentID = ?
                AND f.FreelancerID = ?
                AND f.UserID = ?
                AND u.UserRole = 'Freelancer'
                AND u.AccountStatus = 'Active'
            ", [
                $assignmentId,
                $freelancerId,
                $userId
            ]);

            if (empty($validAssignment)) {

                throw new DomainException(
                    "Selected project is not assigned to your account."
                );
            }

            $stmt = runQuery($conn, "
                INSERT INTO dbo.Complaints
                (
                    UserID,
                    AssignmentID,
                    ComplaintTitle,
                    ComplaintDescription,
                    ComplaintDate,
                    ComplaintStatus,
                    Resolution
                )
                VALUES
                (
                    ?, ?, ?, ?,
                    SYSDATETIME(),
                    'Pending',
                    NULL
                )
            ", [
                $userId,
                $assignmentId,
                $title,
                $description
            ]);

            while (
                ($next = sqlsrv_next_result($stmt)) === true
            ) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {
                throw new RuntimeException(
                    "Complaint submission failed."
                );
            }

            if (!sqlsrv_commit($conn)) {
                throw new RuntimeException(
                    "Unable to save complaint."
                );
            }

            $_SESSION["complaint_success"] =
                "Complaint submitted successfully!";

            header("Location: submit_complaint.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = $ex instanceof DomainException

                ? $ex->getMessage()

                : "Unable to submit complaint. Please try again.";
        }
    }
}

if ($freelancerId > 0) {

    try {

        $assignments = fetchRows($conn, "
            SELECT
                a.AssignmentID,
                a.AssignmentStatus,
                p.ProjectID,
                p.ProjectTitle
            FROM dbo.Assignments a
            INNER JOIN dbo.Projects p
                ON a.ProjectID = p.ProjectID
            INNER JOIN dbo.Freelancers f
                ON a.FreelancerID = f.FreelancerID
            INNER JOIN dbo.Users u
                ON f.UserID = u.UserID
            WHERE f.FreelancerID = ?
            AND f.UserID = ?
            AND u.AccountStatus = 'Active'
            AND u.UserRole = 'Freelancer'
            ORDER BY p.ProjectTitle
        ", [$freelancerId, $userId]);

        $complaints = fetchRows($conn, "
            SELECT
                cp.ComplaintID,
                cp.AssignmentID,
                cp.ComplaintTitle,
                cp.ComplaintDescription,
                cp.ComplaintDate,
                cp.ComplaintStatus,
                cp.Resolution,
                p.ProjectTitle,
                p.ProjectID
            FROM dbo.Complaints cp
            INNER JOIN dbo.Assignments a
                ON cp.AssignmentID = a.AssignmentID
            INNER JOIN dbo.Projects p
                ON a.ProjectID = p.ProjectID
            INNER JOIN dbo.Freelancers f
                ON a.FreelancerID = f.FreelancerID
            INNER JOIN dbo.Users u
                ON f.UserID = u.UserID
            WHERE cp.UserID = ?
            AND f.FreelancerID = ?
            AND f.UserID = ?
            AND u.AccountStatus = 'Active'
            AND u.UserRole = 'Freelancer'
            ORDER BY
                cp.ComplaintDate DESC,
                cp.ComplaintID DESC
        ", [
            $userId,
            $freelancerId,
            $userId
        ]);

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = "Unable to retrieve complaint information.";
    }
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

<title>Submit Complaint | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.complaint-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.complaint-panel h2 {
    color: white;
    margin-bottom: 12px;
}

.panel-description {
    color: #94a3b8;
    line-height: 1.7;
    margin-bottom: 25px;
}

.form-group {
    margin-bottom: 22px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    font-weight: 600;
    margin-bottom: 10px;
}

.form-group input,
.form-group select,
.form-group textarea,
.filter-bar input,
.filter-bar select {
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px;
    font-size: 14px;
    box-sizing: border-box;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
}

.form-group textarea {
    min-height: 150px;
    resize: vertical;
    font-family: inherit;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus,
.filter-bar input:focus,
.filter-bar select:focus {
    outline: none;
    border-color: #818cf8;
}

.character-count {
    display: block;
    text-align: right;
    color: #94a3b8;
    font-size: 12px;
    margin-top: 8px;
}

.primary-button {
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 14px 24px;
    cursor: pointer;
    font-weight: 600;
}

.primary-button:hover {
    background: #4f46e5;
}

.success-message {
    background: #064e3b;
    color: #a7f3d0;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.clickable-stat {
    cursor: pointer;
    transition: 0.2s;
}

.clickable-stat:hover {
    transform: translateY(-4px);
    border-color: #818cf8;
    background: #1e293b;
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

.filter-bar input {
    flex: 1;
    min-width: 180px;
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
    padding: 24px;
    margin-bottom: 20px;
    transition: 0.2s;
}

.complaint-card:hover {
    border-color: #818cf8;
}

.complaint-header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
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
    padding: 8px 14px;
    border-radius: 20px;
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

.project-reference {
    background: #111827;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 18px;
}

.project-reference span {
    color: #94a3b8;
    font-size: 12px;
}

.project-reference h4 {
    color: #c7d2fe;
    margin-top: 8px;
}

.complaint-description {
    color: #cbd5e1;
    font-size: 14px;
    line-height: 1.8;
    margin-bottom: 20px;
    overflow-wrap: anywhere;
}

.resolution-box {
    background: #172554;
    border: 1px solid #1e40af;
    border-radius: 8px;
    padding: 16px;
    margin-top: 20px;
}

.resolution-box h4 {
    color: #93c5fd;
    margin-bottom: 10px;
}

.resolution-box p {
    color: #dbeafe;
    font-size: 14px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.complaint-footer {
    color: #94a3b8;
    font-size: 13px;
    border-top: 1px solid #334155;
    padding-top: 15px;
    margin-top: 20px;
}

.info-notice {
    background: #172554;
    border: 1px solid #1e40af;
    color: #bfdbfe;
    border-radius: 10px;
    padding: 16px;
    margin-top: 25px;
    line-height: 1.7;
    font-size: 14px;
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

        <a href="submit_complaint.php"
           class="sidebar-link active">

            <i class="fa-solid fa-triangle-exclamation"></i>
            Submit Complaint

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

        <small>Freelancer Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Submit Complaint</h2>

        <p>Workspace / Support &amp; Resolution</p>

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
                SUPPORT &amp; RESOLUTION
            </span>

            <h1>Manage Your Complaints</h1>

            <p>
                Submit project-related concerns
                and track their resolution.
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

    <?php if ($freelancerId > 0): ?>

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

    <section class="complaint-panel">

        <h2>

            <i class="fa-solid fa-circle-plus"></i>

            Submit New Complaint

        </h2>

        <p class="panel-description">

            Select an assigned project and describe
            the issue you would like management to review.

        </p>

        <?php if (!empty($assignments)): ?>

        <form method="POST">

            <input type="hidden"
                   name="csrf"
                   value="<?= e($csrf) ?>">

            <div class="form-group">

                <label for="assignment_id">

                    Assigned Project

                </label>

                <select name="assignment_id"
                        id="assignment_id"
                        required>

                    <option value="">

                        Select an assigned project

                    </option>

                    <?php foreach (
                        $assignments as $assignment
                    ): ?>

                        <option
                            value="<?= (int)$assignment["AssignmentID"] ?>"
                            <?= (int)$assignment["AssignmentID"] === $assignmentId
                                ? "selected"
                                : "" ?>>

                            <?= e($assignment["ProjectTitle"]) ?>

                            (Assignment #<?= (int)$assignment["AssignmentID"] ?>)

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="complaint_title">

                    Complaint Title

                </label>

                <input type="text"
                       name="complaint_title"
                       id="complaint_title"
                       maxlength="100"
                       value="<?= e($title) ?>"
                       placeholder="Enter complaint title"
                       required>

                <span class="character-count"
                      id="titleCount">

                    0 / 100 bytes

                </span>

            </div>

            <div class="form-group">

                <label for="complaint_description">

                    Complaint Description

                </label>

                <textarea name="complaint_description"
                          id="complaint_description"
                          maxlength="1000"
                          placeholder="Describe your concern in detail..."
                          required><?= e($description) ?></textarea>

                <span class="character-count"
                      id="descriptionCount">

                    0 / 1000 bytes

                </span>

            </div>

            <button type="submit" class="primary-button">

                <i class="fa-solid fa-paper-plane"></i>

                Submit Complaint

            </button>

        </form>

        <?php else: ?>

            <div class="empty-state">

                <i class="fa-solid fa-folder-open"></i>

                <h3>No Assigned Projects Available</h3>

                <p>
                    You need an assigned project
                    before submitting a complaint.
                </p>

            </div>

        <?php endif; ?>

    </section>

    <div class="info-notice">

        <i class="fa-solid fa-circle-info"></i>

        Your complaint will initially be marked as Pending.
        Authorized management accounts can review the
        complaint and provide a resolution.

    </div>

    <section class="complaint-panel"
             id="complaintsPanel">

        <h2>

            <i class="fa-solid fa-clock-rotate-left"></i>

            Complaint History

        </h2>

        <p class="panel-description">

            View your submitted complaints,
            current status and management responses.

        </p>

        <div class="filter-bar">

            <input type="text"
                   id="searchInput"
                   aria-label="Search complaints"
                   placeholder="Search complaint or project...">

            <select id="statusFilter"
                    aria-label="Filter complaint status">

                <option value="">All Statuses</option>

                <option value="Pending">Pending</option>

                <option value="In Progress">

                    In Progress

                </option>

                <option value="Resolved">Resolved</option>

                <option value="Rejected">Rejected</option>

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
                         data-status="<?= e($complaint["ComplaintStatus"]) ?>">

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

                    <div class="project-reference">

                        <span>

                            <i class="fa-solid fa-folder-open"></i>

                            Related Project

                        </span>

                        <h4>

                            <?= e($complaint["ProjectTitle"]) ?>

                        </h4>

                        <span>

                            Assignment #<?= (int)$complaint["AssignmentID"] ?>

                        </span>

                    </div>

                    <p class="complaint-description">

                        <?= nl2br(e(
                            $complaint["ComplaintDescription"]
                        )) ?>

                    </p>

                    <div class="resolution-box">

                        <h4>

                            <i class="fa-solid fa-comment-dots"></i>

                            Management Response

                        </h4>

                        <p>

                            <?= nl2br(e(
                                $complaint["Resolution"]
                                ?: "No resolution has been provided yet."
                            )) ?>

                        </p>

                    </div>

                    <div class="complaint-footer">

                        <i class="fa-regular fa-calendar"></i>

                        Submitted: <?= e($complaintDate) ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-clipboard-list"></i>

            <h3>No Complaints Found</h3>

            <p>

                Your submitted complaints will appear here.

            </p>

        </div>

    </section>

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

const searchInput =
    document.getElementById("searchInput");

const statusFilter =
    document.getElementById("statusFilter");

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

    if (!searchInput || !statusFilter) {
        return;
    }

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    let visibleCount = 0;

    complaintCards.forEach(function(card) {

        const matchesSearch =
            card.textContent
                .toLowerCase()
                .includes(search);

        const matchesStatus =
            status === "" ||
            card.dataset.status === status;

        const visible =
            matchesSearch && matchesStatus;

        card.style.display =
            visible ? "" : "none";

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

        card.classList.toggle(
            "selected",
            selected
        );

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function selectStat(filter) {

    searchInput.value = "";

    statusFilter.value = filter;

    filterComplaints();

    document.getElementById("complaintsPanel")
        .scrollIntoView({
            behavior: "smooth",
            block: "start"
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

if (searchInput && statusFilter) {

    searchInput.addEventListener(
        "input",
        filterComplaints
    );

    statusFilter.addEventListener(
        "change",
        filterComplaints
    );

    filterComplaints();

}

function setupCounter(inputId, counterId, maximum) {

    const input =
        document.getElementById(inputId);

    const counter =
        document.getElementById(counterId);

    if (!input || !counter) {
        return;
    }

    function updateCount() {

        const length =
            new TextEncoder().encode(input.value).length;

        counter.textContent =
            length + " / " + maximum + " bytes";

        input.setCustomValidity(
            length > maximum
                ? "Please shorten your text."
                : ""
        );

        counter.style.color =
            length > maximum
                ? "#f87171"
                : "#94a3b8";

    }

    input.addEventListener(
        "input",
        updateCount
    );

    updateCount();

}

setupCounter(
    "complaint_title",
    "titleCount",
    100
);

setupCounter(
    "complaint_description",
    "descriptionCount",
    1000
);

</script>

</body>

</html>