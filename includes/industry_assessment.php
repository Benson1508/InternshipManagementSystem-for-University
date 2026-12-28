<?php

function industryAssessmentObjectives($template = null) {
    if (isset($template['criteria']) && array_is_list($template['criteria'])) {
        $objectives = [];
        foreach ($template['criteria'] as $criterion) {
            $objectives[$criterion['id']] = $criterion['label'];
        }
        return $objectives;
    }

    $objectives = [
        'business_knowledge' => 'Business Knowledge',
        'professional_conduct' => 'Professional Conduct',
        'motivation' => 'Motivation',
        'communication' => 'Communication',
        'initiative' => 'Initiative',
        'working_with_others' => 'Working with others',
        'self_organisation' => 'Self-Organisation',
        'adaptability' => 'Adaptability',
        'technical_knowledge' => 'Technical Knowledge',
        'time_management' => 'Time Management',
    ];
    foreach ($objectives as $key => $label) {
        if (isset($template['criteria'][$key]['label'])) {
            $objectives[$key] = $template['criteria'][$key]['label'];
        }
    }
    return $objectives;
}

function decodeIndustryAssessment($assessmentScores) {
    if (is_array($assessmentScores)) {
        $scores = $assessmentScores;
    } else {
        $scores = json_decode((string)$assessmentScores, true);
    }
    if (!is_array($scores)) {
        return null;
    }

    $normalized = [];
    foreach (industryAssessmentObjectives() as $key => $label) {
        $value = $scores[$key] ?? null;
        if ($value === null || $value === '') {
            $normalized[$key] = null;
        } elseif (filter_var($value, FILTER_VALIDATE_INT) !== false && (int)$value >= 1 && (int)$value <= 4) {
            $normalized[$key] = (int)$value;
        } else {
            return null;
        }
    }
    return $normalized;
}

function industryAssessmentTotal($scores) {
    $scores = decodeIndustryAssessment($scores);
    if ($scores === null) {
        return null;
    }
    return array_sum(array_filter($scores, static function ($score) {
        return $score !== null;
    }));
}

function industryAssessmentLegacyRatings($scores, $template) {
    $ratings = [];
    foreach (industryAssessmentObjectives() as $key => $label) {
        $criterion = null;
        foreach ($template['criteria'] as $candidate) {
            if ($candidate['id'] === $key) {
                $criterion = $candidate;
                break;
            }
        }
        if ($criterion === null) {
            $ratings[$key] = 1;
            continue;
        }
        $ratio = (float)($scores[$key] ?? 0) / (float)$criterion['max_marks'];
        $ratings[$key] = max(1, min(4, (int)round($ratio * 4)));
    }
    return $ratings;
}

function industryAssessmentLegacyScores($assessmentScores) {
    $scale = static function ($values) {
        $values = array_values(array_filter($values, static function ($value) {
            return $value !== null;
        }));
        if (!$values) {
            return 1;
        }
        return max(1, min(5, (int)round((array_sum($values) / count($values)) * 1.25)));
    };

    return [
        'score_performance' => $scale([
            $assessmentScores['business_knowledge'],
            $assessmentScores['motivation'],
            $assessmentScores['self_organisation'],
            $assessmentScores['adaptability'],
            $assessmentScores['technical_knowledge'],
            $assessmentScores['time_management'],
        ]),
        'score_communication' => $scale([$assessmentScores['communication']]),
        'score_initiative' => $scale([$assessmentScores['initiative']]),
        'score_teamwork' => $scale([$assessmentScores['working_with_others']]),
        'score_professionalism' => $scale([$assessmentScores['professional_conduct']]),
    ];
}
