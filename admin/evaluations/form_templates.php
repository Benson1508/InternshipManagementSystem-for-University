<?php
$pageTitle = 'Evaluation Form Templates';
$pageSubtitle = 'Edit and publish forms for future evaluations';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/industry_assessment.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';
require_once dirname(__DIR__, 2) . '/includes/internship_marks.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

if (!evaluationFormTemplatesSchemaReady()) {
    setFlash('error', 'Evaluation form templates are not initialized. Import database/20261211_add_evaluation_form_templates.sql and database/20261212_expand_evaluation_form_templates.sql first.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$facultyScope = getFacultyScope();
$faculties = isMainAdmin()
    ? dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name')
    : [];
$allowedTypes = evaluationFormTypes();
$requestedType = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['form_type'] ?? '')
    : ($_GET['form_type'] ?? '');
$formType = is_string($requestedType) && array_key_exists($requestedType, $allowedTypes)
    ? $requestedType
    : 'presentation';
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && (!is_string($requestedType) || !array_key_exists($requestedType, $allowedTypes))) {
    $errors[] = 'Choose a valid evaluation form.';
}
$scopeFacultyId = 0;

if ($facultyScope !== null) {
    $scopeFacultyId = (int)$facultyScope;
} else {
    $rawScope = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['scope_faculty_id'] ?? '0')
        : ($_GET['scope_faculty_id'] ?? '0');
    $parsedScope = is_scalar($rawScope) ? filter_var((string)$rawScope, FILTER_VALIDATE_INT) : false;
    if ($parsedScope === false || $parsedScope < 0) {
        $errors[] = 'Choose a valid faculty scope.';
    } elseif ($parsedScope > 0) {
        $validFaculty = false;
        foreach ($faculties as $faculty) {
            if ((int)$faculty['faculty_id'] === (int)$parsedScope) {
                $validFaculty = true;
                break;
            }
        }
        if (!$validFaculty) {
            $errors[] = 'Choose an existing faculty.';
        } else {
            $scopeFacultyId = (int)$parsedScope;
        }
    }
}

$activeRevision = evaluationFormGetPublished(
    $formType,
    $scopeFacultyId > 0 ? $scopeFacultyId : null
);
$editorTemplate = $activeRevision['template'];
$maximumMarks = evaluationFormMaximumScore($formType);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif (!$errors) {
        $submittedTemplate = is_array($_POST['template'] ?? null) ? $_POST['template'] : [];
        try {
            dbBeginTransaction();
            $published = evaluationFormPublish(
                $formType,
                $scopeFacultyId,
                $submittedTemplate,
                (int)$_SESSION['user_id']
            );
            logAction(
                (int)$_SESSION['user_id'],
                'published_evaluation_form_template',
                'evaluation_form_template',
                $published['id'],
                'Published ' . $allowedTypes[$formType] . ' version ' . $published['version'] .
                    ($scopeFacultyId > 0 ? ' for faculty ID ' . $scopeFacultyId : ' globally')
            );
            if (!dbCommit()) {
                throw new RuntimeException('The published form revision could not be committed.');
            }
            setFlash('success', $allowedTypes[$formType] . ' version ' . $published['version'] . ' published for future evaluations.');
            $redirectQuery = http_build_query([
                'form_type' => $formType,
                'scope_faculty_id' => $scopeFacultyId,
            ]);
            redirect(BASE_URL . '/admin/evaluations/form_templates.php?' . $redirectQuery);
            exit;
        } catch (InvalidArgumentException $exception) {
            if (db()->getConnection()->inTransaction()) {
                dbRollback();
            }
            $errors[] = $exception->getMessage();
            $editorTemplate = $submittedTemplate;
        } catch (Throwable $exception) {
            if (db()->getConnection()->inTransaction()) {
                dbRollback();
            }
            error_log('Unable to publish evaluation form template: ' . $exception->getMessage());
            $errors[] = 'The form revision could not be published. Please try again.';
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="container evaluation-template-page">
    <div class="page-actions-top">
        <div>
            <h1>Evaluation Form Templates</h1>
            <p>Edit the wording for future evaluations. Existing scores and submitted forms are not changed.</p>
        </div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/evaluations/marks.php">Back to internship marks</a>
    </div>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endforeach; ?>

    <form method="get" class="card template-scope-form">
        <div class="form-group">
            <label for="form_type">Evaluation form</label>
            <select id="form_type" name="form_type" class="form-control" onchange="this.form.submit()">
                <?php foreach ($allowedTypes as $type => $label): ?>
                    <option value="<?php echo htmlspecialchars($type); ?>" <?php echo $formType === $type ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if (isMainAdmin()): ?>
            <div class="form-group">
                <label for="scope_faculty_id">Apply to</label>
                <select id="scope_faculty_id" name="scope_faculty_id" class="form-control" onchange="this.form.submit()">
                    <option value="0" <?php echo $scopeFacultyId === 0 ? 'selected' : ''; ?>>Global default</option>
                    <?php foreach ($faculties as $faculty): ?>
                        <option value="<?php echo (int)$faculty['faculty_id']; ?>"
                            <?php echo $scopeFacultyId === (int)$faculty['faculty_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($faculty['faculty_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php else: ?>
            <p class="template-scope-note">Publishing here applies to your faculty only.</p>
        <?php endif; ?>
        <noscript><button class="btn btn-secondary" type="submit">Load form</button></noscript>
    </form>

    <section class="card template-editor">
        <div class="template-current">
            <?php if ((int)$activeRevision['id'] > 0): ?>
                <p><strong>Current published version:</strong> <?php echo (int)$activeRevision['version']; ?></p>
                <?php if ($scopeFacultyId > 0 && (int)$activeRevision['scope_faculty_id'] === 0): ?>
                    <p>This faculty currently inherits the global form. Publishing below creates a faculty-specific version.</p>
                <?php endif; ?>
            <?php else: ?>
                <p>No custom version has been published for this scope. The built-in form is shown below.</p>
            <?php endif; ?>
            <p>Add, remove, reorder, or edit sections. Marks across all sections must total <?php echo $maximumMarks; ?>.</p>
        </div>

        <form method="post" id="evaluation-template-form"
              onsubmit="return confirm('Publish this revised form for future evaluations? Previously submitted evaluations will remain unchanged.');">
            <?php echo csrfField(); ?>
            <input type="hidden" name="form_type" value="<?php echo htmlspecialchars($formType); ?>">
            <input type="hidden" name="scope_faculty_id" value="<?php echo (int)$scopeFacultyId; ?>">

            <div class="form-group">
                <label for="template_title">Form title</label>
                <input id="template_title" name="template[title]" class="form-control" maxlength="140" required
                       value="<?php echo htmlspecialchars(is_string($editorTemplate['title'] ?? null) ? $editorTemplate['title'] : ''); ?>">
            </div>
            <div class="form-group">
                <label for="template_instructions">Instructions</label>
                <textarea id="template_instructions" name="template[instructions]" class="form-control"
                          maxlength="1000" rows="4" required><?php echo htmlspecialchars(is_string($editorTemplate['instructions'] ?? null) ? $editorTemplate['instructions'] : ''); ?></textarea>
            </div>

            <div id="template-criteria" class="template-criteria">
                <?php foreach (array_values($editorTemplate['criteria']) as $index => $criterion): ?>
                    <fieldset class="template-criterion" data-section>
                        <legend>Section <span data-section-number><?php echo $index + 1; ?></span></legend>
                        <input type="hidden" data-section-field="id"
                               name="template[criteria][<?php echo $index; ?>][id]"
                               value="<?php echo htmlspecialchars((string)$criterion['id']); ?>">
                        <div class="form-group">
                            <label for="section_<?php echo $index; ?>_label" data-field-label="label">Section title</label>
                            <input id="section_<?php echo $index; ?>_label" data-section-field="label"
                                   name="template[criteria][<?php echo $index; ?>][label]"
                                   class="form-control" maxlength="160" required
                                   value="<?php echo htmlspecialchars((string)$criterion['label']); ?>">
                        </div>
                        <div class="form-group">
                            <label for="section_<?php echo $index; ?>_description" data-field-label="description">Section instructions</label>
                            <textarea id="section_<?php echo $index; ?>_description" data-section-field="description"
                                      name="template[criteria][<?php echo $index; ?>][description]"
                                      class="form-control" maxlength="500" rows="2"><?php echo htmlspecialchars((string)$criterion['description']); ?></textarea>
                        </div>
                        <div class="form-group section-marks-field">
                            <label for="section_<?php echo $index; ?>_max_marks" data-field-label="max_marks">Marks allocated (out of <?php echo $maximumMarks; ?>)</label>
                            <input id="section_<?php echo $index; ?>_max_marks" data-section-field="max_marks"
                                   name="template[criteria][<?php echo $index; ?>][max_marks]"
                                   class="form-control section-marks" type="number" min="0.01"
                                   max="<?php echo $maximumMarks; ?>" step="0.01" required
                                   value="<?php echo htmlspecialchars((string)$criterion['max_marks']); ?>">
                        </div>
                        <div class="section-controls">
                            <button class="btn btn-secondary" type="button" data-move-section="up" aria-label="Move section up">Move up</button>
                            <button class="btn btn-secondary" type="button" data-move-section="down" aria-label="Move section down">Move down</button>
                            <button class="btn btn-secondary" type="button" data-remove-section>Remove section</button>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
            </div>

            <div class="section-editor-actions">
                <button class="btn btn-secondary" type="button" id="add-template-section">Add section</button>
                <p>Allocated marks: <strong><output id="allocated-marks">0</output> / <?php echo $maximumMarks; ?></strong></p>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Publish revised form</button>
            </div>
        </form>
    </section>
</div>

<template id="template-section">
    <fieldset class="template-criterion" data-section>
        <legend>Section <span data-section-number></span></legend>
        <input type="hidden" data-section-field="id" value="">
        <div class="form-group">
            <label data-field-label="label">Section title</label>
            <input data-section-field="label" class="form-control" maxlength="160" required>
        </div>
        <div class="form-group">
            <label data-field-label="description">Section instructions</label>
            <textarea data-section-field="description" class="form-control" maxlength="500" rows="2"></textarea>
        </div>
        <div class="form-group section-marks-field">
            <label data-field-label="max_marks">Marks allocated (out of <?php echo $maximumMarks; ?>)</label>
            <input data-section-field="max_marks" class="form-control section-marks" type="number"
                   min="0.01" max="<?php echo $maximumMarks; ?>" step="0.01" required>
        </div>
        <div class="section-controls">
            <button class="btn btn-secondary" type="button" data-move-section="up">Move up</button>
            <button class="btn btn-secondary" type="button" data-move-section="down">Move down</button>
            <button class="btn btn-secondary" type="button" data-remove-section>Remove section</button>
        </div>
    </fieldset>
</template>

<style>
    .evaluation-template-page { max-width: 1050px; margin: 0 auto; }
    .evaluation-template-page .card { padding: 20px; margin-bottom: 18px; }
    .evaluation-template-page .page-actions-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
    .evaluation-template-page .page-actions-top p, .template-current, .template-scope-note { color: var(--secondary-text); }
    .template-scope-form { display: flex; align-items: end; gap: 16px; flex-wrap: wrap; }
    .template-scope-form .form-group { min-width: min(100%, 300px); margin: 0; }
    .template-criterion { border: 1px solid var(--border-color); border-radius: 8px; padding: 16px; margin: 14px 0; }
    .template-criterion legend { font-weight: 700; padding: 0 6px; }
    .template-criterion .form-group:last-child { margin-bottom: 0; }
    .template-current p { margin: 6px 0; }
    .section-marks-field { max-width: 240px; }
    .section-controls, .section-editor-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .section-editor-actions { justify-content: space-between; margin: 18px 0; }
    .section-editor-actions p { margin: 0; }
    #allocated-marks.marks-total-invalid { color: var(--danger); }
</style>

<script>
    (function () {
        var form = document.getElementById('evaluation-template-form');
        var list = document.getElementById('template-criteria');
        var addButton = document.getElementById('add-template-section');
        var sectionTemplate = document.getElementById('template-section');
        var allocatedMarks = document.getElementById('allocated-marks');
        var expectedTotal = <?php echo (int)$maximumMarks; ?>;

        if (!form || !list || !addButton || !sectionTemplate || !allocatedMarks) return;

        function sections() {
            return Array.prototype.slice.call(list.querySelectorAll('[data-section]'));
        }

        function refreshSections() {
            var total = 0;
            var items = sections();
            items.forEach(function (section, index) {
                section.querySelector('[data-section-number]').textContent = String(index + 1);
                section.querySelectorAll('[data-section-field]').forEach(function (field) {
                    var name = 'template[criteria][' + index + '][' + field.getAttribute('data-section-field') + ']';
                    field.name = name;
                    if (field.getAttribute('data-section-field') !== 'id') {
                        field.id = 'section_' + index + '_' + field.getAttribute('data-section-field');
                        var label = section.querySelector('[data-field-label="' + field.getAttribute('data-section-field') + '"]');
                        if (label) label.htmlFor = field.id;
                    }
                });
                var markField = section.querySelector('.section-marks');
                var value = markField && markField.value !== '' ? Number(markField.value) : 0;
                if (Number.isFinite(value)) total += value;
                section.querySelector('[data-move-section="up"]').disabled = index === 0;
                section.querySelector('[data-move-section="down"]').disabled = index === items.length - 1;
                section.querySelector('[data-remove-section]').disabled = items.length <= 1;
            });
            allocatedMarks.textContent = total.toFixed(2);
            allocatedMarks.classList.toggle('marks-total-invalid', Math.abs(total - expectedTotal) > 0.001);
            addButton.disabled = items.length >= 30;
            return items.length > 0 && items.length <= 30 && Math.abs(total - expectedTotal) <= 0.001;
        }

        addButton.addEventListener('click', function () {
            if (sections().length >= 30) return;
            list.appendChild(sectionTemplate.content.cloneNode(true));
            refreshSections();
            var newSection = sections().slice(-1)[0];
            newSection.querySelector('[data-section-field="label"]').focus();
        });

        list.addEventListener('click', function (event) {
            var removeButton = event.target.closest('[data-remove-section]');
            if (removeButton) {
                if (sections().length > 1) {
                    removeButton.closest('[data-section]').remove();
                    refreshSections();
                }
                return;
            }
            var moveButton = event.target.closest('[data-move-section]');
            if (moveButton) {
                var section = moveButton.closest('[data-section]');
                var direction = moveButton.getAttribute('data-move-section');
                if (direction === 'up' && section.previousElementSibling) {
                    list.insertBefore(section, section.previousElementSibling);
                } else if (direction === 'down' && section.nextElementSibling) {
                    list.insertBefore(section.nextElementSibling, section);
                }
                refreshSections();
            }
        });

        list.addEventListener('input', function (event) {
            if (event.target.matches('.section-marks')) refreshSections();
        });

        form.addEventListener('submit', function (event) {
            if (!refreshSections()) {
                event.preventDefault();
                window.alert('Allocated marks must total ' + expectedTotal + ' before publishing.');
            }
        });

        refreshSections();
    }());
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
