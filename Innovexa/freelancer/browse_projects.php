<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

require_once __DIR__ . "/../config/database.php";

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$fullName = $_SESSION["full_name"] ?? "Freelancer";
$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT
        p.*,
        u.FullName AS ClientName
    FROM dbo.Projects p
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    INNER JOIN dbo.Users u
        ON c.UserID = u.UserID
    WHERE p.ProjectStatus = 'Open'
    AND u.AccountStatus = 'Active'
    AND (p.Deadline IS NULL OR p.Deadline >= CAST(GETDATE() AS date))
";

$params = [];

if ($search !== "") {

    $sql .= "
        AND (
            p.ProjectTitle LIKE ?
            OR p.ProjectDescription LIKE ?
        )
    ";

    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

$sql .= " ORDER BY p.ProjectID DESC";

$stmt = sqlsrv_query($conn, $sql, $params);

$projects = [];
$error = "";

if ($stmt !== false) {

    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $projects[] = $row;
    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));
    $error = "Unable to retrieve available projects.";

}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Browse Projects | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/workspace.css">
<link rel="stylesheet" href="../assets/css/projects.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

</head>

<body class="workspace-page">

<div class="client-layout">

    <aside class="client-sidebar">

        <div class="sidebar-logo">
            <img src="../assets/images/innovexa-logo.png" alt="Innovexa">
        </div>

        <div class="sidebar-menu">

            <p class="sidebar-label">WORKSPACE</p>

            <a href="dashboard.php" class="sidebar-link">
                <i class="fa-solid fa-table-columns"></i> Dashboard
            </a>

            <a href="browse_projects.php" class="sidebar-link active">
                <i class="fa-solid fa-magnifying-glass"></i> Browse Projects
            </a>

            <a href="my_proposals.php" class="sidebar-link">
                <i class="fa-solid fa-file-lines"></i> My Proposals
            </a>

            <a href="my_projects.php" class="sidebar-link">
                <i class="fa-solid fa-folder-open"></i> My Projects
            </a>

            <a href="project_progress.php" class="sidebar-link">
                <i class="fa-solid fa-chart-line"></i> Project Progress
            </a>

            <a href="skills.php" class="sidebar-link">
                <i class="fa-solid fa-code"></i> My Skills
            </a>

            <a href="services.php" class="sidebar-link">
                <i class="fa-solid fa-briefcase"></i> My Services
            </a>

            <a href="payment_history.php" class="sidebar-link">
                <i class="fa-solid fa-wallet"></i> Payment History
            </a>

            <a href="reviews.php" class="sidebar-link">
                <i class="fa-solid fa-star"></i> My Reviews
            </a>

            <a href="submit_complaint.php" class="sidebar-link">
                <i class="fa-solid fa-triangle-exclamation"></i> Submit Complaint
            </a>

            <p class="sidebar-label">ACCOUNT</p>

            <a href="profile.php" class="sidebar-link">
                <i class="fa-solid fa-user"></i> My Profile
            </a>

            <a href="settings.php" class="sidebar-link">
                <i class="fa-solid fa-gear"></i> Settings
            </a>

            <form action="../auth/logout.php" method="POST">
                <button type="submit" class="sidebar-link logout-link">
                    <i class="fa-solid fa-right-from-bracket"></i> Sign Out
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
                <h2>Browse Projects</h2>
                <p>Workspace / Discover Opportunities</p>
            </div>

            <div class="dashboard-user">

                <div class="user-avatar">
                    <i class="fa-solid fa-laptop-code"></i>
                </div>

                <div>
                    <strong><?php echo e($fullName); ?></strong>
                    <p>Freelancer Account</p>
                </div>

            </div>

        </header>

        <main class="dashboard-content">

            <section class="welcome-banner">

                <div>
                    <span class="welcome-label">DISCOVER OPPORTUNITIES</span>
                    <h1>Find Your Next AI Project</h1>
                    <p>Explore available projects and connect with clients.</p>
                </div>

                <div class="welcome-icon">
                    <i class="fa-solid fa-briefcase"></i>
                </div>

            </section>

            <section class="project-panel">

                <h2>Available Projects</h2>

                <form method="GET" class="project-filter">

                    <input type="text" name="search"
                           placeholder="Search AI projects..."
                           value="<?php echo e($search); ?>">

                    <button type="submit" class="primary-button">
                        <i class="fa-solid fa-magnifying-glass"></i> Search
                    </button>

                    <a href="browse_projects.php" class="secondary-button">
                        Reset
                    </a>

                </form>

                <?php if ($error !== ""): ?>

                    <p class="project-error"><?php echo e($error); ?></p>

                <?php endif; ?>

                <p class="result-count">
                    Showing <?php echo count($projects); ?> available projects
                </p>

                <div class="project-grid">

                    <?php foreach ($projects as $project): ?>

                        <article class="project-card">

                            <div class="panel-heading">
                                <span class="project-badge">Open</span>
                                <small>#<?php echo (int)$project["ProjectID"]; ?></small>
                            </div>

                            <h3><?php echo e($project["ProjectTitle"]); ?></h3>

                            <p class="project-description">
                                <?php echo e($project["ProjectDescription"]); ?>
                            </p>

                            <div class="project-meta">

                                <span>
                                    <i class="fa-solid fa-user"></i>
                                    <?php echo e($project["ClientName"]); ?>
                                </span>

                                <span>
                                    <i class="fa-solid fa-wallet"></i>
                                    LKR <?php echo number_format((float)$project["Budget"], 2); ?>
                                </span>

                                <span>
                                    <i class="fa-solid fa-calendar"></i>

                                    <?php echo $project["Deadline"] instanceof DateTimeInterface
                                        ? e($project["Deadline"]->format("Y-m-d"))
                                        : e($project["Deadline"] ?? "N/A"); ?>

                                </span>

                            </div>

                            <a href="submit_proposal.php?project_id=<?php echo (int)$project["ProjectID"]; ?>"
                               class="primary-button">

                                <i class="fa-solid fa-paper-plane"></i>
                                Submit Proposal

                            </a>

                        </article>

                    <?php endforeach; ?>

                </div>

                <?php if (empty($projects) && $error === ""): ?>

                    <div class="empty-state">
                        <i class="fa-solid fa-folder-open"></i>
                        <h3>No Projects Available</h3>
                        <p>Try another search or check back later.</p>
                    </div>

                <?php endif; ?>

            </section>

        </main>

        <footer class="dashboard-footer">
            <p>&copy; <?php echo date("Y"); ?> Innovexa. All rights reserved.</p>
        </footer>

    </div>

</div>

</body>
</html>