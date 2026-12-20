
<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class OrderController
{
    private $connection;

    public function __construct()
    {
        $database = new Database();
        $this->connection = $database->getConnection();
    }

    // Validate credit card number using Luhn algorithm
    private function validateCardNumber($cardNumber)
    {
        if (!preg_match('/^[0-9]{13,19}$/', $cardNumber)) {
            return false;
        }

        $sum = 0;
        $alternate = false;

        for ($i = strlen($cardNumber) - 1; $i >= 0; $i--) {

            $digit = (int) $cardNumber[$i];

            if ($alternate) {
                $digit *= 2;

                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
            $alternate = !$alternate;
        }

        return $sum % 10 === 0;
    }

    // Validate card expiry date (MM/YY)
    private function validateExpiryDate($expiryDate)
    {
        if (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $expiryDate)) {
            return false;
        }

        $parts = explode('/', $expiryDate);

        $month = (int) $parts[0];
        $year = 2000 + (int) $parts[1];

        $expiry = new DateTime(
            sprintf('%04d-%02d-01', $year, $month)
        );

        $currentMonth = new DateTime(date('Y-m-01'));

        return $expiry >= $currentMonth;
    }

    // Checkout and create a new order
    public function checkout($paymentData)
    {
        if (!isCustomer()) {
            return [
                'success' => false,
                'message' => 'Only customers can place orders.'
            ];
        }

        if (empty($_SESSION['cart'])) {
            return [
                'success' => false,
                'message' => 'Your shopping cart is empty.'
            ];
        }

        // Validate payment information
        $cardNumber = trim($paymentData['card_number'] ?? '');
        $expiryDate = trim($paymentData['expiry_date'] ?? '');

        if (
            !$this->validateCardNumber($cardNumber) ||
            !$this->validateExpiryDate($expiryDate)
        ) {
            return [
                'success' => false,
                'message' => 'Invalid credit card number or expiry date.'
            ];
        }

        $cart = $_SESSION['cart'];

        try {

            $this->connection->beginTransaction();

            $orderItems = [];
            $totalAmount = 0;

            // Lock book rows and check available stock
            foreach ($cart as $isbn => $quantity) {

                if ((!is_string($isbn) && !is_int($isbn)) ||
    filter_var($quantity, FILTER_VALIDATE_INT) === false ||
    $quantity <= 0) {
    throw new Exception('Invalid cart item.');
}

$isbn = (string) $isbn;

                $sql = "
                    SELECT isbn, selling_price, quantity_in_stock
                    FROM books
                    WHERE isbn = :isbn
                    FOR UPDATE
                ";

                $stmt = $this->connection->prepare($sql);

                $stmt->execute([
                    ':isbn' => $isbn
                ]);

                $book = $stmt->fetch();

                if (!$book) {
                    throw new Exception('A book in your cart no longer exists.');
                }

                if ($quantity > $book['quantity_in_stock']) {
                    throw new Exception(
                        'Not enough stock for book: ' . $isbn
                    );
                }

                $unitPrice = (float) $book['selling_price'];
                $subtotal = $unitPrice * $quantity;

                $totalAmount += $subtotal;

                $orderItems[] = [
                    'isbn' => $isbn,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice
                ];
            }

            // Create the main order
            $sql = "
                INSERT INTO customer_orders
                (customer_id, total_amount)
                VALUES (:customer_id, :total_amount)
            ";

            $stmt = $this->connection->prepare($sql);

            $stmt->execute([
                ':customer_id' => userId(),
                ':total_amount' => $totalAmount
            ]);

            $orderId = $this->connection->lastInsertId();

            // Insert order items and deduct stock
            foreach ($orderItems as $item) {

                $sql = "
                    INSERT INTO order_items
                    (order_id, isbn, quantity, unit_price)
                    VALUES (:order_id, :isbn, :quantity, :unit_price)
                ";

                $stmt = $this->connection->prepare($sql);

                $stmt->execute([
                    ':order_id' => $orderId,
                    ':isbn' => $item['isbn'],
                    ':quantity' => $item['quantity'],
                    ':unit_price' => $item['unit_price']
                ]);

                $sql = "
                    UPDATE books
                    SET quantity_in_stock =
                        quantity_in_stock - :quantity
                    WHERE isbn = :isbn
                ";

                $stmt = $this->connection->prepare($sql);

                $stmt->execute([
                    ':quantity' => $item['quantity'],
                    ':isbn' => $item['isbn']
                ]);
            }

            // Commit all database changes
            $this->connection->commit();

            // Clear cart only after successful checkout
            $_SESSION['cart'] = [];

            return [
                'success' => true,
                'message' => 'Order placed successfully.',
                'data' => [
                    'order_id' => $orderId,
                    'total_amount' => number_format($totalAmount, 2)
                ]
            ];

        } catch (Throwable $e) {

            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

public function getCustomerOrders()
{
    if (!isCustomer()) {
        return [
            'success' => false,
            'message' => 'Only customers can view their orders.'
        ];
    }

    try {
        $sql = "
            SELECT
                co.order_id,
                co.order_date,
                co.total_amount,
                oi.isbn,
                oi.quantity,
                oi.unit_price,
                b.title
            FROM customer_orders co
            INNER JOIN order_items oi
                ON co.order_id = oi.order_id
            INNER JOIN books b
                ON oi.isbn = b.isbn
            WHERE co.customer_id = :customer_id
            ORDER BY co.order_date DESC, co.order_id DESC
        ";

        $stmt = $this->connection->prepare($sql);

        $stmt->execute([
            ':customer_id' => userId()
        ]);

        return [
            'success' => true,
            'data' => $stmt->fetchAll()
        ];

    } catch (Throwable $e) {
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

}

?>
