
<?php

// Start the session only if it is not already active.
if (session_status() === PHP_SESSION_NONE) {

    // Prevent attackers from using uninitialized session IDs.
    ini_set('session.use_strict_mode', '1');

    // Detect whether the website is using HTTPS.
    $isHttps = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    );

    // Configure the session cookie securely.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

?>
