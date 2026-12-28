<?php
// config/database.php - Database connection and PDO wrapper

class Database {
    private static $instance = null;
    private $connection;
    
    // Database configuration
    private $host;
    private $port;
    private $dbname;
    private $username;
    private $password;
    private $charset;
    
    // Connection options
    private $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
    ];
    
    /**
     * Private constructor - Singleton pattern
     */
    private function __construct() {
        try {
            $this->host = defined('DB_HOST') ? DB_HOST : 'localhost';
            $this->port = defined('DB_PORT') ? DB_PORT : 3306;
            $this->dbname = defined('DB_NAME') ? DB_NAME : 'internship_management';
            $this->username = defined('DB_USER') ? DB_USER : 'root';
            $this->password = defined('DB_PASS') ? DB_PASS : '';
            $this->charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';

            $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->dbname};charset={$this->charset}";
            $this->connection = new PDO($dsn, $this->username, $this->password, $this->options);
        } catch (PDOException $e) {
            // Log error and display user-friendly message
            error_log("Database Connection Error: " . $e->getMessage());
            die("Database connection failed. Please try again later.");
        }
    }
    
    /**
     * Get database instance (Singleton)
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Get PDO connection
     */
    public function getConnection() {
        return $this->connection;
    }
    
    /**
     * Prepare a SQL statement
     */
    public function prepare($sql) {
        return $this->connection->prepare($sql);
    }

    public function fetchAll($sql, $params = []) {
        $stmt = $this->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function fetchOne($sql, $params = []) {
        $stmt = $this->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    public function fetchValue($sql, $params = []) {
        $stmt = $this->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public function insert($table, $data) {
        $columns = array_keys($data);
        $placeholders = array_fill(0, count($columns), '?');
        $sql = "INSERT INTO {$table} (" . implode(', ', $columns) . ")
                VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->prepare($sql);
        $stmt->execute(array_values($data));
        return (int)$this->lastInsertId();
    }

    public function update($table, $data, $where, $whereParams = []) {
        $set = [];
        $params = [];
        foreach ($data as $column => $value) {
            $set[] = "{$column} = ?";
            $params[] = $value;
        }
        foreach ($whereParams as $param) {
            $params[] = $param;
        }
        $sql = "UPDATE {$table} SET " . implode(', ', $set) . " WHERE {$where}";
        $stmt = $this->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete($table, $where, $params = []) {
        $stmt = $this->prepare("DELETE FROM {$table} WHERE {$where}");
        return $stmt->execute($params);
    }
    
    /**
     * Execute a query and return result
     */
    public function query($sql) {
        return $this->connection->query($sql);
    }
    
    /**
     * Get last inserted ID
     */
    public function lastInsertId() {
        return $this->connection->lastInsertId();
    }
    
    /**
     * Begin a transaction
     */
    public function beginTransaction() {
        return $this->connection->beginTransaction();
    }
    
    /**
     * Commit a transaction
     */
    public function commit() {
        return $this->connection->commit();
    }
    
    /**
     * Rollback a transaction
     */
    public function rollback() {
        return $this->connection->rollback();
    }
    
    /**
     * Get the number of affected rows
     */
    public function rowCount() {
        return $this->connection->rowCount();
    }
    
    /**
     * Escape a string for safe SQL usage
     * (Only use if you can't use prepared statements)
     */
    public function escape($string) {
        return $this->connection->quote($string);
    }
    
    /**
     * Get PDO error info
     */
    public function errorInfo() {
        return $this->connection->errorInfo();
    }
    
    /**
     * Check if connection is active
     */
    public function isConnected() {
        return $this->connection !== null;
    }
    
    /**
     * Close the connection
     */
    public function close() {
        $this->connection = null;
        self::$instance = null;
    }
}

// ============================================
// HELPER FUNCTIONS FOR EASY DATABASE ACCESS
// ============================================

/**
 * Get database instance (shortcut function)
 */
function db() {
    return Database::getInstance();
}

/**
 * Execute a query and fetch all results
 */
function dbFetchAll($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Execute a query and fetch single row
 */
function dbFetchOne($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch();
}

/**
 * Execute a query and fetch single value
 */
function dbFetchValue($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

/**
 * Execute a query and return statement
 */
function dbExecute($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/**
 * Insert data and return last insert ID
 */
function dbInsert($table, $data) {
    $columns = array_keys($data);
    $placeholders = array_fill(0, count($columns), '?');
    
    $sql = "INSERT INTO {$table} (" . implode(', ', $columns) . ") 
            VALUES (" . implode(', ', $placeholders) . ")";
    
    $stmt = db()->prepare($sql);
    $stmt->execute(array_values($data));
    return db()->lastInsertId();
}

/**
 * Update data in a table
 */
function dbUpdate($table, $data, $where, $whereParams = []) {
    $set = [];
    $params = [];
    
    foreach ($data as $column => $value) {
        $set[] = "{$column} = ?";
        $params[] = $value;
    }
    
    // Add where params
    foreach ($whereParams as $param) {
        $params[] = $param;
    }
    
    $sql = "UPDATE {$table} SET " . implode(', ', $set) . " WHERE {$where}";
    
    $stmt = db()->prepare($sql);
    return $stmt->execute($params);
}

/**
 * Delete data from a table
 */
function dbDelete($table, $where, $params = []) {
    $sql = "DELETE FROM {$table} WHERE {$where}";
    $stmt = db()->prepare($sql);
    return $stmt->execute($params);
}

/**
 * Check if a record exists
 */
function dbExists($table, $where, $params = []) {
    $sql = "SELECT 1 FROM {$table} WHERE {$where} LIMIT 1";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() !== false;
}

/**
 * Get count of records
 */
function dbCount($table, $where = '', $params = []) {
    $sql = "SELECT COUNT(*) FROM {$table}";
    if ($where) {
        $sql .= " WHERE {$where}";
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Begin a database transaction
 */
function dbBeginTransaction() {
    return db()->beginTransaction();
}

/**
 * Commit a database transaction
 */
function dbCommit() {
    return db()->commit();
}

/**
 * Rollback a database transaction
 */
function dbRollback() {
    return db()->rollback();
}

/**
 * Get the last inserted ID
 */
function dbLastInsertId() {
    return db()->lastInsertId();
}

// ============================================
// DATABASE CONNECTION TEST (Development Only)
// ============================================
if (isDevelopment() && basename($_SERVER['PHP_SELF']) === 'database.php') {
    try {
        $db = Database::getInstance();
        $connection = $db->getConnection();
        echo " Database connection successful!<br>";
        echo "Connected to: " . $connection->getAttribute(PDO::ATTR_CONNECTION_STATUS);
    } catch (Exception $e) {
        echo " Database connection failed: " . $e->getMessage();
    }
}

// ============================================
// END OF DATABASE CONFIG
// ============================================
?>