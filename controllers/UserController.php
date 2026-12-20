
<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/AuthHelper.php';
require_once __DIR__ . '/../models/User.php';

class UserController
{
    private $userModel;

    public function __construct($db)
    {
        $this->userModel = new User($db);
    }

    // Register a new customer
    public function register($data)
    {
        $requiredFields = [
            'username',
            'password',
            'first_name',
            'last_name',
            'email',
            'phone',
            'shipping_address'
        ];

        foreach ($requiredFields as $field) {
            if (
                !isset($data[$field]) ||
                !is_string($data[$field]) ||
                trim($data[$field]) === ''
            ) {
                return [
                    'success' => false,
                    'message' => ucfirst(str_replace('_', ' ', $field))
                        . ' is required.'
                ];
            }
        }

        $username = trim($data['username']);
        $password = $data['password'];
        $email = trim($data['email']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Invalid email address.'
            ];
        }

        if (strlen($password) < 8) {
            return [
                'success' => false,
                'message' => 'Password must be at least 8 characters.'
            ];
        }

        try {
            if ($this->userModel->usernameOrEmailExists(
                $username,
                $email
            )) {
                return [
                    'success' => false,
                    'message' => 'Username or email already exists.'
                ];
            }

            $userData = [
                'username' => $username,
                'password' => $password,
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'email' => $email,
                'phone' => trim($data['phone']),
                'shipping_address' => trim($data['shipping_address'])
            ];

            $userId = $this->userModel->createCustomer($userData);

            if (!$userId) {
                return [
                    'success' => false,
                    'message' => 'Registration failed.'
                ];
            }

            return [
                'success' => true,
                'message' => 'Account created successfully.'
            ];

        } catch (PDOException $e) {
            return [
                'success' => false,
                'message' => 'Registration failed. Username or email may already exist.'
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Registration failed.'
            ];
        }
    }

    // Login an existing user
    public function login($data)
    {
        if (
            !isset($data['username'], $data['password']) ||
            !is_string($data['username']) ||
            !is_string($data['password']) ||
            trim($data['username']) === '' ||
            $data['password'] === ''
        ) {
            return [
                'success' => false,
                'message' => 'Username and password are required.'
            ];
        }

        try {
            $username = trim($data['username']);
            $password = $data['password'];

            $user = $this->userModel->findByUsername($username);

            if (
                !$user ||
                !password_verify($password, $user['password_hash'])
            ) {
                return [
                    'success' => false,
                    'message' => 'Invalid username or password.'
                ];
            }

            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id' => $user['user_id'],
                'username' => $user['username'],
                'role' => $user['role']
            ];

            return [
                'success' => true,
                'message' => 'Login successful.',
                'user' => [
                    'id' => $user['user_id'],
                    'username' => $user['username'],
                    'role' => $user['role']
                ]
            ];

        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Login failed.'
            ];
        }
    }

    // Update customer profile
    public function updateProfile($data)
    {
        if (!isLoggedIn() || !isCustomer()) {
            return [
                'success' => false,
                'message' => 'Only logged-in customers can update their profile.'
            ];
        }

        $requiredFields = [
            'first_name',
            'last_name',
            'email',
            'phone',
            'shipping_address'
        ];

        foreach ($requiredFields as $field) {
            if (
                !isset($data[$field]) ||
                !is_string($data[$field]) ||
                trim($data[$field]) === ''
            ) {
                return [
                    'success' => false,
                    'message' => ucfirst(str_replace('_', ' ', $field))
                        . ' is required.'
                ];
            }
        }

        $email = trim($data['email']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Invalid email address.'
            ];
        }

        try {
            $currentUserId = userId();

            if ($this->userModel->emailExistsForAnotherUser(
                $email,
                $currentUserId
            )) {
                return [
                    'success' => false,
                    'message' => 'This email is already used by another account.'
                ];
            }

            $userData = [
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'email' => $email,
                'phone' => trim($data['phone']),
                'shipping_address' => trim($data['shipping_address'])
            ];

            $updated = $this->userModel->updateProfile(
                $currentUserId,
                $userData
            );

            if (!$updated) {
                return [
                    'success' => false,
                    'message' => 'Profile update failed.'
                ];
            }

            return [
                'success' => true,
                'message' => 'Profile updated successfully.'
            ];

        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Profile update failed.'
            ];
        }
    }

    // Change customer password
    public function changePassword($data)
    {
        if (!isLoggedIn() || !isCustomer()) {
            return [
                'success' => false,
                'message' => 'Only logged-in customers can change their password.'
            ];
        }

        if (
            !isset(
                $data['current_password'],
                $data['new_password'],
                $data['confirm_password']
            ) ||
            !is_string($data['current_password']) ||
            !is_string($data['new_password']) ||
            !is_string($data['confirm_password']) ||
            $data['current_password'] === '' ||
            $data['new_password'] === '' ||
            $data['confirm_password'] === ''
        ) {
            return [
                'success' => false,
                'message' => 'All password fields are required.'
            ];
        }

        $currentPassword = $data['current_password'];
        $newPassword = $data['new_password'];
        $confirmPassword = $data['confirm_password'];

        if (strlen($newPassword) < 8) {
            return [
                'success' => false,
                'message' => 'New password must be at least 8 characters.'
            ];
        }

        if ($newPassword !== $confirmPassword) {
            return [
                'success' => false,
                'message' => 'New password confirmation does not match.'
            ];
        }

        try {
            $currentUserId = userId();

            $user = $this->userModel->findById($currentUserId);

            if (
                !$user ||
                !password_verify(
                    $currentPassword,
                    $user['password_hash']
                )
            ) {
                return [
                    'success' => false,
                    'message' => 'Current password is incorrect.'
                ];
            }

            $updated = $this->userModel->updatePassword(
                $currentUserId,
                $newPassword
            );

            if (!$updated) {
                return [
                    'success' => false,
                    'message' => 'Password update failed.'
                ];
            }

            return [
                'success' => true,
                'message' => 'Password changed successfully.'
            ];

        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Password update failed.'
            ];
        }
    }

    // Logout and clear the session
    public function logout()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return [
                'success' => false,
                'message' => 'No active session.'
            ];
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax'
                ]
            );
        }

        session_destroy();

        return [
            'success' => true,
            'message' => 'Logged out successfully.'
        ];
    }
}

?>

