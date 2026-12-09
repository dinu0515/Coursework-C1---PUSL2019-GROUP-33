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

    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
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

$reviews = [];
$error = "";

try {

    $account = fetchRows($conn, "
        SELECT f.FreelancerID
        FROM dbo.Freelancers f
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        WHERE f.UserID = ?
        AND u.UserRole = 'Freelancer'
        AND u.AccountStatus = 'Active'
    ", [$userId]);

    if (empty($account)) {
        throw new RuntimeException(
            "Freelancer account unavailable."
        );
    }

    $reviews = fetchRows($conn, "
        SELECT
            r.ReviewID,
            r.AssignmentID,
            r.Rating,
            r.ReviewComment,
            r.ReviewDate,
            p.ProjectID,
            p.ProjectTitle,
            u.FullName AS ClientName,
            c.OrganizationName
        FROM dbo.Reviews r
        INNER JOIN dbo.Assignments a
            ON r.AssignmentID = a.AssignmentID
        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID
        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID
        INNER JOIN dbo.Users u
            ON c.UserID = u.UserID
        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID
        INNER JOIN dbo.Users fu
            ON f.UserID = fu.UserID
        WHERE f.UserID = ?
        AND fu.UserRole = 'Freelancer'
        AND fu.AccountStatus = 'Active'
        ORDER BY
            r.ReviewDate DESC,
            r.ReviewID DESC
    ", [$userId]);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve reviews.";
}

$totalReviews = count($reviews);

$totalRating = 0;
$fiveStarReviews = 0;
$positiveReviews = 0;

$distribution = [
    5 => 0,
    4 => 0,
    3 => 0,
    2 => 0,
    1 => 0
];

foreach ($reviews as $review) {

    $rating = (int)$review["Rating"];

    $totalRating += $rating;

    if (isset($distribution[$rating])) {
        $distribution[$rating]++;
    }

    if ($rating === 5) {
        $fiveStarReviews++;
    }

    if ($rating >= 4) {
        $positiveReviews++;
    }
}

$averageRating = $totalReviews > 0
    ? $totalRating / $totalReviews
    : 0;

$positivePercentage = $totalReviews > 0
    ? ($positiveReviews / $totalReviews) * 100
    : 0;

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Reviews & Ratings | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.review-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.review-panel h2 {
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

.rating-overview {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 35px;
    align-items: center;
}

.average-box {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 30px;
    text-align: center;
}

.average-box h1 {
    font-size: 55px;
    color: #fbbf24;
    margin-bottom: 10px;
}

.average-box p {
    color: #94a3b8;
    margin-top: 12px;
}

.stars {
    color: #fbbf24;
    font-size: 19px;
    letter-spacing: 3px;
}

.star-empty {
    color: #475569;
}

.distribution-row {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 18px;
    cursor: pointer;
}

.distribution-row:hover .rating-label {
    color: white;
}

.distribution-row:focus-visible {
    outline: 2px solid #818cf8;
    border-radius: 5px;
}

.rating-label {
    color: #cbd5e1;
    min-width: 50px;
    font-size: 14px;
}

.rating-label i {
    color: #fbbf24;
}

.progress-track {
    flex: 1;
    height: 12px;
    background: #334155;
    border-radius: 20px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(
        90deg,
        #f59e0b,
        #fbbf24
    );
    border-radius: 20px;
}

.rating-count {
    color: #cbd5e1;
    min-width: 30px;
    text-align: right;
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
    margin-bottom: 20px;
}

.reviews-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 340px), 1fr)
    );
    gap: 20px;
}

.review-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    transition: 0.2s;
}

.review-card:hover {
    border-color: #818cf8;
    transform: translateY(-3px);
}

.review-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.client-avatar {
    width: 50px;
    height: 50px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #312e81;
    color: #c7d2fe;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.review-header h3 {
    color: white;
    margin-bottom: 5px;
}

.review-header p {
    color: #94a3b8;
    font-size: 13px;
}

.review-rating {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
}

.rating-number {
    color: #fbbf24;
    font-weight: 600;
}

.project-box {
    background: #111827;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 18px;
}

.project-box span {
    color: #94a3b8;
    font-size: 12px;
}

.project-box h4 {
    color: #c7d2fe;
    margin-top: 8px;
    line-height: 1.5;
}

.review-comment {
    color: #cbd5e1;
    font-size: 14px;
    line-height: 1.8;
    margin-bottom: 20px;
    overflow-wrap: anywhere;
}

.review-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 10px;
    border-top: 1px solid #334155;
    padding-top: 15px;
    color: #94a3b8;
    font-size: 12px;
}

.verified-label {
    color: #34d399;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.info-notice {
    background: #172554;
    color: #bfdbfe;
    border: 1px solid #1e40af;
    border-radius: 10px;
    padding: 16px;
    margin-top: 25px;
    font-size: 14px;
    line-height: 1.7;
}

@media (max-width: 768px) {

    .rating-overview {
        grid-template-columns: 1fr;
    }

    .review-panel {
        padding: 18px;
    }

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

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-wallet"></i>
            Payment History
        </a>

        <a href="reviews.php" class="sidebar-link active">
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

        <h2>Reviews &amp; Ratings</h2>

        <p>Workspace / Professional Reputation</p>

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
                PROFESSIONAL REPUTATION
            </span>

            <h1>Your Reviews &amp; Ratings</h1>

            <p>
                Track client satisfaction, professional
                feedback and service quality.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-star"></i>

        </div>

    </section>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?= e($error) ?>

        </div>

    <?php else: ?>

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-star"></i>

            </div>

            <p>Average Rating</p>

            <h2>

                <?= $totalReviews > 0
                    ? number_format($averageRating, 1) . " / 5"
                    : "N/A" ?>

            </h2>

        </div>

        <div class="stat-card clickable-stat selected"
             data-filter=""
             role="button"
             tabindex="0"
             aria-pressed="true">

            <div class="stat-icon purple">

                <i class="fa-solid fa-comments"></i>

            </div>

            <p>Total Reviews</p>

            <h2><?= $totalReviews ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="5"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon blue">

                <i class="fa-solid fa-award"></i>

            </div>

            <p>5-Star Reviews</p>

            <h2><?= $fiveStarReviews ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="positive"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon green">

                <i class="fa-solid fa-thumbs-up"></i>

            </div>

            <p>Positive Reviews</p>

            <h2>

                <?= $totalReviews > 0
                    ? number_format($positivePercentage, 1) . "%"
                    : "N/A" ?>

            </h2>

        </div>

    </section>

    <section class="review-panel">

        <h2>

            <i class="fa-solid fa-chart-bar"></i>

            Rating Distribution

        </h2>

        <p class="panel-description">

            Understand how clients have rated
            your professional services.

        </p>

        <div class="rating-overview">

            <div class="average-box">

                <h1>

                    <?= $totalReviews > 0
                        ? number_format($averageRating, 1)
                        : "N/A" ?>

                </h1>

                <div class="stars">

                    <?php for ($i = 1; $i <= 5; $i++): ?>

                        <?php if (
                            $averageRating >= $i
                        ): ?>

                            <i class="fa-solid fa-star"></i>

                        <?php elseif (
                            $averageRating >= ($i - 0.5)
                        ): ?>

                            <i class="fa-solid fa-star-half-stroke"></i>

                        <?php else: ?>

                            <i class="fa-regular fa-star star-empty"></i>

                        <?php endif; ?>

                    <?php endfor; ?>

                </div>

                <p>

                    Based on <?= $totalReviews ?> reviews

                </p>

            </div>

            <div class="rating-distribution">

                <?php foreach (
                    $distribution as $rating => $count
                ): ?>

                    <?php

                    $percentage = $totalReviews > 0

                        ? ($count / $totalReviews) * 100

                        : 0;

                    ?>

                    <div class="distribution-row"
                         role="button"
                         tabindex="0"
                         aria-label="Filter <?= $rating ?> star reviews"
                         data-rating="<?= $rating ?>">

                        <span class="rating-label">

                            <?= $rating ?>

                            <i class="fa-solid fa-star"></i>

                        </span>

                        <div class="progress-track">

                            <div class="progress-fill"
                                 style="width: <?= $percentage ?>%;">

                            </div>

                        </div>

                        <span class="rating-count">

                            <?= $count ?>

                        </span>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <section class="review-panel" id="reviewsPanel">

        <h2>

            <i class="fa-solid fa-comment-dots"></i>

            Client Feedback

        </h2>

        <p class="panel-description">

            Read reviews submitted by clients
            associated with your assigned projects.

        </p>

        <div class="filter-bar">

            <input type="text"
                   id="searchInput"
                   aria-label="Search reviews"
                   placeholder="Search project, client or feedback...">

            <select id="ratingFilter"
                    aria-label="Filter reviews by rating">

                <option value="">All Ratings</option>

                <option value="5">5 Stars</option>

                <option value="4">4 Stars</option>

                <option value="3">3 Stars</option>

                <option value="2">2 Stars</option>

                <option value="1">1 Star</option>

                <option value="positive">

                    Positive Reviews (4-5 Stars)

                </option>

            </select>

            <select id="sortFilter"
                    aria-label="Sort reviews">

                <option value="latest">Latest Reviews</option>

                <option value="highest">Highest Rating</option>

                <option value="lowest">Lowest Rating</option>

            </select>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalReviews ?> reviews

        </p>

        <div class="reviews-grid" id="reviewsGrid">

            <?php foreach ($reviews as $review): ?>

                <?php

                $rating = (int)$review["Rating"];

                $reviewDate =
                    $review["ReviewDate"] instanceof DateTimeInterface

                    ? $review["ReviewDate"]->format("d M Y")

                    : (string)$review["ReviewDate"];

                ?>

                <article class="review-card"
                         data-rating="<?= $rating ?>">

                    <div class="review-header">

                        <div class="client-avatar">

                            <i class="fa-solid fa-user"></i>

                        </div>

                        <div>

                            <h3>

                                <?= e($review["ClientName"]) ?>

                            </h3>

                            <p>

                                <?= e(
                                    $review["OrganizationName"]
                                    ?: "Client"
                                ) ?>

                            </p>

                        </div>

                    </div>

                    <div class="review-rating">

                        <div class="stars">

                            <?php for (
                                $i = 1;
                                $i <= 5;
                                $i++
                            ): ?>

                                <?php if ($i <= $rating): ?>

                                    <i class="fa-solid fa-star"></i>

                                <?php else: ?>

                                    <i class="fa-regular fa-star star-empty"></i>

                                <?php endif; ?>

                            <?php endfor; ?>

                        </div>

                        <span class="rating-number">

                            <?= $rating ?>.0

                        </span>

                    </div>

                    <div class="project-box">

                        <span>

                            <i class="fa-solid fa-folder-open"></i>

                            Project

                        </span>

                        <h4>

                            <?= e($review["ProjectTitle"]) ?>

                        </h4>

                    </div>

                    <p class="review-comment">

                        <?= nl2br(e(
                            $review["ReviewComment"]
                            ?: "No written feedback provided."
                        )) ?>

                    </p>

                    <div class="review-footer">

                        <span>

                            <i class="fa-regular fa-calendar"></i>

                            <?= e($reviewDate) ?>

                        </span>

                        <span class="verified-label">

                            <i class="fa-solid fa-circle-check"></i>

                            Project-linked Review

                        </span>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-star"></i>

            <h3>No Reviews Found</h3>

            <p>

                Client feedback will appear here
                when reviews are submitted for your projects.

            </p>

        </div>

    </section>

    <div class="info-notice">

        <i class="fa-solid fa-circle-info"></i>

        Reviews are submitted by clients for assigned
        projects. Freelancers can view their feedback
        but cannot modify or delete client reviews.

    </div>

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

const ratingFilter =
    document.getElementById("ratingFilter");

const sortFilter =
    document.getElementById("sortFilter");

const reviewsGrid =
    document.getElementById("reviewsGrid");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const reviewCards = Array.from(
    document.querySelectorAll(".review-card")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

const distributionRows = Array.from(
    document.querySelectorAll(".distribution-row")
);

function filterReviews() {

    if (!searchInput || !ratingFilter || !sortFilter) {
        return;
    }

    const search =
        searchInput.value.toLowerCase().trim();

    const rating = ratingFilter.value;

    const sort = sortFilter.value;

    let visibleCount = 0;

    const sortedCards = [...reviewCards];

    sortedCards.sort(function(a, b) {

        if (sort === "highest") {

            return Number(b.dataset.rating)
                - Number(a.dataset.rating);

        }

        if (sort === "lowest") {

            return Number(a.dataset.rating)
                - Number(b.dataset.rating);

        }

        return reviewCards.indexOf(a)
            - reviewCards.indexOf(b);

    });

    sortedCards.forEach(function(card) {

        const matchesSearch =
            card.textContent
                .toLowerCase()
                .includes(search);

        const matchesRating =
            rating === "" ||
            card.dataset.rating === rating ||
            (
                rating === "positive" &&
                Number(card.dataset.rating) >= 4
            );

        const visible =
            matchesSearch && matchesRating;

        card.style.display =
            visible ? "" : "none";

        reviewsGrid.appendChild(card);

        if (visible) {
            visibleCount++;
        }

    });

    resultsCount.textContent =
        "Showing " + visibleCount +
        " of " + reviewCards.length +
        " reviews";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    statCards.forEach(function(card) {

        const selected =
            card.dataset.filter === rating;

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

function selectRating(rating) {

    searchInput.value = "";

    ratingFilter.value = rating;

    filterReviews();

    document.getElementById("reviewsPanel")
        .scrollIntoView({
            behavior: "smooth",
            block: "start"
        });

}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        selectRating(card.dataset.filter);

    });

    card.addEventListener("keydown", function(event) {

        if (
            event.key === "Enter" ||
            event.key === " "
        ) {

            event.preventDefault();

            selectRating(card.dataset.filter);

        }

    });

});

distributionRows.forEach(function(row) {

    row.addEventListener("click", function() {

        selectRating(row.dataset.rating);

    });

    row.addEventListener("keydown", function(event) {

        if (
            event.key === "Enter" ||
            event.key === " "
        ) {

            event.preventDefault();

            selectRating(row.dataset.rating);

        }

    });

});

if (searchInput && ratingFilter && sortFilter) {

    searchInput.addEventListener(
        "input",
        filterReviews
    );

    ratingFilter.addEventListener(
        "change",
        filterReviews
    );

    sortFilter.addEventListener(
        "change",
        filterReviews
    );

    filterReviews();

}

</script>

</body>

</html>