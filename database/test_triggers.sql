USE bookstore;
SELECT '--- T1: negative stock must be blocked (expect ERROR)' AS test;
UPDATE book SET quantity_in_stock = quantity_in_stock - 100 WHERE isbn='9780199291151';

SELECT '--- T2: Selfish Gene 6 -> 4 (below threshold 5): expect 1 NEW pending order, qty 50' AS test;
SELECT COUNT(*) AS pending_before FROM publisher_order WHERE status='Pending';
UPDATE book SET quantity_in_stock = quantity_in_stock - 2 WHERE isbn='9780199291151';
SELECT order_id, isbn, quantity, status FROM publisher_order WHERE isbn='9780199291151' ORDER BY order_id;

SELECT '--- T3: 4 -> 3, already below: expect NO extra order' AS test;
UPDATE book SET quantity_in_stock = quantity_in_stock - 1 WHERE isbn='9780199291151';
SELECT COUNT(*) AS orders_for_selfish_gene FROM publisher_order WHERE isbn='9780199291151';

SELECT '--- T4: confirm the new pending order: stock 3 -> 53' AS test;
SET @oid = (SELECT MAX(order_id) FROM publisher_order WHERE isbn='9780199291151');
UPDATE publisher_order SET status='Confirmed' WHERE order_id=@oid;
SELECT quantity_in_stock FROM book WHERE isbn='9780199291151';

SELECT '--- T5: modify/re-confirm a confirmed order (expect ERROR)' AS test;
UPDATE publisher_order SET status='Pending' WHERE order_id=@oid;
UPDATE publisher_order SET quantity=999 WHERE order_id=@oid;

SELECT '--- T6: confirm Cosmos pending order 4: stock 7 -> 57' AS test;
UPDATE publisher_order SET status='Confirmed' WHERE order_id=4;
SELECT quantity_in_stock FROM book WHERE isbn='9780375726255';

SELECT '--- C1: bad category (expect ERROR)' AS test;
INSERT INTO book VALUES ('9780000000001','X',2020,10,'Cooking',5,2,1);
SELECT '--- C2: bad ISBN (expect ERROR)' AS test;
INSERT INTO book VALUES ('ABC','X',2020,10,'Art',5,2,1);
SELECT '--- C3: negative price (expect ERROR)' AS test;
INSERT INTO book VALUES ('9780000000002','X',2020,-1,'Art',5,2,1);
SELECT '--- C4: unknown publisher (expect ERROR)' AS test;
INSERT INTO book VALUES ('9780000000003','X',2020,10,'Art',5,2,99);
SELECT '--- C5: duplicate email (expect ERROR)' AS test;
INSERT INTO users VALUES ('dup','h','A','B','admin@bookstore.com','1','addr','customer');
SELECT '--- C6: customer without address (expect ERROR)' AS test;
INSERT INTO users VALUES ('noaddr','h','A','B','n@x.com',NULL,NULL,'customer');
SELECT '--- C7: bad role (expect ERROR)' AS test;
INSERT INTO users VALUES ('r','h','A','B','r@x.com','1','a','boss');
SELECT '--- C8: admin cannot own a cart (expect ERROR)' AS test;
INSERT INTO shopping_cart (username) VALUES ('admin');
SELECT '--- C9: admin cannot place a customer order (expect ERROR)' AS test;
INSERT INTO customer_order (total_price, username) VALUES (10,'admin');
SELECT '--- C10: second cart for the same customer (expect ERROR)' AS test;
INSERT INTO shopping_cart (username) VALUES ('ahmed_ali');
SELECT '--- C11: delete a book that has sales (expect ERROR, RESTRICT)' AS test;
DELETE FROM book WHERE isbn='9781234567890';
SELECT '--- C12: bad publisher order status (expect ERROR)' AS test;
INSERT INTO publisher_order (quantity,status,isbn) VALUES (10,'Shipped','9780553380163');
SELECT '--- C13: cart quantity 0 (expect ERROR)' AS test;
INSERT INTO cart_item VALUES (2,'9780553380163',0);

SELECT '--- CASCADE: deleting a publisher phone owner is blocked by books; deleting a cart removes its items' AS test;
DELETE FROM shopping_cart WHERE cart_id=1;
SELECT COUNT(*) AS cart1_items_left FROM cart_item WHERE cart_id=1;
