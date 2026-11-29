<?php
/**
 * Workspace hub — one door, filtered by permission.
 *
 * Every card is shown only when the account holds the permission its route
 * enforces; the hub never advertises a workspace the guard would refuse. It
 * links only: no workspace figure is calculated here, so the hub cannot become
 * a second, staler summary of the portals.
 *
 * @var ?string $yearLabel @var ?int $yearId
 */
$pageTitle = __('portal.hub_title');
$activeNav = 'workspaces';
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('portal.hub_subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<?php if ($yearLabel !== null): ?>
  <span class="badge text-bg-light border"><?= icon('calendar', 'n-icon-sm me-1') ?><span dir="ltr"><?= e($yearLabel) ?></span></span>
<?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$workspaces = [
    [
        'permission' => 'portal.teacher',
        'href' => '/portal/teacher',
        'icon' => 'chalkboard-teacher',
        'title' => 'portal.teacher_title',
        'description' => 'portal.hub_teacher_desc',
    ],
    [
        'permission' => 'portal.family',
        'href' => '/portal/family',
        'icon' => 'home',
        'title' => 'portal.family_title',
        'description' => 'portal.hub_family_desc',
    ],
    [
        'permission' => 'portal.student',
        'href' => '/portal/student',
        'icon' => 'graduation-cap',
        'title' => 'portal.student_title',
        'description' => 'portal.hub_student_desc',
    ],
    [
        'permission' => 'affairs.view',
        'href' => '/student-affairs',
        'icon' => 'users',
        'title' => 'affairs.title',
        'description' => 'portal.hub_affairs_desc',
    ],
    [
        'permission' => 'exams.view',
        'href' => '/exams/administration',
        'icon' => 'clipboard-check',
        'title' => 'exams.administration',
        'description' => 'portal.hub_exam_desc',
    ],
];

$visible = array_values(array_filter(
    $workspaces,
    static fn (array $workspace): bool => hasPermission($workspace['permission'])
));
?>

<?php if ($visible === []): ?>
  <div class="card"><div class="card-body n-empty py-5">
    <div class="n-empty-icon"><?= icon('grid') ?></div>
    <p class="fw-semibold mb-1"><?= e(__('portal.hub_empty')) ?></p>
    <p class="text-muted small mb-0"><?= e(__('portal.hub_empty_hint')) ?></p>
  </div></div>
<?php else: ?>
  <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4">
    <?php foreach ($visible as $workspace): ?>
      <div class="col">
        <a class="card h-100 text-decoration-none" href="<?= e($workspace['href']) ?>">
          <div class="card-body d-flex flex-column gap-2">
            <div class="d-flex align-items-center gap-2">
              <span class="badge text-bg-light border d-inline-flex align-items-center justify-content-center" style="width:32px;height:32px;"><?= icon($workspace['icon']) ?></span>
              <span class="fw-semibold"><?= e(__($workspace['title'])) ?></span>
            </div>
            <p class="text-muted small mb-0"><?= e(__($workspace['description'])) ?></p>
            <span class="small fw-semibold mt-auto"><?= e(__('portal.open_workspace')) ?> <?= icon('arrow-forward', 'n-icon-sm n-flip-rtl') ?></span>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($yearId === null): ?>
    <p class="small text-muted mt-4 mb-0"><?= e(__('portal.hub_no_year')) ?></p>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
