

<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class PublisherOrderController
{
    private $connection;

    public function __construct()
    {
        $database = new Database();
        $this->connection = $database->getConnection();
    }

    // Check if current user is Admin
    private function requireAdmin()
    {
        return isAdmin();
    }

    // Get all publisher orders (Admin only)
    public function getAllOrders()
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'message' => 'Access denied. Admin only.'
            ];
        }

        $sql = "
            SELECT
                po.publisher_order_id,
                po.isbn,
                b.title,
                po.publisher_id,
                p.publisher_name,
                po.quantity_ordered,
                po.order_date,
                po.status
            FROM publisher_orders po
            JOIN books b ON po.isbn = b.isbn
            JOIN publishers p ON po.publisher_id = p.publisher_id
            ORDER BY po.order_date DESC
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute();

        return [
            'success' => true,
            'data' => $stmt->fetchAll()
        ];
    }

    // Get pending publisher orders (Admin only)
    public function getPendingOrders()
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'message' => 'Access denied. Admin only.'
            ];
        }

        $sql = "
            SELECT
                po.publisher_order_id,
                po.isbn,
                b.title,
                po.publisher_id,
                p.publisher_name,
                po.quantity_ordered,
                po.order_date,
                po.status
            FROM publisher_orders po
            JOIN books b ON po.isbn = b.isbn
            JOIN publishers p ON po.publisher_id = p.publisher_id
            WHERE po.status = 'Pending'
            ORDER BY po.order_date ASC
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute();

        return [
            'success' => true,
            'data' => $stmt->fetchAll()
        ];
    }

    // Confirm a pending publisher order (Admin only)
    public function confirmOrder($orderId)
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'message' => 'Access denied. Admin only.'
            ];
        }

        if (
            filter_var($orderId, FILTER_VALIDATE_INT) === false ||
            $orderId <= 0
        ) {
            return [
                'success' => false,
                'message' => 'Invalid publisher order ID.'
            ];
        }

        try {
            $sql = "
                UPDATE publisher_orders
                SET status = 'Confirmed'
                WHERE publisher_order_id = :order_id
                AND status = 'Pending'
            ";

            $stmt = $this->connection->prepare($sql);

            $stmt->execute([
                ':order_id' => $orderId
            ]);

            if ($stmt->rowCount() === 1) {
                return [
                    'success' => true,
                    'message' => 'Publisher order confirmed successfully.'
                ];
            }

            return [
                'success' => false,
                'message' => 'Order not found or already confirmed.'
            ];

        } catch (PDOException $e) {

            error_log(
                'Confirm publisher order failed: ' . $e->getMessage()
            );

            return [
                'success' => false,
                'message' => 'Could not confirm publisher order.'
            ];
        }
    }
}
?>
