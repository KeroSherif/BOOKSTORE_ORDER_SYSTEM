<?php

require_once 'controllers/BookController.php';

$bookController = new BookController();

$book = [
    'isbn' => '9781234567890',
    'title' => 'Introduction to Computer Science',
    'authors' => ['Ahmed Ali', 'Mona Hassan'],
    'publisher_id' => 1,
    'publication_year' => 2025,
    'selling_price' => 250,
    'category' => 'Science',
    'threshold' => 5,
    'quantity_in_stock' => 20
];

$errors = $bookController->validateBookData($book);

if (empty($errors)) {
    echo "Book data is valid!";
} else {
    foreach ($errors as $error) {
        echo $error . "<br>";
    }
}

?>