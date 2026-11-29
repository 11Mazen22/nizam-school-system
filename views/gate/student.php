<?php
/**
 * One learner at the gate: who may collect them, any confidential restriction,
 * today's attendance, the release form, and the departure history.
 *
 * @var array<string,mixed> $student
 * @var list<array<string,mixed>> $authorizations
 * @var list<array<string,mixed>> $usable
 * @var list<array<string,mixed>> $guardians
 * @var array{is_restricted:int,note:?string,effective_from:?string,effective_to:?string}|null $restriction
 * @var array<string,mixed>|null $attendance
 * @var list<array<string,mixed>> $departures
 * @var bool $releasedToday
 * @var bool $canRelease
 * @var bool $canManageAuthorizations
 * @var string $today
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $student['full_name'];
$activeNav = 'gate';
$locale = currentLocale();
$restricted = $restriction !== null && (int) $restriction['is_restricted'] === 1;
$hasException = false;
foreach ($usable as $authorization) {
    if (($authorization['state'] ?? '') === 'usable') {
        $hasException = true;
    }
}

ob_start(); ?>
<a href="/gate" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('inbox') ?><span><?= e(__('gate.back_to_board')) ?></span>
</a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($restricted): ?>
  <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
    <?= icon('alert-triangle', 'flex-shrink-0') ?>
    <div>
      <strong><?= e(__('gate.restricted_title')) ?></strong>
      <div class="small"><?= e(__('gate.restricted_body')) ?></div>
      <?php if ($canManageAuthorizations && !empty($restriction['note'])): ?>
        <div class="small mt-2 border-top pt-2"><strong><?= e(__('gate.restriction_note')) ?>:</strong>
          <?= e((string) $restriction['note']) ?></div>
      <?php endif; ?>
      <?php if ($canManageAuthorizations && (!empty($restriction['effective_from']) || !empty($restriction['effective_to']))): ?>
        <div class="small text-muted" dir="ltr">
          <?= e((string) ($restriction['effective_from'] ?? '—')) ?> → <?= e((string) ($restriction['effective_to'] ?? '—')) ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-12 col-lg-7">
    <div class="card card-body mb-4">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <h2 class="h5 mb-1"><?= e((string) $student['full_name']) ?></h2>
          <div class="small text-muted" dir="ltr"><?= e((string) $student['student_code']) ?></div>
          <div class="small text-muted">
            <?= e((string) ($locale === 'ar' ? ($student['grade_name_ar'] ?? '') : ($student['grade_name_en'] ?? ''))) ?>
            <?= e((string) ($student['class_name'] ?? '')) ?>
          </div>
        </div>
        <div class="text-end">
          <span class="badge text-bg-<?= $restricted ? 'danger' : 'success' ?>">
            <?= e($restricted ? __('gate.restricted') : __('gate.clear')) ?>
          </span>
          <div class="small text-muted mt-1">
            <?= e(__('gate.attendance_today')) ?>:
            <strong><?= e($attendance === null ? __('gate.attendance_none') : __('gate.attendance.' . $attendance['status'])) ?></strong>
          </div>
        </div>
      </div>
    </div>

    <div class="card card-body mb-4" id="pickup">
      <h2 class="h6 mb-3"><?= e(__('gate.authorizations')) ?></h2>
      <?php if ($authorizations === []): ?>
        <p class="text-muted small"><?= e(__('gate.no_authorizations')) ?></p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th scope="col"><?= e(__('gate.person')) ?></th>
                <th scope="col"><?= e(__('gate.relationship')) ?></th>
                <th scope="col"><?= e(__('gate.window')) ?></th>
                <th scope="col"><?= e(__('common.status')) ?></th>
                <th scope="col" class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($authorizations as $authorization): ?>
                <?php
                $active = (int) $authorization['is_active'] === 1;
                $state = 'usable';
                if (!$active) {
                    $state = 'revoked';
                } elseif ((string) $authorization['effective_from'] > $today) {
                    $state = 'not_yet';
                } elseif (!empty($authorization['effective_to']) && (string) $authorization['effective_to'] < $today) {
                    $state = 'expired';
                }
                $tone = ['usable' => 'success', 'not_yet' => 'info', 'expired' => 'warning', 'revoked' => 'secondary'][$state];
                ?>
                <tr>
                  <td>
                    <strong><?= e((string) $authorization['person_name']) ?></strong>
                    <?php if (!empty($authorization['id_document'])): ?>
                      <div class="small text-muted" dir="ltr"><?= e((string) $authorization['id_document']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= e((string) $authorization['relationship']) ?></td>
                  <td class="small" dir="ltr">
                    <?= e((string) $authorization['effective_from']) ?> →
                    <?= e((string) ($authorization['effective_to'] ?? '∞')) ?>
                  </td>
                  <td>
                    <span class="badge text-bg-<?= e($tone) ?>"><?= e(__('gate.state.' . $state)) ?></span>
                    <?php if (!$active && !empty($authorization['revoke_reason'])): ?>
                      <div class="small text-muted"><?= e((string) $authorization['revoke_reason']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="text-end">
                    <?php if ($active && $canManageAuthorizations): ?>
                      <form method="post" action="/gate/students/<?= (int) $student['id'] ?>/authorizations/<?= (int) $authorization['id'] ?>/revoke"
                            class="d-flex gap-1 justify-content-end">
                        <?= CsrfMiddleware::field() ?>
                        <input class="form-control form-control-sm" name="reason" maxlength="500"
                               placeholder="<?= e(__('gate.revoke_reason')) ?>" required style="max-width: 160px">
                        <button class="btn btn-sm btn-outline-danger" type="submit"><?= e(__('gate.revoke')) ?></button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <?php if ($canManageAuthorizations): ?>
        <hr>
        <h3 class="h6 mb-3"><?= e(__('gate.add_authorization')) ?></h3>
        <form method="post" action="/gate/students/<?= (int) $student['id'] ?>/authorizations" class="row g-2">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12 col-md-6">
            <label class="form-label" for="person_name"><?= e(__('gate.person')) ?> <span class="text-danger">*</span></label>
            <input class="form-control" id="person_name" name="person_name" maxlength="150" required>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="relationship"><?= e(__('gate.relationship')) ?> <span class="text-danger">*</span></label>
            <input class="form-control" id="relationship" name="relationship" maxlength="60" required
                   placeholder="<?= e(__('gate.relationship_placeholder')) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="id_document"><?= e(__('gate.id_document')) ?></label>
            <input class="form-control" id="id_document" name="id_document" maxlength="60" dir="ltr">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="phone"><?= e(__('gate.phone')) ?></label>
            <input class="form-control" id="phone" name="phone" maxlength="40" dir="ltr">
          </div>
          <div class="col-6 col-md-4">
            <label class="form-label" for="effective_from"><?= e(__('gate.from')) ?> <span class="text-danger">*</span></label>
            <input class="form-control" id="effective_from" name="effective_from" type="date" value="<?= e($today) ?>" required>
          </div>
          <div class="col-6 col-md-4">
            <label class="form-label" for="effective_to"><?= e(__('gate.to')) ?></label>
            <input class="form-control" id="effective_to" name="effective_to" type="date">
          </div>
          <div class="col-12 col-md-4 d-grid align-self-end">
            <button class="btn btn-primary" type="submit"><?= icon('plus') ?><?= e(__('gate.add')) ?></button>
          </div>
        </form>
      <?php endif; ?>
    </div>

    <div class="card card-body" id="history">
      <h2 class="h6 mb-3"><?= e(__('gate.departure_history')) ?></h2>
      <?php if ($departures === []): ?>
        <p class="text-muted small mb-0"><?= e(__('gate.no_history')) ?></p>
      <?php else: ?>
        <ul class="list-unstyled mb-0">
          <?php foreach ($departures as $departure): ?>
            <li class="border-start border-3 ps-3 mb-3">
              <div class="fw-semibold">
                <?= e((string) $departure['released_to_name']) ?>
                <span class="badge text-bg-<?= $departure['basis'] === 'exceptional' ? 'warning' : 'secondary' ?>">
                  <?= e(__('gate.basis.' . $departure['basis'])) ?>
                </span>
              </div>
              <div class="small text-muted" dir="ltr"><?= e((string) $departure['departed_at']) ?>
                · <?= e((string) ($departure['staff_name'] ?? '—')) ?></div>
              <?php if (!empty($departure['reason'])): ?>
                <div class="small"><?= e((string) $departure['reason']) ?></div>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <?php if ($canRelease): ?>
      <form method="post" action="/gate/students/<?= (int) $student['id'] ?>/release" class="card card-body mb-4">
        <?= CsrfMiddleware::field() ?>
        <h2 class="h6 mb-3"><?= e(__('gate.release_title')) ?></h2>

        <?php if ($releasedToday): ?>
          <div class="alert alert-warning small mb-3"><?= e(__('gate.already_released_note')) ?></div>
        <?php endif; ?>

        <label class="form-label" for="basis"><?= e(__('gate.basis_label')) ?></label>
        <select class="form-select mb-2" id="basis" name="basis">
          <option value="authorization"><?= e(__('gate.basis.authorization')) ?></option>
          <option value="guardian"><?= e(__('gate.basis.guardian')) ?></option>
          <?php if ($canManageAuthorizations): ?>
            <option value="exceptional"><?= e(__('gate.basis.exceptional')) ?></option>
          <?php endif; ?>
        </select>

        <div class="border rounded p-2 mb-2">
          <div class="small fw-semibold mb-1"><?= e(__('gate.by_authorization')) ?></div>
          <select class="form-select form-select-sm" name="authorization_id" aria-label="<?= e(__('gate.by_authorization')) ?>">
            <option value=""><?= e(__('gate.choose_authorization')) ?></option>
            <?php foreach ($usable as $authorization): ?>
              <option value="<?= (int) $authorization['id'] ?>" <?= ($authorization['state'] ?? '') !== 'usable' ? 'disabled' : '' ?>>
                <?= e((string) $authorization['person_name']) ?> — <?= e(__('gate.state.' . ($authorization['state'] ?? 'usable'))) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="border rounded p-2 mb-2">
          <div class="small fw-semibold mb-1"><?= e(__('gate.by_guardian')) ?></div>
          <select class="form-select form-select-sm" name="guardian_id" aria-label="<?= e(__('gate.by_guardian')) ?>">
            <option value=""><?= e(__('gate.choose_guardian')) ?></option>
            <?php foreach ($guardians as $guardian): ?>
              <option value="<?= (int) $guardian['id'] ?>" <?= (int) $guardian['can_pickup'] === 1 ? '' : 'disabled' ?>>
                <?= e((string) $guardian['full_name']) ?> — <?= e((string) $guardian['relationship']) ?>
                <?= (int) $guardian['can_pickup'] === 1 ? '' : ' (' . __('gate.not_permitted') . ')' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <?php if ($canManageAuthorizations): ?>
          <fieldset class="border rounded p-2 mb-2">
            <legend class="fs-6 fw-semibold px-1"><?= e(__('gate.exceptional')) ?></legend>
            <p class="small text-muted mb-2"><?= e(__('gate.exceptional_hint')) ?></p>
            <input class="form-control form-control-sm mb-1" name="released_to_name" maxlength="150"
                   aria-label="<?= e(__('gate.released_to')) ?>" placeholder="<?= e(__('gate.released_to')) ?>">
            <input class="form-control form-control-sm mb-1" name="relationship" maxlength="60"
                   aria-label="<?= e(__('gate.relationship')) ?>" placeholder="<?= e(__('gate.relationship')) ?>">
            <input class="form-control form-control-sm mb-1" name="id_document" maxlength="60" dir="ltr"
                   aria-label="<?= e(__('gate.id_document')) ?>" placeholder="<?= e(__('gate.id_document')) ?>">
            <textarea class="form-control form-control-sm" name="reason" rows="2" maxlength="500"
                      aria-label="<?= e(__('gate.override_reason')) ?>" placeholder="<?= e(__('gate.override_reason')) ?>"></textarea>
          </fieldset>
        <?php endif; ?>

        <label class="form-label" for="notes"><?= e(__('gate.notes')) ?></label>
        <textarea class="form-control mb-3" id="notes" name="notes" rows="2" maxlength="500"></textarea>

        <button type="submit" class="btn btn-primary"><?= icon('check-circle') ?><?= e(__('gate.release')) ?></button>
        <p class="form-text mb-0"><?= e(__('gate.release_hint')) ?></p>
      </form>
    <?php endif; ?>

    <?php if ($canManageAuthorizations): ?>
      <form method="post" action="/gate/students/<?= (int) $student['id'] ?>/restriction" class="card card-body" id="restriction">
        <?= CsrfMiddleware::field() ?>
        <h2 class="h6 mb-2"><?= e(__('gate.restriction_title')) ?></h2>
        <p class="small text-muted"><?= e(__('gate.restriction_hint')) ?></p>

        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" id="is_restricted" name="is_restricted" value="1"
                 <?= $restricted ? 'checked' : '' ?>>
          <label class="form-check-label" for="is_restricted"><?= e(__('gate.restriction_flag')) ?></label>
        </div>

        <label class="form-label" for="confidential_note"><?= e(__('gate.restriction_note')) ?></label>
        <textarea class="form-control mb-2" id="confidential_note" name="confidential_note" rows="3" maxlength="1000"><?= e((string) ($restriction['note'] ?? '')) ?></textarea>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label" for="r_from"><?= e(__('gate.from')) ?></label>
            <input class="form-control" id="r_from" name="effective_from" type="date"
                   value="<?= e((string) ($restriction['effective_from'] ?? '')) ?>">
          </div>
          <div class="col-6">
            <label class="form-label" for="r_to"><?= e(__('gate.to')) ?></label>
            <input class="form-control" id="r_to" name="effective_to" type="date"
                   value="<?= e((string) ($restriction['effective_to'] ?? '')) ?>">
          </div>
        </div>

        <button type="submit" class="btn btn-outline-danger"><?= e(__('gate.save_restriction')) ?></button>
        <p class="form-text mb-0"><?= e(__('gate.restriction_confidential')) ?></p>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
