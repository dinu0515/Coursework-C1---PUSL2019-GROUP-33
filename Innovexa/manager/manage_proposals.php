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

$proposals = [];

$loadError = "";

try {

    $proposals = getRows($conn, "
        SELECT
            pr.ProposalID,
            pr.ProjectID,
            pr.FreelancerID,
            pr.ProposalDescription,
            pr.ProposedBudget,
            pr.EstimatedDuration,
            pr.ProposalStatus,
            pr.SubmittedDate,

            p.ProjectTitle,
            p.ProjectStatus,
            p.Budget AS ProjectBudget,
            p.Deadline,

            fu.FullName AS FreelancerName,
            f.ProfessionalTitle,
            f.ExperienceYears,
            f.AvailabilityStatus,

            cu.FullName AS ClientName,
            c.OrganizationName,

            assignment.AssignmentID,
            assignment.AssignmentStatus

        FROM dbo.Proposals pr

        INNER JOIN dbo.Projects p
            ON pr.ProjectID = p.ProjectID

        INNER JOIN dbo.Freelancers f
            ON pr.FreelancerID = f.FreelancerID

        INNER JOIN dbo.Users fu
            ON f.UserID = fu.UserID

        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID

        INNER JOIN dbo.Users cu
            ON c.UserID = cu.UserID

        OUTER APPLY (

            SELECT TOP 1
                a.AssignmentID,
                a.AssignmentStatus

            FROM dbo.Assignments a

            WHERE a.ProposalID = pr.ProposalID

            ORDER BY a.AssignmentID DESC

        ) assignment

        ORDER BY
            pr.SubmittedDate DESC,
            pr.ProposalID DESC
    ");

} catch (Throwable $ex) {

    $loadError = "Unable to retrieve proposal records.";

}

$totalProposals = count($proposals);

$pendingProposals = 0;

$acceptedProposals = 0;

$rejectedProposals = 0;

$statuses = ["Pending", "Accepted", "Rejected"];

foreach ($proposals as $proposal) {

    $status = $proposal["ProposalStatus"] ?? "Unknown";

    $statuses[] = $status;

    if ($status === "Pending") {
        $pendingProposals++;
    }

    if ($status === "Accepted") {
        $acceptedProposals++;
    }

    if ($status === "Rejected") {
        $rejectedProposals++;
    }
}

$statuses = array_unique($statuses);

$selectedProject = filter_var(
    $_GET["project_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

function statusClass($status) {

    switch ($status) {

        case "Pending":
            return "status-pending";

        case "Accepted":
            return "status-accepted";

        case "Rejected":
            return "status-rejected";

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

<title>Manage Proposals | Innovexa</title>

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

.proposals-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.proposals-panel h2 {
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

.proposal-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 20px;
}

.proposal-card:hover {
    border-color: #6366f1;
}

.proposal-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 15px;
}

.proposal-header h3 {
    color: white;
    font-size: 20px;
    margin-bottom: 8px;
}

.proposal-reference {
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

.status-pending {
    background: #78350f;
    color: #fcd34d;
}

.status-accepted {
    background: #064e3b;
    color: #6ee7b7;
}

.status-rejected {
    background: #7f1d1d;
    color: #fecaca;
}

.status-default {
    background: #334155;
    color: #cbd5e1;
}

.freelancer-info {
    display: flex;
    align-items: center;
    gap: 14px;
    margin: 22px 0;
}

.freelancer-avatar {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #312e81;
    color: #c7d2fe;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.freelancer-info strong {
    color: white;
    display: block;
    margin-bottom: 6px;
}

.freelancer-info p {
    color: #94a3b8;
    font-size: 13px;
}

.proposal-meta {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin: 20px 0;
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
    margin-bottom: 8px;
}

.meta-item strong {
    color: #e2e8f0;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.proposal-details {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
    margin-top: 20px;
}

.proposal-details h4 {
    color: #a5b4fc;
    margin-bottom: 15px;
}

.proposal-description {
    color: #cbd5e1;
    font-size: 14px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.detail-row {
    color: #cbd5e1;
    font-size: 14px;
    padding: 14px 0;
    border-bottom: 1px solid #334155;
    line-height: 1.7;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-row strong {
    color: white;
}

.proposal-actions {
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

.assignment-notice {
    background: #064e3b;
    border: 1px solid #047857;
    border-radius: 8px;
    color: #a7f3d0;
    padding: 15px;
    font-size: 13px;
    line-height: 1.7;
    margin-top: 20px;
}

.monitoring-notice {
    background: #172554;
    border: 1px solid #1e40af;
    border-radius: 8px;
    color: #bfdbfe;
    padding: 16px;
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

    .proposal-meta {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media (max-width: 600px) {

    .proposal-meta {
        grid-template-columns: 1fr;
    }

    .proposal-card,
    .proposals-panel {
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

        <a href="manage_proposals.php"
           class="sidebar-link active">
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

        <h2>Manage Proposals</h2>

        <p>Workspace / Proposal Management</p>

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

                PROPOSAL MANAGEMENT

            </span>

            <h1>Manage Freelancer Proposals</h1>

            <p>

                Review submitted proposals, monitor
                client decisions and track project assignments.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-file-contract"></i>

        </div>

    </section>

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

                <i class="fa-solid fa-file-contract"></i>

            </div>

            <p>Total Proposals</p>

            <h2><?= $loadError ? "N/A" : $totalProposals ?></h2>

            <small>All submitted proposals</small>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Pending"
             role="button"
             tabindex="0">

            <div class="stat-icon orange">

                <i class="fa-solid fa-clock"></i>

            </div>

            <p>Pending Proposals</p>

            <h2><?= $loadError ? "N/A" : $pendingProposals ?></h2>

            <small>Awaiting client decisions</small>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Accepted"
             role="button"
             tabindex="0">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Accepted Proposals</p>

            <h2><?= $loadError ? "N/A" : $acceptedProposals ?></h2>

            <small>Approved by clients</small>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Rejected"
             role="button"
             tabindex="0">

            <div class="stat-icon"
                 style="background:#7f1d1d;color:#fca5a5;">

                <i class="fa-solid fa-circle-xmark"></i>

            </div>

            <p>Rejected Proposals</p>

            <h2><?= $loadError ? "N/A" : $rejectedProposals ?></h2>

            <small>Unsuccessful proposals</small>

        </div>

    </section>

    <div class="monitoring-notice">

        <i class="fa-solid fa-circle-info"></i>

        Managers can monitor all submitted proposals.
        Proposal acceptance and rejection are handled
        through the client workspace.

    </div>

    <section class="proposals-panel">

        <h2>

            <i class="fa-solid fa-list-check"></i>

            All Freelancer Proposals

        </h2>

        <p class="panel-description">

            Browse proposals submitted for AI projects
            across the Innovexa platform.

        </p>

        <div class="filter-bar">

            <input type="search"
                   id="searchInput"
                   aria-label="Search proposals"
                   placeholder="Search project, freelancer, client or ID...">

            <select id="statusFilter"
                    aria-label="Proposal status">

                <option value="">All Statuses</option>

                <?php foreach ($statuses as $status): ?>

                    <option value="<?= e($status) ?>">

                        <?= e($status) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="button"
                    class="action-button secondary-button"
                    id="resetButton">

                <i class="fa-solid fa-filter-circle-xmark"></i>

                Reset Filters

            </button>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalProposals ?> proposals

        </p>

        <?php foreach ($proposals as $proposal): ?>

            <?php

            $id = (int)$proposal["ProposalID"];

            $projectId = (int)$proposal["ProjectID"];

            $status = $proposal["ProposalStatus"] ?? "Unknown";

            ?>

            <article class="proposal-card"
                     data-project="<?= $projectId ?>"
                     data-status="<?= e($status) ?>">

                <div class="proposal-header">

                    <div>

                        <h3>

                            <?= e($proposal["ProjectTitle"]) ?>

                        </h3>

                        <span class="proposal-reference">

                            Proposal #<?= $id ?>

                            |

                            Project #<?= $projectId ?>

                            |

                            <?= e(formatDate(
                                $proposal["SubmittedDate"]
                            )) ?>

                        </span>

                    </div>

                    <span class="status-badge <?= e(
                        statusClass($status)
                    ) ?>">

                        <?= e($status) ?>

                    </span>

                </div>

                <div class="freelancer-info">

                    <div class="freelancer-avatar">

                        <i class="fa-solid fa-laptop-code"></i>

                    </div>

                    <div>

                        <strong>

                            <?= e($proposal["FreelancerName"]) ?>

                        </strong>

                        <p>

                            <?= e($proposal["ProfessionalTitle"]) ?>

                            |

                            <?= (int)$proposal["ExperienceYears"] ?>

                            years of experience

                        </p>

                    </div>

                </div>

                <div class="proposal-meta">

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-user"></i>

                            Client

                        </span>

                        <strong>

                            <?= e($proposal["ClientName"]) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-wallet"></i>

                            Proposed Budget

                        </span>

                        <strong style="color:#a5b4fc;">

                            LKR <?= number_format(
                                (float)$proposal["ProposedBudget"],
                                2
                            ) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-coins"></i>

                            Original Project Budget

                        </span>

                        <strong>

                            LKR <?= number_format(
                                (float)$proposal["ProjectBudget"],
                                2
                            ) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-clock"></i>

                            Estimated Duration

                        </span>

                        <strong>

                            <?= $proposal["EstimatedDuration"] === null
                                ? "Not specified"
                                : (int)$proposal["EstimatedDuration"] . " days" ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-calendar"></i>

                            Submitted Date

                        </span>

                        <strong>

                            <?= e(formatDate(
                                $proposal["SubmittedDate"]
                            )) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-diagram-project"></i>

                            Project Status

                        </span>

                        <strong>

                            <?= e($proposal["ProjectStatus"]) ?>

                        </strong>

                    </div>

                </div>

                <?php if ($proposal["AssignmentID"] !== null): ?>

                    <div class="assignment-notice">

                        <i class="fa-solid fa-circle-check"></i>

                        Project assignment created.

                        Assignment #<?= (int)$proposal["AssignmentID"] ?>

                        |

                        Status:

                        <?= e($proposal["AssignmentStatus"]) ?>

                    </div>

                <?php elseif ($status === "Accepted"): ?>

                    <div class="monitoring-notice">

                        <i class="fa-solid fa-triangle-exclamation"></i>

                        Accepted proposal has no linked assignment.
                        Database verification is required.

                    </div>

                <?php endif; ?>

                <div class="proposal-actions">

                    <button type="button"
                            class="action-button details-button"
                            data-target="details-<?= $id ?>"
                            aria-expanded="false">

                        <i class="fa-solid fa-eye"></i>

                        View Proposal

                    </button>

                    <a href="manage_projects.php?project_id=<?= $projectId ?>"
                       class="action-button secondary-button">

                        <i class="fa-solid fa-folder-open"></i>

                        View Project

                    </a>

                    <?php if ($proposal["AssignmentID"] !== null): ?>

                        <a href="assignments.php?project_id=<?= $projectId ?>"
                           class="action-button secondary-button">

                            <i class="fa-solid fa-user-check"></i>

                            View Assignment

                        </a>

                    <?php endif; ?>

                </div>

                <div class="proposal-details"
                     id="details-<?= $id ?>"
                     hidden>

                    <h4>

                        <i class="fa-solid fa-file-lines"></i>

                        Proposal Description

                    </h4>

                    <p class="proposal-description">

                        <?= nl2br(e(
                            $proposal["ProposalDescription"]
                            ?: "No proposal description provided."
                        )) ?>

                    </p>

                    <h4 style="margin-top:25px;">

                        Additional Information

                    </h4>

                    <div class="detail-row">

                        <strong>Freelancer ID:</strong>

                        #<?= (int)$proposal["FreelancerID"] ?>

                    </div>

                    <div class="detail-row">

                        <strong>Professional Title:</strong>

                        <?= e($proposal["ProfessionalTitle"]) ?>

                    </div>

                    <div class="detail-row">

                        <strong>Availability:</strong>

                        <?= e($proposal["AvailabilityStatus"]) ?>

                    </div>

                    <div class="detail-row">

                        <strong>Client Organization:</strong>

                        <?= e(
                            $proposal["OrganizationName"]
                            ?: "Not specified"
                        ) ?>

                    </div>

                    <div class="detail-row">

                        <strong>Project Deadline:</strong>

                        <?= e(formatDate($proposal["Deadline"])) ?>

                    </div>

                    <div class="detail-row">

                        <strong>Proposal Status:</strong>

                        <?= e($status) ?>

                    </div>

                </div>

            </article>

        <?php endforeach; ?>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-file-contract"></i>

            <h3>No Proposals Found</h3>

            <p>

                No proposals match the selected filters.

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
    document.querySelectorAll(".proposal-card")
);

const stats = Array.from(
    document.querySelectorAll(".clickable-stat")
);

let selectedProject = <?= json_encode(
    $selectedProject ? (string)$selectedProject : ""
) ?>;

function filterProposals() {

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    let visibleCount = 0;

    cards.forEach(function(card) {

        const matchesSearch =
            card.textContent.toLowerCase().includes(search);

        const matchesStatus =
            status === "" ||
            card.dataset.status === status;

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
        " proposals";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    stats.forEach(function(card) {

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

    filterProposals();

}

stats.forEach(function(card) {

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

    filterProposals();

});

statusFilter.addEventListener("change", function() {

    selectedProject = "";

    filterProposals();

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

                ? '<i class="fa-solid fa-eye-slash"></i> Hide Proposal'

                : '<i class="fa-solid fa-eye"></i> View Proposal';

        });

    });

filterProposals();

</script>

</body>

</html>