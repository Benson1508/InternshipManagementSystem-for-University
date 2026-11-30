<?php
// models/User.php - User model

class User {
    private $db;
    private $user_id;
    private $email;
    private $password_hash;
    private $role;
    private $admin_scope;
    private $faculty_id;
    private $status;
    private $force_password_change;
    private $is_deleted;
    private $deleted_at;
    private $two_factor_enabled;
    private $two_factor_secret;
    private $created_at;
    private $created_by;
    
    /**
     * Constructor
     */
    public function __construct($userId = null) {
        $this->db = Database::getInstance();
        
        if ($userId) {
            $this->load($userId);
        }
    }
    
    /**
     * Load user data by ID
     */
    public function load($userId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM users WHERE user_id = ?",
            [$userId]
        );
        
        if ($data) {
            $this->hydrate($data);
            return true;
        }
        
        return false;
    }
    
    /**
     * Load user by email
     */
    public function loadByEmail($email) {
        $data = $this->db->fetchOne(
            "SELECT * FROM users WHERE email = ? AND is_deleted = 0",
            [$email]
        );
        
        if ($data) {
            $this->hydrate($data);
            return true;
        }
        
        return false;
    }
    
    /**
     * Hydrate object with data
     */
    public function hydrate($data) {
        $this->user_id = $data['user_id'] ?? null;
        $this->email = $data['email'] ?? null;
        $this->password_hash = $data['password_hash'] ?? null;
        $this->role = $data['role'] ?? null;
        $this->admin_scope = $data['admin_scope'] ?? null;
        $this->faculty_id = $data['faculty_id'] ?? null;
        $this->status = $data['status'] ?? null;
        $this->force_password_change = $data['force_password_change'] ?? 0;
        $this->is_deleted = $data['is_deleted'] ?? 0;
        $this->deleted_at = $data['deleted_at'] ?? null;
        $this->two_factor_enabled = $data['two_factor_enabled'] ?? 0;
        $this->two_factor_secret = $data['two_factor_secret'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
        $this->created_by = $data['created_by'] ?? null;
    }
    
    /**
     * Create a new user
     */
    public function create($data) {
        // Validate required fields
        $required = ['email', 'role'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '{$field}' is required.");
            }
        }
        
        // Validate email
        if (!validateEmail($data['email'])) {
            throw new Exception('Invalid email format.');
        }
        
        // Validate role
        $validRoles = ['admin', 'employer', 'student'];
        if (!in_array($data['role'], $validRoles)) {
            throw new Exception('Invalid role.');
        }
        
        // Check if email already exists
        $existing = $this->db->fetchOne(
            "SELECT user_id FROM users WHERE email = ? AND is_deleted = 0",
            [$data['email']]
        );
        if ($existing) {
            throw new Exception('A user with this email already exists.');
        }
        
        // Validate admin scope if role is admin
        if ($data['role'] === 'admin') {
            if (empty($data['admin_scope'])) {
                throw new Exception('Admin scope is required for admin users.');
            }
            if (!in_array($data['admin_scope'], ['main', 'faculty'])) {
                throw new Exception('Invalid admin scope.');
            }
            if ($data['admin_scope'] === 'faculty' && empty($data['faculty_id'])) {
                throw new Exception('Faculty ID is required for faculty admin.');
            }
        }
        
        // Generate password if not provided
        $password = $data['password'] ?? generateTempPassword();
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        // Prepare user data
        $userData = [
            'email' => $data['email'],
            'password_hash' => $hashedPassword,
            'role' => $data['role'],
            'status' => $data['status'] ?? 'active',
            'force_password_change' => isset($data['force_password_change']) ? (int)$data['force_password_change'] : 1,
            'created_at' => date('Y-m-d H:i:s'),
            'created_by' => $data['created_by'] ?? null
        ];
        
        // Add admin-specific fields
        if ($data['role'] === 'admin') {
            $userData['admin_scope'] = $data['admin_scope'];
            if ($data['admin_scope'] === 'faculty') {
                $userData['faculty_id'] = $data['faculty_id'];
            }
        }
        
        // Insert user
        $userId = $this->db->insert('users', $userData);
        
        if ($userId) {
            // Log the action
            logAction(
                $data['created_by'] ?? null,
                'created_user',
                'user',
                $userId,
                "Created {$data['role']} account with email: {$data['email']}"
            );
            
            $this->load($userId);
            return [
                'user_id' => $userId,
                'password' => $password
            ];
        }
        
        return false;
    }
    
    /**
     * Update user
     */
    public function update($data) {
        if (!$this->user_id) {
            throw new Exception('No user loaded to update.');
        }
        
        // Prepare update data
        $updateData = [];
        $allowedFields = ['email', 'status', 'role', 'admin_scope', 'faculty_id', 
                          'force_password_change', 'two_factor_enabled', 'two_factor_secret'];
        
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        
        // Validate email if provided
        if (isset($updateData['email'])) {
            if (!validateEmail($updateData['email'])) {
                throw new Exception('Invalid email format.');
            }
            
            // Check if email already exists for another user
            $existing = $this->db->fetchOne(
                "SELECT user_id FROM users WHERE email = ? AND user_id != ? AND is_deleted = 0",
                [$updateData['email'], $this->user_id]
            );
            if ($existing) {
                throw new Exception('A user with this email already exists.');
            }
        }
        
        // Validate role if provided
        if (isset($updateData['role'])) {
            $validRoles = ['admin', 'employer', 'student'];
            if (!in_array($updateData['role'], $validRoles)) {
                throw new Exception('Invalid role.');
            }
        }
        
        // Validate admin scope if provided
        if (isset($updateData['admin_scope'])) {
            if (!in_array($updateData['admin_scope'], ['main', 'faculty'])) {
                throw new Exception('Invalid admin scope.');
            }
            if ($updateData['admin_scope'] === 'faculty' && empty($updateData['faculty_id'])) {
                throw new Exception('Faculty ID is required for faculty admin.');
            }
        }
        
        if (empty($updateData)) {
            throw new Exception('No fields to update.');
        }
        
        // Update user
        $result = $this->db->update(
            'users',
            $updateData,
            'user_id = ?',
            [$this->user_id]
        );
        
        if ($result) {
            $this->load($this->user_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Change password
     */
    public function changePassword($newPassword) {
        if (!$this->user_id) {
            throw new Exception('No user loaded to change password.');
        }
        
        // Validate password strength
        $validation = validatePasswordStrength($newPassword);
        if (!$validation['valid']) {
            throw new Exception(implode(' ', $validation['errors']));
        }
        
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        
        $result = $this->db->update(
            'users',
            [
                'password_hash' => $hashedPassword,
                'force_password_change' => 0
            ],
            'user_id = ?',
            [$this->user_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? $this->user_id,
                'changed_password',
                'user',
                $this->user_id,
                'Password changed successfully'
            );
            
            $this->password_hash = $hashedPassword;
            $this->force_password_change = 0;
            return true;
        }
        
        return false;
    }
    
    /**
     * Verify password
     */
    public function verifyPassword($password) {
        if (!$this->user_id || !$this->password_hash) {
            return false;
        }
        
        return password_verify($password, $this->password_hash);
    }
    
    /**
     * Check if password needs rehash
     */
    public function needsRehash() {
        if (!$this->password_hash) {
            return false;
        }
        
        return password_needs_rehash($this->password_hash, PASSWORD_DEFAULT);
    }
    
    /**
     * Soft delete user
     */
    public function delete() {
        if (!$this->user_id) {
            throw new Exception('No user loaded to delete.');
        }
        
        // Prevent self-deletion
        if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $this->user_id) {
            throw new Exception('You cannot delete your own account.');
        }
        
        // Prevent deletion of last main admin
        if ($this->role === 'admin' && $this->admin_scope === 'main') {
            $mainAdminCount = $this->db->fetchValue(
                "SELECT COUNT(*) FROM users WHERE role = 'admin' AND admin_scope = 'main' AND is_deleted = 0 AND user_id != ?",
                [$this->user_id]
            );
            if ($mainAdminCount == 0) {
                throw new Exception('Cannot delete the last main administrator.');
            }
        }
        
        // Soft delete
        $result = $this->db->update(
            'users',
            [
                'is_deleted' => 1,
                'deleted_at' => date('Y-m-d H:i:s'),
                'status' => 'disabled'
            ],
            'user_id = ?',
            [$this->user_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'deleted_user',
                'user',
                $this->user_id,
                "Soft deleted user with email: {$this->email}"
            );
            
            $this->is_deleted = 1;
            $this->status = 'disabled';
            return true;
        }
        
        return false;
    }
    
    /**
     * Get user's role-specific details
     */
    public function getRoleDetails() {
        if (!$this->user_id) {
            return null;
        }
        
        $details = [];
        
        if ($this->role === 'student') {
            $details = $this->db->fetchOne(
                "SELECT * FROM students WHERE user_id = ?",
                [$this->user_id]
            );
        } elseif ($this->role === 'employer') {
            $details = $this->db->fetchOne(
                "SELECT * FROM employers WHERE user_id = ?",
                [$this->user_id]
            );
        } elseif ($this->role === 'admin') {
            $details = $this->toArray();
        }
        
        return $details;
    }
    
    /**
     * Get user's full details with role-specific data
     */
    public function getFullDetails() {
        if (!$this->user_id) {
            return null;
        }
        
        $userData = $this->toArray();
        $roleData = $this->getRoleDetails();
        
        if ($roleData) {
            unset($roleData['user_id']);
            $userData = array_merge($userData, $roleData);
        }
        
        // Add faculty name if applicable
        if ($this->faculty_id) {
            $faculty = $this->db->fetchOne(
                "SELECT faculty_name FROM faculties WHERE faculty_id = ?",
                [$this->faculty_id]
            );
            if ($faculty) {
                $userData['faculty_name'] = $faculty['faculty_name'];
            }
        }
        
        return $userData;
    }
    
    /**
     * Check if user has a specific permission
     */
    public function hasPermission($permission) {
        if (!$this->user_id) {
            return false;
        }
        
        // Main admin has all permissions
        if ($this->role === 'admin' && $this->admin_scope === 'main') {
            return true;
        }
        
        // Define permissions by role and scope
        $permissions = [
            'admin' => [
                'main' => [
                    'view_all_users', 'manage_users', 'manage_faculties',
                    'manage_site_settings', 'view_all_data', 'export_data',
                    'approve_all_evaluations', 'approve_all_reports'
                ],
                'faculty' => [
                    'view_faculty_users', 'manage_faculty_students',
                    'view_faculty_data', 'approve_faculty_evaluations',
                    'approve_faculty_reports'
                ]
            ],
            'employer' => [
                'view_assigned_students', 'submit_evaluations',
                'view_evaluation_history'
            ],
            'student' => [
                'view_own_profile', 'view_own_internships',
                'submit_reports', 'view_own_evaluation'
            ]
        ];
        
        $rolePermissions = $permissions[$this->role] ?? [];
        
        if ($this->role === 'admin') {
            $scopePermissions = $rolePermissions[$this->admin_scope] ?? [];
            return in_array($permission, $scopePermissions);
        }
        
        return in_array($permission, $rolePermissions);
    }
    
    /**
     * Get user's dashboard URL
     */
    public function getDashboardUrl() {
        if (!$this->user_id) {
            return null;
        }
        
        $baseUrl = BASE_URL . '/public/';
        
        switch ($this->role) {
            case 'admin':
                return $baseUrl . 'admin/dashboard.php';
            case 'employer':
                return $baseUrl . 'employer/dashboard.php';
            case 'student':
                return $baseUrl . 'student/dashboard.php';
            default:
                return $baseUrl . 'index.php';
        }
    }
    
    /**
     * Get all users (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["u.is_deleted = 0"];
        $params = [];
        
        if (!empty($filters['role'])) {
            $whereConditions[] = "u.role = ?";
            $params[] = $filters['role'];
        }
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "u.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "u.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(u.email LIKE ? OR 
                                  EXISTS (SELECT 1 FROM students s WHERE s.user_id = u.user_id AND (s.full_name LIKE ? OR s.student_number LIKE ?)) OR
                                  EXISTS (SELECT 1 FROM employers e WHERE e.user_id = u.user_id AND (e.company_name LIKE ? OR e.contact_name LIKE ?)))";
            $searchParam = '%' . $filters['search'] . '%';
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        $limitClause = '';
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $db->fetchAll(
            "SELECT u.*,
                    s.full_name as student_name,
                    s.student_number,
                    e.company_name,
                    e.contact_name as employer_contact
             FROM users u
             LEFT JOIN students s ON u.user_id = s.user_id
             LEFT JOIN employers e ON u.user_id = e.user_id
             {$whereClause}
             ORDER BY u.created_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of users (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["is_deleted = 0"];
        $params = [];
        
        if (!empty($filters['role'])) {
            $whereConditions[] = "role = ?";
            $params[] = $filters['role'];
        }
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM users {$whereClause}",
            $params
        ) ?: 0;
    }
    
    /**
     * Get users by role (static method)
     */
    public static function getByRole($role, $limit = null, $offset = 0) {
        return self::getAll(['role' => $role], $limit, $offset);
    }
    
    /**
     * Get main admins (static method)
     */
    public static function getMainAdmins() {
        $db = Database::getInstance();
        
        return $db->fetchAll(
            "SELECT * FROM users WHERE role = 'admin' AND admin_scope = 'main' AND is_deleted = 0 AND status = 'active'"
        );
    }
    
    /**
     * Get faculty admins (static method)
     */
    public static function getFacultyAdmins($facultyId = null) {
        $db = Database::getInstance();
        
        $params = [];
        $facultyFilter = '';
        
        if ($facultyId) {
            $facultyFilter = " AND faculty_id = ?";
            $params[] = $facultyId;
        }
        
        return $db->fetchAll(
            "SELECT * FROM users WHERE role = 'admin' AND admin_scope = 'faculty' AND is_deleted = 0 AND status = 'active' {$facultyFilter}",
            $params
        );
    }
    
    /**
     * Get role counts for dashboard (static method)
     */
    public static function getRoleCounts() {
        $db = Database::getInstance();
        
        return [
            'admin' => $db->count('users', 'role = "admin" AND is_deleted = 0'),
            'employer' => $db->count('users', 'role = "employer" AND is_deleted = 0'),
            'student' => $db->count('users', 'role = "student" AND is_deleted = 0')
        ];
    }
    
    /**
     * Get status counts (static method)
     */
    public static function getStatusCounts() {
        $db = Database::getInstance();
        
        return [
            'active' => $db->count('users', 'status = "active" AND is_deleted = 0'),
            'disabled' => $db->count('users', 'status = "disabled" AND is_deleted = 0')
        ];
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->user_id; }
    public function getEmail() { return $this->email; }
    public function getRole() { return $this->role; }
    public function getAdminScope() { return $this->admin_scope; }
    public function getFacultyId() { return $this->faculty_id; }
    public function getStatus() { return $this->status; }
    public function getForcePasswordChange() { return $this->force_password_change; }
    public function getIsDeleted() { return $this->is_deleted; }
    public function getDeletedAt() { return $this->deleted_at; }
    public function getTwoFactorEnabled() { return $this->two_factor_enabled; }
    public function getCreatedAt() { return $this->created_at; }
    public function getCreatedBy() { return $this->created_by; }
    
    // ============================================
    // SETTERS
    // ============================================
    
    public function setEmail($value) { $this->email = $value; }
    public function setStatus($value) { $this->status = $value; }
    public function setForcePasswordChange($value) { $this->force_password_change = (int)$value; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'user_id' => $this->user_id,
            'email' => $this->email,
            'role' => $this->role,
            'admin_scope' => $this->admin_scope,
            'faculty_id' => $this->faculty_id,
            'status' => $this->status,
            'force_password_change' => $this->force_password_change,
            'is_deleted' => $this->is_deleted,
            'deleted_at' => $this->deleted_at,
            'two_factor_enabled' => $this->two_factor_enabled,
            'two_factor_secret' => $this->two_factor_secret,
            'created_at' => $this->created_at,
            'created_by' => $this->created_by
        ];
    }
}
?>