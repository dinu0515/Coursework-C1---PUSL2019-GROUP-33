<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireRole($requiredRole)
{
    if (
        empty($_SESSION["logged_in"]) ||
        empty($_SESSION["user_id"])
    ) {
        header("Location: ../login.php");
        exit;
    }

    if (
        ($_SESSION["user_role"] ?? "") !== $requiredRole
    ) {
        http_response_code(403);
        exit("Access denied. You do not have permission.");
    }
}
