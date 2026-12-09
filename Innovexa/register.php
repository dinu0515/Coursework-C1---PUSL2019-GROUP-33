<?php
session_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Register | Innovexa</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <header class="navbar">

        <a href="index.php">
            <img src="assets/images/innovexa-logo.png"
                 alt="Innovexa Logo"
                 class="logo">
        </a>

        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="index.php#services">Services</a>
            <a href="about.php">About Us</a>
        </nav>

        <div class="nav-buttons">
            <a href="login.php" class="login-btn">Sign In</a>
        </div>

    </header>

    <main class="auth-section">

        <div class="auth-card">

            <h1>Create Your Account</h1>

            <p class="auth-description">
                Start your journey with Innovexa.
            </p>

            <form id="registerForm"
                  action="auth/register_process.php"
                  method="POST">

                <div class="role-selection">

                    <label class="role-option">

                        <input type="radio"
                               name="role"
                               value="Client"
                               checked
                               required>

                        <span class="role-icon">💼</span>
                        <strong>Client</strong>
                        <small>Hire AI Talent</small>

                    </label>

                    <label class="role-option">

                        <input type="radio"
                               name="role"
                               value="Freelancer"
                               required>

                        <span class="role-icon">💻</span>
                        <strong>Freelancer</strong>
                        <small>Find AI Projects</small>

                    </label>

                </div>

                <div class="form-grid">

                    <div class="form-group">

                        <label for="fullName">Full Name</label>

                        <input type="text"
                               id="fullName"
                               name="fullName"
                               placeholder="Enter your full name"
                               required>

                    </div>

                    <div class="form-group">

                        <label for="email">Email Address</label>

                        <input type="email"
                               id="email"
                               name="email"
                               placeholder="Enter your email"
                               required>

                    </div>

                    <div class="form-group">

                        <label for="password">Password</label>

                        <input type="password"
                               id="password"
                               name="password"
                               placeholder="Minimum 8 characters"
                               minlength="8"
                               required>

                    </div>

                    <div class="form-group">

                        <label for="confirmPassword">
                            Confirm Password
                        </label>

                        <input type="password"
                               id="confirmPassword"
                               name="confirmPassword"
                               placeholder="Confirm your password"
                               required>

                    </div>

                </div>

                <button type="submit" class="auth-btn">
                    Create Account
                </button>

                <p id="registerMessage" role="status">

    <?php if (isset($_SESSION["register_error"])): ?>

        <span style="color: #f87171;">
            <?php
            echo htmlspecialchars(
                $_SESSION["register_error"],
                ENT_QUOTES,
                "UTF-8"
            );
            unset($_SESSION["register_error"]);
            ?>
        </span>

    <?php elseif (isset($_SESSION["register_success"])): ?>

        <span style="color: #86efac;">
            <?php
            echo htmlspecialchars(
                $_SESSION["register_success"],
                ENT_QUOTES,
                "UTF-8"
            );
            unset($_SESSION["register_success"]);
            ?>
        </span>

    <?php endif; ?>

</p>

                <p class="auth-link">
                    Already have an account?
                    <a href="login.php">Sign In</a>
                </p>

            </form>

        </div>

    </main>

    <footer class="footer">

        <div class="footer-content">

            <h3>INNOVEXA</h3>

            <div class="footer-links">
                <a href="index.php">Home</a>
                <a href="index.php#services">Services</a>
                <a href="about.php">About Us</a>
            </div>

        </div>

        <p class="copyright">
            &copy; <?php echo date("Y"); ?> Innovexa.
            All rights reserved.
        </p>

    </footer>

    <script src="assets/js/main.js"></script>

</body>
</html>