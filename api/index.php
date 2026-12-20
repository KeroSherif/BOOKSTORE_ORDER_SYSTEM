<?php

// =====================================================================
// API entry point. Every request looks like:
//     api/index.php?route=books/search&q=egypt
// and returns JSON: { success, message, data?, errors? }
// =====================================================================

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/ApiHelper.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';
require_once __DIR__ . '/../controllers/UserController.php';
require_once __DIR__ . '/../controllers/BookController.php';
require_once __DIR__ . '/../controllers/CartController.php';
require_once __DIR__ . '/../controllers/OrderController.php';
require_once __DIR__ . '/../controllers/PublisherOrderController.php';
require_once __DIR__ . '/../controllers/ReportsController.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond($result)
{
    http_response_code($result['status'] ?? 200);
    unset($result['status']);

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$route = trim($_GET['route'] ?? '', '/');
$method = $_SERVER['REQUEST_METHOD'];

// Request body: JSON or a normal form post.
$input = [];

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false && $raw !== '') {
        $input = json_decode($raw, true);

        if (!is_array($input)) {
            respond(apiFail('The request body is not valid JSON.', 400));
        }
    } else {
        $input = $_POST;
    }
}

// route => [allowed method, function that runs it]
$routes = [
    // Accounts
    'auth/register' => ['POST', function () use ($input) { return (new UserController())->register($input); }],
    'auth/login'    => ['POST', function () use ($input) { return (new UserController())->login($input); }],
    'auth/logout'   => ['POST', function () { return (new UserController())->logout(); }],
    'auth/me'       => ['GET',  function () { return (new UserController())->me(); }],
    'auth/profile'  => ['POST', function () use ($input) { return (new UserController())->updateProfile($input); }],
    'auth/password' => ['POST', function () use ($input) { return (new UserController())->changePassword($input); }],

    // Books
    'books/search'     => ['GET',  function () { return (new BookController())->searchBooks($_GET); }],
    'books/get'        => ['GET',  function () { return (new BookController())->getBookByISBN($_GET['isbn'] ?? ''); }],
    'books/add'        => ['POST', function () use ($input) { return (new BookController())->addBook($input); }],
    'books/update'     => ['POST', function () use ($input) { return (new BookController())->updateBook($input['isbn'] ?? '', $input); }],
    'books/sell'       => ['POST', function () use ($input) { return (new BookController())->sellCopies($input['isbn'] ?? '', $input['copies'] ?? 0); }],
    'books/categories' => ['GET',  function () { return (new BookController())->getCategories(); }],
    'publishers'       => ['GET',  function () { return (new BookController())->getAllPublishers(); }],

    // Shopping cart
    'cart'        => ['GET',  function () { return (new CartController())->getCartItems(); }],
    'cart/add'    => ['POST', function () use ($input) { return (new CartController())->addToCart($input['isbn'] ?? '', $input['quantity'] ?? 1); }],
    'cart/update' => ['POST', function () use ($input) { return (new CartController())->updateQuantity($input['isbn'] ?? '', $input['quantity'] ?? 0); }],
    'cart/remove' => ['POST', function () use ($input) { return (new CartController())->removeFromCart($input['isbn'] ?? ''); }],
    'cart/clear'  => ['POST', function () { return (new CartController())->clearCart(); }],

    // Customer orders
    'orders/checkout' => ['POST', function () use ($input) { return (new OrderController())->checkout($input); }],
    'orders'          => ['GET',  function () { return (new OrderController())->getCustomerOrders(); }],

    // Publisher (replenishment) orders - admin
    'publisher-orders'         => ['GET',  function () { return (new PublisherOrderController())->getAllOrders($_GET['status'] ?? null); }],
    'publisher-orders/confirm' => ['POST', function () use ($input) { return (new PublisherOrderController())->confirmOrder($input['order_id'] ?? 0); }],

    // Reports - admin
    'reports/sales'          => ['GET', function () { return (new ReportsController())->getTotalSales($_GET['start'] ?? '', $_GET['end'] ?? ''); }],
    'reports/top-customers'  => ['GET', function () { return (new ReportsController())->getTop5CustomersLast3Months(); }],
    'reports/top-books'      => ['GET', function () { return (new ReportsController())->getTop3SellingBooksByCategory($_GET['category'] ?? ''); }],
    'reports/book-orders'    => ['GET', function () { return (new ReportsController())->getBookReplenishmentOrderCount($_GET['isbn'] ?? ''); }],
    'reports/pending-orders' => ['GET', function () { return (new PublisherOrderController())->getPendingOrders(); }]
];

if (!isset($routes[$route])) {
    respond(apiFail('Unknown API route.', 404));
}

list($allowedMethod, $handler) = $routes[$route];

if ($method !== $allowedMethod) {
    header('Allow: ' . $allowedMethod);
    respond(apiFail('Method not allowed. Use ' . $allowedMethod . '.', 405));
}

try {
    respond($handler());
} catch (Throwable $e) {
    error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    respond(apiFail('Something went wrong on the server.', 500));
}

?>
