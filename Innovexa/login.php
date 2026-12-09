<?php

session_start();

$loginError = $_SESSION["login_error"] ?? "";

unset($_SESSION["login_error"]);

?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login | Innovexa</title>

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
            <a href="register.php" class="register-btn">
                Join Now
            </a>
        </div>

    </header>

    <main class="auth-section">

        <div class="auth-card login-card">

            <h1>Welcome Back</h1>

            <p class="auth-description">
                Sign in to your Innovexa account.
            </p>

            <form id="loginForm"
                  action="/Innovexa/auth/login_process.php"
                  method="POST">

                <div class="form-group">

                    <label for="loginEmail">
                        Email Address
                    </label>

                    <input type="email"
                           id="loginEmail"
                           name="email"
                           placeholder="Enter your email"
                           autocomplete="email"
                           required>

                </div>

                <div class="form-group">

                    <label for="loginPassword">
                        Password
                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               id="loginPassword"
                               name="password"
                               placeholder="Enter your password"
                               autocomplete="current-password"
                               required>

                        <button type="button"
                                id="togglePassword"
                                class="toggle-password"
                                aria-pressed="false">
                            Show
                        </button>

                    </div>

                </div>

               <button type="submit" class="auth-btn">
                Sign In
               </button>

                <p id="loginMessage"
                   role="status"
                   style="color: #f87171;">

                    <?php echo htmlspecialchars(
                        $loginError,
                        ENT_QUOTES,
                        "UTF-8"
                    ); ?>

                </p>

                <p class="auth-link">
                    Don't have an account?
                    <a href="register.php">Join Now</a>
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