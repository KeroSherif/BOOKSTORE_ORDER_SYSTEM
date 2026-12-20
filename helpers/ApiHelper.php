<?php

// Small helpers so every controller returns the same result format:
//   ['success' => bool, 'message' => string, 'status' => HTTP code, 'data' => ...]

function apiOk($message = 'OK', $data = null, $status = 200)
{
    $result = [
        'success' => true,
        'message' => $message,
        'status'  => $status
    ];

    if ($data !== null) {
        $result['data'] = $data;
    }

    return $result;
}

function apiFail($message, $status = 400, $errors = null)
{
    $result = [
        'success' => false,
        'message' => $message,
        'status'  => $status
    ];

    if ($errors !== null) {
        $result['errors'] = $errors;
    }

    return $result;
}

// Database triggers raise SQLSTATE 45000 with a readable message
// (for example "Not enough copies in stock"). Show that message to the
// user; for any other database error show a generic one.
function dbErrorMessage(PDOException $e, $fallback = 'Database error.')
{
    $info = $e->errorInfo;

    if (is_array($info) && ($info[0] ?? '') === '45000' && !empty($info[2])) {
        return $info[2];
    }

    if (is_array($info) && ($info[0] ?? '') === '23000') {
        $code = $info[1] ?? 0;

        if ($code == 1062) {
            return 'This record already exists.';
        }

        if ($code == 1451) {
            return 'This record cannot be deleted because other records depend on it.';
        }

        if ($code == 1452) {
            return 'A related record does not exist.';
        }

        return 'The data violates a database rule.';
    }

    error_log($e->getMessage());

    return $fallback;
}

// Escape % and _ so user text is searched literally inside LIKE.
function likeValue($text)
{
    return '%' . addcslashes($text, '%_\\') . '%';
}

?>
