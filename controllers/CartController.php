

<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class CartController
{
    private $connection;

    public function __construct()
    {
        $database = new Database();
        $this->connection = $database->getConnection();

        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
    }

    // Add a book to the shopping cart
    public function addToCart($isbn, $quantity)
    {
        // Only customers can use the cart
        if (!isCustomer()) {
            return [
                'success' => false,
                'message' => 'Only customers can use the shopping cart.'
            ];
        }

        // Validate ISBN and quantity
        if (
            !is_string($isbn) ||
            trim($isbn) === '' ||
            filter_var($quantity, FILTER_VALIDATE_INT) === false ||
            $quantity <= 0
        ) {
            return [
                'success' => false,
                'message' => 'Invalid ISBN or quantity.'
            ];
        }

        $isbn = trim($isbn);
        $quantity = (int) $quantity;

        // Check that the book exists and get its stock
        $sql = "
            SELECT quantity_in_stock
            FROM books
            WHERE isbn = :isbn
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute([':isbn' => $isbn]);

        $book = $stmt->fetch();

        if (!$book) {
            return [
                'success' => false,
                'message' => 'Book not found.'
            ];
        }

        // Get current quantity in cart
        $currentQuantity = $_SESSION['cart'][$isbn] ?? 0;

        $newQuantity = $currentQuantity + $quantity;

        // Check available stock
        if ($newQuantity > $book['quantity_in_stock']) {
            return [
                'success' => false,
                'message' => 'Requested quantity exceeds available stock.'
            ];
        }

        // Update cart
        $_SESSION['cart'][$isbn] = $newQuantity;

        return [
            'success' => true,
            'message' => 'Book added to cart successfully.'
        ];
    }

    // Get all cart items with their prices
    public function getCartItems()
    {
        if (!isCustomer()) {
            return [
                'success' => false,
                'message' => 'Only customers can view the shopping cart.'
            ];
        }

        $cart = $_SESSION['cart'];

        // Return empty cart if no items exist
        if (empty($cart)) {
            return [
                'success' => true,
                'data' => [
                    'items' => [],
                    'total_price' => 0
                ]
            ];
        }

        $placeholders = [];
        $params = [];

        // Prepare ISBN placeholders
        foreach ($cart as $isbn => $quantity) {
            $placeholders[] = '?';
            $params[] = (string) $isbn;
        }

        $sql = "
            SELECT
                isbn,
                title,
                selling_price,
                quantity_in_stock
            FROM books
            WHERE isbn IN (" . implode(',', $placeholders) . ")
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute($params);

        $books = $stmt->fetchAll();

        $items = [];
        $totalPrice = 0;

        foreach ($books as $book) {
            $isbn = $book['isbn'];

            // Handle ISBN keys that PHP may convert to integers
            $quantity = $cart[$isbn] ?? $cart[(int) $isbn] ?? 0;

            if ($quantity <= 0) {
                continue;
            }

            $subtotal = $quantity * $book['selling_price'];

            $items[] = [
                'isbn' => $isbn,
                'title' => $book['title'],
                'quantity' => $quantity,
                'unit_price' => $book['selling_price'],
                'subtotal' => $subtotal,
                'available_stock' => $book['quantity_in_stock']
            ];

            $totalPrice += $subtotal;
        }

        return [
            'success' => true,
            'data' => [
                'items' => $items,
                'total_price' => $totalPrice
            ]
        ];
    }

    // Remove a book from the cart
    public function removeFromCart($isbn)
    {
        if (!isCustomer()) {
            return [
                'success' => false,
                'message' => 'Only customers can modify the shopping cart.'
            ];
        }

        if (!is_string($isbn) || trim($isbn) === '') {
            return [
                'success' => false,
                'message' => 'Invalid ISBN.'
            ];
        }

        $isbn = trim($isbn);

        // Handle numeric ISBN keys
        $key = isset($_SESSION['cart'][$isbn])
            ? $isbn
            : (int) $isbn;

        if (!isset($_SESSION['cart'][$key])) {
            return [
                'success' => false,
                'message' => 'Book not found in cart.'
            ];
        }

        unset($_SESSION['cart'][$key]);

        return [
            'success' => true,
            'message' => 'Book removed from cart successfully.'
        ];
    }

    // Empty the shopping cart
    public function clearCart()
    {
        if (!isCustomer()) {
            return [
                'success' => false,
                'message' => 'Only customers can clear the shopping cart.'
            ];
        }

        $_SESSION['cart'] = [];

        return [
            'success' => true,
            'message' => 'Shopping cart cleared successfully.'
        ];
    }
}

?>

