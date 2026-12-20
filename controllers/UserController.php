<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/ApiHelper.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';
require_once __DIR__ . '/../models/User.php';

class UserController
{
    private $db;
    private $userModel;

    public function __construct($db = null)
    {
        $this->db = $db ?: (new Database())->getConnection();
        $this->userModel = new User($this->db);
    }

    // Validate the fields shared by sign up and edit profile.
    private function validateProfileFields($data)
    {
        $errors = [];

        foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label) {
            $value = trim($data[$field] ?? '');

            if ($value === '' || strlen($value) > 50) {
                $errors[] = $label . ' is required (maximum 50 characters).';
            }
        }

        $email = trim($data['email_address'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $errors[] = 'A valid e-mail address is required.';
        }

        $phone = trim($data['phone_number'] ?? '');

        if (!preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
            $errors[] = 'Phone number must contain 7 to 15 digits.';
        }

        $address = trim($data['shipping_address'] ?? '');

        if ($address === '' || strlen($address) > 255) {
            $errors[] = 'Shipping address is required (maximum 255 characters).';
        }

        return $errors;
    }

    private function cleanProfile($data)
    {
        return [
            'first_name'       => trim($data['first_name'] ?? ''),
            'last_name'        => trim($data['last_name'] ?? ''),
            'email_address'    => trim($data['email_address'] ?? ''),
            'phone_number'     => trim($data['phone_number'] ?? ''),
            'shipping_address' => trim($data['shipping_address'] ?? '')
        ];
    }

    private function validatePassword($password)
    {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters.';
        }

        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Password must contain letters and numbers.';
        }

        return null;
    }

    // Sign up a new customer.
    public function register($data)
    {
        $errors = $this->validateProfileFields($data);

        $username = trim($data['username'] ?? '');

        if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username)) {
            $errors[] = 'Username must be 3 to 50 letters, numbers, dots or underscores.';
        }

        $passwordError = $this->validatePassword($data['password'] ?? '');

        if ($passwordError !== null) {
            $errors[] = $passwordError;
        }

        if ($errors) {
            return apiFail('Please correct the errors below.', 422, $errors);
        }

        if ($this->userModel->usernameExists($username)) {
            return apiFail('This username is already taken.', 409);
        }

        $profile = $this->cleanProfile($data);

        if ($this->userModel->emailExists($profile['email_address'])) {
            return apiFail('This e-mail address is already registered.', 409);
        }

        try {
            $this->userModel->createCustomer(array_merge($profile, [
                'username' => $username,
                'password' => $data['password']
            ]));
        } catch (PDOException $e) {
            return apiFail(dbErrorMessage($e, 'Could not create the account.'), 409);
        }

        return apiOk('Account created successfully. You can log in now.', ['username' => $username], 201);
    }

    // Log in (admin or customer).
    public function login($data)
    {
        $username = trim($data['username'] ?? '');
        $password = $data['password'] ?? '';

        if ($username === '' || $password === '') {
            return apiFail('Username and password are required.', 422);
        }

        $user = $this->userModel->findByUsername($username);

        // Same message for an unknown user and a wrong password.
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return apiFail('Incorrect username or password.', 401);
        }

        session_regenerate_id(true);

        $_SESSION['user'] = [
            'username'   => $user['username'],
            'role'       => $user['role'],
            'first_name' => $user['first_name'],
            'last_name'  => $user['last_name']
        ];

        return apiOk('Logged in successfully.', $_SESSION['user']);
    }

    // Who is logged in right now?
    public function me()
    {
        if ($error = requireLogin()) {
            return $error;
        }

        $user = $this->userModel->findByUsername(currentUsername());

        if (!$user) {
            return apiFail('Account not found.', 404);
        }

        unset($user['password_hash']);

        return apiOk('OK', $user);
    }

    public function updateProfile($data)
    {
        if ($error = requireLogin()) {
            return $error;
        }

        $errors = $this->validateProfileFields($data);

        if ($errors) {
            return apiFail('Please correct the errors below.', 422, $errors);
        }

        $profile = $this->cleanProfile($data);
        $username = currentUsername();

        if ($this->userModel->emailExists($profile['email_address'], $username)) {
            return apiFail('This e-mail address belongs to another account.', 409);
        }

        try {
            $this->userModel->updateProfile($username, $profile);
        } catch (PDOException $e) {
            return apiFail(dbErrorMessage($e, 'Could not update the profile.'), 409);
        }

        $_SESSION['user']['first_name'] = $profile['first_name'];
        $_SESSION['user']['last_name'] = $profile['last_name'];

        return apiOk('Profile updated successfully.');
    }

    public function changePassword($data)
    {
        if ($error = requireLogin()) {
            return $error;
        }

        $current = $data['current_password'] ?? '';
        $new = $data['new_password'] ?? '';
        $confirm = $data['confirm_password'] ?? '';

        if ($current === '' || $new === '' || $confirm === '') {
            return apiFail('All password fields are required.', 422);
        }

        if ($new !== $confirm) {
            return apiFail('The new password and its confirmation do not match.', 422);
        }

        $passwordError = $this->validatePassword($new);

        if ($passwordError !== null) {
            return apiFail($passwordError, 422);
        }

        $user = $this->userModel->findByUsername(currentUsername());

        if (!$user || !password_verify($current, $user['password_hash'])) {
            return apiFail('The current password is incorrect.', 401);
        }

        $this->userModel->updatePassword($user['username'], $new);

        return apiOk('Password changed successfully.');
    }

    // Logout removes everything in the customer's cart, then ends the session.
    public function logout()
    {
        if (isCustomer()) {
            $stmt = $this->db->prepare(
                'DELETE ci FROM cart_item ci
                 JOIN shopping_cart sc ON sc.cart_id = ci.cart_id
                 WHERE sc.username = ?'
            );
            $stmt->execute([currentUsername()]);
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax'
            ]);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        return apiOk('Logged out successfully.');
    }
}

?>
