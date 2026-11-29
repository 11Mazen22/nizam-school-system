<?php
/**
 * Create or correct a project. Objectives are required on creation.
 *
 * @var array<string,mixed>|null $project
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $subjects
 * @var list<array<string,mixed>> $rubrics
 * @var list<array<string,mixed>> $teachers
 * @var list<string> $types
 * @var list<array<string,string>> $objectiveRows
 * @var list<array<string,string>> $milestoneRows
 */
use App\Middleware\CsrfMiddleware;

$isEdit = $project !== null;
$pageTitle = $isEdit ? __('projects.edit') : __('projects.new');
$activeNav = 'projects';
$pageSubtitle = $isEdit ? __('projects.edit_subtitle') : __('projects.new_subtitle');
$formAction = $isEdit ? '/projects/' . (int) $project['id'] : '/projects';
$today = date('Y-m-d');
$defaultStart = $isEdit ? (string) $project['starts_on'] : $today;
$defaultDue = $isEdit ? (string) $project['due_on'] : date('Y-m-d', strtotime('+30 days'));

ob_start(); ?>
<a href="<?= $isEdit ? '/projects/' . (int) $project['id'] : '/projects' ?>" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('projects.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<form method="post" action="<?= e($formAction) ?>" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <h2 class="h6 mb-3"><?= e(__('projects.details')) ?></h2>
  <div class="row g-3">
    <div class="col-md-6">
      <label class="form-label" for="projectTitleEn"><?= e(__('projects.title_en')) ?></label>
      <input type="text" id="projectTitleEn" name="title_en" class="form-control" maxlength="180" required
             value="<?= e((string) ($project['title_en'] ?? '')) ?>">
    </div>
    <div class="col-md-6">
      <label class="form-label" for="projectTitleAr"><?= e(__('projects.title_ar')) ?></label>
      <input type="text" id="projectTitleAr" name="title_ar" class="form-control" maxlength="180" required dir="rtl"
             value="<?= e((string) ($project['title_ar'] ?? '')) ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label" for="projectType"><?= e(__('projects.type')) ?></label>
      <select id="projectType" name="project_type" class="form-select">
        <?php foreach ($types as $type): ?>
          <option value="<?= e($type) ?>" <?= (string) ($project['project_type'] ?? 'group') === $type ? 'selected' : '' ?>>
            <?= e(__('projects.type_' . $type)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="projectClass"><?= e(__('classes.class')) ?></label>
      <select id="projectClass" name="class_id" class="form-select">
        <option value=""><?= e(__('projects.class_any')) ?></option>
        <?php foreach ($classes as $class): ?>
          <option value="<?= (int) $class['id'] ?>" <?= (int) ($project['class_id'] ?? 0) === (int) $class['id'] ? 'selected' : '' ?>>
            <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="projectSubject"><?= e(__('projects.subject')) ?></label>
      <select id="projectSubject" name="subject_id" class="form-select">
        <option value=""><?= e(__('projects.subject_any')) ?></option>
        <?php foreach ($subjects as $subject): ?>
          <option value="<?= (int) $subject['id'] ?>" <?= (int) ($project['subject_id'] ?? 0) === (int) $subject['id'] ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="projectStarts"><?= e(__('projects.starts_on')) ?></label>
      <input type="date" id="projectStarts" name="starts_on" class="form-control" required value="<?= e($defaultStart) ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="projectDue"><?= e(__('projects.due_on')) ?></label>
      <input type="date" id="projectDue" name="due_on" class="form-control" required value="<?= e($defaultDue) ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="projectSupervisor"><?= e(__('projects.supervisor')) ?></label>
      <select id="projectSupervisor" name="supervisor_teacher_id" class="form-select">
        <option value=""><?= e(__('projects.supervisor_any')) ?></option>
        <?php foreach ($teachers as $teacher): ?>
          <option value="<?= (int) $teacher['id'] ?>" <?= (int) ($project['supervisor_teacher_id'] ?? 0) === (int) $teacher['id'] ? 'selected' : '' ?>>
            <?= e((string) $teacher['full_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-6">
      <label class="form-label" for="projectRubric"><?= e(__('projects.rubric')) ?></label>
      <select id="projectRubric" name="rubric_id" class="form-select">
        <option value=""><?= e(__('projects.rubric_any')) ?></option>
        <?php foreach ($rubrics as $rubric): ?>
          <option value="<?= (int) $rubric['id'] ?>" <?= (int) ($project['rubric_id'] ?? 0) === (int) $rubric['id'] ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? (string) $rubric['name_ar'] : (string) $rubric['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="form-text"><?= e(__('projects.rubric_hint')) ?></div>
    </div>

    <div class="col-md-6">
      <label class="form-label" for="projectDescriptionEn"><?= e(__('projects.description_en')) ?></label>
      <textarea id="projectDescriptionEn" name="description_en" class="form-control" rows="2" maxlength="4000"><?= e((string) ($project['description_en'] ?? '')) ?></textarea>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="projectDescriptionAr"><?= e(__('projects.description_ar')) ?></label>
      <textarea id="projectDescriptionAr" name="description_ar" class="form-control" rows="2" maxlength="4000" dir="rtl"><?= e((string) ($project['description_ar'] ?? '')) ?></textarea>
    </div>
  </div>

  <?php if (!$isEdit): ?>
    <h2 class="h6 mt-4 mb-1"><?= e(__('projects.objectives')) ?></h2>
    <p class="small text-muted"><?= e(__('projects.objectives_hint')) ?></p>
    <?php foreach ($objectiveRows as $index => $row): ?>
      <div class="row g-2 mb-2 align-items-center">
        <div class="col-md-6">
          <label class="visually-hidden" for="objEn<?= $index ?>"><?= e(__('projects.objective_en')) ?></label>
          <input type="text" id="objEn<?= $index ?>" name="objective_en[]" class="form-control" maxlength="255"
                 placeholder="<?= e(__('projects.objective_en_placeholder')) ?>" value="<?= e($row['objective_en']) ?>">
        </div>
        <div class="col-md-6">
          <label class="visually-hidden" for="objAr<?= $index ?>"><?= e(__('projects.objective_ar')) ?></label>
          <input type="text" id="objAr<?= $index ?>" name="objective_ar[]" class="form-control" maxlength="255" dir="rtl"
                 placeholder="<?= e(__('projects.objective_ar_placeholder')) ?>" value="<?= e($row['objective_ar']) ?>">
        </div>
      </div>
    <?php endforeach; ?>

    <h2 class="h6 mt-4 mb-1"><?= e(__('projects.milestones_title')) ?></h2>
    <p class="small text-muted"><?= e(__('projects.milestones_hint')) ?></p>
    <?php foreach ($milestoneRows as $index => $row): ?>
      <div class="row g-2 mb-2 align-items-center">
        <div class="col-md-5">
          <input type="text" name="milestone_en[]" class="form-control" maxlength="160"
                 placeholder="<?= e(__('projects.milestone_en_placeholder')) ?>" aria-label="<?= e(__('projects.milestone_en')) ?>">
        </div>
        <div class="col-md-5">
          <input type="text" name="milestone_ar[]" class="form-control" maxlength="160" dir="rtl"
                 placeholder="<?= e(__('projects.milestone_ar_placeholder')) ?>" aria-label="<?= e(__('projects.milestone_ar')) ?>">
        </div>
        <div class="col-md-2">
          <input type="date" name="milestone_due[]" class="form-control" max="<?= e($defaultDue) ?>" aria-label="<?= e(__('projects.due_on')) ?>">
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e($isEdit ? __('common.save_changes') : __('projects.create')) ?></button>
    <a href="<?= $isEdit ? '/projects/' . (int) $project['id'] : '/projects' ?>" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
