<?php

function evaluationFormTypes() {
    return [
        'employer' => 'Employer evaluation',
        'university_supervisor' => 'University supervisor evaluation',
        'presentation' => 'Presentation scoresheet',
    ];
}

function evaluationFormTemplatesSchemaReady() {
    static $schemaReady = null;
    if ($schemaReady !== null) {
        return $schemaReady;
    }

    $objects = (int)dbFetchValue(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?',
        ['evaluation_form_templates']
    );
    if ($objects !== 1) {
        $schemaReady = false;
        return $schemaReady;
    }

    foreach ([
        ['evaluations', 'form_template_id'],
        ['evaluations', 'assessment_responses_json'],
        ['evaluations', 'assessment_total_score'],
        ['university_supervisor_evaluations', 'form_template_id'],
        ['university_supervisor_evaluations', 'form_responses_json'],
        ['university_supervisor_evaluations', 'form_total_score'],
        ['internship_mark_evaluations', 'form_template_id'],
        ['internship_mark_evaluations', 'criteria_scores_json'],
    ] as $column) {
        if ((int)dbFetchValue(
            'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
            $column
        ) !== 1) {
            $schemaReady = false;
            return $schemaReady;
        }
    }
    $schemaReady = true;
    return $schemaReady;
}

function evaluationFormMaximumScore($formType) {
    $maximums = [
        'employer' => 40,
        'university_supervisor' => 40,
        'presentation' => 60,
    ];
    if (!isset($maximums[$formType])) {
        throw new InvalidArgumentException('Choose a valid evaluation form.');
    }
    return $maximums[$formType];
}

function evaluationFormDefaults($formType) {
    if ($formType === 'employer') {
        $criteria = [];
        foreach (industryAssessmentObjectives() as $key => $label) {
            $criteria[] = [
                'id' => $key,
                'label' => $label,
                'description' => '',
                'max_marks' => 4,
            ];
        }
        return [
            'title' => 'Industry Supervisor Assessment Form',
            'instructions' => 'Assess each section and award marks up to the maximum shown. The total possible score is 40.',
            'criteria' => $criteria,
        ];
    }

    if ($formType === 'university_supervisor') {
        $criteria = [];
        foreach (universityEvaluationCriteria() as $criterion) {
            $criteria[] = [
                'id' => $criterion['key'],
                'label' => $criterion['label'],
                'description' => $criterion['example'],
                'max_marks' => $criterion['maximum'],
            ];
        }
        return [
            'title' => 'Internship Supervision Score Sheet',
            'instructions' => 'At the end of Industrial Training period, students will be assessed to determine their grade. The grade will be based on marks acquired from all evaluation methods and the minimum passing percentage is 50%. Fail grade will also be given to those who fail to submit the industrial training full report or turn up for presentation.',
            'criteria' => $criteria,
        ];
    }

    if ($formType === 'presentation') {
        $criteria = [];
        foreach (internshipMarksPresentationCriteria() as $key => $criterion) {
            $criteria[] = [
                'id' => $key,
                'label' => $criterion['label'],
                'description' => $criterion['description'],
                'max_marks' => $criterion['maximum'],
            ];
        }
        return [
            'title' => 'Marksheet for Internship Report Presentation',
            'instructions' => 'Assess each section using the fixed marks allocated. The total possible score is 60.',
            'criteria' => $criteria,
        ];
    }

    throw new InvalidArgumentException('Choose a valid evaluation form.');
}

function evaluationFormNormalizeTemplate($formType, $template) {
    $defaults = evaluationFormDefaults($formType);
    if (!is_array($template) || !is_array($template['criteria'] ?? null)) {
        throw new InvalidArgumentException('The form template is incomplete.');
    }

    $normalized = [];
    foreach (['title' => 140, 'instructions' => 1000] as $field => $maximumLength) {
        $value = $template[$field] ?? null;
        if (!is_string($value)) {
            throw new InvalidArgumentException('Enter a valid form title and instructions.');
        }
        $value = trim($value);
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        if ($value === '' || $length > $maximumLength) {
            throw new InvalidArgumentException(
                ucfirst($field) . ' must be between 1 and ' . $maximumLength . ' characters.'
            );
        }
        $normalized[$field] = $value;
    }

    $rawCriteria = $template['criteria'];
    $criteriaKeys = array_keys($rawCriteria);
    $isList = $criteriaKeys === range(0, count($criteriaKeys) - 1);
    if (!$isList) {
        $legacyCriteria = [];
        foreach ($defaults['criteria'] as $defaultCriterion) {
            $legacy = $rawCriteria[$defaultCriterion['id']] ?? null;
            if (!is_array($legacy)) {
                throw new InvalidArgumentException('Every existing section must be included.');
            }
            $legacyCriteria[] = [
                'id' => $defaultCriterion['id'],
                'label' => $legacy['label'] ?? $defaultCriterion['label'],
                'description' => $legacy['description'] ?? $legacy['example'] ?? $defaultCriterion['description'],
                'max_marks' => $legacy['max_marks'] ?? $defaultCriterion['max_marks'],
            ];
        }
        if (count($rawCriteria) !== count($defaults['criteria'])) {
            throw new InvalidArgumentException('The saved form template has an unsupported section structure.');
        }
        $rawCriteria = $legacyCriteria;
    }

    if (count($rawCriteria) < 1 || count($rawCriteria) > 30) {
        throw new InvalidArgumentException('A form must contain between 1 and 30 sections.');
    }

    $normalized['criteria'] = [];
    $seenIds = [];
    $totalMarks = 0.0;
    foreach ($rawCriteria as $criterion) {
        if (!is_array($criterion)) {
            throw new InvalidArgumentException('Each section must contain a title, instructions, and marks.');
        }
        $idValue = $criterion['id'] ?? '';
        $id = is_string($idValue) ? trim($idValue) : '';
        if ($id === '') {
            $id = 'section_' . bin2hex(random_bytes(8));
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) || isset($seenIds[$id])) {
            throw new InvalidArgumentException('Each section must have a unique valid identifier.');
        }
        $seenIds[$id] = true;

        foreach (['label' => 160, 'description' => 500] as $field => $maximumLength) {
            $value = $criterion[$field] ?? '';
            if (!is_string($value)) {
                throw new InvalidArgumentException('Enter valid text for every section.');
            }
            $value = trim($value);
            $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
            if (($field === 'label' && $value === '') || $length > $maximumLength) {
                throw new InvalidArgumentException(
                    'Section ' . $field . ' must be ' .
                    ($field === 'label' ? 'non-empty and ' : '') .
                    'no more than ' . $maximumLength . ' characters.'
                );
            }
            $normalizedCriterion[$field] = $value;
        }

        $rawMaximum = $criterion['max_marks'] ?? null;
        if (!is_scalar($rawMaximum)
            || !preg_match('/^\d+(?:\.\d{1,2})?$/', trim((string)$rawMaximum))) {
            throw new InvalidArgumentException('Enter a valid mark allocation for every section.');
        }
        $maximum = round((float)$rawMaximum, 2);
        if ($maximum <= 0 || $maximum > evaluationFormMaximumScore($formType)) {
            throw new InvalidArgumentException(
                'Section marks must be greater than 0 and no more than ' .
                evaluationFormMaximumScore($formType) . '.'
            );
        }
        $totalMarks += $maximum;
        $normalized['criteria'][] = [
            'id' => $id,
            'label' => $normalizedCriterion['label'],
            'description' => $normalizedCriterion['description'],
            'max_marks' => $maximum,
        ];
    }

    if (abs(round($totalMarks, 2) - evaluationFormMaximumScore($formType)) > 0.001) {
        throw new InvalidArgumentException(
            'Section marks must add up to exactly ' . evaluationFormMaximumScore($formType) . '.'
        );
    }

    return $normalized;
}

function evaluationFormValidateScores($template, $submittedScores) {
    if (!is_array($submittedScores)) {
        throw new InvalidArgumentException('Enter a score for every section.');
    }
    $criteria = $template['criteria'] ?? null;
    if (!is_array($criteria) || count($criteria) < 1) {
        throw new RuntimeException('The evaluation form has no valid sections.');
    }

    $scores = [];
    foreach ($criteria as $criterion) {
        $id = $criterion['id'];
        $rawScore = $submittedScores[$id] ?? null;
        if (!is_scalar($rawScore)
            || !preg_match('/^\d+(?:\.\d{1,2})?$/', trim((string)$rawScore))) {
            throw new InvalidArgumentException('Enter a valid score for ' . $criterion['label'] . '.');
        }
        $score = round((float)$rawScore, 2);
        if ($score < 0 || $score > (float)$criterion['max_marks']) {
            throw new InvalidArgumentException(
                $criterion['label'] . ' must be between 0 and ' . $criterion['max_marks'] . '.'
            );
        }
        $scores[$id] = $score;
    }

    if (count($submittedScores) !== count($criteria)) {
        throw new InvalidArgumentException('The submitted scores do not match this form version.');
    }
    return $scores;
}

function evaluationFormValidateDraftScores($template, $submittedScores) {
    if (!is_array($submittedScores)) {
        throw new InvalidArgumentException('Enter valid scores for the sections you have completed.');
    }
    $criteria = $template['criteria'] ?? null;
    if (!is_array($criteria) || count($criteria) < 1) {
        throw new RuntimeException('The evaluation form has no valid sections.');
    }

    $criteriaById = [];
    foreach ($criteria as $criterion) {
        $criteriaById[$criterion['id']] = $criterion;
    }
    foreach ($submittedScores as $id => $rawScore) {
        if (!array_key_exists((string)$id, $criteriaById)) {
            throw new InvalidArgumentException('The saved scores do not match this form version.');
        }
    }

    $scores = [];
    foreach ($criteria as $criterion) {
        $id = $criterion['id'];
        $rawScore = $submittedScores[$id] ?? null;
        if ($rawScore === null || (is_string($rawScore) && trim($rawScore) === '')) {
            continue;
        }
        if (!is_scalar($rawScore)
            || !preg_match('/^\d+(?:\.\d{1,2})?$/', trim((string)$rawScore))) {
            throw new InvalidArgumentException('Enter a valid score for ' . $criterion['label'] . '.');
        }
        $score = round((float)$rawScore, 2);
        if ($score < 0 || $score > (float)$criterion['max_marks']) {
            throw new InvalidArgumentException(
                $criterion['label'] . ' must be between 0 and ' . $criterion['max_marks'] . '.'
            );
        }
        $scores[$id] = $score;
    }
    return $scores;
}

function evaluationFormDecodeScores($responsesJson, $template) {
    $decoded = json_decode((string)$responsesJson, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('The saved evaluation section scores are invalid.');
    }
    try {
        return evaluationFormValidateScores($template, $decoded);
    } catch (InvalidArgumentException $exception) {
        throw new RuntimeException('The saved evaluation section scores do not match their form version.', 0, $exception);
    }
}

function evaluationFormDecodeDraftScores($responsesJson, $template) {
    $decoded = json_decode((string)$responsesJson, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('The saved draft responses are invalid.');
    }
    try {
        return evaluationFormValidateDraftScores($template, $decoded);
    } catch (InvalidArgumentException $exception) {
        throw new RuntimeException('The saved draft responses do not match their form version.', 0, $exception);
    }
}

function evaluationFormScoresTotal($scores) {
    return round(array_sum(array_map('floatval', $scores)), 2);
}

function evaluationFormGetPublished($formType, $facultyId = null) {
    static $latestPublishedByType = [];
    if (!array_key_exists($formType, evaluationFormTypes())) {
        throw new InvalidArgumentException('Choose a valid evaluation form.');
    }
    $default = ['id' => null, 'scope_faculty_id' => 0, 'version' => 0, 'template' => evaluationFormDefaults($formType)];
    if (!evaluationFormTemplatesSchemaReady()) {
        throw new RuntimeException('Evaluation form templates are not initialized. Import database/20261211_add_evaluation_form_templates.sql and database/20261212_expand_evaluation_form_templates.sql.');
    }

    if (!array_key_exists($formType, $latestPublishedByType)) {
        $rows = dbFetchAll(
            'SELECT t.form_template_id, t.scope_faculty_id, t.version, t.template_json
             FROM evaluation_form_templates t
             JOIN (
                 SELECT scope_faculty_id, MAX(version) AS version
                 FROM evaluation_form_templates
                 WHERE form_type = ?
                 GROUP BY scope_faculty_id
             ) latest
               ON latest.scope_faculty_id = t.scope_faculty_id
              AND latest.version = t.version
             WHERE t.form_type = ?',
            [$formType, $formType]
        );
        $latestPublishedByType[$formType] = [];
        foreach ($rows as $publishedRow) {
            $latestPublishedByType[$formType][(int)$publishedRow['scope_faculty_id']] = $publishedRow;
        }
    }
    $scopeFacultyId = $facultyId !== null ? (int)$facultyId : 0;
    $row = $scopeFacultyId > 0
        ? ($latestPublishedByType[$formType][$scopeFacultyId] ?? $latestPublishedByType[$formType][0] ?? null)
        : ($latestPublishedByType[$formType][0] ?? null);

    if (!$row) {
        return $default;
    }
    $decoded = json_decode((string)$row['template_json'], true);
    if (!is_array($decoded)) {
        throw new RuntimeException('The published evaluation form template is invalid.');
    }
    return [
        'id' => (int)$row['form_template_id'],
        'scope_faculty_id' => (int)$row['scope_faculty_id'],
        'version' => (int)$row['version'],
        'template' => evaluationFormNormalizeTemplate($formType, $decoded),
    ];
}

function evaluationFormGetById($formType, $templateId) {
    static $templatesById = [];
    if ($templateId === null || (int)$templateId <= 0) {
        return ['id' => null, 'template' => evaluationFormDefaults($formType)];
    }
    $cacheKey = $formType . ':' . (int)$templateId;
    if (!array_key_exists($cacheKey, $templatesById)) {
        $templatesById[$cacheKey] = dbFetchOne(
            'SELECT form_template_id, template_json
             FROM evaluation_form_templates
             WHERE form_template_id = ? AND form_type = ?',
            [(int)$templateId, $formType]
        );
    }
    $row = $templatesById[$cacheKey];
    if (!$row) {
        throw new RuntimeException('The evaluation form version attached to this record was not found.');
    }
    $decoded = json_decode((string)$row['template_json'], true);
    if (!is_array($decoded)) {
        throw new RuntimeException('The evaluation form version attached to this record is invalid.');
    }
    return [
        'id' => (int)$row['form_template_id'],
        'template' => evaluationFormNormalizeTemplate($formType, $decoded),
    ];
}

function evaluationFormPublish($formType, $facultyId, $template, $userId) {
    if (!array_key_exists($formType, evaluationFormTypes())) {
        throw new InvalidArgumentException('Choose a valid evaluation form.');
    }
    $normalized = evaluationFormNormalizeTemplate($formType, $template);
    $scopeFacultyId = max(0, (int)$facultyId);
    $version = (int)dbFetchValue(
        'SELECT COALESCE(MAX(version), 0) + 1
         FROM evaluation_form_templates
         WHERE form_type = ? AND scope_faculty_id = ?',
        [$formType, $scopeFacultyId]
    );
    $templateId = dbInsert('evaluation_form_templates', [
        'form_type' => $formType,
        'scope_faculty_id' => $scopeFacultyId,
        'version' => $version,
        'template_json' => json_encode($normalized, JSON_THROW_ON_ERROR),
        'published_by' => (int)$userId,
        'published_at' => date('Y-m-d H:i:s'),
    ]);
    if (!$templateId) {
        throw new RuntimeException('The form revision could not be published.');
    }
    return ['id' => (int)$templateId, 'version' => $version, 'template' => $normalized];
}
