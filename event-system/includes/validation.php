<?php
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validatePhone($phone) {
    return preg_match('/^[0-9]{10}$/', $phone);
}

function validateParticipants($count) {
    return $count >= 0 && $count <= 4;
}

function validateChildren($count) {
    return $count >= 0 && $count <= 2;
}

function sanitizeInput($data) {
    return htmlspecialchars(stripslashes(trim($data)));
}
?>