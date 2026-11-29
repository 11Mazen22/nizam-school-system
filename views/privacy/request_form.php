<?php
/**
 * Log a data-subject request (REQ-18.6).
 *
 * @var list<array<string,mixed>> $students
 * @var list<array<string,mixed>> $guardians
 * @var list<array<string,mixed>> $staff
 * @var list<array<string,mixed>> $consents
 * @var list<string> $kinds
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('privacy.request_form_title');
$pageSubtitle = __('privacy.request_form_subtitle');
$activeNav = 'privacy';
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <a href="/privacy" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
    <?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('privacy.back')) ?></span>
  </a>
</div>

<form method="post" action="/privacy/requests" class="row g-3">
  <?= CsrfMiddleware::field() ?>

  <div class="col-12 col-xl-8">
    <section class="card h-100">
      <div class="card-header d-inline-flex align-items-center gap-2"><?= icon('inbox') ?><?= e(__('privacy.request_details')) ?></div>
      <div class="card-body row g-3">
        <div class="col-12">
          <label class="form-label" for="requestSubject"><?= e(__('privacy.subject')) ?></label>
          <select class="form-select" id="requestSubject" name="subject" required>
            <option value=""><?= e(__('privacy.choose_subject')) ?></option>
            <?php if ($students !== []): ?>
              <optgroup label="<?= e(__('privacy.subject.student')) ?>">
                <?php foreach ($students as $student): ?>
                  <option value="student:<?= (int) $student['id'] ?>"><?= e((string) $student['full_name'] . ' — ' . (string) $student['student_code']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
            <?php if ($guardians !== []): ?>
              <optgroup label="<?= e(__('privacy.subject.guardian')) ?>">
                <?php foreach ($guardians as $guardian): ?>
                  <option value="guardian:<?= (int) $guardian['id'] ?>"><?= e((string) $guardian['full_name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
            <?php if ($staff !== []): ?>
              <optgroup label="<?= e(__('privacy.subject.staff')) ?>">
                <?php foreach ($staff as $member): ?>
                  <option value="staff:<?= (int) $member['id'] ?>"><?= e((string) $member['full_name'] . ' — ' . (string) $member['username']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
          </select>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="requestKind"><?= e(__('privacy.kind')) ?></label>
          <select class="form-select" id="requestKind" name="kind" required>
            <?php foreach ($kinds as $kind): ?>
              <option value="<?= e($kind) ?>"><?= e(__('privacy.kind.' . $kind)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="requestReceived"><?= e(__('privacy.received_on')) ?></label>
          <input type="date" class="form-control" id="requestReceived" name="received_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
        </div>

        <div class="col-12">
          <label class="form-label" for="requestConsent"><?= e(__('privacy.consent_concerned')) ?></label>
          <select class="form-select" id="requestConsent" name="consent_id">
            <option value="0"><?= e(__('privacy.consent_none')) ?></option>
            <?php foreach ($consents as $consent): ?>
              <option value="<?= (int) $consent['id'] ?>">
                <?= e((string) ($consent['subject_name'] ?? '—') . ' — ' . (string) $consent['purpose'] . ' — ' . (string) $consent['granted_on']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('privacy.consent_concerned_hint')) ?></div>
        </div>

        <div class="col-12">
          <label class="form-label" for="requestDetails"><?= e(__('privacy.request_details')) ?></label>
          <textarea class="form-control" id="requestDetails" name="details" rows="3" minlength="10" maxlength="1000" required></textarea>
          <div class="form-text"><?= e(__('privacy.request_details_hint')) ?></div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-4">
    <section class="card mb-3">
      <div class="card-header"><?= e(__('privacy.request_rules_title')) ?></div>
      <div class="card-body">
        <ul class="small mb-0">
          <li><?= e(__('privacy.request_rule_1')) ?></li>
          <li><?= e(__('privacy.request_rule_2')) ?></li>
          <li><?= e(__('privacy.request_rule_3')) ?></li>
        </ul>
      </div>
    </section>
    <button type="submit" class="btn btn-primary w-100"><?= e(__('privacy.save_request')) ?></button>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
