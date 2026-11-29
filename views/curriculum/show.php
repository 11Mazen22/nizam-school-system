<?php
/**
 * One curriculum plan: units, lessons, coverage and dated teaching records.
 *
 * @var array<string,mixed> $plan
 * @var list<array<string,mixed>> $units
 * @var list<array<string,mixed>> $classes
 * @var int $week
 * @var bool $canRecord
 * @var bool $canApprove
 * @var bool $canManage
 * @var list<string> $coverageTypes
 */
use App\Middleware\CsrfMiddleware;

$locale = currentLocale();
$subjectName = $locale === 'ar' ? (string) $plan['subject_name_ar'] : (string) $plan['subject_name_en'];
$gradeName = $locale === 'ar' ? (string) $plan['grade_name_ar'] : (string) $plan['grade_name_en'];
$pageTitle = $subjectName . ' — ' . $gradeName;
$activeNav = 'curriculum';
$pageSubtitle = (string) ($plan['title'] ?? '') !== ''
    ? (string) $plan['title']
    : __('curriculum.plan_for', [
        'grade' => $gradeName,
        'term' => (int) $plan['term_no'] === 0 ? __('curriculum.term.year') : __('curriculum.term.' . (int) $plan['term_no']),
    ]);
$canManage = $canManage && $plan['status'] !== 'archived';

$statusTone = ['draft' => 'text-bg-light border', 'approved' => 'text-bg-success', 'archived' => 'text-bg-secondary'][$plan['status']] ?? 'text-bg-light border';

ob_start(); ?>
<div class="d-flex flex-wrap align-items-center gap-2">
  <?php if ($canApprove && $plan['status'] === 'draft'): ?>
    <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>/approve" class="m-0">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2">
        <?= icon('check-circle') ?><span><?= e(__('curriculum.approve')) ?></span>
      </button>
    </form>
  <?php endif; ?>
  <?php if ($canApprove && $plan['status'] === 'approved'): ?>
    <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>/archive" class="m-0"
          data-confirm="<?= e(__('curriculum.archive_confirm')) ?>">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
        <?= icon('shield') ?><span><?= e(__('curriculum.archive')) ?></span>
      </button>
    </form>
  <?php endif; ?>
  <a href="/curriculum" class="btn btn-ghost"><?= e(__('curriculum.back')) ?></a>
</div>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <span class="badge <?= e($statusTone) ?>"><?= e(__('curriculum.status.' . $plan['status'])) ?></span>
  <span class="badge text-bg-light border"><?= e(__('curriculum.term')) ?>:
    <?= e((int) $plan['term_no'] === 0 ? __('curriculum.term.year') : __('curriculum.term.' . (int) $plan['term_no'])) ?>
  </span>
  <span class="badge text-bg-light border"><?= e(__('curriculum.year')) ?>: <span dir="ltr"><?= e((string) $plan['year_label']) ?></span></span>
  <?php if ($week > 0): ?>
    <span class="badge text-bg-light border"><?= e(__('curriculum.week')) ?> <span dir="ltr"><?= (int) $week ?></span></span>
  <?php endif; ?>
  <?php if (!empty($plan['approver_name'])): ?>
    <span class="badge text-bg-light border"><?= e(__('curriculum.approved_by')) ?>: <?= e((string) $plan['approver_name']) ?></span>
  <?php endif; ?>
  <span class="badge text-bg-light border">
    <?= e(__('curriculum.alignment')) ?>:
    <span dir="ltr"><?= $plan['alignment'] === null ? '—' : (int) $plan['alignment'] . '%' ?></span>
    (<?= (int) $plan['assessed_lessons'] ?> / <?= (int) $plan['lesson_count'] ?>)
  </span>
</div>

<?php if ($plan['delayed']): ?>
  <div class="alert alert-warning d-flex align-items-start gap-2" role="status">
    <?= icon('alert-triangle', 'flex-shrink-0') ?>
    <div>
      <strong><?= e(__('curriculum.plan_delayed')) ?></strong>
      <div class="small"><?= e(__('curriculum.plan_delayed_body', ['week' => (int) $week])) ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if ($plan['status'] === 'approved' && $plan['alignment'] !== null && $plan['alignment'] < 100): ?>
  <div class="alert alert-info d-flex align-items-start gap-2" role="status">
    <?= icon('clipboard-check', 'flex-shrink-0') ?>
    <div>
      <strong><?= e(__('curriculum.alignment_title')) ?></strong>
      <div class="small"><?= e(__('curriculum.alignment_body', [
        'aligned' => (int) $plan['assessed_lessons'],
        'total' => (int) $plan['lesson_count'],
      ])) ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if ($plan['status'] === 'draft'): ?>
  <div class="alert alert-info d-flex align-items-start gap-2" role="status">
    <?= icon('info', 'flex-shrink-0') ?>
    <div>
      <strong><?= e(__('curriculum.draft_title')) ?></strong>
      <div class="small"><?= e(__('curriculum.draft_body')) ?></div>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= $plan['coverage'] === null ? '—' : (int) $plan['coverage'] . '%' ?></div>
      <div class="text-muted small"><?= e(__('curriculum.coverage')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $plan['planned_periods'] ?></div>
      <div class="text-muted small"><?= e(__('curriculum.planned_periods')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-indigo h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $plan['taught_periods'] ?></div>
      <div class="text-muted small"><?= e(__('curriculum.taught_periods')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $plan['lesson_count'] ?></div>
      <div class="text-muted small"><?= e(__('curriculum.lessons')) ?></div>
    </div></div>
  </div>
</div>

<?php if ($canManage): ?>
  <details class="card mb-4">
    <summary class="card-header d-flex align-items-center justify-content-between" style="cursor: pointer">
      <span><?= e(__('curriculum.rename')) ?></span>
      <?= icon('edit') ?>
    </summary>
    <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>" class="card-body d-flex flex-wrap gap-2 align-items-end">
      <?= CsrfMiddleware::field() ?>
      <div class="flex-grow-1" style="min-width: 240px">
        <label class="form-label" for="plan-title"><?= e(__('curriculum.plan_title')) ?></label>
        <input type="text" class="form-control" id="plan-title" name="title" maxlength="190"
               value="<?= e((string) ($plan['title'] ?? '')) ?>">
      </div>
      <button type="submit" class="btn btn-outline-primary"><?= e(__('common.save')) ?></button>
    </form>
  </details>
<?php endif; ?>

<h2 class="h5 mb-3" id="units"><?= e(__('curriculum.units_title')) ?></h2>

<?php if ($units === []): ?>
  <div class="n-empty-state mb-4">
    <div class="n-empty-icon"><?= icon('layers', 'n-icon-xl') ?></div>
    <h3 class="n-empty-title"><?= e(__('curriculum.no_units_title')) ?></h3>
    <p class="n-empty-description"><?= e(__('curriculum.no_units_body')) ?></p>
  </div>
<?php endif; ?>

<?php foreach ($units as $unit): ?>
  <?php
  $unitTitle = $locale === 'ar' && !empty($unit['title_ar']) ? (string) $unit['title_ar'] : (string) $unit['title_en'];
  $unitPercent = $unit['coverage'];
  $unitLessons = $unit['lessons'] ?? [];
  ?>
  <section class="card mb-3" aria-labelledby="unit-<?= (int) $unit['id'] ?>">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
      <span class="badge text-bg-light border" dir="ltr"><?= (int) $unit['sequence_no'] ?></span>
      <strong id="unit-<?= (int) $unit['id'] ?>"><?= e($unitTitle) ?></strong>
      <?php if ($unit['delayed']): ?>
        <span class="badge text-bg-danger"><?= e(__('curriculum.delayed')) ?></span>
      <?php elseif ($unitPercent !== null && $unitPercent >= 100): ?>
        <span class="badge text-bg-success"><?= e(__('curriculum.complete')) ?></span>
      <?php endif; ?>
      <span class="ms-auto small text-muted">
        <?php if ($unit['start_week'] !== null || $unit['end_week'] !== null): ?>
          <?= e(__('curriculum.weeks')) ?> <span dir="ltr"><?= (int) ($unit['start_week'] ?? 0) ?>–<?= (int) ($unit['end_week'] ?? 0) ?></span> ·
        <?php endif; ?>
        <?= e(__('curriculum.lessons')) ?>: <?= count($unitLessons) ?> ·
        <?= e(__('curriculum.coverage')) ?>: <span dir="ltr"><?= $unitPercent === null ? '—' : (int) $unitPercent . '%' ?></span>
      </span>
    </div>
    <div class="card-body">
      <?php if (!empty($unit['objectives'])): ?>
        <p class="mb-2" dir="auto"><span class="text-muted small d-block"><?= e(__('curriculum.objectives')) ?></span><?= nl2br(e((string) $unit['objectives'])) ?></p>
      <?php endif; ?>
      <?php if (!empty($unit['competencies'])): ?>
        <p class="mb-3" dir="auto"><span class="text-muted small d-block"><?= e(__('curriculum.competencies')) ?></span><?= e((string) $unit['competencies']) ?></p>
      <?php endif; ?>

      <?php if ($unitLessons === []): ?>
        <p class="text-muted small mb-0"><?= e(__('curriculum.no_lessons')) ?></p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th scope="col" style="width: 48px">#</th>
                <th scope="col"><?= e(__('curriculum.lesson')) ?></th>
                <th scope="col" class="text-end"><?= e(__('curriculum.periods')) ?></th>
                <th scope="col" class="text-end"><?= e(__('curriculum.classes')) ?></th>
                <th scope="col" class="text-end"><?= e(__('curriculum.assessments')) ?></th>
                <th scope="col" class="text-end"><?= e(__('curriculum.observations')) ?></th>
                <th scope="col"><?= e(__('curriculum.last_taught')) ?></th>
                <?php if ($canRecord): ?><th scope="col" class="text-end" aria-label="<?= e(__('common.actions')) ?>"></th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($unitLessons as $lesson): ?>
                <tr id="lesson-<?= (int) $lesson['id'] ?>">
                  <td class="text-muted" dir="ltr"><?= (int) $lesson['sequence_no'] ?></td>
                  <td>
                    <span class="fw-semibold"><?= e((string) $lesson['title']) ?></span>
                    <?php if (!empty($lesson['objectives'])): ?>
                      <div class="small text-muted" dir="auto"><?= e(mb_substr((string) $lesson['objectives'], 0, 160)) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="text-end" dir="ltr"><?= (int) $lesson['taught_periods'] ?> / <?= (int) $lesson['planned_periods'] ?></td>
                  <td class="text-end" dir="ltr"><?= (int) $lesson['class_count'] ?></td>
                  <td class="text-end" dir="ltr"><?= (int) ($lesson['assessment_count'] ?? 0) ?></td>
                  <td class="text-end" dir="ltr"><?= (int) ($lesson['observation_count'] ?? 0) ?></td>
                  <td class="small text-muted" dir="ltr"><?= e($lesson['last_taught_on'] !== null && $lesson['last_taught_on'] !== '' ? (string) $lesson['last_taught_on'] : '—') ?></td>
                  <?php if ($canRecord): ?>
                    <td class="text-end">
                      <details class="d-inline-block text-start">
                        <summary class="btn btn-sm btn-outline-primary" style="list-style: none">
                          <?= e(__('curriculum.record_teaching')) ?>
                        </summary>
                        <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>/records"
                              class="card p-3 mt-2" style="min-width: 280px">
                          <?= CsrfMiddleware::field() ?>
                          <input type="hidden" name="lesson_id" value="<?= (int) $lesson['id'] ?>">
                          <div class="mb-2">
                            <label class="form-label" for="class-<?= (int) $lesson['id'] ?>"><?= e(__('curriculum.class')) ?></label>
                            <select class="form-select form-select-sm" id="class-<?= (int) $lesson['id'] ?>" name="class_id" required>
                              <?php foreach ($classes as $class): ?>
                                <option value="<?= (int) $class['id'] ?>"><?= e((string) $class['name']) ?></option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div class="row g-2 mb-2">
                            <div class="col-7">
                              <label class="form-label" for="date-<?= (int) $lesson['id'] ?>"><?= e(__('curriculum.taught_on')) ?></label>
                              <input type="date" class="form-control form-control-sm" id="date-<?= (int) $lesson['id'] ?>"
                                     name="taught_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
                            </div>
                            <div class="col-5">
                              <label class="form-label" for="periods-<?= (int) $lesson['id'] ?>"><?= e(__('curriculum.periods')) ?></label>
                              <input type="number" class="form-control form-control-sm" id="periods-<?= (int) $lesson['id'] ?>"
                                     name="periods" min="1" max="8" value="<?= (int) $lesson['planned_periods'] ?>">
                            </div>
                          </div>
                          <div class="mb-2">
                            <label class="form-label" for="coverage-<?= (int) $lesson['id'] ?>"><?= e(__('curriculum.coverage')) ?></label>
                            <select class="form-select form-select-sm" id="coverage-<?= (int) $lesson['id'] ?>" name="coverage">
                              <?php foreach ($coverageTypes as $type): ?>
                                <option value="<?= e($type) ?>"><?= e(__('curriculum.coverage.' . $type)) ?></option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div class="mb-2">
                            <label class="form-label" for="notes-<?= (int) $lesson['id'] ?>"><?= e(__('curriculum.notes')) ?></label>
                            <input type="text" class="form-control form-control-sm" id="notes-<?= (int) $lesson['id'] ?>" name="notes" maxlength="500">
                          </div>
                          <button type="submit" class="btn btn-sm btn-primary w-100"><?= e(__('curriculum.save_record')) ?></button>
                        </form>
                      </details>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <?php if ($canManage): ?>
        <details class="mt-3">
          <summary class="small text-muted" style="cursor: pointer"><?= e(__('curriculum.add_lesson')) ?></summary>
          <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>/lessons" class="row g-2 mt-2">
            <?= CsrfMiddleware::field() ?>
            <input type="hidden" name="unit_id" value="<?= (int) $unit['id'] ?>">
            <div class="col-12 col-md-6">
              <label class="form-label" for="ltitle-<?= (int) $unit['id'] ?>"><?= e(__('curriculum.lesson')) ?></label>
              <input type="text" class="form-control form-control-sm" id="ltitle-<?= (int) $unit['id'] ?>" name="title" maxlength="190" required>
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label" for="lperiods-<?= (int) $unit['id'] ?>"><?= e(__('curriculum.periods')) ?></label>
              <input type="number" class="form-control form-control-sm" id="lperiods-<?= (int) $unit['id'] ?>" name="planned_periods" min="1" max="20" value="1">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="lobj-<?= (int) $unit['id'] ?>"><?= e(__('curriculum.objectives')) ?></label>
              <input type="text" class="form-control form-control-sm" id="lobj-<?= (int) $unit['id'] ?>" name="objectives" maxlength="2000">
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('curriculum.add_lesson')) ?></button>
            </div>
          </form>
        </details>
      <?php endif; ?>
    </div>
  </section>
<?php endforeach; ?>

<section class="card mb-4">
  <div class="card-header">
    <h2 class="h6 mb-1"><?= e(__('curriculum.reviews')) ?></h2>
    <p class="text-muted small mb-0"><?= e(__('curriculum.reviews_help')) ?></p>
  </div>
  <div class="card-body">
    <?php if (($reviews ?? []) === []): ?>
      <p class="text-muted mb-0"><?= e(__('curriculum.no_reviews')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr>
              <th scope="col"><?= e(__('curriculum.review_date')) ?></th>
              <th scope="col"><?= e(__('curriculum.findings')) ?></th>
              <th scope="col"><?= e(__('curriculum.review_actions')) ?></th>
              <th scope="col" class="text-end"><?= e(__('curriculum.coverage_at_review')) ?></th>
              <th scope="col" class="text-end"><?= e(__('curriculum.review_state')) ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($reviews as $review): ?>
            <?php
              $pick = static fn (string $base): string => $locale === 'ar' && (string) ($review[$base . '_ar'] ?? '') !== ''
                  ? (string) $review[$base . '_ar']
                  : (string) ($review[$base . '_en'] ?? '');
            ?>
            <tr>
              <td dir="ltr"><?= e((string) $review['review_date']) ?></td>
              <td dir="auto"><?= e($pick('findings')) ?></td>
              <td dir="auto"><?= e($pick('actions')) ?></td>
              <td class="text-end" dir="ltr">
                <?= $review['coverage_snapshot'] === null ? '—' : (int) $review['coverage_snapshot'] . '%' ?>
              </td>
              <td class="text-end">
                <?php if ($review['status'] === 'completed'): ?>
                  <span class="badge text-bg-success"><?= e(__('curriculum.review_completed')) ?></span>
                <?php else: ?>
                  <span class="badge text-bg-secondary me-2"><?= e(__('curriculum.status.draft')) ?></span>
                  <?php if ($canApprove): ?>
                    <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>/reviews/<?= (int) $review['id'] ?>/complete" class="d-inline">
                      <?= CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-outline-success"><?= e(__('curriculum.complete_review')) ?></button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($canManage && $plan['status'] === 'approved'): ?>
      <details class="mt-3">
        <summary class="fw-semibold" style="cursor: pointer"><?= e(__('curriculum.add_review')) ?></summary>
        <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>/reviews" class="mt-3">
          <?= CsrfMiddleware::field() ?>
          <div class="row g-3">
            <div class="col-12 col-md-4">
              <label class="form-label" for="review_date"><?= e(__('curriculum.review_date')) ?></label>
              <input type="date" class="form-control" id="review_date" name="review_date" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="col-12 col-md-8">
              <label class="form-label" for="findings_en"><?= e(__('curriculum.findings')) ?> (EN)</label>
              <textarea class="form-control" id="findings_en" name="findings_en" rows="2" maxlength="4000" dir="ltr"></textarea>
            </div>
            <div class="col-12 col-md-8 offset-md-4">
              <label class="form-label" for="findings_ar"><?= e(__('curriculum.findings')) ?> (AR)</label>
              <textarea class="form-control" id="findings_ar" name="findings_ar" rows="2" maxlength="4000" dir="rtl"></textarea>
            </div>
            <div class="col-12 col-md-8">
              <label class="form-label" for="actions_en"><?= e(__('curriculum.review_actions')) ?> (EN)</label>
              <textarea class="form-control" id="actions_en" name="actions_en" rows="2" maxlength="4000" dir="ltr"></textarea>
            </div>
            <div class="col-12 col-md-8 offset-md-4">
              <label class="form-label" for="actions_ar"><?= e(__('curriculum.review_actions')) ?> (AR)</label>
              <textarea class="form-control" id="actions_ar" name="actions_ar" rows="2" maxlength="4000" dir="rtl"></textarea>
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-primary"><?= e(__('curriculum.add_review')) ?></button>
            </div>
          </div>
        </form>
      </details>
    <?php endif; ?>
  </div>
</section>

<?php if ($canManage): ?>
  <details class="card mb-4">
    <summary class="card-header" style="cursor: pointer"><?= e(__('curriculum.add_unit')) ?></summary>
    <form method="post" action="/curriculum/<?= (int) $plan['id'] ?>/units" class="card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label" for="title_en"><?= e(__('curriculum.unit_title_en')) ?> <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="title_en" name="title_en" maxlength="190" required>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="title_ar"><?= e(__('curriculum.unit_title_ar')) ?></label>
          <input type="text" class="form-control" id="title_ar" name="title_ar" maxlength="190" dir="rtl">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="start_week"><?= e(__('curriculum.start_week')) ?></label>
          <input type="number" class="form-control" id="start_week" name="start_week" min="1" max="40">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="end_week"><?= e(__('curriculum.end_week')) ?></label>
          <input type="number" class="form-control" id="end_week" name="end_week" min="1" max="40">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="competencies"><?= e(__('curriculum.competencies')) ?></label>
          <input type="text" class="form-control" id="competencies" name="competencies" maxlength="500">
        </div>
        <div class="col-12">
          <label class="form-label" for="objectives"><?= e(__('curriculum.objectives')) ?></label>
          <textarea class="form-control" id="objectives" name="objectives" rows="2" maxlength="2000"></textarea>
        </div>
      </div>
      <div class="mt-3">
        <button type="submit" class="btn btn-primary"><?= e(__('curriculum.add_unit')) ?></button>
      </div>
    </form>
  </details>
<?php endif; ?>
