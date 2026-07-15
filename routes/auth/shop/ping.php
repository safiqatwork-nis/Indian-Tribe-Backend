<?php
header('Content-Type: application/json; charset=UTF-8');
$response = [
    'success' => true,
    'message' => 'PHP is working',
    'file'    => __FILE__,
    'time'    => date('c')
];
echo json_encode($response);
?>
