<?php
/**
 * The organisation drawn as a tree: departments nested by parent, each with
 * the people currently appointed into it.
 *
 * Departments and memberships were previously only listed as flat tables, so
 * nobody could see who reports where. This is a read-only rendering of data
 * already on the page; every change is still made through the forms below.
 *
 * @var array<string,mixed> $chart result of ExecutiveRepository::organisationChart()
 */
$renderNode = static function (array $node) use (&$renderNode): void {
    $name = currentLocale() === 'ar' ? $node['name_ar'] : $node['name_en'];
    $people = $node['people'] ?? [];
    $children = $node['children'] ?? [];
    ?>
  <li class="n-org-node">
    <div class="n-org-card<?= $node['is_active'] ? '' : ' is-inactive' ?>">
      <div class="n-org-card-head">
        <?= icon('building') ?>
        <span class="n-org-name"><?= e($name) ?></span>
        <span class="badge text-bg-light border ms-auto" dir="ltr"><?= e($node['code']) ?></span>
      </div>
      <?php if (!$node['is_active']): ?>
        <p class="n-org-meta mb-0"><?= e(__('executive.chart.inactive')) ?></p>
      <?php endif; ?>
      <?php if ($people === []): ?>
        <p class="n-org-meta mb-0"><?= e(__('executive.chart.no_people')) ?></p>
      <?php else: ?>
        <ul class="n-org-people">
          <?php foreach ($people as $person): ?>
            <?php $personName = (string) ($person['user_name'] ?? $person['teacher_name'] ?? ''); ?>
            <li>
              <?= icon('user') ?>
              <span><?= e($personName !== '' ? $personName : __('executive.chart.unnamed')) ?></span>
              <span class="n-org-role"><?= e(currentLocale() === 'ar' ? $person['position_name_ar'] : $person['position_name_en']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <?php if ($children !== []): ?>
      <ul class="n-org-children">
        <?php foreach ($children as $child): ?>
          <?php $renderNode($child); ?>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </li>
  <?php
};
?>
<section class="card mb-3" id="chart" aria-labelledby="chart-title">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <?= icon('layers') ?>
    <span id="chart-title" class="fw-semibold"><?= e(__('executive.chart.title')) ?></span>
    <span class="badge text-bg-light border" dir="ltr"><?= (int) $chart['total_departments'] ?></span>
    <span class="small text-muted ms-auto"><?= e(__('executive.chart.people_count', ['count' => (string) (int) $chart['total_people']])) ?></span>
  </div>
  <div class="card-body">
    <p class="small text-muted"><?= e(__('executive.chart.hint')) ?></p>

    <?php if ($chart['roots'] === []): ?>
      <p class="text-muted mb-0"><?= e(__('executive.chart.empty')) ?></p>
    <?php else: ?>
      <div class="n-org-chart">
        <ul class="n-org-tree">
          <?php foreach ($chart['roots'] as $root): ?>
            <?php $renderNode($root); ?>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if ($chart['unassigned'] !== []): ?>
      <div class="n-org-unassigned mt-3">
        <p class="n-org-card-head mb-1">
          <?= icon('user') ?>
          <span class="n-org-name"><?= e(__('executive.chart.unassigned')) ?></span>
          <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($chart['unassigned']) ?></span>
        </p>
        <p class="n-org-meta mb-1"><?= e(__('executive.chart.unassigned_hint')) ?></p>
        <ul class="n-org-people">
          <?php foreach ($chart['unassigned'] as $person): ?>
            <?php $personName = (string) ($person['user_name'] ?? $person['teacher_name'] ?? ''); ?>
            <li>
              <?= icon('user') ?>
              <span><?= e($personName !== '' ? $personName : __('executive.chart.unnamed')) ?></span>
              <span class="n-org-role"><?= e(currentLocale() === 'ar' ? $person['position_name_ar'] : $person['position_name_en']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</section>
