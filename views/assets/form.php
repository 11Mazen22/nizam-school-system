<?php
/**
 * Register or edit one asset.
 *
 * @var array<string,mixed>|null $asset
 * @var list<array<string,mixed>> $rooms @var list<array<string,mixed>> $users
 * @var list<string> $categories @var list<string> $conditions
 */
use App\Middleware\CsrfMiddleware;

$editing = $asset !== null;
$pageTitle = $editing ? __('assets.edit_asset') : __('assets.new_asset');
$activeNav = 'assets';
$pageSubtitle = __('assets.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';

$value = static fn (string $key, string $default = ''): string => (string) ($asset[$key] ?? $_POST[$key] ?? $default);
?>

<div class="row g-4">
  <div class="col-12 col-lg-8">
    <form method="post" action="<?= $editing ? '/assets/' . (int) $asset['id'] : '/assets' ?>" class="card card-body">
      <?= CsrfMiddleware::field() ?>

      <div class="row g-3">
        <div class="col-12 col-md-8">
          <label class="form-label" for="name"><?= e(__('assets.name')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="name" name="name" maxlength="150" required value="<?= e($value('name')) ?>">
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="category"><?= e(__('assets.category')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="category" name="category" required>
            <?php foreach ($categories as $category): ?>
              <option value="<?= e($category) ?>" <?= $value('category', 'other') === $category ? 'selected' : '' ?>><?= e(__('assets.category.' . $category)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="serial_no"><?= e(__('assets.serial_no')) ?></label>
          <input class="form-control" id="serial_no" name="serial_no" maxlength="80" dir="ltr" value="<?= e($value('serial_no')) ?>">
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="condition_state"><?= e(__('assets.condition')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="condition_state" name="condition_state" required>
            <?php foreach ($conditions as $condition): ?>
              <option value="<?= e($condition) ?>" <?= $value('condition_state', 'good') === $condition ? 'selected' : '' ?>><?= e(__('assets.condition.' . $condition)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="room_id"><?= e(__('assets.location')) ?></label>
          <select class="form-select" id="room_id" name="room_id">
            <option value=""><?= e(__('assets.no_location')) ?></option>
            <?php foreach ($rooms as $room): ?>
              <option value="<?= (int) $room['id'] ?>" <?= (int) $value('room_id') === (int) $room['id'] ? 'selected' : '' ?>>
                <?= e((string) $room['code']) ?> — <?= e((string) (currentLocale() === 'ar' ? $room['name_ar'] : $room['name_en'])) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="custodian_user_id"><?= e(__('assets.custodian')) ?></label>
          <select class="form-select" id="custodian_user_id" name="custodian_user_id">
            <option value=""><?= e(__('assets.no_custodian')) ?></option>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int) $user['id'] ?>" <?= (int) $value('custodian_user_id') === (int) $user['id'] ? 'selected' : '' ?>><?= e((string) $user['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="purchase_date"><?= e(__('assets.purchase_date')) ?></label>
          <input class="form-control" id="purchase_date" name="purchase_date" type="date" dir="ltr" value="<?= e($value('purchase_date')) ?>">
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="purchase_cost"><?= e(__('assets.purchase_cost')) ?></label>
          <input class="form-control" id="purchase_cost" name="purchase_cost" type="number" min="0" step="0.01" dir="ltr" value="<?= e($value('purchase_cost')) ?>">
        </div>

        <div class="col-12">
          <label class="form-label" for="notes"><?= e(__('assets.notes')) ?></label>
          <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="1000"><?= e($value('notes')) ?></textarea>
        </div>
      </div>

      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e($editing ? __('common.save') : __('assets.register')) ?></button>
        <a href="<?= $editing ? '/assets/' . (int) $asset['id'] : '/assets' ?>" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('assets.help_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('assets.help_code')) ?></li>
        <li><?= e(__('assets.help_condition')) ?></li>
        <li><?= e(__('assets.help_repair')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
