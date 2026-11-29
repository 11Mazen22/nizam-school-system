<?php
/** @var array $guardian @var array $students @var array $events */
use App\Middleware\CsrfMiddleware;

$pageTitle = $guardian['full_name'];
$activeNav = 'guardians';
ob_start(); ?>
<a href="/guardians" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
      <?= icon('chevron-left', 'n-flip-rtl') ?>
      <span><?= e(__('common.back')) ?></span>
    </a>
    <?php if (hasPermission('guardians.manage')): ?>
      <a href="/guardians/<?= (int) $guardian['id'] ?>/edit" class="btn btn-primary d-inline-flex align-items-center gap-2">
        <?= icon('edit') ?>
        <span><?= e(__('common.edit')) ?></span>
      </a>
    <?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>



<div class="row g-4 mb-4">
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header fw-semibold"><?= e(__('guardians.contact_info')) ?></div>
      <div class="card-body">
        <ul class="list-unstyled mb-0">
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('guardians.phone')) ?></span>
            <span dir="ltr" class="font-monospace fw-semibold"><?= e($guardian['phone']) ?></span>
          </li>
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('guardians.email')) ?></span>
            <span dir="ltr"><?= e($guardian['email'] ?? '—') ?></span>
          </li>
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('guardians.national_id')) ?></span>
            <span dir="ltr" class="font-monospace"><?= e($guardian['national_id'] ?? '—') ?></span>
          </li>
          <li class="mb-2">
            <span class="text-muted small d-block"><?= e(__('guardians.occupation')) ?></span>
            <span><?= e($guardian['occupation'] ?? '—') ?></span>
          </li>
          <li class="mb-0">
            <span class="text-muted small d-block"><?= e(__('guardians.address')) ?></span>
            <span><?= e($guardian['address'] ?? '—') ?></span>
          </li>
        </ul>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><?= e(__('guardians.linked_children')) ?></span>
        <span class="badge text-bg-primary"><?= count($students) ?></span>
      </div>
      <div class="card-body p-0">
        <?php if (empty($students)): ?>
          <div class="n-empty py-4">
            <div class="n-empty-icon"><?= icon('users') ?></div>
            <p class="text-muted small mb-0"><?= e(__('guardians.no_linked_children')) ?></p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th><?= e(__('students.code')) ?></th>
                  <th><?= e(__('students.name')) ?></th>
                  <th><?= e(__('classes.class')) ?></th>
                  <th><?= e(__('guardians.relationship')) ?></th>
                  <th><?= e(__('guardians.verification')) ?></th>
                  <th class="text-end"><?= e(__('common.action')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($students as $s): ?>
                  <?php
                  $linkVerified = $s['verified_at'] !== null && $s['revoked_at'] === null;
                  $linkRevoked = $s['revoked_at'] !== null;
                  $history = $events[(int) $s['id']] ?? [];
                  ?>
                  <tr>
                    <td dir="ltr" class="font-monospace small"><?= e($s['student_code']) ?></td>
                    <td class="fw-semibold">
                      <a href="/students/<?= (int) $s['id'] ?>" class="text-decoration-none">
                        <?= e($s['full_name']) ?>
                      </a>
                    </td>
                    <td>
                      <?= e((currentLocale() === 'ar' ? $s['grade_name_ar'] : $s['grade_name_en']) ?? '') ?>
                      <?= !empty($s['class_name']) ? ' - ' . e($s['class_name']) : '' ?>
                    </td>
                    <td>
                      <span class="badge text-bg-light border">
                        <?= e(__('guardians.rel_' . ($s['relationship'] ?? 'father'))) ?>
                      </span>
                      <?php if (dbBool($s['is_primary'])): ?>
                        <span class="badge text-bg-success small"><?= e(__('guardians.primary')) ?></span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($linkVerified): ?>
                        <span class="badge text-bg-success"><?= e(__('guardians.verified')) ?></span>
                        <div class="small text-muted" dir="ltr"><?= e((string) $s['verified_at']) ?></div>
                      <?php elseif ($linkRevoked): ?>
                        <span class="badge text-bg-secondary"><?= e(__('guardians.revoked')) ?></span>
                        <div class="small text-muted" dir="ltr"><?= e((string) $s['revoked_at']) ?></div>
                        <?php if (!empty($s['revocation_reason'])): ?>
                          <div class="small text-muted"><?= e((string) $s['revocation_reason']) ?></div>
                        <?php endif; ?>
                      <?php else: ?>
                        <span class="badge text-bg-warning"><?= e(__('guardians.not_verified')) ?></span>
                      <?php endif; ?>
                      <?php if ($history !== []): ?>
                        <details class="small mt-1">
                          <summary class="text-muted"><?= e(__('guardians.verification_history')) ?></summary>
                          <ul class="list-unstyled mb-0 mt-1">
                            <?php foreach ($history as $event): ?>
                              <li class="text-muted">
                                <span class="badge text-bg-light border"><?= e(__('guardians.event_' . $event['action'])) ?></span>
                                <span dir="ltr"><?= e((string) $event['happened_at']) ?></span>
                                <?= e((string) ($event['note'] ?? '')) ?>
                              </li>
                            <?php endforeach; ?>
                          </ul>
                        </details>
                      <?php endif; ?>
                    </td>
                    <td class="text-end">
                      <div class="d-inline-flex flex-column align-items-end gap-1">
                        <a href="/students/<?= (int) $s['id'] ?>" class="btn btn-sm btn-outline-secondary">
                          <?= icon('eye') ?>
                          <span><?= e(__('common.view')) ?></span>
                        </a>
                        <?php if (hasPermission('guardians.verify')): ?>
                          <?php if ($linkVerified): ?>
                            <details class="small">
                              <summary class="text-danger"><?= e(__('guardians.revoke')) ?></summary>
                              <form method="post" action="/students/<?= (int) $s['id'] ?>/guardians/<?= (int) $guardian['id'] ?>/revoke" class="d-flex gap-1 mt-1">
                                <?= CsrfMiddleware::field() ?>
                                <input class="form-control form-control-sm" name="revocation_reason" required minlength="3" maxlength="255" placeholder="<?= e(__('guardians.revocation_reason')) ?>" aria-label="<?= e(__('guardians.revocation_reason')) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('guardians.revoke')) ?></button>
                              </form>
                            </details>
                          <?php else: ?>
                            <details class="small">
                              <summary class="text-primary"><?= e(__('guardians.verify')) ?></summary>
                              <form method="post" action="/students/<?= (int) $s['id'] ?>/guardians/<?= (int) $guardian['id'] ?>/verify" class="d-flex gap-1 mt-1">
                                <?= CsrfMiddleware::field() ?>
                                <input class="form-control form-control-sm" name="verification_reference" required minlength="2" maxlength="150" placeholder="<?= e(__('guardians.verification_reference')) ?>" aria-label="<?= e(__('guardians.verification_reference')) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-success"><?= e(__('guardians.verify')) ?></button>
                              </form>
                            </details>
                          <?php endif; ?>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
