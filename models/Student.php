<?php
// models/Student.php - Student model

class Student {
    private $db;
    private $student_id;
    private $user_id;
    private $student_number;
    private $registration_number;
    private $full_name;
    private $course;
    private $faculty_id;
    private $phone;
    private $email;
    private $resume_path;
    private $created_at;
    
    /**
     * Constructor
     */
    public function __construct($studentId = null) {
        $this->db = Database::getInstance();
        
        if ($studentId) {
            $this->load($studentId);
        }
    }
    
    /**
     * Load student data by ID
     */
    public function load($studentId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM students WHERE student_id = ?",
            [$studentId]
        );
        
        if ($data) {
            $this->hydrate($data);
            return true;
        }
        
        return false;
    }
    
    /**
     * Load student by user ID
     */
    public function loadByUserId($userId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM students WHERE user_id = ?",
            [$userId]
        );
        
        if ($data) {
            $this->hydrate($data);
            return true;
        }
        
        return false;
    }
    
    /**
     * Load student by student number
     */
    public function loadByStudentNumber($studentNumber) {
        $data = $this->db->fetchOne(
            "SELECT * FROM students WHERE student_number = ?",
            [$studentNumber]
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
        $this->student_id = $data['student_id'] ?? null;
        $this->user_id = $data['user_id'] ?? null;
        $this->student_number = $data['student_number'] ?? null;
        $this->registration_number = $data['registration_number'] ?? null;
        $this->full_name = $data['full_name'] ?? null;
        $this->course = $data['course'] ?? null;
        $this->faculty_id = $data['faculty_id'] ?? null;
        $this->phone = $data['phone'] ?? null;
        $this->email = $data['email'] ?? null;
        $this->resume_path = $data['resume_path'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
    }
    
    /**
     * Create a new student
     */
    public function create($data) {
        // Validate required fields
        $required = ['user_id', 'student_number', 'registration_number', 'full_name', 
                     'course', 'faculty_id', 'phone', 'email'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '{$field}' is required.");
            }
        }
        
        // Validate student number
        if (!validateStudentNumber($data['student_number'])) {
            throw new Exception('Student number must be exactly 10 digits.');
        }
        
        // Validate registration number
        if (!validateRegistrationNumber($data['registration_number'])) {
            throw new Exception('Invalid registration number format.');
        }
        
        // Validate email
        if (!validateEmail($data['email'])) {
            throw new Exception('Invalid email format.');
        }
        
        // Validate phone
        if (!validatePhone($data['phone'])) {
            throw new Exception('Invalid phone number format.');
        }
        
        // Check if student number already exists
        $existing = $this->db->fetchOne(
            "SELECT student_id FROM students WHERE student_number = ?",
            [$data['student_number']]
        );
        if ($existing) {
            throw new Exception('A student with this student number already exists.');
        }
        
        // Check if registration number already exists
        $existing = $this->db->fetchOne(
            "SELECT student_id FROM students WHERE registration_number = ?",
            [$data['registration_number']]
        );
        if ($existing) {
            throw new Exception('A student with this registration number already exists.');
        }
        
        // Check if user already has a student profile
        $existing = $this->db->fetchOne(
            "SELECT student_id FROM students WHERE user_id = ?",
            [$data['user_id']]
        );
        if ($existing) {
            throw new Exception('This user already has a student profile.');
        }
        
        // Check if faculty exists
        $faculty = $this->db->fetchOne(
            "SELECT faculty_id FROM faculties WHERE faculty_id = ?",
            [$data['faculty_id']]
        );
        if (!$faculty) {
            throw new Exception('Invalid faculty.');
        }
        
        // Insert student
        $studentId = $this->db->insert('students', [
            'user_id' => $data['user_id'],
            'student_number' => $data['student_number'],
            'registration_number' => $data['registration_number'],
            'full_name' => $data['full_name'],
            'course' => $data['course'],
            'faculty_id' => $data['faculty_id'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'resume_path' => $data['resume_path'] ?? null,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        if ($studentId) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'created_student',
                'student',
                $studentId,
                "Created student: {$data['full_name']} ({$data['student_number']})"
            );
            
            $this->load($studentId);
            return $studentId;
        }
        
        return false;
    }
    
    /**
     * Update student profile
     */
    public function update($data) {
        if (!$this->student_id) {
            throw new Exception('No student loaded to update.');
        }
        
        // Prepare update data
        $updateData = [];
        $allowedFields = ['full_name', 'course', 'faculty_id', 'phone', 'email', 'resume_path'];
        
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        
        // Validate email if provided
        if (isset($updateData['email']) && !validateEmail($updateData['email'])) {
            throw new Exception('Invalid email format.');
        }
        
        // Validate phone if provided
        if (isset($updateData['phone']) && !validatePhone($updateData['phone'])) {
            throw new Exception('Invalid phone number format.');
        }
        
        // Validate faculty if provided
        if (isset($updateData['faculty_id'])) {
            $faculty = $this->db->fetchOne(
                "SELECT faculty_id FROM faculties WHERE faculty_id = ?",
                [$updateData['faculty_id']]
            );
            if (!$faculty) {
                throw new Exception('Invalid faculty.');
            }
        }
        
        // Check if email already exists for another user
        if (isset($updateData['email']) && $updateData['email'] !== $this->email) {
            $existing = $this->db->fetchOne(
                "SELECT student_id FROM students WHERE email = ? AND student_id != ?",
                [$updateData['email'], $this->student_id]
            );
            if ($existing) {
                throw new Exception('Another student is using this email.');
            }
        }
        
        if (empty($updateData)) {
            throw new Exception('No fields to update.');
        }
        
        // Update student
        $result = $this->db->update(
            'students',
            $updateData,
            'student_id = ?',
            [$this->student_id]
        );
        
        if ($result) {
            $this->load($this->student_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Upload resume
     */
    public function uploadResume($file) {
        if (!$this->student_id) {
            throw new Exception('No student loaded to upload resume.');
        }
        
        // Validate file
        $errors = validateFileUpload($file);
        if (!empty($errors)) {
            throw new Exception(implode(' ', $errors));
        }
        
        // Upload file
        $uploadResult = uploadFile($file, RESUME_UPLOAD_PATH, $this->student_number);
        
        if (!$uploadResult['success']) {
            throw new Exception(implode(' ', $uploadResult['errors']));
        }
        
        // Delete old resume if exists
        if ($this->resume_path) {
            $oldPath = RESUME_UPLOAD_PATH . '/' . $this->resume_path;
            if (file_exists($oldPath)) {
                unlink($oldPath);
            }
        }
        
        // Update student record
        $result = $this->db->update(
            'students',
            ['resume_path' => $uploadResult['filename']],
            'student_id = ?',
            [$this->student_id]
        );
        
        if ($result) {
            $this->resume_path = $uploadResult['filename'];
            
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'uploaded_resume',
                'student',
                $this->student_id,
                "Uploaded resume: {$uploadResult['filename']}"
            );
            
            return $uploadResult['filename'];
        }
        
        return false;
    }
    
    /**
     * Delete resume
     */
    public function deleteResume() {
        if (!$this->student_id) {
            throw new Exception('No student loaded to delete resume.');
        }
        
        if (!$this->resume_path) {
            return true; // No resume to delete
        }
        
        // Delete file from server
        $filePath = RESUME_UPLOAD_PATH . '/' . $this->resume_path;
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        
        // Update student record
        $result = $this->db->update(
            'students',
            ['resume_path' => null],
            'student_id = ?',
            [$this->student_id]
        );
        
        if ($result) {
            $this->resume_path = null;
            
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'deleted_resume',
                'student',
                $this->student_id,
                "Deleted resume"
            );
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Get student with user and faculty details
     */
    public function getFullDetails() {
        if (!$this->student_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT s.*, 
                    u.email, 
                    u.status as user_status, 
                    u.force_password_change,
                    f.faculty_name
             FROM students s
             JOIN users u ON s.user_id = u.user_id
             JOIN faculties f ON s.faculty_id = f.faculty_id
             WHERE s.student_id = ?",
            [$this->student_id]
        );
    }
    
    /**
     * Get all internships for this student
     */
    public function getInternships($status = null, $limit = null, $offset = 0) {
        if (!$this->student_id) {
            return [];
        }
        
        $params = [$this->student_id];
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
            "SELECT i.*, e.company_name, e.contact_name as employer_contact
             FROM internships i
             JOIN employers e ON i.employer_id = e.employer_id
             WHERE i.student_id = ? AND i.is_deleted = 0
             {$statusFilter}
             ORDER BY i.created_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get active internship for this student
     */
    public function getActiveInternship() {
        if (!$this->student_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT i.*, e.company_name, e.contact_name as employer_contact,
                    e.contact_email as employer_email, e.contact_phone as employer_phone
             FROM internships i
             JOIN employers e ON i.employer_id = e.employer_id
             WHERE i.student_id = ? AND i.status = 'in_progress' AND i.is_deleted = 0",
            [$this->student_id]
        );
    }
    
    /**
     * Get pending internship for this student
     */
    public function getPendingInternship() {
        if (!$this->student_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT i.*, e.company_name, e.contact_name as employer_contact,
                    e.contact_email as employer_phone
             FROM internships i
             JOIN employers e ON i.employer_id = e.employer_id
             WHERE i.student_id = ? AND i.status = 'pending' AND i.is_deleted = 0",
            [$this->student_id]
        );
    }
    
    /**
     * Get completed internships
     */
    public function getCompletedInternships($limit = null) {
        return $this->getInternships('completed', $limit);
    }
    
    /**
     * Get all reports for this student
     */
    public function getReports($status = null, $limit = null, $offset = 0) {
        if (!$this->student_id) {
            return [];
        }
        
        $params = [$this->student_id];
        $statusFilter = '';
        
        if ($status) {
            $statusFilter = " AND r.status = ?";
            $params[] = $status;
        }
        
        $limitClause = '';
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $this->db->fetchAll(
            "SELECT r.*, i.title as internship_title
             FROM internship_reports r
             JOIN internships i ON r.internship_id = i.internship_id
             WHERE r.student_id = ?
             {$statusFilter}
             ORDER BY r.submission_date DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get evaluation for this student
     */
    public function getEvaluation() {
        if (!$this->student_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT e.*, i.title as internship_title, emp.company_name
             FROM evaluations e
             JOIN internships i ON e.internship_id = i.internship_id
             JOIN employers emp ON e.employer_id = emp.employer_id
             WHERE e.student_id = ? 
             ORDER BY e.submitted_at DESC 
             LIMIT 1",
            [$this->student_id]
        );
    }
    
    /**
     * Get student statistics
     */
    public function getStats() {
        if (!$this->student_id) {
            return [];
        }
        
        $stats = [];
        
        // Total internships
        $stats['total_internships'] = $this->db->count(
            'internships',
            'student_id = ? AND is_deleted = 0',
            [$this->student_id]
        );
        
        // Active internships
        $stats['active_internships'] = $this->db->count(
            'internships',
            'student_id = ? AND status = "in_progress" AND is_deleted = 0',
            [$this->student_id]
        );
        
        // Completed internships
        $stats['completed_internships'] = $this->db->count(
            'internships',
            'student_id = ? AND status = "completed" AND is_deleted = 0',
            [$this->student_id]
        );
        
        // Pending internships
        $stats['pending_internships'] = $this->db->count(
            'internships',
            'student_id = ? AND status = "pending" AND is_deleted = 0',
            [$this->student_id]
        );
        
        // Total reports
        $stats['total_reports'] = $this->db->count(
            'internship_reports',
            'student_id = ?',
            [$this->student_id]
        );
        
        // Pending evaluations
        $stats['pending_evaluations'] = $this->db->count(
            'evaluations',
            'student_id = ? AND status = "pending"',
            [$this->student_id]
        );
        
        // Approved evaluations
        $stats['approved_evaluations'] = $this->db->count(
            'evaluations',
            'student_id = ? AND status = "approved"',
            [$this->student_id]
        );
        
        return $stats;
    }
    
    /**
     * Check if student has active internship
     */
    public function hasActiveInternship() {
        $internship = $this->getActiveInternship();
        return $internship !== false && $internship !== null;
    }
    
    /**
     * Check if student has pending internship
     */
    public function hasPendingInternship() {
        $internship = $this->getPendingInternship();
        return $internship !== false && $internship !== null;
    }
    
    /**
     * Check if student can apply for new internship
     */
    public function canApply() {
        return !$this->hasActiveInternship() && !$this->hasPendingInternship();
    }
    
    /**
     * Get all students (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "s.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "u.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['course'])) {
            $whereConditions[] = "s.course LIKE ?";
            $params[] = '%' . $filters['course'] . '%';
        }
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ? OR s.email LIKE ?)";
            $searchParam = '%' . $filters['search'] . '%';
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
            "SELECT s.*, 
                    f.faculty_name,
                    u.email, 
                    u.status as user_status,
                    u.force_password_change,
                    (SELECT COUNT(*) FROM internships i WHERE i.student_id = s.student_id AND i.is_deleted = 0 AND i.status IN ('pending', 'in_progress')) as active_internship_count,
                    (SELECT COUNT(*) FROM internships i WHERE i.student_id = s.student_id AND i.is_deleted = 0 AND i.status = 'completed') as completed_internship_count
             FROM students s
             JOIN faculties f ON s.faculty_id = f.faculty_id
             JOIN users u ON s.user_id = u.user_id
             {$whereClause}
             ORDER BY s.full_name
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of students (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "s.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "u.status = ?";
            $params[] = $filters['status'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM students s
             JOIN users u ON s.user_id = u.user_id
             {$whereClause}",
            $params
        ) ?: 0;
    }
    
    /**
     * Get courses for filter dropdown
     */
    public static function getCourses() {
        $db = Database::getInstance();
        
        return $db->fetchAll(
            "SELECT DISTINCT course FROM students ORDER BY course"
        );
    }
    
    /**
     * Search students by name or number
     */
    public static function search($query, $limit = 20) {
        $db = Database::getInstance();
        
        $searchParam = '%' . $query . '%';
        
        return $db->fetchAll(
            "SELECT s.*, f.faculty_name
             FROM students s
             JOIN faculties f ON s.faculty_id = f.faculty_id
             WHERE s.full_name LIKE ? OR s.student_number LIKE ?
             ORDER BY s.full_name
             LIMIT ?",
            [$searchParam, $searchParam, $limit]
        );
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->student_id; }
    public function getUserId() { return $this->user_id; }
    public function getStudentNumber() { return $this->student_number; }
    public function getRegistrationNumber() { return $this->registration_number; }
    public function getFullName() { return $this->full_name; }
    public function getCourse() { return $this->course; }
    public function getFacultyId() { return $this->faculty_id; }
    public function getPhone() { return $this->phone; }
    public function getEmail() { return $this->email; }
    public function getResumePath() { return $this->resume_path; }
    public function getCreatedAt() { return $this->created_at; }
    
    // ============================================
    // SETTERS
    // ============================================
    
    public function setFullName($value) { $this->full_name = $value; }
    public function setCourse($value) { $this->course = $value; }
    public function setFacultyId($value) { $this->faculty_id = $value; }
    public function setPhone($value) { $this->phone = $value; }
    public function setEmail($value) { $this->email = $value; }
    public function setResumePath($value) { $this->resume_path = $value; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'student_id' => $this->student_id,
            'user_id' => $this->user_id,
            'student_number' => $this->student_number,
            'registration_number' => $this->registration_number,
            'full_name' => $this->full_name,
            'course' => $this->course,
            'faculty_id' => $this->faculty_id,
            'phone' => $this->phone,
            'email' => $this->email,
            'resume_path' => $this->resume_path,
            'created_at' => $this->created_at
        ];
    }
}
?>