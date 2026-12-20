
<?php

function isLoggedIn()
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']);
}

function currentUser()
{
    return isLoggedIn() ? $_SESSION['user'] : null;
}

function userId()
{
    return isLoggedIn() ? $_SESSION['user']['id'] : null;
}

function isAdmin()
{
    return isLoggedIn()
        && isset($_SESSION['user']['role'])
        && $_SESSION['user']['role'] === 'admin';
}

function isCustomer()
{
    return isLoggedIn()
        && isset($_SESSION['user']['role'])
        && $_SESSION['user']['role'] === 'customer';
}

function hasRole($role)
{
    return isLoggedIn()
        && isset($_SESSION['user']['role'])
        && $_SESSION['user']['role'] === $role;
}

?>

