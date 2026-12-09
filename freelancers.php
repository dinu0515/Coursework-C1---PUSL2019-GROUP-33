<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Manager");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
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

$freelancers = [];

$freelancerSkills = [];

$freelancerProjects = [];

$allSkills = [];

$loadError = "";

try {

    $freelancers = getRows($conn, "
        SELECT
            f.FreelancerID,
            u.FullName,
            u.AccountStatus,
            f.ProfessionalTitle,
            f.Biography,
            f.ExperienceYears,
            f.HourlyRate,
            f.AvailabilityStatus,
            f.Country,

            assignments.TotalAssignments,
            assignments.ActiveAssignments,
            assignments.CompletedAssignments,

            reviews.TotalReviews,
            reviews.AverageRating

        FROM dbo.Freelancers f

        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID

        OUTER APPLY (

            SELECT
                COUNT(*) AS TotalAssignments,

                COUNT(
                    CASE
                        WHEN a.AssignmentStatus
                        IN ('Active', 'In Progress')
                        THEN 1
                    END
                ) AS ActiveAssignments,

                COUNT(
                    CASE
                        WHEN a.AssignmentStatus = 'Completed'
                        THEN 1
                    END
                ) AS CompletedAssignments

            FROM dbo.Assignments a

            WHERE a.FreelancerID = f.FreelancerID

        ) assignments

        OUTER APPLY (

            SELECT
                COUNT(*) AS TotalReviews,
                AVG(CAST(r.Rating AS DECIMAL(10,2)))
                    AS AverageRating

            FROM dbo.Reviews r

            INNER JOIN dbo.Assignments a
                ON r.AssignmentID = a.AssignmentID

            WHERE a.FreelancerID = f.FreelancerID

        ) reviews

        ORDER BY u.FullName, f.FreelancerID
    ");

    $skills = getRows($conn, "
        SELECT
            fs.FreelancerID,
            s.SkillID,
            s.SkillName,
            fs.ProficiencyLevel,
            fs.YearsOfExperience

        FROM dbo.Freelancer_Skills fs

        INNER JOIN dbo.AI_Skills s
            ON fs.SkillID = s.SkillID

        ORDER BY s.SkillName
    ");

    foreach ($skills as $skill) {

        $freelancerSkills[$skill["FreelancerID"]][] = $skill;

    }

    $allSkills = getRows($conn, "
        SELECT SkillID, SkillName
        FROM dbo.AI_Skills
        ORDER BY SkillName
    ");

    $projects = getRows($conn, "
        SELECT
            a.AssignmentID,
            a.FreelancerID,
            a.ProjectID,
            a.AssignmentStatus,
            a.DueDate,
            p.ProjectTitle,
            p.ProjectStatus,

            latest.ProgressPercentage

        FROM dbo.Assignments a

        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID

        OUTER APPLY (

            SELECT TOP 1
                pp.ProgressPercentage

            FROM dbo.Project_Progress pp

            WHERE pp.AssignmentID = a.AssignmentID

            ORDER BY
                pp.UpdatedDate DESC,
                pp.ProgressID DESC

        ) latest

        ORDER BY a.AssignmentID DESC
    ");

    foreach ($projects as $project) {

        $freelancerProjects[$project["FreelancerID"]][] =
            $project;

    }

} catch (Throwable $ex) {

    $loadError = "Unable to retrieve complete freelancer information.";

}

$totalFreelancers = count($freelancers);

$availableFreelancers = 0;

$busyFreelancers = 0;

$unavailableFreelancers = 0;

foreach ($freelancers as $freelancer) {

    if ($freelancer["AvailabilityStatus"] === "Available") {
        $availableFreelancers++;
    }

    if ($freelancer["AvailabilityStatus"] === "Busy") {
        $busyFreelancers++;
    }

    if ($freelancer["AvailabilityStatus"] === "Unavailable") {
        $unavailableFreelancers++;
    }

}

function availabilityClass($status) {

    switch ($status) {

        case "Available":
            return "status-available";

        case "Busy":
            return "status-busy";

        case "Unavailable":
            return "status-unavailable";

        default:
            return "status-default";

    }

}

function formatDate($date) {

    return $date instanceof DateTimeInterface
        ? $date->format("d M Y")
        : ($date ?: "Not specified");

}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Freelancers | Innovexa</title>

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

.freelancers-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.freelancers-panel h2 {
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

.freelancer-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    align-items: start;
}

.freelancer-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 22px;
    transition: 0.2s;
}

.freelancer-card:hover {
    border-color: #6366f1;
}

.freelancer-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.freelancer-avatar {
    width: 55px;
    height: 55px;
    flex-shrink: 0;
    background: linear-gradient(
        135deg,
        #6366f1,
        #9333ea
    );
    border-radius: 14px;
    color: white;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 24px;
}

.freelancer-name {
    flex: 1;
    min-width: 0;
}

.freelancer-name h3 {
    color: white;
    font-size: 18px;
    margin-bottom: 6px;
    overflow-wrap: anywhere;
}

.freelancer-name p {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.6;
}

.status-row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 20px;
}

.status-badge {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.status-available {
    background: #064e3b;
    color: #6ee7b7;
}

.status-busy {
    background: #78350f;
    color: #fcd34d;
}

.status-unavailable {
    background: #7f1d1d;
    color: #fecaca;
}

.status-default {
    background: #334155;
    color: #cbd5e1;
}

.freelancer-meta {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin: 20px 0;
}

.meta-item {
    background: #1e293b;
    padding: 14px;
    border-radius: 8px;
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

.rating-row {
    color: #fbbf24;
    font-size: 14px;
    margin: 15px 0;
}

.rating-row small {
    color: #94a3b8;
    margin-left: 5px;
}

.skills-section {
    margin: 20px 0;
}

.skills-section h4 {
    color: #e2e8f0;
    font-size: 14px;
    margin-bottom: 12px;
}

.skill-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.skill-tag {
    background: #312e81;
    color: #c7d2fe;
    border-radius: 6px;
    padding: 7px 10px;
    font-size: 12px;
}

.assignment-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    margin: 20px 0;
}

.assignment-stat {
    text-align: center;
    background: #111827;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px 5px;
}

.assignment-stat strong {
    display: block;
    font-size: 21px;
    color: #a5b4fc;
    margin-bottom: 6px;
}

.assignment-stat span {
    color: #94a3b8;
    font-size: 11px;
}

.action-button {
    display: inline-flex;
    justify-content: center;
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

.profile-button {
    width: 100%;
}

.profile-details {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 18px;
    margin-top: 18px;
}

.profile-details h4 {
    color: #a5b4fc;
    margin-bottom: 15px;
}

.biography {
    color: #cbd5e1;
    font-size: 13px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.skill-detail {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 12px 0;
    border-bottom: 1px solid #334155;
    color: #e2e8f0;
    font-size: 13px;
}

.skill-detail small {
    color: #94a3b8;
    display: block;
    margin-top: 5px;
}

.proficiency {
    color: #a5b4fc;
    font-size: 12px;
}

.project-item {
    background: #1e293b;
    border-radius: 8px;
    padding: 15px;
    margin-top: 12px;
}

.project-item h5 {
    color: white;
    font-size: 14px;
    margin-bottom: 10px;
}

.project-item p {
    color: #94a3b8;
    font-size: 12px;
    line-height: 1.8;
}

.progress-heading {
    display: flex;
    justify-content: space-between;
    color: #cbd5e1;
    font-size: 12px;
    margin-top: 15px;
    margin-bottom: 8px;
}

.progress-track {
    height: 8px;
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

.project-link {
    display: inline-block;
    color: #a5b4fc;
    font-size: 12px;
    text-decoration: none;
    margin-top: 15px;
}

.project-link:hover {
    text-decoration: underline;
}

.empty-text {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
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

@media (max-width: 1100px) {

    .freelancer-grid {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 600px) {

    .freelancers-panel,
    .freelancer-card {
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

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-bars-progress"></i>
            Project Progress
        </a>

        <a href="freelancers.php" class="sidebar-link active">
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

        <h2>Freelancers</h2>

        <p>Workspace / Freelancer Monitoring</p>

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

                FREELANCER MANAGEMENT

            </span>

            <h1>Manage Freelancer Resources</h1>

            <p>

                Monitor freelancer expertise, availability,
                assignments and project performance.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-users"></i>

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

                <i class="fa-solid fa-users"></i>

            </div>

            <p>Total Freelancers</p>

            <h2><?= $loadError ? "N/A" : $totalFreelancers ?></h2>

            <small>Registered professionals</small>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Available"
             role="button"
             tabindex="0">

            <div class="stat-icon green">

                <i class="fa-solid fa-user-check"></i>

            </div>

            <p>Available Freelancers</p>

            <h2><?= $loadError ? "N/A" : $availableFreelancers ?></h2>

            <small>Reported as available</small>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Busy"
             role="button"
             tabindex="0">

            <div class="stat-icon orange">

                <i class="fa-solid fa-clock"></i>

            </div>

            <p>Busy Freelancers</p>

            <h2><?= $loadError ? "N/A" : $busyFreelancers ?></h2>

            <small>Reported as busy</small>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Unavailable"
             role="button"
             tabindex="0">

            <div class="stat-icon"
                 style="background:#7f1d1d;color:#fca5a5;">

                <i class="fa-solid fa-user-xmark"></i>

            </div>

            <p>Unavailable</p>

            <h2><?= $loadError ? "N/A" : $unavailableFreelancers ?></h2>

            <small>Currently unavailable</small>

        </div>

    </section>

    <div class="monitoring-notice">

        <i class="fa-solid fa-circle-info"></i>

        Managers can review freelancer profiles,
        skills and assignment performance.
        Account status management is restricted
        to administrators.

    </div>

    <section class="freelancers-panel">

        <h2>

            <i class="fa-solid fa-users"></i>

            Freelancer Directory

        </h2>

        <p class="panel-description">

            Browse registered AI professionals and
            monitor their current workload.

        </p>

        <div class="filter-bar">

            <input type="search"
                   id="searchInput"
                   aria-label="Search freelancers"
                   placeholder="Search name, title, skill or ID...">

            <select id="availabilityFilter"
                    aria-label="Availability">

                <option value="">All Availability</option>

                <option value="Available">Available</option>

                <option value="Busy">Busy</option>

                <option value="Unavailable">Unavailable</option>

            </select>

            <select id="skillFilter"
                    aria-label="Filter by skill">

                <option value="">All Skills</option>

                <?php foreach ($allSkills as $skill): ?>

                    <option value="<?= (int)$skill["SkillID"] ?>">

                        <?= e($skill["SkillName"]) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <select id="sortFilter"
                    aria-label="Sort freelancers">

                <option value="name">Name</option>

                <option value="experience">Most Experienced</option>

                <option value="rating">Highest Rating</option>

                <option value="workload">Highest Workload</option>

                <option value="rate">Lowest Hourly Rate</option>

            </select>

            <button type="button"
                    id="resetButton"
                    class="action-button secondary-button">

                <i class="fa-solid fa-filter-circle-xmark"></i>

                Reset

            </button>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalFreelancers ?> freelancers

        </p>

        <div class="freelancer-grid" id="freelancerList">

        <?php foreach ($freelancers as $freelancer): ?>

            <?php

            $id = (int)$freelancer["FreelancerID"];

            $skills = $freelancerSkills[$id] ?? [];

            $projects = $freelancerProjects[$id] ?? [];

            $skillIds = array_map(
                function ($skill) {
                    return (int)$skill["SkillID"];
                },
                $skills
            );

            $rating = $freelancer["AverageRating"] === null
                ? null
                : (float)$freelancer["AverageRating"];

            ?>

            <article class="freelancer-card"

                     data-availability="<?= e($freelancer["AvailabilityStatus"]) ?>"

                     data-skills="<?= e(implode(",", $skillIds)) ?>"

                     data-experience="<?= (int)$freelancer["ExperienceYears"] ?>"

                     data-rating="<?= $rating ?? -1 ?>"

                     data-workload="<?= (int)$freelancer["ActiveAssignments"] ?>"

                     data-rate="<?= (float)$freelancer["HourlyRate"] ?>">

                <div class="freelancer-header">

                    <div class="freelancer-avatar">

                        <i class="fa-solid fa-laptop-code"></i>

                    </div>

                    <div class="freelancer-name">

                        <h3>

                            <?= e($freelancer["FullName"]) ?>

                        </h3>

                        <p>

                            <?= e($freelancer["ProfessionalTitle"]) ?>

                        </p>

                        <p>

                            Freelancer #<?= $id ?>

                        </p>

                    </div>

                </div>

                <div class="status-row">

                    <span class="status-badge <?= e(
                        availabilityClass(
                            $freelancer["AvailabilityStatus"]
                        )
                    ) ?>">

                        <?= e($freelancer["AvailabilityStatus"]) ?>

                    </span>

                    <span class="status-badge <?=

                        $freelancer["AccountStatus"] === "Active"
                            ? "status-available"
                            : "status-unavailable"

                    ?>">

                        Account: <?= e($freelancer["AccountStatus"]) ?>

                    </span>

                </div>

                <div class="rating-row">

                    <i class="fa-solid fa-star"></i>

                    <?php if ($rating !== null): ?>

                        <?= number_format($rating, 1) ?> / 5

                        <small>

                            (<?= (int)$freelancer["TotalReviews"] ?> reviews)

                        </small>

                    <?php else: ?>

                        <small>No reviews yet</small>

                    <?php endif; ?>

                </div>

                <div class="freelancer-meta">

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-briefcase"></i>

                            Experience

                        </span>

                        <strong>

                            <?= (int)$freelancer["ExperienceYears"] ?>

                            years

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-wallet"></i>

                            Hourly Rate

                        </span>

                        <strong>

                            LKR <?= number_format(
                                (float)$freelancer["HourlyRate"],
                                2
                            ) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-location-dot"></i>

                            Country

                        </span>

                        <strong>

                            <?= e(
                                $freelancer["Country"]
                                ?: "Not specified"
                            ) ?>

                        </strong>

                    </div>

                    <div class="meta-item">

                        <span>

                            <i class="fa-solid fa-code"></i>

                            Registered Skills

                        </span>

                        <strong>

                            <?= count($skills) ?> skills

                        </strong>

                    </div>

                </div>

                <div class="skills-section">

                    <h4>Professional Skills</h4>

                    <?php if (empty($skills)): ?>

                        <p class="empty-text">

                            No skills registered yet.

                        </p>

                    <?php else: ?>

                        <div class="skill-tags">

                            <?php foreach ($skills as $skill): ?>

                                <span class="skill-tag">

                                    <?= e($skill["SkillName"]) ?>

                                </span>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </div>

                <div class="assignment-summary">

                    <div class="assignment-stat">

                        <strong>

                            <?= (int)$freelancer["TotalAssignments"] ?>

                        </strong>

                        <span>Total Projects</span>

                    </div>

                    <div class="assignment-stat">

                        <strong style="color:#60a5fa;">

                            <?= (int)$freelancer["ActiveAssignments"] ?>

                        </strong>

                        <span>Active</span>

                    </div>

                    <div class="assignment-stat">

                        <strong style="color:#34d399;">

                            <?= (int)$freelancer["CompletedAssignments"] ?>

                        </strong>

                        <span>Completed</span>

                    </div>

                </div>

                <button type="button"
                        class="action-button profile-button"
                        data-target="profile-<?= $id ?>"
                        aria-expanded="false">

                    <i class="fa-solid fa-eye"></i>

                    View Freelancer Profile

                </button>

                <div class="profile-details"
                     id="profile-<?= $id ?>"
                     hidden>

                    <h4>

                        <i class="fa-solid fa-user"></i>

                        Professional Biography

                    </h4>

                    <p class="biography">

                        <?= nl2br(e(
                            $freelancer["Biography"]
                            ?: "No biography provided."
                        )) ?>

                    </p>

                    <h4 style="margin-top:25px;">

                        Skills and Proficiency

                    </h4>

                    <?php if (empty($skills)): ?>

                        <p class="empty-text">

                            No skill details available.

                        </p>

                    <?php else: ?>

                        <?php foreach ($skills as $skill): ?>

                            <div class="skill-detail">

                                <div>

                                    <?= e($skill["SkillName"]) ?>

                                    <small>

                                        <?= (int)$skill["YearsOfExperience"] ?>

                                        years of experience

                                    </small>

                                </div>

                                <span class="proficiency">

                                    <?= e($skill["ProficiencyLevel"]) ?>

                                </span>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    <h4 style="margin-top:25px;">

                        <i class="fa-solid fa-folder-open"></i>

                        Project Assignments

                    </h4>

                    <?php if (empty($projects)): ?>

                        <p class="empty-text">

                            No project assignments available.

                        </p>

                    <?php else: ?>

                        <?php foreach ($projects as $project): ?>

                            <?php

                            $percentage = max(
                                0,
                                min(
                                    100,
                                    (int)($project["ProgressPercentage"] ?? 0)
                                )
                            );

                            ?>

                            <div class="project-item">

                                <h5>

                                    <?= e($project["ProjectTitle"]) ?>

                                </h5>

                                <p>

                                    Assignment #<?= (int)$project["AssignmentID"] ?>

                                </p>

                                <p>

                                    Status:

                                    <?= e($project["AssignmentStatus"]) ?>

                                </p>

                                <p>

                                    Due Date:

                                    <?= e(formatDate($project["DueDate"])) ?>

                                </p>

                                <div class="progress-heading">

                                    <span>Latest Progress</span>

                                    <strong><?= $percentage ?>%</strong>

                                </div>

                                <div class="progress-track"
                                     role="progressbar"
                                     aria-label="Assignment progress"
                                     aria-valuemin="0"
                                     aria-valuemax="100"
                                     aria-valuenow="<?= $percentage ?>">

                                    <div class="progress-fill"
                                         style="width:<?= $percentage ?>%">

                                    </div>

                                </div>

                                <a href="project_progress.php?assignment_id=<?= (int)$project["AssignmentID"] ?>"
                                   class="project-link">

                                    <i class="fa-solid fa-chart-line"></i>

                                    View Project Progress

                                </a>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-users"></i>

            <h3>No Freelancers Found</h3>

            <p>

                No freelancers match your selected filters.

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

const availabilityFilter =
    document.getElementById("availabilityFilter");

const skillFilter =
    document.getElementById("skillFilter");

const sortFilter =
    document.getElementById("sortFilter");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const freelancerList =
    document.getElementById("freelancerList");

const cards = Array.from(
    document.querySelectorAll(".freelancer-card")
);

const stats = Array.from(
    document.querySelectorAll(".clickable-stat")
);

function filterFreelancers() {

    const search =
        searchInput.value.toLowerCase().trim();

    const availability =
        availabilityFilter.value;

    const skill =
        skillFilter.value;

    let visibleCount = 0;

    cards.forEach(function(card) {

        const matchesSearch =
            card.textContent.toLowerCase().includes(search);

        const matchesAvailability =
            availability === "" ||
            card.dataset.availability === availability;

        const skills =
            card.dataset.skills.split(",");

        const matchesSkill =
            skill === "" ||
            skills.includes(skill);

        const visible =
            matchesSearch &&
            matchesAvailability &&
            matchesSkill;

        card.style.display = visible ? "" : "none";

        if (visible) {
            visibleCount++;
        }

    });

    resultsCount.textContent =
        "Showing " + visibleCount +
        " of " + cards.length +
        " freelancers";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    stats.forEach(function(card) {

        const selected =
            card.dataset.filter === availability;

        card.classList.toggle("selected", selected);

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function sortFreelancers() {

    const sortedCards = [...cards];

    const sort = sortFilter.value;

    if (sort === "experience") {

        sortedCards.sort(function(a, b) {

            return Number(b.dataset.experience) -
                   Number(a.dataset.experience);

        });

    } else if (sort === "rating") {

        sortedCards.sort(function(a, b) {

            return Number(b.dataset.rating) -
                   Number(a.dataset.rating);

        });

    } else if (sort === "workload") {

        sortedCards.sort(function(a, b) {

            return Number(b.dataset.workload) -
                   Number(a.dataset.workload);

        });

    } else if (sort === "rate") {

        sortedCards.sort(function(a, b) {

            return Number(a.dataset.rate) -
                   Number(b.dataset.rate);

        });

    }

    sortedCards.forEach(function(card) {

        freelancerList.appendChild(card);

    });

    filterFreelancers();

}

function selectAvailability(value) {

    searchInput.value = "";

    skillFilter.value = "";

    availabilityFilter.value = value;

    filterFreelancers();

}

stats.forEach(function(card) {

    card.addEventListener("click", function() {

        selectAvailability(card.dataset.filter);

    });

    card.addEventListener("keydown", function(event) {

        if (
            event.key === "Enter" ||
            event.key === " "
        ) {

            event.preventDefault();

            selectAvailability(card.dataset.filter);

        }

    });

});

searchInput.addEventListener(
    "input",
    filterFreelancers
);

availabilityFilter.addEventListener(
    "change",
    filterFreelancers
);

skillFilter.addEventListener(
    "change",
    filterFreelancers
);

sortFilter.addEventListener(
    "change",
    sortFreelancers
);

document.getElementById("resetButton")
    .addEventListener("click", function() {

        searchInput.value = "";

        availabilityFilter.value = "";

        skillFilter.value = "";

        sortFilter.value = "name";

        sortFreelancers();

    });

document.querySelectorAll(".profile-button")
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

                ? '<i class="fa-solid fa-eye-slash"></i> Hide Freelancer Profile'

                : '<i class="fa-solid fa-eye"></i> View Freelancer Profile';

        });

    });

filterFreelancers();

</script>

</body>

</html>