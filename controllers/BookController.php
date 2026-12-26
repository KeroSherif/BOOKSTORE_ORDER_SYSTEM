<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/ApiHelper.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';

class BookController
{
    const CATEGORIES = ['Science', 'Art', 'Religion', 'History', 'Geography'];

    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: (new Database())->getConnection();
    }

    // Authors can come as an array or as "name1, name2".
    private function normalizeAuthors($authors)
    {
        if (is_string($authors)) {
            $authors = explode(',', $authors);
        }

        if (!is_array($authors)) {
            return [];
        }

        $clean = [];

        foreach ($authors as $author) {
            $author = trim((string) $author);

            if ($author !== '') {
                $clean[$author] = $author;
            }
        }

        return array_values($clean);
    }

    // Returns a list of error messages (empty list = valid).
    public function validateBookData($data)
    {
        $errors = [];

        $isbn = trim($data['isbn'] ?? '');

        if (!preg_match('/^[0-9]{10}([0-9]{3})?$/', $isbn)) {
            $errors[] = 'ISBN must be 10 or 13 digits.';
        }

        $title = trim($data['title'] ?? '');

        if ($title === '' || strlen($title) > 200) {
            $errors[] = 'Book title is required (maximum 200 characters).';
        }

        $authors = $this->normalizeAuthors($data['authors'] ?? []);

        if (count($authors) === 0) {
            $errors[] = 'At least one author is required.';
        }

        foreach ($authors as $author) {
            if (strlen($author) > 100) {
                $errors[] = 'An author name is too long (maximum 100 characters).';
                break;
            }
        }

        if (filter_var($data['publisher_id'] ?? null, FILTER_VALIDATE_INT) === false
            || (int) $data['publisher_id'] <= 0) {
            $errors[] = 'A valid publisher is required.';
        }

        $year = filter_var($data['publication_year'] ?? null, FILTER_VALIDATE_INT);

        if ($year === false || $year < 1400 || $year > 2100) {
            $errors[] = 'Publication year must be between 1400 and 2100.';
        }

        if (!is_numeric($data['selling_price'] ?? null) || (float) $data['selling_price'] <= 0) {
            $errors[] = 'Selling price must be greater than 0.';
        }

        if (!in_array($data['category'] ?? '', self::CATEGORIES, true)) {
            $errors[] = 'Category must be one of: ' . implode(', ', self::CATEGORIES) . '.';
        }

        if (filter_var($data['threshold'] ?? null, FILTER_VALIDATE_INT) === false
            || (int) $data['threshold'] < 0) {
            $errors[] = 'Threshold must be a whole number of 0 or more.';
        }

        if (filter_var($data['quantity_in_stock'] ?? null, FILTER_VALIDATE_INT) === false
            || (int) $data['quantity_in_stock'] < 0) {
            $errors[] = 'Quantity in stock must be a whole number of 0 or more.';
        }

        return $errors;
    }

    // Shared SELECT for every book query. $where uses ? placeholders.
    private function selectBooks($where = '', $params = [])
    {
        $sql = "SELECT b.isbn, b.title, b.publication_year, b.selling_price,
                       b.category, b.quantity_in_stock, b.threshold,
                       b.publisher_id, p.name AS publisher_name,
                       GROUP_CONCAT(DISTINCT ba.author_name
                                    ORDER BY ba.author_name SEPARATOR '||') AS authors
                FROM book b
                JOIN publisher p ON p.publisher_id = b.publisher_id
                LEFT JOIN book_author ba ON ba.isbn = b.isbn
                $where
                GROUP BY b.isbn, p.name
                ORDER BY b.title";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $books = [];

        foreach ($stmt->fetchAll() as $row) {
            $books[] = [
                'isbn'              => $row['isbn'],
                'title'             => $row['title'],
                'authors'           => $row['authors'] === null ? [] : explode('||', $row['authors']),
                'publisher_id'      => (int) $row['publisher_id'],
                'publisher_name'    => $row['publisher_name'],
                'publication_year'  => (int) $row['publication_year'],
                'selling_price'     => (float) $row['selling_price'],
                'category'          => $row['category'],
                'quantity_in_stock' => (int) $row['quantity_in_stock'],
                'threshold'         => (int) $row['threshold'],
                'availability'      => $row['quantity_in_stock'] > 0 ? 'Available' : 'Out of stock'
            ];
        }

        return $books;
    }

    private function findBook($isbn)
    {
        $books = $this->selectBooks('WHERE b.isbn = ?', [$isbn]);

        return $books[0] ?? null;
    }

    // 1. Add a new book (admin only).
    public function addBook($data)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        $errors = $this->validateBookData($data);

        if ($errors) {
            return apiFail('Invalid book data.', 422, $errors);
        }

        $isbn = trim($data['isbn']);

        if ($this->findBook($isbn)) {
            return apiFail('A book with this ISBN already exists.', 409);
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'INSERT INTO book
                    (isbn, title, publication_year, selling_price, category,
                     quantity_in_stock, threshold, publisher_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $isbn,
                trim($data['title']),
                (int) $data['publication_year'],
                $data['selling_price'],
                $data['category'],
                (int) $data['quantity_in_stock'],
                (int) $data['threshold'],
                (int) $data['publisher_id']
            ]);

            $this->saveAuthors($isbn, $this->normalizeAuthors($data['authors']));

            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            return apiFail(dbErrorMessage($e, 'Could not add the book.'), 409);
        }

        return apiOk('Book added successfully.', $this->findBook($isbn), 201);
    }

    private function saveAuthors($isbn, $authors)
    {
        $stmt = $this->db->prepare('INSERT INTO book_author (isbn, author_name) VALUES (?, ?)');

        foreach ($authors as $author) {
            $stmt->execute([$isbn, $author]);
        }
    }

    // 2. Modify an existing book (admin only). Only the fields sent are changed.
    public function updateBook($isbn, $data)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        $book = $this->findBook($isbn);

        if (!$book) {
            return apiFail('Book not found.', 404);
        }

        $merged = array_merge($book, $data);
        $merged['isbn'] = $isbn;

        $errors = $this->validateBookData($merged);

        if ($errors) {
            return apiFail('Invalid book data.', 422, $errors);
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'UPDATE book
                 SET title = ?, publication_year = ?, selling_price = ?, category = ?,
                     quantity_in_stock = ?, threshold = ?, publisher_id = ?
                 WHERE isbn = ?'
            );

            $stmt->execute([
                trim($merged['title']),
                (int) $merged['publication_year'],
                $merged['selling_price'],
                $merged['category'],
                (int) $merged['quantity_in_stock'],
                (int) $merged['threshold'],
                (int) $merged['publisher_id'],
                $isbn
            ]);

            if (array_key_exists('authors', $data)) {
                $stmt = $this->db->prepare('DELETE FROM book_author WHERE isbn = ?');
                $stmt->execute([$isbn]);

                $this->saveAuthors($isbn, $this->normalizeAuthors($merged['authors']));
            }

            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            // A negative stock is rejected by the database trigger.
            return apiFail(dbErrorMessage($e, 'Could not update the book.'), 409);
        }

        return apiOk('Book updated successfully.', $this->findBook($isbn));
    }

    // 2b/2c. Record that copies were sold: stock goes down, never below 0.
    // The triggers block a negative stock and place the reorder when needed.
    public function sellCopies($isbn, $copies)
    {
        if ($error = requireAdmin()) {
            return $error;
        }

        if (filter_var($copies, FILTER_VALIDATE_INT) === false || (int) $copies <= 0) {
            return apiFail('Number of copies must be a whole number greater than 0.', 422);
        }

        $book = $this->findBook($isbn);

        if (!$book) {
            return apiFail('Book not found.', 404);
        }

        $pendingBefore = $this->countPendingOrders($isbn);

        try {
            $stmt = $this->db->prepare(
                'UPDATE book SET quantity_in_stock = quantity_in_stock - ? WHERE isbn = ?'
            );
            $stmt->execute([(int) $copies, $isbn]);
        } catch (PDOException $e) {
            return apiFail(dbErrorMessage($e, 'Could not update the stock.'), 409);
        }

        $updated = $this->findBook($isbn);
        $reorder = $this->countPendingOrders($isbn) > $pendingBefore;

        return apiOk(
            $reorder
                ? 'Stock updated. The book fell below its threshold, so a publisher order was placed automatically.'
                : 'Stock updated.',
            ['book' => $updated, 'reorder_placed' => $reorder]
        );
    }

    private function countPendingOrders($isbn)
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM publisher_order WHERE isbn = ? AND status = 'Pending'"
        );
        $stmt->execute([$isbn]);

        return (int) $stmt->fetchColumn();
    }

    public function getBookByISBN($isbn)
    {
        if ($error = requireLogin()) {
            return $error;
        }

        $book = $this->findBook($isbn);

        return $book ? apiOk('OK', $book) : apiFail('Book not found.', 404);
    }

    public function getAllBooks()
    {
        return $this->searchBooks([]);
    }

    // 5. Search. Filters: isbn, title, category, author, publisher (all optional,
    // combined with AND) and q (one keyword matched against all of them with OR).
    public function searchBooks($filters)
    {
        if ($error = requireLogin()) {
            return $error;
        }

        $where = [];
        $params = [];

        $isbn = trim($filters['isbn'] ?? '');
        $title = trim($filters['title'] ?? '');
        $category = trim($filters['category'] ?? '');
        $author = trim($filters['author'] ?? '');
        $publisher = trim($filters['publisher'] ?? '');
        $q = trim($filters['q'] ?? '');

        if ($isbn !== '') {
            $where[] = 'b.isbn LIKE ?';
            $params[] = likeValue($isbn);
        }

        if ($title !== '') {
            $where[] = 'b.title LIKE ?';
            $params[] = likeValue($title);
        }

        if ($category !== '') {
            if (!in_array($category, self::CATEGORIES, true)) {
                return apiFail('Unknown category.', 422);
            }

            $where[] = 'b.category = ?';
            $params[] = $category;
        }

        if ($author !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM book_author x WHERE x.isbn = b.isbn AND x.author_name LIKE ?)';
            $params[] = likeValue($author);
        }

        if ($publisher !== '') {
            $where[] = 'p.name LIKE ?';
            $params[] = likeValue($publisher);
        }

        if ($q !== '') {
            $like = likeValue($q);
            $num = is_numeric($q) ? $q : null;

            $where[] = '(b.isbn LIKE ? OR b.title LIKE ? OR b.category LIKE ? OR p.name LIKE ?
                         OR EXISTS (SELECT 1 FROM book_author y WHERE y.isbn = b.isbn AND y.author_name LIKE ?) OR b.publication_year = ? OR b.selling_price = ?)';

            array_push($params, $like, $like, $like, $like, $like, $num, $num);
        }

        $clause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        return apiOk('OK', $this->selectBooks($clause, $params));
    }

    // Publishers with their phone numbers (for the add / edit book forms).
    public function getAllPublishers()
    {
        if ($error = requireLogin()) {
            return $error;
        }

        $stmt = $this->db->query(
            "SELECT p.publisher_id, p.name, p.address,
                    GROUP_CONCAT(pp.phone ORDER BY pp.phone SEPARATOR '||') AS phones
             FROM publisher p
             LEFT JOIN publisher_phone pp ON pp.publisher_id = p.publisher_id
             GROUP BY p.publisher_id, p.name, p.address
             ORDER BY p.name"
        );

        $publishers = [];

        foreach ($stmt->fetchAll() as $row) {
            $publishers[] = [
                'publisher_id' => (int) $row['publisher_id'],
                'name'         => $row['name'],
                'address'      => $row['address'],
                'phones'       => $row['phones'] === null ? [] : explode('||', $row['phones'])
            ];
        }

        return apiOk('OK', $publishers);
    }

    public function getCategories()
    {
        return apiOk('OK', self::CATEGORIES);
    }
}

?>
