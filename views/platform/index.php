<?php
/**
 * Platform console: every school on this installation.
 *
 * Counts come from PlatformService::schools(), which reads the tenant rows
 * themselves. A school card never shows a cached figure.
 *
 * @var array $schools @var array $statistics @var array $audit
 */
$pageTitle = __('platform.title');
$activeNav = 'platform';
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('platform.subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a class="btn btn-primary" href="/platform/schools/create"><?= icon('plus', 'me-1') ?><?= e(__('platform.register_school')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row row-cols-2 row-cols-lg-5 g-3 mb-4">
  <?php foreach ([
      ['label' => __('platform.schools'), 'value' => $statistics['schools']],
      ['label' => __('platform.active_schools'), 'value' => $statistics['active_schools']],
      ['label' => __('platform.students'), 'value' => $statistics['students']],
      ['label' => __('platform.teachers'), 'value' => $statistics['teachers']],
      ['label' => __('platform.accounts'), 'value' => $statistics['accounts']],
  ] as $stat): ?>
    <div class="col">
      <div class="card h-100"><div class="card-body">
        <div class="text-muted small"><?= e($stat['label']) ?></div>
        <div class="fs-3 fw-bold" dir="ltr"><?= (int) $stat['value'] ?></div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>

<section class="card mb-4" aria-labelledby="platform-schools-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('building') ?><span id="platform-schools-title" class="fw-semibold"><?= e(__('platform.schools')) ?></span>
  </div>
  <?php if ($schools === []): ?>
    <div class="card-body n-empty py-5">
      <div class="n-empty-icon"><?= icon('building') ?></div>
      <p class="fw-semibold mb-1"><?= e(__('platform.no_schools')) ?></p>
      <p class="text-muted small mb-0"><?= e(__('platform.no_schools_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th><?= e(__('platform.school')) ?></th>
            <th><?= e(__('platform.slug')) ?></th>
            <th><?= e(__('platform.status')) ?></th>
            <th class="text-end"><?= e(__('platform.students')) ?></th>
            <th class="text-end"><?= e(__('platform.teachers')) ?></th>
            <th class="text-end"><?= e(__('platform.accounts')) ?></th>
            <th class="text-end"><?= e(__('common.actions')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($schools as $school): ?>
            <?php $status = (string) $school['status']; ?>
            <tr>
              <td>
                <a class="fw-semibold text-decoration-none" href="/platform/schools/<?= (int) $school['id'] ?>">
                  <?= e(currentLocale() === 'ar' ? (string) $school['name_ar'] : (string) $school['name']) ?>
                </a>
                <div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) $school['name'] : (string) $school['name_ar']) ?></div>
              </td>
              <td dir="ltr" class="font-monospace small"><?= e((string) ($school['slug'] ?? '—')) ?></td>
              <td>
                <span class="badge <?= $status === 'active' ? 'text-bg-success' : ($status === 'suspended' ? 'text-bg-danger' : 'text-bg-warning') ?>">
                  <?= e(__('platform.status_' . $status)) ?>
                </span>
              </td>
              <td class="text-end" dir="ltr"><?= (int) $school['students'] ?></td>
              <td class="text-end" dir="ltr"><?= (int) $school['teachers'] ?></td>
              <td class="text-end" dir="ltr"><?= (int) $school['accounts'] ?></td>
              <td class="text-end">
                <a class="btn btn-sm btn-outline-primary" href="/platform/schools/<?= (int) $school['id'] ?>">
                  <?= e(__('platform.open')) ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="card" aria-labelledby="platform-audit-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('activity') ?><span id="platform-audit-title" class="fw-semibold"><?= e(__('platform.audit')) ?></span>
  </div>
  <?php if ($audit === []): ?>
    <div class="card-body"><p class="text-muted small mb-0"><?= e(__('platform.no_audit')) ?></p></div>
  <?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($audit as $event): ?>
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
