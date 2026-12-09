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

$error = "";

$success = $_SESSION["manager_projects_success"] ?? "";

unset($_SESSION["manager_projects_success"]);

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

if (empty($_SESSION["manager_projects_csrf"])) {

    $_SESSION["manager_projects_csrf"] =
        bin2hex(random_bytes(32));

}

$csrf = $_SESSION["manager_projects_csrf"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $projectId = filter_var(
        $_POST["project_id"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    $action = $_POST["action"] ?? "";

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh.";

    } elseif (!$projectId || $action !== "cancel") {

        $error = "Invalid project action.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $projects = getRows($conn, "
                SELECT ProjectID, ProjectStatus
                FROM dbo.Projects WITH (UPDLOCK, HOLDLOCK)
                WHERE ProjectID = ?
            ", [$projectId]);

            if (
                empty($projects) ||
                $projects[0]["ProjectStatus"] !== "Open"
            ) {

                throw new RuntimeException(
                    "Only open projects can be cancelled here."
                );

            }

            $assignments = getRows($conn, "
                SELECT AssignmentID
                FROM dbo.Assignments WITH (UPDLOCK, HOLDLOCK)
                WHERE ProjectID = ?
            ", [$projectId]);

            if (!empty($assignments)) {

                throw new RuntimeException(
                    "Projects with assignments cannot be cancelled here."
                );

            }

            $accepted = getRows($conn, "
                SELECT ProposalID
                FROM dbo.Proposals WITH (UPDLOCK, HOLDLOCK)
                WHERE ProjectID = ?
                AND ProposalStatus = 'Accepted'
            ", [$projectId]);

            if (!empty($accepted)) {

                throw new RuntimeException(
                    "Projects with accepted proposals cannot be cancelled."
                );

            }

            $stmt = sqlsrv_query($conn, "
                UPDATE dbo.Projects
                SET ProjectStatus = 'Cancelled'
                WHERE ProjectID = ?
                AND ProjectStatus = 'Open'
                AND EXISTS (
                    SELECT 1
                    FROM dbo.Users
                    WHERE UserID = ?
                    AND UserRole = 'Manager'
                    AND AccountStatus = 'Active'
                )
            ", [$projectId, $userId]);

            if ($stmt === false) {

                throw new RuntimeException(
                    "Unable to cancel project."
                );

            }

            $affected = sqlsrv_rows_affected($stmt);

            sqlsrv_free_stmt($stmt);

            if ($affected !== 1) {

                throw new RuntimeException(
                    "Project update unavailable."
                );

            }

            $stmt = sqlsrv_query($conn, "
                UPDATE dbo.Proposals
                SET ProposalStatus = 'Rejected'
                WHERE ProjectID = ?
                AND ProposalStatus = 'Pending'
            ", [$projectId]);

            if ($stmt === false) {

                throw new RuntimeException(
                    "Unable to update pending proposals."
                );

            }

            while (($next = sqlsrv_next_result($stmt)) === true) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {

                throw new RuntimeException(
                    "Proposal update failed."
                );

            }

            $stmt = sqlsrv_query($conn, "
                INSERT INTO dbo.Activity_Logs (
                    UserID,
                    ActivityType,
                    ActivityDescription
                )
                VALUES (?, ?, ?)
            ", [
                $userId,
                "Project Cancellation",
                "Manager cancelled project #" . $projectId
            ]);

            if ($stmt === false) {

                throw new RuntimeException(
                    "Unable to record activity."
                );

            }

            sqlsrv_free_stmt($stmt);

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save project changes."
                );

            }

            $_SESSION["manager_projects_success"] =
                "Project cancelled successfully.";

            header("Location: manage_projects.php");

            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = $ex->getMessage();

        }

    }

}

$projects = [];

$assignmentMap = [];

$proposalMap = [];

$loadError = "";

try {

    $projects = getRows($conn, "
        SELECT
            p.ProjectID,
            p.ProjectTitle,
            p.ProjectDescription,
            p.Budget,
            p.ProjectStatus,
            p.CreatedDate,
            p.Deadline,
            u.FullName AS ClientName,
            c.OrganizationName,

            (
                SELECT COUNT(*)
                FROM dbo.Proposals pr
                WHERE pr.ProjectID = p.ProjectID
            ) AS ProposalCount,

            (
                SELECT COUNT(*)
                FROM dbo.Assignments a
                WHERE a.ProjectID = p.ProjectID
            ) AS AssignmentCount

        FROM dbo.Projects p

        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID

        INNER JOIN dbo.Users u
            ON c.UserID = u.UserID

        ORDER BY
            p.CreatedDate DESC,
            p.ProjectID DESC
    ");

    $assignments = getRows($conn, "
        SELECT
            a.AssignmentID,
            a.ProjectID,
            a.AssignmentStatus,
            a.StartDate,
            a.DueDate,
            u.FullName AS FreelancerName

        FROM dbo.Assignments a

        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID

        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID

        ORDER BY a.AssignmentID DESC
    ");

    foreach ($assignments as $assignment) {

        $assignmentMap[$assignment["ProjectID"]][] =
            $assignment;

    }

    $proposals = getRows($conn, "
        SELECT
            pr.ProposalID,
            pr.ProjectID,
            pr.ProposedBudget,
            pr.EstimatedDuration,
            pr.ProposalStatus,
            u.FullName AS FreelancerName

        FROM dbo.Proposals pr

        INNER JOIN dbo.Freelancers f
            ON pr.FreelancerID = f.FreelancerID

        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID

        ORDER BY pr.ProposalID DESC
    ");

    foreach ($proposals as $proposal) {

        $proposalMap[$proposal["ProjectID"]][] =
            $proposal;

    }

} catch (Throwable $ex) {

    $loadError = "Unable to retrieve complete project information.";

}

$totalProjects = count($projects);

$openProjects = 0;

$inProgressProjects = 0;

$completedProjects = 0;

$statuses = [];

foreach ($projects as $project) {

    $status = $project["ProjectStatus"] ?? "Unknown";

    $statuses[] = $status;

    if ($status === "Open") {
        $openProjects++;
    }

    if ($status === "In Progress") {
        $inProgressProjects++;
    }

    if ($status === "Completed") {
        $completedProjects++;
    }

}

$statuses = array_unique(array_merge(
    $statuses,
    ["Open", "In Progress", "Completed", "Cancelled"]
));

sort($statuses);

$selectedStatus = (string)($_GET["status"] ?? "");

if (!in_array($selectedStatus, $statuses, true)) {

    $selectedStatus = "";

}

$selectedProject = filter_var(
    $_GET["project_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

function statusClass($status) {

    switch ($status) {

        case "Open":
            return "status-open";

        case "In Progress":
            return "status-progress";

        case "Completed":
        case "Accepted":
        case "Active":
            return "status-completed";

        case "Cancelled":
        case "Rejected":
            return "status-cancelled";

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

<title>Manage Projects | Innovexa</title>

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

.projects-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.projects-panel h2 {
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
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 12px;
    font-family: inherit;
    font-size: 14px;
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

.manager-project-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 18px;
}

.manager-project-card:hover {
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

.project-description {
    color: #cbd5e1;
    line-height: 1.8;
    font-size: 14px;
    margin: 20px 0;
    overflow-wrap: anywhere;
}

.project-meta {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin: 20px 0;
}

.meta-item {
    background: #1e293b;
    border-radius: 8px;
    padding: 15px;
}

.meta-item span {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-bottom: 8px;
}

.meta-item strong {
    color: #e2e8f0;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.status-badge {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.status-open {
    background: #1e3a8a;
    color: #bfdbfe;
}

.status-progress {
    background: #78350f;
    color: #fcd34d;
}

.status-completed {
    background: #064e3b;
    color: #6ee7b7;
}

.status-cancelled {
    background: #7f1d1d;
    color: #fecaca;
}

.status-default {
    background: #334155;
    color: #cbd5e1;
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
    padding: 11px 16px;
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

.danger-button {
    background: #7f1d1d;
    color: #fecaca;
}

.danger-button:hover {
    background: #991b1b;
}

.project-details {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
    margin-top: 20px;
}

.project-details h4 {
    color: #a5b4fc;
    margin-bottom: 15px;
}

.detail-row {
    padding: 15px 0;
    border-bottom: 1px solid #334155;
    color: #cbd5e1;
    font-size: 14px;
    line-height: 1.8;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-row strong {
    color: white;
}

.detail-row p {
    margin-top: 5px;
    color: #94a3b8;
}

.empty-text {
    color: #94a3b8;
    font-size: 14px;
    padding: 10px 0;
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

@media (max-width: 1000px) {

    .project-meta {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media (max-width: 600px) {

    .project-meta {
        grid-template-columns: 1fr;
    }

    .projects-panel,
    .manager-project-card {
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

        <a href="manage_projects.php"
           class="sidebar-link active">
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

        <h2>Manage Projects</h2>

        <p>Workspace / Project Management</p>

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

                PROJECT MANAGEMENT

            </span>

            <h1>Manage Platform Projects</h1>

            <p>

                Monitor client projects, review proposals
                and coordinate freelancer assignments.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-folder-open"></i>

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
             data-status=""
             role="button"
             tabindex="0">

            <div class="stat-icon purple">

                <i class="fa-solid fa-folder-open"></i>

            </div>

            <p>Total Projects</p>

            <h2><?= $loadError ? "N/A" : $totalProjects ?></h2>

            <small>All platform projects</small>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Open"
             role="button"
             tabindex="0">

            <div class="stat-icon blue">

                <i class="fa-solid fa-folder-plus"></i>

            </div>

            <p>Open Projects</p>

            <h2><?= $loadError ? "N/A" : $openProjects ?></h2>

            <small>Available projects</small>

        </div>

        <div class="stat-card clickable-stat"
             data-status="In Progress"
             role="button"
             tabindex="0">

            <div class="stat-icon orange">

                <i class="fa-solid fa-spinner"></i>

            </div>

            <p>In Progress</p>

            <h2><?= $loadError ? "N/A" : $inProgressProjects ?></h2>

            <small>Ongoing projects</small>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Completed"
             role="button"
             tabindex="0">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Completed Projects</p>

            <h2><?= $loadError ? "N/A" : $completedProjects ?></h2>

            <small>Successfully completed</small>

        </div>

    </section>

    <section class="projects-panel">

        <h2>

            <i class="fa-solid fa-list-check"></i>

            All Projects

        </h2>

        <p class="panel-description">

            Browse and monitor projects submitted
            by platform clients.

        </p>

        <div class="filter-bar">

            <input type="search"
                   id="searchInput"
                   aria-label="Search projects"
                   placeholder="Search project title, client or ID...">

            <select id="statusFilter"
                    aria-label="Project status">

                <option value="">All Statuses</option>

                <?php foreach ($statuses as $status): ?>

                    <option value="<?= e($status) ?>"
                        <?= $selectedStatus === $status
                            ? "selected" : "" ?>>

                        <?= e($status) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="button"
                    id="resetButton"
                    class="action-button secondary-button">

                <i class="fa-solid fa-filter-circle-xmark"></i>

                Reset Filters

            </button>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalProjects ?> projects

        </p>

        <?php foreach ($projects as $project): ?>

            <?php

            $id = (int)$project["ProjectID"];

            $status =
                $project["ProjectStatus"] ?? "Unknown";

            $projectAssignments =
                $assignmentMap[$id] ?? [];

            $projectProposals =
                $proposalMap[$id] ?? [];

            $hasAccepted = false;

            foreach ($projectProposals as $proposal) {

                if ($proposal["ProposalStatus"] === "Accepted") {

                    $hasAccepted = true;

                    break;

                }

            }

            ?>

            <article class="manager-project-card"
                     id="project-<?= $id ?>"
                     data-id="<?= $id ?>"
                     data-status="<?= e($status) ?>">

                <div class="project-header">

                    <div>

                        <h3>

                            <?= e($project["ProjectTitle"]) ?>

                        </h3>

                        <span class="project-reference">

                            Project #<?= $id ?>

                            |

                            <?= e(formatDate(
                                $project["CreatedDate"]
                            )) ?>

                        </span>

                    </div>

                    <span class="status-badge <?= e(
                        statusClass($status)
                    ) ?>">

                        <?= e($status) ?>

                    </span>

                </div>

                <p class="project-description">

                    <?= nl2br(e(
                        $project["ProjectDescription"]
                        ?: "No description provided."
                    )) ?>

                </p>

                <div class="project-meta">

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-user"></i>

                            Client

                        </span>

                        <strong>

                            <?= e($project["ClientName"]) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-wallet"></i>

                            Project Budget

                        </span>

                        <strong>

                            LKR <?= number_format(
                                (float)$project["Budget"],
                                2
                            ) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-calendar"></i>

                            Deadline

                        </span>

                        <strong>

                            <?= e(formatDate(
                                $project["Deadline"]
                            )) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-file-contract"></i>

                            Proposals

                        </span>

                        <strong>

                            <?= (int)$project["ProposalCount"] ?>

                            submitted

                        </strong>

                    </div>

                </div>

                <div class="project-actions">

                    <button type="button"
                            class="action-button details-button"
                            data-target="details-<?= $id ?>"
                            aria-expanded="false">

                        <i class="fa-solid fa-eye"></i>

                        View Details

                    </button>

                    <a href="manage_proposals.php?project_id=<?= $id ?>"
                       class="action-button secondary-button">

                        <i class="fa-solid fa-file-contract"></i>

                        View Proposals

                    </a>

                    <?php if (
                        (int)$project["AssignmentCount"] > 0
                    ): ?>

                        <a href="assignments.php?project_id=<?= $id ?>"
                           class="action-button secondary-button">

                            <i class="fa-solid fa-user-check"></i>

                            Assignments

                        </a>

                    <?php endif; ?>

                    <?php if (
                        $loadError === "" &&
                        $status === "Open" &&
                        (int)$project["AssignmentCount"] === 0 &&
                        !$hasAccepted
                    ): ?>

                        <form method="POST"
                              onsubmit="return confirm('Cancel this project and reject its pending proposals?');">

                            <input type="hidden"
                                   name="csrf"
                                   value="<?= e($csrf) ?>">

                            <input type="hidden"
                                   name="project_id"
                                   value="<?= $id ?>">

                            <input type="hidden"
                                   name="action"
                                   value="cancel">

                            <button type="submit"
                                    class="action-button danger-button">

                                <i class="fa-solid fa-ban"></i>

                                Cancel Project

                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <div class="project-details"
                     id="details-<?= $id ?>"
                     hidden>

                    <h4>

                        <i class="fa-solid fa-circle-info"></i>

                        Project Information

                    </h4>

                    <div class="detail-row">

                        <strong>Client Organization:</strong>

                        <?= e(
                            $project["OrganizationName"]
                            ?: "Not specified"
                        ) ?>

                    </div>

                    <div class="detail-row">

                        <strong>Total Assignments:</strong>

                        <?= (int)$project["AssignmentCount"] ?>

                    </div>

                    <h4 style="margin-top:20px;">

                        Assigned Freelancers

                    </h4>

                    <?php if (empty($projectAssignments)): ?>

                        <p class="empty-text">

                            No assignment records available.

                        </p>

                    <?php else: ?>

                        <?php foreach (
                            $projectAssignments as $assignment
                        ): ?>

                            <div class="detail-row">

                                <strong>

                                    <?= e(
                                        $assignment["FreelancerName"]
                                    ) ?>

                                </strong>

                                <p>

                                    Assignment #<?= (int)
                                        $assignment["AssignmentID"] ?>

                                    |

                                    <?= e(
                                        $assignment["AssignmentStatus"]
                                    ) ?>

                                </p>

                                <p>

                                    Start:

                                    <?= e(formatDate(
                                        $assignment["StartDate"]
                                    )) ?>

                                    |

                                    Due:

                                    <?= e(formatDate(
                                        $assignment["DueDate"]
                                    )) ?>

                                </p>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    <h4 style="margin-top:20px;">

                        Submitted Proposals

                    </h4>

                    <?php if (empty($projectProposals)): ?>

                        <p class="empty-text">

                            No proposal records available.

                        </p>

                    <?php else: ?>

                        <?php foreach (
                            $projectProposals as $proposal
                        ): ?>

                            <div class="detail-row">

                                <strong>

                                    <?= e(
                                        $proposal["FreelancerName"]
                                    ) ?>

                                </strong>

                                <p>

                                    Proposal #<?= (int)
                                        $proposal["ProposalID"] ?>

                                    |

                                    LKR <?= number_format(
                                        (float)$proposal["ProposedBudget"],
                                        2
                                    ) ?>

                                </p>

                                <p>

                                    Duration:

                                    <?= e(
                                        $proposal["EstimatedDuration"]
                                        ?? "Not specified"
                                    ) ?>

                                    days

                                </p>

                                <span class="status-badge <?= e(
                                    statusClass(
                                        $proposal["ProposalStatus"]
                                    )
                                ) ?>">

                                    <?= e(
                                        $proposal["ProposalStatus"]
                                    ) ?>

                                </span>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-folder-open"></i>

            <h3>No Projects Found</h3>

            <p>

                No projects match your selected filters.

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

const projectCards = Array.from(
    document.querySelectorAll(".manager-project-card")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

let selectedProject = <?= json_encode(
    $selectedProject ? (string)$selectedProject : ""
) ?>;

function filterProjects() {

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    let visibleCount = 0;

    projectCards.forEach(function(card) {

        const matchesSearch =
            card.textContent.toLowerCase().includes(search);

        const matchesStatus =
            status === "" ||
            card.dataset.status === status;

        const matchesProject =
            selectedProject === "" ||
            card.dataset.id === selectedProject;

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
        " of " + projectCards.length +
        " projects";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    statCards.forEach(function(card) {

        const selected =
            card.dataset.status === status &&
            selectedProject === "";

        card.classList.toggle("selected", selected);

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function selectStatus(status) {

    selectedProject = "";

    searchInput.value = "";

    statusFilter.value = status;

    filterProjects();

}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        selectStatus(card.dataset.status);

    });

    card.addEventListener("keydown", function(event) {

        if (
            event.key === "Enter" ||
            event.key === " "
        ) {

            event.preventDefault();

            selectStatus(card.dataset.status);

        }

    });

});

searchInput.addEventListener("input", function() {

    selectedProject = "";

    filterProjects();

});

statusFilter.addEventListener("change", function() {

    selectedProject = "";

    filterProjects();

});

document.getElementById("resetButton")
    .addEventListener("click", function() {

        selectStatus("");

    });

document.querySelectorAll(".details-button")
    .forEach(function(button) {

        button.addEventListener("click", function() {

            const details = document.getElementById(
                button.dataset.target
            );

            const opening = details.hidden;

            details.hidden = !opening;

            button.setAttribute(
                "aria-expanded",
                opening ? "true" : "false"
            );

            button.innerHTML = opening

                ? '<i class="fa-solid fa-eye-slash"></i> Hide Details'

                : '<i class="fa-solid fa-eye"></i> View Details';

        });

    });

filterProjects();

if (selectedProject !== "") {

    const card = document.getElementById(
        "project-" + selectedProject
    );

    if (card) {

        const button =
            card.querySelector(".details-button");

        if (button) {

            button.click();

        }

    }

}

</script>

</body>

</html>