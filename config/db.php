<?php

$host = "localhost";
$db   = "u761928665_indiantribe_db";   
$user = "u761928665_indiantribe";
$pass = "n0;mH|41mQ";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}
