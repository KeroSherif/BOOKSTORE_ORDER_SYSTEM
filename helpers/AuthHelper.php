<?php

require_once __DIR__ . '/ApiHelper.php';

function isLoggedIn()
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']);
}

function currentUser()
{
    return isLoggedIn() ? $_SESSION['user'] : null;
}

function currentUsername()
{
    return isLoggedIn() ? $_SESSION['user']['username'] : null;
}

function isAdmin()
{
    return isLoggedIn() && ($_SESSION['user']['role'] ?? '') === 'admin';
}

function isCustomer()
{
    return isLoggedIn() && ($_SESSION['user']['role'] ?? '') === 'customer';
}

function hasRole($role)
{
    return isLoggedIn() && ($_SESSION['user']['role'] ?? '') === $role;
}

// The require* functions return an error result when access is not allowed,
// or null when the user may continue:
//     if ($error = requireAdmin()) { return $error; }

function requireLogin()
{
    return isLoggedIn() ? null : apiFail('Please log in first.', 401);
}

function requireAdmin()
{
    if (!isLoggedIn()) {
        return apiFail('Please log in first.', 401);
    }

    return isAdmin() ? null : apiFail('This action is for administrators only.', 403);
}

function requireCustomer()
{
    if (!isLoggedIn()) {
        return apiFail('Please log in first.', 401);
    }

    return isCustomer() ? null : apiFail('This action is for customers only.', 403);
}

?>
