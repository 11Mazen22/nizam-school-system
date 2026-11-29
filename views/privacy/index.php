<?php
/**
 * Privacy register (REQ-18.6).
 *
 * @var array{consents:int,active:int,requests:int,requests_open:int,incidents:int,incidents_open:int} $counts
 * @var list<array<string,mixed>> $consents
 * @var list<array<string,mixed>> $requests
 * @var list<array<string,mixed>> $incidents
 * @var list<string> $kinds
 * @var list<string> $subjectTypes
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('privacy.title');
$pageSubtitle = __('privacy.subtitle');
$activeNav = 'privacy';
require dirname(__DIR__) . '/layout/start.php';

$today = date('Y-m-d');
$consentState = static function (array $row) use ($today): string {
    if ((string) ($row['withdrawn_on'] ?? '') !== '') {
        return 'withdrawn';
    }
    if (!empty($row['expires_on']) && (string) $row['expires_on'] < $today) {
        return 'expired';
    }

    return 'active';
};
$stateTone = ['active' => 'success', 'expired' => 'secondary', 'withdrawn' => 'dark', 'open' => 'danger', 'contained' => 'warning', 'closed' => 'success'];
$noticeTone = ['received' => 'warning', 'verified' => 'info', 'fulfilled' => 'success', 'refused' => 'secondary'];
?>

<div class="alert alert-light border small mb-4">
  <?= icon('shield-check') ?>
  <?= e(__('privacy.scope_note')) ?>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
      ['label' => __('privacy.stat_consents'), 'value' => $counts['active'], 'hint' => __('privacy.stat_consents_hint'), 'tone' => 'success'],
      ['label' => __('privacy.stat_requests'), 'value' => $counts['requests_open'], 'hint' => __('privacy.stat_requests_hint'), 'tone' => 'warning'],
      ['label' => __('privacy.stat_incidents'), 'value' => $counts['incidents_open'], 'hint' => __('privacy.stat_incidents_hint'), 'tone' => 'danger'],
      ['label' => __('privacy.stat_total'), 'value' => $counts['consents'] + $counts['requests'] + $counts['incidents'], 'hint' => __('privacy.stat_total_hint'), 'tone' => 'secondary'],
  ] as $card): ?>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="card h-100">
        <div class="card-body">
          <div class="small text-muted"><?= e($card['label']) ?></div>
          <div class="d-flex align-items-baseline gap-2">
            <span class="fs-3 fw-semibold"><?= (int) $card['value'] ?></span>
            <span class="badge text-bg-<?= e($card['tone']) ?>"><?= e($card['hint']) ?></span>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
  <a href="/privacy/consents/new" class="btn btn-primary d-inline-flex align-items-center gap-2"><?= icon('plus') ?><span><?= e(__('privacy.record_consent')) ?></span></a>
  <a href="/privacy/requests/new" class="btn btn-outline-primary d-inline-flex align-items-center gap-2"><?= icon('inbox') ?><span><?= e(__('privacy.log_request')) ?></span></a>
  <a href="#incidents" class="btn btn-outline-danger d-inline-flex align-items-center gap-2"><?= icon('alert-triangle') ?><span><?= e(__('privacy.record_incident')) ?></span></a>
</div>

<section class="card mb-4" id="consents">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="d-inline-flex align-items-center gap-2"><?= icon('clipboard-check') ?><?= e(__('privacy.consents_title')) ?></span>
    <span class="badge text-bg-light border"><?= count($consents) ?></span>
  </div>
  <div class="card-body p-0">
    <?php if ($consents === []): ?>
      <p class="small text-muted p-3 mb-0"><?= e(__('privacy.consents_empty')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('privacy.subject')) ?></th>
              <th><?= e(__('privacy.purpose')) ?></th>
              <th><?= e(__('privacy.basis')) ?></th>
              <th><?= e(__('privacy.form')) ?></th>
              <th><?= e(__('privacy.granted_on')) ?></th>
              <th><?= e(__('privacy.state')) ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($consents as $row): ?>
              <?php $state = $consentState($row); ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e((string) ($row['subject_name'] ?? '—')) ?></div>
                  <div class="small text-muted">
                    <?= e(__('privacy.subject.' . $row['subject_type'])) ?>
                    <?php if (!empty($row['subject_code'])): ?>
                      · <span class="font-monospace" dir="ltr"><?= e((string) $row['subject_code']) ?></span>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <div><?= e((string) $row['purpose']) ?></div>
                  <div class="small text-muted"><?= e((string) $row['scope']) ?></div>
                </td>
                <td class="small"><?= e(__('privacy.basis.' . $row['lawful_basis'])) ?></td>
                <td class="small">
                  <?= e(__('privacy.form.' . $row['form'])) ?>
                  <div class="text-muted"><code dir="ltr"><?= e((string) $row['reference']) ?></code></div>
                </td>
                <td class="small" dir="ltr"><?= e((string) $row['granted_on']) ?></td>
                <td>
                  <span class="badge text-bg-<?= e($stateTone[$state] ?? 'secondary') ?>"><?= e(__('privacy.state.' . $state)) ?></span>
                  <?php if ($state === 'withdrawn'): ?>
                    <div class="small text-muted" dir="ltr"><?= e((string) $row['withdrawn_on']) ?></div>
                  <?php elseif (!empty($row['expires_on'])): ?>
                    <div class="small text-muted" dir="ltr"><?= e((string) $row['expires_on']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ($state === 'active'): ?>
                    <details>
                      <summary class="small text-danger"><?= e(__('privacy.withdraw')) ?></summary>
                      <form method="post" action="/privacy/consents/<?= (int) $row['id'] ?>/withdraw" class="mt-2" style="min-width:16rem">
                        <?= CsrfMiddleware::field() ?>
                        <label class="form-label small" for="wd_<?= (int) $row['id'] ?>"><?= e(__('privacy.withdrawn_on')) ?></label>
                        <input type="date" class="form-control form-control-sm mb-2" id="wd_<?= (int) $row['id'] ?>" name="withdrawn_on" value="<?= e($today) ?>" max="<?= e($today) ?>" required>
                        <label class="form-label small" for="wr_<?= (int) $row['id'] ?>"><?= e(__('privacy.reason')) ?></label>
                        <textarea class="form-control form-control-sm mb-2" id="wr_<?= (int) $row['id'] ?>" name="reason" rows="2" minlength="5" maxlength="500" required></textarea>
                        <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('privacy.confirm_withdraw')) ?></button>
                      </form>
                    </details>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="card mb-4" id="requests">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="d-inline-flex align-items-center gap-2"><?= icon('inbox') ?><?= e(__('privacy.requests_title')) ?></span>
    <span class="badge text-bg-light border"><?= count($requests) ?></span>
  </div>
  <div class="card-body">
    <?php if ($requests === []): ?>
      <p class="small text-muted mb-0"><?= e(__('privacy.requests_empty')) ?></p>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($requests as $row): ?>
          <div class="col-12 col-xl-6">
            <div class="border rounded p-3 h-100">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <code dir="ltr"><?= e((string) $row['reference']) ?></code>
                <span class="badge text-bg-<?= e($noticeTone[(string) $row['status']] ?? 'secondary') ?>"><?= e(__('privacy.request_status.' . $row['status'])) ?></span>
              </div>
              <div class="fw-semibold"><?= e((string) ($row['subject_name'] ?? '—')) ?></div>
              <div class="small text-muted mb-2">
                <?= e(__('privacy.subject.' . $row['subject_type'])) ?>
                · <?= e(__('privacy.kind.' . $row['kind'])) ?>
                · <span dir="ltr"><?= e((string) $row['received_on']) ?></span>
              </div>
              <p class="small mb-2"><?= nl2br(e((string) $row['details'])) ?></p>
              <?php if (!empty($row['consent_purpose'])): ?>
                <p class="small text-muted mb-2"><?= e(__('privacy.consent_concerned')) ?>: <?= e((string) $row['consent_purpose']) ?></p>
              <?php endif; ?>
              <?php if (!empty($row['verification_note'])): ?>
                <p class="small mb-1"><strong><?= e(__('privacy.verification')) ?>:</strong> <?= e((string) $row['verification_note']) ?></p>
              <?php endif; ?>
              <?php if (!empty($row['decision_note'])): ?>
                <p class="small mb-1"><strong><?= e(__('privacy.decision')) ?>:</strong> <?= e((string) $row['decision_note']) ?>
                  <span class="text-muted">— <?= e((string) ($row['decider_name'] ?? '')) ?></span>
                </p>
              <?php endif; ?>

              <?php if ($row['status'] === 'received'): ?>
                <form method="post" action="/privacy/requests/<?= (int) $row['id'] ?>/verify" class="mt-2">
                  <?= CsrfMiddleware::field() ?>
                  <label class="form-label small" for="vn_<?= (int) $row['id'] ?>"><?= e(__('privacy.verification_note')) ?></label>
                  <textarea class="form-control form-control-sm mb-2" id="vn_<?= (int) $row['id'] ?>" name="note" rows="2" minlength="5" maxlength="500" required></textarea>
                  <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('privacy.mark_verified')) ?></button>
                </form>
              <?php elseif ($row['status'] === 'verified'): ?>
                <form method="post" action="/privacy/requests/<?= (int) $row['id'] ?>/decide" class="row g-2 mt-2 align-items-end">
                  <?= CsrfMiddleware::field() ?>
                  <div class="col-12 col-sm-4">
                    <label class="form-label small" for="ds_<?= (int) $row['id'] ?>"><?= e(__('privacy.decision')) ?></label>
                    <select class="form-select form-select-sm" id="ds_<?= (int) $row['id'] ?>" name="decision" required>
                      <option value="fulfilled"><?= e(__('privacy.request_status.fulfilled')) ?></option>
                      <option value="refused"><?= e(__('privacy.request_status.refused')) ?></option>
                    </select>
                  </div>
                  <div class="col-12 col-sm-8">
                    <label class="form-label small" for="dn_<?= (int) $row['id'] ?>"><?= e(__('privacy.decision_note')) ?></label>
                    <textarea class="form-control form-control-sm" id="dn_<?= (int) $row['id'] ?>" name="note" rows="1" minlength="5" maxlength="1000" required></textarea>
                  </div>
                  <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-primary"><?= e(__('privacy.record_decision')) ?></button>
                  </div>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="card" id="incidents">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="d-inline-flex align-items-center gap-2"><?= icon('alert-triangle') ?><?= e(__('privacy.incidents_title')) ?></span>
    <span class="badge text-bg-light border"><?= count($incidents) ?></span>
  </div>
  <div class="card-body">
    <p class="small text-muted"><?= e(__('privacy.incidents_note')) ?></p>

    <form method="post" action="/privacy/incidents" class="row g-3 border rounded p-3 mb-4">
      <?= CsrfMiddleware::field() ?>
      <div class="col-12 col-md-4">
        <label class="form-label" for="incidentDiscovered"><?= e(__('privacy.discovered_at')) ?></label>
        <input type="datetime-local" class="form-control" id="incidentDiscovered" name="discovered_at" value="<?= e(date('Y-m-d\TH:i')) ?>" max="<?= e(date('Y-m-d\TH:i')) ?>" required>
      </div>
      <div class="col-12 col-md-5">
        <label class="form-label" for="incidentCategories"><?= e(__('privacy.categories_affected')) ?></label>
        <input class="form-control" id="incidentCategories" name="categories_affected" maxlength="300" minlength="3" required>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label" for="incidentRecords"><?= e(__('privacy.estimated_records')) ?></label>
        <input type="number" class="form-control" id="incidentRecords" name="estimated_records" min="1" step="1">
      </div>
      <div class="col-12">
        <label class="form-label" for="incidentDescription"><?= e(__('privacy.description')) ?></label>
        <textarea class="form-control" id="incidentDescription" name="description" rows="2" minlength="10" maxlength="1000" required></textarea>
      </div>
      <div class="col-12">
        <button type="submit" class="btn btn-danger"><?= e(__('privacy.record_incident')) ?></button>
      </div>
    </form>

    <?php if ($incidents === []): ?>
      <p class="small text-muted mb-0"><?= e(__('privacy.incidents_empty')) ?></p>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($incidents as $row): ?>
          <div class="col-12 col-xl-6">
            <div class="border rounded p-3 h-100">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <code dir="ltr"><?= e((string) $row['reference']) ?></code>
                <span class="badge text-bg-<?= e($stateTone[(string) $row['status']] ?? 'secondary') ?>"><?= e(__('privacy.incident_status.' . $row['status'])) ?></span>
              </div>
              <p class="small mb-1" dir="ltr"><?= e((string) $row['discovered_at']) ?></p>
              <p class="small mb-2"><?= nl2br(e((string) $row['description'])) ?></p>
              <p class="small text-muted mb-2">
                <?= e(__('privacy.categories_affected')) ?>: <?= e((string) $row['categories_affected']) ?>
                <?php if (!empty($row['estimated_records'])): ?>
                  · <?= e(__('privacy.estimated_records')) ?>: <?= (int) $row['estimated_records'] ?>
                <?php endif; ?>
              </p>
              <?php if (!empty($row['containment'])): ?>
                <p class="small mb-2"><strong><?= e(__('privacy.containment')) ?>:</strong> <?= e((string) $row['containment']) ?></p>
              <?php endif; ?>
              <p class="small text-muted mb-2">
                <?= e(__('privacy.notified_center')) ?>:
                <span dir="ltr"><?= e((string) ($row['notified_center_at'] ?? __('privacy.not_yet'))) ?></span>
                · <?= e(__('privacy.notified_subjects')) ?>:
                <span dir="ltr"><?= e((string) ($row['notified_subjects_at'] ?? __('privacy.not_yet'))) ?></span>
              </p>

              <div class="d-flex flex-wrap gap-2">
                <?php if ($row['status'] === 'open'): ?>
                  <details class="w-100">
                    <summary class="small"><?= e(__('privacy.contain')) ?></summary>
                    <form method="post" action="/privacy/incidents/<?= (int) $row['id'] ?>/contain" class="mt-2">
                      <?= CsrfMiddleware::field() ?>
                      <textarea class="form-control form-control-sm mb-2" name="containment" rows="2" minlength="10" maxlength="1000" required placeholder="<?= e(__('privacy.containment_placeholder')) ?>"></textarea>
                      <button type="submit" class="btn btn-sm btn-outline-warning"><?= e(__('privacy.mark_contained')) ?></button>
                    </form>
                  </details>
                <?php endif; ?>
                <?php if ($row['status'] === 'contained'): ?>
                  <form method="post" action="/privacy/incidents/<?= (int) $row['id'] ?>/close">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-success"><?= e(__('privacy.close_incident')) ?></button>
                  </form>
                <?php endif; ?>
                <?php if (empty($row['notified_center_at'])): ?>
                  <form method="post" action="/privacy/incidents/<?= (int) $row['id'] ?>/notify">
                    <?= CsrfMiddleware::field() ?>
                    <input type="hidden" name="side" value="center">
                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('privacy.mark_center_notified')) ?></button>
                  </form>
                <?php endif; ?>
                <?php if (empty($row['notified_subjects_at'])): ?>
                  <form method="post" action="/privacy/incidents/<?= (int) $row['id'] ?>/notify">
                    <?= CsrfMiddleware::field() ?>
                    <input type="hidden" name="side" value="subjects">
                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('privacy.mark_subjects_notified')) ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
