<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$fullName = $_SESSION["full_name"] ?? "Client";
$userId = (int)$_SESSION["user_id"];

if (empty($_SESSION["project_csrf"])) {
    $_SESSION["project_csrf"] = bin2hex(random_bytes(32));
}

$success = $_SESSION["project_success"] ?? "";
unset($_SESSION["project_success"]);

$error = "";
$clientId = null;

$sql = "SELECT ClientID FROM dbo.Clients WHERE UserID = ?";
$stmt = sqlsrv_query($conn, $sql, [$userId]);

if ($stmt !== false) {
    $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

    if ($row) {
        $clientId = (int)$row["ClientID"];
    }

    sqlsrv_free_stmt($stmt);
} else {
    error_log(print_r(sqlsrv_errors(), true));
}

$title = "";
$description = "";
$budget = "";
$deadline = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $budget = trim($_POST["budget"] ?? "");
    $deadline = trim($_POST["deadline"] ?? "");
    $token = $_POST["csrf_token"] ?? "";

    $date = DateTime::createFromFormat("!Y-m-d", $deadline);

    if (!is_string($token) ||
        !hash_equals($_SESSION["project_csrf"], $token)) {

        $error = "Invalid security token.";

    } elseif (!$clientId) {

        $error = "Client profile not found.";

    } elseif (
        $title === "" ||
        strlen($title) > 150 ||
        $description === "" ||
        !is_numeric($budget) ||
        $budget <= 0 ||
        $budget > 99999999.99 ||
        !$date ||
        $date->format("Y-m-d") !== $deadline ||
        $deadline < date("Y-m-d")
    ) {

        $error = "Please enter valid project details.";

    } else {

        $sql = "
            INSERT INTO dbo.Projects
            (
                ClientID,
                ProjectTitle,
                ProjectDescription,
                Budget,
                ProjectStatus,
                Deadline
            )
            VALUES (?, ?, ?, ?, 'Open', ?)
        ";

        $params = [
            $clientId,
            $title,
            $description,
            $budget,
            $deadline
        ];

        $stmt = sqlsrv_query($conn, $sql, $params);

        if ($stmt !== false) {

            sqlsrv_free_stmt($stmt);

            $_SESSION["project_success"] =
                "Project published successfully!";

            sqlsrv_close($conn);

            header("Location: create_project.php");
            exit;

        } else {

            error_log(print_r(sqlsrv_errors(), true));

            $error = "Unable to create project.";
        }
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

    <title>Create Project | Innovexa</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <link rel="stylesheet" href="../assets/css/workspace.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>

        .project-panel {
            background: #151d2d;
            border: 1px solid #293244;
            border-radius: 16px;
            padding: 30px;
            margin-top: 25px;
        }

        .project-panel h2 {
            color: #ffffff;
            margin-bottom: 10px;
        }

        .panel-description {
            color: #94a3b8;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            color: #e2e8f0;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 14px;
            background: #0f172a;
            color: #ffffff;
            border: 1px solid #334155;
            border-radius: 9px;
            box-sizing: border-box;
            font: inherit;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #818cf8;
        }

        .form-group textarea {
            min-height: 150px;
            resize: vertical;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-actions {
            display: flex;
            gap: 15px;
            margin-top: 25px;
        }

        .publish-button {
            background: linear-gradient(
                135deg, #6366f1, #7c3aed
            );
            color: white;
            padding: 14px 24px;
            border: none;
            border-radius: 9px;
            cursor: pointer;
            font-weight: 600;
        }

        .cancel-button {
            background: #263247;
            color: #e2e8f0;
            padding: 14px 24px;
            border-radius: 9px;
            text-decoration: none;
        }

        .message-success {
            background: #064e3b;
            color: #a7f3d0;
            border: 1px solid #059669;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .message-error {
            background: #7f1d1d;
            color: #fecaca;
            border: 1px solid #dc2626;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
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

            <a href="create_project.php"
               class="sidebar-link active">

                <i class="fa-solid fa-circle-plus"></i>
                Create Project

            </a>

            <a href="my_projects.php" class="sidebar-link">
                <i class="fa-solid fa-folder-open"></i>
                My Projects
            </a>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-file-lines"></i>
                Manage Proposals
            </a>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-chart-line"></i>
                Project Progress
            </a>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-wallet"></i>
                Payments
            </a>

            <p class="sidebar-label">ACCOUNT</p>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-user"></i>
                My Profile
            </a>

            <a href="../auth/logout.php"
               class="sidebar-link"
               style="color: #f87171;">

                <i class="fa-solid fa-right-from-bracket"></i>
                Sign Out

            </a>

        </div>

        <div class="sidebar-footer">

            <p>INNOVEXA PLATFORM</p>
            <small>Client Workspace</small>

        </div>

    </aside>

    <div class="client-main">

        <header class="dashboard-topbar">

            <div>

                <h2>Create Project</h2>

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

                    <span class="welcome-label">
                        PROJECT MANAGEMENT
                    </span>

                    <h1>Publish a New Project</h1>

                    <p>
                        Connect with talented AI professionals
                        and bring your ideas to life.
                    </p>

                </div>

                <div class="welcome-icon">
                    <i class="fa-solid fa-rocket"></i>
                </div>

            </section>

            <section class="project-panel">

                <h2>Project Information</h2>

                <p class="panel-description">
                    Enter the details of your new AI project.
                </p>

                <?php if ($success !== ""): ?>

                    <div class="message-success">
                        <?php echo e($success); ?>
                    </div>

                <?php endif; ?>

                <?php if ($error !== ""): ?>

                    <div class="message-error">
                        <?php echo e($error); ?>
                    </div>

                <?php endif; ?>

                <form method="POST"
                      action="create_project.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?php
                           echo e($_SESSION["project_csrf"]);
                           ?>">

                    <div class="form-group">

                        <label for="title">Project Title</label>

                        <input type="text"
                               id="title"
                               name="title"
                               maxlength="150"
                               value="<?php echo e($title); ?>"
                               placeholder="e.g. AI Chatbot Development"
                               required>

                    </div>

                    <div class="form-group">

                        <label for="description">
                            Project Description
                        </label>

                        <textarea id="description"
                                  name="description"
                                  placeholder="Describe your project requirements..."
                                  required><?php echo e($description); ?></textarea>

                    </div>

                    <div class="form-grid">

                        <div class="form-group">

                            <label for="budget">
                                Project Budget (LKR)
                            </label>

                            <input type="number"
                                   id="budget"
                                   name="budget"
                                   min="0.01"
                                   max="99999999.99"
                                   step="0.01"
                                   value="<?php echo e($budget); ?>"
                                   placeholder="50000"
                                   required>

                        </div>

                        <div class="form-group">

                            <label for="deadline">
                                Project Deadline
                            </label>

                            <input type="date"
                                   id="deadline"
                                   name="deadline"
                                   min="<?php echo date('Y-m-d'); ?>"
                                   value="<?php echo e($deadline); ?>"
                                   required>

                        </div>

                    </div>

                    <div class="form-actions">

                        <button type="submit"
                                class="publish-button">

                            <i class="fa-solid fa-paper-plane"></i>
                            Publish Project

                        </button>

                        <a href="dashboard.php"
                           class="cancel-button">

                            Cancel

                        </a>

                    </div>

                </form>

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