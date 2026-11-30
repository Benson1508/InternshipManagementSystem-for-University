<?php
// models/Faculty.php - Faculty model

class Faculty {
    private $db;
    private $faculty_id;
    private $faculty_name;
    private $created_at;
    
    /**
     * Constructor
     */
    public function __construct($facultyId = null) {
        $this->db = Database::getInstance();
        
        if ($facultyId) {
            $this->load($facultyId);
        }
    }
    
    /**
     * Load faculty data by ID
     */
    public function load($facultyId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM faculties WHERE faculty_id = ?",
            [$facultyId]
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
        $this->faculty_id = $data['faculty_id'] ?? null;
        $this->faculty_name = $data['faculty_name'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
    }
    
    /**
     * Create a new faculty
     */
    public function create($data) {
        // Validate required fields
        if (empty($data['faculty_name'])) {
            throw new Exception('Faculty name is required.');
        }
        
        $facultyName = trim($data['faculty_name']);
        
        if (strlen($facultyName) < 3) {
            throw new Exception('Faculty name must be at least 3 characters long.');
        }
        
        // Check if faculty already exists
        $existing = $this->db->fetchOne(
            "SELECT faculty_id FROM faculties WHERE faculty_name = ?",
            [$facultyName]
        );
        if ($existing) {
            throw new Exception('A faculty with this name already exists.');
        }
        
        // Insert faculty
        $facultyId = $this->db->insert('faculties', [
            'faculty_name' => $facultyName,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        if ($facultyId) {
            $this->load($facultyId);
            return $facultyId;
        }
        
        return false;
    }
    
    /**
     * Update faculty
     */
    public function update($data) {
        if (!$this->faculty_id) {
            throw new Exception('No faculty loaded to update.');
        }
        
        if (empty($data['faculty_name'])) {
            throw new Exception('Faculty name is required.');
        }
        
        $facultyName = trim($data['faculty_name']);
        
        if (strlen($facultyName) < 3) {
            throw new Exception('Faculty name must be at least 3 characters long.');
        }
        
        // Check if faculty name already exists for another faculty
        $existing = $this->db->fetchOne(
            "SELECT faculty_id FROM faculties WHERE faculty_name = ? AND faculty_id != ?",
            [$facultyName, $this->faculty_id]
        );
        if ($existing) {
            throw new Exception('A faculty with this name already exists.');
        }
        
        // Update faculty
        $result = $this->db->update(
            'faculties',
            ['faculty_name' => $facultyName],
            'faculty_id = ?',
            [$this->faculty_id]
        );
        
        if ($result) {
            $this->load($this->faculty_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Delete faculty
     */
    public function delete() {
        if (!$this->faculty_id) {
            throw new Exception('No faculty loaded to delete.');
        }
        
        // Check if faculty has students
        $studentCount = $this->db->count(
            'students',
            'faculty_id = ?',
            [$this->faculty_id]
        );
        
        if ($studentCount > 0) {
            throw new Exception("Cannot delete faculty with {$studentCount} students assigned. Please reassign them first.");
        }
        
        // Check if faculty has faculty admins
        $adminCount = $this->db->count(
            'users',
            'faculty_id = ? AND role = "admin" AND admin_scope = "faculty" AND is_deleted = 0',
            [$this->faculty_id]
        );
        
        if ($adminCount > 0) {
            throw new Exception("Cannot delete faculty with {$adminCount} faculty admins assigned. Please reassign them first.");
        }
        
        // Delete faculty
        $result = $this->db->delete(
            'faculties',
            'faculty_id = ?',
            [$this->faculty_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'deleted_faculty',
                'faculty',
                $this->faculty_id,
                "Deleted faculty: {$this->faculty_name}"
            );
            return true;
        }
        
        return false;
    }
    
    /**
     * Get all students in this faculty
     */
    public function getStudents($limit = null, $offset = 0) {
        if (!$this->faculty_id) {
            return [];
        }
        
        $params = [$this->faculty_id];
        $limitClause = '';
        
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $this->db->fetchAll(
            "SELECT s.*, u.email, u.status as user_status
             FROM students s
             JOIN users u ON s.user_id = u.user_id
             WHERE s.faculty_id = ?
             ORDER BY s.full_name
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get count of students in this faculty
     */
    public function getStudentCount() {
        if (!$this->faculty_id) {
            return 0;
        }
        
        return $this->db->count(
            'students',
            'faculty_id = ?',
            [$this->faculty_id]
        );
    }
    
    /**
     * Get faculty admins for this faculty
     */
    public function getAdmins() {
        if (!$this->faculty_id) {
            return [];
        }
        
        return $this->db->fetchAll(
            "SELECT u.* 
             FROM users u
             WHERE u.faculty_id = ? AND u.role = 'admin' AND u.admin_scope = 'faculty' AND u.is_deleted = 0
             ORDER BY u.email",
            [$this->faculty_id]
        );
    }
    
    /**
     * Get count of faculty admins
     */
    public function getAdminCount() {
        if (!$this->faculty_id) {
            return 0;
        }
        
        return $this->db->count(
            'users',
            'faculty_id = ? AND role = "admin" AND admin_scope = "faculty" AND is_deleted = 0',
            [$this->faculty_id]
        );
    }
    
    /**
     * Get internships for students in this faculty
     */
    public function getInternships($status = null, $limit = null, $offset = 0) {
        if (!$this->faculty_id) {
            return [];
        }
        
        $params = [$this->faculty_id];
        $statusFilter = '';
        
        if ($status) {
            $statusFilter = " AND i.status = ?";
            $params[] = $status;
        }
        
        $limitClause = '';
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $this->db->fetchAll(
            "SELECT i.*, 
                    s.full_name as student_name, 
                    s.student_number,
                    e.company_name
             FROM internships i
             JOIN students s ON i.student_id = s.student_id
             JOIN employers e ON i.employer_id = e.employer_id
             WHERE s.faculty_id = ? AND i.is_deleted = 0
             {$statusFilter}
             ORDER BY i.created_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get faculty statistics
     */
    public function getStats() {
        if (!$this->faculty_id) {
            return [];
        }
        
        $stats = [];
        
        // Total students
        $stats['total_students'] = $this->getStudentCount();
        
        // Total faculty admins
        $stats['total_admins'] = $this->getAdminCount();
        
        // Active internships
        $stats['active_internships'] = $this->db->count(
            'internships i
             JOIN students s ON i.student_id = s.student_id',
            's.faculty_id = ? AND i.status = "in_progress" AND i.is_deleted = 0',
            [$this->faculty_id]
        );
        
        // Completed internships
        $stats['completed_internships'] = $this->db->count(
            'internships i
             JOIN students s ON i.student_id = s.student_id',
            's.faculty_id = ? AND i.status = "completed" AND i.is_deleted = 0',
            [$this->faculty_id]
        );
        
        // Pending evaluations
        $stats['pending_evaluations'] = $this->db->count(
            'evaluations e
             JOIN students s ON e.student_id = s.student_id',
            's.faculty_id = ? AND e.status = "pending"',
            [$this->faculty_id]
        );
        
        // Approved evaluations
        $stats['approved_evaluations'] = $this->db->count(
            'evaluations e
             JOIN students s ON e.student_id = s.student_id',
            's.faculty_id = ? AND e.status = "approved"',
            [$this->faculty_id]
        );
        
        // Average evaluation score
        $stats['avg_score'] = $this->db->fetchValue(
            "SELECT AVG(e.overall_score) 
             FROM evaluations e
             JOIN students s ON e.student_id = s.student_id
             WHERE s.faculty_id = ? AND e.status = 'approved'",
            [$this->faculty_id]
        ) ?: 0;
        
        return $stats;
    }
    
    /**
     * Get all faculties (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "faculty_name LIKE ?";
            $params[] = '%' . $filters['search'] . '%';
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        $limitClause = '';
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $db->fetchAll(
            "SELECT f.*,
                    (SELECT COUNT(*) FROM students s WHERE s.faculty_id = f.faculty_id) as student_count,
                    (SELECT COUNT(*) FROM users u WHERE u.faculty_id = f.faculty_id AND u.role = 'admin' AND u.admin_scope = 'faculty') as admin_count
             FROM faculties f
             {$whereClause}
             ORDER BY f.faculty_name
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of faculties (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "faculty_name LIKE ?";
            $params[] = '%' . $filters['search'] . '%';
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM faculties {$whereClause}",
            $params
        ) ?: 0;
    }
    
    /**
     * Get faculty options for dropdown (key-value pairs)
     */
    public static function getOptions() {
        $db = Database::getInstance();
        
        $faculties = $db->fetchAll(
            "SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name"
        );
        
        $options = [];
        foreach ($faculties as $faculty) {
            $options[$faculty['faculty_id']] = $faculty['faculty_name'];
        }
        
        return $options;
    }
    
    /**
     * Get faculty by name
     */
    public static function getByName($name) {
        $db = Database::getInstance();
        
        return $db->fetchOne(
            "SELECT * FROM faculties WHERE faculty_name = ?",
            [$name]
        );
    }
    
    /**
     * Check if faculty exists
     */
    public static function exists($facultyId) {
        $db = Database::getInstance();
        
        return $db->exists('faculties', 'faculty_id = ?', [$facultyId]);
    }
    
    /**
     * Check if faculty name exists
     */
    public static function nameExists($name, $excludeId = null) {
        $db = Database::getInstance();
        
        $where = 'faculty_name = ?';
        $params = [$name];
        
        if ($excludeId) {
            $where .= ' AND faculty_id != ?';
            $params[] = $excludeId;
        }
        
        return $db->exists('faculties', $where, $params);
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->faculty_id; }
    public function getName() { return $this->faculty_name; }
    public function getCreatedAt() { return $this->created_at; }
    
    // ============================================
    // SETTERS
    // ============================================
    
    public function setName($value) { $this->faculty_name = $value; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'faculty_id' => $this->faculty_id,
            'faculty_name' => $this->faculty_name,
            'created_at' => $this->created_at
        ];
    }
}
?>