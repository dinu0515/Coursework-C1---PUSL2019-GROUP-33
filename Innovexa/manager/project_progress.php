<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Manager");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function formatDate($date) {
    return $date instanceof DateTimeInterface
        ? $date->format("d M Y, h:i A")
        : ($date ?: "Not updated");
}

function getRows($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {

        error_log(print_r(sqlsrv_errors(), true));

        throw new RuntimeException("Database query failed.");

    }

    $rows = [];

    while (true) {

        $row = sqlsrv_fetch_array(
            $stmt,
            SQLSRV_FETCH_ASSOC
        );

        if ($row === null) {
            break;
        }

        if ($row === false) {

            sqlsrv_free_stmt($stmt);

            throw new RuntimeException("Unable to retrieve records.");

        }

        $rows[] = $row;

    }

    sqlsrv_free_stmt($stmt);

    return $rows;

}

$userId = (int)$_SESSION["user_id"];

$fullName = $_SESSION["full_name"] ?? "Manager";

try {

    $account = getRows($conn, "
        SELECT UserID
        FROM dbo.Users
        WHERE UserID = ?
        AND UserRole = 'Manager'
        AND AccountStatus = 'Active'
    ", [$userId]);

} catch (Throwable $ex) {

    http_response_code(500);

    exit("Unable to verify manager account.");

}

if (empty($account)) {

    http_response_code(403);

    exit("Manager access denied.");

}

$assignments = [];

$progressHistory = [];

$totalUpdates = 0;

$loadError = "";

try {

    $assignments = getRows($conn, "
        SELECT
            a.AssignmentID,
            a.ProjectID,
            a.AssignmentStatus,
            a.StartDate,
            a.DueDate,

            p.ProjectTitle,
            p.ProjectStatus,

            fu.FullName AS FreelancerName,
            f.ProfessionalTitle,

            cu.FullName AS ClientName,

            latest.ProgressID,
            latest.ProgressPercentage,
            latest.ProgressDescription,
            latest.ProgressStatus,
            latest.UpdatedDate

        FROM dbo.Assignments a

        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID

        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID

        INNER JOIN dbo.Users fu
            ON f.UserID = fu.UserID

        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID

        INNER JOIN dbo.Users cu
            ON c.UserID = cu.UserID

        OUTER APPLY (

            SELECT TOP 1
                pp.ProgressID,
                pp.ProgressPercentage,
                pp.ProgressDescription,
                pp.ProgressStatus,
                pp.UpdatedDate

            FROM dbo.Project_Progress pp

            WHERE pp.AssignmentID = a.AssignmentID

            ORDER BY
                pp.UpdatedDate DESC,
                pp.ProgressID DESC

        ) latest

        ORDER BY
            latest.UpdatedDate DESC,
            a.AssignmentID DESC
    ");

    $history = getRows($conn, "
        SELECT
            ProgressID,
            AssignmentID,
            ProgressPercentage,
            ProgressDescription,
            ProgressStatus,
            UpdatedDate

        FROM dbo.Project_Progress

        ORDER BY
            UpdatedDate DESC,
            ProgressID DESC
    ");

    foreach ($history as $row) {

        $progressHistory[$row["AssignmentID"]][] = $row;

    }

    $totalUpdates = count($history);

} catch (Throwable $ex) {

    $loadError =
        "Unable to retrieve complete project progress information.";

}

$totalAssignments = count($assignments);

$totalPercentage = 0;

$completedProgress = 0;

$inProgressCount = 0;

$pendingCount = 0;

foreach ($assignments as $assignment) {

    $percentage = (int)(
        $assignment["ProgressPercentage"] ?? 0
    );

    $totalPercentage += $percentage;

    if ($percentage === 100) {

        $completedProgress++;

    } elseif ($percentage > 0) {

        $inProgressCount++;

    } else {

        $pendingCount++;

    }

}

$averageProgress = $totalAssignments > 0

    ? round($totalPercentage / $totalAssignments, 1)

    : 0;

$selectedAssignment = filter_var(
    $_GET["assignment_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

function progressClass($status) {

    switch ($status) {

        case "Completed":
            return "status-completed";

        case "In Progress":
            return "status-progress";

        case "Pending":
            return "status-pending";

        default:
            return "status-default";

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

<title>Project Progress | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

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
}

.clickable-stat:focus-visible {
    outline: 2px solid #818cf8;
}

.progress-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.progress-panel h2 {
    color: white;
    margin-bottom: 10px;
}

.panel-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.filter-bar input,
.filter-bar select {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 8px;
    color: white;
    padding: 12px;
    font-size: 14px;
    font-family: inherit;
}

.filter-bar input {
    flex: 1;
    min-width: 200px;
}

.filter-bar input:focus,
.filter-bar select:focus {
    outline: none;
    border-color: #818cf8;
}

.results-count {
    color: #94a3b8;
    font-size: 13px;
    margin-bottom: 20px;
}

.progress-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 20px;
}

.progress-card:hover {
    border-color: #6366f1;
}

.project-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
}

.project-header h3 {
    color: white;
    font-size: 20px;
    margin-bottom: 8px;
}

.project-reference {
    color: #94a3b8;
    font-size: 12px;
}

.status-badge {
    display: inline-block;
    border-radius: 20px;
    padding: 7px 13px;
    font-size: 12px;
    font-weight: 600;
}

.status-progress {
    background: #78350f;
    color: #fcd34d;
}

.status-completed {
    background: #064e3b;
    color: #6ee7b7;
}

.status-pending {
    background: #1e3a8a;
    color: #bfdbfe;
}

.status-default {
    background: #334155;
    color: #cbd5e1;
}

.project-meta {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin: 25px 0;
}

.meta-item {
    background: #1e293b;
    border-radius: 8px;
    padding: 16px;
}

.meta-item span {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-bottom: 9px;
}

.meta-item strong {
    color: #e2e8f0;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.latest-progress {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
    margin-top: 20px;
}

.progress-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: #e2e8f0;
    font-size: 14px;
    margin-bottom: 15px;
}

.progress-heading strong {
    color: #a5b4fc;
    font-size: 22px;
}

.progress-track {
    height: 13px;
    background: #334155;
    border-radius: 20px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(
        90deg,
        #6366f1,
        #a855f7
    );
    border-radius: 20px;
}

.progress-fill.complete {
    background: #22c55e;
}

.progress-description {
    color: #cbd5e1;
    font-size: 14px;
    line-height: 1.8;
    margin-top: 16px;
    overflow-wrap: anywhere;
}

.updated-date {
    color: #94a3b8;
    font-size: 12px;
    margin-top: 12px;
}

.project-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
}

.action-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 12px 16px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.action-button:hover {
    background: #4f46e5;
}

.secondary-button {
    background: #1e293b;
    border: 1px solid #475569;
}

.secondary-button:hover {
    background: #334155;
}

.history-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
    margin-top: 20px;
}

.history-panel h4 {
    color: #a5b4fc;
    margin-bottom: 20px;
}

.timeline {
    border-left: 2px solid #475569;
    margin-left: 8px;
    padding-left: 24px;
}

.timeline-item {
    position: relative;
    padding: 0 0 25px;
}

.timeline-item::before {
    content: "";
    position: absolute;
    left: -32px;
    top: 5px;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: #818cf8;
    border: 2px solid #111827;
}

.timeline-item:last-child {
    padding-bottom: 5px;
}

.timeline-heading {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 10px;
}

.timeline-heading strong {
    color: #a5b4fc;
    font-size: 16px;
}

.timeline-description {
    color: #cbd5e1;
    font-size: 14px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.timeline-date {
    color: #94a3b8;
    font-size: 12px;
    margin-top: 10px;
}

.empty-text {
    color: #94a3b8;
    font-size: 14px;
}

.monitoring-notice {
    background: #172554;
    border: 1px solid #1e40af;
    border-radius: 8px;
    padding: 16px;
    color: #bfdbfe;
    font-size: 13px;
    line-height: 1.7;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

@media (max-width: 1000px) {

    .project-meta {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media (max-width: 600px) {

    .project-meta {
        grid-template-columns: 1fr;
    }

    .progress-panel,
    .progress-card {
        padding: 16px;
    }

    .filter-bar input,
    .filter-bar select {
        width: 100%;
    }

}

</style>

</head>

<body class="workspace-page">

<div class="client-layout">

<aside class="client-sidebar">

    <div class="sidebar-logo">

        <img src="../assets/images/innovexa-logo.png"
             alt="Innovexa Logo">

    </div>

    <div class="sidebar-menu">

        <p class="sidebar-label">WORKSPACE</p>

        <a href="dashboard.php" class="sidebar-link">
            <i class="fa-solid fa-table-columns"></i>
            Dashboard
        </a>

        <a href="manage_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            Manage Projects
        </a>

        <a href="assignments.php" class="sidebar-link">
            <i class="fa-solid fa-user-check"></i>
            Project Assignments
        </a>

        <a href="manage_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-contract"></i>
            Manage Proposals
        </a>

        <a href="project_progress.php"
           class="sidebar-link active">
            <i class="fa-solid fa-bars-progress"></i>
            Project Progress
        </a>

        <a href="freelancers.php" class="sidebar-link">
            <i class="fa-solid fa-users"></i>
            Freelancers
        </a>

        <a href="reports.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Reports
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

        <small>Manager Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Project Progress</h2>

        <p>Workspace / Progress Monitoring</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user-tie"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Manager Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">

                PROGRESS MONITORING

            </span>

            <h1>Monitor Project Progress</h1>

            <p>

                Track project milestones, review freelancer
                updates and monitor project performance.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-chart-line"></i>

        </div>

    </section>

    <?php if ($loadError !== ""): ?>

        <div class="error-message">

            <?= e($loadError) ?>

        </div>

    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card clickable-stat"
             data-filter=""
             role="button"
             tabindex="0">

            <div class="stat-icon purple">

                <i class="fa-solid fa-folder-open"></i>

            </div>

            <p>Total Assignments</p>

            <h2><?= $loadError ? "N/A" : $totalAssignments ?></h2>

            <small>All assigned projects</small>

        </div>

        <div class="stat-card">

            <div class="stat-icon blue">

                <i class="fa-solid fa-chart-line"></i>

            </div>

            <p>Average Progress</p>

            <h2>

                <?= $loadError
                    ? "N/A"
                    : number_format($averageProgress, 1) . "%" ?>

            </h2>

            <small>Average latest assignment progress</small>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-clock-rotate-left"></i>

            </div>

            <p>Progress Updates</p>

            <h2><?= $loadError ? "N/A" : $totalUpdates ?></h2>

            <small>All submitted progress records</small>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="reached"
             role="button"
             tabindex="0">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Reached 100%</p>

            <h2><?= $loadError ? "N/A" : $completedProgress ?></h2>

            <small>Assignments at full progress</small>

        </div>

    </section>

    <div class="monitoring-notice">

        <i class="fa-solid fa-circle-info"></i>

        Progress updates are submitted by freelancers.
        Managers can review progress history and approve
        eligible assignment completion through the
        Project Assignments page.

    </div>

    <section class="progress-panel">

        <h2>

            <i class="fa-solid fa-bars-progress"></i>

            Project Progress Overview

        </h2>

        <p class="panel-description">

            Monitor the latest progress and historical
            updates for all project assignments.

        </p>

        <div class="filter-bar">

            <input type="search"
                   id="searchInput"
                   aria-label="Search progress"
                   placeholder="Search project, freelancer or assignment ID...">

            <select id="statusFilter"
                    aria-label="Progress status">

                <option value="">All Progress Statuses</option>

                <option value="Pending">Pending</option>

                <option value="In Progress">In Progress</option>

                <option value="Completed">Completed</option>

                <option value="reached">Reached 100%</option>

                <option value="No Updates">No Updates</option>

            </select>

            <select id="sortFilter"
                    aria-label="Sort progress">

                <option value="latest">Latest Updates</option>

                <option value="highest">Highest Progress</option>

                <option value="lowest">Lowest Progress</option>

            </select>

            <button type="button"
                    id="resetButton"
                    class="action-button secondary-button">

                <i class="fa-solid fa-filter-circle-xmark"></i>

                Reset Filters

            </button>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalAssignments ?> assignments

        </p>

        <div id="progressList">

        <?php foreach ($assignments as $assignment): ?>

            <?php

            $id = (int)$assignment["AssignmentID"];

            $percentage = max(
                0,
                min(
                    100,
                    (int)($assignment["ProgressPercentage"] ?? 0)
                )
            );

            $status =
                $assignment["ProgressStatus"] ?? "No Updates";

            $updates = $progressHistory[$id] ?? [];

            ?>

            <article class="progress-card"
                     id="assignment-<?= $id ?>"
                     data-id="<?= $id ?>"
                     data-status="<?= e($status) ?>"
                     data-progress="<?= $percentage ?>">

                <div class="project-header">

                    <div>

                        <h3>

                            <?= e($assignment["ProjectTitle"]) ?>

                        </h3>

                        <span class="project-reference">

                            Assignment #<?= $id ?>

                            |

                            Project #<?= (int)$assignment["ProjectID"] ?>

                        </span>

                    </div>

                    <span class="status-badge <?= e(
                        progressClass($status)
                    ) ?>">

                        <?= e($status) ?>

                    </span>

                </div>

                <div class="project-meta">

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-laptop-code"></i>

                            Freelancer

                        </span>

                        <strong>

                            <?= e($assignment["FreelancerName"]) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-user"></i>

                            Client

                        </span>

                        <strong>

                            <?= e($assignment["ClientName"]) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-calendar-check"></i>

                            Due Date

                        </span>

                        <strong>

                            <?= e(
                                $assignment["DueDate"] instanceof DateTimeInterface
                                ? $assignment["DueDate"]->format("d M Y")
                                : ($assignment["DueDate"] ?: "Not specified")
                            ) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>Project Status</span>

                        <strong>

                            <?= e($assignment["ProjectStatus"]) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>Assignment Status</span>

                        <strong>

                            <?= e($assignment["AssignmentStatus"]) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>Total Progress Updates</span>

                        <strong>

                            <?= count($updates) ?> updates

                        </strong>

                    </div>

                </div>

                <div class="latest-progress">

                    <div class="progress-heading">

                        <span>

                            <i class="fa-solid fa-chart-line"></i>

                            Latest Progress

                        </span>

                        <strong><?= $percentage ?>%</strong>

                    </div>

                    <div class="progress-track"
                         role="progressbar"
                         aria-label="Assignment progress"
                         aria-valuemin="0"
                         aria-valuemax="100"
                         aria-valuenow="<?= $percentage ?>">

                        <div class="progress-fill <?= $percentage === 100
                            ? "complete" : "" ?>"
                             style="width:<?= $percentage ?>%">

                        </div>

                    </div>

                    <p class="progress-description">

                        <?= nl2br(e(
                            $assignment["ProgressDescription"]
                            ?: "No progress updates submitted yet."
                        )) ?>

                    </p>

                    <p class="updated-date">

                        <i class="fa-solid fa-clock"></i>

                        Last updated:

                        <?= e(formatDate(
                            $assignment["UpdatedDate"]
                        )) ?>

                    </p>

                </div>

                <div class="project-actions">

                    <button type="button"
                            class="action-button history-button"
                            data-target="history-<?= $id ?>"
                            aria-expanded="false">

                        <i class="fa-solid fa-clock-rotate-left"></i>

                        View Progress History

                    </button>

                    <a href="assignments.php?project_id=<?= (int)$assignment["ProjectID"] ?>"
                       class="action-button secondary-button">

                        <i class="fa-solid fa-user-check"></i>

                        View Assignment

                    </a>

                    <a href="manage_projects.php?project_id=<?= (int)$assignment["ProjectID"] ?>"
                       class="action-button secondary-button">

                        <i class="fa-solid fa-folder-open"></i>

                        View Project

                    </a>

                </div>

                <div class="history-panel"
                     id="history-<?= $id ?>"
                     hidden>

                    <h4>

                        <i class="fa-solid fa-clock-rotate-left"></i>

                        Progress History

                    </h4>

                    <?php if (empty($updates)): ?>

                        <p class="empty-text">

                            No progress history available.

                        </p>

                    <?php else: ?>

                        <div class="timeline">

                            <?php foreach ($updates as $update): ?>

                                <div class="timeline-item">

                                    <div class="timeline-heading">

                                        <strong>

                                            <?= (int)$update["ProgressPercentage"] ?>%

                                            Progress

                                        </strong>

                                        <span class="status-badge <?= e(
                                            progressClass(
                                                $update["ProgressStatus"]
                                            )
                                        ) ?>">

                                            <?= e($update["ProgressStatus"]) ?>

                                        </span>

                                    </div>

                                    <p class="timeline-description">

                                        <?= nl2br(e(
                                            $update["ProgressDescription"]
                                        )) ?>

                                    </p>

                                    <p class="timeline-date">

                                        <i class="fa-solid fa-calendar"></i>

                                        <?= e(formatDate(
                                            $update["UpdatedDate"]
                                        )) ?>

                                        |

                                        Update #<?= (int)$update["ProgressID"] ?>

                                    </p>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-chart-line"></i>

            <h3>No Progress Records Found</h3>

            <p>

                No assignments match your selected filters.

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

const sortFilter =
    document.getElementById("sortFilter");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const progressList =
    document.getElementById("progressList");

const cards = Array.from(
    document.querySelectorAll(".progress-card")
);

const stats = Array.from(
    document.querySelectorAll(".clickable-stat")
);

let selectedAssignment = <?= json_encode(
    $selectedAssignment
        ? (string)$selectedAssignment
        : ""
) ?>;

function filterProgress() {

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    let visibleCount = 0;

    cards.forEach(function(card) {

        const matchesSearch =
            card.textContent.toLowerCase().includes(search);

        const matchesStatus =
            status === "" ||

            (
                status === "reached" &&
                Number(card.dataset.progress) === 100
            ) ||

            card.dataset.status === status;

        const matchesAssignment =
            selectedAssignment === "" ||
            card.dataset.id === selectedAssignment;

        const visible =
            matchesSearch &&
            matchesStatus &&
            matchesAssignment;

        card.style.display = visible ? "" : "none";

        if (visible) {
            visibleCount++;
        }

    });

    resultsCount.textContent =
        "Showing " + visibleCount +
        " of " + cards.length +
        " assignments";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    stats.forEach(function(card) {

        const selected =
            card.dataset.filter === status &&
            selectedAssignment === "";

        card.classList.toggle("selected", selected);

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function sortProgress() {

    const sortedCards = [...cards];

    if (sortFilter.value === "highest") {

        sortedCards.sort(function(a, b) {

            return Number(b.dataset.progress) -
                   Number(a.dataset.progress);

        });

    } else if (sortFilter.value === "lowest") {

        sortedCards.sort(function(a, b) {

            return Number(a.dataset.progress) -
                   Number(b.dataset.progress);

        });

    }

    sortedCards.forEach(function(card) {

        progressList.appendChild(card);

    });

    filterProgress();

}

function selectFilter(value) {

    selectedAssignment = "";

    searchInput.value = "";

    statusFilter.value = value;

    filterProgress();

}

stats.forEach(function(card) {

    card.addEventListener("click", function() {

        selectFilter(card.dataset.filter);

    });

    card.addEventListener("keydown", function(event) {

        if (
            event.key === "Enter" ||
            event.key === " "
        ) {

            event.preventDefault();

            selectFilter(card.dataset.filter);

        }

    });

});

searchInput.addEventListener("input", function() {

    selectedAssignment = "";

    filterProgress();

});

statusFilter.addEventListener("change", function() {

    selectedAssignment = "";

    filterProgress();

});

sortFilter.addEventListener("change", sortProgress);

document.getElementById("resetButton")
    .addEventListener("click", function() {

        sortFilter.value = "latest";

        selectFilter("");

        sortProgress();

    });

document.querySelectorAll(".history-button")
    .forEach(function(button) {

        button.addEventListener("click", function() {

            const history = document.getElementById(
                button.dataset.target
            );

            const opening = history.hidden;

            history.hidden = !opening;

            button.setAttribute(
                "aria-expanded",
                opening ? "true" : "false"
            );

            button.innerHTML = opening

                ? '<i class="fa-solid fa-eye-slash"></i> Hide Progress History'

                : '<i class="fa-solid fa-clock-rotate-left"></i> View Progress History';

        });

    });

filterProgress();

if (selectedAssignment !== "") {

    const card = document.getElementById(
        "assignment-" + selectedAssignment
    );

    if (card) {

        const button =
            card.querySelector(".history-button");

        if (button) {
            button.click();
        }

    }

}

</script>

</body>

</html>