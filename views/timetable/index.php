<?php
/**
 * @var array  $classes
 * @var int    $classId
 * @var array  $grid       [day][period] => slot row
 * @var array  $dayLabels  [int => string]
 * @var int    $maxPeriods
 * @var array  $subjects
 * @var array  $teachers
 * @var array  $rooms
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('timetable.title');
$activeNav = 'timetable';
$pageScripts = ['/assets/js/timetable.js'];
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('timetable.subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<?php if (hasPermission('timetable.view')): ?>
        <a href="/timetable/gaps" class="btn btn-outline-secondary btn-sm no-print">
          <?= icon('alert-triangle') ?> <?= e(__('timetable.gaps_title')) ?><?= (int) ($openGaps ?? 0) > 0 ? ' (' . (int) $openGaps . ')' : '' ?>
        </a>
        <a href="/timetable/clashes" class="btn btn-outline-secondary btn-sm no-print">
          <?= icon('alert-triangle') ?> <?= e(__('timetable.clashes_link')) ?><?= (int) ($openClashes ?? 0) > 0 ? ' (' . (int) $openClashes . ')' : '' ?>
        </a>
        <a href="/timetable/covers" class="btn btn-outline-secondary btn-sm no-print">
          <?= icon('calendar') ?> <?= e(__('timetable.covers_title')) ?>
        </a>
        <a href="/timetable/staff" class="btn btn-outline-secondary btn-sm no-print">
          <?= icon('users-group') ?> <?= e(__('timetable.staff_title')) ?>
        </a>
        <a href="/timetable/rooms" class="btn btn-outline-secondary btn-sm no-print">
          <?= icon('map-pin') ?> <?= e(__('timetable.rooms_title')) ?>
        </a>
        <a href="/timetable/coverage" class="btn btn-outline-secondary btn-sm no-print">
          <?= icon('chart') ?> <?= e(__('timetable.coverage_title')) ?>
        </a>
      <?php endif; ?>
      <?php if ($classId > 0): ?>
        <?php
        $docKey = 'timetable-class';
        $docParams = ['class_id' => (string) ((int) $classId)];
        $docCompact = true;
        require dirname(__DIR__) . '/partials/export-menu.php';
        ?>
      <?php endif; ?>
      <?php
      $docKey = 'timetable-master';
      $docParams = [];
      $docCompact = true;
      $docLabel = __('document.title.timetable-master');
      require dirname(__DIR__) . '/partials/export-menu.php';
      $docLabel = null;
      ?>
      <?php if ($classId > 0): ?>
        <?php /* Bulk export of every class timetable lives in the class menu above. */ ?>
      <?php endif; ?>
      <?php if ($classId > 0 && hasPermission('timetable.manage')): ?>
        <form method="post" action="/timetable/clear" data-confirm="<?= e(__('timetable.confirm_clear')) ?>">
          <?= CsrfMiddleware::field() ?>
          <input type="hidden" name="class_id" value="<?= $classId ?>">
          <button class="btn btn-outline-danger btn-sm"><?= icon('trash') ?> <?= e(__('timetable.clear')) ?></button>
        </form>
      <?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>



<!-- Class selector -->
<form method="get" class="n-filter-panel no-print">
  <div class="n-filter-row">
    <div class="flex-grow-1" style="min-width:220px;">
      <label class="form-label fw-semibold"><?= e(__('attendance.class')) ?></label>
      <select name="class_id" class="form-select" data-auto-submit>
        <option value="0"><?= e(__('attendance.choose_class')) ?></option>
        <?php foreach ($classes as $cls): ?>
          <option value="<?= (int)$cls['id'] ?>" <?= (int)$cls['id'] === $classId ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? $cls['grade_name_ar'] : $cls['grade_name_en']) ?> — <?= e($cls['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
</form>

<?php if (!empty($publication)): ?>
  <?php
  $pubState = (string) $publication['state'];
  $pubBadge = ['never_published' => 'secondary', 'published' => 'success', 'withdrawn' => 'warning'][$pubState] ?? 'secondary';
  ?>
  <div class="card mb-3 no-print">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-<?= e($pubBadge) ?>"><?= e(__('timetable.publication_state_' . $pubState)) ?></span>
          <?php if ($publication['version'] > 0): ?>
            <span class="fw-semibold"><?= e(__('timetable.publication_version', ['version' => (string) $publication['version']])) ?></span>
          <?php endif; ?>
          <?php if (!empty($publication['stale'])): ?>
            <span class="badge bg-danger"><?= e(__('timetable.publication_stale')) ?></span>
          <?php endif; ?>
        </div>
        <div class="small text-muted mt-1">
          <?php if ($pubState === 'published'): ?>
            <?= e(__('timetable.publication_meta', [
                'slots' => (string) $publication['slots'],
                'at' => (string) $publication['published_at'],
                'by' => (string) ($publication['publisher'] ?? __('common.system')),
            ])) ?>
          <?php elseif ($pubState === 'withdrawn'): ?>
            <?= e(__('timetable.publication_withdrawn_meta', [
                'at' => (string) $publication['withdrawn_at'],
                'by' => (string) ($publication['withdrawer'] ?? __('common.system')),
                'note' => (string) ($publication['note'] ?? ''),
            ])) ?>
          <?php else: ?>
            <?= e(__('timetable.publication_never_hint')) ?>
          <?php endif; ?>
        </div>
      </div>
      <?php if (hasPermission('timetable.manage')): ?>
        <div class="d-flex flex-wrap gap-2">
          <?php if ($pubState !== 'published' || !empty($publication['stale'])): ?>
            <form method="post" action="/timetable/publish" class="d-flex gap-2">
              <?= CsrfMiddleware::field() ?>
              <input type="text" name="note" class="form-control form-control-sm" maxlength="255"
                     aria-label="<?= e(__('timetable.publication_note_optional')) ?>"
                     placeholder="<?= e(__('timetable.publication_note_optional')) ?>">
              <button class="btn btn-sm btn-primary text-nowrap"><?= icon('check') ?> <?= e(__('timetable.publish')) ?></button>
            </form>
          <?php endif; ?>
          <?php if ($pubState === 'published'): ?>
            <form method="post" action="/timetable/withdraw" class="d-flex gap-2" data-confirm="<?= e(__('timetable.confirm_withdraw')) ?>">
              <?= CsrfMiddleware::field() ?>
              <input type="text" name="note" class="form-control form-control-sm" maxlength="255" required
                     aria-label="<?= e(__('timetable.withdraw_reason')) ?>"
                     placeholder="<?= e(__('timetable.withdraw_reason')) ?>">
              <button class="btn btn-sm btn-outline-danger text-nowrap"><?= icon('x') ?> <?= e(__('timetable.withdraw')) ?></button>
            </form>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php if ($classId > 0): ?>
<!-- Timetable grid -->
<div class="card mb-4 overflow-auto n-timetable-scroll">
  <table class="table table-bordered text-center timetable-grid">
    <thead>
      <tr>
        <th class="n-timetable-period-head"><?= e(__('timetable.period')) ?></th>
        <?php foreach ($dayLabels as $day => $label): ?>
          <th><?= e($label) ?></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <?php for ($p = 1; $p <= $maxPeriods; $p++): ?>
        <tr>
          <td class="fw-bold bg-light"><?= $p ?></td>
          <?php foreach ($dayLabels as $day => $label): ?>
            <?php $slot = $grid[$day][$p] ?? null; ?>
            <td>
              <?php if ($slot): ?>
                <div class="n-timetable-slot">
                  <strong>
                    <?= e(currentLocale() === 'ar' ? $slot['subject_ar'] : $slot['subject_en']) ?>
                  </strong>
                  <?php
                  $teacherName = trim((string) ($slot['teacher_name'] ?? ''));
                  $printedName = trim((string) ($slot['printed_teacher'] ?? ''));
                  ?>
                  <?php if ($teacherName !== ''): ?>
                    <small><?= e($teacherName) ?></small>
                  <?php elseif ($printedName !== ''): ?>
                    <small><?= e($printedName) ?></small>
                    <small class="n-slot-conflict" title="<?= e(__('timetable.slot_conflict')) ?>">
                      <?= icon('alert-triangle') ?><?= e(__('timetable.slot_conflict_short')) ?>
                    </small>
                  <?php else: ?>
                    <small class="n-slot-missing"><?= e(__('timetable.gaps_no_teacher')) ?></small>
                  <?php endif; ?>
                  <?php if (!empty($slot['note'])): ?><small class="n-slot-note" title="<?= e($slot['note']) ?>"><?= e($slot['note']) ?></small><?php endif; ?>
                  <?php $roomLabel = trim((string) ($slot['room_code'] ?? '')); ?>
                  <?php if ($roomLabel !== ''): ?>
                    <small class="n-slot-room" dir="ltr"><?= icon('map-pin') ?> <?= e($roomLabel) ?></small>
                  <?php endif; ?>
                  <?php if (hasPermission('timetable.manage')): ?>
                    <?php if ($rooms !== []): ?>
                      <form method="post" action="/timetable/<?= (int) $slot['id'] ?>/room" class="mt-1">
                        <?= CsrfMiddleware::field() ?>
                        <input type="hidden" name="class_id" value="<?= $classId ?>">
                        <select name="room_id" class="form-select form-select-sm" data-auto-submit
                                aria-label="<?= e(__('timetable.room_assign')) ?>">
                          <option value=""><?= e(__('timetable.room_none')) ?></option>
                          <?php foreach ($rooms as $room): ?>
                            <option value="<?= (int) $room['id'] ?>" <?= (int) ($slot['room_id'] ?? 0) === (int) $room['id'] ? 'selected' : '' ?>>
                              <?= e((string) $room['code']) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </form>
                    <?php endif; ?>
                    <form method="post" action="/timetable/<?= (int)$slot['id'] ?>/delete" class="mt-1">
                      <?= CsrfMiddleware::field() ?>
                      <input type="hidden" name="class_id" value="<?= $classId ?>">
                      <button class="btn btn-ghost btn-sm text-danger p-0" aria-label="<?= e(__('common.close')) ?>">
                        <?= icon('close') ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php elseif (hasPermission('timetable.manage')): ?>
                <button class="n-timetable-empty"
                        data-bs-toggle="modal" data-bs-target="#addSlotModal"
                        data-day="<?= $day ?>" data-period="<?= $p ?>">
                  <?= icon('plus') ?>
                </button>
              <?php else: ?>
                <span class="text-muted small">—</span>
              <?php endif; ?>
            </td>
          <?php endforeach; ?>
        </tr>
      <?php endfor; ?>
    </tbody>
  </table>
</div>

<!-- Add Slot Modal -->
<?php if (hasPermission('timetable.manage')): ?>
<div class="modal fade" id="addSlotModal" tabindex="-1" aria-labelledby="addSlotModalLabel" aria-hidden="true"
     data-day-labels="<?= e(json_encode(array_values($dayLabels), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"
     data-day-label="<?= e(__('timetable.day')) ?>"
     data-period-label="<?= e(__('timetable.period')) ?>">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="/timetable" class="modal-content" data-unsaved-guard data-loading-submit>
      <?= CsrfMiddleware::field() ?>
      <input type="hidden" name="class_id" value="<?= $classId ?>" id="modalClassId">
      <input type="hidden" name="day_of_week" id="slotDay">
      <input type="hidden" name="period_number" id="slotPeriod">
      
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold d-flex align-items-center gap-2" id="addSlotModalLabel">
          <?= icon('plus-circle', 'text-primary') ?>
          <?= e(__('timetable.add_slot')) ?>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.cancel')) ?>"></button>
      </div>
      
      <div class="modal-body pt-3">
        <!-- Slot Information Banner -->
        <div class="alert alert-info bg-light border-0 d-flex align-items-center gap-2 mb-4" role="status">
          <?= icon('calendar', 'text-info') ?>
          <span id="slotInfo" class="fw-semibold"></span>
        </div>

        <!-- Subject Selection -->
        <div class="mb-4">
          <label for="slotSubject" class="form-label fw-semibold d-flex align-items-center gap-2">
            <?= icon('book', 'text-muted') ?>
            <?= e(__('timetable.subject')) ?>
            <span class="text-danger">*</span>
          </label>
          <select name="subject_id" id="slotSubject" class="form-select form-select-lg" required>
            <option value="" disabled selected><?= e(__('timetable.select_subject')) ?></option>
            <?php foreach ($subjects as $sub): ?>
              <option value="<?= (int)$sub['id'] ?>">
                <?= e(currentLocale() === 'ar' ? $sub['name_ar'] : $sub['name_en']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Teacher Selection -->
        <div class="mb-3">
          <label for="slotTeacher" class="form-label fw-semibold d-flex align-items-center gap-2">
            <?= icon('user', 'text-muted') ?>
            <?= e(__('timetable.teacher')) ?>
            <span class="text-danger">*</span>
          </label>
          <select name="teacher_id" id="slotTeacher" class="form-select form-select-lg" required>
            <option value="" disabled selected><?= e(__('timetable.select_teacher')) ?></option>
            <?php foreach ($teachers as $tea): ?>
              <option value="<?= (int)$tea['id'] ?>">
                <?= e($tea['full_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <?php if ($rooms !== []): ?>
          <div class="mb-3">
            <label for="slotRoom" class="form-label fw-semibold d-flex align-items-center gap-2">
              <?= icon('map-pin', 'text-muted') ?>
              <?= e(__('timetable.room')) ?>
            </label>
            <select name="room_id" id="slotRoom" class="form-select">
              <option value=""><?= e(__('timetable.room_none')) ?></option>
              <?php foreach ($rooms as $room): ?>
                <option value="<?= (int) $room['id'] ?>">
                  <?= e((string) $room['code']) ?> — <?= e(currentLocale() === 'ar' ? (string) $room['name_ar'] : (string) $room['name_en']) ?>
                  <?php if ($room['capacity'] !== null): ?>(<?= (int) $room['capacity'] ?>)<?php endif; ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text"><?= e(__('timetable.room_hint')) ?></div>
          </div>
        <?php endif; ?>

        <div class="text-muted small mt-3">
          <?= icon('info-circle', 'opacity-75') ?>
          <?= e(__('timetable.subtitle')) ?>
        </div>
      </div>
      
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          <?= icon('x') ?>
          <?= e(__('common.cancel')) ?>
        </button>
        <button type="submit" class="btn btn-primary px-4">
          <?= icon('check') ?>
          <?= e(__('timetable.add_slot')) ?>
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php else: ?>
<div class="n-empty-state">
  <div class="n-empty-icon"><?= icon('grid', 'n-icon-xl') ?></div>
  <h2 class="n-empty-title"><?= e(__('attendance.choose_class_prompt')) ?></h2>
  <p class="n-empty-description"><?= e(__('timetable.choose_class_hint')) ?></p>
</div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
