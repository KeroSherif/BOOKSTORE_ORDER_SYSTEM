<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/ApiHelper.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

// Replenishment orders placed with publishers. They are created automatically
// by the database trigger when a book falls below its threshold.
class PublisherOrderController
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: (new Database())->getConnection();
    }

    private function listOrders($status = null)
    {
        $sql = 'SELECT po.order_id, po.order_date, po.quantity, po.status, po.isbn,
                       b.title, b.quantity_in_stock, b.threshold, p.name AS publisher_name
                FROM publisher_order po
                JOIN book b ON b.isbn = po.isbn
                JOIN publisher p ON p.publisher_id = b.publisher_id';
        $params = [];

        if ($status !== null) {
            $sql .= ' WHERE po.status = ?';
            $params[] = $status;
        }

        $stmt = $this->db->prepare($sql . ' ORDER BY po.order_date DESC, po.order_id DESC');
        $stmt->execute($params);

        $orders = [];

        foreach ($stmt->fetchAll() as $row) {
            $orders[] = [
                'order_id'          => (int) $row['order_id'],
                'order_date'        => $row['order_date'],
                'quantity'          => (int) $row['quantity'],
                'status'            => $row['status'],
                'isbn'              => $row['isbn'],
                'title'             => $row['title'],
                'publisher_name'    => $row['publisher_name'],
                'quantity_in_stock' => (int) $row['quantity_in_stock'],
                'threshold'         => (int) $row['threshold']
            ];
        }

        return $orders;
    }

    public function getAllOrders($status = null)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        if ($status !== null && $status !== '' && !in_array($status, ['Pending', 'Confirmed'], true)) {
            return apiFail('Status must be Pending or Confirmed.', 422);
        }

        return apiOk('OK', $this->listOrders($status === '' ? null : $status));
    }

    // Report 6e: replenishment orders that were not confirmed yet.
    public function getPendingOrders()
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        return apiOk('OK', $this->listOrders('Pending'));
    }

    // 4. Confirm an order when the publisher's copies arrive. The trigger
    // adds the ordered quantity to the book's stock.
    public function confirmOrder($orderId)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        if (filter_var($orderId, FILTER_VALIDATE_INT) === false || (int) $orderId <= 0) {
            return apiFail('A valid order ID is required.', 422);
        }

        $stmt = $this->db->prepare('SELECT status, isbn, quantity FROM publisher_order WHERE order_id = ?');
        $stmt->execute([(int) $orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            return apiFail('Order not found.', 404);
        }

        if ($order['status'] !== 'Pending') {
            return apiFail('This order is already confirmed.', 409);
        }

        try {
            $stmt = $this->db->prepare("UPDATE publisher_order SET status = 'Confirmed' WHERE order_id = ?");
            $stmt->execute([(int) $orderId]);
        } catch (PDOException $e) {
            return apiFail(dbErrorMessage($e, 'Could not confirm the order.'), 409);
        }

        $stmt = $this->db->prepare('SELECT quantity_in_stock FROM book WHERE isbn = ?');
        $stmt->execute([$order['isbn']]);

        return apiOk('Order confirmed. ' . $order['quantity'] . ' copies were added to the stock.', [
            'order_id'  => (int) $orderId,
            'isbn'      => $order['isbn'],
            'new_stock' => (int) $stmt->fetchColumn()
        ]);
    }
}

?>
