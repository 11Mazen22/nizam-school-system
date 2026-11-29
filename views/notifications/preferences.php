<?php
/**
 * My notification preferences.
 *
 * A person chooses which categories may reach them. System notices are shown
 * as fixed: account, security and operational messages are not silenceable.
 *
 * @var array<string,bool> $preferences
 * @var list<string> $mutable
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('notifications.preferences_title');
$activeNav = 'notifications';
$pageSubtitle = __('notifications.preferences_subtitle');

ob_start(); ?>
<a href="/notifications" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('notifications.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<form method="post" action="/notifications/preferences" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <p class="small text-muted"><?= e(__('notifications.preferences_hint')) ?></p>

  <ul class="list-unstyled mb-0">
    <?php foreach ($preferences as $category => $enabled): ?>
      <?php $isMutable = in_array($category, $mutable, true); ?>
      <li class="py-3 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
          <div class="fw-semibold"><?= e(__('notifications.cat_' . $category)) ?></div>
          <div class="small text-muted">
            <?= e($isMutable ? __('notifications.pref_' . $category . '_hint') : __('notifications.pref_fixed_hint')) ?>
          </div>
        </div>
        <?php if ($isMutable): ?>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch"
                   id="pref-<?= e($category) ?>" name="prefs[<?= e($category) ?>]" value="1"
                   <?= $enabled ? 'checked' : '' ?>>
            <label class="form-check-label small" for="pref-<?= e($category) ?>">
              <?= e($enabled ? __('notifications.pref_on') : __('notifications.pref_off')) ?>
            </label>
          </div>
        <?php else: ?>
          <span class="badge text-bg-light border"><?= e(__('notifications.pref_always')) ?></span>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>

  <div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('notifications.preferences_save')) ?></button>
    <a href="/notifications" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
