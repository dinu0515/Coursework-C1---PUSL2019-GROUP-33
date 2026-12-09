<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Manager");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function formatDate($date) {
    return $date instanceof DateTimeInterface
        ? $date->format("d M Y")
        : ($date ?: "Not specified");
}

function getRows($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database query failed.");
    }

    $rows = [];

    while (true) {

        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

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

function executeUpdate($conn, $sql, $params) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database update failed.");
    }

    while (($next = sqlsrv_next_result($stmt)) === true) {
    }

    sqlsrv_free_stmt($stmt);

    if ($next === false) {
        throw new RuntimeException("Database update failed.");
    }
}

$userId = (int)$_SESSION["user_id"];

$fullName = $_SESSION["full_name"] ?? "Manager";

$error = "";

$success = $_SESSION["manager_assignment_success"] ?? "";

unset($_SESSION["manager_assignment_success"]);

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

if (empty($_SESSION["manager_assignment_csrf"])) {

    $_SESSION["manager_assignment_csrf"] =
        bin2hex(random_bytes(32));
}

$csrf = $_SESSION["manager_assignment_csrf"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $assignmentId = filter_var(
        $_POST["assignment_id"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    $action = $_POST["action"] ?? "";

    if (!hash_equals($csrf, (string)($_POST["csrf"] ?? ""))) {

        $error = "Invalid request.";

    } elseif (!$assignmentId || $action !== "complete") {

        $error = "Invalid assignment action.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $manager = getRows($conn, "
                SELECT UserID
                FROM dbo.Users WITH (UPDLOCK, HOLDLOCK)
                WHERE UserID = ?
                AND UserRole = 'Manager'
                AND AccountStatus = 'Active'
            ", [$userId]);

            if (empty($manager)) {
                throw new RuntimeException("Manager access denied.");
            }

            $assignment = getRows($conn, "
                SELECT
                    AssignmentID,
                    ProjectID,
                    AssignmentStatus
                FROM dbo.Assignments WITH (UPDLOCK, HOLDLOCK)
                WHERE AssignmentID = ?
            ", [$assignmentId]);

            if (empty($assignment)) {

                throw new RuntimeException(
                    "Assignment not found."
                );
            }

            $record = $assignment[0];

            if (!in_array(
                $record["AssignmentStatus"],
                ["Active", "In Progress"],
                true
            )) {

                throw new RuntimeException(
                    "Only ongoing assignments can be completed."
                );
            }

            $projectId = (int)$record["ProjectID"];

            $project = getRows($conn, "
                SELECT ProjectID, ProjectStatus
                FROM dbo.Projects WITH (UPDLOCK, HOLDLOCK)
                WHERE ProjectID = ?
            ", [$projectId]);

            if (
                empty($project) ||
                $project[0]["ProjectStatus"] !== "In Progress"
            ) {

                throw new RuntimeException(
                    "Project is not currently in progress."
                );
            }

            $progress = getRows($conn, "
                SELECT TOP 1
                    ProgressPercentage,
                    ProgressStatus
                FROM dbo.Project_Progress
                    WITH (UPDLOCK, HOLDLOCK)
                WHERE AssignmentID = ?
                ORDER BY UpdatedDate DESC, ProgressID DESC
            ", [$assignmentId]);

            if (
                empty($progress) ||
                (int)$progress[0]["ProgressPercentage"] !== 100 ||
                $progress[0]["ProgressStatus"] !== "Completed"
            ) {

                throw new RuntimeException(
                    "The freelancer must reach 100% progress before completion."
                );
            }

            executeUpdate($conn, "
                UPDATE dbo.Assignments
                SET AssignmentStatus = 'Completed'
                WHERE AssignmentID = ?
            ", [$assignmentId]);

            $remaining = getRows($conn, "
                SELECT COUNT(*) AS RemainingAssignments
                FROM dbo.Assignments WITH (UPDLOCK, HOLDLOCK)
                WHERE ProjectID = ?
                AND (
                    AssignmentStatus IS NULL
                    OR AssignmentStatus <> 'Completed'
                )
            ", [$projectId]);

            if ((int)$remaining[0]["RemainingAssignments"] === 0) {

                executeUpdate($conn, "
                    UPDATE dbo.Projects
                    SET ProjectStatus = 'Completed'
                    WHERE ProjectID = ?
                ", [$projectId]);

            }

            executeUpdate($conn, "
                INSERT INTO dbo.Activity_Logs (
                    UserID,
                    ActivityType,
                    ActivityDescription
                )
                VALUES (?, ?, ?)
            ", [
                $userId,
                "Assignment Completion",
                "Manager completed assignment #" . $assignmentId
            ]);

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save assignment changes."
                );
            }

            $_SESSION["manager_assignment_success"] =
                "Assignment completed successfully.";

            header("Location: assignments.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = $ex->getMessage();

        }
    }
}

$assignments = [];

$loadError = "";

try {

    $assignments = getRows($conn, "
        SELECT
            a.AssignmentID,
            a.ProjectID,
            a.ProposalID,
            a.StartDate,
            a.DueDate,
            a.AssignmentStatus,

            p.ProjectTitle,
            p.ProjectStatus,
            p.ProjectDescription,

            fu.FullName AS FreelancerName,
            f.ProfessionalTitle,

            cu.FullName AS ClientName,

            pr.ProposedBudget,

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

        INNER JOIN dbo.Proposals pr
            ON a.ProposalID = pr.ProposalID

        OUTER APPLY (

            SELECT TOP 1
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

        ORDER BY a.AssignmentID DESC
    ");

} catch (Throwable $ex) {

    $loadError = "Unable to retrieve assignment records.";

}

$totalAssignments = count($assignments);

$activeAssignments = 0;

$completedAssignments = 0;

$readyAssignments = 0;

foreach ($assignments as $assignment) {

    $active = in_array(
        $assignment["AssignmentStatus"],
        ["Active", "In Progress"],
        true
    );

    if ($active) {
        $activeAssignments++;
    }

    if ($assignment["AssignmentStatus"] === "Completed") {
        $completedAssignments++;
    }

    if (
        $active &&
        $assignment["ProjectStatus"] === "In Progress" &&
        (int)$assignment["ProgressPercentage"] === 100 &&
        $assignment["ProgressStatus"] === "Completed"
    ) {
        $readyAssignments++;
    }
}

$selectedProject = filter_var(
    $_GET["project_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Project Assignments | Innovexa</title>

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

.assignments-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.assignments-panel h2 {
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
    padding: 12px;
    color: white;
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

.assignment-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 20px;
}

.assignment-card:hover {
    border-color: #6366f1;
}

.assignment-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
}

.assignment-header h3 {
    color: white;
    font-size: 20px;
    margin-bottom: 8px;
}

.assignment-reference {
    color: #94a3b8;
    font-size: 12px;
}

.status-badge {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    background: #334155;
    color: #cbd5e1;
}

.status-active {
    background: #1e3a8a;
    color: #bfdbfe;
}

.status-completed {
    background: #064e3b;
    color: #6ee7b7;
}

.status-ready {
    background: #78350f;
    color: #fcd34d;
}

.assignment-meta {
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

.progress-section {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
    margin-top: 20px;
}

.progress-header {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    color: #e2e8f0;
    margin-bottom: 15px;
    font-size: 14px;
}

.progress-header strong {
    color: #a5b4fc;
    font-size: 18px;
}

.progress-track {
    height: 12px;
    border-radius: 20px;
    background: #334155;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    border-radius: 20px;
    background: linear-gradient(
        90deg,
        #6366f1,
        #a855f7
    );
}

.progress-fill.complete {
    background: #22c55e;
}

.progress-description {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.8;
    margin-top: 15px;
    overflow-wrap: anywhere;
}

.assignment-actions {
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

.complete-button {
    background: #047857;
}

.complete-button:hover {
    background: #065f46;
}

.completion-note {
    background: #172554;
    border: 1px solid #1e40af;
    border-radius: 8px;
    padding: 14px;
    color: #bfdbfe;
    font-size: 13px;
    line-height: 1.7;
    margin-top: 18px;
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

@media (max-width: 1000px) {

    .assignment-meta {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media (max-width: 600px) {

    .assignment-meta {
        grid-template-columns: 1fr;
    }

    .assignments-panel,
    .assignment-card {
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

        <a href="assignments.php" class="sidebar-link active">
            <i class="fa-solid fa-user-check"></i>
            Project Assignments
        </a>

        <a href="manage_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-contract"></i>
            Manage Proposals
        </a>

        <a href="project_progress.php" class="sidebar-link">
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

        <h2>Project Assignments</h2>

        <p>Workspace / Assignment Management</p>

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

                ASSIGNMENT MANAGEMENT

            </span>

            <h1>Project Assignments</h1>

            <p>

                Coordinate assigned freelancers,
                monitor project progress and manage
                assignment completion.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-user-check"></i>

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

            <?= e($error) ?>

        </div>

    <?php endif; ?>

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

            <small>All project assignments</small>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="active"
             role="button"
             tabindex="0">

            <div class="stat-icon blue">

                <i class="fa-solid fa-user-check"></i>

            </div>

            <p>Active Assignments</p>

            <h2><?= $loadError ? "N/A" : $activeAssignments ?></h2>

            <small>Ongoing assignments</small>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="ready"
             role="button"
             tabindex="0">

            <div class="stat-icon orange">

                <i class="fa-solid fa-hourglass-half"></i>

            </div>

            <p>Ready for Completion</p>

            <h2><?= $loadError ? "N/A" : $readyAssignments ?></h2>

            <small>Awaiting manager approval</small>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="completed"
             role="button"
             tabindex="0">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Completed Assignments</p>

            <h2><?= $loadError ? "N/A" : $completedAssignments ?></h2>

            <small>Successfully completed</small>

        </div>

    </section>

    <section class="assignments-panel">

        <h2>

            <i class="fa-solid fa-list-check"></i>

            All Project Assignments

        </h2>

        <p class="panel-description">

            Review freelancer assignments and
            monitor their latest project progress.

        </p>

        <div class="filter-bar">

            <input type="search"
                   id="searchInput"
                   aria-label="Search assignments"
                   placeholder="Search project, freelancer, client or ID...">

            <select id="statusFilter"
                    aria-label="Assignment status">

                <option value="">All Assignments</option>

                <option value="active">Active Assignments</option>

                <option value="ready">Ready for Completion</option>

                <option value="completed">Completed</option>

            </select>

            <button type="button"
                    class="action-button secondary-button"
                    id="resetButton">

                <i class="fa-solid fa-filter-circle-xmark"></i>

                Reset Filters

            </button>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalAssignments ?> assignments

        </p>

        <?php foreach ($assignments as $assignment): ?>

            <?php

            $id = (int)$assignment["AssignmentID"];

            $status = $assignment["AssignmentStatus"] ?? "Unknown";

            $percentage = max(
                0,
                min(100, (int)$assignment["ProgressPercentage"])
            );

            $active = in_array(
                $status,
                ["Active", "In Progress"],
                true
            );

            $ready =
                $active &&
                $assignment["ProjectStatus"] === "In Progress" &&
                $percentage === 100 &&
                $assignment["ProgressStatus"] === "Completed";

            $badgeClass = $status === "Completed"
                ? "status-completed"
                : ($active ? "status-active" : "");

            ?>

            <article class="assignment-card"
                     data-project="<?= (int)$assignment["ProjectID"] ?>"
                     data-active="<?= $active ? "1" : "0" ?>"
                     data-ready="<?= $ready ? "1" : "0" ?>"
                     data-completed="<?= $status === "Completed" ? "1" : "0" ?>">

                <div class="assignment-header">

                    <div>

                        <h3>

                            <?= e($assignment["ProjectTitle"]) ?>

                        </h3>

                        <span class="assignment-reference">

                            Assignment #<?= $id ?>

                            |

                            Project #<?= (int)$assignment["ProjectID"] ?>

                            |

                            Proposal #<?= (int)$assignment["ProposalID"] ?>

                        </span>

                    </div>

                    <div>

                        <span class="status-badge <?= e($badgeClass) ?>">

                            <?= e($status) ?>

                        </span>

                        <?php if ($ready): ?>

                            <span class="status-badge status-ready">

                                Ready for Completion

                            </span>

                        <?php endif; ?>

                    </div>

                </div>

                <div class="assignment-meta">

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-laptop-code"></i>

                            Assigned Freelancer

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

                            <i class="fa-solid fa-wallet"></i>

                            Agreed Budget

                        </span>

                        <strong>

                            LKR <?= number_format(
                                (float)$assignment["ProposedBudget"],
                                2
                            ) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-calendar"></i>

                            Start Date

                        </span>

                        <strong>

                            <?= e(formatDate($assignment["StartDate"])) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-calendar-check"></i>

                            Due Date

                        </span>

                        <strong>

                            <?= e(formatDate($assignment["DueDate"])) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-diagram-project"></i>

                            Project Status

                        </span>

                        <strong>

                            <?= e($assignment["ProjectStatus"]) ?>

                        </strong>

                    </div>

                </div>

                <div class="progress-section">

                    <div class="progress-header">

                        <span>

                            <i class="fa-solid fa-chart-line"></i>

                            Latest Project Progress

                        </span>

                        <strong><?= $percentage ?>%</strong>

                    </div>

                    <div class="progress-track"
                         role="progressbar"
                         aria-label="Project progress"
                         aria-valuemin="0"
                         aria-valuemax="100"
                         aria-valuenow="<?= $percentage ?>">

                        <div class="progress-fill <?= $percentage === 100 ? "complete" : "" ?>"
                             style="width:<?= $percentage ?>%">

                        </div>

                    </div>

                    <p class="progress-description">

                        <?= nl2br(e(
                            $assignment["ProgressDescription"]
                            ?: "No progress updates submitted."
                        )) ?>

                    </p>

                    <p class="progress-description">

                        Last updated:

                        <?= e(formatDate($assignment["UpdatedDate"])) ?>

                    </p>

                </div>

                <div class="assignment-actions">

                    <a href="manage_projects.php?project_id=<?= (int)$assignment["ProjectID"] ?>"
                       class="action-button secondary-button">

                        <i class="fa-solid fa-eye"></i>

                        View Project

                    </a>

                    <a href="project_progress.php?assignment_id=<?= $id ?>"
                       class="action-button">

                        <i class="fa-solid fa-chart-line"></i>

                        View Progress

                    </a>

                    <?php if ($ready): ?>

                        <form method="POST"
                              onsubmit="return confirm('Confirm assignment completion?');">

                            <input type="hidden"
                                   name="csrf"
                                   value="<?= e($csrf) ?>">

                            <input type="hidden"
                                   name="assignment_id"
                                   value="<?= $id ?>">

                            <input type="hidden"
                                   name="action"
                                   value="complete">

                            <button type="submit"
                                    class="action-button complete-button">

                                <i class="fa-solid fa-circle-check"></i>

                                Mark as Completed

                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <?php if ($active && !$ready): ?>

                    <div class="completion-note">

                        <i class="fa-solid fa-circle-info"></i>

                        This assignment can be completed after
                        the freelancer submits a 100% completed
                        progress update.

                    </div>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-user-check"></i>

            <h3>No Assignments Found</h3>

            <p>

                No assignments match the selected filters.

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

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const cards = Array.from(
    document.querySelectorAll(".assignment-card")
);

const stats = Array.from(
    document.querySelectorAll(".clickable-stat")
);

let selectedProject = <?= json_encode(
    $selectedProject ? (string)$selectedProject : ""
) ?>;

function filterAssignments() {

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    let visibleCount = 0;

    cards.forEach(function(card) {

        const matchesSearch =
            card.textContent.toLowerCase().includes(search);

        const matchesStatus =
            status === "" ||
            card.dataset[status] === "1";

        const matchesProject =
            selectedProject === "" ||
            card.dataset.project === selectedProject;

        const visible =
            matchesSearch &&
            matchesStatus &&
            matchesProject;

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
            selectedProject === "";

        card.classList.toggle("selected", selected);

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function selectFilter(value) {

    selectedProject = "";

    searchInput.value = "";

    statusFilter.value = value;

    filterAssignments();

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

    selectedProject = "";

    filterAssignments();

});

statusFilter.addEventListener("change", function() {

    selectedProject = "";

    filterAssignments();

});

document.getElementById("resetButton")
    .addEventListener("click", function() {

        selectFilter("");

    });

filterAssignments();

</script>

</body>

</html>