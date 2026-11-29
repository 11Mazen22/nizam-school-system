<?php
/** @var array $documents @var int $total @var int $page @var int $pages @var array $filters @var array $categories @var bool $canManage @var array $members @var array $departments @var bool $canConfidential */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('executive.documents.title');
$activeNav = 'executive-documents';
$pageSubtitle = __('executive.documents.subtitle');
$confidentialityBadge = static fn (string $value): string => $value === 'restricted' ? 'danger' : 'secondary';
$pageUrl = static function (int $target) use ($filters): string {
    return '/executive/documents?' . http_build_query(array_filter([
        'status' => $filters['status'] ?? '',
        'category' => $filters['category'] ?? '',
        'q' => $filters['q'] ?? '',
        'page' => $target,
    ], static fn ($value): bool => $value !== '' && $value !== null));
};
require dirname(__DIR__, 2) . '/layout/start.php';
?>

<div class="row g-3 mb-4">
  <div class="col-sm-4">
    <div class="n-stat-card"><span class="n-stat-label"><?= e(__('executive.documents.title')) ?></span><strong class="n-stat-value"><?= (int) $total ?></strong><span class="n-stat-hint"><?= e(__('executive.documents.matching')) ?></span></div>
  </div>
  <div class="col-sm-4">
    <div class="n-stat-card"><span class="n-stat-label"><?= e(__('executive.documents.confidentiality')) ?></span><strong class="n-stat-value"><?= e(__('executive.documents.confidentiality.restricted')) ?></strong><span class="n-stat-hint"><?= e(__('executive.documents.restricted_hint')) ?></span></div>
  </div>
  <div class="col-sm-4">
    <div class="n-stat-card"><span class="n-stat-label"><?= e(__('executive.documents.versions')) ?></span><strong class="n-stat-value"><?= icon('file-text') ?></strong><span class="n-stat-hint"><?= e(__('executive.documents.version_hint')) ?></span></div>
  </div>
</div>
<p class="small text-muted d-block mt-3"><?= e(__('executive.documents.owner_hint')) ?></p>

<?php if ($canManage): ?>
<details class="card mb-4" id="upload" <?= $documents === [] ? 'open' : '' ?>>
  <summary class="card-header" style="cursor:pointer"><?= icon('upload') ?><span><?= e(__('executive.documents.upload')) ?></span></summary>
  <div class="card-body">
    <form method="post" action="/executive/documents" enctype="multipart/form-data" class="row g-3">
      <?= CsrfMiddleware::field() ?>
      <div class="col-lg-6">
        <label class="form-label" for="doc-title"><?= e(__('executive.documents.document_title')) ?></label>
        <input class="form-control" id="doc-title" name="title" maxlength="200" required>
      </div>
      <div class="col-lg-3">
        <label class="form-label" for="doc-category"><?= e(__('executive.documents.category')) ?></label>
        <select class="form-select" id="doc-category" name="category">
          <?php foreach ($categories as $category): ?><option value="<?= e($category) ?>"><?= e(__('executive.documents.category.' . $category)) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-3">
        <label class="form-label" for="doc-confidentiality"><?= e(__('executive.documents.confidentiality')) ?></label>
        <select class="form-select" id="doc-confidentiality" name="confidentiality">
          <option value="normal"><?= e(__('executive.documents.confidentiality.normal')) ?></option>
          <?php if ($canConfidential): ?><option value="restricted"><?= e(__('executive.documents.confidentiality.restricted')) ?></option><?php endif; ?>
        </select>
      </div>
      <div class="col-12">
        <label class="form-label" for="doc-description"><?= e(__('executive.description')) ?></label>
        <textarea class="form-control" id="doc-description" name="description" rows="2" maxlength="5000"></textarea>
      </div>
      <div class="col-lg-4">
        <label class="form-label" for="doc-owner"><?= e(__('executive.owner')) ?></label>
        <select class="form-select" id="doc-owner" name="owner_membership_id">
          <option value=""><?= e(__('executive.none')) ?></option>
          <?php foreach ($members as $member): ?><option value="<?= (int) $member['id'] ?>"><?= e($member['person_name']) ?> — <?= e(currentLocale() === 'ar' ? $member['position_name_ar'] : $member['position_name_en']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-4">
        <label class="form-label" for="doc-department"><?= e(__('executive.department')) ?></label>
        <select class="form-select" id="doc-department" name="department_id">
          <option value=""><?= e(__('executive.none')) ?></option>
          <?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>"><?= e(currentLocale() === 'ar' ? $department['name_ar'] : $department['name_en']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-4">
        <label class="form-label" for="doc-file"><?= e(__('executive.documents.file')) ?></label>
        <input class="form-control" id="doc-file" name="file" type="file" required accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.jpg,.jpeg,.png">
        <div class="form-text"><?= e(__('executive.documents.file_hint')) ?></div>
      </div>
      <div class="col-12 d-flex justify-content-end">
        <button class="btn btn-primary" type="submit"><?= icon('upload') ?><?= e(__('executive.documents.upload')) ?></button>
      </div>
    </form>
  </div>
</details>
<?php endif; ?>

<form class="card card-body mb-4" method="get" action="/executive/documents">
  <div class="row g-2 align-items-end">
    <div class="col-md-5">
      <label class="form-label" for="doc-q"><?= e(__('executive.search')) ?></label>
      <input class="form-control" id="doc-q" name="q" value="<?= e((string) ($filters['q'] ?? '')) ?>" placeholder="<?= e(__('executive.documents.search_hint')) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label" for="doc-filter-category"><?= e(__('executive.documents.category')) ?></label>
      <select class="form-select" id="doc-filter-category" name="category">
        <option value=""><?= e(__('executive.all')) ?></option>
        <?php foreach ($categories as $category): ?><option value="<?= e($category) ?>" <?= ($filters['category'] ?? '') === $category ? 'selected' : '' ?>><?= e(__('executive.documents.category.' . $category)) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label" for="doc-filter-status"><?= e(__('executive.status')) ?></label>
      <select class="form-select" id="doc-filter-status" name="status">
        <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>><?= e(__('executive.documents.status.active')) ?></option>
        <option value="archived" <?= ($filters['status'] ?? '') === 'archived' ? 'selected' : '' ?>><?= e(__('executive.documents.status.archived')) ?></option>
        <option value="" <?= ($filters['status'] ?? '') === '' ? 'selected' : '' ?>><?= e(__('executive.all')) ?></option>
      </select>
    </div>
    <div class="col-md-2 d-grid"><button class="btn btn-outline-primary" type="submit"><?= icon('filter') ?><?= e(__('executive.filter')) ?></button></div>
  </div>
</form>

<?php if ($documents === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('file-text', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('executive.documents.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('executive.documents.empty_description')) ?></p>
  </div>
<?php else: ?>
  <div class="n-data-panel">
    <div class="table-responsive">
      <table class="table table-hover align-middle n-table-stack mb-0">
        <thead><tr>
          <th><?= e(__('executive.documents.document')) ?></th>
          <th><?= e(__('executive.documents.category')) ?></th>
          <th><?= e(__('executive.owner')) ?></th>
          <th><?= e(__('executive.documents.versions')) ?></th>
          <th><?= e(__('executive.documents.confidentiality')) ?></th>
          <th><?= e(__('executive.status')) ?></th>
          <th class="text-end"><?= e(__('executive.updated_at')) ?></th>
        </tr></thead>
        <tbody>
          <?php foreach ($documents as $document): ?>
            <tr>
              <td data-label="<?= e(__('executive.documents.document')) ?>">
                <a class="fw-semibold" href="/executive/documents/<?= (int) $document['id'] ?>"><?= e($document['title']) ?></a>
                <div class="small text-muted"><span dir="ltr"><?= e($document['reference']) ?></span><?php if (!empty($document['latest_file'])): ?> · <?= e(mb_substr((string) $document['latest_file'], 0, 48)) ?><?php endif; ?></div>
              </td>
              <td data-label="<?= e(__('executive.documents.category')) ?>"><span class="badge text-bg-light"><?= e(__('executive.documents.category.' . $document['category'])) ?></span></td>
              <td data-label="<?= e(__('executive.owner')) ?>"><?= e($document['owner_name'] ?? __('executive.none')) ?></td>
              <td data-label="<?= e(__('executive.documents.versions')) ?>"><span dir="ltr"><?= (int) $document['version_count'] ?></span> · <span class="small text-muted"><?= (int) $document['link_count'] ?> <?= e(__('executive.documents.links')) ?></span></td>
              <td data-label="<?= e(__('executive.documents.confidentiality')) ?>"><span class="badge text-bg-<?= e($confidentialityBadge($document['confidentiality'])) ?>"><?= e(__('executive.documents.confidentiality.' . $document['confidentiality'])) ?></span></td>
              <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-<?= $document['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e(__('executive.documents.status.' . $document['status'])) ?></span></td>
              <td data-label="<?= e(__('executive.updated_at')) ?>" class="text-end small text-muted" dir="ltr"><?= e((string) $document['updated_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="mt-3" aria-label="<?= e(__('common.pagination')) ?>">
      <ul class="pagination justify-content-center mb-0">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl($page - 1)) ?>"><?= e(__('common.previous')) ?></a></li>
        <li class="page-item disabled"><span class="page-link"><?= (int) $page ?> / <?= (int) $pages ?></span></li>
        <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl($page + 1)) ?>"><?= e(__('common.next')) ?></a></li>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
