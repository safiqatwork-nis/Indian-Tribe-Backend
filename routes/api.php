<?php

header('Content-Type: application/json');

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// If hosted inside a folder, uncomment this
// $uri = str_replace('/indiantribedemo', '', $uri);

// Handle /routes prefix if present (fix for subfolder structure)
if (strpos($uri, '/routes') === 0) {
    $uri = substr($uri, 7);
}

switch ($uri) {

    /* =======================
       SHOP - CATEGORY APIs
       ======================= */

    case '/auth/shop/get-categories':
        require __DIR__ . '/auth/shop/get_categories.php';
        break;

    case '/auth/shop/add-category':
        require __DIR__ . '/auth/shop/add_category.php';
        break;

    /* =======================
       SHOP - BLOG APIs
       ======================= */
        
        case '/auth/shop/get-blogs':
        require __DIR__ . '/auth/shop/get_blogs.php';
        break;


    case '/auth/shop/add-blog':
        require __DIR__ . '/auth/shop/add_blog.php';
        break;

    /* =======================
       ADMIN - USER APIs
       ======================= */

    case '/auth/admin/get-users':
        require __DIR__ . '/auth/admin/get_users.php';
        break;

    default:
        http_response_code(404);
        echo json_encode([
            "success" => false,
            "message" => "API route not found"
        ]);
        break;
}
