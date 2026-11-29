<?php
/**
 * REQ-3.2 -- identity map: account <-> person.
 *
 * @var list<array<string,mixed>> $identities
 * @var list<array<string,mixed>> $links
 * @var list<array<string,mixed>> $revoked
 * @var list<array<string,mixed>> $teachers
 * @var list<array<string,mixed>> $guardians
 * @var list<array<string,mixed>> $students
 * @var array<string,int> $summary
 * @var list<string> $types
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('identity.title');
$pageSubtitle = __('identity.subtitle');
$activeNav = 'identity';
require dirname(__DIR__) . '/layout/start.php';

$typeLabel = static fn (string $type): string => __('identity.type.' . $type);
$modeTone = ['linked' => 'success', 'inferred' => 'warning', 'none' => 'secondary'];
$personOptions = static function (array $people): string {
    $out = '';
    foreach ($people as $person) {
        $out .= '<option value="' . (int) $person['id'] . '">'
            . e((string) $person['full_name']) . '</option>';
    }

    return $out;
};
$accountOptions = static function (array $accounts): string {
    $out = '';
    foreach ($accounts as $account) {
        $out .= '<option value="' . (int) $account['id'] . '">'
            . e((string) $account['full_name']) . ' — ' . e((string) $account['username'])
            . ' (' . e((string) ($account['role_code'] ?? '')) . ')</option>';
    }

    return $out;
};
$peopleByType = ['teacher' => $teachers, 'guardian' => $guardians, 'student' => $students];
?>

<div class="row g-4 mb-4">
  <div class="col-12">
    <div class="alert alert-light border d-flex gap-2 align-items-start mb-0">
      <?= icon('shield-check') ?>
      <div class="small">
        <?= e(__('identity.explain')) ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
      'accounts' => __('identity.summary.accounts'),
      'linked_accounts' => __('identity.summary.linked_accounts'),
      'links' => __('identity.summary.links'),
      'revoked' => __('identity.summary.revoked'),
  ] as $key => $label): ?>
    <div class="col-6 col-lg-3">
      <div class="card h-100">
        <div class="card-body">
          <div class="text-muted small"><?= e($label) ?></div>
          <div class="h3 mb-0 font-monospace"><?= e((string) ($summary[$key] ?? 0)) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<section class="card mb-4" id="accounts">
  <div class="card-header d-flex align-items-center gap-2"><?= icon('users') ?><?= e(__('identity.accounts_title')) ?></div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('identity.account')) ?></th>
            <th><?= e(__('identity.role')) ?></th>
            <?php foreach ($types as $type): ?>
              <th><?= e($typeLabel($type)) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($identities as $account): ?>
            <tr>
              <td>
                <strong><?= e((string) $account['full_name']) ?></strong>
                <div class="small text-muted font-monospace"><?= e((string) $account['username']) ?></div>
              </td>
              <td><span class="badge text-bg-light"><?= e((string) ($account['role_code'] ?? '')) ?></span></td>
              <?php foreach ($types as $type): ?>
                <?php
                $mode = (string) ($account['modes'][$type] ?? 'none');
                $person = $account['persons'][$type] ?? null;
                ?>
                <td>
                  <span class="badge text-bg-<?= e($modeTone[$mode] ?? 'secondary') ?>">
                    <?= e(__('identity.mode.' . $mode)) ?>
                  </span>
                  <?php if ($person !== null): ?>
                    <div class="small mt-1"><?= e((string) $person['full_name']) ?></div>
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<section class="card mb-4" id="link-form">
  <div class="card-header d-flex align-items-center gap-2"><?= icon('link') ?><?= e(__('identity.link_title')) ?></div>
  <div class="card-body">
    <p class="small text-muted"><?= e(__('identity.link_help')) ?></p>
    <div class="row g-4">
      <?php foreach ($types as $type): ?>
        <div class="col-12 col-xl-4">
          <form method="post" action="/settings/identity/link" class="border rounded p-3 h-100">
            <?= CsrfMiddleware::field() ?>
            <input type="hidden" name="person_type" value="<?= e($type) ?>">
            <div class="mb-2">
              <label class="form-label" for="link-user-<?= e($type) ?>"><?= e(__('identity.account')) ?></label>
              <select class="form-select" id="link-user-<?= e($type) ?>" name="user_id" required>
                <option value=""><?= e(__('identity.choose_account')) ?></option>
                <?= $accountOptions($identities) ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label" for="link-person-<?= e($type) ?>"><?= e($typeLabel($type)) ?></label>
              <select class="form-select" id="link-person-<?= e($type) ?>" name="person_id" required>
                <option value=""><?= e(__('identity.choose_person')) ?></option>
                <?= $personOptions($peopleByType[$type] ?? []) ?>
              </select>
            </div>
            <button type="submit" class="btn btn-primary w-100" <?= ($peopleByType[$type] ?? []) === [] ? 'disabled' : '' ?>>
              <?= icon('link') ?><?= e(__('identity.link_submit')) ?>
            </button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="card mb-4" id="links">
  <div class="card-header d-flex align-items-center gap-2"><?= icon('check-circle') ?><?= e(__('identity.links_title')) ?></div>
  <div class="card-body p-0">
    <?php if ($links === []): ?>
      <p class="text-muted small p-3 mb-0"><?= e(__('identity.no_links')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('identity.account')) ?></th>
              <th><?= e(__('identity.person')) ?></th>
              <th><?= e(__('identity.linked_at')) ?></th>
              <th><?= e(__('identity.linked_by')) ?></th>
              <th class="text-end"><?= e(__('identity.revoke')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($links as $link): ?>
              <tr>
                <td>
                  <strong><?= e((string) $link['user_name']) ?></strong>
                  <div class="small text-muted font-monospace"><?= e((string) $link['username']) ?></div>
                </td>
                <td>
                  <span class="badge text-bg-light"><?= e($typeLabel((string) $link['person_type'])) ?></span>
                  <?= e((string) ($link['person_name'] ?? '')) ?>
                </td>
                <td class="small font-monospace"><?= e((string) $link['linked_at']) ?></td>
                <td class="small"><?= e((string) ($link['linked_by_name'] ?? __('identity.system'))) ?></td>
                <td class="text-end">
                  <form method="post" action="/settings/identity/unlink" class="d-flex gap-2 justify-content-end">
                    <?= CsrfMiddleware::field() ?>
                    <input type="hidden" name="link_id" value="<?= (int) $link['id'] ?>">
                    <input type="text" class="form-control form-control-sm" name="reason" required
                           maxlength="255" placeholder="<?= e(__('identity.reason_placeholder')) ?>"
                           aria-label="<?= e(__('identity.reason_placeholder')) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('identity.revoke')) ?></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="card" id="revoked">
  <div class="card-header d-flex align-items-center gap-2"><?= icon('clock') ?><?= e(__('identity.revoked_title')) ?></div>
  <div class="card-body p-0">
    <?php if ($revoked === []): ?>
      <p class="text-muted small p-3 mb-0"><?= e(__('identity.no_revoked')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('identity.account')) ?></th>
              <th><?= e(__('identity.person')) ?></th>
              <th><?= e(__('identity.revoked_at')) ?></th>
              <th><?= e(__('identity.linked_by')) ?></th>
              <th><?= e(__('identity.reason')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($revoked as $link): ?>
              <tr>
                <td><?= e((string) $link['user_name']) ?></td>
                <td>
                  <span class="badge text-bg-light"><?= e($typeLabel((string) $link['person_type'])) ?></span>
                  <?= e((string) ($link['person_name'] ?? '')) ?>
                </td>
                <td class="small font-monospace"><?= e((string) $link['unlinked_at']) ?></td>
                <td class="small"><?= e((string) ($link['unlinked_by_name'] ?? __('identity.system'))) ?></td>
                <td class="small"><?= e((string) ($link['unlink_reason'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
