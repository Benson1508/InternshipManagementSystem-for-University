<?php

class InternshipMarksException extends RuntimeException {
}

function internshipMarksSchemaReady() {
    $objects = (int)dbFetchValue(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name IN (?, ?, ?)',
        ['internship_mark_evaluations', 'presentation_sessions', 'internship_mark_results']
    );
    $publishFlag = (int)dbFetchValue(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ? AND column_name = ?',
        ['students', 'results_published']
    );
    $rubricColumns = (int)dbFetchValue(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name IN (?, ?, ?, ?, ?, ?, ?, ?)',
        [
            'internship_mark_evaluations',
            'score_organization_format',
            'score_chapter_one',
            'score_chapter_two',
            'score_chapter_three',
            'score_chapter_four',
            'score_references',
            'score_appendices',
            'score_presentation_skills',
        ]
    );
    $sessionScopeColumns = (int)dbFetchValue(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name IN (?, ?)',
        ['presentation_sessions', 'faculty_id', 'active_student_slot']
    );
    return $objects === 3 && $publishFlag === 1
        && $rubricColumns === 8 && $sessionScopeColumns === 2;
}

function internshipMarksGetMaximum($stage) {
    if ($stage === 'coursework') {
        return 40;
    }
    if ($stage === 'presentation') {
        return 60;
    }
    return null;
}

function internshipMarksGetCourseworkMark($studentId, $userId, $forUpdate = false) {
    return dbFetchOne(
        "SELECT id, score, locked
         FROM internship_mark_evaluations
         WHERE student_id = ? AND evaluator_id = ? AND stage = 'coursework'" .
        ($forUpdate ? ' FOR UPDATE' : ''),
        [(int)$studentId, (int)$userId]
    );
}

function internshipMarksPresentationCriteria($template = null) {
    if (isset($template['criteria']) && array_is_list($template['criteria'])) {
        return $template['criteria'];
    }

    $criteria = [
        'organization_format' => [
            'column' => 'score_organization_format',
            'label' => 'Organization of report by format given',
            'description' => 'Has the student followed the Departmental Report format?',
            'maximum' => 3,
        ],
        'chapter_one' => [
            'column' => 'score_chapter_one',
            'label' => 'Chapter One — Introduction',
            'description' => 'About 1–2 pages maximum; profile of the organization (5 pages maximum).',
            'maximum' => 10,
        ],
        'chapter_two' => [
            'column' => 'score_chapter_two',
            'label' => 'Chapter Two — Field Attachment Activities',
            'description' => 'About 5 pages maximum; technical areas covered during the internship (at least four).',
            'maximum' => 15,
        ],
        'chapter_three' => [
            'column' => 'score_chapter_three',
            'label' => 'Chapter Three — Emerging Issues / Discussion of Experiences',
            'description' => 'About 5 pages maximum.',
            'maximum' => 12,
        ],
        'chapter_four' => [
            'column' => 'score_chapter_four',
            'label' => 'Chapter Four — Conclusions and Recommendations',
            'description' => 'About 2 pages maximum.',
            'maximum' => 5,
        ],
        'references' => [
            'column' => 'score_references',
            'label' => 'References',
            'description' => 'At least five references.',
            'maximum' => 3,
        ],
        'appendices' => [
            'column' => 'score_appendices',
            'label' => 'Appendices',
            'description' => 'Applications, work documents, work plan, tools, code and other supporting material.',
            'maximum' => 2,
        ],
        'presentation_skills' => [
            'column' => 'score_presentation_skills',
            'label' => 'Presentation Skills',
            'description' => 'Delivery and communication during the report presentation.',
            'maximum' => 10,
        ],
    ];
    foreach ($criteria as $key => &$criterion) {
        $configured = $template['criteria'][$key] ?? [];
        if (isset($configured['label'])) {
            $criterion['label'] = $configured['label'];
        }
        if (isset($configured['description'])) {
            $criterion['description'] = $configured['description'];
        }
    }
    unset($criterion);
    return $criteria;
}

function internshipMarksValidatePresentationCriteria($submittedScores, $template = null) {
    if (!is_array($submittedScores)) {
        throw new InvalidArgumentException('Enter a score for every presentation scoresheet section.');
    }

    $scores = [];
    $criteria = internshipMarksPresentationCriteria($template);
    foreach ($criteria as $key => $criterion) {
        $id = $criterion['id'] ?? $criterion['key'] ?? $key;
        $maximum = $criterion['max_marks'] ?? $criterion['maximum'];
        $rawScore = $submittedScores[$id] ?? null;
        if (!is_scalar($rawScore) || !preg_match('/^\d+(?:\.\d{1,2})?$/', trim((string)$rawScore))) {
            throw new InvalidArgumentException('Enter a valid score for ' . $criterion['label'] . '.');
        }
        $score = (float)$rawScore;
        if ($score < 0 || $score > $maximum) {
            throw new InvalidArgumentException(
                $criterion['label'] . ' must be between 0 and ' . $maximum . '.'
            );
        }
        $scores[$id] = number_format($score, 2, '.', '');
    }
    if (count($submittedScores) !== count($criteria)) {
        throw new InvalidArgumentException('The submitted scores do not match this scoresheet version.');
    }

    return $scores;
}

function internshipMarksGetCourseworkAssignment($studentId, $userId, $role) {
    if ($role === 'supervisor') {
        return dbFetchOne(
            "SELECT i.internship_id
             FROM supervisor_assignments sa
             JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
             JOIN internships i ON i.internship_id = sa.internship_id
             WHERE i.student_id = ? AND us.user_id = ?
               AND us.status = 'active' AND sa.status = 'active'
               AND i.is_deleted = 0
             LIMIT 1",
            [$studentId, $userId]
        );
    }

    if ($role === 'employer') {
        return dbFetchOne(
            "SELECT i.internship_id
             FROM internships i
             JOIN employers e ON e.employer_id = i.employer_id
             WHERE i.student_id = ? AND e.user_id = ? AND i.is_deleted = 0
             LIMIT 1",
            [$studentId, $userId]
        );
    }

    return null;
}

function internshipMarksSubmitScore($studentId, $userId, $role, $stage, $rawScore, $formTemplateId = null, $formTemplate = null, $lockScore = true) {
    $maximum = internshipMarksGetMaximum($stage);
    if ($maximum === null) {
        throw new InvalidArgumentException('Choose a valid evaluation stage.');
    }
    $presentationScores = null;
    if ($stage === 'presentation') {
        $presentationScores = internshipMarksValidatePresentationCriteria($rawScore, $formTemplate);
        $score = array_sum(array_map('floatval', $presentationScores));
    } else {
        if (!is_scalar($rawScore) || !preg_match('/^\d+(?:\.\d{1,2})?$/', trim((string)$rawScore))) {
            throw new InvalidArgumentException('Enter a numeric score with up to two decimal places.');
        }
        $score = (float)$rawScore;
        if ($score < 0 || $score > $maximum) {
            throw new InvalidArgumentException('The score must be between 0 and ' . $maximum . '.');
        }
    }

    if ($stage === 'coursework' && !in_array($role, ['supervisor', 'employer'], true)) {
        throw new InternshipMarksException('Only an assigned supervisor or employer can score coursework.');
    }
    if ($stage === 'presentation' && !in_array($role, ['supervisor', 'admin'], true)) {
        throw new InternshipMarksException('Only a lecturer account can score a presentation.');
    }

    $evaluatorRole = $stage === 'presentation'
        ? 'panel_lecturer'
        : ($role === 'employer' ? 'employer' : 'uni_supervisor');
    $roleCapacity = $evaluatorRole === 'uni_supervisor' ? 2 : ($evaluatorRole === 'employer' ? 1 : 3);

    $ownsTransaction = !db()->getConnection()->inTransaction();
    if ($ownsTransaction) {
        dbBeginTransaction();
    }
    try {
        $student = dbFetchOne(
            'SELECT student_id, faculty_id, full_name FROM students WHERE student_id = ? FOR UPDATE',
            [$studentId]
        );
        if (!$student) {
            throw new InternshipMarksException('Student not found.');
        }

        $account = dbFetchOne(
            'SELECT role, admin_scope, faculty_id
             FROM users WHERE user_id = ? AND status = ? AND is_deleted = 0',
            [$userId, 'active']
        );
        $isFacultyAdministrator = $account
            && $account['role'] === 'supervisor'
            && $account['admin_scope'] === 'faculty';
        $isMainAdministrator = $account
            && $account['role'] === 'admin'
            && $account['admin_scope'] === 'main';
        if (!$account || $account['role'] !== $role
            || ($account['admin_scope'] !== null && !$isFacultyAdministrator && !$isMainAdministrator)
            || ($role === 'admin' && !$isMainAdministrator)) {
            throw new InternshipMarksException('An active participant account is required to submit this score.');
        }
        if ($isFacultyAdministrator
            && (int)$account['faculty_id'] !== (int)$student['faculty_id']) {
            throw new InternshipMarksException('This student is outside your faculty scope.');
        }

        if ($stage === 'coursework' && !internshipMarksGetCourseworkAssignment($studentId, $userId, $role)) {
            throw new InternshipMarksException('This student is not assigned to you.');
        }
        if ($stage === 'presentation') {
            $activeSession = dbFetchOne(
                "SELECT id FROM presentation_sessions
                 WHERE student_id = ? AND status = 'active'
                 ORDER BY id DESC LIMIT 1",
                [$studentId]
            );
            if (!$activeSession) {
                throw new InternshipMarksException('This student does not have an active presentation session.');
            }
            $lecturer = dbFetchOne(
                "SELECT supervisor_id FROM university_supervisors
                 WHERE user_id = ? AND status = 'active'",
                [$userId]
            );
            if (!$lecturer && !$isMainAdministrator) {
                throw new InternshipMarksException('An active lecturer profile is required to score a presentation.');
            }
        }

        $existing = dbFetchOne(
            'SELECT id, locked FROM internship_mark_evaluations
             WHERE student_id = ? AND evaluator_id = ? AND stage = ? FOR UPDATE',
            [$studentId, $userId, $stage]
        );
        if ($existing && (int)$existing['locked'] === 1) {
            throw new InternshipMarksException('Your score has already been submitted and is locked.');
        }

        if (!$existing) {
            $roleCount = (int)dbFetchValue(
                'SELECT COUNT(*) FROM internship_mark_evaluations
                 WHERE student_id = ? AND stage = ? AND evaluator_role = ?',
                [$studentId, $stage, $evaluatorRole]
            );
            if ($roleCount >= $roleCapacity) {
                throw new InternshipMarksException('All score slots for this evaluator role have been filled.');
            }
            $columns = ['student_id', 'evaluator_id', 'stage', 'evaluator_role', 'score', 'max_score'];
            $placeholders = ['?', '?', '?', '?', '?', '?'];
            $params = [$studentId, $userId, $stage, $evaluatorRole, number_format($score, 2, '.', ''), $maximum];
            if ($presentationScores !== null) {
                $columns[] = 'form_template_id';
                $placeholders[] = '?';
                $params[] = $formTemplateId;
                $columns[] = 'criteria_scores_json';
                $placeholders[] = '?';
                $params[] = json_encode($presentationScores, JSON_THROW_ON_ERROR);
                foreach (internshipMarksPresentationCriteria() as $key => $criterion) {
                    $columns[] = $criterion['column'];
                    $placeholders[] = '?';
                    $params[] = $presentationScores[$key] ?? 0;
                }
            }
            $columns[] = 'locked';
            $placeholders[] = '?';
            $params[] = $lockScore ? 1 : 0;
            dbExecute(
                'INSERT INTO internship_mark_evaluations (' . implode(', ', $columns) . ')
                 VALUES (' . implode(', ', $placeholders) . ')',
                $params
            );
        } else {
            $updates = [
                'evaluator_role = ?',
                'score = ?',
                'max_score = ?',
                'submitted_at = CURRENT_TIMESTAMP',
                'locked = ?',
            ];
            $params = [$evaluatorRole, number_format($score, 2, '.', ''), $maximum, $lockScore ? 1 : 0];
            if ($presentationScores !== null) {
                $updates[] = 'form_template_id = ?';
                $params[] = $formTemplateId;
                $updates[] = 'criteria_scores_json = ?';
                $params[] = json_encode($presentationScores, JSON_THROW_ON_ERROR);
                foreach (internshipMarksPresentationCriteria() as $key => $criterion) {
                    $updates[] = $criterion['column'] . ' = ?';
                    $params[] = $presentationScores[$key] ?? 0;
                }
            }
            $params[] = (int)$existing['id'];
            dbExecute(
                'UPDATE internship_mark_evaluations SET ' . implode(', ', $updates) . '
                 WHERE id = ? AND locked = 0',
                $params
            );
        }

        if ($ownsTransaction) {
            dbCommit();
        }
    } catch (Throwable $exception) {
        if ($ownsTransaction && db()->getConnection()->inTransaction()) {
            dbRollback();
        }
        throw $exception;
    }
}

function internshipMarksSaveCourseworkDraft($studentId, $userId, $role, $rawScore) {
    internshipMarksSubmitScore(
        $studentId,
        $userId,
        $role,
        'coursework',
        $rawScore,
        null,
        null,
        false
    );
}

function internshipMarksDeleteCourseworkDraft($studentId, $userId, $role) {
    if (!in_array($role, ['supervisor', 'employer'], true)) {
        throw new InternshipMarksException('Only an assigned supervisor or employer can manage coursework marks.');
    }

    $ownsTransaction = !db()->getConnection()->inTransaction();
    if ($ownsTransaction) {
        dbBeginTransaction();
    }
    try {
        if (!dbFetchOne('SELECT student_id FROM students WHERE student_id = ? FOR UPDATE', [(int)$studentId])) {
            throw new InternshipMarksException('Student not found.');
        }
        $account = dbFetchOne(
            'SELECT role FROM users WHERE user_id = ? AND status = ? AND is_deleted = 0',
            [(int)$userId, 'active']
        );
        if (!$account || $account['role'] !== $role) {
            throw new InternshipMarksException('An active participant account is required to manage this score.');
        }
        if (!internshipMarksGetCourseworkAssignment($studentId, $userId, $role)) {
            throw new InternshipMarksException('This student is not assigned to you.');
        }
        $existing = internshipMarksGetCourseworkMark($studentId, $userId, true);
        if ($existing && (int)$existing['locked'] === 1) {
            throw new InternshipMarksException('Your score has already been submitted and is locked.');
        }
        if ($existing) {
            dbExecute(
                "DELETE FROM internship_mark_evaluations
                 WHERE student_id = ? AND evaluator_id = ? AND stage = 'coursework' AND locked = 0",
                [(int)$studentId, (int)$userId]
            );
        }
        if ($ownsTransaction) {
            dbCommit();
        }
    } catch (Throwable $exception) {
        if ($ownsTransaction && db()->getConnection()->inTransaction()) {
            dbRollback();
        }
        throw $exception;
    }
}

function internshipMarksLockCourseworkDraft($studentId, $userId, $role) {
    if (!in_array($role, ['supervisor', 'employer'], true)) {
        throw new InternshipMarksException('Only an assigned lecturer or employer can submit coursework marks.');
    }

    $ownsTransaction = !db()->getConnection()->inTransaction();
    if ($ownsTransaction) {
        dbBeginTransaction();
    }
    try {
        $student = dbFetchOne(
            'SELECT student_id, faculty_id FROM students WHERE student_id = ? FOR UPDATE',
            [$studentId]
        );
        if (!$student) {
            throw new InternshipMarksException('Student not found.');
        }

        $account = dbFetchOne(
            'SELECT role, admin_scope, faculty_id
             FROM users WHERE user_id = ? AND status = ? AND is_deleted = 0',
            [$userId, 'active']
        );
        $isFacultyAdministrator = $account
            && $account['role'] === 'supervisor'
            && $account['admin_scope'] === 'faculty';
        $isMainAdministrator = $account
            && $account['role'] === 'admin'
            && $account['admin_scope'] === 'main';
        if (!$account || $account['role'] !== $role
            || ($account['admin_scope'] !== null && !$isFacultyAdministrator && !$isMainAdministrator)
            || ($role === 'admin' && !$isMainAdministrator)) {
            throw new InternshipMarksException('An active participant account is required to submit this score.');
        }
        if ($isFacultyAdministrator
            && (int)$account['faculty_id'] !== (int)$student['faculty_id']) {
            throw new InternshipMarksException('This student is outside your faculty scope.');
        }
        if (!internshipMarksGetCourseworkAssignment($studentId, $userId, $role)) {
            throw new InternshipMarksException('This student is not assigned to you.');
        }

        $draft = dbFetchOne(
            "SELECT id, score, max_score FROM internship_mark_evaluations
             WHERE student_id = ? AND evaluator_id = ? AND stage = 'coursework' AND locked = 0
             FOR UPDATE",
            [$studentId, $userId]
        );
        if (!$draft) {
            throw new InternshipMarksException('Evaluate this student before submitting coursework marks.');
        }

        $statement = dbExecute(
            "UPDATE internship_mark_evaluations
             SET locked = 1, submitted_at = CURRENT_TIMESTAMP
             WHERE id = ? AND locked = 0",
            [(int)$draft['id']]
        );
        if ($statement->rowCount() !== 1) {
            throw new InternshipMarksException('The coursework evaluation changed. Refresh and try again.');
        }

        if ($role === 'supervisor') {
            $facultyAdmins = dbFetchAll(
                "SELECT user_id FROM users
                 WHERE role = 'supervisor' AND admin_scope = 'faculty'
                   AND faculty_id = ? AND status = 'active' AND is_deleted = 0",
                [(int)$student['faculty_id']]
            );
            if (!$facultyAdmins) {
                throw new InternshipMarksException(
                    'Coursework marks were not submitted because no active faculty administrator is configured to receive the notification.'
                );
            }

            $lecturerName = dbFetchValue(
                "SELECT full_name FROM university_supervisors
                 WHERE user_id = ? AND status = 'active'",
                [$userId]
            ) ?: 'A lecturer';
            $message = sprintf(
                '%s submitted coursework marks for %s (%s / %s).',
                $lecturerName,
                $student['full_name'],
                number_format((float)$draft['score'], 2),
                (int)$draft['max_score']
            );
            foreach ($facultyAdmins as $facultyAdmin) {
                try {
                    $notificationId = createNotification(
                        (int)$facultyAdmin['user_id'],
                        $message,
                        BASE_URL . '/admin/evaluations/marks.php'
                    );
                } catch (Throwable $notificationError) {
                    throw new InternshipMarksException(
                        'Coursework marks were not submitted because a faculty administrator could not be notified.',
                        0,
                        $notificationError
                    );
                }
                if (!$notificationId) {
                    throw new InternshipMarksException(
                        'Coursework marks were not submitted because a faculty administrator could not be notified.'
                    );
                }
            }
        }

        if ($ownsTransaction) {
            dbCommit();
        }
    } catch (Throwable $exception) {
        if ($ownsTransaction && db()->getConnection()->inTransaction()) {
            dbRollback();
        }
        throw $exception;
    }
}

function internshipMarksGetStageCounts($studentId, $stage) {
    $counts = dbFetchOne(
        'SELECT COUNT(*) AS submitted,
                SUM(CASE WHEN evaluator_role = ? THEN 1 ELSE 0 END) AS panel_submitted
         FROM internship_mark_evaluations
         WHERE student_id = ? AND stage = ? AND locked = 1',
        ['panel_lecturer', $studentId, $stage]
    );
    return $counts ?: ['submitted' => 0, 'panel_submitted' => 0];
}

function internshipMarksGetResult($studentId) {
    return dbFetchOne(
        'SELECT coursework_mark, presentation_mark, final_mark
         FROM internship_mark_results
         WHERE student_id = ?',
        [$studentId]
    );
}
