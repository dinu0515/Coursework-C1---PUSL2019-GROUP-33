<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$status = $_GET["status"] ?? "";
$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT p.*
    FROM dbo.Projects p
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    WHERE c.UserID = ?
";

$params = [$userId];

if ($status === "Active") {
    $sql .= " AND p.ProjectStatus IN ('Open', 'In Progress')";
} elseif (in_array($status, ["Open", "In Progress", "Completed"], true)) {
    $sql .= " AND p.ProjectStatus = ?";
    $params[] = $status;
}

if ($search !== "") {
    $sql .= " AND p.ProjectTitle LIKE ?";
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
    $error = "Unable to retrieve projects.";
}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Projects | Innovexa</title>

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

            <a href="my_projects.php" class="sidebar-link active">
                <i class="fa-solid fa-folder-open"></i> My Projects
            </a>

            <a href="create_project.php" class="sidebar-link">
                <i class="fa-solid fa-circle-plus"></i> Create Project
            </a>

            <a href="browse_freelancers.php" class="sidebar-link">
                <i class="fa-solid fa-users"></i> Browse Freelancers
            </a>

            <a href="manage_proposals.php" class="sidebar-link">
                <i class="fa-solid fa-file-lines"></i> Proposals
            </a>

            <a href="project_progress.php" class="sidebar-link">
                <i class="fa-solid fa-chart-line"></i> Project Progress
            </a>

            <a href="payments.php" class="sidebar-link">
                <i class="fa-solid fa-credit-card"></i> Payments
            </a>

            <a href="payment_history.php" class="sidebar-link">
                <i class="fa-solid fa-clock-rotate-left"></i> Payment History
            </a>

            <a href="reviews.php" class="sidebar-link">
                <i class="fa-solid fa-star"></i> Reviews &amp; Ratings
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
            <small>Client Workspace</small>
        </div>

    </aside>

    <div class="client-main">

        <header class="dashboard-topbar">
            <div>
                <h2>My Projects</h2>
                <p>Workspace / Project Management</p>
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
                    <span class="welcome-label">PROJECT MANAGEMENT</span>
                    <h1>Manage Your Projects</h1>
                    <p>View and monitor all your published AI projects.</p>
                </div>
                <div class="welcome-icon">
                    <i class="fa-solid fa-folder-open"></i>
                </div>
            </section>

            <section class="project-panel">

                <div class="panel-heading">
                    <h2>Published Projects</h2>

                    <a href="create_project.php" class="primary-button">
                        <i class="fa-solid fa-plus"></i> New Project
                    </a>
                </div>

                <form method="GET" class="project-filter">

                    <input type="text" name="search"
                           placeholder="Search projects..."
                           value="<?php echo e($search); ?>">

                    <select name="status">

                        <option value="">All Statuses</option>

                        <?php foreach (["Active", "Open", "In Progress", "Completed"] as $item): ?>

                            <option value="<?php echo e($item); ?>"
                                <?php echo $status === $item ? "selected" : ""; ?>>

                                <?php echo e($item); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button type="submit" class="primary-button">Search</button>

                    <a href="my_projects.php" class="secondary-button">Reset</a>

                </form>

                <?php if ($error !== ""): ?>
                    <p class="project-error"><?php echo e($error); ?></p>
                <?php endif; ?>

                <p class="result-count">
                    Showing <?php echo count($projects); ?> projects
                </p>

                <div class="project-grid">

                    <?php foreach ($projects as $project): ?>

                        <article class="project-card">

                            <div class="panel-heading">

                                <span class="project-badge">
                                    <?php echo e($project["ProjectStatus"]); ?>
                                </span>

                                <small>#<?php echo (int)$project["ProjectID"]; ?></small>

                            </div>

                            <h3><?php echo e($project["ProjectTitle"]); ?></h3>

                            <p class="project-description">
                                <?php echo e($project["ProjectDescription"]); ?>
                            </p>

                            <div class="project-meta">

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

                            <a href="project_details.php?id=<?php echo (int)$project["ProjectID"]; ?>"
                               class="primary-button">

                                View Details

                            </a>

                        </article>

                    <?php endforeach; ?>

                </div>

                <?php if (empty($projects) && $error === ""): ?>

                    <div class="empty-state">
                        <i class="fa-solid fa-folder-open"></i>
                        <h3>No Projects Found</h3>
                        <p>Create a project or change your search filters.</p>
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