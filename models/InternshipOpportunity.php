<?php
// models/InternshipOpportunity.php - Internship Opportunity model

class InternshipOpportunity {
    private $db;
    private $opportunity_id;
    private $employer_id;
    private $title;
    private $description;
    private $slots_available;
    private $academic_year;
    private $status;
    private $posted_by;
    private $created_at;
    
    /**
     * Constructor
     */
    public function __construct($opportunityId = null) {
        $this->db = Database::getInstance();
        
        if ($opportunityId) {
            $this->load($opportunityId);
        }
    }
    
    /**
     * Load opportunity data by ID
     */
    public function load($opportunityId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM internship_opportunities WHERE opportunity_id = ?",
            [$opportunityId]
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
        $this->opportunity_id = $data['opportunity_id'] ?? null;
        $this->employer_id = $data['employer_id'] ?? null;
        $this->title = $data['title'] ?? null;
        $this->description = $data['description'] ?? null;
        $this->slots_available = $data['slots_available'] ?? null;
        $this->academic_year = $data['academic_year'] ?? null;
        $this->status = $data['status'] ?? null;
        $this->posted_by = $data['posted_by'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
    }
    
    /**
     * Create a new opportunity
     */
    public function create($data) {
        // Validate required fields
        $required = ['employer_id', 'title', 'description', 'slots_available', 'academic_year'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '{$field}' is required.");
            }
        }
        
        // Validate slots
        $slots = (int)$data['slots_available'];
        if ($slots < 1) {
            throw new Exception('At least 1 slot must be available.');
        }
        if ($slots > 100) {
            throw new Exception('Maximum 100 slots allowed.');
        }
        
        // Validate title length
        if (strlen($data['title']) < 3) {
            throw new Exception('Title must be at least 3 characters long.');
        }
        
        // Validate description length
        if (strlen($data['description']) < 20) {
            throw new Exception('Description must be at least 20 characters long.');
        }
        
        // Check if employer exists
        $employer = $this->db->fetchOne(
            "SELECT employer_id FROM employers WHERE employer_id = ?",
            [$data['employer_id']]
        );
        if (!$employer) {
            throw new Exception('Invalid employer.');
        }
        
        // Insert opportunity
        $opportunityId = $this->db->insert('internship_opportunities', [
            'employer_id' => $data['employer_id'],
            'title' => $data['title'],
            'description' => $data['description'],
            'slots_available' => $slots,
            'academic_year' => $data['academic_year'],
            'status' => $data['status'] ?? 'open',
            'posted_by' => $data['posted_by'] ?? $_SESSION['user_id'] ?? null,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        if ($opportunityId) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'created_opportunity',
                'opportunity',
                $opportunityId,
                "Posted opportunity: {$data['title']} for employer ID: {$data['employer_id']} ({$slots} slots)"
            );
            
            $this->load($opportunityId);
            return $opportunityId;
        }
        
        return false;
    }
    
    /**
     * Update opportunity
     */
    public function update($data) {
        if (!$this->opportunity_id) {
            throw new Exception('No opportunity loaded to update.');
        }
        
        // Prepare update data
        $updateData = [];
        $allowedFields = ['title', 'description', 'slots_available', 'academic_year', 'status'];
        
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        
        // Validate slots if provided
        if (isset($updateData['slots_available'])) {
            $slots = (int)$updateData['slots_available'];
            if ($slots < 0) {
                throw new Exception('Slots cannot be negative.');
            }
            if ($slots > 100) {
                throw new Exception('Maximum 100 slots allowed.');
            }
            
            // Check if slots is less than already assigned
            $assignedCount = $this->db->count(
                'internships',
                'opportunity_id = ? AND is_deleted = 0',
                [$this->opportunity_id]
            );
            if ($slots < $assignedCount) {
                throw new Exception("Cannot reduce slots below the current assigned count ({$assignedCount}).");
            }
        }
        
        // Validate title if provided
        if (isset($updateData['title']) && strlen($updateData['title']) < 3) {
            throw new Exception('Title must be at least 3 characters long.');
        }
        
        // Validate description if provided
        if (isset($updateData['description']) && strlen($updateData['description']) < 20) {
            throw new Exception('Description must be at least 20 characters long.');
        }
        
        // Validate status if provided
        if (isset($updateData['status']) && !in_array($updateData['status'], ['open', 'closed'])) {
            throw new Exception('Invalid status.');
        }
        
        if (empty($updateData)) {
            throw new Exception('No fields to update.');
        }
        
        // Update opportunity
        $result = $this->db->update(
            'internship_opportunities',
            $updateData,
            'opportunity_id = ?',
            [$this->opportunity_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'updated_opportunity',
                'opportunity',
                $this->opportunity_id,
                "Updated opportunity: {$this->title}"
            );
            
            $this->load($this->opportunity_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Toggle opportunity status (open/close)
     */
    public function toggleStatus() {
        if (!$this->opportunity_id) {
            throw new Exception('No opportunity loaded.');
        }
        
        $newStatus = $this->status === 'open' ? 'closed' : 'open';
        
        $result = $this->db->update(
            'internship_opportunities',
            ['status' => $newStatus],
            'opportunity_id = ?',
            [$this->opportunity_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'toggled_opportunity_status',
                'opportunity',
                $this->opportunity_id,
                "Changed status from {$this->status} to {$newStatus}"
            );
            
            $this->status = $newStatus;
            return true;
        }
        
        return false;
    }
    
    /**
     * Delete opportunity
     */
    public function delete() {
        if (!$this->opportunity_id) {
            throw new Exception('No opportunity loaded to delete.');
        }
        
        // Check if opportunity has assigned internships
        $assignedCount = $this->db->count(
            'internships',
            'opportunity_id = ? AND is_deleted = 0',
            [$this->opportunity_id]
        );
        
        if ($assignedCount > 0) {
            throw new Exception("Cannot delete opportunity with {$assignedCount} assigned internships. Please remove them first.");
        }
        
        // Delete opportunity
        $result = $this->db->delete(
            'internship_opportunities',
            'opportunity_id = ?',
            [$this->opportunity_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'deleted_opportunity',
                'opportunity',
                $this->opportunity_id,
                "Deleted opportunity: {$this->title}"
            );
            return true;
        }
        
        return false;
    }
    
    /**
     * Get opportunity with employer details
     */
    public function getFullDetails() {
        if (!$this->opportunity_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT o.*, 
                    e.company_name,
                    e.industry,
                    e.contact_name as employer_contact,
                    e.contact_email as employer_email,
                    u.email as posted_by_email,
                    (SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) as assigned_count
             FROM internship_opportunities o
             JOIN employers e ON o.employer_id = e.employer_id
             JOIN users u ON o.posted_by = u.user_id
             WHERE o.opportunity_id = ?",
            [$this->opportunity_id]
        );
    }
    
    /**
     * Get available slots
     */
    public function getAvailableSlots() {
        if (!$this->opportunity_id) {
            return 0;
        }
        
        $assignedCount = $this->db->count(
            'internships',
            'opportunity_id = ? AND is_deleted = 0',
            [$this->opportunity_id]
        );
        
        return $this->slots_available - $assignedCount;
    }
    
    /**
     * Check if opportunity has available slots
     */
    public function hasAvailableSlots() {
        return $this->getAvailableSlots() > 0;
    }
    
    /**
     * Check if opportunity is open
     */
    public function isOpen() {
        return $this->status === 'open' && $this->hasAvailableSlots();
    }
    
    /**
     * Get assigned internships
     */
    public function getAssignedInternships() {
        if (!$this->opportunity_id) {
            return [];
        }
        
        return $this->db->fetchAll(
            "SELECT i.*, 
                    s.full_name as student_name,
                    s.student_number,
                    s.course
             FROM internships i
             JOIN students s ON i.student_id = s.student_id
             WHERE i.opportunity_id = ? AND i.is_deleted = 0
             ORDER BY i.created_at DESC",
            [$this->opportunity_id]
        );
    }
    
    /**
     * Get all opportunities (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "o.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['employer_id'])) {
            $whereConditions[] = "o.employer_id = ?";
            $params[] = $filters['employer_id'];
        }
        
        if (!empty($filters['academic_year'])) {
            $whereConditions[] = "o.academic_year = ?";
            $params[] = $filters['academic_year'];
        }
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(o.title LIKE ? OR e.company_name LIKE ?)";
            $searchParam = '%' . $filters['search'] . '%';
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
            "SELECT o.*, 
                    e.company_name,
                    e.industry,
                    e.contact_name as employer_contact,
                    u.email as posted_by_email,
                    (SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) as assigned_count
             FROM internship_opportunities o
             JOIN employers e ON o.employer_id = e.employer_id
             JOIN users u ON o.posted_by = u.user_id
             {$whereClause}
             ORDER BY o.created_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of opportunities (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "o.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['employer_id'])) {
            $whereConditions[] = "o.employer_id = ?";
            $params[] = $filters['employer_id'];
        }
        
        if (!empty($filters['academic_year'])) {
            $whereConditions[] = "o.academic_year = ?";
            $params[] = $filters['academic_year'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM internship_opportunities o
             JOIN employers e ON o.employer_id = e.employer_id
             {$whereClause}",
            $params
        ) ?: 0;
    }
    
    /**
     * Get open opportunities for students
     */
    public static function getOpenOpportunities($limit = null, $offset = 0) {
        return self::getAll(['status' => 'open'], $limit, $offset);
    }
    
    /**
     * Get count of open opportunities
     */
    public static function getOpenCount() {
        return self::getCount(['status' => 'open']);
    }
    
    /**
     * Get opportunities by employer
     */
    public static function getByEmployer($employerId, $status = null, $limit = null, $offset = 0) {
        $filters = ['employer_id' => $employerId];
        if ($status) {
            $filters['status'] = $status;
        }
        return self::getAll($filters, $limit, $offset);
    }
    
    /**
     * Get opportunities by academic year
     */
    public static function getByAcademicYear($academicYear, $status = null, $limit = null, $offset = 0) {
        $filters = ['academic_year' => $academicYear];
        if ($status) {
            $filters['status'] = $status;
        }
        return self::getAll($filters, $limit, $offset);
    }
    
    /**
     * Get academic years with opportunities
     */
    public static function getAcademicYears() {
        $db = Database::getInstance();
        
        return $db->fetchAll(
            "SELECT DISTINCT academic_year FROM internship_opportunities ORDER BY academic_year DESC"
        );
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->opportunity_id; }
    public function getEmployerId() { return $this->employer_id; }
    public function getTitle() { return $this->title; }
    public function getDescription() { return $this->description; }
    public function getSlotsAvailable() { return $this->slots_available; }
    public function getAcademicYear() { return $this->academic_year; }
    public function getStatus() { return $this->status; }
    public function getPostedBy() { return $this->posted_by; }
    public function getCreatedAt() { return $this->created_at; }
    
    // ============================================
    // SETTERS
    // ============================================
    
    public function setTitle($value) { $this->title = $value; }
    public function setDescription($value) { $this->description = $value; }
    public function setSlotsAvailable($value) { $this->slots_available = (int)$value; }
    public function setAcademicYear($value) { $this->academic_year = $value; }
    public function setStatus($value) { $this->status = $value; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'opportunity_id' => $this->opportunity_id,
            'employer_id' => $this->employer_id,
            'title' => $this->title,
            'description' => $this->description,
            'slots_available' => $this->slots_available,
            'academic_year' => $this->academic_year,
            'status' => $this->status,
            'posted_by' => $this->posted_by,
            'created_at' => $this->created_at
        ];
    }
}
?>