<?php
/** @var array $route @var array $students @var array $allStudents @var array $stops */
$pageTitle = $route['route_name'];
$activeNav = 'transport';
ob_start(); ?>
<a href="/transport" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
      <?= icon('chevron-left', 'n-flip-rtl') ?>
      <span><?= e(__('common.back')) ?></span>
    </a>
    <?php if (hasPermission('transport.manage')): ?>
      <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#assignModal">
        <?= icon('plus') ?>
        <span><?= e(__('transport.assign_student')) ?></span>
      </button>
    <?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
use App\Middleware\CsrfMiddleware;

$activeStops = array_values(array_filter($stops, static fn (array $s): bool => (bool) $s['is_active']));
$time = static fn (?string $value): string => $value === null || $value === '' ? '—' : substr((string) $value, 0, 5);
?>

<!-- Stops: the ordered places on this route -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><?= e(__('transport.stops_title')) ?></span>
    <span class="badge text-bg-light border"><?= count($activeStops) ?> <?= e(__('transport.stops_active')) ?></span>
  </div>
  <div class="card-body p-0">
    <?php if (empty($stops)): ?>
      <div class="n-empty py-4">
        <div class="n-empty-icon"><?= icon('map-pin') ?></div>
        <p class="text-muted small mb-0"><?= e(__('transport.no_stops_yet')) ?></p>
      </div>
    <?php else: ?>
      <form method="post" action="/transport/<?= (int) $route['id'] ?>/stops/reorder">
        <?= CsrfMiddleware::field() ?>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:6rem;"><?= e(__('transport.stop_order')) ?></th>
                <th><?= e(__('transport.stop_name')) ?></th>
                <th><?= e(__('transport.pickup_time')) ?></th>
                <th><?= e(__('transport.dropoff_time')) ?></th>
                <th class="text-end"><?= e(__('transport.stop_fee')) ?></th>
                <th class="text-end"><?= e(__('transport.passengers')) ?></th>
                <th><?= e(__('common.status')) ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($stops as $stop): ?>
                <tr class="<?= (bool) $stop['is_active'] ? '' : 'text-muted' ?>">
                  <td>
                    <?php if (hasPermission('transport.manage') && (bool) $stop['is_active']): ?>
                      <input type="number" min="1" max="9999" step="1" class="form-control form-control-sm"
                             name="sequence[<?= (int) $stop['id'] ?>]" value="<?= (int) $stop['sequence_no'] ?>"
                             aria-label="<?= e(__('transport.stop_order')) ?>" style="width:5rem;">
                    <?php else: ?>
                      <span class="mono" dir="ltr"><?= (int) $stop['sequence_no'] ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="fw-semibold"><?= e($stop['name']) ?></td>
                  <td dir="ltr"><?= e($time($stop['pickup_time'])) ?></td>
                  <td dir="ltr"><?= e($time($stop['dropoff_time'])) ?></td>
                  <td class="text-end" dir="ltr">
                    <?= $stop['fee_amount'] === null ? e(__('transport.fee_from_route')) : e(number_format((float) $stop['fee_amount'], 2, '.', '')) ?>
                  </td>
                  <td class="text-end"><?= (int) $stop['assigned_students'] ?></td>
                  <td>
                    <span class="badge <?= (bool) $stop['is_active'] ? 'text-bg-success' : 'text-bg-secondary' ?>">
                      <?= e(__((bool) $stop['is_active'] ? 'common.active' : 'common.inactive')) ?>
                    </span>
                  </td>
                  <td class="text-end">
                    <?php if (hasPermission('transport.manage')): ?>
                      <button type="submit" formnovalidate
                              formaction="/transport/stops/<?= (int) $stop['id'] ?>/<?= (bool) $stop['is_active'] ? 'deactivate' : 'reactivate' ?>"
                              class="btn btn-sm <?= (bool) $stop['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                        <?= e(__((bool) $stop['is_active'] ? 'transport.deactivate_stop' : 'transport.reactivate_stop')) ?>
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (hasPermission('transport.manage')): ?>
          <div class="card-body border-top d-flex justify-content-end">
            <button class="btn btn-sm btn-outline-primary"><?= icon('check') ?> <?= e(__('transport.save_order')) ?></button>
          </div>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </div>

  <?php if (hasPermission('transport.manage')): ?>
    <div class="card-footer bg-body">
      <form method="post" action="/transport/<?= (int) $route['id'] ?>/stops" class="row g-2 align-items-end">
        <?= CsrfMiddleware::field() ?>
        <div class="col-12 col-md-4">
          <label class="form-label small mb-1" for="stop_name"><?= e(__('transport.stop_name')) ?></label>
          <input type="text" class="form-control form-control-sm" id="stop_name" name="name" maxlength="120" required>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small mb-1" for="stop_sequence"><?= e(__('transport.stop_order')) ?></label>
          <input type="number" class="form-control form-control-sm" id="stop_sequence" name="sequence_no" min="1" max="9999"
                 placeholder="<?= e(__('transport.stop_order_auto')) ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small mb-1" for="pickup_time"><?= e(__('transport.pickup_time')) ?></label>
          <input type="time" class="form-control form-control-sm" id="pickup_time" name="pickup_time">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small mb-1" for="dropoff_time"><?= e(__('transport.dropoff_time')) ?></label>
          <input type="time" class="form-control form-control-sm" id="dropoff_time" name="dropoff_time">
        </div>
        <div class="col-6 col-md-1">
          <label class="form-label small mb-1" for="fee_amount"><?= e(__('transport.stop_fee')) ?></label>
          <input type="number" class="form-control form-control-sm" id="fee_amount" name="fee_amount" min="0" step="0.01"
                 placeholder="<?= e(__('transport.fee_from_route')) ?>">
        </div>
        <div class="col-12 col-md-1 d-grid">
          <button class="btn btn-sm btn-primary"><?= icon('plus') ?> <?= e(__('common.add')) ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</div>

<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><?= e(__('transport.passengers')) ?></span>
    <span class="badge text-bg-light border"><?= count($students) ?> / <?= (int) $route['capacity'] ?></span>
  </div>
  <div class="card-body p-0">
    <?php if (empty($students)): ?>
      <div class="n-empty py-4">
        <div class="n-empty-icon"><?= icon('bus') ?></div>
        <p class="text-muted small mb-0"><?= e(__('transport.no_passengers_yet')) ?></p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th><?= e(__('students.code')) ?></th>
              <th><?= e(__('students.name')) ?></th>
              <th><?= e(__('classes.class')) ?></th>
              <th><?= e(__('transport.stop_name')) ?></th>
              <th><?= e(__('transport.pickup_point')) ?></th>
              <th><?= e(__('transport.dropoff_point')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($students as $s): ?>
              <tr>
                <td dir="ltr" class="font-monospace small"><?= e($s['student_code']) ?></td>
                <td class="fw-semibold">
                  <a href="/students/<?= (int) $s['student_id'] ?>" class="text-decoration-none">
                    <?= e($s['full_name']) ?>
                  </a>
                </td>
                <td><?= e($s['class_name'] ?? '—') ?></td>
                <td><?= e($s['stop_name'] ?? '—') ?></td>
                <td><?= e($s['pickup_point'] ?? '—') ?></td>
                <td><?= e($s['dropoff_point'] ?? '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Assign Student Modal -->
<div class="modal fade" id="assignModal" tabindex="-1" aria-labelledby="assignModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post" action="/transport/<?= (int) $route['id'] ?>/assign">
        <?= CsrfMiddleware::field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="assignModalLabel"><?= e(__('transport.assign_student')) ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label" for="student_id"><?= e(__('students.name')) ?></label>
            <select class="form-select" id="student_id" name="student_id" required>
              <?php foreach ($allStudents as $st): ?>
                <option value="<?= (int) $st['id'] ?>"><?= e($st['full_name']) ?> (<?= e($st['student_code']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php if ($activeStops !== []): ?>
            <div class="mb-3">
              <label class="form-label" for="stop_id"><?= e(__('transport.stop_name')) ?></label>
              <select class="form-select" id="stop_id" name="stop_id">
                <option value="0"><?= e(__('transport.no_stop')) ?></option>
                <?php foreach ($activeStops as $stop): ?>
                  <option value="<?= (int) $stop['id'] ?>">
                    <?= (int) $stop['sequence_no'] ?>. <?= e($stop['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
          <div class="mb-3">
            <label class="form-label" for="pickup_point"><?= e(__('transport.pickup_point')) ?></label>
            <input type="text" class="form-control" id="pickup_point" name="pickup_point" placeholder="<?= e(__('transport.pickup_placeholder')) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label" for="dropoff_point"><?= e(__('transport.dropoff_point')) ?></label>
            <input type="text" class="form-control" id="dropoff_point" name="dropoff_point" placeholder="<?= e(__('transport.dropoff_placeholder')) ?>">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button>
          <button type="submit" class="btn btn-primary"><?= e(__('common.save')) ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
