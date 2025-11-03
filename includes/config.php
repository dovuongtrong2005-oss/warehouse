<?php
session_start();
$conn = new mysqli("localhost", "root", "", "warehouse");

if ($conn->connect_error) {
    die("Kết nối thất bại: " . $conn->connect_error);
}

function isLoggedIn() {
    return isset($_SESSION['account_id']);
}

function isAdmin() {
    return isLoggedIn() && $_SESSION['role'] == 'admin';
}

function redirectIfNotLoggedIn() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
}
?>