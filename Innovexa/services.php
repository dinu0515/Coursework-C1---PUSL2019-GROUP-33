<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$services = [];
$categories = [];
$error = "";

$stmt = sqlsrv_query($conn, "
    SELECT
        ServiceID,
        ServiceName,
        ServiceCategory,
        Description
    FROM dbo.AI_Services
    ORDER BY ServiceCategory, ServiceName
");

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    $error = "Unable to load services. Please try again later.";
} else {
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $services[] = $row;
        $categories[] = $row["ServiceCategory"];
    }

    sqlsrv_free_stmt($stmt);
}

$categories = array_unique($categories);
sort($categories);

sqlsrv_close($conn);

$dashboardLinks = [
    "Client" => "client/dashboard.php",
    "Freelancer" => "freelancer/dashboard.php",
    "Admin" => "admin/dashboard.php",
    "Manager" => "manager/dashboard.php"
];

$dashboard = $dashboardLinks[$_SESSION["user_role"] ?? ""] ?? null;

$loggedIn = !empty($_SESSION["logged_in"])
    && !empty($_SESSION["user_id"])
    && $dashboard !== null;

function serviceIcon($category) {
    $category = strtolower($category);

    if (strpos($category, "machine") !== false) {
        return "fa-brain";
    }

    if (strpos($category, "vision") !== false) {
        return "fa-eye";
    }

    if (strpos($category, "analytics") !== false) {
        return "fa-chart-column";
    }

    if (
        strpos($category, "nlp") !== false ||
        strpos($category, "language") !== false
    ) {
        return "fa-comments";
    }

    if (strpos($category, "generative") !== false) {
        return "fa-wand-magic-sparkles";
    }

    return "fa-robot";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>AI Services | Innovexa</title>

<link rel="stylesheet" href="assets/css/style.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #0f172a;
    color: #f8fafc;
    font-family: Arial, sans-serif;
}

.service-navbar {
    background: #0b1026;
    border-bottom: 1px solid #293548;
    padding: 20px 8%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 20px;
}

.service-logo img {
    width: 190px;
    display: block;
}

.service-nav-links {
    display: flex;
    align-items: center;
    gap: 30px;
}

.service-nav-links a {
    color: #cbd5e1;
    text-decoration: none;
    font-size: 15px;
}

.service-nav-links a:hover,
.service-nav-links a.active {
    color: #818cf8;
}

.nav-buttons {
    display: flex;
    gap: 12px;
}

.service-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 12px 22px;
    border-radius: 8px;
    background: #6366f1;
    color: white;
    border: 1px solid #6366f1;
    text-decoration: none;
    font-size: 14px;
    cursor: pointer;
    transition: 0.2s;
}

.service-button:hover {
    background: #4f46e5;
}

.outline-button {
    background: transparent;
    border-color: #818cf8;
}

.service-hero {
    padding: 75px 8%;
    text-align: center;
    background: linear-gradient(
        135deg,
        #111827,
        #252052
    );
}

.hero-label {
    color: #a5b4fc;
    font-size: 13px;
    letter-spacing: 3px;
    font-weight: bold;
}

.service-hero h1 {
    font-size: clamp(32px, 5vw, 48px);
    margin: 20px 0;
}

.service-hero h1 span {
    color: #818cf8;
}

.service-hero p {
    color: #cbd5e1;
    line-height: 1.8;
    max-width: 750px;
    margin: auto;
}

.services-container {
    max-width: 1400px;
    margin: auto;
    padding: 45px 5%;
}

.service-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 35px;
}

.service-stat {
    background: #151e32;
    border: 1px solid #334155;
    padding: 25px;
    border-radius: 12px;
    text-align: center;
}

.service-stat i {
    color: #818cf8;
    font-size: 24px;
}

.service-stat h2 {
    margin: 15px 0 8px;
    color: white;
}

.service-stat p {
    color: #94a3b8;
    margin: 0;
    font-size: 14px;
}

.filter-panel {
    background: #151e32;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 20px;
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.search-wrapper {
    flex: 2;
    min-width: 200px;
    position: relative;
}

.search-wrapper i {
    position: absolute;
    left: 15px;
    top: 15px;
    color: #94a3b8;
}

.search-wrapper input,
.filter-panel select {
    width: 100%;
    padding: 14px;
    border: 1px solid #334155;
    background: #0f172a;
    color: white;
    border-radius: 8px;
    font-size: 14px;
    outline: none;
}

.search-wrapper input {
    padding-left: 42px;
}

.filter-panel select {
    flex: 1;
    min-width: 180px;
}

.search-wrapper input:focus,
.filter-panel select:focus {
    border-color: #818cf8;
}

.reset-button {
    background: #263247;
    border-color: #475569;
}

.result-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.result-heading h2 {
    font-size: 24px;
    margin: 0;
}

.result-heading p {
    color: #94a3b8;
    font-size: 14px;
}

.services-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.service-card {
    background: #151e32;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    transition: 0.25s;
    display: flex;
    flex-direction: column;
}

.service-card[hidden] {
    display: none;
}

.service-card:hover {
    transform: translateY(-4px);
    border-color: #818cf8;
    box-shadow: 0 10px 25px #00000030;
}

.service-icon {
    width: 58px;
    height: 58px;
    border-radius: 12px;
    background: #312e81;
    color: #c7d2fe;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    margin-bottom: 20px;
}

.category-badge {
    align-self: flex-start;
    display: inline-block;
    background: #25264d;
    color: #c7d2fe;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
}

.service-card h3 {
    color: white;
    font-size: 20px;
    margin: 18px 0 12px;
}

.service-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.8;
    overflow-wrap: anywhere;
    flex-grow: 1;
}

.service-card-footer {
    border-top: 1px solid #334155;
    margin-top: 20px;
    padding-top: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}

.service-id {
    color: #94a3b8;
    font-size: 12px;
}

.details-button {
    padding: 10px 15px;
    font-size: 13px;
}

.empty-state {
    text-align: center;
    background: #151e32;
    padding: 50px 20px;
    border-radius: 12px;
    border: 1px solid #334155;
    color: #94a3b8;
}

.empty-state i {
    font-size: 40px;
    color: #818cf8;
}

.empty-state h3 {
    color: white;
}

.service-cta {
    margin-top: 50px;
    background: linear-gradient(
        135deg,
        #312e81,
        #1e293b
    );
    padding: 40px 25px;
    border-radius: 15px;
    text-align: center;
}

.service-cta p {
    color: #cbd5e1;
    line-height: 1.8;
    margin-bottom: 25px;
}

.service-footer {
    padding: 25px 8%;
    background: #0b1026;
    border-top: 1px solid #334155;
    text-align: center;
    color: #94a3b8;
    font-size: 13px;
}

.service-modal {
    background: #151e32;
    color: white;
    border: 1px solid #475569;
    border-radius: 15px;
    padding: 30px;
    width: min(550px, 90%);
}

.service-modal::backdrop {
    background: #000000b3;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.close-modal {
    border: none;
    background: transparent;
    color: #cbd5e1;
    font-size: 23px;
    cursor: pointer;
}

.modal-description {
    color: #cbd5e1;
    line-height: 1.8;
    margin: 25px 0;
    overflow-wrap: anywhere;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    border-radius: 8px;
    padding: 18px;
    margin-bottom: 25px;
}

@media (max-width: 1000px) {
    .services-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 650px) {
    .services-grid,
    .service-stats {
        grid-template-columns: 1fr;
    }

    .service-navbar {
        justify-content: center;
    }

    .service-nav-links {
        gap: 18px;
    }

    .result-heading {
        flex-direction: column;
        align-items: flex-start;
    }
}

</style>

</head>

<body>

<header class="service-navbar">

    <a href="index.php" class="service-logo">
        <img src="assets/images/innovexa-logo.png"
             alt="Innovexa">
    </a>

    <nav class="service-nav-links">

        <a href="index.php">Home</a>

        <a href="services.php" class="active">
            Services
        </a>

        <a href="about.php">About Us</a>

    </nav>

    <div class="nav-buttons">

        <?php if ($loggedIn): ?>

            <a href="<?= e($dashboard) ?>"
               class="service-button">

                <i class="fa-solid fa-table-columns"></i>
                Dashboard

            </a>

        <?php else: ?>

            <a href="login.php"
               class="service-button outline-button">

                Sign In

            </a>

            <a href="register.php"
               class="service-button">

                Join Now

            </a>

        <?php endif; ?>

    </div>

</header>

<section class="service-hero">

    <span class="hero-label">
        EXPLORE OUR EXPERTISE
    </span>

    <h1>
        Discover Professional <span>AI Services</span>
    </h1>

    <p>
        Explore innovative artificial intelligence services,
        discover specialized expertise and find the right
        solutions for your business and project requirements.
    </p>

</section>

<main class="services-container">

    <?php if ($error !== ""): ?>

        <div class="error-message">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <section class="service-stats">

        <div class="service-stat">

            <i class="fa-solid fa-layer-group"></i>

            <h2>
                <?= $error ? "N/A" : count($services) ?>
            </h2>

            <p>AI Services</p>

        </div>

        <div class="service-stat">

            <i class="fa-solid fa-shapes"></i>

            <h2>
                <?= $error ? "N/A" : count($categories) ?>
            </h2>

            <p>Service Categories</p>

        </div>

        <div class="service-stat">

            <i class="fa-solid fa-globe"></i>

            <h2>Online</h2>

            <p>Service Catalogue</p>

        </div>

    </section>

    <section class="filter-panel">

        <div class="search-wrapper">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input type="search"
                   id="serviceSearch"
                   aria-label="Search services"
                   placeholder="Search AI services...">

        </div>

        <select id="categoryFilter"
                aria-label="Filter by category">

            <option value="">All Categories</option>

            <?php foreach ($categories as $category): ?>

                <option value="<?= e($category) ?>">
                    <?= e($category) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <button type="button"
                class="service-button reset-button"
                id="resetFilters">

            <i class="fa-solid fa-rotate-left"></i>

            Reset

        </button>

    </section>

    <div class="result-heading">

        <h2>Available AI Services</h2>

        <p id="resultCount">

            <?= count($services) ?> services found

        </p>

    </div>

    <section class="services-grid" id="servicesGrid">

        <?php foreach ($services as $service): ?>

            <article class="service-card"
                     data-category="<?= e($service["ServiceCategory"]) ?>">

                <div class="service-icon">

                    <i class="fa-solid <?= e(
                        serviceIcon($service["ServiceCategory"])
                    ) ?>"></i>

                </div>

                <span class="category-badge">

                    <?= e($service["ServiceCategory"]) ?>

                </span>

                <h3 class="service-name">

                    <?= e($service["ServiceName"]) ?>

                </h3>

                <p class="service-description">

                    <?= e(
                        $service["Description"]
                        ?: "Explore this professional AI service."
                    ) ?>

                </p>

                <div class="service-card-footer">

                    <span class="service-id">

                        Service #<?= (int)$service["ServiceID"] ?>

                    </span>

                    <button type="button"
                            class="service-button details-button">

                        View Details

                        <i class="fa-solid fa-arrow-right"></i>

                    </button>

                </div>

            </article>

        <?php endforeach; ?>

    </section>

    <div class="empty-state"
         id="emptyState"
         <?= count($services) > 0 ? "hidden" : "" ?>>

        <i class="fa-solid fa-magnifying-glass"></i>

        <h3>No Services Found</h3>

        <p>Try another search or service category.</p>

    </div>

    <section class="service-cta">

        <h2>Ready to Start Your AI Project?</h2>

        <p>
            Connect with AI professionals and turn your
            innovative ideas into real-world solutions.
        </p>

        <?php if (
            $loggedIn &&
            $_SESSION["user_role"] === "Client"
        ): ?>

            <a href="client/browse_freelancers.php"
               class="service-button">

                Browse Freelancers

            </a>

            <a href="client/create_project.php"
               class="service-button outline-button">

                Create Project

            </a>

        <?php elseif ($loggedIn): ?>

            <a href="<?= e($dashboard) ?>"
               class="service-button">

                Go to Dashboard

            </a>

        <?php else: ?>

            <a href="register.php"
               class="service-button">

                Get Started

            </a>

            <a href="login.php"
               class="service-button outline-button">

                Sign In

            </a>

        <?php endif; ?>

    </section>

</main>

<dialog class="service-modal" id="serviceModal">

    <div class="modal-header">

        <h2 id="modalTitle"></h2>

        <button type="button"
                class="close-modal"
                id="closeModal"
                aria-label="Close details">

            <i class="fa-solid fa-xmark"></i>

        </button>

    </div>

    <span class="category-badge"
          id="modalCategory"></span>

    <p class="modal-description"
       id="modalDescription"></p>

    <?php if (
        $loggedIn &&
        $_SESSION["user_role"] === "Client"
    ): ?>

        <a href="client/browse_freelancers.php"
           class="service-button">

            Browse Freelancers

        </a>

    <?php elseif ($loggedIn): ?>

        <a href="<?= e($dashboard) ?>"
           class="service-button">

            Go to Dashboard

        </a>

    <?php else: ?>

        <a href="login.php"
           class="service-button">

            Sign In to Get Started

        </a>

    <?php endif; ?>

</dialog>

<footer class="service-footer">

    <p>
        &copy; <?= date("Y") ?>
        Innovexa. All rights reserved.
    </p>

</footer>

<script>

const searchInput =
    document.getElementById("serviceSearch");

const categoryFilter =
    document.getElementById("categoryFilter");

const cards =
    document.querySelectorAll(".service-card");

const resultCount =
    document.getElementById("resultCount");

const emptyState =
    document.getElementById("emptyState");

function filterServices() {

    const search =
        searchInput.value.toLowerCase().trim();

    const category = categoryFilter.value;

    let visible = 0;

    cards.forEach(function(card) {

        const text =
            card.textContent.toLowerCase();

        const matchesSearch =
            text.includes(search);

        const matchesCategory =
            category === "" ||
            card.dataset.category === category;

        const show =
            matchesSearch && matchesCategory;

        card.hidden = !show;

        if (show) {
            visible++;
        }

    });

    resultCount.textContent =
        visible + " services found";

    emptyState.hidden = visible !== 0;

}

searchInput.addEventListener(
    "input",
    filterServices
);

categoryFilter.addEventListener(
    "change",
    filterServices
);

document.getElementById("resetFilters")
    .addEventListener("click", function() {

        searchInput.value = "";
        categoryFilter.value = "";

        filterServices();

    });

const modal =
    document.getElementById("serviceModal");

document.querySelectorAll(".details-button")
    .forEach(function(button) {

        button.addEventListener("click", function() {

            const card =
                button.closest(".service-card");

            document.getElementById("modalTitle")
                .textContent =
                card.querySelector(".service-name")
                    .textContent.trim();

            document.getElementById("modalCategory")
                .textContent =
                card.dataset.category;

            document.getElementById("modalDescription")
                .textContent =
                card.querySelector(".service-description")
                    .textContent.trim();

            modal.showModal();

        });

    });

document.getElementById("closeModal")
    .addEventListener("click", function() {

        modal.close();

    });

</script>

</body>

</html>