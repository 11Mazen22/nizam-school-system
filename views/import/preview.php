<?php
/**
 * REQ-26.2 -- import dry run: what would be created, what is a duplicate and
 * what the module refuses, before anything is stored.
 *
 * @var string $entity
 * @var string $fileName
 * @var int $rowCount
 * @var int $wouldCreate
 * @var list<array{row:int,message:string}> $failures
 * @var list<int> $duplicates
 * @var list<array<string,string>> $rows
 * @var list<array{row:int,status:string,message:string}> $statuses
 * @var string $token
 * @var string $redirect
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('import.preview_title');
$activeNav = 'students';
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="n-settings-card">
  <div class="n-settings-card-head">
    <h2><?= e(__('import.preview_title')) ?></h2>
    <p><?= e(__('import.preview_subtitle')) ?></p>
  </div>
  <div class="n-settings-card-body">
    <p class="small text-body-secondary">
      <?= e(__('import.preview_file')) ?>: <span class="font-monospace" dir="ltr"><?= e($fileName) ?></span>
      · <?= e(__('import.preview_rows')) ?>: <?= e((string) $rowCount) ?>
    </p>

    <div class="row g-3 mb-3">
      <div class="col-md-4">
        <div class="border rounded p-3">
          <div class="text-body-secondary small"><?= e(__('import.preview_would_create')) ?></div>
          <div class="fs-4 fw-semibold text-success"><?= e((string) $wouldCreate) ?></div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="border rounded p-3">
          <div class="text-body-secondary small"><?= e(__('import.preview_duplicates')) ?></div>
          <div class="fs-4 fw-semibold text-warning"><?= e((string) count($duplicates)) ?></div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="border rounded p-3">
          <div class="text-body-secondary small"><?= e(__('import.preview_refused')) ?></div>
          <div class="fs-4 fw-semibold text-danger"><?= e((string) count($failures)) ?></div>
        </div>
      </div>
    </div>

    <?php if ($statuses !== []): ?>
      <div class="table-responsive mb-3">
        <table class="table table-sm align-middle">
          <thead>
            <tr>
              <th scope="col"><?= e(__('import.preview_col_row')) ?></th>
              <th scope="col"><?= e(__('import.preview_col_values')) ?></th>
              <th scope="col"><?= e(__('import.preview_col_status')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($statuses as $i => $status): ?>
              <?php
              $values = array_values(array_filter(
                  $rows[$i] ?? [],
                  static fn ($value): bool => trim((string) $value) !== ''
              ));
              ?>
              <tr>
                <td class="font-monospace small"><?= e((string) $status['row']) ?></td>
                <td class="small"><?= e(implode(' · ', array_map('strval', $values))) ?></td>
                <td>
                  <?php $badge = $status['status'] === 'create' ? 'success' : ($status['status'] === 'duplicate' ? 'warning' : 'danger'); ?>
                  <span class="badge text-bg-<?= e($badge) ?>">
                    <?= e(__('import.preview_status_' . $status['status'])) ?>
                  </span>
                  <?php if ($status['message'] !== ''): ?>
                    <span class="small text-body-secondary d-block" dir="ltr"><?= e($status['message']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($failures !== []): ?>
      <div class="alert alert-warning small">
        <strong><?= e(__('import.preview_exceptions')) ?></strong>
        <ul class="mb-0 mt-2">
          <?php foreach ($failures as $failure): ?>
            <li>
              <?= e(__('import.preview_row')) ?> <?= e((string) $failure['row']) ?>:
              <span dir="ltr" class="font-monospace"><?= e($failure['message']) ?></span>
              <?php if (in_array($failure['row'], $duplicates, true)): ?>
                <span class="badge text-bg-warning"><?= e(__('import.preview_duplicate_badge')) ?></span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <p class="small text-body-secondary"><?= e(__('import.preview_atomic_notice')) ?></p>
    <?php else: ?>
      <div class="alert alert-success small"><?= e(__('import.preview_clean')) ?></div>
    <?php endif; ?>

    <?php if ($failures === []): ?>
      <form method="post" action="/import/<?= e($entity) ?>/commit" data-loading-submit>
        <?= CsrfMiddleware::field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <button type="submit" class="btn btn-primary">
          <?= icon('check') ?> <?= e(__('import.preview_commit')) ?>
        </button>
        <a href="<?= e($redirect) ?>" class="btn btn-secondary"><?= e(__('common.cancel')) ?></a>
      </form>
    <?php else: ?>
      <a href="<?= e($redirect) ?>" class="btn btn-secondary"><?= e(__('common.back')) ?></a>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
