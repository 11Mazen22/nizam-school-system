<?php
/**
 * Security & Recovery center for the signed-in member.
 *
 * @var string $username
 * @var string $fullName
 * @var int $activeCodes
 * @var string|null $lastGenerated
 * @var int $setSize
 * @var bool $codesAvailable
 * @var bool $mfaEnabled
 * @var bool $cardAvailable
 * @var list<array{action:string, description:string, created_at:string}> $events
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('security.title');
$activeNav = 'security';
$pageSubtitleHtml = '<p class="n-hero-sub">' . e(__('security.subtitle')) . '</p>';

$state = $activeCodes === 0 ? 'empty' : ($activeCodes <= 1 ? 'critical' : ($activeCodes <= 3 ? 'low' : 'ok'));
$stateClass = ['ok' => 'success', 'low' => 'warning', 'critical' => 'danger', 'empty' => 'danger'][$state];

require dirname(__DIR__) . '/layout/start.php';
?>

<div class="n-page-shell">
  <div class="row g-3 mb-4">
    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <h2 class="h5 mb-0"><?= e(__('security.codes_card_title')) ?></h2>
            <span class="badge text-bg-<?= e($stateClass) ?>"><?= e(__('security.remaining', ['count' => $activeCodes])) ?></span>
          </div>
          <p class="small text-muted"><?= e(__('security.codes_card_intro', ['total' => $setSize])) ?></p>
          <?php if ($state === 'empty'): ?>
            <div class="alert alert-danger small mb-3"><?= e(__('security.state_empty')) ?></div>
          <?php elseif ($state === 'critical'): ?>
            <div class="alert alert-danger small mb-3"><?= e(__('security.state_critical')) ?></div>
          <?php elseif ($state === 'low'): ?>
            <div class="alert alert-warning small mb-3"><?= e(__('security.state_low')) ?></div>
          <?php else: ?>
            <div class="alert alert-success small mb-3"><?= e(__('security.state_ok')) ?></div>
          <?php endif; ?>
          <p class="small text-muted mb-3">
            <?= e($lastGenerated === null ? __('security.never_generated') : __('security.last_generated', ['date' => $lastGenerated])) ?>
          </p>
          <form method="post" action="/security/recovery-codes" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-12 col-sm-7">
              <label class="form-label small" for="current_password"><?= e(__('security.current_password')) ?></label>
              <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="col-12 col-sm-5 d-grid">
              <button type="submit" class="btn btn-primary"><?= e(__('security.generate')) ?></button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-body">
          <h2 class="h5 mb-3"><?= e(__('security.password_card_title')) ?></h2>
          <p class="small text-muted"><?= e(__('security.password_card_intro')) ?></p>
          <a href="/password/change" class="btn btn-outline-primary"><?= e(__('security.change_password')) ?></a>

          <hr class="my-4">

          <h2 class="h5 mb-2"><?= e(__('security.factors_title')) ?></h2>
          <ul class="list-unstyled small mb-0">
            <li class="d-flex justify-content-between py-1">
              <span><?= e(__('security.factor_password')) ?></span>
              <span class="text-success"><?= e(__('security.factor_active')) ?></span>
            </li>
            <li class="d-flex justify-content-between py-1">
              <span><?= e(__('security.factor_mfa')) ?></span>
              <span class="<?= $mfaEnabled ? 'text-success' : 'text-muted' ?>"><?= e($mfaEnabled ? __('security.factor_active') : __('security.factor_off')) ?></span>
            </li>
            <li class="d-flex justify-content-between py-1">
              <span><?= e(__('security.factor_codes')) ?></span>
              <span class="<?= $activeCodes > 0 ? 'text-success' : 'text-danger' ?>"><?= e($activeCodes > 0 ? __('security.factor_active') : __('security.factor_none')) ?></span>
            </li>
            <li class="d-flex justify-content-between py-1">
              <span><?= e(__('security.factor_card')) ?></span>
              <span class="text-muted"><?= e($cardAvailable ? __('security.factor_card_help') : __('security.factor_off')) ?></span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <h2 class="h5 mb-1"><?= e(__('security.activity_title')) ?></h2>
      <p class="small text-muted"><?= e(__('security.activity_intro')) ?></p>
      <?php if ($events === []): ?>
        <p class="text-muted mb-0"><?= e(__('security.activity_empty')) ?></p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th scope="col"><?= e(__('security.activity_when')) ?></th>
                <th scope="col"><?= e(__('security.activity_what')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($events as $event): ?>
                <tr>
                  <td class="text-nowrap text-muted"><?= e($event['created_at']) ?></td>
                  <td><?= e($event['description'] !== '' ? $event['description'] : $event['action']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="text-center mt-4">
    <a href="/recover/request" class="small"><?= e(__('auth.login.access_help')) ?></a>
  </div>
</div>
<?php require dirname(__DIR__) . '/layout/end.php'; ?>
