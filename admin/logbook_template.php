<?php
// admin/logbook_template.php - Manage the weekly logbook format for a faculty.

$pageTitle = 'Faculty Logbook Format';
$pageSubtitle = 'Customize weekly logbooks for your faculty';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';

$isMainAdmin = isMainAdmin();
$facultyScope = getFacultyScope();
$facultyChoices = $isMainAdmin
    ? dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name')
    : [];
$errors = [];
$facultyId = $facultyScope !== null ? (int)$facultyScope : null;

if ($isMainAdmin) {
    $requestedFacultyId = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['faculty_id'] ?? null)
        : ($_GET['faculty_id'] ?? null);
    if ($requestedFacultyId !== null && $requestedFacultyId !== '') {
        $validatedFacultyId = is_scalar($requestedFacultyId)
            ? filter_var((string)$requestedFacultyId, FILTER_VALIDATE_INT)
            : false;
        if (!$validatedFacultyId || $validatedFacultyId <= 0) {
            $errors[] = 'Select a valid faculty.';
        } else {
            $facultyId = (int)$validatedFacultyId;
        }
    } else {
        $facultyId = null;
    }
}

$faculty = $facultyId !== null
    ? dbFetchOne(
        'SELECT faculty_name FROM faculties WHERE faculty_id = ?',
        [$facultyId]
    )
    : null;

if ($isMainAdmin && $facultyId !== null && !$faculty) {
    $errors[] = 'The selected faculty could not be found.';
}

if (!$isMainAdmin && !$faculty) {
    setFlash('error', 'Your assigned faculty could not be found.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$templateLoadFailed = false;
$sections = [];
if ($facultyId !== null && $faculty) {
    try {
        $sections = getFacultyWeeklyLogbookSections($facultyId);
    } catch (RuntimeException $e) {
        error_log('Unable to load faculty logbook format: ' . $e->getMessage());
        $sections = weeklyLogbookDefaultSections();
        $templateLoadFailed = true;
        $errors[] = 'The saved format could not be loaded. Saving is disabled until the issue is resolved.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $facultyId !== null && $faculty && !$templateLoadFailed) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    $submittedSections = $_POST['sections'] ?? null;
    $normalizedSections = normalizeWeeklyLogbookSections($submittedSections);
    if ($normalizedSections === null) {
        $errors[] = 'Use 1–10 sections, with 1–20 questions per section and no more than 60 questions total. Headings and questions cannot be blank.';
    }

    if (!$errors && $normalizedSections !== null) {
        try {
            $templateJson = json_encode($normalizedSections, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            dbExecute(
                'INSERT INTO faculty_logbook_templates (faculty_id, template_json, updated_by)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE template_json = VALUES(template_json),
                                         updated_by = VALUES(updated_by),
                                         updated_at = CURRENT_TIMESTAMP',
                [$facultyId, $templateJson, (int)$_SESSION['user_id']]
            );
            logAction(
                (int)$_SESSION['user_id'],
                'updated_logbook_template',
                'faculty',
                $facultyId,
                'Updated the weekly logbook format for ' . $faculty['faculty_name']
            );
            setFlash('success', 'The weekly logbook format for ' . $faculty['faculty_name'] . ' has been saved.');
            $redirectUrl = BASE_URL . '/admin/logbook_template.php';
            if ($isMainAdmin) {
                $redirectUrl .= '?faculty_id=' . $facultyId;
            }
            redirect($redirectUrl);
            exit;
        } catch (Throwable $e) {
            error_log('Error saving faculty logbook format: ' . $e->getMessage());
            $errors[] = 'The logbook format could not be saved. Please try again.';
        }
    }

    if ($normalizedSections !== null) {
        $sections = $normalizedSections;
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="logbook-template-page">
    <div class="page-actions">
        <a href="<?php echo BASE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">Back to dashboard</a>
    </div>

    <?php if ($isMainAdmin): ?>
        <form method="get" class="card faculty-selector">
            <label class="form-label" for="faculty_id">Select a faculty to edit</label>
            <div class="faculty-selector-controls">
                <select class="form-control" id="faculty_id" name="faculty_id" required>
                    <option value="">Choose a faculty</option>
                    <?php foreach ($facultyChoices as $facultyChoice): ?>
                        <option value="<?php echo (int)$facultyChoice['faculty_id']; ?>"
                            <?php echo $facultyId === (int)$facultyChoice['faculty_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($facultyChoice['faculty_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary">Load logbook format</button>
            </div>
        </form>
        <?php if ($facultyId === null): ?>
            <div class="alert alert-info">Choose a faculty to view and edit its weekly logbook format.</div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($faculty): ?>
        <section class="card intro-card">
            <div class="card-body">
                <h2><?php echo htmlspecialchars($faculty['faculty_name']); ?> logbook format</h2>
                <p>Edit the sections and questions students use when submitting weekly logbooks. Changes apply only to this faculty and update both the student submission form and the format displayed on existing logbooks.</p>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <ul><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($faculty): ?>
    <form method="POST" class="template-form">
        <?php echo csrfField(); ?>
        <input type="hidden" name="faculty_id" value="<?php echo (int)$facultyId; ?>">
        <div class="editor-heading">
            <div>
                <h2>Sections and questions</h2>
                <p>Add, remove, or rename sections and questions. A format must contain at least one section and question.</p>
            </div>
            <button type="button" class="btn btn-secondary" id="add-section">Add section</button>
        </div>

        <div id="template-sections">
            <?php foreach ($sections as $sectionIndex => $section): ?>
                <section class="card template-section" data-section>
                    <div class="section-heading">
                        <h3>Section <span data-section-number><?php echo $sectionIndex + 1; ?></span></h3>
                        <button type="button" class="btn btn-remove" data-remove-section>Remove section</button>
                    </div>
                    <div class="card-body">
                        <label class="form-label">Section heading</label>
                        <input class="form-control" type="text" name="sections[<?php echo $sectionIndex; ?>][title]" value="<?php echo htmlspecialchars($section['title']); ?>" maxlength="120" required>
                        <div class="question-list" data-fields>
                            <?php foreach ($section['fields'] as $fieldIndex => $field): ?>
                                <div class="question-row" data-field>
                                    <label class="form-label">Question <span data-question-number><?php echo $fieldIndex + 1; ?></span></label>
                                    <div class="question-controls">
                                        <input class="form-control" type="text" name="sections[<?php echo $sectionIndex; ?>][fields][<?php echo $fieldIndex; ?>][label]" value="<?php echo htmlspecialchars($field['label']); ?>" maxlength="300" required readonly>
                                        <input type="hidden" name="sections[<?php echo $sectionIndex; ?>][fields][<?php echo $fieldIndex; ?>][key]" value="<?php echo htmlspecialchars($field['key']); ?>">
                                        <button type="button" class="btn btn-secondary" data-edit-field>Edit</button>
                                        <button type="button" class="btn btn-remove" data-remove-field>Remove</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="btn btn-secondary add-question" data-add-field>Add question</button>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary" <?php echo $templateLoadFailed ? 'disabled' : ''; ?>>Save logbook format</button>
            <a href="<?php echo BASE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>

<template id="section-template">
    <section class="card template-section" data-section>
        <div class="section-heading">
            <h3>Section <span data-section-number></span></h3>
            <button type="button" class="btn btn-remove" data-remove-section>Remove section</button>
        </div>
        <div class="card-body">
            <label class="form-label">Section heading</label>
            <input class="form-control" type="text" name="sections[SECTION_INDEX][title]" value="" maxlength="120" required>
            <div class="question-list" data-fields>
                <div class="question-row" data-field>
                    <label class="form-label">Question <span data-question-number>1</span></label>
                    <div class="question-controls">
                        <input class="form-control" type="text" name="sections[SECTION_INDEX][fields][0][label]" value="" maxlength="300" required>
                        <input type="hidden" name="sections[SECTION_INDEX][fields][0][key]" value="">
                        <button type="button" class="btn btn-secondary" data-edit-field>Done</button>
                        <button type="button" class="btn btn-remove" data-remove-field>Remove</button>
                    </div>
                </div>
            </div>
            <button type="button" class="btn btn-secondary add-question" data-add-field>Add question</button>
        </div>
    </section>
</template>

<template id="question-template">
    <div class="question-row" data-field>
        <label class="form-label">Question <span data-question-number></span></label>
        <div class="question-controls">
            <input class="form-control" type="text" name="sections[SECTION_INDEX][fields][FIELD_INDEX][label]" value="" maxlength="300" required>
            <input type="hidden" name="sections[SECTION_INDEX][fields][FIELD_INDEX][key]" value="">
            <button type="button" class="btn btn-secondary" data-edit-field>Done</button>
            <button type="button" class="btn btn-remove" data-remove-field>Remove</button>
        </div>
    </div>
</template>
    <?php endif; ?>
</div>

<style>
.logbook-template-page{max-width:1000px;margin:0 auto}.page-actions{display:flex;justify-content:flex-end;margin-bottom:16px}
.faculty-selector{padding:18px}.faculty-selector-controls{display:flex;align-items:center;gap:12px}.faculty-selector-controls .form-control{max-width:520px}
.card{background:var(--card-bg);border:1px solid var(--border-color);border-radius:12px;margin-bottom:18px;overflow:hidden}
.card-body{padding:20px}.intro-card h2,.editor-heading h2{margin:0 0 8px;color:var(--primary-text)}.intro-card p,.editor-heading p{margin:0;color:var(--secondary-text);line-height:1.55}
.editor-heading{display:flex;justify-content:space-between;align-items:center;gap:16px;margin:24px 0 14px}
.section-heading{display:flex;justify-content:space-between;align-items:center;padding:16px 20px;background:var(--page-bg);border-bottom:1px solid var(--border-color)}
.section-heading h3{margin:0;color:var(--primary-text)}.form-label{display:block;font-weight:600;margin:0 0 7px;color:var(--primary-text)}
.form-control{box-sizing:border-box;width:100%;padding:10px 12px;border:1px solid var(--border-color);border-radius:7px;background:var(--card-bg);color:var(--primary-text)}
.question-list{margin-top:20px}.question-row{margin-bottom:16px}.question-controls{display:flex;align-items:center;gap:10px}
.btn{display:inline-flex;align-items:center;justify-content:center;padding:9px 14px;border:1px solid var(--border-color);border-radius:7px;text-decoration:none;font-weight:600;cursor:pointer}
.btn-primary{background:var(--accent-color);border-color:var(--accent-color);color:#fff}.btn-secondary{background:var(--page-bg);color:var(--primary-text)}.btn-remove{background:transparent;color:#a33;border-color:#d9b8b8}
.form-actions{display:flex;gap:10px;margin:20px 0}.alert ul{margin:0;padding-left:22px}
@media(max-width:640px){.editor-heading,.section-heading,.faculty-selector-controls{align-items:stretch;flex-direction:column}.question-controls{align-items:stretch;flex-direction:column}.form-actions{flex-wrap:wrap}}
</style>

<?php if ($faculty): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var sections = document.getElementById('template-sections');
    var sectionTemplate = document.getElementById('section-template');
    var questionTemplate = document.getElementById('question-template');

    function reindex() {
        Array.prototype.forEach.call(sections.querySelectorAll('[data-section]'), function (section, sectionIndex) {
            section.querySelector('[data-section-number]').textContent = sectionIndex + 1;
            Array.prototype.forEach.call(section.querySelectorAll('input[name]'), function (input) {
                input.name = input.name.replace(/sections\[(?:\d+|SECTION_INDEX)\]/, 'sections[' + sectionIndex + ']');
            });
            Array.prototype.forEach.call(section.querySelectorAll('[data-field]'), function (field, fieldIndex) {
                var number = field.querySelector('[data-question-number]');
                number.textContent = fieldIndex + 1;
                Array.prototype.forEach.call(field.querySelectorAll('input[name]'), function (input) {
                    input.name = input.name.replace(/fields\[\d+\]/, 'fields[' + fieldIndex + ']');
                });
            });
        });
    }

    document.getElementById('add-section').addEventListener('click', function () {
        sections.appendChild(sectionTemplate.content.cloneNode(true));
        reindex();
    });

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (target.matches('[data-edit-field]')) {
            var editField = target.closest('[data-field]');
            var input = editField.querySelector('input[type="text"]');
            input.readOnly = !input.readOnly;
            target.textContent = input.readOnly ? 'Edit' : 'Done';
            if (!input.readOnly) {
                input.focus();
                input.select();
            }
        } else if (target.matches('[data-remove-section]')) {
            var section = target.closest('[data-section]');
            if (sections.querySelectorAll('[data-section]').length > 1) {
                section.remove();
                reindex();
            }
        } else if (target.matches('[data-remove-field]')) {
            var field = target.closest('[data-field]');
            var sectionFields = field.parentNode;
            if (sectionFields.querySelectorAll('[data-field]').length > 1) {
                field.remove();
                reindex();
            }
        } else if (target.matches('[data-add-field]')) {
            var section = target.closest('[data-section]');
            var fieldIndex = section.querySelectorAll('[data-field]').length;
            var question = questionTemplate.content.cloneNode(true);
            Array.prototype.forEach.call(question.querySelectorAll('input[name]'), function (input) {
                input.name = input.name
                    .replace('SECTION_INDEX', Array.prototype.indexOf.call(sections.children, section))
                    .replace('FIELD_INDEX', fieldIndex);
            });
            section.querySelector('[data-fields]').appendChild(question);
            reindex();
        }
    });
});
</script>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
