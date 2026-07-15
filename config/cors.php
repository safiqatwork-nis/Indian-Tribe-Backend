<?php
$allowed_origins = [
    'http://127.0.0.1:5500',
    'http://localhost:5500',
    'https://theindiantribe.in',
    'https://www.theindiantribe.in',
    'https://indiantribe.brandmindz.com',
    'https://www.indiantribe.brandmindz.com'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowed_origins, true)) {
    header("Access-Control-Allow-Origin: $origin");
}

header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept, Origin");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}