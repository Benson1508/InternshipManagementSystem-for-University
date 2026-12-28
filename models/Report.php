<?php
// models/Report.php - Internship Report model

class Report {
    private $db;
    private $report_id;
    private $internship_id;
    private $student_id;
    private $title;
    private $file_path;
    private $submission_date;
    private $status;
    private $admin_remarks;
    
    /**
     * Constructor
     */
    public function __construct($reportId = null) {
        $this->db = Database::getInstance();
        
        if ($reportId) {
            $this->load($reportId);
        }
    }
    
    /**
     * Load report data by ID
     */
    public function load($reportId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM internship_reports WHERE report_id = ?",
            [$reportId]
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
        $this->report_id = $data['report_id'] ?? null;
        $this->internship_id = $data['internship_id'] ?? null;
        $this->student_id = $data['student_id'] ?? null;
        $this->title = $data['title'] ?? null;
        $this->file_path = $data['file_path'] ?? null;
        $this->submission_date = $data['submission_date'] ?? null;
        $this->status = $data['status'] ?? null;
        $this->admin_remarks = $data['admin_remarks'] ?? null;
    }
    
    /**
     * Create a new report
     */
    public function create($data) {
        // Validate required fields
        $required = ['internship_id', 'student_id', 'title', 'file_path'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '{$field}' is required.");
            }
        }
        
        // Validate title length
        if (strlen($data['title']) < 5) {
            throw new Exception('Title must be at least 5 characters long.');
        }
        
        // Check if internship belongs to student
        $internship = $this->db->fetchOne(
            "SELECT internship_id, status FROM internships 
             WHERE internship_id = ? AND student_id = ? AND is_deleted = 0",
            [$data['internship_id'], $data['student_id']]
        );
        if (!$internship) {
            throw new Exception('Invalid internship for this student.');
        }
        
        // Check if internship is in progress
        if ($internship['status'] !== 'in_progress') {
            throw new Exception('Reports can only be submitted for active internships.');
        }
        
        // Insert report
        $reportId = $this->db->insert('internship_reports', [
            'internship_id' => $data['internship_id'],
            'student_id' => $data['student_id'],
            'title' => $data['title'],
            'file_path' => $data['file_path'],
            'submission_date' => date('Y-m-d H:i:s'),
            'status' => 'submitted'
        ]);
        
        if ($reportId) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'submitted_report',
                'report',
                $reportId,
                "Submitted report: {$data['title']} for internship ID: {$data['internship_id']}"
            );
            
            $this->load($reportId);
            return $reportId;
        }
        
        return false;
    }
    
    /**
     * Update report (admin remarks, status)
     */
    public function update($data) {
        if (!$this->report_id) {
            throw new Exception('No report loaded to update.');
        }
        
        // Prepare update data
        $updateData = [];
        $allowedFields = ['admin_remarks', 'status'];
        
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        
        // Validate status if provided
        if (isset($updateData['status']) && !in_array($updateData['status'], ['submitted', 'reviewed'])) {
            throw new Exception('Invalid status.');
        }
        
        if (empty($updateData)) {
            throw new Exception('No fields to update.');
        }
        
        // Update report
        $result = $this->db->update(
            'internship_reports',
            $updateData,
            'report_id = ?',
            [$this->report_id]
        );
        
        if ($result) {
            // Log the action
            $updatedStatus = $updateData['status'] ?? 'changed';
            logAction(
                $_SESSION['user_id'] ?? null,
                'updated_report',
                'report',
                $this->report_id,
                "Updated report status to: " . $updatedStatus
            );
            
            $this->load($this->report_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Mark report as reviewed
     */
    public function markReviewed($remarks = null) {
        if (!$this->report_id) {
            throw new Exception('No report loaded.');
        }
        
        if ($this->status === 'reviewed') {
            return true; // Already reviewed
        }
        
        $updateData = ['status' => 'reviewed'];
        if ($remarks !== null) {
            $updateData['admin_remarks'] = $remarks;
        }
        
        $result = $this->db->update(
            'internship_reports',
            $updateData,
            'report_id = ?',
            [$this->report_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'reviewed_report',
                'report',
                $this->report_id,
                "Reviewed report: {$this->title}" . ($remarks ? " - Remarks: {$remarks}" : "")
            );
            
            $this->load($this->report_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Delete report (with file deletion)
     */
    public function delete() {
        if (!$this->report_id) {
            throw new Exception('No report loaded to delete.');
        }
        
        // Delete file from server
        if ($this->file_path) {
            $filePath = REPORT_UPLOAD_PATH . '/' . $this->file_path;
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
        
        // Delete report
        $result = $this->db->delete(
            'internship_reports',
            'report_id = ?',
            [$this->report_id]
        );
        
        if ($result) {
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? null,
                'deleted_report',
                'report',
                $this->report_id,
                "Deleted report: {$this->title}"
            );
            return true;
        }
        
        return false;
    }
    
    /**
     * Get report with internship and student details
     */
    public function getFullDetails() {
        if (!$this->report_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT r.*, 
                    s.full_name as student_name, 
                    s.student_number,
                    s.course,
                    s.email as student_email,
                    f.faculty_name,
                    i.title as internship_title,
                    i.start_date,
                    i.end_date,
                    i.supervisor_name,
                    i.supervisor_email,
                    e.company_name,
                    e.contact_name as employer_contact
             FROM internship_reports r
             JOIN students s ON r.student_id = s.student_id
             JOIN faculties f ON s.faculty_id = f.faculty_id
             JOIN internships i ON r.internship_id = i.internship_id
             JOIN employers e ON i.employer_id = e.employer_id
             WHERE r.report_id = ?",
            [$this->report_id]
        );
    }
    
    /**
     * Download report file
     */
    public function downloadFile() {
        if (!$this->report_id) {
            throw new Exception('No report loaded.');
        }
        
        if (!$this->file_path) {
            throw new Exception('No file attached to this report.');
        }
        
        $filePath = REPORT_UPLOAD_PATH . '/' . $this->file_path;
        
        if (!file_exists($filePath)) {
            throw new Exception('Report file not found on the server.');
        }
        
        return $filePath;
    }
    
    /**
     * Check if report belongs to a student
     */
    public function belongsToStudent($studentId) {
        return $this->student_id == $studentId;
    }
    
    /**
     * Check if report belongs to an internship
     */
    public function belongsToInternship($internshipId) {
        return $this->internship_id == $internshipId;
    }
    
    /**
     * Check if report is submitted
     */
    public function isSubmitted() {
        return $this->status === 'submitted';
    }
    
    /**
     * Check if report is reviewed
     */
    public function isReviewed() {
        return $this->status === 'reviewed';
    }
    
    /**
     * Get all reports (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "r.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['student_id'])) {
            $whereConditions[] = "r.student_id = ?";
            $params[] = $filters['student_id'];
        }
        
        if (!empty($filters['internship_id'])) {
            $whereConditions[] = "r.internship_id = ?";
            $params[] = $filters['internship_id'];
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
            $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR r.title LIKE ? OR e.company_name LIKE ?)";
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
            "SELECT r.*, 
                    s.full_name as student_name, 
                    s.student_number,
                    s.course,
                    f.faculty_name,
                    e.company_name,
                    i.title as internship_title,
                    i.academic_year
             FROM internship_reports r
             JOIN students s ON r.student_id = s.student_id
             JOIN faculties f ON s.faculty_id = f.faculty_id
             JOIN internships i ON r.internship_id = i.internship_id
             JOIN employers e ON i.employer_id = e.employer_id
             {$whereClause}
             ORDER BY r.submission_date DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of reports (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "r.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['student_id'])) {
            $whereConditions[] = "r.student_id = ?";
            $params[] = $filters['student_id'];
        }
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "s.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM internship_reports r
             JOIN students s ON r.student_id = s.student_id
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
            'submitted' => $db->count('internship_reports', 'student_id = ? AND status = "submitted"', [$studentId]),
            'reviewed' => $db->count('internship_reports', 'student_id = ? AND status = "reviewed"', [$studentId])
        ];
    }
    
    /**
     * Get reports by student
     */
    public static function getByStudent($studentId, $status = null, $limit = null, $offset = 0) {
        $filters = ['student_id' => $studentId];
        if ($status) {
            $filters['status'] = $status;
        }
        return self::getAll($filters, $limit, $offset);
    }
    
    /**
     * Get reports by internship
     */
    public static function getByInternship($internshipId, $status = null) {
        $filters = ['internship_id' => $internshipId];
        if ($status) {
            $filters['status'] = $status;
        }
        return self::getAll($filters);
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->report_id; }
    public function getInternshipId() { return $this->internship_id; }
    public function getStudentId() { return $this->student_id; }
    public function getTitle() { return $this->title; }
    public function getFilePath() { return $this->file_path; }
    public function getSubmissionDate() { return $this->submission_date; }
    public function getStatus() { return $this->status; }
    public function getAdminRemarks() { return $this->admin_remarks; }
    
    // ============================================
    // SETTERS
    // ============================================
    
    public function setTitle($value) { $this->title = $value; }
    public function setFilePath($value) { $this->file_path = $value; }
    public function setAdminRemarks($value) { $this->admin_remarks = $value; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'report_id' => $this->report_id,
            'internship_id' => $this->internship_id,
            'student_id' => $this->student_id,
            'title' => $this->title,
            'file_path' => $this->file_path,
            'submission_date' => $this->submission_date,
            'status' => $this->status,
            'admin_remarks' => $this->admin_remarks
        ];
    }
}
?>