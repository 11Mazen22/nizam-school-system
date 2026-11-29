<?php
/**
 * Institutional source registry (REQ-26.1).
 *
 * @var array{total:int,active:int,personal:int,retired:int,overdue:int} $counts
 * @var list<array<string,mixed>> $sources
 * @var list<string> $kinds
 * @var string $status
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('sources.title');
$pageSubtitle = __('sources.subtitle');
$activeNav = 'sources';
require dirname(__DIR__) . '/layout/start.php';

$today = date('Y-m-d');
?>

<div class="alert alert-light border small mb-4">
  <?= icon('database') ?>
  <?= e(__('sources.scope_note')) ?>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
      ['label' => __('sources.stat_active'), 'value' => $counts['active'], 'tone' => 'success'],
      ['label' => __('sources.stat_personal'), 'value' => $counts['personal'], 'tone' => 'warning'],
      ['label' => __('sources.stat_overdue'), 'value' => $counts['overdue'], 'tone' => 'danger'],
      ['label' => __('sources.stat_retired'), 'value' => $counts['retired'], 'tone' => 'secondary'],
  ] as $card): ?>
    <div class="col-6 col-xl-3">
      <div class="card h-100"><div class="card-body">
        <div class="small text-muted"><?= e($card['label']) ?></div>
        <div class="fs-3 fw-semibold text-<?= e($card['tone']) ?>"><?= (int) $card['value'] ?></div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>

<section class="card mb-4" id="new">
  <div class="card-header d-inline-flex align-items-center gap-2"><?= icon('plus') ?><?= e(__('sources.add_title')) ?></div>
  <div class="card-body">
    <form method="post" action="/sources" class="row g-3">
      <?= CsrfMiddleware::field() ?>
      <div class="col-12 col-md-6">
        <label class="form-label" for="sourceName"><?= e(__('sources.name')) ?></label>
        <input class="form-control" id="sourceName" name="name" minlength="3" maxlength="150" required>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label" for="sourceKind"><?= e(__('sources.kind')) ?></label>
        <select class="form-select" id="sourceKind" name="kind" required>
          <?php foreach ($kinds as $kind): ?>
            <option value="<?= e($kind) ?>"><?= e(__('sources.kind.' . $kind)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label" for="sourceOwner"><?= e(__('sources.owner')) ?></label>
        <input class="form-control" id="sourceOwner" name="owner_name" minlength="3" maxlength="150" required>
        <div class="form-text"><?= e(__('sources.owner_hint')) ?></div>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label" for="sourceLocation"><?= e(__('sources.location')) ?></label>
        <input class="form-control" id="sourceLocation" name="location" minlength="3" maxlength="255" required>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label" for="sourceAccess"><?= e(__('sources.access_method')) ?></label>
        <input class="form-control" id="sourceAccess" name="access_method" maxlength="200">
      </div>
      <div class="col-12 col-md-6 d-flex align-items-end">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" value="1" id="sourcePersonal" name="contains_personal_data">
          <label class="form-check-label" for="sourcePersonal"><?= e(__('sources.contains_personal_data')) ?></label>
        </div>
      </div>
      <div class="col-12">
        <label class="form-label" for="sourceCategories"><?= e(__('sources.data_categories')) ?></label>
        <input class="form-control" id="sourceCategories" name="data_categories" maxlength="300">
        <div class="form-text"><?= e(__('sources.data_categories_hint')) ?></div>
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label" for="sourceReviewed"><?= e(__('sources.last_reviewed_on')) ?></label>
        <input type="date" class="form-control" id="sourceReviewed" name="last_reviewed_on" value="<?= e($today) ?>" max="<?= e($today) ?>" required>
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label" for="sourceNext"><?= e(__('sources.next_review_on')) ?></label>
        <input type="date" class="form-control" id="sourceNext" name="next_review_on" min="<?= e($today) ?>">
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label" for="sourceNotes"><?= e(__('sources.notes')) ?></label>
        <input class="form-control" id="sourceNotes" name="notes" maxlength="1000">
      </div>
      <div class="col-12">
        <button type="submit" class="btn btn-primary"><?= e(__('sources.save')) ?></button>
      </div>
    </form>
  </div>
</section>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h2 class="h5 mb-0"><?= e(__('sources.list_title')) ?></h2>
  <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(__('sources.filter')) ?>">
    <a class="btn btn-outline-secondary <?= $status === '' ? 'active' : '' ?>" href="/sources"><?= e(__('sources.filter_all')) ?></a>
    <a class="btn btn-outline-secondary <?= $status === 'active' ? 'active' : '' ?>" href="/sources?status=active"><?= e(__('sources.filter_active')) ?></a>
    <a class="btn btn-outline-secondary <?= $status === 'retired' ? 'active' : '' ?>" href="/sources?status=retired"><?= e(__('sources.filter_retired')) ?></a>
  </div>
</div>

<section class="card">
  <div class="card-body p-0">
    <?php if ($sources === []): ?>
      <p class="small text-muted p-3 mb-0"><?= e(__('sources.empty')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('sources.name')) ?></th>
              <th><?= e(__('sources.owner')) ?></th>
              <th><?= e(__('sources.location')) ?></th>
              <th><?= e(__('sources.personal_data')) ?></th>
              <th><?= e(__('sources.last_reviewed_on')) ?></th>
              <th><?= e(__('sources.state')) ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($sources as $row): ?>
              <?php
              $overdue = (string) $row['status'] === 'active'
                  && !empty($row['next_review_on'])
                  && (string) $row['next_review_on'] < $today;
              ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e((string) $row['name']) ?></div>
                  <div class="small text-muted"><?= e(__('sources.kind.' . $row['kind'])) ?></div>
                </td>
                <td class="small">
                  <?= e((string) $row['owner_name']) ?>
                  <?php if (!empty($row['access_method'])): ?>
                    <div class="text-muted"><?= e((string) $row['access_method']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="small">
                  <span dir="ltr"><?= e((string) $row['location']) ?></span>
                  <?php if (!empty($row['notes'])): ?>
                    <div class="text-muted"><?= e((string) $row['notes']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="small">
                  <?php if ((int) $row['contains_personal_data'] === 1): ?>
                    <span class="badge text-bg-warning"><?= e(__('sources.personal_yes')) ?></span>
                    <?php if (!empty($row['data_categories'])): ?>
                      <div class="text-muted"><?= e((string) $row['data_categories']) ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="badge text-bg-light border"><?= e(__('sources.personal_no')) ?></span>
                  <?php endif; ?>
                </td>
                <td class="small">
                  <span dir="ltr"><?= e((string) $row['last_reviewed_on']) ?></span>
                  <?php if (!empty($row['next_review_on'])): ?>
                    <div class="<?= $overdue ? 'text-danger fw-semibold' : 'text-muted' ?>" dir="ltr">
                      <?= e((string) $row['next_review_on']) ?>
                      <?php if ($overdue): ?>· <?= e(__('sources.overdue')) ?><?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge text-bg-<?= (string) $row['status'] === 'active' ? 'success' : 'secondary' ?>">
                    <?= e(__('sources.state.' . $row['status'])) ?>
                  </span>
                  <?php if ((string) $row['status'] === 'retired' && !empty($row['retired_reason'])): ?>
                    <div class="small text-muted"><?= e((string) $row['retired_reason']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ((string) $row['status'] === 'active'): ?>
                    <details class="mb-2">
                      <summary class="small text-primary"><?= e(__('sources.review')) ?></summary>
                      <form method="post" action="/sources/<?= (int) $row['id'] ?>/review" class="mt-2 text-start" style="min-width:16rem">
                        <?= CsrfMiddleware::field() ?>
                        <label class="form-label small" for="rv_<?= (int) $row['id'] ?>"><?= e(__('sources.last_reviewed_on')) ?></label>
                        <input type="date" class="form-control form-control-sm mb-2" id="rv_<?= (int) $row['id'] ?>" name="last_reviewed_on" value="<?= e($today) ?>" max="<?= e($today) ?>" required>
                        <label class="form-label small" for="rn_<?= (int) $row['id'] ?>"><?= e(__('sources.next_review_on')) ?></label>
                        <input type="date" class="form-control form-control-sm mb-2" id="rn_<?= (int) $row['id'] ?>" name="next_review_on" min="<?= e($today) ?>">
                        <label class="form-label small" for="rm_<?= (int) $row['id'] ?>"><?= e(__('sources.notes')) ?></label>
                        <input class="form-control form-control-sm mb-2" id="rm_<?= (int) $row['id'] ?>" name="notes" maxlength="1000">
                        <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('sources.save_review')) ?></button>
                      </form>
                    </details>
                    <details>
                      <summary class="small text-danger"><?= e(__('sources.retire')) ?></summary>
                      <form method="post" action="/sources/<?= (int) $row['id'] ?>/retire" class="mt-2 text-start" style="min-width:16rem">
                        <?= CsrfMiddleware::field() ?>
                        <label class="form-label small" for="rd_<?= (int) $row['id'] ?>"><?= e(__('sources.retired_on')) ?></label>
                        <input type="date" class="form-control form-control-sm mb-2" id="rd_<?= (int) $row['id'] ?>" name="retired_on" value="<?= e($today) ?>" max="<?= e($today) ?>" required>
                        <label class="form-label small" for="rr_<?= (int) $row['id'] ?>"><?= e(__('sources.reason')) ?></label>
                        <textarea class="form-control form-control-sm mb-2" id="rr_<?= (int) $row['id'] ?>" name="reason" rows="2" minlength="5" maxlength="500" required></textarea>
                        <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('sources.confirm_retire')) ?></button>
                      </form>
                    </details>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
