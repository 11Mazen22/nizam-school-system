<?php
/**
 * Read-only learner work and dates, shared by student and family portals.
 *
 * @var list<array<string,mixed>> $homework
 * @var list<array<string,mixed>> $projects
 * @var list<array{date:string,title:string,kind:string,source:string}> $calendar
 */
$statusTone = static fn (string $status): string => match ($status) {
    'submitted', 'completed' => 'success',
    'late', 'missing' => 'danger',
    'excused' => 'info',
    'active' => 'primary',
    default => 'secondary',
};
?>
<div class="row g-4 mt-1">
  <div class="col-xl-6">
    <section class="card h-100" aria-labelledby="portal-homework-title">
      <div class="card-header">
        <?= icon('clipboard-list') ?>
        <span id="portal-homework-title"><?= e(__('portal.homework')) ?></span>
        <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($homework) ?></span>
      </div>
      <?php if ($homework === []): ?>
        <div class="card-body n-empty py-4"><p class="text-muted small mb-0"><?= e(__('portal.no_homework')) ?></p></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 n-table-stack">
            <thead><tr><th><?= e(__('homework.title')) ?></th><th><?= e(__('homework.due')) ?></th><th><?= e(__('homework.review_status')) ?></th></tr></thead>
            <tbody>
              <?php foreach (array_slice($homework, 0, 10) as $item): ?>
                <?php $review = (string) ($item['review_status'] ?? 'pending'); ?>
                <tr>
                  <td data-label="<?= e(__('homework.title')) ?>">
                    <strong><?= e((string) $item['title']) ?></strong>
                    <small class="d-block text-muted"><?= e(currentLocale() === 'ar' ? (string) $item['subject_ar'] : (string) $item['subject_en']) ?></small>
                  </td>
                  <td data-label="<?= e(__('homework.due')) ?>" dir="ltr"><?= e((string) $item['due_on']) ?></td>
                  <td data-label="<?= e(__('homework.review_status')) ?>">
                    <span class="badge text-bg-<?= e($statusTone($review)) ?>"><?= e(__('homework.status_' . $review)) ?></span>
                    <?php if ($item['score'] !== null): ?><small class="d-block mt-1" dir="ltr"><?= e((string) $item['score']) ?><?= $item['max_score'] !== null ? ' / ' . e((string) $item['max_score']) : '' ?></small><?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-xl-6">
    <section class="card h-100" aria-labelledby="portal-projects-title">
      <div class="card-header">
        <?= icon('briefcase') ?>
        <span id="portal-projects-title"><?= e(__('portal.projects')) ?></span>
        <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($projects) ?></span>
      </div>
      <?php if ($projects === []): ?>
        <div class="card-body n-empty py-4"><p class="text-muted small mb-0"><?= e(__('portal.no_projects')) ?></p></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach (array_slice($projects, 0, 8) as $project): ?>
            <?php $projectStatus = (string) $project['status']; ?>
            <div class="list-group-item d-flex align-items-start justify-content-between gap-3">
              <div class="min-w-0">
                <strong class="d-block"><?= e(currentLocale() === 'ar' ? (string) $project['title_ar'] : (string) $project['title_en']) ?></strong>
                <small class="text-muted"><?= e((string) ($project['class_name'] ?? '')) ?></small>
                <?php if (($project['evaluation_status'] ?? null) === 'final'): ?>
                  <small class="d-block text-success"><?= e(__('portal.project_evaluation')) ?>: <span dir="ltr"><?= e((string) ($project['score'] ?? '—')) ?></span></small>
                <?php endif; ?>
              </div>
              <div class="text-end flex-shrink-0">
                <span class="badge text-bg-<?= e($statusTone($projectStatus)) ?>"><?= e(__('projects.status_' . $projectStatus)) ?></span>
                <?php if (!empty($project['due_on'])): ?><small class="d-block text-muted mt-1" dir="ltr"><?= e((string) $project['due_on']) ?></small><?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<section class="card mt-4" aria-labelledby="portal-calendar-title">
  <div class="card-header">
    <?= icon('calendar') ?>
    <span id="portal-calendar-title"><?= e(__('portal.upcoming_calendar')) ?></span>
  </div>
  <?php if ($calendar === []): ?>
    <div class="card-body n-empty py-4"><p class="text-muted small mb-0"><?= e(__('portal.no_upcoming_dates')) ?></p></div>
  <?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($calendar as $event): ?>
        <?php $kindKey = $event['kind'] === 'homework' ? 'portal.homework' : ($event['kind'] === 'project' ? 'portal.projects' : 'calendar.type_' . $event['kind']); ?>
        <div class="list-group-item d-flex align-items-center gap-3">
          <time class="badge text-bg-light border" datetime="<?= e($event['date']) ?>" dir="ltr"><?= e($event['date']) ?></time>
          <span class="flex-grow-1"><?= e($event['title']) ?></span>
          <small class="text-muted"><?= e(__($kindKey)) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
