<?php
/**
 * One trip: the plan, its state, and the participant consent list.
 *
 * @var array<string,mixed> $trip
 * @var list<array<string,mixed>> $participants
 * @var array<int,list<array<string,mixed>>> $guardians
 * @var bool $canManage @var bool $canApprove
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $trip['title'];
$activeNav = 'trips';
$pageSubtitle = (string) $trip['reference'];
require dirname(__DIR__) . '/layout/start.php';
$tone = ['planned' => 'warning', 'approved' => 'info', 'completed' => 'success', 'cancelled' => 'secondary'];
$participantTone = ['invited' => 'warning', 'consented' => 'success', 'declined' => 'danger', 'withdrawn' => 'secondary'];
$open = in_array((string) $trip['status'], ['planned', 'approved'], true);
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <section class="card">
      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span class="d-inline-flex align-items-center gap-2"><?= icon('map-pin') ?><?= e((string) $trip['title']) ?></span>
        <span class="badge text-bg-<?= e($tone[$trip['status']] ?? 'secondary') ?>"><?= e(__('trips.status.' . $trip['status'])) ?></span>
      </div>
      <div class="card-body">
        <dl class="row small mb-0">
          <dt class="col-12 col-sm-4"><?= e(__('trips.reference')) ?></dt>
          <dd class="col-12 col-sm-8 mb-2" dir="ltr"><?= e((string) $trip['reference']) ?></dd>
          <dt class="col-12 col-sm-4"><?= e(__('trips.destination')) ?></dt>
          <dd class="col-12 col-sm-8 mb-2"><?= e((string) $trip['destination']) ?></dd>
          <dt class="col-12 col-sm-4"><?= e(__('trips.starts_at')) ?></dt>
          <dd class="col-12 col-sm-8 mb-2" dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $trip['starts_at']))) ?></dd>
          <dt class="col-12 col-sm-4"><?= e(__('trips.ends_at')) ?></dt>
          <dd class="col-12 col-sm-8 mb-2" dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $trip['ends_at']))) ?></dd>
          <dt class="col-12 col-sm-4"><?= e(__('trips.lead')) ?></dt>
          <dd class="col-12 col-sm-8 mb-2"><?= e((string) ($trip['lead_name'] ?? '—')) ?></dd>
          <?php if ($trip['cost_per_student'] !== null): ?>
            <dt class="col-12 col-sm-4"><?= e(__('trips.cost')) ?></dt>
            <dd class="col-12 col-sm-8 mb-2" dir="ltr"><?= e(number_format((float) $trip['cost_per_student'], 2)) ?></dd>
          <?php endif; ?>
          <?php if (!empty($trip['purpose'])): ?>
            <dt class="col-12 col-sm-4"><?= e(__('trips.purpose')) ?></dt>
            <dd class="col-12 col-sm-8 mb-2"><?= nl2br(e((string) $trip['purpose'])) ?></dd>
          <?php endif; ?>
          <?php if (!empty($trip['approved_at'])): ?>
            <dt class="col-12 col-sm-4"><?= e(__('trips.approved_by')) ?></dt>
            <dd class="col-12 col-sm-8 mb-2"><?= e((string) ($trip['approver_name'] ?? '—')) ?> · <span dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $trip['approved_at']))) ?></span></dd>
          <?php endif; ?>
          <?php if (!empty($trip['completed_at'])): ?>
            <dt class="col-12 col-sm-4"><?= e(__('trips.completed_by')) ?></dt>
            <dd class="col-12 col-sm-8 mb-2"><?= e((string) ($trip['completer_name'] ?? '—')) ?> · <span dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $trip['completed_at']))) ?></span></dd>
          <?php endif; ?>
          <?php if (!empty($trip['cancellation_reason'])): ?>
            <dt class="col-12 col-sm-4"><?= e(__('trips.cancellation_reason')) ?></dt>
            <dd class="col-12 col-sm-8 mb-0"><?= e((string) $trip['cancellation_reason']) ?></dd>
          <?php endif; ?>
        </dl>
      </div>
    </section>

    <section class="card mt-3" id="participants">
      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span class="d-inline-flex align-items-center gap-2"><?= icon('users') ?><?= e(__('trips.participants')) ?></span>
        <span class="small text-muted">
          <?= (int) $trip['consented_count'] ?> <?= e(__('trips.consented')) ?>
          · <?= (int) $trip['pending_count'] ?> <?= e(__('trips.pending')) ?>
        </span>
      </div>
      <div class="card-body">
        <?php if ($participants === []): ?>
          <p class="small text-muted mb-0"><?= e(__('trips.no_participants')) ?></p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <th><?= e(__('trips.student')) ?></th>
                  <th><?= e(__('trips.guardian')) ?></th>
                  <th><?= e(__('common.status')) ?></th>
                  <th><?= e(__('trips.decided_at')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($participants as $row): ?>
                  <tr>
                    <td>
                      <div><?= e((string) $row['student_name']) ?></div>
                      <div class="small text-muted" dir="ltr"><?= e((string) $row['student_code']) ?></div>
                    </td>
                    <td>
                      <?php if (!empty($row['guardian_name'])): ?>
                        <div><?= e((string) $row['guardian_name']) ?></div>
                        <div class="small text-muted" dir="ltr"><?= e((string) ($row['guardian_phone'] ?? '')) ?></div>
                      <?php else: ?>
                        <span class="text-muted">—</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="badge text-bg-<?= e($participantTone[$row['status']] ?? 'secondary') ?>"><?= e(__('trips.participant_status.' . $row['status'])) ?></span>
                      <?php if (!empty($row['withdrawal_reason'])): ?>
                        <div class="small text-muted mt-1"><?= e((string) $row['withdrawal_reason']) ?></div>
                      <?php endif; ?>
                      <?php if (!empty($row['decision_note'])): ?>
                        <div class="small text-muted mt-1"><?= e((string) $row['decision_note']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td dir="ltr" class="small">
                      <?= !empty($row['decided_at']) ? e(date('Y-m-d H:i', strtotime((string) $row['decided_at']))) : '—' ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <?php if ($canManage && $open): ?>
      <section class="card mt-3" id="actions">
        <div class="card-header"><?= e(__('trips.record_consent')) ?></div>
        <div class="card-body">
          <?php
          $pending = array_values(array_filter($participants, static fn (array $row): bool => $row['status'] === 'invited'));
          ?>
          <?php if ($pending === []): ?>
            <p class="small text-muted mb-0"><?= e(__('trips.no_pending')) ?></p>
          <?php else: ?>
            <?php foreach ($pending as $row): ?>
              <?php
              $studentId = (int) $row['student_id'];
              $linked = $guardians[$studentId] ?? [];
              ?>
              <div class="border rounded p-3 mb-3">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                  <strong><?= e((string) $row['student_name']) ?></strong>
                  <span class="small text-muted" dir="ltr"><?= e((string) $row['student_code']) ?></span>
                </div>
                <?php if ($linked === []): ?>
                  <p class="small text-danger mb-2"><?= e(__('trips.no_guardian_linked')) ?></p>
                <?php else: ?>
                  <form method="post" action="/trips/<?= (int) $trip['id'] ?>/participants/<?= (int) $row['id'] ?>/decide" class="row g-2 align-items-end">
                    <?= CsrfMiddleware::field() ?>
                    <div class="col-12 col-md-4">
                      <label class="form-label small" for="guardian-<?= (int) $row['id'] ?>"><?= e(__('trips.guardian')) ?></label>
                      <select class="form-select" id="guardian-<?= (int) $row['id'] ?>" name="guardian_id" required>
                        <?php foreach ($linked as $guardian): ?>
                          <option value="<?= (int) $guardian['id'] ?>">
                            <?= e((string) $guardian['full_name']) ?><?= !empty($guardian['phone']) ? ' · ' . e((string) $guardian['phone']) : '' ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-6 col-md-2">
                      <label class="form-label small" for="decision-<?= (int) $row['id'] ?>"><?= e(__('trips.decision')) ?></label>
                      <select class="form-select" id="decision-<?= (int) $row['id'] ?>" name="decision" required>
                        <option value="consented"><?= e(__('trips.decision.consented')) ?></option>
                        <option value="declined"><?= e(__('trips.decision.declined')) ?></option>
                      </select>
                    </div>
                    <div class="col-12 col-md-4">
                      <label class="form-label small" for="note-<?= (int) $row['id'] ?>"><?= e(__('trips.decision_note')) ?></label>
                      <input class="form-control" id="note-<?= (int) $row['id'] ?>" name="note" maxlength="500">
                    </div>
                    <div class="col-12 col-md-2">
                      <button type="submit" class="btn btn-primary w-100"><?= e(__('trips.save_decision')) ?></button>
                    </div>
                  </form>
                <?php endif; ?>
                <form method="post" action="/trips/<?= (int) $trip['id'] ?>/participants/<?= (int) $row['id'] ?>/withdraw" class="row g-2 align-items-end mt-2">
                  <?= CsrfMiddleware::field() ?>
                  <div class="col-12 col-md-8">
                    <label class="form-label small" for="withdraw-<?= (int) $row['id'] ?>"><?= e(__('trips.withdraw_reason')) ?></label>
                    <input class="form-control" id="withdraw-<?= (int) $row['id'] ?>" name="reason" maxlength="500" required>
                  </div>
                  <div class="col-12 col-md-4">
                    <button type="submit" class="btn btn-outline-danger w-100"><?= e(__('trips.withdraw')) ?></button>
                  </div>
                </form>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>

    <a class="btn btn-ghost w-100 mt-3" href="/trips"><?= e(__('trips.back_to_list')) ?></a>
  </div>

  <div class="col-12 col-xl-4">
    <?php if ($canManage && $open): ?>
      <section class="card">
        <div class="card-header"><?= e(__('trips.invite_participant')) ?></div>
        <div class="card-body">
          <form method="post" action="/trips/<?= (int) $trip['id'] ?>/participants">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label small" for="student_code"><?= e(__('trips.student_code')) ?> <span class="text-danger">*</span></label>
            <input class="form-control mb-2" id="student_code" name="student_code" dir="ltr" maxlength="30" required>
            <label class="form-label small" for="medical_note"><?= e(__('trips.medical_note')) ?></label>
            <textarea class="form-control mb-2" id="medical_note" name="medical_note" rows="3" maxlength="1000"></textarea>
            <button type="submit" class="btn btn-primary w-100"><?= e(__('trips.invite')) ?></button>
          </form>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($canApprove): ?>
      <section class="card mt-3" id="approval">
        <div class="card-header"><?= e(__('trips.approval')) ?></div>
        <div class="card-body">
          <?php if ($trip['status'] === 'planned'): ?>
            <form method="post" action="/trips/<?= (int) $trip['id'] ?>/approve">
              <?= CsrfMiddleware::field() ?>
              <p class="small text-muted"><?= e(__('trips.approve_help')) ?></p>
              <button type="submit" class="btn btn-primary w-100"><?= e(__('trips.approve')) ?></button>
            </form>
          <?php elseif ($trip['status'] === 'approved'): ?>
            <form method="post" action="/trips/<?= (int) $trip['id'] ?>/complete">
              <?= CsrfMiddleware::field() ?>
              <p class="small text-muted"><?= e(__('trips.complete_help')) ?></p>
              <button type="submit" class="btn btn-success w-100" <?= (int) $trip['pending_count'] > 0 || (int) $trip['consented_count'] < 1 ? 'disabled' : '' ?>><?= e(__('trips.complete')) ?></button>
              <?php if ((int) $trip['pending_count'] > 0): ?>
                <p class="small text-warning mb-0 mt-2"><?= e(__('trips.consent_outstanding_hint')) ?></p>
              <?php elseif ((int) $trip['consented_count'] < 1): ?>
                <p class="small text-warning mb-0 mt-2"><?= e(__('trips.no_consent_hint')) ?></p>
              <?php endif; ?>
            </form>
          <?php else: ?>
            <p class="small text-muted mb-0"><?= e(__('trips.closed_hint')) ?></p>
          <?php endif; ?>

          <?php if ($open): ?>
            <hr>
            <form method="post" action="/trips/<?= (int) $trip['id'] ?>/cancel">
              <?= CsrfMiddleware::field() ?>
              <label class="form-label small" for="cancel_reason"><?= e(__('trips.cancel_reason')) ?></label>
              <input class="form-control mb-2" id="cancel_reason" name="reason" maxlength="500" required>
              <button type="submit" class="btn btn-outline-danger w-100"><?= e(__('trips.cancel')) ?></button>
            </form>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
