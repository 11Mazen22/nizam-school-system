<?php
/**
 * Decision 150/2026, Article 10 -- exceptional absence, illness and the free
 * second opportunity.
 *
 * @var array<string,mixed> $student
 * @var int $studentId
 * @var array<string,mixed> $summary
 */
use App\Middleware\CsrfMiddleware;

$locale = currentLocale();
$pageTitle = __('article10.title');
$activeNav = 'students';

ob_start(); ?>
<a href="/baccalaureate/<?= (int) $studentId ?>" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('baccalaureate.open')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('user') ?>
        <span><?= e(__('article10.learner')) ?></span>
      </div>
      <div class="card-body">
        <h2 class="h5 mb-1"><?= e((string) $student['full_name']) ?></h2>
        <p class="text-muted small mono mb-3" dir="ltr"><?= e((string) $student['student_code']) ?></p>
        <ul class="list-unstyled small mb-0">
          <li class="d-flex justify-content-between gap-2 py-1 border-bottom">
            <span class="text-muted"><?= e(__('article10.approved')) ?></span>
            <strong dir="ltr"><?= (int) $summary['approved'] ?></strong>
          </li>
          <li class="d-flex justify-content-between gap-2 py-1 border-bottom">
            <span class="text-muted"><?= e(__('article10.pending')) ?></span>
            <strong dir="ltr"><?= (int) $summary['pending'] ?></strong>
          </li>
          <li class="d-flex justify-content-between gap-2 py-1 border-bottom">
            <span class="text-muted"><?= e(__('article10.excused_absences')) ?></span>
            <strong dir="ltr"><?= (int) $summary['excused_absences'] ?></strong>
          </li>
          <li class="d-flex justify-content-between gap-2 py-1">
            <span class="text-muted"><?= e(__('article10.year_not_counted')) ?></span>
            <strong><?= e(__($summary['year_not_counted'] ? 'common.yes' : 'common.no')) ?></strong>
          </li>
        </ul>
        <?php if ($summary['unsupported_excused'] > 0): ?>
          <div class="alert alert-warning small mt-3 mb-0"><?= e(__('article10.unsupported_excused')) ?></div>
        <?php endif; ?>
        <?php if ($summary['second_opportunity_available']): ?>
          <div class="alert alert-info small mt-3 mb-0"><?= e(__('article10.second_available')) ?></div>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-lg-8">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('clipboard-check') ?>
        <span><?= e(__('article10.record_title')) ?></span>
      </div>
      <div class="card-body">
        <?php if (!hasPermission('students.edit')): ?>
          <p class="text-muted small mb-0"><?= e(__('article10.read_only')) ?></p>
        <?php else: ?>
          <p class="small text-muted"><?= e(__('article10.article_note')) ?></p>
          <form method="post" action="/students/<?= (int) $studentId ?>/exceptions">
            <?= CsrfMiddleware::field() ?>
            <div class="row g-2 mb-3">
              <div class="col-sm-6">
                <label class="form-label" for="caseType"><?= e(__('article10.case_type')) ?></label>
                <select class="form-select" id="caseType" name="case_type" required>
                  <?php foreach (['exceptional_absence', 'exam_illness', 'year_illness', 'sudden_illness_exam'] as $type): ?>
                    <option value="<?= e($type) ?>"><?= e(__('article10.type_' . $type)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-sm-3">
                <label class="form-label" for="fromDate"><?= e(__('article10.from')) ?></label>
                <input type="date" class="form-control" id="fromDate" name="from_date" value="<?= e(date('Y-m-d')) ?>" required>
              </div>
              <div class="col-sm-3">
                <label class="form-label" for="toDate"><?= e(__('article10.to')) ?></label>
                <input type="date" class="form-control" id="toDate" name="to_date">
              </div>
            </div>
            <div class="row g-2 mb-3">
              <div class="col-sm-7">
                <label class="form-label" for="reportReference"><?= e(__('article10.report_reference')) ?></label>
                <input class="form-control" id="reportReference" name="report_reference" required maxlength="120" autocomplete="off">
              </div>
              <div class="col-sm-5">
                <label class="form-label" for="reportIssuer"><?= e(__('article10.report_issuer')) ?></label>
                <input class="form-control" id="reportIssuer" name="report_issuer" maxlength="160" autocomplete="off">
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label" for="notes"><?= e(__('article10.notes')) ?></label>
              <input class="form-control" id="notes" name="notes" maxlength="500" autocomplete="off">
            </div>
            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" id="secondOpportunity" name="second_opportunity" value="1">
              <label class="form-check-label" for="secondOpportunity"><?= e(__('article10.grant_second')) ?></label>
            </div>
            <button type="submit" class="btn btn-primary"><?= e(__('article10.record')) ?></button>
          </form>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<section class="card mt-4">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('history') ?>
    <span><?= e(__('article10.cases')) ?></span>
    <span class="badge text-bg-light border ms-auto"><?= count($summary['cases']) ?></span>
  </div>
  <?php if ($summary['cases'] === []): ?>
    <div class="card-body"><p class="text-muted small mb-0"><?= e(__('article10.cases_empty')) ?></p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle mb-0 n-table-stack">
        <thead class="table-light">
          <tr>
            <th><?= e(__('article10.case_type')) ?></th>
            <th><?= e(__('article10.period')) ?></th>
            <th><?= e(__('article10.report')) ?></th>
            <th><?= e(__('article10.status')) ?></th>
            <th><?= e(__('article10.second')) ?></th>
            <th><?= e(__('common.actions')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($summary['cases'] as $case): ?>
            <?php $status = (string) $case['approval_status']; ?>
            <tr>
              <td data-label="<?= e(__('article10.case_type')) ?>">
                <span class="fw-semibold"><?= e(__('article10.type_' . (string) $case['case_type'])) ?></span>
                <?php if (!empty($case['notes'])): ?>
                  <small class="d-block text-muted"><?= e((string) $case['notes']) ?></small>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('article10.period')) ?>" dir="ltr" class="small">
                <?= e((string) $case['from_date']) ?><?= empty($case['to_date']) ? '' : ' → ' . e((string) $case['to_date']) ?>
              </td>
              <td data-label="<?= e(__('article10.report')) ?>" class="small">
                <?= e((string) $case['report_reference']) ?>
                <?php if (!empty($case['report_issuer'])): ?>
                  <small class="d-block text-muted"><?= e((string) $case['report_issuer']) ?></small>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('article10.status')) ?>">
                <span class="badge <?= $status === 'approved' ? 'text-bg-success' : ($status === 'rejected' ? 'text-bg-danger' : 'text-bg-secondary') ?>">
                  <?= e(__('article10.status_' . $status)) ?>
                </span>
                <?php if (!empty($case['approved_by_name'])): ?>
                  <small class="d-block text-muted"><?= e((string) $case['approved_by_name']) ?></small>
                <?php endif; ?>
                <?php if (!empty($case['rejection_reason'])): ?>
                  <small class="d-block text-muted"><?= e((string) $case['rejection_reason']) ?></small>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('article10.second')) ?>" class="small">
                <?php if ((int) $case['second_opportunity_granted'] !== 1): ?>
                  —
                <?php elseif ($case['second_opportunity_used_on'] !== null): ?>
                  <?= e(__('article10.second_used_on', ['date' => (string) $case['second_opportunity_used_on']])) ?>
                <?php else: ?>
                  <?= e(__('article10.second_granted')) ?>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('common.actions')) ?>">
                <?php if (hasPermission('students.edit') && $status === 'pending'): ?>
                  <div class="d-flex gap-2">
                    <form method="post" action="/students/<?= (int) $studentId ?>/exceptions/<?= (int) $case['id'] ?>/approve">
                      <?= CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-success"><?= e(__('article10.approve')) ?></button>
                    </form>
                    <form method="post" action="/students/<?= (int) $studentId ?>/exceptions/<?= (int) $case['id'] ?>/reject" class="d-flex gap-1">
                      <?= CsrfMiddleware::field() ?>
                      <input class="form-control form-control-sm" name="reason" placeholder="<?= e(__('article10.reject_reason')) ?>" required maxlength="255" style="min-width: 8rem; max-width: 12rem;">
                      <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('article10.reject')) ?></button>
                    </form>
                  </div>
                <?php elseif (hasPermission('students.edit') && $status === 'approved' && (int) $case['second_opportunity_granted'] === 1 && $case['second_opportunity_used_on'] === null): ?>
                  <form method="post" action="/students/<?= (int) $studentId ?>/exceptions/<?= (int) $case['id'] ?>/second-opportunity" class="d-flex gap-1">
                    <?= CsrfMiddleware::field() ?>
                    <input type="date" class="form-control form-control-sm" name="used_on" value="<?= e(date('Y-m-d')) ?>" required>
                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('article10.use_second')) ?></button>
                  </form>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
