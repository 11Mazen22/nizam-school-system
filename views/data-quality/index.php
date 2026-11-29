<?php
/**
 * Data quality and duplicate-person report (REQ-6.4).
 *
 * @var list<array<string,mixed>> $issues
 * @var array{students:list<array<string,mixed>>,guardians:list<array<string,mixed>>,teachers:list<array<string,mixed>>,users:list<array<string,mixed>>,total:int} $duplicates
 */
$pageTitle = __('data_quality.title');
$activeNav = 'data-quality';
$pageSubtitle = __('data_quality.subtitle');
require dirname(__DIR__) . '/layout/start.php';

$kinds = [
    'students' => ['title' => __('data_quality.students'), 'url' => '/students/', 'name' => 'full_name', 'code' => 'code'],
    'guardians' => ['title' => __('data_quality.guardians'), 'url' => '/guardians/', 'name' => 'full_name', 'code' => null],
    'teachers' => ['title' => __('data_quality.teachers'), 'url' => '/teachers/', 'name' => 'full_name', 'code' => 'code'],
    'users' => ['title' => __('data_quality.users'), 'url' => null, 'name' => 'full_name', 'code' => 'code'],
];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-4">
    <div class="card stat-card <?= $issues === [] ? 'stat-teal' : 'stat-amber' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= count($issues) ?></div>
      <div class="text-muted small"><?= e(__('data_quality.open_issues')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-4">
    <div class="card stat-card <?= (int) $duplicates['total'] === 0 ? 'stat-teal' : 'stat-amber' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $duplicates['total'] ?></div>
      <div class="text-muted small"><?= e(__('data_quality.duplicate_groups')) ?></div>
    </div></div>
  </div>
  <div class="col-12 col-lg-4">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= count(array_filter($issues, static fn (array $i): bool => ($i['severity'] ?? '') === 'high')) ?></div>
      <div class="text-muted small"><?= e(__('data_quality.high_severity')) ?></div>
    </div></div>
  </div>
</div>

<div class="n-settings-card mb-4">
  <div class="n-settings-card-head">
    <h2><?= e(__('data_quality.issues_title')) ?></h2>
    <p><?= e(__('data_quality.issues_subtitle')) ?></p>
  </div>
  <div class="n-settings-card-body">
    <?php if ($issues === []): ?>
      <p class="text-body-secondary mb-0"><?= e(__('quality.all_good')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th><?= e(__('data_quality.issue')) ?></th>
              <th><?= e(__('data_quality.severity')) ?></th>
              <th><?= e(__('data_quality.evidence')) ?></th>
              <th class="text-end"><?= e(__('common.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($issues as $issue): ?>
              <tr>
                <td class="fw-semibold"><?= e(__((string) $issue['title_key'])) ?></td>
                <td>
                  <span class="badge <?= ($issue['severity'] ?? '') === 'high' ? 'text-bg-danger' : ((($issue['severity'] ?? '') === 'medium') ? 'text-bg-warning' : 'text-bg-secondary') ?>">
                    <?= e(__('data_quality.severity.' . (string) ($issue['severity'] ?? 'low'))) ?>
                  </span>
                </td>
                <td class="small text-body-secondary"><?= e((string) $issue['description']) ?></td>
                <td class="text-end">
                  <a class="btn btn-sm btn-outline-primary" href="<?= e((string) $issue['action_url']) ?>"><?= e(__((string) $issue['action_label_key'])) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="n-settings-card">
  <div class="n-settings-card-head">
    <h2><?= e(__('data_quality.duplicates_title')) ?></h2>
    <p><?= e(__('data_quality.duplicates_subtitle')) ?></p>
  </div>
  <div class="n-settings-card-body">
    <?php if ((int) $duplicates['total'] === 0): ?>
      <p class="text-body-secondary mb-0"><?= e(__('data_quality.duplicates_empty')) ?></p>
    <?php endif; ?>

    <?php foreach ($kinds as $kind => $meta): ?>
      <?php if (($duplicates[$kind] ?? []) === []): ?>
        <?php continue; ?>
      <?php endif; ?>
      <h3 class="h6 mt-4"><?= e($meta['title']) ?> <span class="badge text-bg-warning"><?= count($duplicates[$kind]) ?></span></h3>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th><?= e(__('data_quality.person')) ?></th>
              <th><?= e(__('data_quality.identifier')) ?></th>
              <th><?= e(__('data_quality.birth_date')) ?></th>
              <th><?= e(__('data_quality.matched_on')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($duplicates[$kind] as $group): ?>
              <?php $rowspan = count($group['members']); $first = true; ?>
              <?php foreach ($group['members'] as $member): ?>
                <tr>
                  <td>
                    <?php if ($meta['url'] !== null): ?>
                      <a href="<?= e($meta['url'] . (int) $member['id']) ?>"><?= e((string) $member[$meta['name']]) ?></a>
                    <?php else: ?>
                      <?= e((string) $member[$meta['name']]) ?>
                    <?php endif; ?>
                  </td>
                  <td class="font-monospace small" dir="ltr"><?= e((string) ($member[$meta['code']] ?? $member['phone'] ?? $member['email'] ?? '')) ?></td>
                  <td class="font-monospace small" dir="ltr"><?= e((string) ($member['date_of_birth'] ?? '—')) ?></td>
                  <?php if ($first): ?>
                    <td rowspan="<?= (int) $rowspan ?>" class="small">
                      <?php foreach ($group['reasons'] as $reason): ?>
                        <span class="badge text-bg-light border me-1"><?= e(__('data_quality.reason.' . $reason)) ?></span>
                      <?php endforeach; ?>
                    </td>
                    <?php $first = false; ?>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
