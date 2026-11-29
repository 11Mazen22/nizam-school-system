<?php
/**
 * Projects for the active year: lifecycle states, deadlines and the projects
 * that need attention.
 *
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $projects
 * @var array<string,int> $counts
 * @var list<array<string,mixed>> $classes
 * @var list<string> $statuses
 * @var list<string> $types
 * @var string $activeStatus
 * @var string $activeType
 * @var int|null $activeClass
 * @var bool $canManage
 * @var list<array<string,mixed>> $attention
 */
$pageTitle = __('projects.title');
$activeNav = 'projects';
$pageSubtitle = __('projects.subtitle');
$total = array_sum($counts);

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/projects/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?>
    <span><?= e(__('projects.new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('classes.no_active_year')) ?></p>
  </div>
<?php else: ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <span class="badge text-bg-light border"><?= e(__('projects.total')) ?>: <?= $total ?></span>
    <?php foreach ($statuses as $status): ?>
      <?php $tone = ['draft' => 'secondary', 'active' => 'primary', 'submitted' => 'info', 'completed' => 'success', 'archived' => 'light'][$status] ?? 'secondary'; ?>
      <span class="badge text-bg-<?= $tone ?><?= $status === 'archived' ? ' border' : '' ?>">
        <?= e(__('projects.status_' . $status)) ?>: <?= (int) ($counts[$status] ?? 0) ?>
      </span>
    <?php endforeach; ?>
    <?php if ($attention !== []): ?>
      <span class="badge text-bg-warning"><?= e(__('projects.needs_attention')) ?>: <?= count($attention) ?></span>
    <?php endif; ?>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('projects.not_grades_note')) ?></div>
  </div>

  <form method="get" action="/projects" class="n-filter-panel no-print">
    <div class="n-filter-row">
      <div class="n-filter-field">
        <label class="visually-hidden" for="projectStatus"><?= e(__('projects.status')) ?></label>
        <select id="projectStatus" name="status" class="form-select">
          <option value=""><?= e(__('projects.filter_all_statuses')) ?></option>
          <?php foreach ($statuses as $status): ?>
            <option value="<?= e($status) ?>" <?= $activeStatus === $status ? 'selected' : '' ?>><?= e(__('projects.status_' . $status)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field">
        <label class="visually-hidden" for="projectType"><?= e(__('projects.type')) ?></label>
        <select id="projectType" name="type" class="form-select">
          <option value=""><?= e(__('projects.filter_all_types')) ?></option>
          <?php foreach ($types as $type): ?>
            <option value="<?= e($type) ?>" <?= $activeType === $type ? 'selected' : '' ?>><?= e(__('projects.type_' . $type)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field">
        <label class="visually-hidden" for="projectClass"><?= e(__('classes.class')) ?></label>
        <select id="projectClass" name="class_id" class="form-select">
          <option value=""><?= e(__('homework.filter_all_classes')) ?></option>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int) $class['id'] ?>" <?= $activeClass === (int) $class['id'] ? 'selected' : '' ?>><?= e((string) $class['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-sm btn-outline-primary"><?= icon('search') ?><span><?= e(__('common.filter')) ?></span></button>
      <a href="/projects" class="btn btn-sm btn-light"><?= e(__('homework.filter_reset')) ?></a>
    </div>
  </form>

  <?php if ($attention !== []): ?>
    <section class="card mt-3" aria-labelledby="projectsAttentionTitle">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('alert-triangle', 'n-icon-lg text-warning') ?>
        <span id="projectsAttentionTitle" class="fw-semibold"><?= e(__('projects.attention_title')) ?></span>
        <span class="badge text-bg-warning ms-auto"><?= count($attention) ?></span>
      </div>
      <ul class="list-group list-group-flush">
        <?php foreach ($attention as $item): ?>
          <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
            <a href="/projects/<?= (int) $item['id'] ?>" class="fw-semibold text-decoration-none">
              <?= e(currentLocale() === 'ar' ? (string) $item['title_ar'] : (string) $item['title_en']) ?>
            </a>
            <?php if (!empty($item['class_name'])): ?>
              <span class="small text-muted"><?= e((string) $item['class_name']) ?></span>
            <?php endif; ?>
            <span class="badge text-bg-light border ms-auto" dir="ltr"><?= e((string) $item['due_on']) ?></span>
            <?php if ($item['last_progress'] === null): ?>
              <span class="badge text-bg-danger"><?= e(__('projects.no_progress')) ?></span>
            <?php else: ?>
              <span class="small text-muted" dir="ltr"><?= e((string) $item['last_progress']) ?></span>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <?php if ($projects === []): ?>
    <div class="n-empty-state mt-4">
      <div class="n-empty-icon"><?= icon('briefcase', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('projects.empty')) ?></h2>
      <p class="n-empty-description"><?= e(__('projects.empty_hint')) ?></p>
      <?php if ($canManage): ?>
        <a href="/projects/create" class="btn btn-primary mt-2"><?= icon('plus') ?><?= e(__('projects.new')) ?></a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="n-data-panel mt-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('projects.name')) ?></th>
              <th><?= e(__('projects.type')) ?></th>
              <th><?= e(__('classes.class')) ?></th>
              <th><?= e(__('projects.due_on')) ?></th>
              <th><?= e(__('projects.milestones')) ?></th>
              <th><?= e(__('projects.members')) ?></th>
              <th><?= e(__('projects.status')) ?></th>
              <th class="text-end"><?= e(__('common.actions')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($projects as $project): ?>
              <tr>
                <td data-label="<?= e(__('projects.name')) ?>">
                  <a href="/projects/<?= (int) $project['id'] ?>" class="fw-semibold text-decoration-none">
                    <?= e(currentLocale() === 'ar' ? (string) $project['title_ar'] : (string) $project['title_en']) ?>
                  </a>
                  <?php if (!empty($project['supervisor_teacher_name']) || !empty($project['supervisor_user_name'])): ?>
                    <div class="small text-muted"><?= e((string) ($project['supervisor_teacher_name'] ?? $project['supervisor_user_name'])) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('projects.type')) ?>" class="small"><?= e(__('projects.type_' . (string) $project['project_type'])) ?></td>
                <td data-label="<?= e(__('classes.class')) ?>" class="small"><?= e((string) ($project['class_name'] ?? '—')) ?></td>
                <td data-label="<?= e(__('projects.due_on')) ?>" dir="ltr">
                  <?= e((string) $project['due_on']) ?>
                  <?php if ($project['is_overdue']): ?>
                    <span class="badge text-bg-danger ms-1"><?= e(__('projects.overdue')) ?></span>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('projects.milestones')) ?>" dir="ltr">
                  <?= (int) $project['milestones_done'] ?>/<?= (int) $project['milestones_total'] ?>
                </td>
                <td data-label="<?= e(__('projects.members')) ?>" dir="ltr"><?= (int) $project['member_count'] ?></td>
                <td data-label="<?= e(__('projects.status')) ?>">
                  <span class="badge text-bg-<?= ['draft' => 'secondary', 'active' => 'primary', 'submitted' => 'info', 'completed' => 'success', 'archived' => 'light'][(string) $project['status']] ?? 'secondary' ?><?= (string) $project['status'] === 'archived' ? ' border' : '' ?>">
                    <?= e(__('projects.status_' . (string) $project['status'])) ?>
                  </span>
                </td>
                <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                  <a href="/projects/<?= (int) $project['id'] ?>" class="btn btn-sm btn-outline-primary"><?= e(__('common.view')) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
