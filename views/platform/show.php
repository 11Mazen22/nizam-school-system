<?php
/**
 * One school: its identity, its entitlement to each platform module, and the
 * operator actions that are safe to take without touching school records.
 *
 * Module state is read through ModuleManager::forSchool(), so the switch shown
 * here is exactly the state ModuleGateMiddleware enforces at the route.
 *
 * @var array $school @var array $modules @var array $audit
 */
use App\Middleware\CsrfMiddleware;
use App\Services\ModuleManager;

$pageTitle = currentLocale() === 'ar' ? (string) $school['name_ar'] : (string) $school['name'];
$activeNav = 'platform';
$status = (string) $school['status'];
ob_start(); ?>
<p class="n-hero-sub">
  <?= e(currentLocale() === 'ar' ? (string) $school['name'] : (string) $school['name_ar']) ?>
  <span class="mx-2" aria-hidden="true">·</span>
  <span class="font-monospace" dir="ltr"><?= e((string) ($school['slug'] ?? '')) ?></span>
</p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a class="btn btn-outline-secondary" href="/platform"><?= icon('chevron-left', 'me-1 n-flip-rtl') ?><?= e(__('platform.back')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('building') ?><span class="fw-semibold"><?= e(__('platform.identity')) ?></span>
        <span class="badge ms-auto <?= $status === 'active' ? 'text-bg-success' : ($status === 'suspended' ? 'text-bg-danger' : 'text-bg-warning') ?>">
          <?= e(__('platform.status_' . $status)) ?>
        </span>
      </div>
      <div class="card-body">
        <dl class="row mb-0 small">
          <dt class="col-sm-4 text-muted"><?= e(__('platform.name_en')) ?></dt>
          <dd class="col-sm-8"><?= e((string) $school['name']) ?></dd>
          <dt class="col-sm-4 text-muted"><?= e(__('platform.name_ar')) ?></dt>
          <dd class="col-sm-8" dir="rtl"><?= e((string) $school['name_ar']) ?></dd>
          <dt class="col-sm-4 text-muted"><?= e(__('platform.slug')) ?></dt>
          <dd class="col-sm-8 font-monospace" dir="ltr"><?= e((string) ($school['slug'] ?? '—')) ?></dd>
          <dt class="col-sm-4 text-muted"><?= e(__('platform.locale')) ?></dt>
          <dd class="col-sm-8" dir="ltr"><?= e((string) ($school['default_locale'] ?? 'ar')) ?></dd>
          <dt class="col-sm-4 text-muted"><?= e(__('platform.currency')) ?></dt>
          <dd class="col-sm-8" dir="ltr"><?= e((string) ($school['currency'] ?? 'EGP')) ?></dd>
          <dt class="col-sm-4 text-muted"><?= e(__('platform.registered')) ?></dt>
          <dd class="col-sm-8" dir="ltr"><?= e((string) ($school['created_at'] ?? '')) ?></dd>
          <dt class="col-sm-4 text-muted"><?= e(__('platform.provisioned')) ?></dt>
          <dd class="col-sm-8" dir="ltr"><?= e((string) ($school['provisioned_at'] ?? '—')) ?></dd>
        </dl>

        <hr class="my-4">
        <details>
          <summary class="fw-semibold small" role="button"><?= icon('edit', 'me-1') ?><?= e(__('platform.edit_identity')) ?></summary>
          <form method="post" action="/platform/schools/<?= (int) $school['id'] ?>" class="row g-2 mt-2">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-6">
              <label class="form-label small" for="school-name"><?= e(__('platform.name_en')) ?></label>
              <input class="form-control form-control-sm" id="school-name" name="name"
                     value="<?= e((string) $school['name']) ?>" required maxlength="150">
            </div>
            <div class="col-md-6">
              <label class="form-label small" for="school-name-ar"><?= e(__('platform.name_ar')) ?></label>
              <input class="form-control form-control-sm" id="school-name-ar" name="name_ar" dir="rtl"
                     value="<?= e((string) $school['name_ar']) ?>" required maxlength="150">
            </div>
            <div class="col-md-6">
              <label class="form-label small" for="school-slug"><?= e(__('platform.slug')) ?></label>
              <input class="form-control form-control-sm font-monospace" id="school-slug" name="slug" dir="ltr"
                     value="<?= e((string) ($school['slug'] ?? '')) ?>" required maxlength="80">
            </div>
            <div class="col-md-4">
              <label class="form-label small" for="school-locale"><?= e(__('platform.locale')) ?></label>
              <select class="form-select form-select-sm" id="school-locale" name="default_locale">
                <?php foreach (['ar', 'en'] as $locale): ?>
                  <option value="<?= e($locale) ?>" <?= (string) ($school['default_locale'] ?? 'ar') === $locale ? 'selected' : '' ?>><?= e(strtoupper($locale)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
              <button class="btn btn-sm btn-primary w-100" type="submit"><?= e(__('common.save')) ?></button>
            </div>
          </form>
        </details>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('shield-check') ?><span class="fw-semibold"><?= e(__('platform.school_status')) ?></span></div>
      <div class="card-body">
        <p class="small text-muted"><?= e(__('platform.suspend_hint')) ?></p>
        <?php if ($status === 'active'): ?>
          <form method="post" action="/platform/schools/<?= (int) $school['id'] ?>/status"
                data-confirm="<?= e(__('platform.suspend_confirm')) ?>">
            <?= CsrfMiddleware::field() ?>
            <input type="hidden" name="status" value="suspended">
            <button class="btn btn-outline-danger w-100" type="submit"><?= icon('user-x', 'me-1') ?><?= e(__('platform.suspend')) ?></button>
          </form>
        <?php else: ?>
          <form method="post" action="/platform/schools/<?= (int) $school['id'] ?>/status">
            <?= CsrfMiddleware::field() ?>
            <input type="hidden" name="status" value="active">
            <button class="btn btn-outline-success w-100" type="submit"><?= icon('check-circle', 'me-1') ?><?= e(__('platform.activate')) ?></button>
          </form>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<section class="card mb-4" aria-labelledby="platform-modules-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('puzzle') ?><span id="platform-modules-title" class="fw-semibold"><?= e(__('platform.modules')) ?></span>
    <span class="small text-muted ms-auto"><?= e(__('platform.modules_hint')) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th><?= e(__('platform.module')) ?></th>
          <th><?= e(__('platform.depends_on')) ?></th>
          <th class="text-end"><?= e(__('platform.state')) ?></th>
          <th class="text-end"><?= e(__('common.action')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($modules as $module): ?>
        <?php
        $key = (string) $module['module_key'];
        $enabled = dbBool($module['is_enabled']);
        $core = dbBool($module['is_core']);
        $deps = ModuleManager::DEPENDENCIES[$key] ?? [];
        ?>
        <tr>
          <td>
            <span class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $module['name_ar'] : (string) $module['name_en']) ?></span>
            <?php if ($core): ?><span class="badge text-bg-light border ms-1"><?= e(__('platform.core')) ?></span><?php endif; ?>
            <div class="small text-muted font-monospace" dir="ltr"><?= e($key) ?></div>
          </td>
          <td class="small text-muted font-monospace" dir="ltr"><?= e($deps === [] ? '—' : implode(', ', $deps)) ?></td>
          <td class="text-end">
            <span class="badge <?= $enabled ? 'text-bg-success' : 'text-bg-secondary' ?>">
              <?= e($enabled ? __('platform.enabled') : __('platform.disabled')) ?>
            </span>
          </td>
          <td class="text-end">
            <?php if ($core): ?>
              <span class="small text-muted"><?= e(__('platform.always_on')) ?></span>
            <?php else: ?>
              <form method="post" action="/platform/schools/<?= (int) $school['id'] ?>/modules/<?= e($key) ?>" class="d-inline">
                <?= CsrfMiddleware::field() ?>
                <input type="hidden" name="enable" value="<?= $enabled ? '0' : '1' ?>">
                <button class="btn btn-sm <?= $enabled ? 'btn-outline-secondary' : 'btn-outline-primary' ?>" type="submit">
                  <?= e($enabled ? __('platform.disable') : __('platform.enable')) ?>
                </button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="card">
  <div class="card-header d-flex align-items-center gap-2"><?= icon('activity') ?><span class="fw-semibold"><?= e(__('platform.audit')) ?></span></div>
  <?php if ($audit === []): ?>
    <div class="card-body"><p class="text-muted small mb-0"><?= e(__('platform.no_audit')) ?></p></div>
  <?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($audit as $event): ?>
        <?php if ($event['school_id'] !== null && (int) $event['school_id'] !== (int) $school['id']) { continue; } ?>
        <div class="list-group-item d-flex flex-wrap justify-content-between gap-2">
          <div>
            <span class="badge text-bg-light border font-monospace" dir="ltr"><?= e((string) $event['action']) ?></span>
            <span class="small ms-2"><?= e((string) ($event['detail'] ?? '')) ?></span>
          </div>
          <div class="small text-muted">
            <span><?= e((string) ($event['actor_name'] ?? __('platform.system'))) ?></span>
            <span dir="ltr" class="ms-2"><?= e((string) $event['happened_at']) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
