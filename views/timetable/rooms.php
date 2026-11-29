<?php
/**
 * The room list and the "where" faults on the current timetable.
 *
 * A room is not an academic record: it is a physical space the school books.
 * Deactivating keeps it in the list so lessons that happened there keep their
 * history, while new lessons can no longer be placed in it.
 *
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $rooms
 * @var list<string> $kinds
 * @var bool $canManage
 * @var array<string,mixed>|null $report
 */
$pageTitle = __('timetable.rooms_title');
$activeNav = 'timetable';
$pageSubtitle = __('timetable.rooms_subtitle');

ob_start(); ?>
<a href="/timetable" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('timetable.title')) ?></span>
</a>
<a href="/timetable/coverage" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chart') ?><span><?= e(__('timetable.coverage_title')) ?></span>
</a>
<?php if ($canManage): ?>
  <a href="/timetable/rooms/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('timetable.room_new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('classes.no_active_year')) ?></p>
  </div>
<?php else: ?>
  <?php if ($report !== null && ($report['capacity'] !== [] || $report['unplaced'] > 0)): ?>
    <section class="card mb-3" aria-labelledby="room-report-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('alert-triangle', 'n-icon-lg text-warning') ?>
        <span id="room-report-title" class="fw-semibold"><?= e(__('timetable.room_report_title')) ?></span>
        <span class="badge text-bg-warning ms-auto"><?= count($report['capacity']) + $report['unplaced'] ?></span>
      </div>
      <div class="card-body py-2">
        <?php if ($report['capacity'] !== []): ?>
          <div class="small text-muted mb-2"><?= e(__('timetable.room_capacity_hint')) ?></div>
          <ul class="list-unstyled mb-0">
            <?php foreach ($report['capacity'] as $row): ?>
              <li class="py-1 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small fw-semibold"><?= e((string) ($row['room_code'] ?? '')) ?> — <?= e(currentLocale() === 'ar' ? (string) $row['name_ar'] : (string) $row['name_en']) ?></span>
                <span class="small text-muted"><?= e((string) $row['class_name']) ?></span>
                <span class="badge text-bg-danger">
                  <?= e(__('timetable.room_capacity_over', [
                      'enrolled' => (string) (int) $row['enrolled'],
                      'capacity' => (string) (int) $row['capacity'],
                  ])) ?>
                </span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if ($report['unplaced'] > 0): ?>
          <p class="small mb-0 mt-2">
            <?= e(__('timetable.room_unplaced_hint', ['count' => (string) (int) $report['unplaced']])) ?>
          </p>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($rooms === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('map-pin', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('timetable.rooms_empty')) ?></h2>
      <p class="n-empty-description"><?= e(__('timetable.rooms_empty_hint')) ?></p>
      <?php if ($canManage): ?>
        <a href="/timetable/rooms/create" class="btn btn-primary mt-2"><?= icon('plus') ?><?= e(__('timetable.room_new')) ?></a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('timetable.room_code')) ?></th>
              <th><?= e(__('timetable.room_name')) ?></th>
              <th><?= e(__('timetable.room_kind')) ?></th>
              <th><?= e(__('timetable.room_capacity')) ?></th>
              <th><?= e(__('timetable.room_lessons')) ?></th>
              <th><?= e(__('timetable.room_status')) ?></th>
              <?php if ($canManage): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rooms as $room): ?>
              <tr>
                <td data-label="<?= e(__('timetable.room_code')) ?>"><span class="fw-semibold" dir="ltr"><?= e((string) $room['code']) ?></span></td>
                <td data-label="<?= e(__('timetable.room_name')) ?>">
                  <?= e(currentLocale() === 'ar' ? (string) $room['name_ar'] : (string) $room['name_en']) ?>
                  <?php if ((string) ($room['building'] ?? '') !== ''): ?>
                    <div class="small text-muted"><?= e((string) $room['building']) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('timetable.room_kind')) ?>" class="small"><?= e(__('timetable.room_kind_' . (string) $room['kind'])) ?></td>
                <td data-label="<?= e(__('timetable.room_capacity')) ?>" dir="ltr">
                  <?= $room['capacity'] === null ? '—' : (int) $room['capacity'] ?>
                </td>
                <td data-label="<?= e(__('timetable.room_lessons')) ?>" dir="ltr"><?= (int) ($room['lessons'] ?? 0) ?></td>
                <td data-label="<?= e(__('timetable.room_status')) ?>">
                  <?php if ((int) $room['is_active'] === 1): ?>
                    <span class="badge text-bg-success"><?= e(__('timetable.room_active')) ?></span>
                  <?php else: ?>
                    <span class="badge text-bg-light border"><?= e(__('timetable.room_inactive')) ?></span>
                  <?php endif; ?>
                </td>
                <?php if ($canManage): ?>
                  <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                    <div class="d-inline-flex gap-1">
                      <a href="/timetable/rooms/<?= (int) $room['id'] ?>/edit" class="btn btn-sm btn-outline-secondary" aria-label="<?= e(__('common.edit')) ?>"><?= icon('edit') ?></a>
                      <?php if ((int) $room['is_active'] === 1): ?>
                        <form method="post" action="/timetable/rooms/<?= (int) $room['id'] ?>/deactivate"
                              data-confirm="<?= e(__('timetable.room_confirm_deactivate')) ?>">
                          <?= \App\Middleware\CsrfMiddleware::field() ?>
                          <button type="submit" class="btn btn-sm btn-ghost text-danger" aria-label="<?= e(__('timetable.room_deactivate')) ?>"><?= icon('trash') ?></button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
