<?php

// Database connection used by every controller:
//   $database = new Database();
//   $db = $database->getConnection();   // returns a PDO object
//
// Edit the defaults below, or set the environment variables
// DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS.

class Database
{
    private $host;
    private $port;
    private $name;
    private $user;
    private $pass;

    public function __construct()
    {
        $this->host = getenv('DB_HOST') ?: '127.0.0.1';
        $this->port = getenv('DB_PORT') ?: '3306';
        $this->name = getenv('DB_NAME') ?: 'bookstore';
        $this->user = getenv('DB_USER') ?: 'root';
        $this->pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
    }

    public function getConnection()
    {
        $dsn = 'mysql:host=' . $this->host
             . ';port=' . $this->port
             . ';dbname=' . $this->name
             . ';charset=utf8mb4';

        return new PDO($dsn, $this->user, $this->pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false
        ]);
    }
}

?>
