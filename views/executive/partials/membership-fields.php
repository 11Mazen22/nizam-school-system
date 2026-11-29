<?php
/**
 * Position, department, period, status and notes fields shared by the
 * "appoint member" form and the membership edit screen, so the two can never
 * drift apart in the fields they offer or the values they pre-select.
 *
 * @var array<string,mixed>|null $membership existing row when editing, null when appointing
 * @var string $suffix unique field-id suffix, so both forms can share a page
 */
$membership = $membership ?? null;
$suffix = $suffix ?? 'config';
$fieldValue = static fn (string $field, string $default = ''): string => $membership === null
    ? $default
    : (string) ($membership[$field] ?? $default);
$fieldSelected = static fn (string $field, int $id): bool => $membership !== null
    && (int) ($membership[$field] ?? 0) === $id;
?>
  <div class="col-md-4"><label class="form-label" for="member-position-<?= e($suffix) ?>"><?= e(__('executive.position')) ?></label>
    <select class="form-select" id="member-position-<?= e($suffix) ?>" name="position_id" required>
      <?php foreach ($positions as $position): ?><option value="<?= (int) $position['id'] ?>" <?= $fieldSelected('position_id', (int) $position['id']) ? 'selected' : '' ?>><?= e(currentLocale() === 'ar' ? $position['name_ar'] : $position['name_en']) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-4"><label class="form-label" for="member-department-<?= e($suffix) ?>"><?= e(__('executive.department')) ?></label>
    <select class="form-select" id="member-department-<?= e($suffix) ?>" name="department_id">
      <option value=""><?= e(__('executive.none')) ?></option>
      <?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= $fieldSelected('department_id', (int) $department['id']) ? 'selected' : '' ?>><?= e(currentLocale() === 'ar' ? $department['name_ar'] : $department['name_en']) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-4"><label class="form-label" for="member-status-<?= e($suffix) ?>"><?= e(__('executive.status')) ?></label>
    <select class="form-select" id="member-status-<?= e($suffix) ?>" name="status">
      <?php foreach (['active', 'suspended', 'ended'] as $status): ?><option value="<?= e($status) ?>" <?= ($membership === null ? $status === 'active' : $fieldValue('status') === $status) ? 'selected' : '' ?>><?= e(__('executive.membership_status.' . $status)) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-3"><label class="form-label" for="member-start-<?= e($suffix) ?>"><?= e(__('executive.start_date')) ?></label><input class="form-control" type="date" id="member-start-<?= e($suffix) ?>" name="starts_on" value="<?= e($fieldValue('starts_on', date('Y-m-d'))) ?>" required></div>
  <div class="col-md-3"><label class="form-label" for="member-end-<?= e($suffix) ?>"><?= e(__('executive.config.end_date')) ?></label><input class="form-control" type="date" id="member-end-<?= e($suffix) ?>" name="ends_on" value="<?= e($fieldValue('ends_on')) ?>"></div>
  <div class="col-md-6"><label class="form-label" for="member-notes-<?= e($suffix) ?>"><?= e(__('executive.notes')) ?></label><input class="form-control" id="member-notes-<?= e($suffix) ?>" name="notes" maxlength="1000" value="<?= e($fieldValue('notes')) ?>"></div>
