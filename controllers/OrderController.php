<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/ApiHelper.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class OrderController
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: (new Database())->getConnection();
    }

    // Card number: 13 to 19 digits that pass the Luhn check.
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

    // Expiry date: MM/YY, valid until the end of that month.
    private function validateExpiryDate($expiryDate)
    {
        if (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $expiryDate, $m)) {
            return false;
        }

        $expiry = new DateTime(sprintf('20%s-%s-01', $m[2], $m[1]));
        $expiry->modify('first day of next month');

        return $expiry > new DateTime('now');
    }

    // 4. Check out the cart. The card is validated and never stored.
    public function checkout($paymentData)
    {
        if ($error = requireCustomer()) {
            return $error;
        }

        $cardNumber = preg_replace('/[\s-]/', '', (string) ($paymentData['card_number'] ?? ''));
        $expiryDate = trim($paymentData['expiry_date'] ?? '');

        if (!$this->validateCardNumber($cardNumber) || !$this->validateExpiryDate($expiryDate)) {
            return apiFail('Invalid credit card number or expiry date.', 422);
        }

        $username = currentUsername();

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare('SELECT cart_id FROM shopping_cart WHERE username = ?');
            $stmt->execute([$username]);
            $cartId = $stmt->fetchColumn();

            // Lock the book rows so two customers cannot buy the last copy together.
            $stmt = $this->db->prepare(
                'SELECT b.isbn, b.title, b.selling_price, b.quantity_in_stock, ci.quantity
                 FROM cart_item ci
                 JOIN book b ON b.isbn = ci.isbn
                 WHERE ci.cart_id = ?
                 ORDER BY b.isbn
                 FOR UPDATE'
            );
            $stmt->execute([$cartId]);
            $items = $stmt->fetchAll();

            if (!$items) {
                $this->db->rollBack();
                return apiFail('Your shopping cart is empty.', 409);
            }

            $total = 0;

            foreach ($items as $item) {
                if ((int) $item['quantity'] > (int) $item['quantity_in_stock']) {
                    $this->db->rollBack();

                    return apiFail(
                        'Not enough stock for "' . $item['title'] . '" (only '
                        . $item['quantity_in_stock'] . ' left). Please update your cart.',
                        409
                    );
                }

                $total += round((float) $item['selling_price'] * (int) $item['quantity'], 2);
            }

            $stmt = $this->db->prepare(
                'INSERT INTO customer_order (order_date, total_price, username) VALUES (NOW(), ?, ?)'
            );
            $stmt->execute([round($total, 2), $username]);
            $orderNo = (int) $this->db->lastInsertId();

            $insertItem = $this->db->prepare(
                'INSERT INTO order_item (order_no, isbn, quantity, unit_price) VALUES (?, ?, ?, ?)'
            );

            // Deduct the stock. The triggers place a publisher order when a book
            // drops below its threshold and block a negative stock.
            $deductStock = $this->db->prepare(
                'UPDATE book SET quantity_in_stock = quantity_in_stock - ? WHERE isbn = ?'
            );

            foreach ($items as $item) {
                $insertItem->execute([
                    $orderNo,
                    $item['isbn'],
                    (int) $item['quantity'],
                    $item['selling_price']
                ]);

                $deductStock->execute([(int) $item['quantity'], $item['isbn']]);
            }

            $stmt = $this->db->prepare('DELETE FROM cart_item WHERE cart_id = ?');
            $stmt->execute([$cartId]);

            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            return apiFail(dbErrorMessage($e, 'Checkout failed. Please try again.'), 409);
        }

        return apiOk('Order placed successfully.', [
            'order_no'    => $orderNo,
            'total_price' => round($total, 2)
        ], 201);
    }

    // 5. All past orders of the logged-in customer, with their books.
    public function getCustomerOrders()
    {
        if ($error = requireCustomer()) {
            return $error;
        }

        $stmt = $this->db->prepare(
            'SELECT co.order_no, co.order_date, co.total_price,
                    oi.isbn, b.title, b.category, oi.quantity, oi.unit_price
             FROM customer_order co
             JOIN order_item oi ON oi.order_no = co.order_no
             JOIN book b ON b.isbn = oi.isbn
             WHERE co.username = ?
             ORDER BY co.order_date DESC, co.order_no DESC, b.title'
        );
        $stmt->execute([currentUsername()]);

        $orders = [];

        foreach ($stmt->fetchAll() as $row) {
            $no = (int) $row['order_no'];

            if (!isset($orders[$no])) {
                $orders[$no] = [
                    'order_no'    => $no,
                    'order_date'  => $row['order_date'],
                    'total_price' => (float) $row['total_price'],
                    'items'       => []
                ];
            }

            $orders[$no]['items'][] = [
                'isbn'       => $row['isbn'],
                'title'      => $row['title'],
                'category'   => $row['category'],
                'quantity'   => (int) $row['quantity'],
                'unit_price' => (float) $row['unit_price'],
                'line_total' => round((float) $row['unit_price'] * (int) $row['quantity'], 2)
            ];
        }

        return apiOk('OK', array_values($orders));
    }
}

?>
