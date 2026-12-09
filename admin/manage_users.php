<?php

require_once __DIR__ . "/../includes/auth_check.php";

requireRole("Admin");

require_once __DIR__ . "/../config/database.php";

function escape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

$statusMessage = $_SESSION["status_message"] ?? "";
$messageType = $_SESSION["status_message_type"] ?? "";

unset($_SESSION["status_message"]);
unset($_SESSION["status_message_type"]);

$fullName = $_SESSION["full_name"] ?? "Administrator";

$search = trim($_GET["search"] ?? "");
$role = $_GET["role"] ?? "";
$status = $_GET["status"] ?? "";

$allowedRoles = [
    "Admin",
    "Manager",
    "Client",
    "Freelancer"
];

$allowedStatuses = [
    "Active",
    "Inactive",
    "Suspended"
];

$sql = "
    SELECT
        UserID,
        FullName,
        Email,
        UserRole,
        AccountStatus
    FROM dbo.Users
    WHERE 1 = 1
";

$params = [];

if ($search !== "") {
    $sql .= " AND (FullName LIKE ? OR Email LIKE ?)";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

if (in_array($role, $allowedRoles, true)) {
    $sql .= " AND UserRole = ?";
    $params[] = $role;
}

if (in_array($status, $allowedStatuses, true)) {
    $sql .= " AND AccountStatus = ?";
    $params[] = $status;
}

$sql .= " ORDER BY UserID DESC";

$stmt = sqlsrv_query($conn, $sql, $params);

$users = [];
$error = "";

if ($stmt === false) {

    error_log(print_r(sqlsrv_errors(), true));

    $error = "Unable to retrieve users.";

} else {

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $users[] = $row;
    }

    sqlsrv_free_stmt($stmt);
}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Users | Innovexa</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/workspace.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>

        .users-panel {
            background: #151d2d;
            border: 1px solid #293244;
            border-radius: 14px;
            padding: 24px;
            margin-top: 24px;
        }

        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin: 22px 0;
        }

        .filter-form input,
        .filter-form select,
        .status-select {
            background: #0f172a;
            color: #ffffff;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 12px;
        }

        .filter-form input {
            flex: 1;
            min-width: 220px;
        }

        .filter-button,
        .update-button {
            background: #6366f1;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 12px 20px;
            cursor: pointer;
        }

        .filter-button:hover,
        .update-button:hover {
            background: #4f46e5;
        }

        .reset-button {
            color: #cbd5e1;
            background: #263247;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .users-table {
            width: 100%;
            border-collapse: collapse;
            color: #e2e8f0;
            text-align: left;
        }

        .users-table th {
            background: #202a3d;
            color: #94a3b8;
            padding: 16px;
            font-size: 13px;
        }

        .users-table td {
            padding: 16px;
            border-bottom: 1px solid #293244;
            font-size: 14px;
        }

        .users-table tr:hover {
            background: #1c2638;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-active {
            background: #064e3b;
            color: #6ee7b7;
        }

        .status-inactive {
            background: #374151;
            color: #d1d5db;
        }

        .status-suspended {
            background: #7f1d1d;
            color: #fca5a5;
        }

        .role-badge {
            background: #312e81;
            color: #c7d2fe;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
        }

        .result-count {
            color: #94a3b8;
            margin-bottom: 16px;
        }

        .error-message {
            color: #f87171;
            padding: 15px 0;
        }

        .status-form {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-select {
            padding: 8px;
            font-size: 12px;
        }

        .update-button {
            padding: 9px 12px;
            font-size: 12px;
        }

        .protected-label {
            color: #94a3b8;
            font-size: 12px;
        }

        .message-box {
            padding: 16px;
            border-radius: 8px;
            margin: 20px 0;
        }

        .message-success {
            background: #064e3b;
            color: #a7f3d0;
            border: 1px solid #059669;
        }

        .message-error {
            background: #7f1d1d;
            color: #fecaca;
            border: 1px solid #dc2626;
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

            <a href="manage_users.php"
               class="sidebar-link active">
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

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Complaints
            </a>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-chart-line"></i>
                Reports
            </a>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-clock-rotate-left"></i>
                Activity Logs
            </a>

            <p class="sidebar-label">ACCOUNT</p>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-user"></i>
                My Profile
            </a>

            <a href="#" class="sidebar-link">
                <i class="fa-solid fa-gear"></i>
                Settings
            </a>

            <a href="../auth/logout.php"
               class="sidebar-link logout-link"
               style="color: #f87171;">

                <i class="fa-solid fa-right-from-bracket"></i>
                Sign Out

            </a>

        </div>

        <div class="sidebar-footer">

            <p>INNOVEXA PLATFORM</p>

            <small>Administrator Workspace</small>

        </div>

    </aside>

    <div class="client-main">

        <header class="dashboard-topbar">

            <div>

                <h2>Manage Users</h2>

                <p>Workspace / User Management</p>

            </div>

            <div class="dashboard-user">

                <div class="user-avatar">

                    <i class="fa-solid fa-user-shield"></i>

                </div>

                <div>

                    <strong>
                        <?php echo escape($fullName); ?>
                    </strong>

                    <p>Administrator Account</p>

                </div>

            </div>

        </header>

        <main class="dashboard-content">

            <section class="welcome-banner">

                <div>

                    <span class="welcome-label">
                        USER MANAGEMENT
                    </span>

                    <h1>Manage Platform Users</h1>

                    <p>
                        View, search and manage registered
                        Innovexa accounts.
                    </p>

                </div>

                <div class="welcome-icon">

                    <i class="fa-solid fa-users-gear"></i>

                </div>

            </section>

            <section class="users-panel">

                <h2>Registered Users</h2>

                <?php if ($statusMessage !== ""): ?>

                    <div role="status"
                         class="message-box <?php
                         echo $messageType === "success"
                             ? "message-success"
                             : "message-error";
                         ?>">

                        <?php echo escape($statusMessage); ?>

                    </div>

                <?php endif; ?>

                <form method="GET"
                      action="manage_users.php"
                      class="filter-form">

                    <input type="text"
                           name="search"
                           placeholder="Search name or email..."
                           value="<?php echo escape($search); ?>">

                    <select name="role">

                        <option value="">All Roles</option>

                        <?php foreach ($allowedRoles as $item): ?>

                            <option
                                value="<?php echo escape($item); ?>"
                                <?php echo $role === $item
                                    ? "selected" : ""; ?>>

                                <?php echo escape($item); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <select name="status">

                        <option value="">All Statuses</option>

                        <?php foreach ($allowedStatuses as $item): ?>

                            <option
                                value="<?php echo escape($item); ?>"
                                <?php echo $status === $item
                                    ? "selected" : ""; ?>>

                                <?php echo escape($item); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button type="submit"
                            class="filter-button">

                        <i class="fa-solid fa-magnifying-glass"></i>
                        Search

                    </button>

                    <a href="manage_users.php"
                       class="reset-button">

                        Reset

                    </a>

                </form>

                <?php if ($error !== ""): ?>

                    <p class="error-message">
                        <?php echo escape($error); ?>
                    </p>

                <?php endif; ?>

                <p class="result-count">

                    Showing <?php echo count($users); ?> users

                </p>

                <div class="table-wrapper">

                    <table class="users-table">

                        <thead>

                            <tr>
                                <th>User ID</th>
                                <th>Full Name</th>
                                <th>Email Address</th>
                                <th>Role</th>
                                <th>Account Status</th>
                                <th>Actions</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (empty($users)): ?>

                            <tr>

                                <td colspan="6"
                                    style="text-align: center;">

                                    No users found.

                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($users as $user): ?>

                                <tr>

                                    <td>
                                        <?php echo escape($user["UserID"]); ?>
                                    </td>

                                    <td>
                                        <?php echo escape($user["FullName"]); ?>
                                    </td>

                                    <td>
                                        <?php echo escape($user["Email"]); ?>
                                    </td>

                                    <td>

                                        <span class="role-badge">

                                            <?php echo escape($user["UserRole"]); ?>

                                        </span>

                                    </td>

                                    <td>

                                        <span class="status-badge status-<?php
                                            echo escape(strtolower(
                                                $user["AccountStatus"]
                                            ));
                                        ?>">

                                            <?php echo escape(
                                                $user["AccountStatus"]
                                            ); ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?php if (
                                            $user["UserRole"] === "Admin" ||
                                            (int)$user["UserID"] ===
                                            (int)$_SESSION["user_id"]
                                        ): ?>

                                            <span class="protected-label">

                                                <i class="fa-solid fa-lock"></i>
                                                Protected

                                            </span>

                                        <?php else: ?>

                                            <form method="POST"
                                                  action="update_user_status.php"
                                                  class="status-form"
                                                  onsubmit="return confirm('Are you sure you want to update this account status?');">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?php echo escape($csrfToken); ?>">

                                                <input type="hidden"
                                                       name="user_id"
                                                       value="<?php echo escape($user["UserID"]); ?>">

                                                <select name="account_status"
                                                        class="status-select"
                                                        aria-label="Account status"
                                                        required>

                                                    <?php foreach ($allowedStatuses as $item): ?>

                                                        <option
                                                            value="<?php echo escape($item); ?>"
                                                            <?php echo $user["AccountStatus"] === $item
                                                                ? "selected" : ""; ?>>

                                                            <?php echo escape($item); ?>

                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                                <button type="submit"
                                                        class="update-button">

                                                    Update

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>

                    </table>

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