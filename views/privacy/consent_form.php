<?php
/**
 * Record a consent (REQ-18.6).
 *
 * @var list<array<string,mixed>> $students
 * @var list<array<string,mixed>> $guardians
 * @var list<array<string,mixed>> $staff
 * @var list<string> $lawfulBases
 * @var list<string> $forms
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('privacy.consent_form_title');
$pageSubtitle = __('privacy.consent_form_subtitle');
$activeNav = 'privacy';
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <a href="/privacy" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
    <?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('privacy.back')) ?></span>
  </a>
</div>

<form method="post" action="/privacy/consents" class="row g-3">
  <?= CsrfMiddleware::field() ?>

  <div class="col-12 col-xl-7">
    <section class="card h-100">
      <div class="card-header d-inline-flex align-items-center gap-2"><?= icon('clipboard-check') ?><?= e(__('privacy.consent_details')) ?></div>
      <div class="card-body row g-3">
        <div class="col-12">
          <label class="form-label" for="consentSubject"><?= e(__('privacy.subject')) ?></label>
          <select class="form-select" id="consentSubject" name="subject" required>
            <option value=""><?= e(__('privacy.choose_subject')) ?></option>
            <?php if ($students !== []): ?>
              <optgroup label="<?= e(__('privacy.subject.student')) ?>">
                <?php foreach ($students as $student): ?>
                  <option value="student:<?= (int) $student['id'] ?>">
                    <?= e((string) $student['full_name'] . ' — ' . (string) $student['student_code']) ?>
                  </option>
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
          <label class="form-label" for="consentPurpose"><?= e(__('privacy.purpose')) ?></label>
          <input class="form-control" id="consentPurpose" name="purpose" list="purposeSuggestions" minlength="3" maxlength="120" required>
          <datalist id="purposeSuggestions">
            <option value="<?= e(__('privacy.purpose_example.enrolment')) ?>"></option>
            <option value="<?= e(__('privacy.purpose_example.attendance')) ?>"></option>
            <option value="<?= e(__('privacy.purpose_example.health')) ?>"></option>
            <option value="<?= e(__('privacy.purpose_example.transport')) ?>"></option>
            <option value="<?= e(__('privacy.purpose_example.media')) ?>"></option>
            <option value="<?= e(__('privacy.purpose_example.contact')) ?>"></option>
          </datalist>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="consentBasis"><?= e(__('privacy.basis')) ?></label>
          <select class="form-select" id="consentBasis" name="lawful_basis" required>
            <?php foreach ($lawfulBases as $basis): ?>
              <option value="<?= e($basis) ?>"><?= e(__('privacy.basis.' . $basis)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12">
          <label class="form-label" for="consentScope"><?= e(__('privacy.scope')) ?></label>
          <textarea class="form-control" id="consentScope" name="scope" rows="2" minlength="10" maxlength="500" required></textarea>
          <div class="form-text"><?= e(__('privacy.scope_hint')) ?></div>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="consentForm"><?= e(__('privacy.form')) ?></label>
          <select class="form-select" id="consentForm" name="form" required>
            <?php foreach ($forms as $form): ?>
              <option value="<?= e($form) ?>"><?= e(__('privacy.form.' . $form)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="consentReference"><?= e(__('privacy.reference')) ?></label>
          <input class="form-control" id="consentReference" name="reference" minlength="3" maxlength="120" required>
          <div class="form-text"><?= e(__('privacy.reference_hint')) ?></div>
        </div>

        <div class="col-12">
          <label class="form-label" for="consentGuardianReference"><?= e(__('privacy.guardian_reference')) ?></label>
          <input class="form-control" id="consentGuardianReference" name="guardian_reference" minlength="3" maxlength="120">
          <div class="form-text"><?= e(__('privacy.guardian_reference_hint')) ?></div>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="consentGranted"><?= e(__('privacy.granted_on')) ?></label>
          <input type="date" class="form-control" id="consentGranted" name="granted_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="consentExpires"><?= e(__('privacy.expires_on')) ?></label>
          <input type="date" class="form-control" id="consentExpires" name="expires_on" min="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
          <div class="form-text"><?= e(__('privacy.expires_hint')) ?></div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-5">
    <section class="card mb-3">
      <div class="card-header"><?= e(__('privacy.consent_rules_title')) ?></div>
      <div class="card-body">
        <ul class="small mb-0">
          <li><?= e(__('privacy.consent_rule_1')) ?></li>
          <li><?= e(__('privacy.consent_rule_2')) ?></li>
          <li><?= e(__('privacy.consent_rule_3')) ?></li>
        </ul>
      </div>
    </section>
    <button type="submit" class="btn btn-primary w-100"><?= e(__('privacy.save_consent')) ?></button>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
