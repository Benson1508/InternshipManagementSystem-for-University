<?php
// models/Internship.php - Internship model

class Internship {
    private $db;
    private $internship_id;
    private $student_id;
    private $employer_id;
    private $opportunity_id;
    private $title;
    private $description;
    private $academic_year;
    private $start_date;
    private $end_date;
    private $location;
    private $supervisor_name;
    private $supervisor_email;
    private $status;
    private $is_deleted;
    private $created_at;
    
    /**
     * Constructor
     */
    public function __construct($internshipId = null) {
        $this->db = Database::getInstance();
        
        if ($internshipId) {
            $this->load($internshipId);
        }
    }
    
    /**
     * Load internship data by ID
     */
    public function load($internshipId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM internships WHERE internship_id = ?",
            [$internshipId]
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
        $this->internship_id = $data['internship_id'] ?? null;
        $this->student_id = $data['student_id'] ?? null;
        $this->employer_id = $data['employer_id'] ?? null;
        $this->opportunity_id = $data['opportunity_id'] ?? null;
        $this->title = $data['title'] ?? null;
        $this->description = $data['description'] ?? null;
        $this->academic_year = $data['academic_year'] ?? null;
        $this->start_date = $data['start_date'] ?? null;
        $this->end_date = $data['end_date'] ?? null;
        $this->location = $data['location'] ?? null;
        $this->supervisor_name = $data['supervisor_name'] ?? null;
        $this->supervisor_email = $data['supervisor_email'] ?? null;
        $this->status = $data['status'] ?? null;
        $this->is_deleted = $data['is_deleted'] ?? 0;
        $this->created_at = $data['created_at'] ?? null;
    }
    
    /**
     * Create a new internship
     */
    public function create($data) {
        // Validate required fields
        $required = ['student_id', 'employer_id', 'title', 'academic_year', 
                     'start_date', 'end_date', 'location', 'supervisor_name', 'supervisor_email'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '{$field}' is required.");
            }
        }
        
        // Validate dates
        if (!validateDate($data['start_date'])) {
            throw new Exception('Invalid start date format.');
        }
        if (!validateDate($data['end_date'])) {
            throw new Exception('Invalid end date format.');
        }
        if (strtotime($data['end_date']) < strtotime($data['start_date'])) {
            throw new Exception('End date must be after start date.');
        }
        
        // Validate email
        if (!validateEmail($data['supervisor_email'])) {
            throw new Exception('Invalid supervisor email format.');
        }
        
        // Check if student already has an active internship
        $activeCheck = $this->db->fetchOne(
            "SELECT internship_id FROM internships 
             WHERE student_id = ? AND status IN ('pending', 'in_progress') AND is_deleted = 0",
            [$data['student_id']]
        );
        if ($activeCheck) {
            throw new Exception('This student already has an active or pending internship.');
        }
        
        // Check if opportunity has available slots (if opportunity_id is provided)
        if (!empty($data['opportunity_id'])) {
            $opportunity = $this->db->fetchOne(
                "SELECT slots_available, status FROM internship_opportunities WHERE opportunity_id = ?",
                [$data['opportunity_id']]
            );
            if (!$opportunity) {
                throw new Exception('Invalid opportunity.');
            }
            if ($opportunity['status'] === 'closed') {
                throw new Exception('This opportunity is no longer open.');
            }
            if ($opportunity['slots_available'] <= 0) {
                throw new Exception('No slots available for this opportunity.');
            }
        }
        
        // Insert internship
        $internshipData = [
            'student_id' => $data['student_id'],
            'employer_id' => $data['employer_id'],
            'opportunity_id' => $data['opportunity_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? '',
            'academic_year' => $data['academic_year'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'location' => $data['location'],
            'supervisor_name' => $data['supervisor_name'],
            'supervisor_email' => $data['supervisor_email'],
            'status' => 'pending',
            'is_deleted' => 0,
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        $internshipId = $this->db->insert('internships', $internshipData);
        
        if ($internshipId) {
            // Update opportunity slots if applicable
            if (!empty($data['opportunity_id'])) {
                $this->db->update(
                    'internship_opportunities',
                    ['slots_available' => 'slots_available - 1'],
                    'opportunity_id = ?',
                    [$data['opportunity_id']]
                );
            }
            
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'created_internship',
                'internship',
                $internshipId,
                "Created internship for student ID: {$data['student_id']} at employer ID: {$data['employer_id']}"
            );
            
            $this->load($internshipId);
            return $internshipId;
        }
        
        return false;
    }
    
    /**
     * Update internship
     */
    public function update($data) {
        if (!$this->internship_id) {
            throw new Exception('No internship loaded to update.');
        }
        
        // Cannot update deleted internships
        if ($this->is_deleted) {
            throw new Exception('Cannot update a deleted internship.');
        }
        
        // Prepare update data
        $updateData = [];
        $allowedFields = [
            'title', 'description', 'academic_year', 'start_date', 'end_date',
            'location', 'supervisor_name', 'supervisor_email'
        ];
        
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        
        // Validate dates if provided
        if (isset($updateData['start_date']) && !validateDate($updateData['start_date'])) {
            throw new Exception('Invalid start date format.');
        }
        if (isset($updateData['end_date']) && !validateDate($updateData['end_date'])) {
            throw new Exception('Invalid end date format.');
        }
        if (isset($updateData['start_date']) && isset($updateData['end_date'])) {
            if (strtotime($updateData['end_date']) < strtotime($updateData['start_date'])) {
                throw new Exception('End date must be after start date.');
            }
        }
        
        // Validate email if provided
        if (isset($updateData['supervisor_email']) && !validateEmail($updateData['supervisor_email'])) {
            throw new Exception('Invalid supervisor email format.');
        }
        
        if (empty($updateData)) {
            throw new Exception('No fields to update.');
        }
        
        // Update internship
        $result = $this->db->update(
            'internships',
            $updateData,
            'internship_id = ?',
            [$this->internship_id]
        );
        
        if ($result) {
            $this->load($this->internship_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Update internship status
     */
    public function updateStatus($newStatus) {
        if (!$this->internship_id) {
            throw new Exception('No internship loaded to update status.');
        }
        
        if ($this->is_deleted) {
            throw new Exception('Cannot update status of a deleted internship.');
        }
        
        $validStatuses = ['pending', 'in_progress', 'completed'];
        if (!in_array($newStatus, $validStatuses)) {
            throw new Exception('Invalid status.');
        }
        
        if ($this->status === $newStatus) {
            return true; // Already in this status
        }
        
        // Validate status transitions
        if ($this->status === 'pending' && $newStatus !== 'in_progress') {
            throw new Exception('Pending internships can only transition to "in_progress".');
        }
        if ($this->status === 'in_progress' && $newStatus !== 'completed') {
            throw new Exception('In progress internships can only transition to "completed".');
        }
        if ($this->status === 'completed') {
            throw new Exception('Cannot change status of a completed internship.');
        }
        
        // Start transaction
        $this->db->beginTransaction();
        
        try {
            // Update status
            $result = $this->db->update(
                'internships',
                ['status' => $newStatus],
                'internship_id = ?',
                [$this->internship_id]
            );
            
            if (!$result) {
                throw new Exception('Failed to update status.');
            }
            
            // Log status change
            $this->db->insert('internship_status_log', [
                'internship_id' => $this->internship_id,
                'old_status' => $this->status,
                'new_status' => $newStatus,
                'changed_by' => $_SESSION['user_id'] ?? null,
                'changed_at' => date('Y-m-d H:i:s')
            ]);
            
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'changed_internship_status',
                'internship',
                $this->internship_id,
                "Changed status from {$this->status} to {$newStatus}"
            );
            
            $this->db->commit();
            $this->load($this->internship_id);
            
            return true;
            
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Soft delete internship
     */
    public function delete() {
        if (!$this->internship_id) {
            throw new Exception('No internship loaded to delete.');
        }
        
        if ($this->is_deleted) {
            return true; // Already deleted
        }
        
        // Check if internship has evaluations
        $evaluationCount = $this->db->count(
            'evaluations',
            'internship_id = ?',
            [$this->internship_id]
        );
        
        if ($evaluationCount > 0) {
            throw new Exception("Cannot delete internship with {$evaluationCount} evaluations. Please remove them first.");
        }
        
        // Check if internship has reports
        $reportCount = $this->db->count(
            'internship_reports',
            'internship_id = ?',
            [$this->internship_id]
        );
        
        if ($reportCount > 0) {
            throw new Exception("Cannot delete internship with {$reportCount} reports. Please remove them first.");
        }
        
        // Soft delete
        $result = $this->db->update(
            'internships',
            ['is_deleted' => 1],
            'internship_id = ?',
            [$this->internship_id]
        );
        
        if ($result) {
            $this->is_deleted = 1;
            
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'deleted_internship',
                'internship',
                $this->internship_id,
                "Deleted internship for student ID: {$this->student_id}"
            );
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Get internship with all related data
     */
    public function getFullDetails() {
        if (!$this->internship_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT i.*, 
                    s.full_name as student_name, 
                    s.student_number,
                    s.course,
                    s.email as student_email,
                    f.faculty_name,
                    e.company_name,
                    e.contact_name as employer_contact,
                    e.contact_email as employer_email,
                    e.contact_phone as employer_phone,
                    o.title as opportunity_title
             FROM internships i
             JOIN students s ON i.student_id = s.student_id
             JOIN faculties f ON s.faculty_id = f.faculty_id
             JOIN employers e ON i.employer_id = e.employer_id
             LEFT JOIN internship_opportunities o ON i.opportunity_id = o.opportunity_id
             WHERE i.internship_id = ? AND i.is_deleted = 0",
            [$this->internship_id]
        );
    }
    
    /**
     * Get status timeline for this internship
     */
    public function getStatusTimeline() {
        if (!$this->internship_id) {
            return [];
        }
        
        $logs = $this->db->fetchAll(
            "SELECT l.*, u.email as changed_by_email
             FROM internship_status_log l
             LEFT JOIN users u ON l.changed_by = u.user_id
             WHERE l.internship_id = ?
             ORDER BY l.changed_at ASC",
            [$this->internship_id]
        );
        
        // If no logs, create initial log with created status
        if (empty($logs) && $this->status) {
            return [[
                'status' => $this->status,
                'changed_at' => $this->created_at,
                'changed_by_email' => 'System',
                'old_status' => null,
                'new_status' => $this->status
            ]];
        }
        
        return $logs;
    }
    
    /**
     * Get evaluations for this internship
     */
    public function getEvaluations() {
        if (!$this->internship_id) {
            return [];
        }
        
        return $this->db->fetchAll(
            "SELECT e.*, 
                    s.full_name as student_name,
                    emp.company_name
             FROM evaluations e
             JOIN students s ON e.student_id = s.student_id
             JOIN employers emp ON e.employer_id = emp.employer_id
             WHERE e.internship_id = ?
             ORDER BY e.submitted_at DESC",
            [$this->internship_id]
        );
    }
    
    /**
     * Get reports for this internship
     */
    public function getReports() {
        if (!$this->internship_id) {
            return [];
        }
        
        return $this->db->fetchAll(
            "SELECT r.*
             FROM internship_reports r
             WHERE r.internship_id = ?
             ORDER BY r.submission_date DESC",
            [$this->internship_id]
        );
    }
    
    /**
     * Check if internship belongs to a student
     */
    public function belongsToStudent($studentId) {
        return $this->student_id == $studentId;
    }
    
    /**
     * Check if internship belongs to an employer
     */
    public function belongsToEmployer($employerId) {
        return $this->employer_id == $employerId;
    }
    
    /**
     * Check if internship is active
     */
    public function isActive() {
        return $this->status === 'in_progress' && !$this->is_deleted;
    }
    
    /**
     * Check if internship is completed
     */
    public function isCompleted() {
        return $this->status === 'completed' && !$this->is_deleted;
    }
    
    /**
     * Get all internships (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["i.is_deleted = 0"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "i.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['student_id'])) {
            $whereConditions[] = "i.student_id = ?";
            $params[] = $filters['student_id'];
        }
        
        if (!empty($filters['employer_id'])) {
            $whereConditions[] = "i.employer_id = ?";
            $params[] = $filters['employer_id'];
        }
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "s.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        if (!empty($filters['academic_year'])) {
            $whereConditions[] = "i.academic_year = ?";
            $params[] = $filters['academic_year'];
        }
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR e.company_name LIKE ? OR i.title LIKE ?)";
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
            "SELECT i.*, 
                    s.full_name as student_name, 
                    s.student_number,
                    s.course,
                    f.faculty_name,
                    e.company_name,
                    e.contact_name as employer_contact
             FROM internships i
             JOIN students s ON i.student_id = s.student_id
             JOIN faculties f ON s.faculty_id = f.faculty_id
             JOIN employers e ON i.employer_id = e.employer_id
             {$whereClause}
             ORDER BY i.created_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of internships (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["i.is_deleted = 0"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "i.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['student_id'])) {
            $whereConditions[] = "i.student_id = ?";
            $params[] = $filters['student_id'];
        }
        
        if (!empty($filters['employer_id'])) {
            $whereConditions[] = "i.employer_id = ?";
            $params[] = $filters['employer_id'];
        }
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "s.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM internships i
             JOIN students s ON i.student_id = s.student_id
             {$whereClause}",
            $params
        ) ?: 0;
    }
    
    /**
     * Get status counts for a student
     */
    public static function getStatusCounts($studentId) {
        $db = Database::getInstance();
        
        return [
            'pending' => $db->count('internships', 'student_id = ? AND status = "pending" AND is_deleted = 0', [$studentId]),
            'in_progress' => $db->count('internships', 'student_id = ? AND status = "in_progress" AND is_deleted = 0', [$studentId]),
            'completed' => $db->count('internships', 'student_id = ? AND status = "completed" AND is_deleted = 0', [$studentId])
        ];
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->internship_id; }
    public function getStudentId() { return $this->student_id; }
    public function getEmployerId() { return $this->employer_id; }
    public function getOpportunityId() { return $this->opportunity_id; }
    public function getTitle() { return $this->title; }
    public function getDescription() { return $this->description; }
    public function getAcademicYear() { return $this->academic_year; }
    public function getStartDate() { return $this->start_date; }
    public function getEndDate() { return $this->end_date; }
    public function getLocation() { return $this->location; }
    public function getSupervisorName() { return $this->supervisor_name; }
    public function getSupervisorEmail() { return $this->supervisor_email; }
    public function getStatus() { return $this->status; }
    public function getIsDeleted() { return $this->is_deleted; }
    public function getCreatedAt() { return $this->created_at; }
    
    // ============================================
    // SETTERS
    // ============================================
    
    public function setTitle($value) { $this->title = $value; }
    public function setDescription($value) { $this->description = $value; }
    public function setAcademicYear($value) { $this->academic_year = $value; }
    public function setStartDate($value) { $this->start_date = $value; }
    public function setEndDate($value) { $this->end_date = $value; }
    public function setLocation($value) { $this->location = $value; }
    public function setSupervisorName($value) { $this->supervisor_name = $value; }
    public function setSupervisorEmail($value) { $this->supervisor_email = $value; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'internship_id' => $this->internship_id,
            'student_id' => $this->student_id,
            'employer_id' => $this->employer_id,
            'opportunity_id' => $this->opportunity_id,
            'title' => $this->title,
            'description' => $this->description,
            'academic_year' => $this->academic_year,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'location' => $this->location,
            'supervisor_name' => $this->supervisor_name,
            'supervisor_email' => $this->supervisor_email,
            'status' => $this->status,
            'is_deleted' => $this->is_deleted,
            'created_at' => $this->created_at
        ];
    }
}
?>