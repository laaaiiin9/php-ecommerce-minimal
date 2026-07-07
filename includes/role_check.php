<?php
require_once 'session.php';


function requireRole($allowedRoles) {
    if (!isset($_SESSION['user']) || !isset($_SESSION['user']['role'])) {
        header("Location: login.php");
        exit;
    }

    if (!is_array($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }

    $userRole = $_SESSION['user']['role'];

    if (!in_array($userRole, $allowedRoles, true)) {
        header("Location: /unauthorized.php");
        exit;
    }
}