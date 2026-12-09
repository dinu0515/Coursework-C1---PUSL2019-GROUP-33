<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function fetchRows($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database operation failed.");
    }

    $rows = [];

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $rows[] = $row;
    }

    sqlsrv_free_stmt($stmt);

    if ($row === false) {
        throw new RuntimeException("Data retrieval failed.");
    }

    return $rows;
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$payments = [];
$error = "";

try {

    $account = fetchRows($conn, "
        SELECT f.FreelancerID
        FROM dbo.Freelancers f
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        WHERE f.UserID = ?
        AND u.AccountStatus = 'Active'
        AND u.UserRole = 'Freelancer'
    ", [$userId]);

    if (empty($account)) {
        throw new RuntimeException(
            "Freelancer account unavailable."
        );
    }

    $payments = fetchRows($conn, "
        SELECT
            py.PaymentID,
            py.AssignmentID,
            py.Amount,
            py.PaymentDate,
            py.PaymentMethod,
            py.PaymentStatus,
            p.ProjectID,
            p.ProjectTitle,
            cu.FullName AS ClientName
        FROM dbo.Payments py
        INNER JOIN dbo.Assignments a
            ON py.AssignmentID = a.AssignmentID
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
        WHERE f.UserID = ?
        AND fu.AccountStatus = 'Active'
        AND fu.UserRole = 'Freelancer'
        ORDER BY
            py.PaymentDate DESC,
            py.PaymentID DESC
    ", [$userId]);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve payment history.";
}

$totalPayments = count($payments);

$completedCount = 0;
$pendingCount = 0;
$failedCount = 0;
$refundedCount = 0;

$totalEarnings = 0;
$pendingAmount = 0;
$refundedAmount = 0;

foreach ($payments as $payment) {

    $amount = (float)$payment["Amount"];

    switch ($payment["PaymentStatus"]) {

        case "Completed":
            $completedCount++;
            $totalEarnings += $amount;
            break;

        case "Pending":
            $pendingCount++;
            $pendingAmount += $amount;
            break;

        case "Failed":
            $failedCount++;
            break;

        case "Refunded":
            $refundedCount++;
            $refundedAmount += $amount;
            break;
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

<title>Payment History | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.payment-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.payment-panel h2 {
    color: white;
    margin-bottom: 12px;
}

.panel-description {
    color: #94a3b8;
    line-height: 1.7;
    margin-bottom: 22px;
}

.clickable-stat {
    cursor: pointer;
    transition: all 0.2s ease;
}

.clickable-stat:hover {
    transform: translateY(-4px);
    border-color: #818cf8;
    background: #1e293b;
}

.clickable-stat.selected {
    border-color: #818cf8;
    background: #1e293b;
    box-shadow: inset 0 0 0 1px #818cf8;
}

.clickable-stat:focus-visible {
    outline: 2px solid #818cf8;
    outline-offset: 3px;
}

.earnings-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 230px), 1fr)
    );
    gap: 20px;
    margin-top: 25px;
}

.earnings-card {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
}

.earnings-card p {
    color: #94a3b8;
    margin-bottom: 12px;
}

.earnings-card h2 {
    font-size: 25px;
    overflow-wrap: anywhere;
}

.earnings-green {
    color: #34d399;
}

.earnings-orange {
    color: #fbbf24;
}

.earnings-blue {
    color: #60a5fa;
}

.earnings-card small {
    display: block;
    color: #94a3b8;
    margin-top: 12px;
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 20px;
}

.filter-bar input,
.filter-bar select {
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px;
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
    font-size: 14px;
    margin-bottom: 18px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.payment-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

.payment-table th {
    background: #1e293b;
    color: #cbd5e1;
    padding: 16px;
    text-align: left;
    font-size: 13px;
    white-space: nowrap;
}

.payment-table td {
    color: #e2e8f0;
    padding: 18px 16px;
    border-bottom: 1px solid #334155;
    font-size: 14px;
}

.payment-table tbody tr:hover {
    background: #1e293b;
}

.payment-id {
    color: #a5b4fc;
    font-weight: 600;
}

.project-name {
    color: white;
    font-weight: 600;
}

.project-reference {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-top: 6px;
}

.payment-amount {
    color: #e2e8f0;
    font-weight: 600;
    white-space: nowrap;
}

.status-badge {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.status-badge.completed {
    background: #064e3b;
    color: #6ee7b7;
}

.status-badge.pending {
    background: #78350f;
    color: #fcd34d;
}

.status-badge.failed {
    background: #7f1d1d;
    color: #fca5a5;
}

.status-badge.refunded {
    background: #1e3a8a;
    color: #bfdbfe;
}

.method-label {
    white-space: nowrap;
    color: #cbd5e1;
}

.info-notice {
    background: #172554;
    color: #bfdbfe;
    border: 1px solid #1e40af;
    border-radius: 10px;
    padding: 16px;
    margin-top: 25px;
    line-height: 1.7;
    font-size: 14px;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

</style>

</head>

<body class="workspace-page">

<div class="client-layout">

<aside class="client-sidebar">

    <div class="sidebar-logo">

        <img src="../assets/images/innovexa-logo.png"
             alt="Innovexa">

    </div>

    <div class="sidebar-menu">

        <p class="sidebar-label">WORKSPACE</p>

        <a href="dashboard.php" class="sidebar-link">
            <i class="fa-solid fa-table-columns"></i>
            Dashboard
        </a>

        <a href="browse_projects.php" class="sidebar-link">
            <i class="fa-solid fa-magnifying-glass"></i>
            Browse Projects
        </a>

        <a href="my_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-lines"></i>
            My Proposals
        </a>

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            My Projects
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Project Progress
        </a>

        <a href="my_skills.php" class="sidebar-link">
            <i class="fa-solid fa-code"></i>
            My Skills
        </a>

        <a href="my_services.php" class="sidebar-link">
            <i class="fa-solid fa-briefcase"></i>
            My Services
        </a>

        <a href="payment_history.php"
           class="sidebar-link active">

            <i class="fa-solid fa-wallet"></i>
            Payment History

        </a>

        <a href="reviews.php" class="sidebar-link">
            <i class="fa-solid fa-star"></i>
            Reviews &amp; Ratings
        </a>

        <a href="submit_complaint.php" class="sidebar-link">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Submit Complaint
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

        <small>Freelancer Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Payment History</h2>

        <p>Workspace / Earnings &amp; Payments</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Freelancer Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">
                FINANCIAL OVERVIEW
            </span>

            <h1>Track Your Earnings</h1>

            <p>
                Monitor your project payments,
                earnings and transaction history.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-wallet"></i>

        </div>

    </section>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?= e($error) ?>

        </div>

    <?php else: ?>

    <section class="stats-grid">

        <div class="stat-card clickable-stat selected"
             data-filter=""
             role="button"
             tabindex="0"
             aria-pressed="true">

            <div class="stat-icon purple">

                <i class="fa-solid fa-receipt"></i>

            </div>

            <p>Total Payments</p>

            <h2><?= $totalPayments ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Completed"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Completed Payments</p>

            <h2><?= $completedCount ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Pending"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon orange">

                <i class="fa-solid fa-clock"></i>

            </div>

            <p>Pending Payments</p>

            <h2><?= $pendingCount ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Failed"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon blue">

                <i class="fa-solid fa-circle-xmark"></i>

            </div>

            <p>Failed Payments</p>

            <h2><?= $failedCount ?></h2>

        </div>

    </section>

    <section class="earnings-grid">

        <div class="earnings-card">

            <p>

                <i class="fa-solid fa-coins"></i>

                Total Recorded Earnings

            </p>

            <h2 class="earnings-green">

                LKR <?= number_format($totalEarnings, 2) ?>

            </h2>

            <small>

                <?= $completedCount ?> completed transactions

            </small>

        </div>

        <div class="earnings-card">

            <p>

                <i class="fa-solid fa-hourglass-half"></i>

                Pending Amount

            </p>

            <h2 class="earnings-orange">

                LKR <?= number_format($pendingAmount, 2) ?>

            </h2>

            <small>

                <?= $pendingCount ?> pending transactions

            </small>

        </div>

        <div class="earnings-card">

            <p>

                <i class="fa-solid fa-rotate-left"></i>

                Refunded Amount

            </p>

            <h2 class="earnings-blue">

                LKR <?= number_format($refundedAmount, 2) ?>

            </h2>

            <small>

                <?= $refundedCount ?> refunded transactions

            </small>

        </div>

    </section>

    <div class="info-notice">

        <i class="fa-solid fa-circle-info"></i>

        This page displays payment records associated
        with your assigned projects. Payments are
        recorded for demonstration purposes.
        No real money is transferred through this page.

    </div>

    <section class="payment-panel" id="paymentPanel">

        <h2>

            <i class="fa-solid fa-clock-rotate-left"></i>

            Transaction History

        </h2>

        <p class="panel-description">

            Review payments recorded for your
            assigned projects.

        </p>

        <div class="filter-bar">

            <input type="text"
                   id="searchInput"
                   aria-label="Search payments"
                   placeholder="Search project, client or payment ID...">

            <select id="statusFilter"
                    aria-label="Filter payment status">

                <option value="">All Statuses</option>

                <option value="Completed">Completed</option>

                <option value="Pending">Pending</option>

                <option value="Failed">Failed</option>

                <option value="Refunded">Refunded</option>

            </select>

            <select id="methodFilter"
                    aria-label="Filter payment method">

                <option value="">All Payment Methods</option>

                <option value="Online Payment">

                    Online Payment

                </option>

                <option value="Card">Card</option>

                <option value="Bank Transfer">

                    Bank Transfer

                </option>

            </select>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalPayments ?> transactions

        </p>

        <div class="table-wrapper">

            <table class="payment-table">

                <thead>

                    <tr>

                        <th>Payment ID</th>

                        <th>Project</th>

                        <th>Client</th>

                        <th>Amount</th>

                        <th>Payment Method</th>

                        <th>Payment Date</th>

                        <th>Status</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($payments as $payment): ?>

                    <?php

                    $paymentDate =
                        $payment["PaymentDate"] instanceof DateTimeInterface

                        ? $payment["PaymentDate"]->format("d M Y, h:i A")

                        : (string)$payment["PaymentDate"];

                    $statusClass = strtolower(
                        $payment["PaymentStatus"]
                    );

                    ?>

                    <tr class="payment-row"

                        data-status="<?= e(
                            $payment["PaymentStatus"]
                        ) ?>"

                        data-method="<?= e(
                            $payment["PaymentMethod"]
                        ) ?>">

                        <td>

                            <span class="payment-id">

                                #<?= (int)$payment["PaymentID"] ?>

                            </span>

                        </td>

                        <td>

                            <span class="project-name">

                                <?= e($payment["ProjectTitle"]) ?>

                            </span>

                            <span class="project-reference">

                                Assignment #<?= (int)
                                    $payment["AssignmentID"]
                                ?>

                            </span>

                        </td>

                        <td>

                            <?= e($payment["ClientName"]) ?>

                        </td>

                        <td>

                            <span class="payment-amount">

                                LKR <?= number_format(
                                    (float)$payment["Amount"],
                                    2
                                ) ?>

                            </span>

                        </td>

                        <td>

                            <span class="method-label">

                                <?php if (
                                    $payment["PaymentMethod"] === "Card"
                                ): ?>

                                    <i class="fa-solid fa-credit-card"></i>

                                <?php elseif (
                                    $payment["PaymentMethod"] === "Bank Transfer"
                                ): ?>

                                    <i class="fa-solid fa-building-columns"></i>

                                <?php else: ?>

                                    <i class="fa-solid fa-globe"></i>

                                <?php endif; ?>

                                <?= e($payment["PaymentMethod"]) ?>

                            </span>

                        </td>

                        <td>

                            <?= e($paymentDate) ?>

                        </td>

                        <td>

                            <span class="status-badge <?= e($statusClass) ?>">

                                <?= e($payment["PaymentStatus"]) ?>

                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-wallet"></i>

            <h3>No Payment Records Found</h3>

            <p>

                Payment records will appear here when
                transactions are recorded for your projects.

            </p>

        </div>

    </section>

    <?php endif; ?>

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

const methodFilter =
    document.getElementById("methodFilter");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const paymentRows = Array.from(
    document.querySelectorAll(".payment-row")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

function filterPayments() {

    if (!searchInput || !statusFilter || !methodFilter) {
        return;
    }

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    const method = methodFilter.value;

    let visibleCount = 0;

    paymentRows.forEach(function(row) {

        const matchesSearch =
            row.textContent
                .toLowerCase()
                .includes(search);

        const matchesStatus =
            status === "" ||
            row.dataset.status === status;

        const matchesMethod =
            method === "" ||
            row.dataset.method === method;

        const visible =
            matchesSearch &&
            matchesStatus &&
            matchesMethod;

        row.style.display =
            visible ? "" : "none";

        if (visible) {
            visibleCount++;
        }

    });

    resultsCount.textContent =
        "Showing " + visibleCount +
        " of " + paymentRows.length +
        " transactions";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    statCards.forEach(function(card) {

        const selected =
            card.dataset.filter === status;

        card.classList.toggle(
            "selected",
            selected
        );

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function selectStat(filter) {

    searchInput.value = "";

    methodFilter.value = "";

    statusFilter.value = filter;

    filterPayments();

    document.getElementById("paymentPanel")
        .scrollIntoView({
            behavior: "smooth",
            block: "start"
        });

}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        selectStat(card.dataset.filter);

    });

    card.addEventListener("keydown", function(event) {

        if (event.key === "Enter" || event.key === " ") {

            event.preventDefault();

            selectStat(card.dataset.filter);

        }

    });

});

if (searchInput && statusFilter && methodFilter) {

    searchInput.addEventListener(
        "input",
        filterPayments
    );

    statusFilter.addEventListener(
        "change",
        filterPayments
    );

    methodFilter.addEventListener(
        "change",
        filterPayments
    );

    filterPayments();

}

</script>

</body>

</html>