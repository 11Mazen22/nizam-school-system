<?php
/**
 * NIZAM — personal mission center.
 *
 * Every row is projected by MissionService from the record that owns it; this
 * view only renders. It never computes a count, invents a deadline or shows a
 * destination the account cannot open. Grouping, badges and the summary are
 * read straight from the mission contract.
 *
 * @var list<array<string,mixed>> $missions
 * @var array{open:int,overdue:int,high:int,upcoming:int,partial:int} $summary
 * @var array<string,int> $byRole
 * @var list<string> $failed
 * @var bool $partial
 * @var ?int $yearId
 */
$pageTitle = __('missions.title');
$activeNav = 'missions';

$renderMission = static function (array $mission): void {
    $status = (string) ($mission['status'] ?? 'action_required');
    $priority = (string) ($mission['priority'] ?? 'normal');

    $badgeClass = 'text-bg-light border';
    $badgeLabel = __('missions.status.' . $status);
    if ($mission['overdue'] === true) {
        $badgeClass = 'text-bg-danger';
        $badgeLabel = __('missions.status.overdue');
    } elseif ($priority === 'critical') {
        $badgeClass = 'text-bg-danger';
        $badgeLabel = __('missions.priority.critical');
    } elseif ($status === 'due_soon') {
        $badgeClass = 'text-bg-warning';
    } elseif ($priority === 'high') {
        $badgeClass = 'text-bg-warning';
        $badgeLabel = __('missions.priority.high');
    }
    ?>
    <article class="card<?= $mission['overdue'] ? ' border-danger-subtle' : '' ?>" role="listitem">
      <div class="card-body d-flex flex-column flex-md-row align-items-md-start gap-3">
        <span class="badge text-bg-light border d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:36px;height:36px;" aria-hidden="true">
          <?= icon((string) $mission['icon']) ?>
        </span>
        <div class="flex-grow-1 min-w-0">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h3 class="h6 mb-0"><?= e((string) $mission['title']) ?></h3>
            <span class="badge <?= e($badgeClass) ?>"><?= e($badgeLabel) ?></span>
          </div>
          <p class="text-muted small mb-2"><?= e((string) $mission['description']) ?></p>
          <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
            <span class="badge text-bg-light border"><?= e(__('missions.source.' . (string) $mission['source'])) ?></span>
            <span><?= e(__('missions.role_label')) ?>: <?= e(__('missions.role.' . (string) $mission['role'])) ?></span>
            <?php if ($mission['due'] !== null && $mission['due'] !== ''): ?>
              <span><?= e(__('missions.due')) ?>: <span dir="ltr"><?= e((string) $mission['due']) ?></span></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="flex-shrink-0">
          <a class="btn btn-sm btn-primary" href="<?= e((string) $mission['url']) ?>">
            <?= e((string) $mission['action']) ?><span class="visually-hidden"> — <?= e((string) $mission['title']) ?></span>
            <?= icon('arrow-forward', 'n-icon-sm n-flip-rtl ms-1') ?>
          </a>
        </div>
      </div>
    </article>
    <?php
};

$groups = [
    [
        'heading' => __('missions.section_overdue'),
        'rows' => array_values(array_filter($missions, static fn (array $m): bool => $m['overdue'] === true)),
    ],
    [
        'heading' => __('missions.section_soon'),
        'rows' => array_values(array_filter(
            $missions,
            static fn (array $m): bool => $m['overdue'] !== true && $m['status'] === 'due_soon'
        )),
    ],
    [
        'heading' => __('missions.section_other'),
        'rows' => array_values(array_filter(
            $missions,
            static fn (array $m): bool => $m['overdue'] !== true && $m['status'] !== 'due_soon'
        )),
    ],
];

ob_start(); ?>
<p class="n-hero-sub"><?= e(__('missions.subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a class="btn btn-outline-secondary btn-sm" href="/portal"><?= icon('grid', 'n-icon-sm me-1') ?><?= e(__('nav.workspaces')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($partial): ?>
  <div class="alert alert-warning d-flex gap-2" role="alert">
    <?= icon('alert-triangle', 'mt-1 flex-shrink-0') ?>
    <div>
      <div class="fw-semibold"><?= e(__('missions.partial_title')) ?></div>
      <div class="small"><?= e(__('missions.partial_body', [
          'sources' => implode(', ', array_map(
              static fn (string $key): string => match ($key) {
                  'student' => __('missions.role.student'),
                  'teacher' => __('missions.role.teacher'),
                  'guardian' => __('missions.role.guardian'),
                  default => __('missions.role.administrator'),
              },
              $failed
          )),
      ])) ?></div>
    </div>
  </div>
<?php endif; ?>

<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
  <div class="col">
    <div class="card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="badge text-bg-light border d-inline-flex align-items-center justify-content-center" style="width:36px;height:36px;" aria-hidden="true"><?= icon('clipboard-check') ?></span>
      <div><div class="fs-4 fw-semibold" dir="ltr"><?= (int) $summary['open'] ?></div><div class="small text-muted"><?= e(__('missions.summary_open')) ?></div></div>
    </div></div>
  </div>
  <div class="col">
    <div class="card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="badge text-bg-light border d-inline-flex align-items-center justify-content-center" style="width:36px;height:36px;" aria-hidden="true"><?= icon('alert-triangle') ?></span>
      <div><div class="fs-4 fw-semibold" dir="ltr"><?= (int) $summary['overdue'] ?></div><div class="small text-muted"><?= e(__('missions.summary_overdue')) ?></div></div>
    </div></div>
  </div>
  <div class="col">
    <div class="card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="badge text-bg-light border d-inline-flex align-items-center justify-content-center" style="width:36px;height:36px;" aria-hidden="true"><?= icon('flag') ?></span>
      <div><div class="fs-4 fw-semibold" dir="ltr"><?= (int) $summary['high'] ?></div><div class="small text-muted"><?= e(__('missions.summary_high')) ?></div></div>
    </div></div>
  </div>
  <div class="col">
    <div class="card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="badge text-bg-light border d-inline-flex align-items-center justify-content-center" style="width:36px;height:36px;" aria-hidden="true"><?= icon('calendar') ?></span>
      <div><div class="fs-4 fw-semibold" dir="ltr"><?= (int) $summary['upcoming'] ?></div><div class="small text-muted"><?= e(__('missions.summary_upcoming')) ?></div></div>
    </div></div>
  </div>
</div>

<?php if ($missions === []): ?>
  <div class="card"><div class="card-body n-empty py-5">
    <div class="n-empty-icon" aria-hidden="true"><?= icon($partial ? 'alert-triangle' : 'check-circle') ?></div>
    <p class="fw-semibold mb-1"><?= e($partial ? __('missions.partial_empty') : __('missions.empty')) ?></p>
    <?php if (!$partial): ?>
      <p class="text-muted small mb-0"><?= e(__('missions.empty_hint')) ?></p>
    <?php endif; ?>
  </div></div>
<?php else: ?>
  <?php foreach ($groups as $group): ?>
    <?php if ($group['rows'] === []) { continue; } ?>
    <section class="mb-4" aria-labelledby="missions-<?= e(md5((string) $group['heading'])) ?>">
      <div class="d-flex align-items-center gap-2 mb-2">
        <h2 class="h6 mb-0" id="missions-<?= e(md5((string) $group['heading'])) ?>"><?= e((string) $group['heading']) ?></h2>
        <span class="badge text-bg-light border" dir="ltr"><?= count($group['rows']) ?></span>
      </div>
      <div class="vstack gap-3" role="list">
        <?php foreach ($group['rows'] as $mission) { $renderMission($mission); } ?>
      </div>
    </section>
  <?php endforeach; ?>
  <p class="small text-muted mt-4 mb-0"><?= e(__('missions.note')) ?></p>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
