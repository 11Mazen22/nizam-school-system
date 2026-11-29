<?php
/** @var array $document @var array $versions @var array $links @var array $linkable @var array $members @var array $departments @var bool $canManage @var bool $canConfidential */
use App\Middleware\CsrfMiddleware;

$pageTitle = $document['title'];
$activeNav = 'executive-documents';
$latest = $versions[0] ?? null;
$sizeLabel = static function (int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
};
$entityUrl = static fn (string $type, int $id): string => match ($type) {
    'task' => '/executive/tasks/' . $id,
    'decision' => '/executive/decisions/' . $id,
    'meeting' => '/executive/meetings/' . $id,
    'request' => '/executive/requests/' . $id,
    'correspondence' => '/executive/correspondence/' . $id,
    default => '#',
};
$entityKey = static fn (string $type): string => 'executive.documents.entity.' . $type;
ob_start(); ?><p class="n-hero-sub"><span dir="ltr"><?= e($document['reference']) ?></span> · <?= e(__('executive.documents.subtitle')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?>
<?php if ($latest !== null): ?><a class="btn btn-primary" href="/executive/documents/<?= (int) $document['id'] ?>/download"><?= icon('download') ?><?= e(__('executive.documents.download')) ?></a><?php endif; ?>
<a class="btn btn-outline-secondary" href="/executive/documents"><?= e(__('executive.back_to_list')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php';
?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= $document['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e(__('executive.documents.status.' . $document['status'])) ?></span>
  <span class="badge text-bg-<?= $document['confidentiality'] === 'restricted' ? 'danger' : 'secondary' ?>"><?= e(__('executive.documents.confidentiality.' . $document['confidentiality'])) ?></span>
  <span class="n-context-chip"><?= icon('file-text') ?><span dir="ltr"><?= e($document['reference']) ?></span></span>
  <?php if ($document['status'] === 'archived'): ?><span class="small text-muted"><?= e(__('executive.documents.archived_notice')) ?></span><?php endif; ?>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <section class="card mb-3" aria-labelledby="document-details-title">
      <div class="card-header"><?= icon('file-text') ?><span id="document-details-title"><?= e(__('executive.documents.metadata')) ?></span></div>
      <div class="card-body">
        <h2 class="h5"><?= e($document['title']) ?></h2>
        <p style="white-space: pre-line"><?= e($document['description'] ?? '') ?: '<span class="text-muted">' . e(__('executive.no_description')) . '</span>' ?></p>
        <dl class="row small mb-0">
          <dt class="col-sm-3"><?= e(__('executive.documents.category')) ?></dt><dd class="col-sm-9"><?= e(__('executive.documents.category.' . $document['category'])) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.owner')) ?></dt><dd class="col-sm-9"><?= e($document['owner_name'] ?? __('executive.none')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.department')) ?></dt><dd class="col-sm-9"><?= e($document['department_name_en'] !== null ? (currentLocale() === 'ar' ? $document['department_name_ar'] : $document['department_name_en']) : __('executive.none')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.created_by')) ?></dt><dd class="col-sm-9"><?= e($document['creator_name'] ?? '—') ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.created_at')) ?></dt><dd class="col-sm-9" dir="ltr"><?= e((string) $document['created_at']) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.updated_at')) ?></dt><dd class="col-sm-9" dir="ltr"><?= e((string) $document['updated_at']) ?></dd>
        </dl>
      </div>
    </section>

    <section class="card mb-3" id="versions" aria-labelledby="document-versions-title">
      <div class="card-header"><?= icon('archive') ?><span id="document-versions-title"><?= e(__('executive.documents.versions')) ?></span><span class="badge text-bg-light ms-auto"><?= count($versions) ?></span></div>
      <?php if ($versions === []): ?>
        <div class="card-body text-muted"><?= e(__('executive.documents.no_versions')) ?></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle n-table-stack mb-0">
            <thead><tr><th><?= e(__('executive.documents.version')) ?></th><th><?= e(__('executive.documents.file')) ?></th><th><?= e(__('executive.documents.size')) ?></th><th><?= e(__('executive.documents.uploaded_by')) ?></th><th class="text-end"><?= e(__('executive.documents.download')) ?></th></tr></thead>
            <tbody>
              <?php foreach ($versions as $index => $version): ?>
                <tr>
                  <td data-label="<?= e(__('executive.documents.version')) ?>"><strong dir="ltr">v<?= (int) $version['version_no'] ?></strong><?php if ($index === 0): ?> <span class="badge text-bg-primary"><?= e(__('executive.documents.latest')) ?></span><?php endif; ?></td>
                  <td data-label="<?= e(__('executive.documents.file')) ?>"><span><?= e($version['original_name']) ?></span><div class="small text-muted"><?= e($version['mime_type']) ?> · <span class="mono" dir="ltr" title="<?= e($version['checksum_sha256']) ?>"><?= e(substr($version['checksum_sha256'], 0, 12)) ?>…</span></div></td>
                  <td data-label="<?= e(__('executive.documents.size')) ?>" dir="ltr"><?= e($sizeLabel((int) $version['size_bytes'])) ?></td>
                  <td data-label="<?= e(__('executive.documents.uploaded_by')) ?>"><?= e($version['uploaded_by_name'] ?? '—') ?><div class="small text-muted" dir="ltr"><?= e((string) $version['created_at']) ?></div></td>
                  <td data-label="<?= e(__('executive.documents.download')) ?>" class="text-end"><a class="btn btn-sm btn-outline-primary" href="/executive/documents/<?= (int) $document['id'] ?>/download?version=<?= (int) $version['version_no'] ?>"><?= icon('download') ?><?= e(__('executive.documents.download')) ?></a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      <?php if ($canManage && $document['status'] === 'active'): ?>
        <div class="card-body border-top">
          <form method="post" action="/executive/documents/<?= (int) $document['id'] ?>/version" enctype="multipart/form-data" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-9"><label class="form-label" for="new-version"><?= e(__('executive.documents.new_version')) ?></label><input class="form-control" id="new-version" name="file" type="file" required accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.jpg,.jpeg,.png"><div class="form-text"><?= e(__('executive.documents.file_hint')) ?></div></div>
            <div class="col-md-3 d-grid"><button class="btn btn-outline-primary" type="submit"><?= icon('upload') ?><?= e(__('executive.documents.add_version')) ?></button></div>
          </form>
        </div>
      <?php endif; ?>
    </section>

    <section class="card" id="links" aria-labelledby="document-links-title">
      <div class="card-header"><?= icon('external-link') ?><span id="document-links-title"><?= e(__('executive.documents.links')) ?></span></div>
      <div class="card-body">
        <?php if ($links === []): ?><p class="text-muted"><?= e(__('executive.documents.no_links')) ?></p><?php else: ?>
          <ul class="list-group list-group-flush mb-3">
            <?php foreach ($links as $link): ?>
              <li class="list-group-item d-flex flex-wrap gap-2 align-items-center px-0">
                <span class="badge text-bg-light"><?= e(__($entityKey($link['entity_type']))) ?></span>
                <?php if ($link['label'] !== null): ?><a href="<?= e($entityUrl($link['entity_type'], (int) $link['entity_id'])) ?>"><?= e($link['label']) ?></a><?php else: ?><span class="text-muted">#<?= (int) $link['entity_id'] ?></span><?php endif; ?>
                <small class="text-muted ms-auto"><?= e($link['linked_by'] ?? '') ?> · <span dir="ltr"><?= e((string) $link['created_at']) ?></span></small>
                <?php if ($canManage): ?>
                  <form method="post" action="/executive/documents/<?= (int) $document['id'] ?>/unlink" class="m-0">
                    <?= CsrfMiddleware::field() ?>
                    <input type="hidden" name="entity" value="<?= e($link['entity_type'] . ':' . (int) $link['entity_id']) ?>">
                    <button class="btn btn-sm btn-ghost text-danger" type="submit" aria-label="<?= e(__('executive.documents.unlink')) ?>"><?= icon('close') ?></button>
                  </form>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if ($canManage): ?>
          <form method="post" action="/executive/documents/<?= (int) $document['id'] ?>/link" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-9">
              <label class="form-label" for="link-entity"><?= e(__('executive.documents.link_to')) ?></label>
              <select class="form-select" id="link-entity" name="entity" required>
                <option value=""><?= e(__('executive.select')) ?></option>
                <?php foreach ($linkable as $type => $rows): ?>
                  <?php if ($rows === []) { continue; } ?>
                  <optgroup label="<?= e(__($entityKey($type))) ?>">
                    <?php foreach ($rows as $row): ?><option value="<?= e($type . ':' . (int) $row['id']) ?>"><?= e($row['label']) ?></option><?php endforeach; ?>
                  </optgroup>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3 d-grid"><button class="btn btn-outline-primary" type="submit"><?= icon('plus') ?><?= e(__('executive.documents.link')) ?></button></div>
          </form>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-xl-4">
    <?php if ($canManage): ?>
      <section class="card mb-3" aria-labelledby="document-manage-title">
        <div class="card-header"><?= icon('settings') ?><span id="document-manage-title"><?= e(__('executive.documents.manage')) ?></span></div>
        <div class="card-body">
          <?php if ($document['status'] === 'active'): ?>
            <form method="post" action="/executive/documents/<?= (int) $document['id'] ?>/archive" data-confirm="<?= e(__('executive.documents.confirm_archive')) ?>" class="m-0">
              <?= CsrfMiddleware::field() ?>
              <button class="btn btn-outline-danger w-100" type="submit"><?= icon('archive') ?><?= e(__('executive.documents.archive')) ?></button>
            </form>
          <?php else: ?>
            <form method="post" action="/executive/documents/<?= (int) $document['id'] ?>/restore" class="m-0">
              <?= CsrfMiddleware::field() ?>
              <button class="btn btn-outline-success w-100" type="submit"><?= icon('unarchive') ?><?= e(__('executive.documents.restore')) ?></button>
            </form>
          <?php endif; ?>
        </div>
      </section>

      <details class="card">
        <summary class="card-header" style="cursor:pointer"><?= icon('edit') ?><?= e(__('executive.documents.edit_metadata')) ?></summary>
        <div class="card-body">
          <form method="post" action="/executive/documents/<?= (int) $document['id'] ?>">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label" for="edit-doc-title"><?= e(__('executive.documents.document_title')) ?></label>
            <input class="form-control mb-2" id="edit-doc-title" name="title" maxlength="200" required value="<?= e($document['title']) ?>">
            <label class="form-label" for="edit-doc-description"><?= e(__('executive.description')) ?></label>
            <textarea class="form-control mb-2" id="edit-doc-description" name="description" rows="3"><?= e($document['description'] ?? '') ?></textarea>
            <label class="form-label" for="edit-doc-category"><?= e(__('executive.documents.category')) ?></label>
            <select class="form-select mb-2" id="edit-doc-category" name="category">
              <?php foreach (\App\Services\ExecutiveDocumentService::CATEGORIES as $category): ?><option value="<?= e($category) ?>" <?= $document['category'] === $category ? 'selected' : '' ?>><?= e(__('executive.documents.category.' . $category)) ?></option><?php endforeach; ?>
            </select>
            <label class="form-label" for="edit-doc-confidentiality"><?= e(__('executive.documents.confidentiality')) ?></label>
            <select class="form-select mb-2" id="edit-doc-confidentiality" name="confidentiality">
              <option value="normal" <?= $document['confidentiality'] === 'normal' ? 'selected' : '' ?>><?= e(__('executive.documents.confidentiality.normal')) ?></option>
              <?php if ($canConfidential): ?><option value="restricted" <?= $document['confidentiality'] === 'restricted' ? 'selected' : '' ?>><?= e(__('executive.documents.confidentiality.restricted')) ?></option><?php endif; ?>
            </select>
            <label class="form-label" for="edit-doc-owner"><?= e(__('executive.owner')) ?></label>
            <select class="form-select mb-2" id="edit-doc-owner" name="owner_membership_id">
              <option value=""><?= e(__('executive.none')) ?></option>
              <?php foreach ($members as $member): ?><option value="<?= (int) $member['id'] ?>" <?= (int) $document['owner_membership_id'] === (int) $member['id'] ? 'selected' : '' ?>><?= e($member['person_name']) ?></option><?php endforeach; ?>
            </select>
            <label class="form-label" for="edit-doc-department"><?= e(__('executive.department')) ?></label>
            <select class="form-select mb-3" id="edit-doc-department" name="department_id">
              <option value=""><?= e(__('executive.none')) ?></option>
              <?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= (int) $document['department_id'] === (int) $department['id'] ? 'selected' : '' ?>><?= e(currentLocale() === 'ar' ? $department['name_ar'] : $department['name_en']) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-primary w-100" type="submit"><?= e(__('common.save')) ?></button>
          </form>
        </div>
      </details>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
