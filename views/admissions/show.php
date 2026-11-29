<?php
/**
 * One application, worked rather than merely displayed.
 *
 * Three questions the office actually asks, in order: are the papers in, where
 * is this application going next, and what has already happened to it. The
 * checklist comes first because an offer cannot be made until it is complete --
 * the screen should show that before the button refuses it.
 *
 * @var array<string,mixed> $application
 * @var array<int,array<string,mixed>> $classes
 * @var list<array<string,mixed>> $documents
 * @var array{received:int,total:int,missing:list<string>} $completeness
 * @var list<array<string,mixed>> $history
 * @var bool $decidable
 * @var array<string,string> $stages
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('admissions.app_title', ['number' => $application['application_number']]);
$activeNav = 'admissions';

$statusBadges = [
    'inquiry'     => 'text-bg-secondary',
    'application' => 'text-bg-primary',
    'assessment'  => 'text-bg-info text-white',
    'review'      => 'text-bg-warning',
    'decision'    => 'text-bg-warning',
    'offer'       => 'text-bg-success',
    'enrolled'    => 'text-bg-success',
    'waitlisted'  => 'text-bg-dark',
    'rejected'    => 'text-bg-danger',
];
$complete = $completeness['received'] >= $completeness['total'];
$canManage = hasPermission('admissions.manage');

ob_start(); ?>
<a href="/admissions" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('common.back')) ?></span>
</a>
<?php if ($application['status'] !== 'enrolled' && hasPermission('admissions.convert')): ?>
  <button type="button" class="btn btn-success d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#enrollModal">
    <?= icon('user-check') ?>
    <span><?= e(__('admissions.convert_to_student')) ?></span>
  </button>
<?php elseif ($application['enrolled_student_id'] !== null): ?>
  <a href="/students/<?= (int) $application['enrolled_student_id'] ?>" class="btn btn-outline-success d-inline-flex align-items-center gap-2">
    <?= icon('eye') ?>
    <span><?= e(__('admissions.view_student_profile')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="fw-semibold"><?= e(__('admissions.applicant_details')) ?></span>
        <span class="badge ms-auto <?= $statusBadges[$application['status']] ?? 'text-bg-secondary' ?>">
          <?= e(__('admissions.status_' . $application['status'])) ?>
        </span>
      </div>
      <div class="card-body">
        <ul class="list-unstyled mb-0">
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('admissions.applicant_name')) ?></span>
            <strong><?= e($application['applicant_name']) ?></strong>
          </li>
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('grades.grade')) ?></span>
            <span><?= e(currentLocale() === 'ar' ? (string) $application['grade_name_ar'] : (string) $application['grade_name_en']) ?></span>
          </li>
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('students.gender')) ?> / <?= e(__('students.dob')) ?></span>
            <span>
              <?= $application['gender'] === 'm' ? e(__('students.gender_m')) : e(__('students.gender_f')) ?>
              &middot; <span dir="ltr"><?= e((string) $application['date_of_birth']) ?></span>
            </span>
          </li>
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('guardians.full_name')) ?></span>
            <span><?= e((string) $application['guardian_name']) ?>
              (<?= e(__('guardians.rel_' . ($application['guardian_relationship'] ?? 'father'))) ?>)</span>
          </li>
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('guardians.phone')) ?></span>
            <span dir="ltr" class="font-monospace"><?= e((string) $application['guardian_phone']) ?></span>
          </li>
          <li class="mb-0">
            <span class="text-muted small d-block"><?= e(__('guardians.email')) ?></span>
            <span dir="ltr"><?= e((string) ($application['guardian_email'] ?? '—')) ?></span>
          </li>
        </ul>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header fw-semibold"><?= e(__('admissions.evaluation_status')) ?></div>
      <div class="card-body">
        <div class="mb-3">
          <span class="text-muted small d-block"><?= e(__('admissions.assessment_score')) ?></span>
          <div class="fs-4 fw-bold text-primary">
            <?= $application['assessment_score'] !== null ? e((string) $application['assessment_score']) . '%' : '—' ?>
          </div>
          <?php if (!empty($application['assessment_notes'])): ?>
            <p class="small text-muted mb-0"><?= e((string) $application['assessment_notes']) ?></p>
          <?php endif; ?>
        </div>

        <?php if (!empty($application['decision_date'])): ?>
          <div class="mb-3">
            <span class="text-muted small d-block"><?= e(__('admissions.decision_notes')) ?></span>
            <div><?= e((string) ($application['decision_notes'] ?? '')) ?></div>
            <div class="small text-muted" dir="ltr"><?= e((string) $application['decision_date']) ?></div>
          </div>
        <?php endif; ?>

        <?php if ($canManage && $application['status'] !== 'enrolled'): ?>
          <hr>
          <div class="accordion" id="admissionActions">
            <?php if (in_array($application['status'], ['review', 'assessment', 'decision'], true)): ?>
              <div class="accordion-item">
                <h2 class="accordion-header">
                  <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAssess">
                    <?= e(__('admissions.record_assessment')) ?>
                  </button>
                </h2>
                <div id="collapseAssess" class="accordion-collapse collapse p-3">
                  <form method="post" action="/admissions/<?= (int) $application['id'] ?>/assessment">
                    <?= CsrfMiddleware::field() ?>
                    <div class="mb-2">
                      <label class="form-label small" for="assessment_score"><?= e(__('admissions.score_percentage')) ?></label>
                      <input type="number" step="0.5" min="0" max="100" class="form-control form-control-sm"
                             id="assessment_score" name="assessment_score"
                             value="<?= e((string) ($application['assessment_score'] ?? '')) ?>" required>
                    </div>
                    <div class="mb-2">
                      <label class="form-label small" for="assessment_notes"><?= e(__('admissions.notes')) ?></label>
                      <textarea class="form-control form-control-sm" id="assessment_notes" name="assessment_notes" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary"><?= e(__('common.save')) ?></button>
                  </form>
                </div>
              </div>
            <?php endif; ?>

            <div class="accordion-item">
              <h2 class="accordion-header">
                <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDecide">
                  <?= e(__('admissions.record_decision')) ?>
                </button>
              </h2>
              <div id="collapseDecide" class="accordion-collapse collapse p-3">
                <?php if (!$decidable): ?>
                  <p class="small text-muted mb-2"><?= e(__('admissions.decision_hint')) ?></p>
                <?php elseif (!$complete): ?>
                  <p class="small text-danger mb-2">
                    <?= e(__('admissions.offer_needs_documents', ['missing' => (string) count($completeness['missing'])])) ?>
                  </p>
                <?php endif; ?>
                <form method="post" action="/admissions/<?= (int) $application['id'] ?>/decide">
                  <?= CsrfMiddleware::field() ?>
                  <div class="mb-2">
                    <label class="form-label small" for="decision"><?= e(__('admissions.decision')) ?></label>
                    <select class="form-select form-select-sm" id="decision" name="decision">
                      <option value="offer" <?= $complete ? '' : 'disabled' ?>><?= e(__('admissions.decision_offer')) ?></option>
                      <option value="waitlist"><?= e(__('admissions.decision_waitlist')) ?></option>
                      <option value="reject"><?= e(__('admissions.decision_reject')) ?></option>
                    </select>
                  </div>
                  <div class="mb-2">
                    <label class="form-label small" for="decision_notes"><?= e(__('admissions.decision_notes')) ?></label>
                    <textarea class="form-control form-control-sm" id="decision_notes" name="decision_notes" rows="2"></textarea>
                  </div>
                  <button type="submit" class="btn btn-sm btn-primary" <?= $decidable ? '' : 'disabled' ?>><?= e(__('common.save')) ?></button>
                </form>
              </div>
            </div>

            <div class="accordion-item">
              <h2 class="accordion-header">
                <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapseStage">
                  <?= e(__('admissions.move_stage')) ?>
                </button>
              </h2>
              <div id="collapseStage" class="accordion-collapse collapse p-3">
                <form method="post" action="/admissions/<?= (int) $application['id'] ?>/stage">
                  <?= CsrfMiddleware::field() ?>
                  <div class="mb-2">
                    <label class="form-label small" for="stage"><?= e(__('admissions.status')) ?></label>
                    <select class="form-select form-select-sm" id="stage" name="status">
                      <?php foreach ($stages as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $key === $application['status'] ? 'selected' : '' ?>>
                          <?= e($label) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="mb-2">
                    <label class="form-label small" for="stage_note"><?= e(__('admissions.stage_note')) ?></label>
                    <textarea class="form-control form-control-sm" id="stage_note" name="note" rows="2" maxlength="500"></textarea>
                  </div>
                  <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('admissions.move_stage')) ?></button>
                </form>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<section class="card mb-4" id="documents" aria-labelledby="documents-title">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <span id="documents-title" class="fw-semibold"><?= e(__('admissions.documents_title')) ?></span>
    <span class="badge <?= $complete ? 'text-bg-success' : 'text-bg-warning' ?>">
      <?= e(__('admissions.documents_received', ['received' => (string) $completeness['received'], 'total' => (string) $completeness['total']])) ?>
    </span>
    <div class="ms-auto small text-muted"><?= e(__('admissions.documents_hint')) ?></div>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th><?= e(__('admissions.document')) ?></th>
            <th><?= e(__('admissions.status')) ?></th>
            <th><?= e(__('admissions.received_on')) ?></th>
            <th class="text-end"><?= e(__('common.action')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($documents as $doc): ?>
            <?php $received = (int) $doc['is_received'] === 1; ?>
            <tr>
              <td class="fw-semibold"><?= e(__('admissions.doc_' . (string) $doc['kind'])) ?></td>
              <td>
                <?php if ($received): ?>
                  <span class="badge text-bg-success"><?= e(__('admissions.doc_in')) ?></span>
                <?php else: ?>
                  <span class="badge text-bg-light border"><?= e(__('admissions.doc_out')) ?></span>
                <?php endif; ?>
              </td>
              <td dir="ltr"><?= $received && !empty($doc['received_on']) ? e((string) $doc['received_on']) : '—' ?></td>
              <td class="text-end">
                <div class="d-flex flex-wrap gap-2 justify-content-end">
                  <?php if ($received && !empty($doc['stored_name'])): ?>
                    <a class="btn btn-sm btn-outline-secondary"
                       href="/admissions/<?= (int) $application['id'] ?>/documents/<?= (int) $doc['id'] ?>">
                      <?= icon('file-text') ?><span><?= e(__('admissions.download')) ?></span>
                    </a>
                  <?php endif; ?>
                  <?php if ($canManage): ?>
                    <form method="post" action="/admissions/<?= (int) $application['id'] ?>/documents"
                          enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-center">
                      <?= CsrfMiddleware::field() ?>
                      <input type="hidden" name="kind" value="<?= e((string) $doc['kind']) ?>">
                      <input type="file" class="form-control form-control-sm n-file-compact" name="file"
                             aria-label="<?= e(__('admissions.doc_' . (string) $doc['kind'])) ?>">
                      <button type="submit" class="btn btn-sm <?= $received ? 'btn-outline-secondary' : 'btn-primary' ?>">
                        <?= e($received ? __('admissions.replace') : __('admissions.mark_received')) ?>
                      </button>
                    </form>
                    <?php if (!$received): ?>
                      <form method="post" action="/admissions/<?= (int) $application['id'] ?>/documents">
                        <?= CsrfMiddleware::field() ?>
                        <input type="hidden" name="kind" value="<?= e((string) $doc['kind']) ?>">
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('admissions.mark_paper')) ?></button>
                      </form>
                    <?php else: ?>
                      <form method="post" action="/admissions/<?= (int) $application['id'] ?>/documents/clear">
                        <?= CsrfMiddleware::field() ?>
                        <input type="hidden" name="kind" value="<?= e((string) $doc['kind']) ?>">
                        <button type="submit" class="btn btn-sm btn-link text-danger text-decoration-none"><?= e(__('admissions.mark_outstanding')) ?></button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<section class="card mb-4" aria-labelledby="history-title">
  <div class="card-header fw-semibold" id="history-title"><?= e(__('admissions.history_title')) ?></div>
  <?php if ($history === []): ?>
    <div class="card-body small text-muted"><?= e(__('admissions.history_empty')) ?></div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($history as $step): ?>
        <li class="list-group-item d-flex flex-wrap gap-2 align-items-center">
          <span class="badge <?= $statusBadges[(string) $step['to_status']] ?? 'text-bg-secondary' ?>">
            <?= e(__('admissions.status_' . (string) $step['to_status'])) ?>
          </span>
          <?php if ($step['from_status'] !== null): ?>
            <span class="small text-muted">
              <?= e(__('admissions.history_from', ['from' => __('admissions.status_' . (string) $step['from_status'])])) ?>
            </span>
          <?php endif; ?>
          <?php if (!empty($step['note'])): ?>
            <span class="small"><?= e((string) $step['note']) ?></span>
          <?php endif; ?>
          <span class="small text-muted ms-auto">
            <?= e((string) ($step['actor_name'] ?? __('admissions.system_actor'))) ?>
            <span dir="ltr"><?= e(substr((string) $step['created_at'], 0, 16)) ?></span>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php if ($application['status'] !== 'enrolled'): ?>
  <div class="modal fade" id="enrollModal" tabindex="-1" aria-labelledby="enrollModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <form method="post" action="/admissions/<?= (int) $application['id'] ?>/convert">
          <?= CsrfMiddleware::field() ?>
          <div class="modal-header">
            <h5 class="modal-title" id="enrollModalLabel"><?= e(__('admissions.convert_to_student')) ?></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button>
          </div>
          <div class="modal-body">
            <p><?= e(__('admissions.convert_confirm_msg', ['name' => (string) $application['applicant_name']])) ?></p>
            <div class="mb-3">
              <label class="form-label" for="class_id"><?= e(__('classes.class')) ?> (<?= e(__('common.optional')) ?>)</label>
              <select class="form-select" id="class_id" name="class_id">
                <option value=""><?= e(__('admissions.unassigned_class')) ?></option>
                <?php foreach ($classes as $c): ?>
                  <option value="<?= (int) $c['id'] ?>"><?= e((string) $c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button>
            <button type="submit" class="btn btn-success d-inline-flex align-items-center gap-2">
              <?= icon('check') ?>
              <span><?= e(__('admissions.confirm_enrollment')) ?></span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
