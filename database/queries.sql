-- =====================================================================
-- Search and report queries (spec sections 5, 6 and Part 2 item 5)
-- In the PHP code, replace each @variable with a named PDO parameter.
-- =====================================================================
USE bookstore;

-- ---------------------------------------------------------------------
-- 5. Search for books (any combination of criteria; NULL = ignore)
--    Returns book details and availability.
-- ---------------------------------------------------------------------
SET @isbn = NULL, @title = NULL, @category = NULL, @author = NULL, @publisher = NULL;
-- Example: SET @author = 'Hawking';

SELECT b.isbn,
       b.title,
       GROUP_CONCAT(DISTINCT ba.author_name ORDER BY ba.author_name SEPARATOR ', ') AS authors,
       p.name AS publisher,
       b.publication_year,
       b.selling_price,
       b.category,
       b.quantity_in_stock,
       CASE WHEN b.quantity_in_stock > 0 THEN 'Available' ELSE 'Out of stock' END AS availability
FROM book b
JOIN publisher p        ON p.publisher_id = b.publisher_id
LEFT JOIN book_author ba ON ba.isbn = b.isbn
WHERE (@isbn      IS NULL OR b.isbn = @isbn)
  AND (@title     IS NULL OR b.title LIKE CONCAT('%', @title, '%'))
  AND (@category  IS NULL OR b.category = @category)
  AND (@publisher IS NULL OR p.name LIKE CONCAT('%', @publisher, '%'))
  AND (@author    IS NULL OR EXISTS (SELECT 1 FROM book_author x
                                     WHERE x.isbn = b.isbn
                                       AND x.author_name LIKE CONCAT('%', @author, '%')))
GROUP BY b.isbn, b.title, p.name, b.publication_year, b.selling_price, b.category, b.quantity_in_stock
ORDER BY b.title;

-- ---------------------------------------------------------------------
-- 6a. Total sales in a time period (start date and end date, inclusive)
-- ---------------------------------------------------------------------
SET @start_date = '2026-01-01', @end_date = '2026-12-31';

SELECT COALESCE(SUM(oi.quantity), 0)                    AS total_books_sold,
       COALESCE(SUM(oi.quantity * oi.unit_price), 0)    AS total_sales_price
FROM customer_order co
JOIN order_item oi ON oi.order_no = co.order_no
WHERE co.order_date >= @start_date
  AND co.order_date <  DATE_ADD(@end_date, INTERVAL 1 DAY);

-- ---------------------------------------------------------------------
-- 6b. Top 5 customers in the last 3 months (by total purchase amount)
-- ---------------------------------------------------------------------
SELECT u.username, u.first_name, u.last_name,
       SUM(co.total_price) AS total_purchases
FROM customer_order co
JOIN users u ON u.username = co.username
WHERE co.order_date >= NOW() - INTERVAL 3 MONTH
GROUP BY u.username, u.first_name, u.last_name
ORDER BY total_purchases DESC
LIMIT 5;

-- ---------------------------------------------------------------------
-- 6c. Top 3 selling books in a specific category (by copies sold)
-- ---------------------------------------------------------------------
SET @category = 'Science';

SELECT b.isbn, b.title, SUM(oi.quantity) AS copies_sold
FROM book b
JOIN order_item oi ON oi.isbn = b.isbn
WHERE b.category = @category
GROUP BY b.isbn, b.title
ORDER BY copies_sold DESC
LIMIT 3;

-- ---------------------------------------------------------------------
-- 6d. Number of times a specific book was ordered from publishers
-- ---------------------------------------------------------------------
SET @isbn = '9780199291151';

SELECT b.isbn, b.title, COUNT(po.order_id) AS times_ordered
FROM book b
LEFT JOIN publisher_order po ON po.isbn = b.isbn
WHERE b.isbn = @isbn
GROUP BY b.isbn, b.title;

-- ---------------------------------------------------------------------
-- 6e. Pending (unconfirmed) publisher orders
-- ---------------------------------------------------------------------
SELECT order_id, isbn, quantity AS ordered_quantity, order_date
FROM publisher_order
WHERE status = 'Pending'
ORDER BY order_date;

-- ---------------------------------------------------------------------
-- Part 2, item 5. A customer's past orders in detail
-- ---------------------------------------------------------------------
SET @username = 'ahmed_ali';

SELECT co.order_no, co.order_date, oi.isbn, b.title,
       oi.quantity, oi.unit_price,
       oi.quantity * oi.unit_price AS item_total,
       co.total_price              AS order_total
FROM customer_order co
JOIN order_item oi ON oi.order_no = co.order_no
JOIN book b        ON b.isbn = oi.isbn
WHERE co.username = @username
ORDER BY co.order_date DESC, co.order_no, b.title;

-- ---------------------------------------------------------------------
-- Part 2, item 3. View a customer's cart with individual and total prices
-- ---------------------------------------------------------------------
SELECT b.isbn, b.title, ci.quantity, b.selling_price,
       ci.quantity * b.selling_price AS line_total,
       SUM(ci.quantity * b.selling_price) OVER () AS cart_total
FROM shopping_cart sc
JOIN cart_item ci ON ci.cart_id = sc.cart_id
JOIN book b       ON b.isbn = ci.isbn
WHERE sc.username = @username;
