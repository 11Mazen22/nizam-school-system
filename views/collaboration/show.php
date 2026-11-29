<?php
/**
 * One planning space: notes, replies, pinning and lifecycle.
 *
 * @var array<string,mixed> $space
 * @var list<array<string,mixed>> $notes
 * @var array<int,list<array<string,mixed>>> $replies
 * @var bool $canPost @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$isAr = currentLocale() === 'ar';
$pageTitle = $isAr ? (string) $space['name_ar'] : (string) $space['name_en'];
$activeNav = 'collaboration';
$pageSubtitle = (string) $space['code'];
$spaceActive = (int) $space['is_active'] === 1;

ob_start(); ?>
<a href="/collaboration" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('collaboration.back')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="card card-body mb-4">
  <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
    <div>
      <h2 class="h4 mb-1"><?= e($isAr ? (string) $space['name_ar'] : (string) $space['name_en']) ?></h2>
      <div class="small text-muted" dir="ltr"><?= e((string) $space['code']) ?></div>
      <?php if (!empty($space['subject_name'])): ?>
        <div class="small text-muted"><?= e(__('collaboration.subject')) ?>: <?= e((string) $space['subject_name']) ?></div>
      <?php endif; ?>
    </div>
    <div class="text-end small text-muted">
      <span class="badge text-bg-<?= $spaceActive ? 'success' : 'secondary' ?>">
        <?= e($spaceActive ? __('collaboration.status.active') : __('collaboration.status.inactive')) ?>
      </span>
      <div class="mt-2"><?= e(__('collaboration.created_by')) ?>: <?= e((string) ($space['creator_name'] ?? '—')) ?></div>
      <div dir="ltr"><?= e((string) $space['created_at']) ?></div>
    </div>
  </div>
  <?php if (!empty($space['description'])): ?>
    <p class="mt-3 mb-0"><?= nl2br(e((string) $space['description'])) ?></p>
  <?php endif; ?>
  <?php if ($canManage): ?>
    <form method="post" action="/collaboration/<?= (int) $space['id'] ?>/<?= $spaceActive ? 'deactivate' : 'activate' ?>" class="mt-3">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-sm btn-outline-<?= $spaceActive ? 'secondary' : 'success' ?>">
        <?= e($spaceActive ? __('collaboration.deactivate') : __('collaboration.activate')) ?>
      </button>
    </form>
  <?php endif; ?>
</div>

<?php if ($canPost && $spaceActive): ?>
  <div class="card card-body mb-4">
    <h2 class="h6 d-flex align-items-center gap-2"><?= icon('plus') ?><span><?= e(__('collaboration.add_note')) ?></span></h2>
    <form method="post" action="/collaboration/<?= (int) $space['id'] ?>/notes" class="row g-2 mt-1">
      <?= CsrfMiddleware::field() ?>
      <div class="col-12">
        <label class="form-label small" for="note-title"><?= e(__('collaboration.note_title')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="note-title" name="title" maxlength="190" required>
      </div>
      <div class="col-12">
        <label class="form-label small" for="note-body"><?= e(__('collaboration.note_body')) ?> <span class="text-danger">*</span></label>
        <textarea class="form-control" id="note-body" name="body" rows="4" required></textarea>
      </div>
      <div class="col-12">
        <button type="submit" class="btn btn-primary"><?= e(__('collaboration.post_note')) ?></button>
      </div>
    </form>
  </div>
<?php endif; ?>

<?php if ($notes === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('book-open', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('collaboration.empty_notes_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('collaboration.empty_notes_body')) ?></p>
  </div>
<?php else: ?>
  <?php foreach ($notes as $note): ?>
    <?php $noteId = (int) $note['id']; $pinned = (int) $note['is_pinned'] === 1; ?>
    <div class="card card-body mb-3">
      <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
        <div>
          <h3 class="h6 mb-1 d-flex align-items-center gap-2">
            <?php if ($pinned): ?><?= icon('star', 'text-warning') ?><?php endif; ?>
            <span><?= e((string) $note['title']) ?></span>
          </h3>
          <div class="small text-muted">
            <?= e((string) ($note['author_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $note['created_at']) ?></span>
            · <?= e(__('collaboration.reply_count', ['count' => (int) $note['reply_count']])) ?>
          </div>
        </div>
        <?php if ($canManage): ?>
          <form method="post" action="/collaboration/<?= (int) $space['id'] ?>/notes/<?= $noteId ?>/<?= $pinned ? 'unpin' : 'pin' ?>">
            <?= CsrfMiddleware::field() ?>
            <button type="submit" class="btn btn-sm btn-outline-<?= $pinned ? 'secondary' : 'warning' ?>">
              <?= e($pinned ? __('collaboration.unpin') : __('collaboration.pin')) ?>
            </button>
          </form>
        <?php endif; ?>
      </div>
      <div class="mt-2"><?= nl2br(e((string) $note['body'])) ?></div>

      <?php $noteReplies = $replies[$noteId] ?? []; ?>
      <?php if ($noteReplies !== []): ?>
        <ul class="list-unstyled mt-3 mb-0">
          <?php foreach ($noteReplies as $reply): ?>
            <li class="border-top py-2 small">
              <div><?= nl2br(e((string) $reply['body'])) ?></div>
              <div class="text-muted"><?= e((string) ($reply['author_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $reply['created_at']) ?></span></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if ($canPost && $spaceActive): ?>
        <details class="mt-3">
          <summary class="btn btn-sm btn-outline-primary"><?= e(__('collaboration.reply')) ?></summary>
          <form method="post" action="/collaboration/<?= (int) $space['id'] ?>/notes/<?= $noteId ?>/replies" class="mt-2">
            <?= CsrfMiddleware::field() ?>
            <textarea class="form-control form-control-sm mb-2" name="body" rows="2" maxlength="2000" required placeholder="<?= e(__('collaboration.reply_placeholder')) ?>"></textarea>
            <button type="submit" class="btn btn-sm btn-primary"><?= e(__('collaboration.post_reply')) ?></button>
          </form>
        </details>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
