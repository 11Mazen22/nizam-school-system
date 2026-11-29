<?php
/**
 * Executive Office audit viewer.
 *
 * @var list<array<string,mixed>> $entries
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var array{q:string,action:string,entity_type:string,from:string,to:string} $filters
 * @var array{actions:list<string>,entity_types:list<string>} $facets
 */
$pageTitle = __('executive.audit.title');
$pageSubtitle = __('executive.audit.subtitle');
$activeNav = 'executive-audit';
require dirname(__DIR__) . '/layout/start.php';

$recordUrl = static function (array $entry): ?string {
    $id = (int) ($entry['entity_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $routes = [
        'executive_task' => '/executive/tasks/',
        'executive_decision' => '/executive/decisions/',
        'executive_meeting' => '/executive/meetings/',
        'executive_request' => '/executive/requests/',
        'executive_correspondence' => '/executive/correspondence/',
        'executive_document' => '/executive/documents/',
    ];
    $base = $routes[(string) ($entry['entity_type'] ?? '')] ?? null;
    return $base === null ? null : $base . $id;
};
$pageUrl = static function (int $target) use ($filters): string {
    $query = array_filter($filters, static fn (string $value): bool => $value !== '');
    $query['page'] = max(1, $target);
    return '/executive/audit?' . http_build_query($query);
};
?>

<section class="card mb-3" aria-labelledby="audit-filters-title">
  <div class="card-header">
    <?= icon('filter') ?>
    <span id="audit-filters-title"><?= e(__('executive.audit.filters')) ?></span>
    <span class="badge text-bg-light border ms-auto" dir="ltr"><?= (int) $total ?></span>
  </div>
  <div class="card-body">
    <form method="get" action="/executive/audit" class="row g-2 align-items-end">
      <div class="col-lg-3 col-md-6">
        <label class="form-label" for="audit-q"><?= e(__('common.search')) ?></label>
        <input class="form-control" id="audit-q" name="q" value="<?= e($filters['q']) ?>"
               placeholder="<?= e(__('executive.audit.search_placeholder')) ?>">
      </div>
      <div class="col-lg-2 col-md-6">
        <label class="form-label" for="audit-action"><?= e(__('executive.audit.action')) ?></label>
        <select class="form-select" id="audit-action" name="action">
          <option value=""><?= e(__('common.all')) ?></option>
          <?php foreach ($facets['actions'] as $action): ?>
            <option value="<?= e($action) ?>" <?= $filters['action'] === $action ? 'selected' : '' ?>><?= e($action) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-2 col-md-4">
        <label class="form-label" for="audit-entity"><?= e(__('executive.audit.entity')) ?></label>
        <select class="form-select" id="audit-entity" name="entity_type">
          <option value=""><?= e(__('common.all')) ?></option>
          <?php foreach ($facets['entity_types'] as $entity): ?>
            <option value="<?= e($entity) ?>" <?= $filters['entity_type'] === $entity ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $entity)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-2 col-md-4">
        <label class="form-label" for="audit-from"><?= e(__('executive.audit.from')) ?></label>
        <input class="form-control" type="date" id="audit-from" name="from" value="<?= e($filters['from']) ?>" dir="ltr">
      </div>
      <div class="col-lg-2 col-md-4">
        <label class="form-label" for="audit-to"><?= e(__('executive.audit.to')) ?></label>
        <input class="form-control" type="date" id="audit-to" name="to" value="<?= e($filters['to']) ?>" dir="ltr">
      </div>
      <div class="col-lg-1 col-md-12 d-flex gap-2">
        <button class="btn btn-primary flex-grow-1" type="submit" title="<?= e(__('common.filter')) ?>" aria-label="<?= e(__('common.filter')) ?>"><?= icon('filter') ?></button>
        <?php if (array_filter($filters, static fn (string $value): bool => $value !== '') !== []): ?>
          <a class="btn btn-outline-secondary" href="/executive/audit" title="<?= e(__('common.clear_filters')) ?>" aria-label="<?= e(__('common.clear_filters')) ?>"><?= icon('close') ?></a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</section>

<section class="card" aria-labelledby="audit-results-title">
  <div class="card-header">
    <?= icon('activity') ?>
    <span id="audit-results-title"><?= e(__('executive.audit.results')) ?></span>
    <span class="small text-muted ms-auto"><?= e(__('executive.audit.result_count', ['count' => (string) $total])) ?></span>
  </div>
  <?php if ($entries === []): ?>
    <div class="card-body n-empty">
      <div class="n-empty-icon"><?= icon('activity') ?></div>
      <p class="text-muted mb-0"><?= e(__('executive.audit.empty')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 n-table-stack">
        <thead>
          <tr>
            <th><?= e(__('executive.audit.when')) ?></th>
            <th><?= e(__('executive.audit.actor')) ?></th>
            <th><?= e(__('executive.audit.action')) ?></th>
            <th><?= e(__('executive.audit.record')) ?></th>
            <th><?= e(__('common.details')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($entries as $entry): ?>
            <?php
            $metadata = json_decode((string) ($entry['metadata'] ?? ''), true);
            $metadata = is_array($metadata) ? $metadata : [];
            $url = $recordUrl($entry);
            ?>
            <tr>
              <td data-label="<?= e(__('executive.audit.when')) ?>">
                <time dir="ltr" datetime="<?= e((string) $entry['created_at']) ?>"><?= e((string) $entry['created_at']) ?></time>
              </td>
              <td data-label="<?= e(__('executive.audit.actor')) ?>">
                <strong><?= e((string) ($entry['actor'] ?? __('executive.audit.system_actor'))) ?></strong>
                <?php if (!empty($entry['username'])): ?><small class="d-block text-muted" dir="ltr"><?= e((string) $entry['username']) ?></small><?php endif; ?>
              </td>
              <td data-label="<?= e(__('executive.audit.action')) ?>"><code dir="ltr"><?= e((string) $entry['action']) ?></code></td>
              <td data-label="<?= e(__('executive.audit.record')) ?>">
                <span><?= e(str_replace('_', ' ', (string) ($entry['entity_type'] ?? '—'))) ?></span>
                <?php if ((int) ($entry['entity_id'] ?? 0) > 0): ?>
                  <?php if ($url !== null): ?><a class="ms-1" href="<?= e($url) ?>" dir="ltr">#<?= (int) $entry['entity_id'] ?></a><?php else: ?><span class="ms-1" dir="ltr">#<?= (int) $entry['entity_id'] ?></span><?php endif; ?>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('common.details')) ?>">
                <?php if (!empty($entry['description'])): ?><p class="mb-1"><?= e((string) $entry['description']) ?></p><?php endif; ?>
                <?php if ($metadata !== [] || !empty($entry['ip_address'])): ?>
                  <details>
                    <summary class="small text-primary" style="cursor:pointer"><?= e(__('executive.audit.technical_details')) ?></summary>
                    <?php if ($metadata !== []): ?>
                      <dl class="row small mb-1 mt-2">
                        <?php foreach ($metadata as $key => $value): ?>
                          <dt class="col-sm-4"><code><?= e((string) $key) ?></code></dt>
                          <dd class="col-sm-8" dir="auto"><?= e(is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></dd>
                        <?php endforeach; ?>
                      </dl>
                    <?php endif; ?>
                    <?php if (!empty($entry['ip_address'])): ?><small class="text-muted" dir="ltr"><?= e(__('executive.audit.ip')) ?>: <?= e((string) $entry['ip_address']) ?></small><?php endif; ?>
                  </details>
                <?php elseif (empty($entry['description'])): ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php if ($pages > 1): ?>
  <nav class="mt-3" aria-label="<?= e(__('executive.pagination')) ?>">
    <ul class="pagination justify-content-center mb-0">
      <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl($page - 1)) ?>"><?= e(__('common.previous')) ?></a></li>
      <li class="page-item disabled"><span class="page-link" dir="ltr"><?= (int) $page ?> / <?= (int) $pages ?></span></li>
      <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl($page + 1)) ?>"><?= e(__('common.next')) ?></a></li>
    </ul>
  </nav>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
