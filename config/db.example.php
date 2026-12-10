<?php

// Database configuration example
$host = "localhost";
$dbname = "mediaflow_db";
$username = "root";
$password = "";

// Connect PHP to MySQL
try {

    $dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";

    $conn = new PDO($dsn, $username, $password);

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {

    die("Database connection failed. Please check your configuration.");

}

?>
