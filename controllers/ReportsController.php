
<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class ReportsController
{
    private $connection;

    public function __construct()
    {
        $database = new Database();
        $this->connection = $database->getConnection();
    }

    // Check if the current user is an Admin
    private function requireAdmin()
    {
        return isAdmin();
    }

    // Report 1: Total sales within a specific date range
    public function getTotalSales($startDate, $endDate)
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'message' => 'Access denied. Admin only.'
            ];
        }

        $start = DateTime::createFromFormat('!Y-m-d', $startDate);
        $end = DateTime::createFromFormat('!Y-m-d', $endDate);

        if (
            !$start ||
            !$end ||
            $start->format('Y-m-d') !== $startDate ||
            $end->format('Y-m-d') !== $endDate
        ) {
            return [
                'success' => false,
                'message' => 'Invalid date format. Use YYYY-MM-DD.'
            ];
        }

        if ($startDate > $endDate) {
            return [
                'success' => false,
                'message' => 'Start date cannot be after end date.'
            ];
        }

        $sql = "
            SELECT
                COALESCE(SUM(oi.quantity), 0) AS total_books_sold,
                COALESCE(
                    SUM(oi.quantity * oi.unit_price), 0
                ) AS total_sales
            FROM customer_orders co
            JOIN order_items oi
                ON co.order_id = oi.order_id
            WHERE co.order_date >= :start_date
            AND co.order_date < DATE_ADD(:end_date, INTERVAL 1 DAY)
        ";

        $stmt = $this->connection->prepare($sql);

        $stmt->execute([
            ':start_date' => $startDate,
            ':end_date' => $endDate
        ]);

        return [
            'success' => true,
            'data' => $stmt->fetch()
        ];
    }

    // Report 2: Top 5 customers in the last 3 months
    public function getTop5CustomersLast3Months()
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'message' => 'Access denied. Admin only.'
            ];
        }

        $sql = "
            SELECT
                u.user_id,
                CONCAT(u.first_name, ' ', u.last_name) AS customer_name,
                COUNT(co.order_id) AS total_orders,
                SUM(co.total_amount) AS total_spent
            FROM users u
            JOIN customer_orders co
                ON u.user_id = co.customer_id
            WHERE u.role = 'customer'
            AND co.order_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
            GROUP BY
                u.user_id,
                u.first_name,
                u.last_name
            ORDER BY total_spent DESC
            LIMIT 5
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute();

        return [
            'success' => true,
            'data' => $stmt->fetchAll()
        ];
    }

    // Report 3: Top 3 selling books in a specific category
    public function getTop3SellingBooksByCategory($category)
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'message' => 'Access denied. Admin only.'
            ];
        }

        $validCategories = [
            'Science',
            'Art',
            'Religion',
            'History',
            'Geography'
        ];

        if (!in_array($category, $validCategories, true)) {
            return [
                'success' => false,
                'message' => 'Invalid book category.'
            ];
        }

        $sql = "
            SELECT
                b.isbn,
                b.title,
                b.category,
                SUM(oi.quantity) AS total_copies_sold
            FROM books b
            JOIN order_items oi
                ON b.isbn = oi.isbn
            WHERE b.category = :category
            GROUP BY
                b.isbn,
                b.title,
                b.category
            ORDER BY total_copies_sold DESC
            LIMIT 3
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute([':category' => $category]);

        return [
            'success' => true,
            'data' => $stmt->fetchAll()
        ];
    }

    // Report 4: Total number of replenishment orders for a specific book
    public function getBookReplenishmentOrderCount($isbn)
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'message' => 'Access denied. Admin only.'
            ];
        }

        if (!is_string($isbn) || trim($isbn) === '') {
            return [
                'success' => false,
                'message' => 'ISBN is required.'
            ];
        }

        $sql = "
            SELECT
                isbn,
                COUNT(*) AS total_replenishment_orders
            FROM publisher_orders
            WHERE isbn = :isbn
            GROUP BY isbn
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute([':isbn' => trim($isbn)]);

        $result = $stmt->fetch();

        return [
            'success' => true,
            'data' => [
                'isbn' => trim($isbn),
                'total_replenishment_orders' =>
                    $result ? $result['total_replenishment_orders'] : 0
            ]
        ];
    }
}

?>
