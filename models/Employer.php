<?php
// models/Employer.php - Employer model

class Employer {
    private $db;
    private $employer_id;
    private $user_id;
    private $company_name;
    private $industry;
    private $contact_name;
    private $contact_email;
    private $contact_phone;
    private $website;
    private $address;
    private $consent_listed;
    private $added_by_admin_id;
    private $created_at;
    
    /**
     * Constructor
     */
    public function __construct($employerId = null) {
        $this->db = Database::getInstance();
        
        if ($employerId) {
            $this->load($employerId);
        }
    }
    
    /**
     * Load employer data by ID
     */
    public function load($employerId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM employers WHERE employer_id = ?",
            [$employerId]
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
        $this->employer_id = $data['employer_id'] ?? null;
        $this->user_id = $data['user_id'] ?? null;
        $this->company_name = $data['company_name'] ?? null;
        $this->industry = $data['industry'] ?? null;
        $this->contact_name = $data['contact_name'] ?? null;
        $this->contact_email = $data['contact_email'] ?? null;
        $this->contact_phone = $data['contact_phone'] ?? null;
        $this->website = $data['website'] ?? null;
        $this->address = $data['address'] ?? null;
        $this->consent_listed = $data['consent_listed'] ?? 0;
        $this->added_by_admin_id = $data['added_by_admin_id'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
    }
    
    /**
     * Create a new employer
     */
    public function create($data) {
        // Validate required fields
        $required = ['user_id', 'company_name', 'industry', 'contact_name', 'contact_email', 'contact_phone'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '{$field}' is required.");
            }
        }
        
        // Validate email
        if (!validateEmail($data['contact_email'])) {
            throw new Exception('Invalid email format.');
        }
        
        // Validate phone
        if (!validatePhone($data['contact_phone'])) {
            throw new Exception('Invalid phone number format.');
        }
        
        // Check if user already has an employer profile
        $existing = $this->db->fetchOne(
            "SELECT employer_id FROM employers WHERE user_id = ?",
            [$data['user_id']]
        );
        if ($existing) {
            throw new Exception('This user already has an employer profile.');
        }
        
        // Insert employer
        $employerId = $this->db->insert('employers', [
            'user_id' => $data['user_id'],
            'company_name' => $data['company_name'],
            'industry' => $data['industry'],
            'contact_name' => $data['contact_name'],
            'contact_email' => $data['contact_email'],
            'contact_phone' => $data['contact_phone'],
            'website' => $data['website'] ?? null,
            'address' => $data['address'] ?? null,
            'consent_listed' => isset($data['consent_listed']) ? (int)$data['consent_listed'] : 0,
            'added_by_admin_id' => $data['added_by_admin_id'] ?? null,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        if ($employerId) {
            $this->load($employerId);
            return $employerId;
        }
        
        return false;
    }
    
    /**
     * Update employer details
     */
    public function update($data) {
        if (!$this->employer_id) {
            throw new Exception('No employer loaded to update.');
        }
        
        // Validate email if provided
        if (isset($data['contact_email']) && !empty($data['contact_email'])) {
            if (!validateEmail($data['contact_email'])) {
                throw new Exception('Invalid email format.');
            }
        }
        
        // Validate phone if provided
        if (isset($data['contact_phone']) && !empty($data['contact_phone'])) {
            if (!validatePhone($data['contact_phone'])) {
                throw new Exception('Invalid phone number format.');
            }
        }
        
        // Prepare update data
        $updateData = [];
        $allowedFields = [
            'company_name', 'industry', 'contact_name', 'contact_email',
            'contact_phone', 'website', 'address', 'consent_listed'
        ];
        
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        
        if (empty($updateData)) {
            throw new Exception('No fields to update.');
        }
        
        // Update employer
        $result = $this->db->update(
            'employers',
            $updateData,
            'employer_id = ?',
            [$this->employer_id]
        );
        
        if ($result) {
            $this->load($this->employer_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Delete employer (soft delete)
     */
    public function delete() {
        if (!$this->employer_id) {
            throw new Exception('No employer loaded to delete.');
        }
        
        // Check if employer has active internships
        $activeInternships = $this->db->count(
            'internships',
            'employer_id = ? AND status IN ("pending", "in_progress") AND is_deleted = 0',
            [$this->employer_id]
        );
        
        if ($activeInternships > 0) {
            throw new Exception('Cannot delete employer with active internships. Please complete or reassign them first.');
        }
        
        // Soft delete user account
        $this->db->update(
            'users',
            [
                'is_deleted' => 1,
                'deleted_at' => date('Y-m-d H:i:s'),
                'status' => 'disabled'
            ],
            'user_id = ?',
            [$this->user_id]
        );
        
        // Log the action
        logAction(
            $_SESSION['user_id'] ?? null,
            'deleted_employer',
            'employer',
            $this->employer_id,
            "Deleted employer: {$this->company_name}"
        );
        
        return true;
    }
    
    /**
     * Get all students assigned to this employer
     */
    public function getStudents($status = null, $limit = null, $offset = 0) {
        if (!$this->employer_id) {
            return [];
        }
        
        $params = [$this->employer_id];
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
                    s.student_id, s.full_name, s.student_number, s.course, 
                    s.email, s.phone, s.resume_path,
                    f.faculty_name
             FROM internships i
             JOIN students s ON i.student_id = s.student_id
             JOIN faculties f ON s.faculty_id = f.faculty_id
             WHERE i.employer_id = ? AND i.is_deleted = 0
             {$statusFilter}
             ORDER BY s.full_name
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get all evaluations submitted by this employer
     */
    public function getEvaluations($status = null, $limit = null, $offset = 0) {
        if (!$this->employer_id) {
            return [];
        }
        
        $params = [$this->employer_id];
        $statusFilter = '';
        
        if ($status) {
            $statusFilter = " AND e.status = ?";
            $params[] = $status;
        }
        
        $limitClause = '';
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $this->db->fetchAll(
            "SELECT e.*, 
                    s.full_name as student_name, s.student_number,
                    i.title as internship_title
             FROM evaluations e
             JOIN students s ON e.student_id = s.student_id
             JOIN internships i ON e.internship_id = i.internship_id
             WHERE e.employer_id = ?
             {$statusFilter}
             ORDER BY e.submitted_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get employer statistics
     */
    public function getStats() {
        if (!$this->employer_id) {
            return [];
        }
        
        $stats = [];
        
        // Total students
        $stats['total_students'] = $this->db->count(
            'internships',
            'employer_id = ? AND is_deleted = 0',
            [$this->employer_id]
        );
        
        // Active students
        $stats['active_students'] = $this->db->count(
            'internships',
            'employer_id = ? AND status = "in_progress" AND is_deleted = 0',
            [$this->employer_id]
        );
        
        // Completed internships
        $stats['completed_internships'] = $this->db->count(
            'internships',
            'employer_id = ? AND status = "completed" AND is_deleted = 0',
            [$this->employer_id]
        );
        
        // Evaluations submitted
        $stats['evaluations_submitted'] = $this->db->count(
            'evaluations',
            'employer_id = ?',
            [$this->employer_id]
        );
        
        // Pending evaluations
        $stats['pending_evaluations'] = $this->db->count(
            'evaluations',
            'employer_id = ? AND status = "pending"',
            [$this->employer_id]
        );
        
        // Approved evaluations
        $stats['approved_evaluations'] = $this->db->count(
            'evaluations',
            'employer_id = ? AND status = "approved"',
            [$this->employer_id]
        );
        
        // Average evaluation score
        $stats['avg_score'] = $this->db->fetchValue(
            "SELECT AVG(overall_score) FROM evaluations 
             WHERE employer_id = ? AND status = 'approved'",
            [$this->employer_id]
        ) ?: 0;
        
        return $stats;
    }
    
    /**
     * Get all opportunities posted by this employer
     */
    public function getOpportunities($status = null, $limit = null, $offset = 0) {
        if (!$this->employer_id) {
            return [];
        }
        
        $params = [$this->employer_id];
        $statusFilter = '';
        
        if ($status) {
            $statusFilter = " AND status = ?";
            $params[] = $status;
        }
        
        $limitClause = '';
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $this->db->fetchAll(
            "SELECT o.*,
                    (SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) as assigned_count
             FROM internship_opportunities o
             WHERE o.employer_id = ?
             {$statusFilter}
             ORDER BY o.created_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Check if student is assigned to this employer
     */
    public function hasStudent($studentId) {
        if (!$this->employer_id) {
            return false;
        }
        
        $result = $this->db->fetchOne(
            "SELECT internship_id FROM internships 
             WHERE employer_id = ? AND student_id = ? AND is_deleted = 0",
            [$this->employer_id, $studentId]
        );
        
        return $result !== false;
    }
    
    /**
     * Check if employer has an active internship with student
     */
    public function hasActiveStudent($studentId) {
        if (!$this->employer_id) {
            return false;
        }
        
        $result = $this->db->fetchOne(
            "SELECT internship_id FROM internships 
             WHERE employer_id = ? AND student_id = ? AND status = 'in_progress' AND is_deleted = 0",
            [$this->employer_id, $studentId]
        );
        
        return $result !== false;
    }
    
    /**
     * Toggle consent to be listed on partner page
     */
    public function toggleConsent() {
        if (!$this->employer_id) {
            throw new Exception('No employer loaded.');
        }
        
        $newConsent = $this->consent_listed ? 0 : 1;
        
        $result = $this->db->update(
            'employers',
            ['consent_listed' => $newConsent],
            'employer_id = ?',
            [$this->employer_id]
        );
        
        if ($result) {
            $this->consent_listed = $newConsent;
            return true;
        }
        
        return false;
    }
    
    /**
     * Get all employers (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(company_name LIKE ? OR contact_name LIKE ? OR contact_email LIKE ? OR industry LIKE ?)";
            $searchParam = '%' . $filters['search'] . '%';
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
        }
        
        if (!empty($filters['industry'])) {
            $whereConditions[] = "industry = ?";
            $params[] = $filters['industry'];
        }
        
        if (!empty($filters['consent_listed'])) {
            $whereConditions[] = "consent_listed = ?";
            $params[] = $filters['consent_listed'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        $limitClause = '';
        if ($limit) {
            $limitClause = " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }
        
        return $db->fetchAll(
            "SELECT e.*, u.email, u.status as user_status
             FROM employers e
             JOIN users u ON e.user_id = u.user_id
             {$whereClause}
             ORDER BY e.company_name
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of employers (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(company_name LIKE ? OR contact_name LIKE ? OR contact_email LIKE ? OR industry LIKE ?)";
            $searchParam = '%' . $filters['search'] . '%';
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
        }
        
        if (!empty($filters['industry'])) {
            $whereConditions[] = "industry = ?";
            $params[] = $filters['industry'];
        }
        
        if (!empty($filters['consent_listed'])) {
            $whereConditions[] = "consent_listed = ?";
            $params[] = $filters['consent_listed'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM employers e
             JOIN users u ON e.user_id = u.user_id
             {$whereClause}",
            $params
        ) ?: 0;
    }
    
    /**
     * Get employers for partner page (consent_listed = 1)
     */
    public static function getPartners($limit = 12, $offset = 0) {
        return self::getAll(['consent_listed' => 1], $limit, $offset);
    }
    
    /**
     * Get count of partner employers
     */
    public static function getPartnersCount() {
        return self::getCount(['consent_listed' => 1]);
    }
    
    /**
     * Get all industries (for filter)
     */
    public static function getIndustries() {
        $db = Database::getInstance();
        
        return $db->fetchAll(
            "SELECT DISTINCT industry FROM employers WHERE industry IS NOT NULL AND industry != '' ORDER BY industry"
        );
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->employer_id; }
    public function getUserId() { return $this->user_id; }
    public function getCompanyName() { return $this->company_name; }
    public function getIndustry() { return $this->industry; }
    public function getContactName() { return $this->contact_name; }
    public function getContactEmail() { return $this->contact_email; }
    public function getContactPhone() { return $this->contact_phone; }
    public function getWebsite() { return $this->website; }
    public function getAddress() { return $this->address; }
    public function getConsentListed() { return $this->consent_listed; }
    public function getAddedByAdminId() { return $this->added_by_admin_id; }
    public function getCreatedAt() { return $this->created_at; }
    
    // ============================================
    // SETTERS
    // ============================================
    
    public function setCompanyName($value) { $this->company_name = $value; }
    public function setIndustry($value) { $this->industry = $value; }
    public function setContactName($value) { $this->contact_name = $value; }
    public function setContactEmail($value) { $this->contact_email = $value; }
    public function setContactPhone($value) { $this->contact_phone = $value; }
    public function setWebsite($value) { $this->website = $value; }
    public function setAddress($value) { $this->address = $value; }
    public function setConsentListed($value) { $this->consent_listed = (int)$value; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'employer_id' => $this->employer_id,
            'user_id' => $this->user_id,
            'company_name' => $this->company_name,
            'industry' => $this->industry,
            'contact_name' => $this->contact_name,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'website' => $this->website,
            'address' => $this->address,
            'consent_listed' => $this->consent_listed,
            'added_by_admin_id' => $this->added_by_admin_id,
            'created_at' => $this->created_at
        ];
    }
}
?>