<?php
function isLoggedIn() {
    return isset($_SESSION['user_email']);  // Changed from user_id to user_email
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}

function requireGuest() {
    if (isLoggedIn()) {
        header('Location: user-dashboard.php');  // Changed from profile.php
        exit();
    }
}

function loginUser($email) {  // Removed user_id parameter
    $_SESSION['user_email'] = $email;
    $_SESSION['logged_in'] = true;
}

function logoutUser() {
    session_destroy();
    session_start();
}

function getCurrentUserEmail() {
    return $_SESSION['user_email'] ?? null;
}

function validateSession() {
    if (!isset($_SESSION['user_email']) || !isset($_SESSION['logged_in'])) {  // Changed from user_id to user_email
        return false;
    }
    return true;
}

function redirectIfLoggedIn() {
    if (isLoggedIn()) {
        header('Location: user-dashboard.php');  // Changed from profile.php
        exit();
    }
}

function redirectIfNotLoggedIn() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}
?>