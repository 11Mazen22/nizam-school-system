<?php
/**
 * Gate board: find a learner, see today's releases.
 *
 * Deliberately minimal: a gate officer needs the learner, the class and whether
 * there is a pickup restriction. Nothing confidential is rendered here.
 *
 * @var bool $hasActiveYear
 * @var string $term
 * @var list<array<string,mixed>> $results
 * @var string $today
 * @var list<array<string,mixed>> $departures
 * @var bool $canRelease
 */
$pageTitle = __('gate.title');
$activeNav = 'gate';
$pageSubtitle = __('gate.subtitle');
$locale = currentLocale();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('gate.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('gate.no_active_year')) ?></p>
  </div>
<?php else: ?>

<form method="get" action="/gate" class="card card-body mb-4">
  <label class="form-label" for="q"><?= e(__('gate.search_label')) ?></label>
  <div class="input-group">
    <input class="form-control" id="q" name="q" value="<?= e($term) ?>" autofocus
           placeholder="<?= e(__('gate.search_placeholder')) ?>">
    <button class="btn btn-primary" type="submit"><?= icon('search') ?><?= e(__('gate.search')) ?></button>
  </div>
  <div class="form-text"><?= e(__('gate.search_hint')) ?></div>
</form>

<?php if ($term !== ''): ?>
  <div class="card card-body mb-4">
    <h2 class="h6 mb-3"><?= e(__('gate.results', ['count' => count($results)])) ?></h2>
    <?php if ($results === []): ?>
      <p class="text-muted mb-0"><?= e(__('gate.no_results')) ?></p>
    <?php else: ?>
      <div class="list-group list-group-flush">
        <?php foreach ($results as $row): ?>
          <a class="list-group-item list-group-item-action d-flex flex-wrap justify-content-between align-items-center gap-2"
             href="/gate/students/<?= (int) $row['id'] ?>">
            <span>
              <strong><?= e((string) $row['full_name']) ?></strong>
              <span class="text-muted small" dir="ltr">· <?= e((string) $row['student_code']) ?></span>
              <span class="d-block small text-muted">
                <?= e((string) ($locale === 'ar' ? ($row['grade_name_ar'] ?? '') : ($row['grade_name_en'] ?? ''))) ?>
                <?= e((string) ($row['class_name'] ?? '')) ?>
              </span>
            </span>
            <?php if ((int) ($row['is_restricted'] ?? 0) === 1): ?>
              <span class="badge text-bg-danger"><?= e(__('gate.restricted')) ?></span>
            <?php else: ?>
              <span class="badge text-bg-success"><?= e(__('gate.clear')) ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="card card-body">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h6 mb-0"><?= e(__('gate.today_departures', ['date' => $today])) ?></h2>
    <span class="badge text-bg-info"><?= e(__('gate.count_today', ['count' => count($departures)])) ?></span>
  </div>
  <?php if ($departures === []): ?>
    <p class="text-muted mb-0"><?= e(__('gate.no_departures')) ?></p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead>
          <tr>
            <th scope="col"><?= e(__('gate.time')) ?></th>
            <th scope="col"><?= e(__('gate.learner')) ?></th>
            <th scope="col"><?= e(__('gate.released_to')) ?></th>
            <th scope="col"><?= e(__('gate.basis')) ?></th>
            <th scope="col"><?= e(__('gate.staff')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($departures as $departure): ?>
            <tr>
              <td dir="ltr"><?= e(substr((string) $departure['departed_at'], 11, 5)) ?></td>
              <td>
                <a href="/gate/students/<?= (int) $departure['student_id'] ?>"><?= e((string) $departure['student_name']) ?></a>
                <span class="small text-muted" dir="ltr">· <?= e((string) $departure['student_code']) ?></span>
              </td>
              <td>
                <?= e((string) $departure['released_to_name']) ?>
                <?php if (!empty($departure['relationship'])): ?>
                  <span class="small text-muted">(<?= e((string) $departure['relationship']) ?>)</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge text-bg-<?= $departure['basis'] === 'exceptional' ? 'warning' : 'secondary' ?>">
                  <?= e(__('gate.basis.' . $departure['basis'])) ?>
                </span>
              </td>
              <td><?= e((string) ($departure['staff_name'] ?? '—')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
