<?php
header("Content-Type: application/json");
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo json_encode([
    "php_version" => phpversion(),
    "mysqli_loaded" => extension_loaded('mysqli'),
    "file_uploads" => ini_get('file_uploads'),
    "upload_max_filesize" => ini_get('upload_max_filesize'),
    "post_max_size" => ini_get('post_max_size'),
    "tmp_dir" => ini_get('upload_tmp_dir'),
    "writable_uploads_products" => is_writable(__DIR__ . "/../../uploads/products"),
    "writable_uploads_root" => is_writable(__DIR__ . "/../../uploads"),
]);
