<?php

require_once __DIR__ . "/../includes/auth_check.php";

requireRole("Freelancer");

$fullName = htmlspecialchars(
    $_SESSION["full_name"] ?? "Freelancer",
    ENT_QUOTES,
    "UTF-8"
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Freelancer Dashboard | Innovexa</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/workspace.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>

        a.stat-card,
        a.quick-action-card {
            display: block;
            text-decoration: none;
            color: inherit;
            cursor: pointer;
            transition: transform 0.2s ease,
                        border-color 0.2s ease;
        }

        a.stat-card:hover,
        a.quick-action-card:hover {
            transform: translateY(-3px);
            border-color: #818cf8;
        }

        a.stat-card:focus-visible,
        a.quick-action-card:focus-visible {
            outline: 2px solid #818cf8;
            outline-offset: 3px;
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

            <p class="sidebar-label">WORKSPACE</p>

            <a href="dashboard.php"
               class="sidebar-link active">

                <i class="fa-solid fa-table-columns"></i>
                Dashboard

            </a>

            <a href="browse_projects.php"
               class="sidebar-link">

                <i class="fa-solid fa-magnifying-glass"></i>
                Browse Projects

            </a>

            <a href="my_proposals.php"
               class="sidebar-link">

                <i class="fa-solid fa-file-lines"></i>
                My Proposals

            </a>

            <a href="my_projects.php"
               class="sidebar-link">

                <i class="fa-solid fa-briefcase"></i>
                My Assignments

            </a>

            <a href="project_progress.php"
               class="sidebar-link">

                <i class="fa-solid fa-chart-line"></i>
                Project Progress

            </a>

            <a href="my_skills.php"
               class="sidebar-link">

                <i class="fa-solid fa-code"></i>
                My Skills

            </a>

            <a href="my_services.php"
               class="sidebar-link">

                <i class="fa-solid fa-layer-group"></i>
                My Services

            </a>

            <a href="payment_history.php"
               class="sidebar-link">

                <i class="fa-solid fa-wallet"></i>
                Earnings

            </a>

            <a href="reviews.php"
               class="sidebar-link">

                <i class="fa-solid fa-star"></i>
                My Reviews

            </a>

            <a href="submit_complaint.php"
               class="sidebar-link">

                <i class="fa-solid fa-triangle-exclamation"></i>
                Submit Complaint

            </a>

            <p class="sidebar-label">ACCOUNT</p>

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

                <h2>Dashboard</h2>

                <p>Workspace / Overview</p>

            </div>

            <div class="dashboard-user">

                <div class="user-avatar">

                    <i class="fa-solid fa-laptop-code"></i>

                </div>

                <div>

                    <strong>
                        <?php echo $fullName; ?>
                    </strong>

                    <p>Freelancer Account</p>

                </div>

            </div>

        </header>

        <main class="dashboard-content">

            <section class="welcome-banner">

                <div>

                    <span class="welcome-label">
                        FREELANCER WORKSPACE
                    </span>

                    <h1>
                        Welcome back, <?php echo $fullName; ?>!
                    </h1>

                    <p>
                        Discover AI opportunities, showcase your skills
                        and manage your freelance projects.
                    </p>

                </div>

                <div class="welcome-icon">

                    <i class="fa-solid fa-laptop-code"></i>

                </div>

            </section>

            <section class="stats-grid">

                <a href="my_proposals.php"
                   class="stat-card">

                    <div class="stat-icon purple">

                        <i class="fa-solid fa-file-lines"></i>

                    </div>

                    <p>Total Proposals</p>

                    <h2>N/A</h2>

                    <small>Submitted proposals</small>

                </a>

                <a href="my_projects.php?status=Active"
                   class="stat-card">

                    <div class="stat-icon blue">

                        <i class="fa-solid fa-briefcase"></i>

                    </div>

                    <p>Active Projects</p>

                    <h2>N/A</h2>

                    <small>Projects in progress</small>

                </a>

                <a href="my_projects.php?status=Completed"
                   class="stat-card">

                    <div class="stat-icon orange">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <p>Completed Projects</p>

                    <h2>N/A</h2>

                    <small>Successfully delivered</small>

                </a>

                <a href="payment_history.php"
                   class="stat-card">

                    <div class="stat-icon green">

                        <i class="fa-solid fa-wallet"></i>

                    </div>

                    <p>Total Earnings</p>

                    <h2>N/A</h2>

                    <small>Received payments</small>

                </a>

            </section>

            <section class="quick-actions">

                <div class="section-heading">

                    <h2>Quick Actions</h2>

                    <p>Manage your freelance activities.</p>

                </div>

                <div class="quick-actions-grid">

                    <a href="browse_projects.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <h3>Browse Projects</h3>

                        <p>
                            Discover new AI project opportunities.
                        </p>

                    </a>

                    <a href="my_skills.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-code"></i>

                        <h3>Manage Skills</h3>

                        <p>
                            Showcase your technical expertise.
                        </p>

                    </a>

                    <a href="my_services.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-layer-group"></i>

                        <h3>Manage Services</h3>

                        <p>
                            Create and manage your AI services.
                        </p>

                    </a>

                </div>

            </section>

            <section class="recent-section">

                <div class="section-heading">

                    <h2>Recent Assignments</h2>

                    <p>Keep track of your assigned projects.</p>

                </div>

                <div class="empty-state">

                    <i class="fa-solid fa-briefcase"></i>

                    <h3>Assignment Overview</h3>

                    <p>
                        Your recent assignments will appear here
                        once project management is connected.
                    </p>

                    <a href="browse_projects.php"
                       style="
                           display: inline-block;
                           background: #6366f1;
                           color: white;
                           padding: 10px 20px;
                           border-radius: 8px;
                           text-decoration: none;
                           margin-top: 15px;
                       ">

                        Browse Projects

                    </a>

                </div>

            </section>

        </main>

        <footer class="dashboard-footer">

            <p>
                &copy; <?php echo date("Y"); ?> Innovexa.
                All rights reserved.
            </p>

        </footer>

    </div>

</div>

</body>

</html>