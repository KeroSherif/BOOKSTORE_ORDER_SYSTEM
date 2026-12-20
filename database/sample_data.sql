-- =====================================================================
-- Sample data for the Bookstore Order Processing System
-- Run after schema.sql:  mysql -u root -p bookstore < sample_data.sql
--
-- All sample accounts use the password:  Password123
--   admin account : admin
--   customers     : ahmed_ali, mona_hassan, omar_samir, sara_adel,
--                   youssef_nabil, laila_farouk
--
-- Dates are relative to NOW(), so the "last 3 months" report always has data.
-- =====================================================================
USE bookstore;

-- ---------------------------------------------------------------------
-- Publishers and their phone numbers
-- ---------------------------------------------------------------------
INSERT INTO publisher (publisher_id, name, address) VALUES
(1, 'Dar Al-Maarif',          '1119 Corniche El Nil, Cairo, Egypt'),
(2, 'Nahdet Misr Publishing', '21 Ahmed Orabi St, Giza, Egypt'),
(3, 'Oxford University Press','Great Clarendon Street, Oxford, UK'),
(4, 'Penguin Books',          '80 Strand, London, UK');

INSERT INTO publisher_phone (publisher_id, phone) VALUES
(1, '+20225741111'), (1, '+20225742222'),
(2, '+20233472000'),
(3, '+441865556767'), (3, '+441865556768'),
(4, '+442072303000');

-- ---------------------------------------------------------------------
-- Books (stock and threshold chosen so that some books are close to
-- their threshold and some already have a pending replenishment order)
-- ---------------------------------------------------------------------
INSERT INTO book (isbn, title, publication_year, selling_price, category, quantity_in_stock, threshold, publisher_id) VALUES
('9781234567890', 'Introduction to Computer Science',            2025, 250.00, 'Science',    20,  5, 2),
('9780553380163', 'A Brief History of Time',                     1988, 180.00, 'Science',    12,  5, 4),
('9780199291151', 'The Selfish Gene',                            1976, 220.00, 'Science',     6,  5, 3),  -- selling 2 copies triggers a reorder
('9780375726255', 'Cosmos',                                      1980, 210.00, 'Science',     7,  8, 4),  -- already below threshold, has a pending order
('9780714832470', 'The Story of Art',                            1950, 350.00, 'Art',         9,  4, 3),
('9780141035796', 'Ways of Seeing',                              1972, 120.00, 'Art',        15,  5, 4),
('9789770000035', 'Egyptian Art Through the Ages',               2012,  95.00, 'Art',        11,  4, 2),
('9780192853769', 'Islam: A Very Short Introduction',            1997, 130.00, 'Religion',    8,  5, 3),
('9780060859428', 'The World''s Religions',                      1958, 195.00, 'Religion',    7,  3, 4),
('9789770000028', 'Stories of the Prophets',                     1999, 110.00, 'Religion',   30, 10, 1),
('9780393354324', 'Guns, Germs, and Steel',                      1997, 260.00, 'History',    18,  6, 4),
('9780140441482', 'The Histories',                               1954, 140.00, 'History',     3,  4, 4),  -- already below threshold, has a pending order
('9780199540754', 'Ancient Egypt: A Very Short Introduction',    2004, 125.00, 'History',    14,  5, 3),
('9781501121470', 'Prisoners of Geography',                      2015, 230.00, 'Geography',  16,  5, 4),
('9780199238737', 'Geography: A Very Short Introduction',        2008, 135.00, 'Geography',  11,  5, 3),
('9789770000011', 'Geography of Egypt',                          1960,  90.00, 'Geography',  20,  5, 1);

INSERT INTO book_author (isbn, author_name) VALUES
('9781234567890', 'Ahmed Ali'),
('9781234567890', 'Mona Hassan'),
('9780553380163', 'Stephen Hawking'),
('9780199291151', 'Richard Dawkins'),
('9780375726255', 'Carl Sagan'),
('9780714832470', 'E. H. Gombrich'),
('9780141035796', 'John Berger'),
('9789770000035', 'Layla Mansour'),
('9780192853769', 'Malise Ruthven'),
('9780060859428', 'Huston Smith'),
('9789770000028', 'Ibn Kathir'),
('9780393354324', 'Jared Diamond'),
('9780140441482', 'Herodotus'),
('9780199540754', 'Ian Shaw'),
('9781501121470', 'Tim Marshall'),
('9780199238737', 'John A. Matthews'),
('9780199238737', 'David T. Herbert'),
('9789770000011', 'Mohamed Awad');

-- ---------------------------------------------------------------------
-- Users (password for all accounts: Password123)
-- ---------------------------------------------------------------------
INSERT INTO users (username, password_hash, first_name, last_name, email_address, phone_number, shipping_address, role) VALUES
('admin',         '$2y$10$Nce0RNI.QmQIUh1sz5OcE.6qjbmiLtHvhGrvkPVoFdxcJfGs0mABC', 'System', 'Admin',   'admin@bookstore.com',      NULL,           NULL,                                  'admin'),
('ahmed_ali',     '$2y$10$Nce0RNI.QmQIUh1sz5OcE.6qjbmiLtHvhGrvkPVoFdxcJfGs0mABC', 'Ahmed',  'Ali',     'ahmed.ali@example.com',    '+201001112233','12 Fouad St, Alexandria, Egypt',      'customer'),
('mona_hassan',   '$2y$10$Nce0RNI.QmQIUh1sz5OcE.6qjbmiLtHvhGrvkPVoFdxcJfGs0mABC', 'Mona',   'Hassan',  'mona.hassan@example.com',  '+201112223344','45 Gleem, Alexandria, Egypt',         'customer'),
('omar_samir',    '$2y$10$Nce0RNI.QmQIUh1sz5OcE.6qjbmiLtHvhGrvkPVoFdxcJfGs0mABC', 'Omar',   'Samir',   'omar.samir@example.com',   '+201223334455','8 Tahrir Sq, Cairo, Egypt',           'customer'),
('sara_adel',     '$2y$10$Nce0RNI.QmQIUh1sz5OcE.6qjbmiLtHvhGrvkPVoFdxcJfGs0mABC', 'Sara',   'Adel',    'sara.adel@example.com',    '+201554445566','3 El Haram St, Giza, Egypt',          'customer'),
('youssef_nabil', '$2y$10$Nce0RNI.QmQIUh1sz5OcE.6qjbmiLtHvhGrvkPVoFdxcJfGs0mABC', 'Youssef','Nabil',   'youssef.nabil@example.com','+201006667788','27 Smouha, Alexandria, Egypt',       'customer'),
('laila_farouk',  '$2y$10$Nce0RNI.QmQIUh1sz5OcE.6qjbmiLtHvhGrvkPVoFdxcJfGs0mABC', 'Laila',  'Farouk',  'laila.farouk@example.com', '+201117778899','90 Nasr City, Cairo, Egypt',         'customer');

-- Every customer has a cart; two of them currently have items in it.
INSERT INTO shopping_cart (cart_id, username) VALUES
(1, 'ahmed_ali'), (2, 'mona_hassan'), (3, 'omar_samir'),
(4, 'sara_adel'), (5, 'youssef_nabil'), (6, 'laila_farouk');

INSERT INTO cart_item (cart_id, isbn, quantity) VALUES
(1, '9780199291151', 2),   -- Selfish Gene x2 -> checkout drops it below its threshold
(1, '9780141035796', 1),
(4, '9780714832470', 1);

-- ---------------------------------------------------------------------
-- Past customer orders (spread over time for the reports).
-- Last 3 months ranking: omar > ahmed > sara > mona > youssef.
-- laila's only order is older than 3 months, so she is excluded from the top 5.
-- ---------------------------------------------------------------------
INSERT INTO customer_order (order_no, order_date, total_price, username) VALUES
(1,  NOW() - INTERVAL 5   DAY,  680.00, 'ahmed_ali'),
(2,  NOW() - INTERVAL 40  DAY,  260.00, 'ahmed_ali'),
(3,  NOW() - INTERVAL 10  DAY,  560.00, 'mona_hassan'),
(4,  NOW() - INTERVAL 70  DAY,  350.00, 'mona_hassan'),
(5,  NOW() - INTERVAL 3   DAY, 1000.00, 'omar_samir'),
(6,  NOW() - INTERVAL 25  DAY,  860.00, 'omar_samir'),
(7,  NOW() - INTERVAL 15  DAY,  540.00, 'sara_adel'),
(8,  NOW() - INTERVAL 60  DAY,  385.00, 'sara_adel'),
(9,  NOW() - INTERVAL 8   DAY,  520.00, 'youssef_nabil'),
(10, NOW() - INTERVAL 85  DAY,  195.00, 'youssef_nabil'),
(11, NOW() - INTERVAL 120 DAY,  130.00, 'laila_farouk'),
(12, NOW() - INTERVAL 200 DAY,  140.00, 'omar_samir');

INSERT INTO order_item (order_no, isbn, quantity, unit_price) VALUES
(1,  '9781234567890', 2, 250.00), (1,  '9780553380163', 1, 180.00),
(2,  '9780393354324', 1, 260.00),
(3,  '9780199291151', 2, 220.00), (3,  '9780141035796', 1, 120.00),
(4,  '9780714832470', 1, 350.00),
(5,  '9781234567890', 4, 250.00),
(6,  '9780375726255', 3, 210.00), (6,  '9781501121470', 1, 230.00),
(7,  '9780553380163', 3, 180.00),
(8,  '9780199540754', 2, 125.00), (8,  '9780199238737', 1, 135.00),
(9,  '9780393354324', 2, 260.00),
(10, '9780060859428', 1, 195.00),
(11, '9780192853769', 1, 130.00),
(12, '9780140441482', 1, 140.00);

-- ---------------------------------------------------------------------
-- Publisher (replenishment) orders: some confirmed, some pending.
-- The Selfish Gene has been ordered twice (report 6d).
-- ---------------------------------------------------------------------
INSERT INTO publisher_order (order_id, order_date, quantity, status, isbn) VALUES
(1, NOW() - INTERVAL 90 DAY, 50, 'Confirmed', '9780199291151'),
(2, NOW() - INTERVAL 30 DAY, 50, 'Confirmed', '9780199291151'),
(3, NOW() - INTERVAL 45 DAY, 50, 'Confirmed', '9780553380163'),
(4, NOW() - INTERVAL 2  DAY, 50, 'Pending',   '9780375726255'),
(5, NOW() - INTERVAL 6  DAY, 50, 'Pending',   '9780140441482');
