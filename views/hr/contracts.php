<?php
/**
 * REQ-9.4 / REQ-K.1 -- employment contracts and the teaching record behind them.
 *
 * @var list<array<string,mixed>> $contracts
 * @var list<array<string,mixed>> $teachers
 * @var list<string> $types
 * @var array<string,int> $summary
 * @var int $teacherFilter
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('hr.contracts_title');
$pageSubtitle = __('hr.contracts_subtitle');
$activeNav = 'hr';
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['draft' => 'secondary', 'active' => 'success', 'ended' => 'info', 'terminated' => 'danger'];
$today = date('Y-m-d');
$teacherName = static function (int $id) use ($teachers): string {
    foreach ($teachers as $teacher) {
        if ((int) $teacher['id'] === $id) {
            return (string) $teacher['full_name'];
        }
    }

    return '';
};
?>

<div class="row g-3 mb-4">
  <?php foreach (['total' => 'hr.contracts_total', 'active' => 'hr.contracts_active', 'draft' => 'hr.contracts_draft', 'ended' => 'hr.contracts_ended'] as $key => $label): ?>
    <div class="col-6 col-lg-3">
      <div class="card h-100">
        <div class="card-body">
          <div class="text-muted small"><?= e(__($label)) ?></div>
          <div class="h3 mb-0 font-monospace"><?= e((string) ($summary[$key] ?? 0)) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-4 mb-4">
  <div class="col-12 col-xl-8">
    <section class="card h-100" id="contracts">
      <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <span class="d-inline-flex align-items-center gap-2"><?= icon('briefcase') ?><?= e(__('hr.contracts_list')) ?></span>
        <form method="get" action="/hr/contracts" class="d-flex gap-2">
          <select class="form-select form-select-sm" name="teacher" aria-label="<?= e(__('hr.teacher')) ?>">
            <option value="0"><?= e(__('hr.all_teachers')) ?></option>
            <?php foreach ($teachers as $teacher): ?>
              <option value="<?= (int) $teacher['id'] ?>" <?= $teacherFilter === (int) $teacher['id'] ? 'selected' : '' ?>>
                <?= e((string) $teacher['full_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('common.filter')) ?></button>
        </form>
      </div>
      <div class="card-body p-0">
        <?php if ($contracts === []): ?>
          <p class="text-muted small p-3 mb-0"><?= e(__('hr.contracts_empty')) ?></p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th><?= e(__('hr.contract_number')) ?></th>
                  <th><?= e(__('hr.teacher')) ?></th>
                  <th><?= e(__('hr.contract_type')) ?></th>
                  <th><?= e(__('hr.contract_period')) ?></th>
                  <th><?= e(__('hr.status')) ?></th>
                  <th class="text-end"><?= e(__('common.actions')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($contracts as $contract): ?>
                  <?php $status = (string) $contract['status']; ?>
                  <tr>
                    <td class="font-monospace small"><?= e((string) $contract['contract_number']) ?></td>
                    <td>
                      <?= e((string) $contract['teacher_name']) ?>
                      <div class="small text-muted font-monospace"><?= e((string) $contract['teacher_code']) ?></div>
                    </td>
                    <td class="small"><?= e(__('hr.contract_type.' . $contract['contract_type'])) ?></td>
                    <td class="small font-monospace">
                      <?= e((string) $contract['start_date']) ?>
                      <?= e(__('hr.contract_to')) ?>
                      <?= e($contract['end_date'] === null ? __('hr.contract_open') : (string) $contract['end_date']) ?>
                    </td>
                    <td>
                      <span class="badge text-bg-<?= e($statusTone[$status] ?? 'secondary') ?>">
                        <?= e(__('hr.contract_status.' . $status)) ?>
                      </span>
                      <?php if ($contract['ended_on'] !== null): ?>
                        <div class="small text-muted font-monospace"><?= e((string) $contract['ended_on']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="text-end">
                      <?php if ($status === 'draft'): ?>
                        <form method="post" action="/hr/contracts/<?= (int) $contract['id'] ?>/activate" class="d-inline">
                          <?= CsrfMiddleware::field() ?>
                          <button type="submit" class="btn btn-sm btn-primary"><?= e(__('hr.activate')) ?></button>
                        </form>
                      <?php elseif ($status === 'active'): ?>
                        <form method="post" action="/hr/contracts/<?= (int) $contract['id'] ?>/close"
                              class="d-flex flex-wrap gap-2 justify-content-end">
                          <?= CsrfMiddleware::field() ?>
                          <input type="date" class="form-control form-control-sm" name="ended_on"
                                 value="<?= e($today) ?>" required aria-label="<?= e(__('hr.ended_on')) ?>">
                          <input type="text" class="form-control form-control-sm" name="reason" required maxlength="255"
                                 placeholder="<?= e(__('hr.end_reason')) ?>" aria-label="<?= e(__('hr.end_reason')) ?>">
                          <select class="form-select form-select-sm" name="mode" aria-label="<?= e(__('hr.close_mode')) ?>">
                            <option value="end"><?= e(__('hr.end')) ?></option>
                            <option value="terminate"><?= e(__('hr.terminate')) ?></option>
                          </select>
                          <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('hr.close')) ?></button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <tr>
                    <td colspan="6" class="bg-light">
                      <details>
                        <summary class="small text-muted">
                          <?= e(__('hr.contract_history')) ?>
                          (<?= count($contract['events'] ?? []) ?>)
                          · <?= e(__('hr.assignment_history')) ?>
                          (<?= count($contract['assignments'] ?? []) ?>)
                        </summary>
                        <div class="row g-3 mt-2">
                          <div class="col-12 col-lg-6">
                            <ul class="list-unstyled small mb-0">
                              <?php foreach ($contract['events'] ?? [] as $event): ?>
                                <li class="mb-1">
                                  <span class="badge text-bg-light"><?= e(__('hr.contract_event.' . $event['action'])) ?></span>
                                  <span class="font-monospace"><?= e((string) $event['happened_at']) ?></span>
                                  <span class="text-muted"><?= e((string) ($event['actor_name'] ?? __('hr.system_actor'))) ?></span>
                                  <?php if (!empty($event['note'])): ?>
                                    — <?= e((string) $event['note']) ?>
                                  <?php endif; ?>
                                </li>
                              <?php endforeach; ?>
                            </ul>
                          </div>
                          <div class="col-12 col-lg-6">
                            <?php if (($contract['assignments'] ?? []) === []): ?>
                              <p class="small text-muted mb-0"><?= e(__('hr.no_assignments')) ?></p>
                            <?php else: ?>
                              <ul class="list-unstyled small mb-0">
                                <?php foreach ($contract['assignments'] as $assignment): ?>
                                  <li class="mb-1">
                                    <span class="badge text-bg-<?= $assignment['status'] === 'active' ? 'success' : 'secondary' ?>">
                                      <?= e(__('hr.assignment_status.' . $assignment['status'])) ?>
                                    </span>
                                    <?= e((string) $assignment['year_label']) ?> ·
                                    <?= e((string) $assignment['class_name']) ?> ·
                                    <?= e((string) $assignment['subject_name']) ?>
                                    <span class="text-muted">(<?= (int) $assignment['weekly_periods'] ?>)</span>
                                  </li>
                                <?php endforeach; ?>
                              </ul>
                            <?php endif; ?>
                          </div>
                        </div>
                      </details>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-4">
    <section class="card h-100" id="new-contract">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('plus') ?><?= e(__('hr.new_contract')) ?></div>
      <div class="card-body">
        <form method="post" action="/hr/contracts">
          <?= CsrfMiddleware::field() ?>
          <div class="mb-2">
            <label class="form-label" for="c-teacher"><?= e(__('hr.teacher')) ?></label>
            <select class="form-select" id="c-teacher" name="teacher_id" required>
              <option value=""><?= e(__('hr.choose_teacher')) ?></option>
              <?php foreach ($teachers as $teacher): ?>
                <option value="<?= (int) $teacher['id'] ?>"><?= e((string) $teacher['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label" for="c-number"><?= e(__('hr.contract_number')) ?></label>
            <input type="text" class="form-control" id="c-number" name="contract_number" required maxlength="40">
          </div>
          <div class="mb-2">
            <label class="form-label" for="c-title"><?= e(__('hr.job_title')) ?></label>
            <input type="text" class="form-control" id="c-title" name="job_title" maxlength="120">
          </div>
          <div class="mb-2">
            <label class="form-label" for="c-type"><?= e(__('hr.contract_type')) ?></label>
            <select class="form-select" id="c-type" name="contract_type" required>
              <?php foreach ($types as $type): ?>
                <option value="<?= e($type) ?>"><?= e(__('hr.contract_type.' . $type)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label" for="c-start"><?= e(__('hr.start_date')) ?></label>
              <input type="date" class="form-control" id="c-start" name="start_date" value="<?= e($today) ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label" for="c-end"><?= e(__('hr.end_date')) ?></label>
              <input type="date" class="form-control" id="c-end" name="end_date">
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label" for="c-signed"><?= e(__('hr.signed_on')) ?></label>
            <input type="date" class="form-control" id="c-signed" name="signed_on">
          </div>
          <div class="mb-3">
            <label class="form-label" for="c-notes"><?= e(__('common.notes')) ?></label>
            <textarea class="form-control" id="c-notes" name="notes" rows="2" maxlength="2000"></textarea>
          </div>
          <button type="submit" class="btn btn-primary w-100"><?= e(__('hr.create_contract')) ?></button>
        </form>
        <p class="small text-muted mt-3 mb-0"><?= e(__('hr.contracts_rule')) ?></p>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
