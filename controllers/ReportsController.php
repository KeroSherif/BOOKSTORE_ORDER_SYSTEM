<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/ApiHelper.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';
require_once __DIR__ . '/BookController.php';

// Admin reports (spec section 6). Reports 6e is in PublisherOrderController.
class ReportsController
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: (new Database())->getConnection();
    }

    private function validDate($date)
    {
        $d = DateTime::createFromFormat('Y-m-d', (string) $date);

        return $d && $d->format('Y-m-d') === $date;
    }

    // 6a. Total books sold and total price between two dates (inclusive).
    public function getTotalSales($startDate, $endDate)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        if (!$this->validDate($startDate) || !$this->validDate($endDate)) {
            return apiFail('Start date and end date are required (YYYY-MM-DD).', 422);
        }

        if ($startDate > $endDate) {
            return apiFail('The start date must not be after the end date.', 422);
        }

        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(oi.quantity), 0) AS total_books_sold,
                    COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS total_sales_price,
                    COUNT(DISTINCT co.order_no) AS number_of_orders
             FROM customer_order co
             JOIN order_item oi ON oi.order_no = co.order_no
             WHERE co.order_date >= ?
               AND co.order_date < DATE_ADD(?, INTERVAL 1 DAY)'
        );
        $stmt->execute([$startDate, $endDate]);
        $row = $stmt->fetch();

        return apiOk('OK', [
            'start_date'        => $startDate,
            'end_date'          => $endDate,
            'total_books_sold'  => (int) $row['total_books_sold'],
            'total_sales_price' => round((float) $row['total_sales_price'], 2),
            'number_of_orders'  => (int) $row['number_of_orders']
        ]);
    }

    // 6b. Top 5 customers by total purchase amount in the last 3 months.
    public function getTop5CustomersLast3Months()
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        $stmt = $this->db->query(
            'SELECT u.username, u.first_name, u.last_name,
                    SUM(co.total_price) AS total_purchases
             FROM customer_order co
             JOIN users u ON u.username = co.username
             WHERE co.order_date >= NOW() - INTERVAL 3 MONTH
             GROUP BY u.username, u.first_name, u.last_name
             ORDER BY total_purchases DESC
             LIMIT 5'
        );

        $customers = [];
        $rank = 1;

        foreach ($stmt->fetchAll() as $row) {
            $customers[] = [
                'rank'            => $rank++,
                'username'        => $row['username'],
                'name'            => $row['first_name'] . ' ' . $row['last_name'],
                'total_purchases' => round((float) $row['total_purchases'], 2)
            ];
        }

        return apiOk('OK', $customers);
    }

    // 6c. Top 3 selling books (copies sold) in one category.
    public function getTop3SellingBooksByCategory($category)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        if (!in_array($category, BookController::CATEGORIES, true)) {
            return apiFail('Please choose a valid category.', 422);
        }

        $stmt = $this->db->prepare(
            'SELECT b.isbn, b.title, SUM(oi.quantity) AS copies_sold
             FROM book b
             JOIN order_item oi ON oi.isbn = b.isbn
             WHERE b.category = ?
             GROUP BY b.isbn, b.title
             ORDER BY copies_sold DESC, b.title
             LIMIT 3'
        );
        $stmt->execute([$category]);

        $books = [];
        $rank = 1;

        foreach ($stmt->fetchAll() as $row) {
            $books[] = [
                'rank'        => $rank++,
                'isbn'        => $row['isbn'],
                'title'       => $row['title'],
                'copies_sold' => (int) $row['copies_sold']
            ];
        }

        return apiOk('OK', $books);
    }

    // 6d. How many times a book was ordered from its publisher.
    public function getBookReplenishmentOrderCount($isbn)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        $isbn = trim((string) $isbn);

        if ($isbn === '') {
            return apiFail('ISBN is required.', 422);
        }

        $stmt = $this->db->prepare(
            'SELECT b.isbn, b.title, COUNT(po.order_id) AS times_ordered
             FROM book b
             LEFT JOIN publisher_order po ON po.isbn = b.isbn
             WHERE b.isbn = ?
             GROUP BY b.isbn, b.title'
        );
        $stmt->execute([$isbn]);
        $row = $stmt->fetch();

        if (!$row) {
            return apiFail('Book not found.', 404);
        }

        return apiOk('OK', [
            'isbn'          => $row['isbn'],
            'title'         => $row['title'],
            'times_ordered' => (int) $row['times_ordered']
        ]);
    }
}

?>
