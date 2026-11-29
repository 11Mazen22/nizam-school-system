<?php
/**
 * Add or correct a room.
 *
 * @var array<string,mixed>|null $room
 * @var list<string> $kinds
 */
use App\Middleware\CsrfMiddleware;

$isEdit = $room !== null;
$pageTitle = $isEdit ? __('timetable.room_edit') : __('timetable.room_new');
$activeNav = 'timetable';
$pageSubtitle = $isEdit ? __('timetable.room_edit_subtitle') : __('timetable.room_new_subtitle');
$formAction = $isEdit ? '/timetable/rooms/' . (int) $room['id'] : '/timetable/rooms';

ob_start(); ?>
<a href="/timetable/rooms" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('timetable.rooms_title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<form method="post" action="<?= e($formAction) ?>" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <div class="row g-3">
    <div class="col-md-4">
      <label class="form-label" for="roomCode"><?= e(__('timetable.room_code')) ?></label>
      <input type="text" id="roomCode" name="code" class="form-control" maxlength="30" required dir="ltr"
             value="<?= e((string) ($room['code'] ?? '')) ?>">
      <div class="form-text"><?= e(__('timetable.room_code_hint')) ?></div>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="roomNameEn"><?= e(__('timetable.room_name_en')) ?></label>
      <input type="text" id="roomNameEn" name="name_en" class="form-control" maxlength="120" required
             value="<?= e((string) ($room['name_en'] ?? '')) ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="roomNameAr"><?= e(__('timetable.room_name_ar')) ?></label>
      <input type="text" id="roomNameAr" name="name_ar" class="form-control" maxlength="120" required dir="rtl"
             value="<?= e((string) ($room['name_ar'] ?? '')) ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label" for="roomKind"><?= e(__('timetable.room_kind')) ?></label>
      <select id="roomKind" name="kind" class="form-select">
        <?php foreach ($kinds as $kind): ?>
          <option value="<?= e($kind) ?>" <?= (string) ($room['kind'] ?? 'classroom') === $kind ? 'selected' : '' ?>>
            <?= e(__('timetable.room_kind_' . $kind)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="roomCapacity"><?= e(__('timetable.room_capacity')) ?></label>
      <input type="number" id="roomCapacity" name="capacity" class="form-control" min="1" max="2000" dir="ltr"
             value="<?= e((string) ($room['capacity'] ?? '')) ?>">
      <div class="form-text"><?= e(__('timetable.room_capacity_hint_short')) ?></div>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="roomBuilding"><?= e(__('timetable.room_building')) ?></label>
      <input type="text" id="roomBuilding" name="building" class="form-control" maxlength="80"
             value="<?= e((string) ($room['building'] ?? '')) ?>">
    </div>

    <div class="col-12">
      <div class="form-check">
        <input class="form-check-input" type="checkbox" id="roomActive" name="is_active" value="1"
               <?= !$isEdit || (int) ($room['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
        <label class="form-check-label" for="roomActive"><?= e(__('timetable.room_active')) ?></label>
      </div>
    </div>

  <div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e($isEdit ? __('common.save_changes') : __('timetable.room_create')) ?></button>
    <a href="/timetable/rooms" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>
<?php require dirname(__DIR__) . '/layout/end.php'; ?>
