<?php
/**
 * Create a homework. It is saved as a draft: publishing is a separate,
 * deliberate step on the homework's own screen.
 *
 * @var list<array<string,mixed>> $classes
 * @var array<int,array<string,mixed>> $subjects
 * @var list<array<string,mixed>> $terms
 * @var list<string> $types
 * @var int $preselectClass
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('homework.new');
$activeNav = 'homework';
$pageSubtitle = __('homework.new_subtitle');
$today = date('Y-m-d');

ob_start(); ?>
<a href="/homework" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('homework.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<form method="post" action="/homework" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <div class="row g-3">
    <div class="col-md-6">
      <label class="form-label" for="homeworkClassCreate"><?= e(__('homework.class')) ?></label>
      <select id="homeworkClassCreate" name="class_id" class="form-select" required>
        <option value=""><?= e(__('homework.choose_class')) ?></option>
        <?php foreach ($classes as $class): ?>
          <option value="<?= (int) $class['id'] ?>" <?= $preselectClass === (int) $class['id'] ? 'selected' : '' ?>>
            <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-6">
      <label class="form-label" for="homeworkSubjectCreate"><?= e(__('homework.subject')) ?></label>
      <select id="homeworkSubjectCreate" name="subject_id" class="form-select" required>
        <option value=""><?= e(__('homework.choose_subject')) ?></option>
        <?php foreach ($subjects as $subject): ?>
          <option value="<?= (int) $subject['id'] ?>">
            <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-8">
      <label class="form-label" for="homeworkTitle"><?= e(__('homework.column_title')) ?></label>
      <input type="text" id="homeworkTitle" name="title" class="form-control" maxlength="160" required
             value="" autocomplete="off">
    </div>

    <div class="col-md-4">
      <label class="form-label" for="homeworkType"><?= e(__('homework.type')) ?></label>
      <select id="homeworkType" name="homework_type" class="form-select">
        <?php foreach ($types as $type): ?>
          <option value="<?= e($type) ?>"><?= e(__('homework.type_' . $type)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="homeworkAssigned"><?= e(__('homework.assigned')) ?></label>
      <input type="date" id="homeworkAssigned" name="assigned_on" class="form-control" value="<?= e($today) ?>" required>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="homeworkDue"><?= e(__('homework.due')) ?></label>
      <input type="date" id="homeworkDue" name="due_on" class="form-control" value="<?= e($today) ?>" required>
      <div class="form-text"><?= e(__('homework.due_hint')) ?></div>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="homeworkTerm"><?= e(__('homework.term')) ?></label>
      <select id="homeworkTerm" name="term_id" class="form-select">
        <option value=""><?= e(__('homework.term_any')) ?></option>
        <?php foreach ($terms as $term): ?>
          <option value="<?= (int) $term['id'] ?>">
            <?= e(currentLocale() === 'ar' ? (string) $term['name_ar'] : (string) $term['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="homeworkMax"><?= e(__('homework.max_score')) ?></label>
      <input type="number" id="homeworkMax" name="max_score" class="form-control" min="0" max="1000" step="0.25"
             inputmode="decimal" placeholder="<?= e(__('homework.max_score_placeholder')) ?>">
      <div class="form-text"><?= e(__('homework.max_score_hint')) ?></div>
    </div>

    <div class="col-12">
      <label class="form-label" for="homeworkOutcomes"><?= e(__('homework.learning_outcomes')) ?></label>
      <textarea id="homeworkOutcomes" name="learning_outcomes" class="form-control" rows="2" maxlength="2000"></textarea>
    </div>

    <div class="col-12">
      <label class="form-label" for="homeworkInstructions"><?= e(__('homework.instructions')) ?></label>
      <textarea id="homeworkInstructions" name="instructions" class="form-control" rows="4" maxlength="4000"></textarea>
    </div>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start mt-4" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('homework.draft_note')) ?></div>
  </div>

  <div class="d-flex flex-wrap gap-2 mt-3">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('homework.save_draft')) ?></button>
    <a href="/homework" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
