<?php

class User
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findByUsername($username)
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);

        return $stmt->fetch();
    }

    public function usernameExists($username)
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);

        return $stmt->fetch() !== false;
    }

    public function emailExists($email, $exceptUsername = null)
    {
        $sql = 'SELECT 1 FROM users WHERE email_address = ?';
        $params = [$email];

        if ($exceptUsername !== null) {
            $sql .= ' AND username <> ?';
            $params[] = $exceptUsername;
        }

        $stmt = $this->db->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetch() !== false;
    }

    // Creates the customer account and its (empty) shopping cart together.
    public function createCustomer($data)
    {
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO users
                    (username, password_hash, first_name, last_name,
                     email_address, phone_number, shipping_address, role)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'customer')"
            );

            $stmt->execute([
                $data['username'],
                password_hash($data['password'], PASSWORD_DEFAULT),
                $data['first_name'],
                $data['last_name'],
                $data['email_address'],
                $data['phone_number'],
                $data['shipping_address']
            ]);

            $stmt = $this->db->prepare('INSERT INTO shopping_cart (username) VALUES (?)');
            $stmt->execute([$data['username']]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function updateProfile($username, $data)
    {
        $stmt = $this->db->prepare(
            'UPDATE users
             SET first_name = ?, last_name = ?, email_address = ?,
                 phone_number = ?, shipping_address = ?
             WHERE username = ?'
        );

        return $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $data['email_address'],
            $data['phone_number'],
            $data['shipping_address'],
            $username
        ]);
    }

    public function updatePassword($username, $newPassword)
    {
        $stmt = $this->db->prepare('UPDATE users SET password_hash = ? WHERE username = ?');

        return $stmt->execute([
            password_hash($newPassword, PASSWORD_DEFAULT),
            $username
        ]);
    }
}

?>
