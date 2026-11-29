<?php
/**
 * Metric catalogue (REQ-21.1 / REQ-21.2 / REQ-21.3).
 *
 * @var list<array<string,mixed>> $rows
 */
$pageTitle = __('metrics.title');
$activeNav = 'metrics';
$pageSubtitle = __('metrics.subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="n-settings-card">
  <div class="n-settings-card-head">
    <h2><?= e(__('metrics.catalogue_title')) ?></h2>
    <p><?= e(__('metrics.catalogue_subtitle')) ?></p>
  </div>
  <div class="n-settings-card-body">
    <?php if ($rows === []): ?>
      <p class="text-body-secondary mb-0"><?= e(__('metrics.empty')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th><?= e(__('metrics.metric')) ?></th>
              <th><?= e(__('metrics.value')) ?></th>
              <th><?= e(__('metrics.definition')) ?></th>
              <th><?= e(__('metrics.source')) ?></th>
              <th><?= e(__('metrics.owner')) ?></th>
              <th class="text-end"><?= e(__('metrics.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <tr>
                <td class="fw-semibold"><?= e(__((string) $row['label_key'])) ?></td>
                <td dir="ltr" class="font-monospace">
                  <?= e(is_float($row['value']) ? number_format((float) $row['value'], 2) : (string) (int) $row['value']) ?>
                </td>
                <td class="small">
                  <div><?= e(__((string) $row['definition_key'])) ?></div>
                  <div class="text-body-secondary"><?= e(__((string) $row['formula_key'])) ?></div>
                </td>
                <td class="small font-monospace" dir="ltr"><?= e((string) $row['source']) ?></td>
                <td class="small"><?= e(__((string) $row['owner_key'])) ?></td>
                <td class="text-end">
                  <a class="btn btn-sm btn-outline-primary" href="<?= e((string) $row['action_url']) ?>"><?= e(__((string) $row['action_key'])) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="small text-body-secondary mb-0 mt-3"><?= e(__('metrics.permission_note')) ?></p>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
