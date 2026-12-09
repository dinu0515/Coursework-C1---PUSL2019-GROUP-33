<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function runQuery($conn, $sql, $params = []) {
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database operation failed.");
    }

    return $stmt;
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$freelancers = [];
$skills = [];
$error = "";

try {

    $stmt = runQuery($conn, "
        SELECT
            f.FreelancerID,
            u.FullName,
            f.ProfessionalTitle,
            f.Biography,
            f.ExperienceYears,
            f.HourlyRate,
            f.AvailabilityStatus,
            f.Country,
            ISNULL(rv.TotalReviews, 0) AS TotalReviews,
            ISNULL(rv.AverageRating, 0) AS AverageRating
        FROM dbo.Freelancers f
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        OUTER APPLY
        (
            SELECT
                COUNT(r.ReviewID) AS TotalReviews,
                AVG(CAST(r.Rating AS DECIMAL(10,2)))
                    AS AverageRating
            FROM dbo.Reviews r
            INNER JOIN dbo.Assignments a
                ON r.AssignmentID = a.AssignmentID
            WHERE a.FreelancerID = f.FreelancerID
        ) rv
        WHERE u.AccountStatus = 'Active'
        AND u.UserRole = 'Freelancer'
        ORDER BY
            CASE f.AvailabilityStatus
                WHEN 'Available' THEN 1
                WHEN 'Busy' THEN 2
                ELSE 3
            END,
            rv.AverageRating DESC,
            f.FreelancerID DESC
    ");

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $row["Skills"] = [];

        $freelancers[(int)$row["FreelancerID"]] = $row;
    }

    if ($row === false) {
        sqlsrv_free_stmt($stmt);
        throw new RuntimeException("Freelancer retrieval failed.");
    }

    sqlsrv_free_stmt($stmt);

    $stmt = runQuery($conn, "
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

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {

        $freelancerId = (int)$row["FreelancerID"];

        if (isset($freelancers[$freelancerId])) {
            $freelancers[$freelancerId]["Skills"][] = $row;
        }
    }

    if ($row === false) {
        sqlsrv_free_stmt($stmt);
        throw new RuntimeException("Skill retrieval failed.");
    }

    sqlsrv_free_stmt($stmt);

    $stmt = runQuery($conn, "
        SELECT SkillID, SkillName
        FROM dbo.AI_Skills
        ORDER BY SkillName
    ");

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $skills[] = $row;
    }

    if ($row === false) {
        sqlsrv_free_stmt($stmt);
        throw new RuntimeException("Skill list retrieval failed.");
    }

    sqlsrv_free_stmt($stmt);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve freelancer information.";
}

$totalFreelancers = count($freelancers);
$available = 0;
$busy = 0;
$unavailable = 0;

foreach ($freelancers as $freelancer) {

    switch ($freelancer["AvailabilityStatus"]) {

        case "Available":
            $available++;
            break;

        case "Busy":
            $busy++;
            break;

        case "Unavailable":
            $unavailable++;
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

<title>Browse Freelancers | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.browse-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.browse-panel h2 {
    color: white;
    margin-bottom: 20px;
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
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

.freelancer-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 340px), 1fr)
    );
    gap: 22px;
}

.freelancer-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 24px;
    transition: 0.2s;
}

.freelancer-card:hover {
    border-color: #6366f1;
    transform: translateY(-3px);
}

.freelancer-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 18px;
}

.freelancer-avatar {
    width: 60px;
    height: 60px;
    flex-shrink: 0;
    background: #312e81;
    color: #c7d2fe;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
}

.freelancer-name {
    color: white;
    font-size: 19px;
    margin-bottom: 5px;
}

.professional-title {
    color: #a5b4fc;
    font-size: 14px;
}

.freelancer-card p {
    color: #94a3b8;
    line-height: 1.7;
}

.availability-badge {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    margin: 10px 0;
}

.available {
    background: #064e3b;
    color: #6ee7b7;
}

.busy {
    background: #78350f;
    color: #fcd34d;
}

.unavailable {
    background: #7f1d1d;
    color: #fca5a5;
}

.freelancer-rating {
    color: #fbbf24;
    margin: 15px 0;
    font-size: 14px;
}

.freelancer-rating span {
    color: #94a3b8;
}

.skills-section {
    margin: 20px 0;
}

.skills-section h4 {
    color: #e2e8f0;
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
    padding: 7px 12px;
    border-radius: 7px;
    font-size: 12px;
}

.freelancer-details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    border-top: 1px solid #334155;
    padding-top: 20px;
    margin-top: 20px;
}

.detail-box {
    background: #111827;
    padding: 14px;
    border-radius: 8px;
}

.detail-box span {
    color: #94a3b8;
    font-size: 12px;
}

.detail-box h4 {
    color: white;
    margin-top: 8px;
}

.profile-button {
    width: 100%;
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 13px;
    font-weight: 600;
    cursor: pointer;
    margin-top: 20px;
}

.profile-button:hover {
    background: #4f46e5;
}

.profile-details {
    display: none;
    margin-top: 18px;
    border-top: 1px solid #334155;
    padding-top: 18px;
}

.profile-details h4 {
    color: white;
    margin-bottom: 10px;
}

.skill-detail {
    background: #111827;
    padding: 12px;
    border-radius: 8px;
    margin-top: 10px;
}

.skill-detail strong {
    color: #c7d2fe;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.results-count {
    color: #94a3b8;
    margin-bottom: 20px;
}

.clickable-stat {
    cursor: pointer;
    transition: all 0.2s ease;
}

.clickable-stat:hover {
    transform: translateY(-4px);
    border-color: #6366f1;
    background: #1e293b;
    box-shadow: 0 5px 20px rgba(99, 102, 241, 0.2);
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

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            My Projects
        </a>

        <a href="create_project.php" class="sidebar-link">
            <i class="fa-solid fa-circle-plus"></i>
            Create Project
        </a>

        <a href="browse_freelancers.php"
           class="sidebar-link active">

            <i class="fa-solid fa-users"></i>
            Browse Freelancers

        </a>

        <a href="manage_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-lines"></i>
            Manage Proposals
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Project Progress
        </a>

        <a href="payments.php" class="sidebar-link">
            <i class="fa-solid fa-credit-card"></i>
            Payments
        </a>

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-clock-rotate-left"></i>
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

        <small>Client Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Browse Freelancers</h2>

        <p>Workspace / Discover Talent</p>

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
                DISCOVER AI TALENT
            </span>

            <h1>Find the Right Freelancer</h1>

            <p>
                Explore skilled AI professionals and
                discover talent for your next project.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-users"></i>

        </div>

    </section>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?php echo e($error); ?>

        </div>

    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card clickable-stat selected"
             data-status=""
             role="button"
             tabindex="0"
             aria-pressed="true">

            <div class="stat-icon purple">

                <i class="fa-solid fa-users"></i>

            </div>

            <p>Total Freelancers</p>

            <h2><?php echo $totalFreelancers; ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Available"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Available</p>

            <h2><?php echo $available; ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Busy"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon orange">

                <i class="fa-solid fa-clock"></i>

            </div>

            <p>Busy</p>

            <h2><?php echo $busy; ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-status="Unavailable"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon blue">

                <i class="fa-solid fa-user-clock"></i>

            </div>

            <p>Unavailable</p>

            <h2><?php echo $unavailable; ?></h2>

        </div>

    </section>

    <section class="browse-panel">

        <h2>Explore Freelancers</h2>

        <div class="filter-bar">

            <input type="text"
                   id="searchInput"
                   aria-label="Search freelancers"
                   placeholder="Search name, skills or profession...">

            <select id="skillFilter"
                    aria-label="Filter by skill">

                <option value="">All Skills</option>

                <?php foreach ($skills as $skill): ?>

                    <option value="<?php echo (int)$skill["SkillID"]; ?>">

                        <?php echo e($skill["SkillName"]); ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <select id="availabilityFilter"
                    aria-label="Filter by availability">

                <option value="">All Availability</option>

                <option value="Available">
                    Available
                </option>

                <option value="Busy">
                    Busy
                </option>

                <option value="Unavailable">
                    Unavailable
                </option>

            </select>

            <select id="sortFilter"
                    aria-label="Sort freelancers">

                <option value="default">
                    Recommended
                </option>

                <option value="rate-low">
                    Hourly Rate: Low to High
                </option>

                <option value="rate-high">
                    Hourly Rate: High to Low
                </option>

                <option value="rating">
                    Highest Rating
                </option>

                <option value="experience">
                    Most Experienced
                </option>

            </select>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?php echo $totalFreelancers; ?>
            freelancers

        </p>

        <div class="freelancer-grid" id="freelancerGrid">

            <?php foreach ($freelancers as $freelancer): ?>

                <?php

                $freelancerId =
                    (int)$freelancer["FreelancerID"];

                $skillIds = array_column(
                    $freelancer["Skills"],
                    "SkillID"
                );

                $statusClass = strtolower(
                    $freelancer["AvailabilityStatus"]
                );

                ?>

                <article class="freelancer-card"

                    data-skills="<?php echo e(
                        implode(",", $skillIds)
                    ); ?>"

                    data-availability="<?php echo e(
                        $freelancer["AvailabilityStatus"]
                    ); ?>"

                    data-rate="<?php echo e(
                        $freelancer["HourlyRate"]
                    ); ?>"

                    data-rating="<?php echo e(
                        $freelancer["AverageRating"]
                    ); ?>"

                    data-experience="<?php echo (int)
                        $freelancer["ExperienceYears"];
                    ?>">

                    <div class="freelancer-header">

                        <div class="freelancer-avatar">

                            <i class="fa-solid fa-user"></i>

                        </div>

                        <div>

                            <h3 class="freelancer-name">

                                <?php echo e(
                                    $freelancer["FullName"]
                                ); ?>

                            </h3>

                            <div class="professional-title">

                                <?php echo e(
                                    $freelancer["ProfessionalTitle"]
                                ); ?>

                            </div>

                        </div>

                    </div>

                    <span class="availability-badge <?php echo e($statusClass); ?>">

                        <?php echo e(
                            $freelancer["AvailabilityStatus"]
                        ); ?>

                    </span>

                    <p>

                        <i class="fa-solid fa-location-dot"></i>

                        <?php echo e(
                            $freelancer["Country"]
                            ?: "Not specified"
                        ); ?>

                    </p>

                    <div class="freelancer-rating">

                        <i class="fa-solid fa-star"></i>

                        <?php if ((int)$freelancer["TotalReviews"] > 0): ?>

                            <?php echo number_format(
                                (float)$freelancer["AverageRating"],
                                1
                            ); ?>/5

                            <span>

                                (<?php echo (int)
                                    $freelancer["TotalReviews"];
                                ?> reviews)

                            </span>

                        <?php else: ?>

                            <span>No reviews yet</span>

                        <?php endif; ?>

                    </div>

                    <div class="skills-section">

                        <h4>Professional Skills</h4>

                        <div class="skill-tags">

                            <?php if (empty($freelancer["Skills"])): ?>

                                <p>No skills added yet.</p>

                            <?php endif; ?>

                            <?php foreach ($freelancer["Skills"] as $skill): ?>

                                <span class="skill-tag">

                                    <?php echo e(
                                        $skill["SkillName"]
                                    ); ?>

                                </span>

                            <?php endforeach; ?>

                        </div>

                    </div>

                    <div class="freelancer-details">

                        <div class="detail-box">

                            <span>Hourly Rate</span>

                            <h4>

                                LKR <?php echo number_format(
                                    (float)$freelancer["HourlyRate"],
                                    2
                                ); ?>

                            </h4>

                        </div>

                        <div class="detail-box">

                            <span>Experience</span>

                            <h4>

                                <?php echo (int)
                                    $freelancer["ExperienceYears"];
                                ?> Years

                            </h4>

                        </div>

                    </div>

                    <button type="button"
                            class="profile-button"
                            aria-expanded="false"
                            aria-controls="profile-<?php echo $freelancerId; ?>"
                            onclick="toggleProfile(<?php echo $freelancerId; ?>, this)">

                        <i class="fa-solid fa-user"></i>

                        View Profile

                    </button>

                    <div class="profile-details"
                         id="profile-<?php echo $freelancerId; ?>">

                        <h4>About Freelancer</h4>

                        <p>

                            <?php echo nl2br(e(
                                $freelancer["Biography"]
                                ?: "No biography provided."
                            )); ?>

                        </p>

                        <h4 style="margin-top:20px;">

                            Skills &amp; Proficiency

                        </h4>

                        <?php foreach ($freelancer["Skills"] as $skill): ?>

                            <div class="skill-detail">

                                <strong>

                                    <?php echo e(
                                        $skill["SkillName"]
                                    ); ?>

                                </strong>

                                <p>

                                    <?php echo e(
                                        $skill["ProficiencyLevel"]
                                    ); ?>

                                    |

                                    <?php echo (int)
                                        $skill["YearsOfExperience"];
                                    ?> Years

                                </p>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-magnifying-glass"></i>

            <h3>No Matching Freelancers</h3>

            <p>Try changing your search or filters.</p>

        </div>

    </section>

</main>

<footer class="dashboard-footer">

    <p>

        &copy; <?php echo date("Y"); ?>
        Innovexa. All rights reserved.

    </p>

</footer>

</div>

</div>

<script>

const searchInput =
    document.getElementById("searchInput");

const skillFilter =
    document.getElementById("skillFilter");

const availabilityFilter =
    document.getElementById("availabilityFilter");

const sortFilter =
    document.getElementById("sortFilter");

const freelancerGrid =
    document.getElementById("freelancerGrid");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const cards = Array.from(
    document.querySelectorAll(".freelancer-card")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

function updateSelectedCard() {

    statCards.forEach(function(card) {

        const selected =
            card.dataset.status === availabilityFilter.value;

        card.classList.toggle("selected", selected);

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function filterFreelancers() {

    const search =
        searchInput.value.toLowerCase().trim();

    const skill = skillFilter.value;

    const availability = availabilityFilter.value;

    const sort = sortFilter.value;

    let visibleCount = 0;

    const sortedCards = [...cards];

    sortedCards.sort(function(a, b) {

        if (sort === "rate-low") {

            return Number(a.dataset.rate)
                - Number(b.dataset.rate);

        }

        if (sort === "rate-high") {

            return Number(b.dataset.rate)
                - Number(a.dataset.rate);

        }

        if (sort === "rating") {

            return Number(b.dataset.rating)
                - Number(a.dataset.rating);

        }

        if (sort === "experience") {

            return Number(b.dataset.experience)
                - Number(a.dataset.experience);

        }

        return cards.indexOf(a) - cards.indexOf(b);

    });

    sortedCards.forEach(function(card) {

        const matchesSearch =
            card.textContent.toLowerCase().includes(search);

        const matchesSkill =
            skill === "" ||
            card.dataset.skills.split(",").includes(skill);

        const matchesAvailability =
            availability === "" ||
            card.dataset.availability === availability;

        const visible =
            matchesSearch &&
            matchesSkill &&
            matchesAvailability;

        card.style.display = visible ? "" : "none";

        freelancerGrid.appendChild(card);

        if (visible) {

            visibleCount++;

        }

    });

    resultsCount.textContent =
        "Showing " + visibleCount +
        " of " + cards.length + " freelancers";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    updateSelectedCard();

}

function filterByStatus(status) {

    searchInput.value = "";

    skillFilter.value = "";

    availabilityFilter.value = status;

    filterFreelancers();

    document.querySelector(".browse-panel")
        .scrollIntoView({
            behavior: "smooth",
            block: "start"
        });

}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        filterByStatus(card.dataset.status);

    });

    card.addEventListener("keydown", function(event) {

        if (event.key === "Enter" || event.key === " ") {

            event.preventDefault();

            filterByStatus(card.dataset.status);

        }

    });

});

function toggleProfile(id, button) {

    const profile =
        document.getElementById("profile-" + id);

    const isOpen =
        profile.style.display === "block";

    profile.style.display =
        isOpen ? "none" : "block";

    button.setAttribute(
        "aria-expanded",
        isOpen ? "false" : "true"
    );

    button.innerHTML = isOpen

        ? '<i class="fa-solid fa-user"></i> View Profile'

        : '<i class="fa-solid fa-chevron-up"></i> Hide Profile';

}

searchInput.addEventListener(
    "input",
    filterFreelancers
);

skillFilter.addEventListener(
    "change",
    filterFreelancers
);

availabilityFilter.addEventListener(
    "change",
    filterFreelancers
);

sortFilter.addEventListener(
    "change",
    filterFreelancers
);

filterFreelancers();

</script>

</body>

</html>