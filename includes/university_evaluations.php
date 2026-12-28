<?php

function universityEvaluationTableExists() {
    static $tableExists = null;
    if ($tableExists === null) {
        $tableExists = (bool)dbFetchValue(
            "SELECT COUNT(*)
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name = ?",
            ['university_supervisor_evaluations']
        );
    }
    return $tableExists;
}

function universityEvaluationCriteria($template = null) {
    if (isset($template['criteria']) && array_is_list($template['criteria'])) {
        return $template['criteria'];
    }

    $criteria = [
        [
            'key' => 'technical_learning',
            'score_column' => 'score_technical_learning',
            'remark_column' => 'remark_technical_learning',
            'label' => 'TECHNICAL & LEARNING SKILLS',
            'example' => 'e.g. technical skilled learned so far during the training',
            'maximum' => 5,
            'allowed_scores' => [5, 4, 3, 2, 1],
            'score_labels' => [5 => 'Excellent (A)', 4 => 'Good (B)', 3 => 'Competent (C)', 2 => 'Below Average (D)', 1 => 'Poor (E)']
        ],
        [
            'key' => 'planning_organising',
            'score_column' => 'score_planning_organising',
            'remark_column' => 'remark_planning_organising',
            'label' => 'PLANNING AND ORGANISING',
            'example' => 'e.g. how presentable is his/her log book',
            'maximum' => 5,
            'allowed_scores' => [5, 4, 3, 2, 1],
            'score_labels' => [5 => 'Excellent (A)', 4 => 'Good (B)', 3 => 'Competent (C)', 2 => 'Below Average (D)', 1 => 'Poor (E)']
        ],
        [
            'key' => 'professionalism',
            'score_column' => 'score_professionalism',
            'remark_column' => 'remark_professionalism',
            'label' => 'PROFESSIONALISM',
            'example' => 'e.g. how mature and confidence in working relationships, appearance and manners',
            'maximum' => 5,
            'allowed_scores' => [5, 4, 3, 2, 1],
            'score_labels' => [5 => 'Excellent (A)', 4 => 'Good (B)', 3 => 'Competent (C)', 2 => 'Below Average (D)', 1 => 'Poor (E)']
        ],
        [
            'key' => 'communication',
            'score_column' => 'score_communication',
            'remark_column' => 'remark_communication',
            'label' => 'COMMUNICATION SKILLS',
            'example' => 'e.g. Verbal and written communications, asking questions, effective presentation',
            'maximum' => 5,
            'allowed_scores' => [5, 4, 3, 2, 1],
            'score_labels' => [5 => 'Excellent (A)', 4 => 'Good (B)', 3 => 'Competent (C)', 2 => 'Below Average (D)', 1 => 'Poor (E)']
        ],
        [
            'key' => 'motivation_commitment',
            'score_column' => 'score_motivation_commitment',
            'remark_column' => 'remark_motivation_commitment',
            'label' => 'MOTIVATION & COMMITMENT',
            'example' => 'e.g. aiming for perfection, devoting time necessary to meet challenging goals',
            'maximum' => 5,
            'allowed_scores' => [5, 4, 3, 2, 1],
            'score_labels' => [5 => 'Excellent (A)', 4 => 'Good (B)', 3 => 'Competent (C)', 2 => 'Below Average (D)', 1 => 'Poor (E)']
        ],
        [
            'key' => 'responsiveness_flexibility',
            'score_column' => 'score_responsiveness_flexibility',
            'remark_column' => 'remark_responsiveness_flexibility',
            'label' => 'RESPONSIVENESS & FLEXIBILITY',
            'example' => 'e.g. Adapting well to changing circumstances and taking interest in new opportunities',
            'maximum' => 5,
            'allowed_scores' => [5, 4, 3, 2, 1],
            'score_labels' => [5 => 'Excellent (A)', 4 => 'Good (B)', 3 => 'Competent (C)', 2 => 'Below Average (D)', 1 => 'Poor (E)']
        ],
        [
            'key' => 'analysis_judgement',
            'score_column' => 'score_analysis_judgement',
            'remark_column' => 'remark_analysis_judgement',
            'label' => 'ANALYSIS & JUDGEMENT OF PROBLEMS',
            'example' => 'e.g. identifying inter-relationships from a wide perspective & finding practical solutions to problems',
            'maximum' => 10,
            'allowed_scores' => [10, 8, 5, 3, 1],
            'score_labels' => [10 => 'Excellent (A)', 8 => 'Good (B)', 5 => 'Competent (C)', 3 => 'Below Average (D)', 1 => 'Poor (E)']
        ]
    ];
    foreach ($criteria as &$criterion) {
        $configured = $template['criteria'][$criterion['key']] ?? [];
        if (isset($configured['label'])) {
            $criterion['label'] = $configured['label'];
        }
        if (isset($configured['description'])) {
            $criterion['example'] = $configured['description'];
        }
    }
    unset($criterion);
    return $criteria;
}

function universityEvaluationTotal($evaluation) {
    if (isset($evaluation['form_total_score']) && $evaluation['form_total_score'] !== null) {
        return (float)$evaluation['form_total_score'];
    }
    $total = 0;
    foreach (universityEvaluationCriteria() as $criterion) {
        $total += (int)($evaluation[$criterion['score_column']] ?? 0);
    }
    return $total;
}

function universityEvaluationScoreOutcome($evaluation) {
    return universityEvaluationTotal($evaluation) >= 20
        ? 'Meets score-sheet minimum'
        : 'Below score-sheet minimum';
}

function getUniversityEvaluationMarksRegisterRows($facultyScope = null, $facultyFilter = null, $search = '', $limit = null, $offset = 0) {
    $conditions = ['1 = 1'];
    $params = [];

    if ($facultyScope !== null) {
        $conditions[] = 's.faculty_id = ?';
        $params[] = (int)$facultyScope;
    } elseif ($facultyFilter !== null && (int)$facultyFilter > 0) {
        $conditions[] = 's.faculty_id = ?';
        $params[] = (int)$facultyFilter;
    }

    if ($search !== '') {
        $conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ? OR i.title LIKE ? OR emp.company_name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $paginationSql = '';
    if ($limit !== null) {
        $limit = max(1, (int)$limit);
        $offset = max(0, (int)$offset);
        $paginationSql = " LIMIT $limit OFFSET $offset";
    }

    return dbFetchAll(
        "SELECT s.student_id, s.full_name AS student_name, s.student_number,
               s.registration_number, s.course, s.faculty_id,
               f.faculty_name, i.internship_id, i.title AS internship_title,
               i.academic_year, emp.company_name,
               lecturer.first_supervision_score_out_of_40,
               lecturer.second_supervision_score_out_of_40,
               lecturer.lecturer_remarks,
               employer_eval.employer_score_out_of_40,
               employer_eval.employer_remarks,
               CASE
                   WHEN lecturer.first_supervision_score_out_of_40 IS NOT NULL
                    AND lecturer.second_supervision_score_out_of_40 IS NOT NULL
                    AND employer_eval.employer_score_out_of_40 IS NOT NULL
                   THEN ROUND((
                       lecturer.first_supervision_score_out_of_40 +
                       lecturer.second_supervision_score_out_of_40 +
                       employer_eval.employer_score_out_of_40
                   ) / 3, 2)
                   ELSE NULL
               END AS combined_average_out_of_40
         FROM students s
         LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
         LEFT JOIN internships i ON i.student_id = s.student_id AND i.is_deleted = 0
         LEFT JOIN employers emp ON emp.employer_id = i.employer_id
         LEFT JOIN (
             SELECT ue.internship_id,
                    ROUND(AVG(CASE WHEN ue.supervision_number = 1
                        THEN COALESCE(ue.form_total_score, ue.score_technical_learning +
                             ue.score_planning_organising +
                             ue.score_professionalism +
                             ue.score_communication +
                             ue.score_motivation_commitment +
                             ue.score_responsiveness_flexibility +
                             ue.score_analysis_judgement)
                    END), 2) AS first_supervision_score_out_of_40,
                    ROUND(AVG(CASE WHEN ue.supervision_number = 2
                        THEN COALESCE(ue.form_total_score, ue.score_technical_learning +
                             ue.score_planning_organising +
                             ue.score_professionalism +
                             ue.score_communication +
                             ue.score_motivation_commitment +
                             ue.score_responsiveness_flexibility +
                             ue.score_analysis_judgement)
                    END), 2) AS second_supervision_score_out_of_40,
                    GROUP_CONCAT(
                        DISTINCT NULLIF(ue.general_remarks, '')
                        ORDER BY ue.submitted_at SEPARATOR ' | '
                    ) AS lecturer_remarks
             FROM university_supervisor_evaluations ue
             JOIN university_supervisors us ON us.supervisor_id = ue.supervisor_id
             WHERE ue.status = 'approved'
             GROUP BY ue.internship_id
         ) lecturer ON lecturer.internship_id = i.internship_id
         LEFT JOIN (
             SELECT e.internship_id,
                    ROUND(AVG(
                        COALESCE(e.assessment_total_score, (
                        e.score_performance +
                        e.score_communication +
                        e.score_initiative +
                        e.score_teamwork +
                        e.score_professionalism
                        ) * 40 / 25)), 2) AS employer_score_out_of_40,
                    GROUP_CONCAT(
                        DISTINCT NULLIF(e.comments, '')
                        ORDER BY e.submitted_at SEPARATOR ' | '
                    ) AS employer_remarks
             FROM evaluations e
             WHERE e.status = 'approved'
             GROUP BY e.internship_id
         ) employer_eval ON employer_eval.internship_id = i.internship_id
         WHERE " . implode(' AND ', $conditions) . "
         ORDER BY s.full_name, i.start_date DESC, i.internship_id DESC" . $paginationSql,
        $params
    );
}

function getUniversityEvaluationMarksRegisterCount($facultyScope = null, $facultyFilter = null, $search = '') {
    $conditions = ['1 = 1'];
    $params = [];

    if ($facultyScope !== null) {
        $conditions[] = 's.faculty_id = ?';
        $params[] = (int)$facultyScope;
    } elseif ($facultyFilter !== null && (int)$facultyFilter > 0) {
        $conditions[] = 's.faculty_id = ?';
        $params[] = (int)$facultyFilter;
    }

    if ($search !== '') {
        $conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ? OR i.title LIKE ? OR emp.company_name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    return (int)(dbFetchValue(
        "SELECT COUNT(*)
         FROM students s
         LEFT JOIN internships i ON i.student_id = s.student_id AND i.is_deleted = 0
         LEFT JOIN employers emp ON emp.employer_id = i.employer_id
         WHERE " . implode(' AND ', $conditions),
        $params
    ) ?: 0);
}
