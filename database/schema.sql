-- =====================================================================
-- Bookstore Order Processing System - Database Systems, Fall 2026
-- Schema: tables, constraints, and triggers (MySQL 8 / MariaDB 10.5+)
-- Matches the ERD / relational schema in the project report.
-- Run:  mysql -u root -p < schema.sql
-- =====================================================================

DROP DATABASE IF EXISTS bookstore;
CREATE DATABASE bookstore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bookstore;

-- ---------------------------------------------------------------------
-- PUBLISHER (+ multivalued attribute Telephone_Numbers)
-- ---------------------------------------------------------------------
CREATE TABLE publisher (
    publisher_id INT          NOT NULL AUTO_INCREMENT,
    name         VARCHAR(100) NOT NULL,
    address      VARCHAR(255) NOT NULL,
    PRIMARY KEY (publisher_id),
    CONSTRAINT uq_publisher_name UNIQUE (name)
) ENGINE=InnoDB;

CREATE TABLE publisher_phone (
    publisher_id INT         NOT NULL,
    phone        VARCHAR(20) NOT NULL,
    PRIMARY KEY (publisher_id, phone),
    CONSTRAINT fk_pphone_publisher FOREIGN KEY (publisher_id)
        REFERENCES publisher (publisher_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- BOOK (+ multivalued attribute Authors)
-- ---------------------------------------------------------------------
CREATE TABLE book (
    isbn              VARCHAR(13)   NOT NULL,
    title             VARCHAR(200)  NOT NULL,
    publication_year  SMALLINT      NOT NULL,
    selling_price     DECIMAL(10,2) NOT NULL,
    category          VARCHAR(20)   NOT NULL,
    quantity_in_stock INT           NOT NULL DEFAULT 0,
    threshold         INT           NOT NULL DEFAULT 5,
    publisher_id      INT           NOT NULL,
    PRIMARY KEY (isbn),
    CONSTRAINT chk_book_isbn      CHECK (isbn REGEXP '^[0-9]{10}([0-9]{3})?$'),
    CONSTRAINT chk_book_year      CHECK (publication_year BETWEEN 1400 AND 2100),
    CONSTRAINT chk_book_price     CHECK (selling_price > 0),
    CONSTRAINT chk_book_category  CHECK (category IN ('Science','Art','Religion','History','Geography')),
    CONSTRAINT chk_book_stock     CHECK (quantity_in_stock >= 0),
    CONSTRAINT chk_book_threshold CHECK (threshold >= 0),
    CONSTRAINT fk_book_publisher FOREIGN KEY (publisher_id)
        REFERENCES publisher (publisher_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_book_title (title),
    INDEX idx_book_category (category),
    INDEX idx_book_publisher (publisher_id)
) ENGINE=InnoDB;

CREATE TABLE book_author (
    isbn        VARCHAR(13)  NOT NULL,
    author_name VARCHAR(100) NOT NULL,
    PRIMARY KEY (isbn, author_name),
    CONSTRAINT fk_bauthor_book FOREIGN KEY (isbn)
        REFERENCES book (isbn)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_bauthor_name (author_name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PUBLISHER_ORDER (replenishment orders placed with publishers)
-- One book per order, matching the "stock drops below threshold" trigger.
-- ---------------------------------------------------------------------
CREATE TABLE publisher_order (
    order_id   INT         NOT NULL AUTO_INCREMENT,
    order_date DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    quantity   INT         NOT NULL,
    status     VARCHAR(10) NOT NULL DEFAULT 'Pending',
    isbn       VARCHAR(13) NOT NULL,
    PRIMARY KEY (order_id),
    CONSTRAINT chk_porder_quantity CHECK (quantity > 0),
    CONSTRAINT chk_porder_status   CHECK (status IN ('Pending','Confirmed')),
    CONSTRAINT fk_porder_book FOREIGN KEY (isbn)
        REFERENCES book (isbn)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_porder_status (status),
    INDEX idx_porder_isbn (isbn)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- USERS (admins and customers). Named USERS because USER is reserved.
-- Customer-only fields may be NULL for admins.
-- ---------------------------------------------------------------------
CREATE TABLE users (
    username         VARCHAR(50)  NOT NULL,
    password_hash    VARCHAR(255) NOT NULL,
    first_name       VARCHAR(50)  NOT NULL,
    last_name        VARCHAR(50)  NOT NULL,
    email_address    VARCHAR(100) NOT NULL,
    phone_number     VARCHAR(20)  NULL,
    shipping_address VARCHAR(255) NULL,
    role             VARCHAR(10)  NOT NULL DEFAULT 'customer',
    PRIMARY KEY (username),
    CONSTRAINT uq_users_email UNIQUE (email_address),
    CONSTRAINT chk_users_role CHECK (role IN ('admin','customer')),
    CONSTRAINT chk_users_customer_info CHECK (
        role = 'admin' OR (phone_number IS NOT NULL AND shipping_address IS NOT NULL)
    )
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SHOPPING_CART (1:1 with a customer) and CART_ITEM (M:N with BOOK)
-- ---------------------------------------------------------------------
CREATE TABLE shopping_cart (
    cart_id  INT         NOT NULL AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    PRIMARY KEY (cart_id),
    CONSTRAINT uq_cart_username UNIQUE (username),
    CONSTRAINT fk_cart_user FOREIGN KEY (username)
        REFERENCES users (username)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE cart_item (
    cart_id  INT         NOT NULL,
    isbn     VARCHAR(13) NOT NULL,
    quantity INT         NOT NULL,
    PRIMARY KEY (cart_id, isbn),
    CONSTRAINT chk_citem_quantity CHECK (quantity > 0),
    CONSTRAINT fk_citem_cart FOREIGN KEY (cart_id)
        REFERENCES shopping_cart (cart_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_citem_book FOREIGN KEY (isbn)
        REFERENCES book (isbn)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CUSTOMER_ORDER (sales) and ORDER_ITEM (M:N with BOOK)
-- unit_price stores the price at the moment of sale.
-- ---------------------------------------------------------------------
CREATE TABLE customer_order (
    order_no    INT           NOT NULL AUTO_INCREMENT,
    order_date  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total_price DECIMAL(10,2) NOT NULL,
    username    VARCHAR(50)   NOT NULL,
    PRIMARY KEY (order_no),
    CONSTRAINT chk_corder_total CHECK (total_price >= 0),
    CONSTRAINT fk_corder_user FOREIGN KEY (username)
        REFERENCES users (username)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_corder_date (order_date),
    INDEX idx_corder_user (username)
) ENGINE=InnoDB;

CREATE TABLE order_item (
    order_no   INT           NOT NULL,
    isbn       VARCHAR(13)   NOT NULL,
    quantity   INT           NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (order_no, isbn),
    CONSTRAINT chk_oitem_quantity CHECK (quantity > 0),
    CONSTRAINT chk_oitem_price    CHECK (unit_price > 0),
    CONSTRAINT fk_oitem_order FOREIGN KEY (order_no)
        REFERENCES customer_order (order_no)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_oitem_book FOREIGN KEY (isbn)
        REFERENCES book (isbn)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================================
-- TRIGGERS
-- =====================================================================
DELIMITER $$

-- 1) Block any update that would make the stock negative (spec 2c).
CREATE TRIGGER trg_book_block_negative_stock
BEFORE UPDATE ON book
FOR EACH ROW
BEGIN
    IF NEW.quantity_in_stock < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Not enough copies in stock: quantity cannot be negative.';
    END IF;
END$$

-- 2) Auto-place a replenishment order when the stock drops from at/above
--    the threshold to below it (spec 3). The order quantity is a constant (50).
CREATE TRIGGER trg_book_auto_reorder
AFTER UPDATE ON book
FOR EACH ROW
BEGIN
    IF OLD.quantity_in_stock >= NEW.threshold
       AND NEW.quantity_in_stock < NEW.threshold THEN
        INSERT INTO publisher_order (order_date, quantity, status, isbn)
        VALUES (NOW(), 50, 'Pending', NEW.isbn);
    END IF;
END$$

-- 3a) A confirmed publisher order can no longer be changed.
CREATE TRIGGER trg_porder_lock_confirmed
BEFORE UPDATE ON publisher_order
FOR EACH ROW
BEGIN
    IF OLD.status = 'Confirmed' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A confirmed publisher order cannot be modified.';
    END IF;
END$$

-- 3b) Confirming an order adds the ordered quantity to the book stock (spec 4).
CREATE TRIGGER trg_porder_confirm_adds_stock
AFTER UPDATE ON publisher_order
FOR EACH ROW
BEGIN
    IF OLD.status = 'Pending' AND NEW.status = 'Confirmed' THEN
        UPDATE book
        SET quantity_in_stock = quantity_in_stock + NEW.quantity
        WHERE isbn = NEW.isbn;
    END IF;
END$$

-- 4) Only customers can own a cart or place customer orders.
CREATE TRIGGER trg_cart_customers_only
BEFORE INSERT ON shopping_cart
FOR EACH ROW
BEGIN
    IF (SELECT role FROM users WHERE username = NEW.username) <> 'customer' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Only customers can have a shopping cart.';
    END IF;
END$$

CREATE TRIGGER trg_corder_customers_only
BEFORE INSERT ON customer_order
FOR EACH ROW
BEGIN
    IF (SELECT role FROM users WHERE username = NEW.username) <> 'customer' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Only customers can place customer orders.';
    END IF;
END$$

DELIMITER ;
