<?php
// Shared helpers for structured weekly logbook reports.

function isWeeklyLogbookReport($report) {
    return isset($report['report_type'], $report['title'], $report['file_path'])
        && $report['report_type'] === 'other'
        && preg_match('/^Weekly Logbook - Week \d+$/', $report['title']) === 1
        && preg_match('/^weekly_logbook_[a-f0-9]{32}\.json$/', basename($report['file_path'])) === 1;
}

function readWeeklyLogbookData($report) {
    if (!isWeeklyLogbookReport($report)) {
        return null;
    }

    $filePath = REPORT_UPLOAD_PATH . '/weekly-logbooks/' . basename($report['file_path']);
    if (!is_file($filePath) || !is_readable($filePath)) {
        return null;
    }

    $contents = file_get_contents($filePath);
    if ($contents === false) {
        return null;
    }

    $data = json_decode($contents, true);
    if (!is_array($data)) {
        return null;
    }

    if (!empty($report['student_id'])) {
        $student = dbFetchOne(
            'SELECT faculty_id FROM students WHERE student_id = ?',
            [(int)$report['student_id']]
        );
        if ($student && !empty($student['faculty_id'])) {
            $data['sections'] = getFacultyWeeklyLogbookSections((int)$student['faculty_id']);
        }
    }

    return $data;
}

function weeklyLogbookEscape($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function weeklyLogbookDefaultSections() {
    return [
        [
            'title' => 'Section A - Achievements during this period',
            'fields' => [
                ['key' => 'work_done', 'label' => 'What work have you done this period? Identify projects and tasks.'],
                ['key' => 'technical_skills', 'label' => 'What technical skills were needed? Relate them to your technical learning objectives.'],
                ['key' => 'personal_social_skills', 'label' => 'What personal or social skills were needed? Relate them to your personal learning objectives.'],
                ['key' => 'new_knowledge', 'label' => 'What new knowledge was needed?'],
                ['key' => 'knowledge_acquisition', 'label' => 'How did you acquire the new knowledge and skills needed?'],
                ['key' => 'targets_met', 'label' => 'Have the targets identified last period been met?'],
                ['key' => 'targets_explanation', 'label' => 'If not, why not? Include the targets and their status.'],
                ['key' => 'problems', 'label' => 'What problems have you encountered this period?'],
                ['key' => 'how_overcome', 'label' => 'How did you overcome them?'],
                ['key' => 'lessons_learned', 'label' => 'What are the main lessons you have learnt during this period?'],
            ],
        ],
        [
            'title' => 'Section B - Plans for next period',
            'fields' => [
                ['key' => 'next_period_plans', 'label' => 'What are your planned activities and targets for next period?'],
            ],
        ],
        [
            'title' => 'Section C - Could your placement be improved?',
            'fields' => [
                ['key' => 'placement_improvements', 'label' => 'If yes, how could your placement be improved?'],
            ],
        ],
    ];
}

function normalizeWeeklyLogbookSections($sections) {
    if (!is_array($sections) || count($sections) < 1 || count($sections) > 10) {
        return null;
    }

    $normalized = [];
    $usedKeys = [];
    $totalFields = 0;

    foreach ($sections as $section) {
        if (!is_array($section)) {
            return null;
        }

        if (!isset($section['title']) || !is_scalar($section['title'])) {
            return null;
        }
        $title = trim((string)$section['title']);
        $fields = $section['fields'] ?? null;
        if ($title === '' || mb_strlen($title, 'UTF-8') > 120
            || !is_array($fields) || count($fields) < 1 || count($fields) > 20) {
            return null;
        }

        $normalizedFields = [];
        foreach ($fields as $field) {
            if (!is_array($field)) {
                return null;
            }

            if (!isset($field['label']) || !is_scalar($field['label'])
                || (isset($field['key']) && !is_scalar($field['key']))) {
                return null;
            }
            $label = trim((string)$field['label']);
            if ($label === '' || mb_strlen($label, 'UTF-8') > 300) {
                return null;
            }

            $key = strtolower(trim((string)($field['key'] ?? '')));
            $key = preg_replace('/[^a-z0-9_]+/', '_', $key);
            $key = trim($key, '_');
            if ($key === '' || !preg_match('/^[a-z]/', $key)) {
                $key = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $label), '_'));
            }
            if ($key === '' || !preg_match('/^[a-z]/', $key)) {
                $key = 'question';
            }
            $key = substr($key, 0, 48);

            $baseKey = $key;
            $suffix = 2;
            while (isset($usedKeys[$key])) {
                $key = substr($baseKey, 0, 45) . '_' . $suffix;
                $suffix++;
            }
            $usedKeys[$key] = true;
            $normalizedFields[] = ['key' => $key, 'label' => $label];
            $totalFields++;
        }

        $normalized[] = ['title' => $title, 'fields' => $normalizedFields];
    }

    return $totalFields <= 60 ? $normalized : null;
}

function getFacultyWeeklyLogbookSections($facultyId) {
    $template = dbFetchOne(
        'SELECT template_json FROM faculty_logbook_templates WHERE faculty_id = ?',
        [(int)$facultyId]
    );

    if (!$template) {
        return weeklyLogbookDefaultSections();
    }

    try {
        $decoded = json_decode($template['template_json'], true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        error_log('Invalid weekly logbook template JSON for faculty ' . (int)$facultyId . ': ' . $e->getMessage());
        throw new RuntimeException('The faculty logbook format could not be loaded.');
    }

    $sections = normalizeWeeklyLogbookSections($decoded);
    if ($sections === null) {
        error_log('Invalid weekly logbook template structure for faculty ' . (int)$facultyId . '.');
        throw new RuntimeException('The faculty logbook format is invalid. Contact your faculty administrator.');
    }

    return $sections;
}

function renderWeeklyLogbookSections($data) {
    $answers = isset($data['answers']) && is_array($data['answers']) ? $data['answers'] : [];
    $sections = isset($data['sections'])
        ? normalizeWeeklyLogbookSections($data['sections'])
        : weeklyLogbookDefaultSections();
    if ($sections === null) {
        error_log('Invalid weekly logbook section snapshot in a submitted report.');
        $sections = weeklyLogbookDefaultSections();
    }

    $html = '';

    foreach ($sections as $section) {
        $html .= '<section class="weekly-logbook-section"><h2>' . weeklyLogbookEscape($section['title']) . '</h2>';
        foreach ($section['fields'] as $field) {
            $answer = trim((string)($answers[$field['key']] ?? ''));
            $html .= '<div class="weekly-logbook-answer"><h3>' . weeklyLogbookEscape($field['label']) . '</h3>';
            $html .= $answer === ''
                ? '<p class="weekly-logbook-empty">No response provided.</p>'
                : '<p>' . nl2br(weeklyLogbookEscape($answer)) . '</p>';
            $html .= '</div>';
        }
        $html .= '</section>';
    }

    return $html;
}

function weeklyLogbookDocumentHtml($report, $data) {
    $weekNumber = (int)($data['week_number'] ?? 0);
    $recordDate = (string)($data['record_date'] ?? '');
    $dateLabel = $recordDate !== '' ? formatDate($recordDate, 'j F, Y') : 'Not provided';

    return '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>' . weeklyLogbookEscape($report['title'] ?? 'Weekly Logbook') . '</title>
<style>
body{font-family:Arial,sans-serif;color:#253247;line-height:1.6;margin:0;background:#f4f6f9}
.document{max-width:900px;margin:30px auto;padding:40px;background:#fff;border:1px solid #dce2e9}
h1{margin:0 0 20px;color:#294e78}h2{font-size:19px;color:#294e78;border-bottom:1px solid #dce2e9;padding-bottom:8px}
h3{font-size:15px;margin:0 0 8px}.meta{display:grid;grid-template-columns:1fr 1fr;gap:10px 28px;margin:20px 0 32px}
.meta div{padding:8px 0;border-bottom:1px solid #edf0f3}.label{font-size:12px;text-transform:uppercase;color:#657186;font-weight:bold;display:block}
.weekly-logbook-section{margin:28px 0}.weekly-logbook-answer{margin:20px 0}.weekly-logbook-answer p{white-space:normal;margin:0}
.weekly-logbook-empty{color:#687386;font-style:italic}
@media print{body{background:#fff}.document{border:0;margin:0 auto;padding:10mm;max-width:none}}
@media(max-width:640px){.document{margin:0;padding:22px}.meta{grid-template-columns:1fr}}
</style>
</head>
<body>
<main class="document">
<h1>Log Book - Periodic Record and Analysis</h1>
<div class="meta">
<div><span class="label">Name</span>' . weeklyLogbookEscape($report['student_name'] ?? '') . '</div>
<div><span class="label">Registration No.</span>' . weeklyLogbookEscape($report['registration_number'] ?? '') . '</div>
<div><span class="label">Company</span>' . weeklyLogbookEscape($report['company_name'] ?? '') . '</div>
<div><span class="label">Date</span>' . weeklyLogbookEscape($dateLabel) . '</div>
<div><span class="label">Week No.</span>' . ($weekNumber > 0 ? weeklyLogbookEscape($weekNumber) : 'Not provided') . '</div>
<div><span class="label">Internship</span>' . weeklyLogbookEscape($report['internship_title'] ?? '') . '</div>
</div>
' . renderWeeklyLogbookSections($data) . '
</main>
</body>
</html>';
}
