<?php
/**
 * Attendance policy: rules, overrides ... and what they mean for one learner.
 *
 * @var list<array<string,mixed>> $rules
 * @var list<array<string,mixed>> $overrides
 * @var list<array<string,mixed>> $years
 * @var list<array<string,mixed>> $grades
 * @var array<string,mixed>|null $lookup
 * @var string $lookup_code
 * @var string $lookup_date
 * @var array<string,mixed>|null $summary
 * @var list<string> $excused_treatments
 * @var list<string> $late_treatments
 * @var string $today
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('attendance.policy.title');
$activeNav = 'attendance-policy';
$pageSubtitle = __('attendance.policy.subtitle');
$canManage = hasPermission('attendance.manage');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="alert alert-info d-flex gap-3 align-items-start" role="note">
  <?= icon('info', 'n-icon-lg flex-shrink-0') ?>
  <div>
    <div class="fw-semibold"><?= e(__('attendance.policy.no_default_notice')) ?></div>
    <div class="small"><?= e(__('attendance.policy.baccalaureate_note')) ?></div>
  </div>
</div>

<?php if ($lookup !== null): ?>
  <section class="card mb-4">
    <div class="card-body">
      <h2 class="h5 mb-3"><?= e(__('attendance.policy.lookup_result')) ?></h2>
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
          <div class="fw-semibold"><?= e((string) $lookup['student']['full_name']) ?></div>
          <div class="small text-muted" dir="ltr"><?= e((string) $lookup['student']['student_code']) ?></div>
          <div class="small text-muted"><?= e((string) $lookup['date']) ?></div>
        </div>
        <div class="text-end">
          <?php if (!$lookup['configured']): ?>
            <span class="badge text-bg-secondary"><?= e(__('attendance.policy.not_configured')) ?></span>
          <?php else: ?>
            <div class="fs-3 fw-bold" dir="ltr"><?= $lookup['threshold'] !== null ? e(number_format((float) $lookup['threshold'], 1)) . '%' : '—' ?></div>
            <div class="small text-muted">
              <?= e(__('attendance.policy.' . ($lookup['enforcement'] === 'enforced' ? 'enforced' : 'advisory'))) ?>
              · <?= e(__('attendance.policy.source.' . $lookup['source'])) ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($lookup['configured']): ?>
        <div class="row g-3 mt-2">
          <div class="col-6 col-md-3">
            <div class="text-muted small"><?= e(__('attendance.policy.percent')) ?></div>
            <div class="fw-semibold" dir="ltr"><?= $lookup['percent'] === null ? '—' : e(number_format((float) $lookup['percent'], 1)) . '%' ?></div>
          </div>
          <div class="col-6 col-md-3">
            <div class="text-muted small"><?= e(__('attendance.policy.attended_days')) ?></div>
            <div class="fw-semibold" dir="ltr"><?= (int) $lookup['attended_days'] ?> / <?= (int) $lookup['counted_days'] ?></div>
          </div>
          <div class="col-6 col-md-3">
            <div class="text-muted small"><?= e(__('attendance.policy.excluded_days')) ?></div>
            <div class="fw-semibold" dir="ltr"><?= (int) $lookup['excluded_days'] ?></div>
          </div>
          <div class="col-6 col-md-3">
            <div class="text-muted small"><?= e(__('attendance.policy.outcome')) ?></div>
            <div>
              <?php if ($lookup['meets'] === null): ?>
                <span class="badge text-bg-secondary"><?= e(__('attendance.policy.no_data')) ?></span>
              <?php else: ?>
                <span class="badge text-bg-<?= $lookup['meets'] ? 'success' : ($lookup['gates_examination'] ? 'danger' : 'warning') ?>">
                  <?= e($lookup['meets'] ? __('attendance.policy.meets') : __('attendance.policy.not_meets')) ?>
                </span>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <p class="small text-muted mt-3 mb-0">
          <?= e(__('attendance.policy.explanation')) ?>
          <?php if ($lookup['effective_from'] !== null): ?>
            · <?= e(__('attendance.policy.effective')) ?>
            <span dir="ltr"><?= e((string) $lookup['effective_from']) ?><?= $lookup['effective_to'] !== null ? ' – ' . e((string) $lookup['effective_to']) : '' ?></span>
          <?php endif; ?>
        </p>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-12 col-lg-7">
    <form method="get" action="/attendance/policy" class="card card-body h-100">
      <h2 class="h5 mb-3"><?= e(__('attendance.policy.lookup')) ?></h2>
      <div class="row g-2 align-items-end">
        <div class="col-6 col-md-5">
          <label class="form-label" for="l-code"><?= e(__('attendance.policy.student_code')) ?></label>
          <input class="form-control" id="l-code" name="student_code" value="<?= e($lookup_code) ?>" maxlength="30" dir="ltr" required>
        </div>
        <div class="col-6 col-md-4">
          <label class="form-label" for="l-date"><?= e(__('attendance.policy.as_of')) ?></label>
          <input type="date" class="form-control" id="l-date" name="date" value="<?= e($lookup_date) ?>" max="<?= e($today) ?>">
        </div>
        <div class="col-12 col-md-3 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('attendance.policy.check')) ?></button>
        </div>
      </div>
      <p class="small text-muted mb-0 mt-2"><?= e(__('attendance.policy.lookup_hint')) ?></p>
    </form>
  </div>
  <div class="col-12 col-lg-5">
    <div class="card card-body h-100">
      <h2 class="h5 mb-2"><?= e(__('attendance.policy.summary')) ?></h2>
      <p class="small text-muted"><?= e(__('attendance.policy.summary_hint')) ?></p>
      <?php if ($summary !== null): ?>
        <?php if (!$summary['configured']): ?>
          <p class="mb-0 text-muted"><?= e(__('attendance.policy.not_configured')) ?></p>
        <?php else: ?>
          <div class="d-flex gap-4">
            <div>
              <div class="fs-4 fw-bold" dir="ltr"><?= count($summary['rows']) ?></div>
              <div class="small text-muted"><?= e(__('attendance.policy.configured_count')) ?></div>
            </div>
            <div>
              <div class="fs-4 fw-bold <?= $summary['below'] > 0 ? 'text-danger' : '' ?>" dir="ltr"><?= (int) $summary['below'] ?></div>
              <div class="small text-muted"><?= e(__('attendance.policy.below_count')) ?></div>
            </div>
            <div>
              <div class="fs-4 fw-bold" dir="ltr"><?= $summary['enforced'] ? e(__('attendance.policy.enforced')) : e(__('attendance.policy.advisory')) ?></div>
              <div class="small text-muted"><?= e(__('attendance.policy.enforcement')) ?></div>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>
      <a href="/attendance/policy?report=1&date=<?= e(urlencode($lookup_date)) ?>" class="btn btn-outline-secondary btn-sm mt-3 align-self-start">
        <?= e(__('attendance.policy.run_report')) ?>
      </a>
    </div>
  </div>
</div>

<section class="mb-5">
  <h2 class="h5 mb-3"><?= e(__('attendance.policy.rules')) ?></h2>

  <?php if ($canManage): ?>
    <form method="post" action="/attendance/policy/rules" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <h3 class="h6 mb-3"><?= e(__('attendance.policy.new_rule')) ?></h3>
      <div class="row g-2 align-items-end">
        <div class="col-6 col-md-2">
          <label class="form-label" for="r-code"><?= e(__('attendance.policy.code')) ?></label>
          <input class="form-control" id="r-code" name="code" required maxlength="40" dir="ltr" placeholder="attendance-2026">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="r-en"><?= e(__('attendance.policy.name_en')) ?></label>
          <input class="form-control" id="r-en" name="name_en" required maxlength="150" dir="ltr">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="r-ar"><?= e(__('attendance.policy.name_ar')) ?></label>
          <input class="form-control" id="r-ar" name="name_ar" required maxlength="150" dir="rtl">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="r-threshold"><?= e(__('attendance.policy.threshold')) ?></label>
          <input type="number" class="form-control" id="r-threshold" name="threshold_percent" min="1" max="100" step="0.1" value="85" required dir="ltr">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="r-from"><?= e(__('attendance.policy.effective_from')) ?></label>
          <input type="date" class="form-control" id="r-from" name="effective_from" required value="<?= e($today) ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="r-to"><?= e(__('attendance.policy.effective_to')) ?></label>
          <input type="date" class="form-control" id="r-to" name="effective_to">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="r-year"><?= e(__('attendance.policy.year')) ?></label>
          <select class="form-select" id="r-year" name="academic_year_id">
            <option value=""><?= e(__('attendance.policy.any_year')) ?></option>
            <?php foreach ($years as $year): ?>
              <option value="<?= (int) $year['id'] ?>"><?= e((string) $year['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="r-grade"><?= e(__('attendance.policy.grade')) ?></label>
          <select class="form-select" id="r-grade" name="grade_id">
            <option value=""><?= e(__('attendance.policy.any_grade')) ?></option>
            <?php foreach ($grades as $grade): ?>
              <option value="<?= (int) $grade['id'] ?>"><?= e(currentLocale() === 'ar' ? (string) $grade['name_ar'] : (string) $grade['name_en']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="r-track"><?= e(__('attendance.policy.track')) ?></label>
          <input class="form-control" id="r-track" name="track" maxlength="40" placeholder="<?= e(__('attendance.policy.any_track')) ?>">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="r-excused"><?= e(__('attendance.policy.excused')) ?></label>
          <select class="form-select" id="r-excused" name="excused_treatment">
            <?php foreach ($excused_treatments as $treatment): ?>
              <option value="<?= e($treatment) ?>"><?= e(__('attendance.policy.treatment.' . $treatment)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="r-late"><?= e(__('attendance.policy.late')) ?></label>
          <select class="form-select" id="r-late" name="late_treatment">
            <?php foreach ($late_treatments as $treatment): ?>
              <option value="<?= e($treatment) ?>"><?= e(__('attendance.policy.treatment.' . $treatment)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="r-notes"><?= e(__('attendance.policy.notes')) ?></label>
          <input class="form-control" id="r-notes" name="notes" maxlength="500">
        </div>
        <div class="col-12 col-md-2 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('attendance.policy.create')) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($rules === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('check-circle', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('attendance.policy.no_rules')) ?></h3>
      <p class="n-empty-description"><?= e(__('attendance.policy.no_rules_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('attendance.policy.code')) ?></th>
            <th><?= e(__('attendance.policy.scope')) ?></th>
            <th><?= e(__('attendance.policy.threshold')) ?></th>
            <th><?= e(__('attendance.policy.effective')) ?></th>
            <th><?= e(__('attendance.policy.enforcement')) ?></th>
            <th><?= e(__('common.status')) ?></th>
            <?php if ($canManage): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rules as $rule): ?>
            <tr>
              <td>
                <div class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $rule['name_ar'] : (string) $rule['name_en']) ?></div>
                <div class="small text-muted" dir="ltr"><code><?= e((string) $rule['code']) ?></code></div>
              </td>
              <td class="small">
                <?= e((string) ($rule['year_label'] ?? __('attendance.policy.any_year'))) ?><br>
                <?= e($rule['grade_en'] !== null ? (currentLocale() === 'ar' ? (string) $rule['grade_ar'] : (string) $rule['grade_en']) : __('attendance.policy.any_grade')) ?>
                <?= $rule['track'] !== null ? ' · ' . e((string) $rule['track']) : '' ?>
              </td>
              <td dir="ltr"><?= e(number_format((float) $rule['threshold_percent'], 1)) ?>%</td>
              <td class="small" dir="ltr">
                <?= e((string) $rule['effective_from']) ?><?= $rule['effective_to'] !== null ? ' – ' . e((string) $rule['effective_to']) : '' ?>
              </td>
              <td>
                <span class="badge text-bg-<?= $rule['enforcement'] === 'enforced' ? 'success' : 'secondary' ?>">
                  <?= e(__('attendance.policy.' . $rule['enforcement'])) ?>
                </span>
                <?php if ($rule['approver_name'] !== null): ?>
                  <div class="small text-muted"><?= e((string) $rule['approver_name']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge text-bg-<?= (int) $rule['is_active'] === 1 ? 'success' : 'secondary' ?>">
                  <?= e((int) $rule['is_active'] === 1 ? __('common.active') : __('common.inactive')) ?>
                </span>
              </td>
              <?php if ($canManage): ?>
                <td class="text-end">
                  <?php if ($rule['enforcement'] === 'advisory'): ?>
                    <form method="post" action="/attendance/policy/rules/<?= (int) $rule['id'] ?>/approve" class="d-inline">
                      <?= CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-outline-success"><?= e(__('attendance.policy.approve')) ?></button>
                    </form>
                  <?php else: ?>
                    <form method="post" action="/attendance/policy/rules/<?= (int) $rule['id'] ?>/advisory" class="d-inline">
                      <?= CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('attendance.policy.revert')) ?></button>
                    </form>
                  <?php endif; ?>
                  <form method="post" action="/attendance/policy/rules/<?= (int) $rule['id'] ?>/toggle" class="d-inline">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                      <?= e((int) $rule['is_active'] === 1 ? __('common.deactivate') : __('common.activate')) ?>
                    </button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section>
  <h2 class="h5 mb-3"><?= e(__('attendance.policy.overrides')) ?></h2>

  <?php if ($canManage): ?>
    <form method="post" action="/attendance/policy/overrides" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-2 align-items-end">
        <div class="col-6 col-md-2">
          <label class="form-label" for="o-code"><?= e(__('attendance.policy.student_code')) ?></label>
          <input class="form-control" id="o-code" name="student_code" required maxlength="30" dir="ltr">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="o-threshold"><?= e(__('attendance.policy.threshold')) ?></label>
          <input type="number" class="form-control" id="o-threshold" name="threshold_percent" min="1" max="100" step="0.1" required dir="ltr">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="o-from"><?= e(__('attendance.policy.effective_from')) ?></label>
          <input type="date" class="form-control" id="o-from" name="effective_from" required value="<?= e($today) ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="o-to"><?= e(__('attendance.policy.effective_to')) ?></label>
          <input type="date" class="form-control" id="o-to" name="effective_to">
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="o-reason"><?= e(__('attendance.policy.reason')) ?></label>
          <input class="form-control" id="o-reason" name="reason" required minlength="10" maxlength="500">
        </div>
        <div class="col-12 col-md-2 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('attendance.policy.add_override')) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($overrides === []): ?>
    <p class="text-muted small mb-0"><?= e(__('attendance.policy.no_overrides')) ?></p>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('attendance.policy.student')) ?></th>
            <th><?= e(__('attendance.policy.threshold')) ?></th>
            <th><?= e(__('attendance.policy.reason')) ?></th>
            <th><?= e(__('attendance.policy.effective')) ?></th>
            <th><?= e(__('common.status')) ?></th>
            <?php if ($canManage): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($overrides as $override): ?>
            <tr class="<?= $override['revoked_at'] !== null ? 'text-muted' : '' ?>">
              <td>
                <?= e((string) $override['full_name']) ?>
                <div class="small text-muted" dir="ltr"><?= e((string) $override['student_code']) ?></div>
              </td>
              <td dir="ltr"><?= e(number_format((float) $override['threshold_percent'], 1)) ?>%</td>
              <td class="small"><?= e((string) $override['reason']) ?></td>
              <td class="small" dir="ltr"><?= e((string) $override['effective_from']) ?><?= $override['effective_to'] !== null ? ' – ' . e((string) $override['effective_to']) : '' ?></td>
              <td>
                <span class="badge text-bg-<?= $override['revoked_at'] === null ? 'success' : 'secondary' ?>">
                  <?= e($override['revoked_at'] === null ? __('common.active') : __('attendance.policy.revoked')) ?>
                </span>
              </td>
              <?php if ($canManage): ?>
                <td class="text-end">
                  <?php if ($override['revoked_at'] === null): ?>
                    <form method="post" action="/attendance/policy/overrides/<?= (int) $override['id'] ?>/revoke" class="d-inline-flex align-items-end gap-2">
                      <?= CsrfMiddleware::field() ?>
                      <div>
                        <label class="visually-hidden" for="rv-<?= (int) $override['id'] ?>"><?= e(__('attendance.policy.reason')) ?></label>
                        <input class="form-control form-control-sm" id="rv-<?= (int) $override['id'] ?>" name="reason" required maxlength="255" placeholder="<?= e(__('attendance.policy.reason')) ?>">
                      </div>
                      <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('attendance.policy.revoke')) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
