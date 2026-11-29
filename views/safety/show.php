<?php
/**
 * One safety inspection: checklist, findings, correction, verification and
 * closure.
 *
 * @var array<string,mixed> $inspection
 * @var list<array<string,mixed>> $checks
 * @var list<array<string,mixed>> $findings
 * @var list<string> $results @var list<string> $severities
 * @var bool $canManage @var bool $canVerify
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('safety.area.' . $inspection['area']);
$activeNav = 'safety';
$pageSubtitle = (string) $inspection['reference'];
$isOpen = (string) $inspection['status'] === 'open';
$resultTone = ['pass' => 'success', 'fail' => 'danger', 'na' => 'secondary'];
$findingTone = ['open' => 'danger', 'corrected' => 'warning', 'verified' => 'success'];
$severityTone = ['low' => 'secondary', 'medium' => 'warning', 'high' => 'danger', 'critical' => 'dark'];

ob_start(); ?>
<a href="/safety" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('safety.back')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="card card-body mb-4">
  <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
    <div>
      <h2 class="h4 mb-1"><?= e(__('safety.area.' . $inspection['area'])) ?></h2>
      <div class="small text-muted" dir="ltr"><?= e((string) $inspection['reference']) ?> · <?= e((string) $inspection['inspected_on']) ?></div>
    </div>
    <div class="text-end small text-muted">
      <span class="badge text-bg-<?= $isOpen ? 'warning' : 'success' ?>"><?= e(__('safety.status.' . $inspection['status'])) ?></span>
      <div class="mt-2"><?= e(__('safety.inspector')) ?>: <?= e((string) ($inspection['inspector_name'] ?? '—')) ?></div>
      <?php if (!empty($inspection['closed_at'])): ?>
        <div><?= e(__('safety.closed_by')) ?>: <?= e((string) ($inspection['closer_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $inspection['closed_at']) ?></span></div>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!empty($inspection['summary'])): ?>
    <p class="mt-3 mb-0"><?= nl2br(e((string) $inspection['summary'])) ?></p>
  <?php endif; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-4">
    <div class="card card-body text-center"><div class="stat-value"><?= (int) $inspection['check_count'] ?></div><div class="small text-muted"><?= e(__('safety.checklist')) ?></div></div>
  </div>
  <div class="col-4">
    <div class="card card-body text-center"><div class="stat-value"><?= (int) $inspection['finding_count'] ?></div><div class="small text-muted"><?= e(__('safety.findings')) ?></div></div>
  </div>
  <div class="col-4">
    <div class="card card-body text-center"><div class="stat-value"><?= (int) $inspection['open_count'] + (int) $inspection['corrected_count'] ?></div><div class="small text-muted"><?= e(__('safety.unresolved')) ?></div></div>
  </div>
</div>

<div class="card card-body mb-4">
  <h2 class="h6 d-flex align-items-center gap-2"><?= icon('clipboard-list') ?><span><?= e(__('safety.checklist')) ?></span></h2>
  <?php if ($checks === []): ?>
    <p class="small text-muted mb-0 mt-2"><?= e(__('safety.no_checks')) ?></p>
  <?php else: ?>
    <div class="table-responsive mt-2">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('safety.check')) ?></th>
            <th><?= e(__('safety.result')) ?></th>
            <th><?= e(__('safety.note')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($checks as $check): ?>
            <tr>
              <td><?= e((string) $check['label']) ?></td>
              <td><span class="badge text-bg-<?= e($resultTone[$check['result']] ?? 'secondary') ?>"><?= e(__('safety.result.' . $check['result'])) ?></span></td>
              <td class="small text-muted"><?= e((string) ($check['note'] ?? '—')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($isOpen && $canManage): ?>
    <form method="post" action="/safety/<?= (int) $inspection['id'] ?>/checks" class="row g-2 mt-3">
      <?= CsrfMiddleware::field() ?>
      <div class="col-12 col-md-5">
        <label class="form-label small" for="check-label"><?= e(__('safety.check')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="check-label" name="label" maxlength="190" required>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small" for="check-result"><?= e(__('safety.result')) ?> <span class="text-danger">*</span></label>
        <select class="form-select" id="check-result" name="result" required>
          <?php foreach ($results as $result): ?>
            <option value="<?= e($result) ?>"><?= e(__('safety.result.' . $result)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small" for="check-note"><?= e(__('safety.note')) ?></label>
        <input class="form-control" id="check-note" name="note" maxlength="500">
      </div>
      <div class="col-12 col-md-2 d-flex align-items-end">
        <button type="submit" class="btn btn-primary w-100"><?= e(__('safety.save_check')) ?></button>
      </div>
    </form>
  <?php endif; ?>
</div>

<div class="card card-body mb-4">
  <h2 class="h6 d-flex align-items-center gap-2"><?= icon('alert-triangle') ?><span><?= e(__('safety.findings')) ?></span></h2>
  <?php if ($findings === []): ?>
    <p class="small text-muted mb-0 mt-2"><?= e(__('safety.no_findings')) ?></p>
  <?php else: ?>
    <?php foreach ($findings as $finding): ?>
      <?php $findingId = (int) $finding['id']; $findingStatus = (string) $finding['status']; ?>
      <div class="border-top py-3">
        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
          <div>
            <div>
              <span class="badge text-bg-<?= e($severityTone[$finding['severity']] ?? 'secondary') ?>"><?= e(__('safety.severity.' . $finding['severity'])) ?></span>
              <span class="ms-1"><?= e((string) $finding['description']) ?></span>
            </div>
            <div class="small text-muted mt-1">
              <?= e(__('safety.created_by')) ?>: <?= e((string) ($finding['creator_name'] ?? '—')) ?>
              <?php if (!empty($finding['due_on'])): ?> · <?= e(__('safety.due')) ?> <span dir="ltr"><?= e((string) $finding['due_on']) ?></span><?php endif; ?>
            </div>
            <?php if (!empty($finding['corrective_action'])): ?>
              <div class="small mt-1"><?= e(__('safety.corrective_action')) ?>: <?= e((string) $finding['corrective_action']) ?></div>
            <?php endif; ?>
            <?php if (!empty($finding['correction_note'])): ?>
              <div class="small mt-1 text-success"><?= e(__('safety.corrected_by')) ?>: <?= e((string) ($finding['corrector_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $finding['corrected_at']) ?></span></div>
              <div class="small"><?= e((string) $finding['correction_note']) ?></div>
            <?php endif; ?>
            <?php if (!empty($finding['verification_note'])): ?>
              <div class="small mt-1"><?= e(__('safety.verified_by')) ?>: <?= e((string) ($finding['verifier_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $finding['verified_at']) ?></span></div>
              <div class="small"><?= e((string) $finding['verification_note']) ?></div>
            <?php endif; ?>
          </div>
          <span class="badge text-bg-<?= e($findingTone[$findingStatus] ?? 'secondary') ?>"><?= e(__('safety.finding_status.' . $findingStatus)) ?></span>
        </div>

        <?php if ($isOpen && $findingStatus === 'open' && $canManage): ?>
          <details class="mt-2">
            <summary class="btn btn-sm btn-outline-primary"><?= e(__('safety.mark_corrected')) ?></summary>
            <form method="post" action="/safety/<?= (int) $inspection['id'] ?>/findings/<?= $findingId ?>/correct" class="mt-2">
              <?= CsrfMiddleware::field() ?>
              <textarea class="form-control form-control-sm mb-2" name="note" rows="2" maxlength="4000" placeholder="<?= e(__('safety.correction_note')) ?>" required></textarea>
              <button type="submit" class="btn btn-sm btn-primary"><?= e(__('safety.save_correction')) ?></button>
            </form>
          </details>
        <?php endif; ?>

        <?php if ($isOpen && $findingStatus === 'corrected' && $canVerify): ?>
          <details class="mt-2">
            <summary class="btn btn-sm btn-outline-success"><?= e(__('safety.mark_verified')) ?></summary>
            <form method="post" action="/safety/<?= (int) $inspection['id'] ?>/findings/<?= $findingId ?>/verify" class="mt-2">
              <?= CsrfMiddleware::field() ?>
              <textarea class="form-control form-control-sm mb-2" name="note" rows="2" maxlength="4000" placeholder="<?= e(__('safety.verification_note')) ?>" required></textarea>
              <div class="form-text mb-2"><?= e(__('safety.verifier_help')) ?></div>
              <button type="submit" class="btn btn-sm btn-success"><?= e(__('safety.save_verification')) ?></button>
            </form>
          </details>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($isOpen && $canManage): ?>
    <details class="mt-3">
      <summary class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1"><?= icon('plus') ?><?= e(__('safety.add_finding')) ?></summary>
      <form method="post" action="/safety/<?= (int) $inspection['id'] ?>/findings" class="row g-2 mt-2">
        <?= CsrfMiddleware::field() ?>
        <div class="col-12 col-md-3">
          <label class="form-label small" for="finding-severity"><?= e(__('safety.severity')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="finding-severity" name="severity" required>
            <?php foreach ($severities as $severity): ?>
              <option value="<?= e($severity) ?>"><?= e(__('safety.severity.' . $severity)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-5">
          <label class="form-label small" for="finding-check"><?= e(__('safety.check')) ?></label>
          <select class="form-select" id="finding-check" name="check_item_id">
            <option value=""><?= e(__('safety.no_check')) ?></option>
            <?php foreach ($checks as $check): ?>
              <option value="<?= (int) $check['id'] ?>"><?= e((string) $check['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small" for="finding-due"><?= e(__('safety.due')) ?></label>
          <input class="form-control" type="date" id="finding-due" name="due_on" dir="ltr">
        </div>
        <div class="col-12">
          <label class="form-label small" for="finding-description"><?= e(__('safety.description')) ?> <span class="text-danger">*</span></label>
          <textarea class="form-control" id="finding-description" name="description" rows="2" maxlength="4000" required></textarea>
        </div>
        <div class="col-12">
          <label class="form-label small" for="finding-action"><?= e(__('safety.corrective_action')) ?></label>
          <textarea class="form-control" id="finding-action" name="corrective_action" rows="2" maxlength="4000"></textarea>
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-primary"><?= e(__('safety.save_finding')) ?></button>
        </div>
      </form>
    </details>
  <?php endif; ?>
</div>

<?php if ($isOpen && $canVerify): ?>
  <div class="card card-body">
    <h2 class="h6"><?= e(__('safety.close_title')) ?></h2>
    <p class="small text-muted"><?= e(__('safety.close_help')) ?></p>
    <form method="post" action="/safety/<?= (int) $inspection['id'] ?>/close">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-success"
        <?= ((int) $inspection['check_count'] < 1 || (int) $inspection['open_count'] > 0 || (int) $inspection['corrected_count'] > 0) ? 'disabled' : '' ?>>
        <?= e(__('safety.close_action')) ?>
      </button>
    </form>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
