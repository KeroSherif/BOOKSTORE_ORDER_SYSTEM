
<?php

class User
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    // Find a user using their username
    public function findByUsername($username)
    {
        $sql = "
            SELECT *
            FROM users
            WHERE username = :username
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':username' => $username
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Check whether username or email already exists
    public function usernameOrEmailExists($username, $email)
    {
        $sql = "
            SELECT user_id
            FROM users
            WHERE username = :username
               OR email = :email
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':username' => $username,
            ':email' => $email
        ]);

        return $stmt->fetch() !== false;
    }

    // Create a new customer account
    public function createCustomer($data)
    {
        $sql = "
            INSERT INTO users
            (
                username,
                password_hash,
                first_name,
                last_name,
                email,
                phone,
                shipping_address,
                role
            )
            VALUES
            (
                :username,
                :password_hash,
                :first_name,
                :last_name,
                :email,
                :phone,
                :shipping_address,
                'customer'
            )
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':username' => $data['username'],
            ':password_hash' => password_hash(
                $data['password'],
                PASSWORD_DEFAULT
            ),
            ':first_name' => $data['first_name'],
            ':last_name' => $data['last_name'],
            ':email' => $data['email'],
            ':phone' => $data['phone'],
            ':shipping_address' => $data['shipping_address']
        ]);

        return $this->db->lastInsertId();
    }

    // Update customer profile information
    public function updateProfile($userId, $data)
    {
        $sql = "
            UPDATE users
            SET first_name = :first_name,
                last_name = :last_name,
                email = :email,
                phone = :phone,
                shipping_address = :shipping_address
            WHERE user_id = :user_id
              AND role = 'customer'
        ";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':first_name' => $data['first_name'],
            ':last_name' => $data['last_name'],
            ':email' => $data['email'],
            ':phone' => $data['phone'],
            ':shipping_address' => $data['shipping_address'],
            ':user_id' => $userId
        ]);
    }

    // Update customer password
    public function updatePassword($userId, $newPassword)
    {
        $passwordHash = password_hash(
            $newPassword,
            PASSWORD_DEFAULT
        );

        $sql = "
            UPDATE users
            SET password_hash = :password_hash
            WHERE user_id = :user_id
              AND role = 'customer'
        ";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':password_hash' => $passwordHash,
            ':user_id' => $userId
        ]);
    }

    // Find a user by their ID
    public function findById($userId)
    {
        $sql = "
            SELECT
                user_id,
                username,
                password_hash,
                first_name,
                last_name,
                email,
                phone,
                shipping_address,
                role
            FROM users
            WHERE user_id = :user_id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':user_id' => $userId
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Check whether an email belongs to another user
    public function emailExistsForAnotherUser($email, $userId)
    {
        $sql = "
            SELECT user_id
            FROM users
            WHERE email = :email
              AND user_id != :user_id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':email' => $email,
            ':user_id' => $userId
        ]);

        return $stmt->fetch() !== false;
    }
}

?>


