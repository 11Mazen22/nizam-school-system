<?php
/**
 * REQ-6.2 -- exits and alumni.
 *
 * @var list<array<string,mixed>> $exits
 * @var list<array<string,mixed>> $alumni
 * @var list<string> $types
 * @var string $type
 * @var array<string,int> $summary
 */
$pageTitle = __('students.exits_title');
$pageSubtitle = __('students.exits_subtitle');
$activeNav = 'students';
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-3 mb-4">
  <?php foreach ([
      'total' => __('students.exits_total'),
      'graduated' => __('students.exit_type.graduated'),
      'transferred' => __('students.exit_type.transferred'),
      'withdrawn' => __('students.exit_type.withdrawn'),
      'alumni' => __('students.alumni_total'),
  ] as $key => $label): ?>
    <div class="col-6 col-lg">
      <div class="card h-100">
        <div class="card-body">
          <div class="text-muted small"><?= e($label) ?></div>
          <div class="h3 mb-0 font-monospace"><?= e((string) ($summary[$key] ?? 0)) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<section class="card mb-4" id="exits">
  <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
    <span class="d-inline-flex align-items-center gap-2"><?= icon('logout') ?><?= e(__('students.exits_title')) ?></span>
    <div class="d-flex flex-wrap gap-2">
      <form method="get" action="/students/exits" class="d-flex gap-2">
        <select class="form-select form-select-sm" name="type" aria-label="<?= e(__('students.exit_type')) ?>">
          <option value=""><?= e(__('students.all_types')) ?></option>
          <?php foreach ($types as $t): ?>
            <option value="<?= e($t) ?>" <?= $type === $t ? 'selected' : '' ?>><?= e(__('students.exit_type.' . $t)) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('common.filter')) ?></button>
      </form>
      <a href="/students/alumni" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2">
        <?= icon('graduation-cap') ?><?= e(__('students.alumni_title')) ?>
      </a>
    </div>
  </div>
  <div class="card-body p-0">
    <?php if ($exits === []): ?>
      <p class="text-muted small p-3 mb-0"><?= e(__('students.exits_empty')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('students.learner')) ?></th>
              <th><?= e(__('students.exit_type')) ?></th>
              <th><?= e(__('students.exit_date')) ?></th>
              <th><?= e(__('students.destination')) ?></th>
              <th><?= e(__('students.exit_reason')) ?></th>
              <th><?= e(__('students.recorded_by')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($exits as $exit): ?>
              <tr>
                <td>
                  <a href="/students/<?= (int) $exit['student_id'] ?>"><?= e((string) $exit['full_name']) ?></a>
                  <div class="small text-muted font-monospace"><?= e((string) $exit['student_code']) ?></div>
                </td>
                <td><span class="badge text-bg-light"><?= e(__('students.exit_type.' . $exit['exit_type'])) ?></span></td>
                <td class="small font-monospace"><?= e((string) $exit['exit_date']) ?></td>
                <td class="small"><?= e((string) ($exit['destination'] ?? '—')) ?></td>
                <td class="small"><?= e((string) $exit['reason']) ?></td>
                <td class="small"><?= e((string) ($exit['recorded_by_name'] ?? __('students.system_actor'))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<p class="small text-muted"><?= e(__('students.exits_rule')) ?></p>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
