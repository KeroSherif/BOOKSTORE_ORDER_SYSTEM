<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/ApiHelper.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class CartController
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: (new Database())->getConnection();
    }

    // Every customer has one cart (created at sign up). Create it if missing.
    private function cartId()
    {
        $stmt = $this->db->prepare('SELECT cart_id FROM shopping_cart WHERE username = ?');
        $stmt->execute([currentUsername()]);
        $id = $stmt->fetchColumn();

        if ($id === false) {
            $stmt = $this->db->prepare('INSERT INTO shopping_cart (username) VALUES (?)');
            $stmt->execute([currentUsername()]);
            $id = $this->db->lastInsertId();
        }

        return (int) $id;
    }

    private function bookStock($isbn)
    {
        $stmt = $this->db->prepare('SELECT title, quantity_in_stock FROM book WHERE isbn = ?');
        $stmt->execute([$isbn]);

        return $stmt->fetch();
    }

    // Add a book to the cart (adds to the quantity if it is already there).
    public function addToCart($isbn, $quantity)
    {
        if ($error = requireCustomer()) {
            return $error;
        }

        if (filter_var($quantity, FILTER_VALIDATE_INT) === false || (int) $quantity <= 0) {
            return apiFail('Quantity must be a whole number greater than 0.', 422);
        }

        $quantity = (int) $quantity;
        $book = $this->bookStock($isbn);

        if (!$book) {
            return apiFail('Book not found.', 404);
        }

        $cartId = $this->cartId();

        $stmt = $this->db->prepare('SELECT quantity FROM cart_item WHERE cart_id = ? AND isbn = ?');
        $stmt->execute([$cartId, $isbn]);
        $existing = (int) $stmt->fetchColumn();

        if ($existing + $quantity > (int) $book['quantity_in_stock']) {
            return apiFail(
                'Only ' . $book['quantity_in_stock'] . ' copies of "' . $book['title'] . '" are in stock.',
                409
            );
        }

        if ($existing > 0) {
            $stmt = $this->db->prepare('UPDATE cart_item SET quantity = ? WHERE cart_id = ? AND isbn = ?');
            $stmt->execute([$existing + $quantity, $cartId, $isbn]);
        } else {
            $stmt = $this->db->prepare('INSERT INTO cart_item (cart_id, isbn, quantity) VALUES (?, ?, ?)');
            $stmt->execute([$cartId, $isbn, $quantity]);
        }

        return apiOk('Book added to your cart.');
    }

    // Change the quantity of a book already in the cart (0 removes it).
    public function updateQuantity($isbn, $quantity)
    {
        if ($error = requireCustomer()) {
            return $error;
        }

        if (filter_var($quantity, FILTER_VALIDATE_INT) === false || (int) $quantity < 0) {
            return apiFail('Quantity must be a whole number of 0 or more.', 422);
        }

        if ((int) $quantity === 0) {
            return $this->removeFromCart($isbn);
        }

        $book = $this->bookStock($isbn);

        if (!$book) {
            return apiFail('Book not found.', 404);
        }

        if ((int) $quantity > (int) $book['quantity_in_stock']) {
            return apiFail(
                'Only ' . $book['quantity_in_stock'] . ' copies of "' . $book['title'] . '" are in stock.',
                409
            );
        }

        $stmt = $this->db->prepare('UPDATE cart_item SET quantity = ? WHERE cart_id = ? AND isbn = ?');
        $stmt->execute([(int) $quantity, $this->cartId(), $isbn]);

        return apiOk('Cart updated.');
    }

    // View the items with individual and total prices.
    public function getCartItems()
    {
        if ($error = requireCustomer()) {
            return $error;
        }

        $stmt = $this->db->prepare(
            'SELECT b.isbn, b.title, b.category, ci.quantity, b.selling_price, b.quantity_in_stock
             FROM cart_item ci
             JOIN book b ON b.isbn = ci.isbn
             WHERE ci.cart_id = ?
             ORDER BY b.title'
        );
        $stmt->execute([$this->cartId()]);

        $items = [];
        $total = 0;

        foreach ($stmt->fetchAll() as $row) {
            $lineTotal = round((float) $row['selling_price'] * (int) $row['quantity'], 2);
            $total += $lineTotal;

            $items[] = [
                'isbn'        => $row['isbn'],
                'title'       => $row['title'],
                'category'    => $row['category'],
                'quantity'    => (int) $row['quantity'],
                'unit_price'  => (float) $row['selling_price'],
                'line_total'  => $lineTotal,
                'in_stock'    => (int) $row['quantity_in_stock']
            ];
        }

        return apiOk('OK', [
            'items'      => $items,
            'item_count' => array_sum(array_column($items, 'quantity')),
            'total'      => round($total, 2)
        ]);
    }

    public function removeFromCart($isbn)
    {
        if ($error = requireCustomer()) {
            return $error;
        }

        $stmt = $this->db->prepare('DELETE FROM cart_item WHERE cart_id = ? AND isbn = ?');
        $stmt->execute([$this->cartId(), $isbn]);

        if ($stmt->rowCount() === 0) {
            return apiFail('This book is not in your cart.', 404);
        }

        return apiOk('Book removed from your cart.');
    }

    public function clearCart()
    {
        if ($error = requireCustomer()) {
            return $error;
        }

        $stmt = $this->db->prepare('DELETE FROM cart_item WHERE cart_id = ?');
        $stmt->execute([$this->cartId()]);

        return apiOk('Your cart is empty.');
    }
}

?>
