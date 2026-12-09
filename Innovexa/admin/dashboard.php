<?php

require_once __DIR__ . "/../includes/auth_check.php";

requireRole("Admin");

require_once __DIR__ . "/../config/database.php";

$fullName = htmlspecialchars(
    $_SESSION["full_name"] ?? "Administrator",
    ENT_QUOTES,
    "UTF-8"
);

$totalUsers = "N/A";
$totalFreelancers = "N/A";
$totalClients = "N/A";
$activeUsers = "N/A";

$sql = "
    SELECT
        COUNT(*) AS TotalUsers,
        COUNT(CASE WHEN UserRole = 'Freelancer' THEN 1 END) AS TotalFreelancers,
        COUNT(CASE WHEN UserRole = 'Client' THEN 1 END) AS TotalClients,
        COUNT(CASE WHEN AccountStatus = 'Active' THEN 1 END) AS ActiveUsers
    FROM dbo.Users
";

$stmt = sqlsrv_query($conn, $sql);

if ($stmt !== false) {

    $stats = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    );

    if (is_array($stats)) {

        $totalUsers = (int)$stats["TotalUsers"];

        $totalFreelancers = (int)$stats["TotalFreelancers"];

        $totalClients = (int)$stats["TotalClients"];

        $activeUsers = (int)$stats["ActiveUsers"];

    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Innovexa</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/workspace.css">

    <link rel="stylesheet"
          href="../assets/css/projects.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>

        a.stat-card,
        a.quick-action-card {

            display: block;
            text-decoration: none;
            color: inherit;
            cursor: pointer;

            transition:
                transform 0.2s ease,
                border-color 0.2s ease,
                background 0.2s ease;

        }

        a.stat-card:hover,
        a.quick-action-card:hover {

            transform: translateY(-3px);
            border-color: #818cf8;
            background: #1e293b;

        }

        a.stat-card:focus-visible,
        a.quick-action-card:focus-visible {

            outline: 2px solid #818cf8;
            outline-offset: 3px;

        }

        .activity-link {

            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #a5b4fc;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            margin-top: 15px;

        }

        .activity-link:hover {

            color: #c7d2fe;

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

        <a href="../index.php"
   class="home-icon"
   title="Back to Home"
   aria-label="Back to Home">
    <i class="fa-solid fa-house"></i>
</a>

            <p class="sidebar-label">

                WORKSPACE

            </p>

            <a href="dashboard.php"
               class="sidebar-link active">

                <i class="fa-solid fa-table-columns"></i>

                Dashboard

            </a>

            <a href="manage_users.php"
               class="sidebar-link">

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
               class="sidebar-link">

                <i class="fa-solid fa-triangle-exclamation"></i>

                Complaints

            </a>

            <a href="reports.php"
               class="sidebar-link">

                <i class="fa-solid fa-chart-line"></i>

                Reports

            </a>

            <a href="activity_logs.php"
               class="sidebar-link">

                <i class="fa-solid fa-clock-rotate-left"></i>

                Activity Logs

            </a>

            <p class="sidebar-label">

                ACCOUNT

            </p>

            <a href="profile.php"
               class="sidebar-link">

                <i class="fa-solid fa-user"></i>

                My Profile

            </a>

            <a href="settings.php"
               class="sidebar-link">

                <i class="fa-solid fa-gear"></i>

                Settings

            </a>

            <form action="../auth/logout.php"
                  method="POST">

                <button type="submit"
                        class="sidebar-link logout-link"
                        style="color: #f87171;">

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

                <h2>Dashboard</h2>

                <p>Workspace / Overview</p>

            </div>

            <div class="dashboard-user">

                <div class="user-avatar">

                    <i class="fa-solid fa-user-shield"></i>

                </div>

                <div>

                    <strong>

                        <?= $fullName ?>

                    </strong>

                    <p>Administrator Account</p>

                </div>

            </div>

        </header>

        <main class="dashboard-content">

            <section class="welcome-banner">

                <div>

                    <span class="welcome-label">

                        ADMIN WORKSPACE

                    </span>

                    <h1>

                        Welcome back, <?= $fullName ?>!

                    </h1>

                    <p>

                        Monitor users, manage platform activities
                        and maintain a secure AI marketplace.

                    </p>

                </div>

                <div class="welcome-icon">

                    <i class="fa-solid fa-shield-halved"></i>

                </div>

            </section>

            <section class="stats-grid">

                <a href="manage_users.php"
                   class="stat-card">

                    <div class="stat-icon purple">

                        <i class="fa-solid fa-users"></i>

                    </div>

                    <p>Total Users</p>

                    <h2><?= $totalUsers ?></h2>

                    <small>

                        Registered platform users

                    </small>

                </a>

                <a href="manage_users.php?role=Freelancer"
                   class="stat-card">

                    <div class="stat-icon blue">

                        <i class="fa-solid fa-laptop-code"></i>

                    </div>

                    <p>Freelancers</p>

                    <h2><?= $totalFreelancers ?></h2>

                    <small>

                        Registered AI professionals

                    </small>

                </a>

                <a href="manage_users.php?role=Client"
                   class="stat-card">

                    <div class="stat-icon orange">

                        <i class="fa-solid fa-building"></i>

                    </div>

                    <p>Clients</p>

                    <h2><?= $totalClients ?></h2>

                    <small>

                        Registered client accounts

                    </small>

                </a>

                <a href="manage_users.php?status=Active"
                   class="stat-card">

                    <div class="stat-icon green">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <p>Active Users</p>

                    <h2><?= $activeUsers ?></h2>

                    <small>

                        Active platform accounts

                    </small>

                </a>

            </section>

            <section class="quick-actions">

                <div class="section-heading">

                    <h2>Quick Actions</h2>

                    <p>

                        Manage important platform operations.

                    </p>

                </div>

                <div class="quick-actions-grid">

                    <a href="manage_users.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-users-gear"></i>

                        <h3>Manage Users</h3>

                        <p>

                            View and manage registered accounts.

                        </p>

                    </a>

                    <a href="complaints.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-triangle-exclamation"></i>

                        <h3>Manage Complaints</h3>

                        <p>

                            Review and resolve user complaints.

                        </p>

                    </a>

                    <a href="reports.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-chart-column"></i>

                        <h3>View Reports</h3>

                        <p>

                            Monitor platform performance.

                        </p>

                    </a>

                </div>

            </section>

            <section class="recent-section">

                <div class="section-heading">

                    <h2>Recent User Activity</h2>

                    <p>

                        Monitor the latest platform activities.

                    </p>

                </div>

                <div class="empty-state">

                    <i class="fa-solid fa-clock-rotate-left"></i>

                    <h3>Activity Overview</h3>

                    <p>

                        View platform activity records
                        and monitor user operations.

                    </p>

                    <a href="activity_logs.php"
                       class="activity-link">

                        View Activity Logs

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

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

</body>

</html>