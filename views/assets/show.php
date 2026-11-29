<?php
/**
 * One asset: identity, location, custody, its repair history and — for holders
 * of assets.manage — the edit and retirement actions.
 *
 * @var array<string,mixed> $asset
 * @var list<array<string,mixed>> $requests
 * @var list<array<string,mixed>> $rooms @var list<array<string,mixed>> $users
 * @var list<string> $categories @var list<string> $conditions
 * @var bool $canManage @var bool $canMaintain @var bool $retired
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $asset['name'];
$activeNav = 'assets';
$pageSubtitle = (string) $asset['asset_code'];

ob_start(); ?>
<a href="/assets" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('assets.back_to_register')) ?></span>
</a>
<?php if ($canMaintain && !$retired): ?>
  <a href="/maintenance/create?asset_id=<?= (int) $asset['id'] ?>" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('settings') ?><span><?= e(__('maintenance.report')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['in_service' => 'success', 'in_repair' => 'warning', 'retired' => 'secondary', 'disposed' => 'dark'];
$conditionTone = ['new' => 'success', 'good' => 'success', 'fair' => 'warning', 'poor' => 'danger', 'unserviceable' => 'dark'];
$requestTone = ['reported' => 'info', 'assigned' => 'warning', 'in_progress' => 'primary', 'resolved' => 'success', 'verified' => 'success', 'cancelled' => 'secondary'];
?>

<div class="row g-4">
  <div class="col-12 col-lg-4">
    <div class="card card-body mb-4">
      <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
          <div class="h4 mb-1"><?= e((string) $asset['name']) ?></div>
          <div class="text-muted" dir="ltr"><?= e((string) $asset['asset_code']) ?></div>
        </div>
        <span class="badge text-bg-<?= e($statusTone[$asset['status']] ?? 'secondary') ?>"><?= e(__('assets.status.' . $asset['status'])) ?></span>
      </div>

      <dl class="row small mb-0">
        <dt class="col-5"><?= e(__('assets.category')) ?></dt>
        <dd class="col-7"><?= e(__('assets.category.' . $asset['category'])) ?></dd>

        <dt class="col-5"><?= e(__('assets.condition')) ?></dt>
        <dd class="col-7"><span class="badge text-bg-<?= e($conditionTone[$asset['condition_state']] ?? 'secondary') ?>"><?= e(__('assets.condition.' . $asset['condition_state'])) ?></span></dd>

        <dt class="col-5"><?= e(__('assets.serial_no')) ?></dt>
        <dd class="col-7" dir="ltr"><?= e((string) ($asset['serial_no'] ?? '—')) ?></dd>

        <dt class="col-5"><?= e(__('assets.location')) ?></dt>
        <dd class="col-7">
          <?php if (!empty($asset['room_code'])): ?>
            <?= e((string) $asset['room_code']) ?> — <?= e((string) (currentLocale() === 'ar' ? $asset['room_name_ar'] : $asset['room_name_en'])) ?>
          <?php else: ?>—<?php endif; ?>
        </dd>

        <dt class="col-5"><?= e(__('assets.custodian')) ?></dt>
        <dd class="col-7"><?= e((string) ($asset['custodian_name'] ?? '—')) ?></dd>

        <dt class="col-5"><?= e(__('assets.purchase_date')) ?></dt>
        <dd class="col-7" dir="ltr"><?= e((string) ($asset['purchase_date'] ?? '—')) ?></dd>

        <dt class="col-5"><?= e(__('assets.purchase_cost')) ?></dt>
        <dd class="col-7" dir="ltr"><?= $asset['purchase_cost'] !== null ? e(number_format((float) $asset['purchase_cost'], 2)) : '—' ?></dd>

        <dt class="col-5"><?= e(__('assets.registered_by')) ?></dt>
        <dd class="col-7"><?= e((string) ($asset['creator_name'] ?? '—')) ?></dd>
      </dl>

      <?php if (!empty($asset['notes'])): ?>
        <hr>
        <p class="small mb-0"><?= nl2br(e((string) $asset['notes'])) ?></p>
      <?php endif; ?>
    </div>

    <?php if ($retired): ?>
      <div class="card card-body mb-4">
        <h2 class="h6"><?= e(__('assets.retirement')) ?></h2>
        <p class="small mb-1"><?= e(__('assets.retired_at')) ?>: <span dir="ltr"><?= e((string) ($asset['retired_at'] ?? '—')) ?></span></p>
        <p class="small mb-0"><?= e((string) ($asset['retire_reason'] ?? '')) ?></p>
      </div>
    <?php elseif ($canManage): ?>
      <div class="card card-body mb-4 border-danger-subtle">
        <h2 class="h6 text-danger"><?= e(__('assets.retire_title')) ?></h2>
        <p class="small text-muted"><?= e(__('assets.retire_help')) ?></p>
        <form method="post" action="/assets/<?= (int) $asset['id'] ?>/retire" class="d-flex flex-column gap-2">
          <?= CsrfMiddleware::field() ?>
          <label class="form-label small" for="retire_reason"><?= e(__('assets.retire_reason')) ?></label>
          <textarea class="form-control" id="retire_reason" name="retire_reason" rows="2" maxlength="500" required></textarea>
          <button type="submit" class="btn btn-outline-danger btn-sm align-self-start"><?= e(__('assets.retire')) ?></button>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <div class="col-12 col-lg-8">
    <?php if ($canManage && !$retired): ?>
      <div class="card card-body mb-4">
        <h2 class="h6 mb-3"><?= e(__('assets.edit_asset')) ?></h2>
        <form method="post" action="/assets/<?= (int) $asset['id'] ?>" class="row g-3">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12 col-md-8">
            <label class="form-label" for="name"><?= e(__('assets.name')) ?></label>
            <input class="form-control" id="name" name="name" maxlength="150" required value="<?= e((string) $asset['name']) ?>">
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="category"><?= e(__('assets.category')) ?></label>
            <select class="form-select" id="category" name="category">
              <?php foreach ($categories as $category): ?>
                <option value="<?= e($category) ?>" <?= $asset['category'] === $category ? 'selected' : '' ?>><?= e(__('assets.category.' . $category)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="serial_no"><?= e(__('assets.serial_no')) ?></label>
            <input class="form-control" id="serial_no" name="serial_no" maxlength="80" dir="ltr" value="<?= e((string) ($asset['serial_no'] ?? '')) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="condition_state"><?= e(__('assets.condition')) ?></label>
            <select class="form-select" id="condition_state" name="condition_state">
              <?php foreach ($conditions as $condition): ?>
                <option value="<?= e($condition) ?>" <?= $asset['condition_state'] === $condition ? 'selected' : '' ?>><?= e(__('assets.condition.' . $condition)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="room_id"><?= e(__('assets.location')) ?></label>
            <select class="form-select" id="room_id" name="room_id">
              <option value=""><?= e(__('assets.no_location')) ?></option>
              <?php foreach ($rooms as $room): ?>
                <option value="<?= (int) $room['id'] ?>" <?= (int) ($asset['room_id'] ?? 0) === (int) $room['id'] ? 'selected' : '' ?>>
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
                <option value="<?= (int) $user['id'] ?>" <?= (int) ($asset['custodian_user_id'] ?? 0) === (int) $user['id'] ? 'selected' : '' ?>><?= e((string) $user['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="purchase_date"><?= e(__('assets.purchase_date')) ?></label>
            <input class="form-control" id="purchase_date" name="purchase_date" type="date" dir="ltr" value="<?= e((string) ($asset['purchase_date'] ?? '')) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="purchase_cost"><?= e(__('assets.purchase_cost')) ?></label>
            <input class="form-control" id="purchase_cost" name="purchase_cost" type="number" min="0" step="0.01" dir="ltr" value="<?= e($asset['purchase_cost'] !== null ? (string) $asset['purchase_cost'] : '') ?>">
          </div>
          <div class="col-12">
            <label class="form-label" for="notes"><?= e(__('assets.notes')) ?></label>
            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="1000"><?= e((string) ($asset['notes'] ?? '')) ?></textarea>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary"><?= e(__('common.save')) ?></button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 mb-0"><?= e(__('assets.repair_history')) ?></h2>
        <?php if ($canMaintain && !$retired): ?>
          <a href="/maintenance/create?asset_id=<?= (int) $asset['id'] ?>" class="btn btn-sm btn-outline-primary"><?= e(__('maintenance.report')) ?></a>
        <?php endif; ?>
      </div>

      <?php if ($requests === []): ?>
        <p class="text-muted small mb-0"><?= e(__('assets.no_repairs')) ?></p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th scope="col"><?= e(__('maintenance.reference')) ?></th>
                <th scope="col"><?= e(__('maintenance.problem')) ?></th>
                <th scope="col"><?= e(__('maintenance.priority')) ?></th>
                <th scope="col"><?= e(__('common.status')) ?></th>
                <th scope="col" class="text-end" aria-label="<?= e(__('common.actions')) ?>"></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($requests as $request): ?>
                <tr>
                  <td dir="ltr"><?= e((string) $request['reference']) ?></td>
                  <td><?= e((string) $request['problem']) ?></td>
                  <td><span class="badge text-bg-<?= $request['priority'] === 'urgent' ? 'danger' : ($request['priority'] === 'high' ? 'warning' : 'secondary') ?>"><?= e(__('maintenance.priority.' . $request['priority'])) ?></span></td>
                  <td><span class="badge text-bg-<?= e($requestTone[$request['status']] ?? 'secondary') ?>"><?= e(__('maintenance.status.' . $request['status'])) ?></span></td>
                  <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/maintenance/<?= (int) $request['id'] ?>"><?= e(__('common.view')) ?></a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
