<?php
/**
 * REQ-6.2 -- the alumni register: learners who graduated, never deleted.
 *
 * @var list<array<string,mixed>> $alumni
 * @var string $term
 */
$pageTitle = __('students.alumni_title');
$pageSubtitle = __('students.alumni_subtitle');
$activeNav = 'students';
require dirname(__DIR__) . '/layout/start.php';
?>

<section class="card">
  <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
    <span class="d-inline-flex align-items-center gap-2"><?= icon('graduation-cap') ?><?= e(__('students.alumni_title')) ?></span>
    <form method="get" action="/students/alumni" class="d-flex gap-2">
      <input type="search" class="form-control form-control-sm" name="q" value="<?= e($term) ?>"
             placeholder="<?= e(__('students.search_placeholder')) ?>" aria-label="<?= e(__('students.search_placeholder')) ?>">
      <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('common.search')) ?></button>
    </form>
  </div>
  <div class="card-body p-0">
    <?php if ($alumni === []): ?>
      <p class="text-muted small p-3 mb-0"><?= e(__('students.alumni_empty')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('students.learner')) ?></th>
              <th><?= e(__('students.exit_date')) ?></th>
              <th><?= e(__('students.graduation_year')) ?></th>
              <th><?= e(__('students.destination')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($alumni as $row): ?>
              <tr>
                <td>
                  <a href="/students/<?= (int) $row['student_id'] ?>"><?= e((string) $row['full_name']) ?></a>
                  <div class="small text-muted font-monospace"><?= e((string) $row['student_code']) ?></div>
                </td>
                <td class="small font-monospace"><?= e((string) $row['exit_date']) ?></td>
                <td class="small"><?= e((string) ($row['year_label'] ?? '—')) ?></td>
                <td class="small"><?= e((string) ($row['destination'] ?? '—')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<p class="small text-muted mt-3"><?= e(__('students.alumni_rule')) ?></p>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
