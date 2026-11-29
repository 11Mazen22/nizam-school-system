<?php
/**
 * Sittings of one examination.
 *
 * @var array<string,mixed> $exam
 * @var list<array<string,mixed>> $sittings
 * @var list<array<string,mixed>> $rooms
 * @var list<array<string,mixed>> $classes
 * @var list<string> $types
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('exams.sittings.title');
$activeNav = 'exams';
$pageSubtitle = currentLocale() === 'ar' ? (string) $exam['name_ar'] : (string) $exam['name_en'];
$canManage = hasPermission('exams.manage');
$statusTone = ['planned' => 'warning', 'open' => 'success', 'completed' => 'secondary', 'cancelled' => 'secondary'];
ob_start(); ?>
<a href="/exams" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('exams.title')) ?></span>
</a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($canManage): ?>
  <form method="post" action="/exams/<?= (int) $exam['id'] ?>/sittings" class="card card-body mb-4">
    <?= CsrfMiddleware::field() ?>
    <h2 class="h5 mb-3"><?= e(__('exams.sittings.new_sitting')) ?></h2>
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label class="form-label" for="s-type"><?= e(__('exams.sittings.sitting_type')) ?></label>
        <select class="form-select" id="s-type" name="sitting_type">
          <?php foreach ($types as $type): ?>
            <option value="<?= e($type) ?>"><?= e(__('exams.sittings.type.' . $type)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label" for="s-date"><?= e(__('exams.sittings.scheduled_date')) ?></label>
        <input type="date" class="form-control" id="s-date" name="scheduled_date" required min="<?= date('Y-m-d') ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label" for="s-start"><?= e(__('exams.sittings.start_time')) ?></label>
        <input type="time" class="form-control" id="s-start" name="start_time" required value="09:00">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label" for="s-end"><?= e(__('exams.sittings.end_time')) ?></label>
        <input type="time" class="form-control" id="s-end" name="end_time" required value="11:00">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label" for="s-room"><?= e(__('exams.sittings.room')) ?></label>
        <select class="form-select" id="s-room" name="room_id">
          <option value=""><?= e(__('exams.sittings.no_room')) ?></option>
          <?php foreach ($rooms as $room): ?>
            <option value="<?= (int) $room['id'] ?>">
              <?= e(currentLocale() === 'ar' ? (string) $room['name_ar'] : (string) $room['name_en']) ?>
              <?= $room['capacity'] !== null ? ' (' . (int) $room['capacity'] . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label" for="s-capacity"><?= e(__('exams.sittings.capacity')) ?></label>
        <input type="number" class="form-control" id="s-capacity" name="capacity" min="1" max="1000" step="1" placeholder="<?= e(__('exams.sittings.capacity_hint')) ?>">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label" for="s-class"><?= e(__('exams.sittings.class')) ?></label>
        <select class="form-select" id="s-class" name="class_id">
          <option value=""><?= e(__('exams.sittings.no_class')) ?></option>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int) $class['id'] ?>"><?= e((string) $class['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label" for="s-notes"><?= e(__('exams.sittings.notes')) ?></label>
        <input class="form-control" id="s-notes" name="notes" maxlength="500">
      </div>
      <div class="col-12 col-md-2 d-grid">
        <button type="submit" class="btn btn-primary"><?= e(__('exams.sittings.create')) ?></button>
      </div>
    </div>
  </form>
<?php endif; ?>

<?php if ($sittings === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('exams.sittings.no_sittings')) ?></h2>
    <p class="n-empty-description"><?= e(__('exams.sittings.no_sittings_hint')) ?></p>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('exams.sittings.scheduled_date')) ?></th>
          <th><?= e(__('exams.sittings.sitting_type')) ?></th>
          <th><?= e(__('exams.sittings.subject')) ?></th>
          <th><?= e(__('exams.sittings.room')) ?></th>
          <th><?= e(__('exams.sittings.candidates')) ?></th>
          <th><?= e(__('exams.sittings.invigilators')) ?></th>
          <th><?= e(__('common.status')) ?></th>
          <th class="text-end"><?= e(__('common.actions')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sittings as $sitting): ?>
          <tr>
            <td dir="ltr">
              <div class="fw-semibold"><?= e((string) $sitting['scheduled_date']) ?></div>
              <div class="small text-muted">
                <?= e(substr((string) $sitting['start_time'], 0, 5)) ?>–<?= e(substr((string) $sitting['end_time'], 0, 5)) ?>
              </div>
            </td>
            <td><?= e(__('exams.sittings.type.' . $sitting['sitting_type'])) ?></td>
            <td><?= e(currentLocale() === 'ar' ? (string) ($sitting['subject_ar'] ?? '—') : (string) ($sitting['subject_en'] ?? '—')) ?></td>
            <td>
              <?= e(currentLocale() === 'ar' ? (string) ($sitting['room_ar'] ?? '—') : (string) ($sitting['room_en'] ?? '—')) ?>
              <?php if (!empty($sitting['class_name'])): ?>
                <div class="small text-muted"><?= e((string) $sitting['class_name']) ?></div>
              <?php endif; ?>
            </td>
            <td dir="ltr">
              <?= (int) $sitting['candidate_count'] ?><?= $sitting['capacity'] !== null ? ' / ' . (int) $sitting['capacity'] : '' ?>
            </td>
            <td dir="ltr"><?= (int) $sitting['invigilator_count'] ?></td>
            <td>
              <span class="badge text-bg-<?= $statusTone[$sitting['status']] ?? 'secondary' ?>">
                <?= e(__('exams.sittings.status.' . $sitting['status'])) ?>
              </span>
            </td>
            <td class="text-end">
              <a href="/exam-sittings/<?= (int) $sitting['id'] ?>" class="btn btn-sm btn-outline-secondary"><?= e(__('common.view')) ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
