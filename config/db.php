<?php
// Database configuration settings
$host = "localhost";
$username = "root";
$password = "45P@x2YT";          // Put your MySQL Workbench password here if you set one (e.g., "root123")
$database = "group5";    // Your existing database name from avr_db_updated.sql

// Enable strict error reporting for MySQLi so errors are easy to spot during development
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Create the MySQLi connection
    $conn = new mysqli($host, $username, $password, $database);

    // Set character encoding to utf8mb4 (matches your database charset)
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    // Stop the script and display a clear message if connection fails
    die("Database connection failed: " . $e->getMessage());
}
?>