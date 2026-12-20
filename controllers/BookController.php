
<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class BookController
{
    private $db;

    private $categories = [
        'Science',
        'Art',
        'Religion',
        'History',
        'Geography'
    ];

    public function __construct()
    {
        $database = new Database();
        $this->db = $database->getConnection();
    }

    // Check if current user is Admin
    private function requireAdmin()
    {
        return isAdmin();
    }

    // 1. Validate book data
    public function validateBookData($data)
    {
        $errors = [];

        // ISBN
        $isbn = trim($data['isbn'] ?? '');

        if ($isbn === '') {
            $errors[] = "ISBN is required.";
        } elseif (strlen($isbn) > 20) {
            $errors[] = "ISBN must not exceed 20 characters.";
        }

        // Title
        $title = trim($data['title'] ?? '');

        if ($title === '') {
            $errors[] = "Book title is required.";
        } elseif (strlen($title) > 200) {
            $errors[] = "Book title must not exceed 200 characters.";
        }

        // Authors
        if (
            !isset($data['authors']) ||
            !is_array($data['authors']) ||
            count($data['authors']) === 0
        ) {
            $errors[] = "At least one author is required.";
        } else {
            foreach ($data['authors'] as $authorId) {
                if (
                    filter_var($authorId, FILTER_VALIDATE_INT) === false ||
                    (int)$authorId <= 0
                ) {
                    $errors[] = "Invalid author ID.";
                    break;
                }
            }
        }

        // Publisher
        if (
            !isset($data['publisher_id']) ||
            filter_var($data['publisher_id'], FILTER_VALIDATE_INT) === false ||
            (int)$data['publisher_id'] <= 0
        ) {
            $errors[] = "Valid publisher is required.";
        }

        // Publication year
        if (
            !isset($data['publication_year']) ||
            filter_var($data['publication_year'], FILTER_VALIDATE_INT) === false ||
            (int)$data['publication_year'] <= 0
        ) {
            $errors[] = "Invalid publication year.";
        }

        // Selling price
        if (
            !isset($data['selling_price']) ||
            !is_numeric($data['selling_price']) ||
            $data['selling_price'] < 0
        ) {
            $errors[] = "Invalid selling price.";
        }

        // Category
        if (
            !isset($data['category']) ||
            !in_array($data['category'], $this->categories, true)
        ) {
            $errors[] = "Invalid book category.";
        }

        // Stock quantity
        if (
            !isset($data['quantity_in_stock']) ||
            filter_var($data['quantity_in_stock'], FILTER_VALIDATE_INT) === false ||
            (int)$data['quantity_in_stock'] < 0
        ) {
            $errors[] = "Invalid stock quantity.";
        }

        // Threshold
        if (
            !isset($data['threshold']) ||
            filter_var($data['threshold'], FILTER_VALIDATE_INT) === false ||
            (int)$data['threshold'] < 0
        ) {
            $errors[] = "Invalid stock threshold.";
        }

        return $errors;
    }

    // 2. Check if publisher exists
    private function publisherExists($publisherId)
    {
        $sql = "SELECT publisher_id
                FROM publishers
                WHERE publisher_id = :publisher_id";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':publisher_id' => $publisherId
        ]);

        return $stmt->fetch() !== false;
    }

    // 3. Check if all authors exist
    private function authorsExist($authors)
    {
        $authors = array_unique(array_map('intval', $authors));

        $placeholders = implode(',', array_fill(0, count($authors), '?'));

        $sql = "SELECT COUNT(*)
                FROM authors
                WHERE author_id IN ($placeholders)";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($authors);

        return (int)$stmt->fetchColumn() === count($authors);
    }

    // 4. Add a new book (Admin only)
    public function addBook($data)
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'errors' => ['Access denied. Admin only.']
            ];
        }

        $errors = $this->validateBookData($data);

        if (!empty($errors)) {
            return [
                'success' => false,
                'errors' => $errors
            ];
        }

        // Remove duplicate author IDs
        $authors = array_unique(array_map('intval', $data['authors']));

        // Check publisher
        if (!$this->publisherExists($data['publisher_id'])) {
            return [
                'success' => false,
                'errors' => ['Publisher does not exist.']
            ];
        }

        // Check authors
        if (!$this->authorsExist($authors)) {
            return [
                'success' => false,
                'errors' => ['One or more authors do not exist.']
            ];
        }

        try {
            $this->db->beginTransaction();

            // Insert book
            $sql = "INSERT INTO books
                    (
                        isbn,
                        title,
                        publisher_id,
                        publication_year,
                        selling_price,
                        category,
                        quantity_in_stock,
                        threshold
                    )
                    VALUES
                    (
                        :isbn,
                        :title,
                        :publisher_id,
                        :publication_year,
                        :selling_price,
                        :category,
                        :quantity_in_stock,
                        :threshold
                    )";

            $stmt = $this->db->prepare($sql);

            $stmt->execute([
                ':isbn' => trim($data['isbn']),
                ':title' => trim($data['title']),
                ':publisher_id' => $data['publisher_id'],
                ':publication_year' => $data['publication_year'],
                ':selling_price' => $data['selling_price'],
                ':category' => $data['category'],
                ':quantity_in_stock' => $data['quantity_in_stock'],
                ':threshold' => $data['threshold']
            ]);

            // Connect book with its authors
            $sql = "INSERT INTO book_authors (isbn, author_id)
                    VALUES (:isbn, :author_id)";

            $stmt = $this->db->prepare($sql);

            foreach ($authors as $authorId) {
                $stmt->execute([
                    ':isbn' => trim($data['isbn']),
                    ':author_id' => $authorId
                ]);
            }

            $this->db->commit();

            return [
                'success' => true,
                'message' => 'Book added successfully.'
            ];

        } catch (PDOException $e) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log("Add book failed: " . $e->getMessage());

            return [
                'success' => false,
                'errors' => [
                    'Could not add the book. Check that the ISBN is not already used.'
                ]
            ];
        }
    }

    // 5. Update an existing book (Admin only)
    public function updateBook($isbn, $data)
    {
        if (!$this->requireAdmin()) {
            return [
                'success' => false,
                'errors' => ['Access denied. Admin only.']
            ];
        }

        // ISBN is the primary key and will not be changed
        $data['isbn'] = $isbn;

        $errors = $this->validateBookData($data);

        if (!empty($errors)) {
            return [
                'success' => false,
                'errors' => $errors
            ];
        }

        $authors = array_unique(array_map('intval', $data['authors']));

        if (!$this->publisherExists($data['publisher_id'])) {
            return [
                'success' => false,
                'errors' => ['Publisher does not exist.']
            ];
        }

        if (!$this->authorsExist($authors)) {
            return [
                'success' => false,
                'errors' => ['One or more authors do not exist.']
            ];
        }

        try {
            $this->db->beginTransaction();

            // Check whether the book exists BEFORE updating
            $checkSql = "SELECT isbn FROM books WHERE isbn = :isbn";
            $checkStmt = $this->db->prepare($checkSql);
            $checkStmt->execute([':isbn' => $isbn]);

            if ($checkStmt->fetch() === false) {
                $this->db->rollBack();

                return [
                    'success' => false,
                    'errors' => ['Book not found.']
                ];
            }

            // Update book information
            $sql = "UPDATE books
                    SET
                        title = :title,
                        publisher_id = :publisher_id,
                        publication_year = :publication_year,
                        selling_price = :selling_price,
                        category = :category,
                        quantity_in_stock = :quantity_in_stock,
                        threshold = :threshold
                    WHERE isbn = :isbn";

            $stmt = $this->db->prepare($sql);

            $stmt->execute([
                ':title' => trim($data['title']),
                ':publisher_id' => $data['publisher_id'],
                ':publication_year' => $data['publication_year'],
                ':selling_price' => $data['selling_price'],
                ':category' => $data['category'],
                ':quantity_in_stock' => $data['quantity_in_stock'],
                ':threshold' => $data['threshold'],
                ':isbn' => $isbn
            ]);

            // Remove old author relationships
            $sql = "DELETE FROM book_authors WHERE isbn = :isbn";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([':isbn' => $isbn]);

            // Insert updated author relationships
            $sql = "INSERT INTO book_authors (isbn, author_id)
                    VALUES (:isbn, :author_id)";

            $stmt = $this->db->prepare($sql);

            foreach ($authors as $authorId) {
                $stmt->execute([
                    ':isbn' => $isbn,
                    ':author_id' => $authorId
                ]);
            }

            $this->db->commit();

            return [
                'success' => true,
                'message' => 'Book updated successfully.'
            ];

        } catch (PDOException $e) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log("Update book failed: " . $e->getMessage());

            return [
                'success' => false,
                'errors' => ['Could not update the book.']
            ];
        }
    }

    // 6. Get one book by ISBN
    public function getBookByISBN($isbn)
    {
        $sql = "SELECT
                    b.isbn,
                    b.title,
                    b.publisher_id,
                    p.publisher_name,
                    b.publication_year,
                    b.selling_price,
                    b.category,
                    b.quantity_in_stock,
                    b.threshold,
                    GROUP_CONCAT(
                        DISTINCT a.author_name
                        ORDER BY a.author_name
                        SEPARATOR ', '
                    ) AS authors
                FROM books b
                JOIN publishers p
                    ON b.publisher_id = p.publisher_id
                LEFT JOIN book_authors ba
                    ON b.isbn = ba.isbn
                LEFT JOIN authors a
                    ON ba.author_id = a.author_id
                WHERE b.isbn = :isbn
                GROUP BY b.isbn";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':isbn' => $isbn
        ]);

        return $stmt->fetch();
    }

    // 7. Get all books
    public function getAllBooks()
    {
        $sql = "SELECT
                    b.isbn,
                    b.title,
                    b.publisher_id,
                    p.publisher_name,
                    b.publication_year,
                    b.selling_price,
                    b.category,
                    b.quantity_in_stock,
                    b.threshold,
                    GROUP_CONCAT(
                        DISTINCT a.author_name
                        ORDER BY a.author_name
                        SEPARATOR ', '
                    ) AS authors
                FROM books b
                JOIN publishers p
                    ON b.publisher_id = p.publisher_id
                LEFT JOIN book_authors ba
                    ON b.isbn = ba.isbn
                LEFT JOIN authors a
                    ON ba.author_id = a.author_id
                GROUP BY b.isbn
                ORDER BY b.title";

        $stmt = $this->db->query($sql);

        return $stmt->fetchAll();
    }

    // 8. Search books
    public function searchBooks($keyword)
    {
        $keyword = trim($keyword);
        $searchValue = '%' . $keyword . '%';

        $sql = "SELECT
                    b.isbn,
                    b.title,
                    b.publisher_id,
                    p.publisher_name,
                    b.publication_year,
                    b.selling_price,
                    b.category,
                    b.quantity_in_stock,
                    b.threshold,
                    GROUP_CONCAT(
                        DISTINCT a.author_name
                        ORDER BY a.author_name
                        SEPARATOR ', '
                    ) AS authors
                FROM books b
                JOIN publishers p
                    ON b.publisher_id = p.publisher_id
                LEFT JOIN book_authors ba
                    ON b.isbn = ba.isbn
                LEFT JOIN authors a
                    ON ba.author_id = a.author_id
                WHERE
                    b.isbn LIKE :isbn
                    OR b.title LIKE :title
                    OR b.category LIKE :category
                    OR a.author_name LIKE :author
                    OR p.publisher_name LIKE :publisher
                GROUP BY b.isbn
                ORDER BY b.title";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':isbn' => $searchValue,
            ':title' => $searchValue,
            ':category' => $searchValue,
            ':author' => $searchValue,
            ':publisher' => $searchValue
        ]);

        return $stmt->fetchAll();
    }

    // 9. Get all publishers
    public function getAllPublishers()
    {
        $sql = "SELECT publisher_id, publisher_name
                FROM publishers
                ORDER BY publisher_name";

        $stmt = $this->db->query($sql);

        return $stmt->fetchAll();
    }

    // 10. Get all authors
    public function getAllAuthors()
    {
        $sql = "SELECT author_id, author_name
                FROM authors
                ORDER BY author_name";

        $stmt = $this->db->query($sql);

        return $stmt->fetchAll();
    }
}

?>

