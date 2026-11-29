<?php
/**
 * Document list for a task, decision, meeting, request or letter.
 *
 * Shows the documents already linked to this record, and -- when the person
 * may manage documents -- lets them attach one from here. A staff member
 * recording what a task produced should not have to leave the task, create a
 * document elsewhere, then come back and find it in a link picker.
 *
 * Included by tasks/show.php and correspondence/show.php only, so it never
 * relies on variables those views do not set.
 *
 * @var array $documents
 * @var string $documentEntityType
 * @var int $documentEntityId
 * @var bool|null $canAttach
 * @var list<string>|null $attachCategories
 */
use App\Middleware\CsrfMiddleware;

$documents = $documents ?? [];
$canAttach = $canAttach ?? false;
$attachCategories = $attachCategories ?? [];
$attachedTo = (string) $documentEntityType . '-' . (int) $documentEntityId;
// Only these record types have an attach route; for the rest the card stays a
// read-only list, so the form can never post to a URL that does not exist.
$attachPath = [
    'task' => '/executive/tasks/' . (int) $documentEntityId . '/attach',
    'correspondence' => '/executive/correspondence/' . (int) $documentEntityId . '/attach',
][(string) $documentEntityType] ?? null;
?>
<section class="card mt-3" id="documents" aria-labelledby="linked-documents-title">
  <div class="card-header">
    <?= icon('file-text') ?>
    <span id="linked-documents-title"><?= e(__('executive.documents.links')) ?></span>
    <span class="badge text-bg-light ms-auto" dir="ltr"><?= count($documents) ?></span>
  </div>

  <?php if ($documents === []): ?>
    <div class="card-body py-2">
      <p class="small text-muted mb-0"><?= e(__('executive.documents.none_linked')) ?></p>
    </div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($documents as $document): ?>
        <li class="list-group-item d-flex flex-wrap gap-2 align-items-center">
          <a class="fw-semibold" href="/executive/documents/<?= (int) $document['id'] ?>"><?= e($document['title']) ?></a>
          <span class="small text-muted" dir="ltr"><?= e($document['reference']) ?></span>
          <?php if ((string) ($document['confidentiality'] ?? '') === 'restricted'): ?>
            <span class="badge text-bg-danger"><?= e(__('executive.documents.confidential_short')) ?></span>
          <?php endif; ?>
          <span class="ms-auto badge text-bg-light" dir="ltr">v<?= (int) $document['version_count'] ?></span>
          <a class="btn btn-sm btn-outline-primary" href="/executive/documents/<?= (int) $document['id'] ?>/download"><?= icon('download') ?><?= e(__('executive.documents.download')) ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php if ($canAttach && $attachPath !== null): ?>
    <div class="card-body border-top">
      <form method="post" enctype="multipart/form-data" action="<?= e($attachPath) ?>" class="row g-2 align-items-end">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-4">
          <label class="form-label small" for="attachTitle-<?= e($attachedTo) ?>"><?= e(__('executive.documents.title')) ?></label>
          <input type="text" class="form-control form-control-sm" id="attachTitle-<?= e($attachedTo) ?>"
                 name="title" maxlength="200" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small" for="attachFile-<?= e($attachedTo) ?>"><?= e(__('executive.documents.file')) ?></label>
          <input type="file" class="form-control form-control-sm" id="attachFile-<?= e($attachedTo) ?>" name="file" required
                 accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.jpg,.jpeg,.png">
        </div>
        <div class="col-md-2">
          <label class="form-label small" for="attachCategory-<?= e($attachedTo) ?>"><?= e(__('executive.documents.category')) ?></label>
          <select class="form-select form-select-sm" id="attachCategory-<?= e($attachedTo) ?>" name="category">
            <?php foreach ($attachCategories as $category): ?>
              <option value="<?= e($category) ?>"><?= e(__('executive.documents.category.' . $category)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small" for="attachConfidentiality-<?= e($attachedTo) ?>"><?= e(__('executive.documents.confidentiality')) ?></label>
          <select class="form-select form-select-sm" id="attachConfidentiality-<?= e($attachedTo) ?>" name="confidentiality">
            <?php foreach (['normal', 'restricted'] as $level): ?>
              <option value="<?= e($level) ?>"><?= e(__('executive.confidentiality.' . $level)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12">
          <div class="form-text"><?= e(__('executive.documents.attach_hint')) ?></div>
          <button type="submit" class="btn btn-sm btn-outline-primary mt-1">
            <?= icon('upload') ?><?= e(__('executive.documents.attach')) ?>
          </button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>
