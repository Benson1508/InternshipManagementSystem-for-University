<?php
// models/Evaluation.php - Evaluation model

class Evaluation {
    private $db;
    private $evaluation_id;
    private $internship_id;
    private $employer_id;
    private $student_id;
    private $evaluation_date;
    private $supervisor_name;
    private $supervisor_title;
    private $score_performance;
    private $score_communication;
    private $score_initiative;
    private $score_teamwork;
    private $score_professionalism;
    private $overall_score;
    private $comments;
    private $attachment_path;
    private $status;
    private $approved_by;
    private $approved_at;
    private $pdf_path;
    private $submitted_at;
    
    /**
     * Constructor
     */
    public function __construct($evaluationId = null) {
        $this->db = Database::getInstance();
        
        if ($evaluationId) {
            $this->load($evaluationId);
        }
    }
    
    /**
     * Load evaluation data by ID
     */
    public function load($evaluationId) {
        $data = $this->db->fetchOne(
            "SELECT * FROM evaluations WHERE evaluation_id = ?",
            [$evaluationId]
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
        $this->evaluation_id = $data['evaluation_id'] ?? null;
        $this->internship_id = $data['internship_id'] ?? null;
        $this->employer_id = $data['employer_id'] ?? null;
        $this->student_id = $data['student_id'] ?? null;
        $this->evaluation_date = $data['evaluation_date'] ?? null;
        $this->supervisor_name = $data['supervisor_name'] ?? null;
        $this->supervisor_title = $data['supervisor_title'] ?? null;
        $this->score_performance = $data['score_performance'] ?? null;
        $this->score_communication = $data['score_communication'] ?? null;
        $this->score_initiative = $data['score_initiative'] ?? null;
        $this->score_teamwork = $data['score_teamwork'] ?? null;
        $this->score_professionalism = $data['score_professionalism'] ?? null;
        $this->overall_score = $data['overall_score'] ?? null;
        $this->comments = $data['comments'] ?? null;
        $this->attachment_path = $data['attachment_path'] ?? null;
        $this->status = $data['status'] ?? null;
        $this->approved_by = $data['approved_by'] ?? null;
        $this->approved_at = $data['approved_at'] ?? null;
        $this->pdf_path = $data['pdf_path'] ?? null;
        $this->submitted_at = $data['submitted_at'] ?? null;
    }
    
    /**
     * Create a new evaluation
     */
    public function create($data) {
        // Validate required fields
        $required = ['internship_id', 'employer_id', 'student_id', 'evaluation_date', 
                     'supervisor_name', 'supervisor_title', 'comments'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '{$field}' is required.");
            }
        }
        
        // Validate scores
        $scoreFields = ['score_performance', 'score_communication', 'score_initiative', 
                        'score_teamwork', 'score_professionalism'];
        foreach ($scoreFields as $field) {
            if (isset($data[$field])) {
                $score = (int)$data[$field];
                if ($score < 1 || $score > 5) {
                    throw new Exception("Score for '{$field}' must be between 1 and 5.");
                }
            } else {
                throw new Exception("Score for '{$field}' is required.");
            }
        }
        
        // Validate date
        if (!validateDate($data['evaluation_date'])) {
            throw new Exception('Invalid evaluation date format.');
        }
        
        // Check if evaluation already exists for this internship
        $existing = $this->db->fetchOne(
            "SELECT evaluation_id FROM evaluations WHERE internship_id = ?",
            [$data['internship_id']]
        );
        if ($existing) {
            throw new Exception('An evaluation already exists for this internship.');
        }
        
        // Verify internship exists
        $internship = $this->db->fetchOne(
            "SELECT internship_id FROM internships WHERE internship_id = ? AND is_deleted = 0",
            [$data['internship_id']]
        );
        if (!$internship) {
            throw new Exception('Invalid internship.');
        }
        
        // Calculate overall score
        $overallScore = ($data['score_performance'] + $data['score_communication'] + 
                         $data['score_initiative'] + $data['score_teamwork'] + 
                         $data['score_professionalism']) / 5;
        
        // Insert evaluation
        $evaluationId = $this->db->insert('evaluations', [
            'internship_id' => $data['internship_id'],
            'employer_id' => $data['employer_id'],
            'student_id' => $data['student_id'],
            'evaluation_date' => $data['evaluation_date'],
            'supervisor_name' => $data['supervisor_name'],
            'supervisor_title' => $data['supervisor_title'],
            'score_performance' => (int)$data['score_performance'],
            'score_communication' => (int)$data['score_communication'],
            'score_initiative' => (int)$data['score_initiative'],
            'score_teamwork' => (int)$data['score_teamwork'],
            'score_professionalism' => (int)$data['score_professionalism'],
            'overall_score' => $overallScore,
            'comments' => $data['comments'],
            'attachment_path' => $data['attachment_path'] ?? null,
            'status' => 'pending',
            'submitted_at' => date('Y-m-d H:i:s')
        ]);
        
        if ($evaluationId) {
            $this->load($evaluationId);
            return $evaluationId;
        }
        
        return false;
    }
    
    /**
     * Update evaluation
     */
    public function update($data) {
        if (!$this->evaluation_id) {
            throw new Exception('No evaluation loaded to update.');
        }
        
        // Cannot update approved/rejected evaluations
        if ($this->status !== 'pending') {
            throw new Exception('Cannot update an evaluation that has been ' . $this->status . '.');
        }
        
        // Validate scores if provided
        $scoreFields = ['score_performance', 'score_communication', 'score_initiative', 
                        'score_teamwork', 'score_professionalism'];
        foreach ($scoreFields as $field) {
            if (isset($data[$field])) {
                $score = (int)$data[$field];
                if ($score < 1 || $score > 5) {
                    throw new Exception("Score for '{$field}' must be between 1 and 5.");
                }
            }
        }
        
        // Prepare update data
        $updateData = [];
        $allowedFields = [
            'evaluation_date', 'supervisor_name', 'supervisor_title',
            'score_performance', 'score_communication', 'score_initiative',
            'score_teamwork', 'score_professionalism', 'comments', 'attachment_path'
        ];
        
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        
        // Recalculate overall score if any score fields are updated
        $scoreFieldsUpdated = ['score_performance', 'score_communication', 'score_initiative', 
                               'score_teamwork', 'score_professionalism'];
        $shouldRecalculate = false;
        foreach ($scoreFieldsUpdated as $field) {
            if (array_key_exists($field, $updateData)) {
                $shouldRecalculate = true;
                break;
            }
        }
        
        if ($shouldRecalculate) {
            $scores = [];
            foreach ($scoreFieldsUpdated as $field) {
                $scores[$field] = $updateData[$field] ?? $this->$field;
            }
            $updateData['overall_score'] = ($scores['score_performance'] + 
                                            $scores['score_communication'] + 
                                            $scores['score_initiative'] + 
                                            $scores['score_teamwork'] + 
                                            $scores['score_professionalism']) / 5;
        }
        
        if (empty($updateData)) {
            throw new Exception('No fields to update.');
        }
        
        // Update evaluation
        $result = $this->db->update(
            'evaluations',
            $updateData,
            'evaluation_id = ?',
            [$this->evaluation_id]
        );
        
        if ($result) {
            $this->load($this->evaluation_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Approve evaluation
     */
    public function approve($adminId, $generatePdf = true) {
        if (!$this->evaluation_id) {
            throw new Exception('No evaluation loaded to approve.');
        }
        
        if ($this->status !== 'pending') {
            throw new Exception('Evaluation is already ' . $this->status . '.');
        }
        
        // Update evaluation
        $result = $this->db->update(
            'evaluations',
            [
                'status' => 'approved',
                'approved_by' => $adminId,
                'approved_at' => date('Y-m-d H:i:s')
            ],
            'evaluation_id = ?',
            [$this->evaluation_id]
        );
        
        if ($result) {
            $this->load($this->evaluation_id);
            
            // Log the action
            logAction(
                $adminId,
                'approved_evaluation',
                'evaluation',
                $this->evaluation_id,
                "Approved evaluation for student ID: {$this->student_id}"
            );
            
            // Generate PDF if requested
            if ($generatePdf) {
                $this->generatePdf();
            }
            
            // Notify student
            if (function_exists('notifyEvaluationApproved')) {
                $student = $this->db->fetchOne(
                    "SELECT full_name FROM students WHERE student_id = ?",
                    [$this->student_id]
                );
                $employer = $this->db->fetchOne(
                    "SELECT company_name FROM employers WHERE employer_id = ?",
                    [$this->employer_id]
                );
                notifyEvaluationApproved(
                    $this->evaluation_id,
                    $this->student_id,
                    $employer['company_name'] ?? 'Employer'
                );
            }
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Reject evaluation
     */
    public function reject($adminId, $reason = null) {
        if (!$this->evaluation_id) {
            throw new Exception('No evaluation loaded to reject.');
        }
        
        if ($this->status !== 'pending') {
            throw new Exception('Evaluation is already ' . $this->status . '.');
        }
        
        // Update evaluation
        $result = $this->db->update(
            'evaluations',
            [
                'status' => 'rejected',
                'approved_by' => $adminId,
                'approved_at' => date('Y-m-d H:i:s')
            ],
            'evaluation_id = ?',
            [$this->evaluation_id]
        );
        
        if ($result) {
            $this->load($this->evaluation_id);
            
            // Log the action
            logAction(
                $adminId,
                'rejected_evaluation',
                'evaluation',
                $this->evaluation_id,
                "Rejected evaluation for student ID: {$this->student_id}" . 
                ($reason ? " - Reason: {$reason}" : "")
            );
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Generate PDF for evaluation
     */
    public function generatePdf() {
        if (!$this->evaluation_id) {
            throw new Exception('No evaluation loaded to generate PDF.');
        }
        
        if ($this->status !== 'approved') {
            throw new Exception('Only approved evaluations can generate PDFs.');
        }
        
        // Get student and employer details
        $details = $this->db->fetchOne(
            "SELECT s.full_name as student_name, 
                    s.student_number,
                    s.course,
                    s.email as student_email,
                    s.phone as student_phone,
                    emp.company_name,
                    emp.contact_name as employer_contact,
                    emp.contact_email as employer_email,
                    emp.contact_phone as employer_phone,
                    i.title as internship_title,
                    i.start_date,
                    i.end_date,
                    i.location,
                    i.supervisor_name,
                    i.supervisor_email,
                    u.email as approved_by_email
             FROM evaluations e
             JOIN students s ON e.student_id = s.student_id
             JOIN employers emp ON e.employer_id = emp.employer_id
             JOIN internships i ON e.internship_id = i.internship_id
             LEFT JOIN users u ON e.approved_by = u.user_id
             WHERE e.evaluation_id = ?",
            [$this->evaluation_id]
        );
        
        if (!$details) {
            throw new Exception('Evaluation details not found.');
        }
        
        // Here you would generate the PDF using Dompdf
        // For simplicity, we'll just update the pdf_path
        $filename = 'Evaluation_' . $details['student_number'] . '_' . date('Ymd') . '.pdf';
        
        // Update evaluation with PDF path
        $result = $this->db->update(
            'evaluations',
            ['pdf_path' => $filename],
            'evaluation_id = ?',
            [$this->evaluation_id]
        );
        
        if ($result) {
            $this->pdf_path = $filename;
            return $filename;
        }
        
        return false;
    }
    
    /**
     * Get evaluation with all related data
     */
    public function getFullDetails() {
        if (!$this->evaluation_id) {
            return null;
        }
        
        return $this->db->fetchOne(
            "SELECT e.*, 
                    s.full_name as student_name, 
                    s.student_number,
                    s.course,
                    s.email as student_email,
                    s.phone as student_phone,
                    f.faculty_name,
                    emp.company_name,
                    emp.contact_name as employer_contact,
                    emp.contact_email as employer_email,
                    emp.contact_phone as employer_phone,
                    i.title as internship_title,
                    i.start_date,
                    i.end_date,
                    i.location,
                    i.supervisor_name,
                    i.supervisor_email,
                    u.email as approved_by_email
             FROM evaluations e
             JOIN students s ON e.student_id = s.student_id
             JOIN faculties f ON s.faculty_id = f.faculty_id
             JOIN employers emp ON e.employer_id = emp.employer_id
             JOIN internships i ON e.internship_id = i.internship_id
             LEFT JOIN users u ON e.approved_by = u.user_id
             WHERE e.evaluation_id = ?",
            [$this->evaluation_id]
        );
    }
    
    /**
     * Get audit logs for this evaluation
     */
    public function getAuditLogs() {
        if (!$this->evaluation_id) {
            return [];
        }
        
        return $this->db->fetchAll(
            "SELECT al.*, u.email as actor_email
             FROM audit_logs al
             LEFT JOIN users u ON al.actor_id = u.user_id
             WHERE al.entity_type = 'evaluation' AND al.entity_id = ?
             ORDER BY al.created_at DESC",
            [$this->evaluation_id]
        );
    }
    
    /**
     * Get score breakdown with descriptions
     */
    public function getScoreBreakdown() {
        $descriptions = [
            1 => 'Needs Improvement',
            2 => 'Below Average',
            3 => 'Average',
            4 => 'Above Average',
            5 => 'Excellent'
        ];
        
        return [
            'performance' => [
                'score' => $this->score_performance,
                'description' => $descriptions[$this->score_performance] ?? 'N/A'
            ],
            'communication' => [
                'score' => $this->score_communication,
                'description' => $descriptions[$this->score_communication] ?? 'N/A'
            ],
            'initiative' => [
                'score' => $this->score_initiative,
                'description' => $descriptions[$this->score_initiative] ?? 'N/A'
            ],
            'teamwork' => [
                'score' => $this->score_teamwork,
                'description' => $descriptions[$this->score_teamwork] ?? 'N/A'
            ],
            'professionalism' => [
                'score' => $this->score_professionalism,
                'description' => $descriptions[$this->score_professionalism] ?? 'N/A'
            ],
            'overall' => [
                'score' => $this->overall_score,
                'rating' => $this->getOverallRating()
            ]
        ];
    }
    
    /**
     * Get overall rating
     */
    public function getOverallRating() {
        $score = $this->overall_score;
        if ($score >= 4.5) return 'Outstanding';
        if ($score >= 4.0) return 'Excellent';
        if ($score >= 3.5) return 'Very Good';
        if ($score >= 3.0) return 'Good';
        if ($score >= 2.5) return 'Satisfactory';
        if ($score >= 2.0) return 'Below Average';
        return 'Needs Improvement';
    }
    
    /**
     * Get grade
     */
    public function getGrade() {
        $score = $this->overall_score;
        if ($score >= 4.5) return 'A';
        if ($score >= 4.0) return 'B+';
        if ($score >= 3.5) return 'B';
        if ($score >= 3.0) return 'C+';
        if ($score >= 2.5) return 'C';
        if ($score >= 2.0) return 'D';
        return 'F';
    }
    
    /**
     * Check if evaluation can be viewed by a user
     */
    public function canView($userId, $role) {
        if (!$this->evaluation_id) {
            return false;
        }
        
        // Admin can view all
        if ($role === 'admin') {
            return true;
        }
        
        // Student can view their own
        if ($role === 'student') {
            $student = $this->db->fetchOne(
                "SELECT student_id FROM students WHERE user_id = ?",
                [$userId]
            );
            return $student && $student['student_id'] == $this->student_id;
        }
        
        // Employer can view their own
        if ($role === 'employer') {
            $employer = $this->db->fetchOne(
                "SELECT employer_id FROM employers WHERE user_id = ?",
                [$userId]
            );
            return $employer && $employer['employer_id'] == $this->employer_id;
        }
        
        return false;
    }
    
    /**
     * Get all evaluations (static method)
     */
    public static function getAll($filters = [], $limit = null, $offset = 0) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "e.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['student_id'])) {
            $whereConditions[] = "e.student_id = ?";
            $params[] = $filters['student_id'];
        }
        
        if (!empty($filters['employer_id'])) {
            $whereConditions[] = "e.employer_id = ?";
            $params[] = $filters['employer_id'];
        }
        
        if (!empty($filters['internship_id'])) {
            $whereConditions[] = "e.internship_id = ?";
            $params[] = $filters['internship_id'];
        }
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "s.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR emp.company_name LIKE ?)";
            $searchParam = '%' . $filters['search'] . '%';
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
            "SELECT e.*, 
                    s.full_name as student_name, 
                    s.student_number,
                    emp.company_name,
                    i.title as internship_title
             FROM evaluations e
             JOIN students s ON e.student_id = s.student_id
             JOIN employers emp ON e.employer_id = emp.employer_id
             JOIN internships i ON e.internship_id = i.internship_id
             {$whereClause}
             ORDER BY e.submitted_at DESC
             {$limitClause}",
            $params
        );
    }
    
    /**
     * Get total count of evaluations (static method)
     */
    public static function getCount($filters = []) {
        $db = Database::getInstance();
        
        $whereConditions = ["1=1"];
        $params = [];
        
        if (!empty($filters['status'])) {
            $whereConditions[] = "e.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['student_id'])) {
            $whereConditions[] = "e.student_id = ?";
            $params[] = $filters['student_id'];
        }
        
        if (!empty($filters['employer_id'])) {
            $whereConditions[] = "e.employer_id = ?";
            $params[] = $filters['employer_id'];
        }
        
        if (!empty($filters['faculty_id'])) {
            $whereConditions[] = "s.faculty_id = ?";
            $params[] = $filters['faculty_id'];
        }
        
        $whereClause = "WHERE " . implode(" AND ", $whereConditions);
        
        return $db->fetchValue(
            "SELECT COUNT(*) FROM evaluations e
             JOIN students s ON e.student_id = s.student_id
             {$whereClause}",
            $params
        ) ?: 0;
    }
    
    /**
     * Get status counts for an employer
     */
    public static function getStatusCounts($employerId) {
        $db = Database::getInstance();
        
        return [
            'pending' => $db->count('evaluations', 'employer_id = ? AND status = "pending"', [$employerId]),
            'approved' => $db->count('evaluations', 'employer_id = ? AND status = "approved"', [$employerId]),
            'rejected' => $db->count('evaluations', 'employer_id = ? AND status = "rejected"', [$employerId])
        ];
    }
    
    // ============================================
    // GETTERS
    // ============================================
    
    public function getId() { return $this->evaluation_id; }
    public function getInternshipId() { return $this->internship_id; }
    public function getEmployerId() { return $this->employer_id; }
    public function getStudentId() { return $this->student_id; }
    public function getEvaluationDate() { return $this->evaluation_date; }
    public function getSupervisorName() { return $this->supervisor_name; }
    public function getSupervisorTitle() { return $this->supervisor_title; }
    public function getScorePerformance() { return $this->score_performance; }
    public function getScoreCommunication() { return $this->score_communication; }
    public function getScoreInitiative() { return $this->score_initiative; }
    public function getScoreTeamwork() { return $this->score_teamwork; }
    public function getScoreProfessionalism() { return $this->score_professionalism; }
    public function getOverallScore() { return $this->overall_score; }
    public function getComments() { return $this->comments; }
    public function getAttachmentPath() { return $this->attachment_path; }
    public function getStatus() { return $this->status; }
    public function getApprovedBy() { return $this->approved_by; }
    public function getApprovedAt() { return $this->approved_at; }
    public function getPdfPath() { return $this->pdf_path; }
    public function getSubmittedAt() { return $this->submitted_at; }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return [
            'evaluation_id' => $this->evaluation_id,
            'internship_id' => $this->internship_id,
            'employer_id' => $this->employer_id,
            'student_id' => $this->student_id,
            'evaluation_date' => $this->evaluation_date,
            'supervisor_name' => $this->supervisor_name,
            'supervisor_title' => $this->supervisor_title,
            'score_performance' => $this->score_performance,
            'score_communication' => $this->score_communication,
            'score_initiative' => $this->score_initiative,
            'score_teamwork' => $this->score_teamwork,
            'score_professionalism' => $this->score_professionalism,
            'overall_score' => $this->overall_score,
            'comments' => $this->comments,
            'attachment_path' => $this->attachment_path,
            'status' => $this->status,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at,
            'pdf_path' => $this->pdf_path,
            'submitted_at' => $this->submitted_at
        ];
    }
}
?>