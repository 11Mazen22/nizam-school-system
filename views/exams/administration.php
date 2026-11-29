<?php
/**
 * Examination Administration — completeness, coverage and publication.
 *
 * The workspace is assembled by PortalService::examinationWorkspace from the
 * exams, scores, enrolment and teaching-assignment records. Publication is the
 * exams.is_active flag the learner and guardian portals filter on: a withdrawn
 * exam keeps its marks in the office and disappears from portals.
 *
 * @var ?array $workspace @var ?int $yearId
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('exams.administration');
$activeNav = 'exams';
$w = $workspace;
$summary = $w['summary'] ?? null;
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('exams.administration_subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a class="btn btn-outline-secondary" href="/exams"><?= icon('list', 'me-1') ?><?= e(__('exams.title')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($w === null || $summary === null): ?>
  <div class="card"><div class="card-body n-empty py-5">
    <div class="n-empty-icon"><?= icon('star') ?></div>
    <p class="fw-semibold mb-1"><?= e(__('students.no_active_year')) ?></p>
    <p class="text-muted small mb-0"><?= e(__('exams.administration_subtitle')) ?></p>
  </div></div>
<?php else: ?>

  <div class="row row-cols-2 row-cols-lg-4 g-3 mb-4">
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('exams.total')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['exams'] ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('exams.published')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['published'] ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('exams.coverage')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= $summary['coverage_percent'] === null ? '—' : e((string) $summary['coverage_percent']) . '%' ?></div>
      <div class="small text-muted"><span dir="ltr"><?= (int) $summary['entered_rows'] ?> / <?= (int) $summary['expected_rows'] ?></span> <?= e(__('exams.rows_entered')) ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100<?= (int) $summary['without_scores'] > 0 ? ' border-warning' : '' ?>"><div class="card-body">
      <div class="text-muted small"><?= e(__('exams.without_scores')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['without_scores'] ?></div>
    </div></div></div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex align-items-center gap-2">
      <?= icon('star') ?><span class="fw-semibold"><?= e(__('exams.administration')) ?></span>
      <span class="badge text-bg-light border ms-auto"><?= e(__('exams.publication_note')) ?></span>
    </div>
    <?php if ($w['exams'] === []): ?>
      <div class="card-body"><p class="text-muted small mb-0"><?= e(__('exams.empty_title')) ?></p></div>
    <?php else: ?>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
        <thead class="table-light">
          <tr>
            <th><?= e(__('exams.name')) ?></th>
            <th><?= e(__('exams.term')) ?></th>
            <th><?= e(__('exams.rows_entered')) ?></th>
            <th><?= e(__('exams.coverage')) ?></th>
            <th><?= e(__('exams.missing_classes')) ?></th>
            <th><?= e(__('common.status')) ?></th>
            <th class="text-end"><?= e(__('common.actions')) ?></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($w['exams'] as $exam): ?>
          <?php $coverage = $exam['coverage_percent']; $bar = $coverage === null ? 0 : max(0, min(100, (float) $coverage)); ?>
          <tr>
            <td data-label="<?= e(__('exams.name')) ?>">
              <a class="fw-semibold text-decoration-none" href="/exams/<?= (int) $exam['id'] ?>/scores"><?= e(currentLocale() === 'ar' ? (string) $exam['name_ar'] : (string) $exam['name_en']) ?></a>
              <div class="small text-muted"><span dir="ltr"><?= (int) $exam['learners_scored'] ?></span> <?= e(__('affairs.learners')) ?> · <span dir="ltr"><?= (int) $exam['subjects_scored'] ?></span> <?= e(__('subjects.subject')) ?></div>
            </td>
            <td data-label="<?= e(__('exams.term')) ?>" dir="ltr"><?= (int) $exam['term'] ?></td>
            <td data-label="<?= e(__('exams.rows_entered')) ?>" dir="ltr" class="font-monospace"><?= (int) $exam['entered'] ?> / <?= (int) $exam['expected'] ?></td>
            <td data-label="<?= e(__('exams.coverage')) ?>">
              <div class="d-flex align-items-center gap-2">
                <div class="progress flex-grow-1" role="progressbar" aria-valuenow="<?= (int) round($bar) ?>" aria-valuemin="0" aria-valuemax="100" style="height:6px;min-width:60px;">
                  <div class="progress-bar <?= $exam['is_complete'] ? 'bg-success' : 'bg-warning' ?>" style="width: <?= (int) round($bar) ?>%"></div>
                </div>
                <span class="small" dir="ltr"><?= $coverage === null ? '—' : e((string) $coverage) . '%' ?></span>
              </div>
            </td>
            <td data-label="<?= e(__('exams.missing_classes')) ?>">
              <?php if ($exam['missing_classes'] === []): ?>
                <span class="small text-success"><?= e(__('exams.no_missing_classes')) ?></span>
              <?php else: ?>
                <?php foreach (array_slice($exam['missing_classes'], 0, 4) as $class): ?>
                  <span class="badge text-bg-light border"><?= e((string) $class['name']) ?></span>
                <?php endforeach; ?>
                <?php if (count($exam['missing_classes']) > 4): ?><span class="small text-muted" dir="ltr">+<?= count($exam['missing_classes']) - 4 ?></span><?php endif; ?>
              <?php endif; ?>
            </td>
            <td data-label="<?= e(__('common.status')) ?>">
              <span class="badge <?= $exam['is_published'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($exam['is_published'] ? __('exams.status_published') : __('exams.status_unpublished')) ?></span>
            </td>
            <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
              <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                <a class="btn btn-sm btn-outline-primary" href="/exams/<?= (int) $exam['id'] ?>/scores" title="<?= e(__('exams.enter_scores')) ?>"><?= icon('edit') ?></a>
                <a class="btn btn-sm btn-outline-secondary" href="/exams/<?= (int) $exam['id'] ?>/scores/import" title="<?= e(__('exams.import_title')) ?>"><?= icon('upload') ?></a>
                <a class="btn btn-sm btn-outline-secondary" href="/exams/ranking" title="<?= e(__('exams.ranking')) ?>"><?= icon('trending-up') ?></a>
                <?php if (hasPermission('exams.publish')): ?>
                  <form method="post" action="/exams/<?= (int) $exam['id'] ?>/publish" class="d-inline">
                    <?= CsrfMiddleware::field() ?>
                    <input type="hidden" name="publish" value="<?= $exam['is_published'] ? '0' : '1' ?>">
                    <button type="submit" class="btn btn-sm <?= $exam['is_published'] ? 'btn-outline-warning' : 'btn-outline-success' ?>">
                      <?= $exam['is_published'] ? e(__('exams.unpublish')) : e(__('exams.publish')) ?>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </div>

  <section class="card mb-4">
    <div class="card-header d-flex align-items-center gap-2"><?= icon('chalkboard') ?><span class="fw-semibold"><?= e(__('exams.coverage')) ?></span></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0 n-table-stack">
      <thead class="table-light"><tr><th><?= e(__('classes.class')) ?></th><th><?= e(__('affairs.learners')) ?></th><th><?= e(__('subjects.subject')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($w['classes'] as $class): ?>
        <tr>
          <td data-label="<?= e(__('classes.class')) ?>" class="fw-semibold"><?= e((string) $class['name']) ?></td>
          <td data-label="<?= e(__('affairs.learners')) ?>" dir="ltr"><?= (int) $class['learners'] ?></td>
          <td data-label="<?= e(__('subjects.subject')) ?>" dir="ltr"><?= (int) ($w['subjects_by_class'][(int) $class['id']] ?? 0) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>

  <p class="small text-muted mb-0"><?= e(__('exams.coverage_note')) ?></p>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
