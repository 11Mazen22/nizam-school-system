<?php
/** @var array $meeting @var array $attendees @var array $actionItems @var array $decisions @var array $members @var bool $isManager */
use App\Middleware\CsrfMiddleware;
$pageTitle = $meeting['title'];
$activeNav = 'executive-meetings';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.meetings.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= e($meeting['status'] === 'held' ? 'success' : ($meeting['status'] === 'cancelled' ? 'secondary' : 'primary')) ?>"><?= e(__('executive.meeting_status.' . $meeting['status'])) ?></span>
  <span class="badge text-bg-info"><?= e(__('executive.meeting_type.' . $meeting['type'])) ?></span>
  <span class="n-context-chip"><?= icon('calendar') ?><span dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $meeting['scheduled_at']))) ?></span></span>
  <?php if (!empty($meeting['location'])): ?><span class="n-context-chip"><?= icon('home') ?><?= e($meeting['location']) ?></span><?php endif; ?>
  <a class="btn btn-sm btn-ghost ms-auto" href="/executive/meetings"><?= e(__('executive.back_to_list')) ?></a>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <section class="card mb-3">
      <div class="card-body">
        <h2 class="h5"><?= e($meeting['title']) ?></h2>
        <?php if (!empty($meeting['purpose'])): ?><p class="mb-2" style="white-space: pre-line"><?= e($meeting['purpose']) ?></p><?php endif; ?>
        <p class="small text-muted mb-0"><?= e(__('executive.meetings.organizer')) ?>: <?= e($meeting['organizer_name'] ?? '—') ?></p>
        <?php if ($isManager && $meeting['status'] === 'scheduled'): ?>
          <form method="post" action="/executive/meetings/<?= (int) $meeting['id'] ?>/held" class="mt-2"><?= CsrfMiddleware::field() ?><button class="btn btn-sm btn-outline-success" type="submit"><?= icon('check') ?><?= e(__('executive.meetings.mark_held')) ?></button></form>
        <?php endif; ?>
      </div>
    </section>

    <section class="card mb-3" id="attendance" aria-labelledby="attendance-title">
      <div class="card-header"><?= icon('users') ?><span id="attendance-title"><?= e(__('executive.meetings.attendance')) ?></span></div>
      <?php if ($attendees === []): ?><div class="card-body text-muted"><?= e(__('executive.meetings.no_attendees')) ?></div><?php else: ?>
        <div class="table-responsive"><table class="table align-middle mb-0">
          <thead><tr><th><?= e(__('executive.member')) ?></th><th><?= e(__('executive.position')) ?></th><th><?= e(__('executive.status')) ?></th></tr></thead>
          <tbody><?php foreach ($attendees as $attendee): ?>
            <tr>
              <td><?= e($attendee['person_name']) ?></td>
              <td><?= e(currentLocale() === 'ar' ? $attendee['position_name_ar'] : $attendee['position_name_en']) ?></td>
              <td>
                <?php if ($isManager): ?>
                  <form method="post" action="/executive/meetings/<?= (int) $meeting['id'] ?>/attendance" class="d-flex gap-2">
                    <?= CsrfMiddleware::field() ?><input type="hidden" name="membership_id" value="<?= (int) $attendee['membership_id'] ?>">
                    <select class="form-select form-select-sm" name="status" aria-label="<?= e(__('executive.status')) ?>"><?php foreach (['invited','attended','absent','excused'] as $s): ?><option value="<?= e($s) ?>" <?= $attendee['status'] === $s ? 'selected' : '' ?>><?= e(__('executive.attendance_status.' . $s)) ?></option><?php endforeach; ?></select>
                    <button class="btn btn-sm btn-outline-primary" type="submit"><?= e(__('executive.save')) ?></button>
                  </form>
                <?php else: ?>
                  <span class="badge text-bg-secondary"><?= e(__('executive.attendance_status.' . $attendee['status'])) ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>

    <section class="card mb-3" id="minutes" aria-labelledby="minutes-title">
      <div class="card-header"><?= icon('book') ?><span id="minutes-title"><?= e(__('executive.meetings.minutes')) ?></span><span class="badge text-bg-<?= e($meeting['minutes_status'] === 'approved' ? 'success' : ($meeting['minutes_status'] === 'draft' ? 'warning' : 'secondary')) ?> ms-auto"><?= e(__('executive.minutes_status.' . $meeting['minutes_status'])) ?></span></div>
      <div class="card-body">
        <?php if ($isManager && $meeting['minutes_status'] !== 'approved'): ?>
          <form method="post" action="/executive/meetings/<?= (int) $meeting['id'] ?>/minutes">
            <?= CsrfMiddleware::field() ?>
            <label class="visually-hidden" for="minutes"><?= e(__('executive.meetings.minutes')) ?></label>
            <textarea class="form-control mb-2" id="minutes" name="minutes" rows="8"><?= e($meeting['minutes'] ?? '') ?></textarea>
            <div class="d-flex gap-2"><button class="btn btn-primary" type="submit"><?= e(__('executive.save')) ?></button></div>
          </form>
          <?php if ($meeting['minutes_status'] === 'draft'): ?>
            <form method="post" action="/executive/meetings/<?= (int) $meeting['id'] ?>/minutes/approve" class="mt-2"><?= CsrfMiddleware::field() ?><button class="btn btn-success" type="submit" data-confirm="<?= e(__('executive.meetings.confirm_approve_minutes')) ?>"><?= icon('check') ?><?= e(__('executive.meetings.approve_minutes')) ?></button></form>
          <?php endif; ?>
        <?php else: ?>
          <div style="white-space: pre-line"><?= e($meeting['minutes'] ?? '') ?: '<span class="text-muted">' . e(__('executive.meetings.no_minutes')) . '</span>' ?></div>
        <?php endif; ?>
      </div>
    </section>

    <?php if ($isManager): ?>
      <section class="card mb-3" aria-labelledby="meeting-decision-title">
        <div class="card-header"><?= icon('shield-check') ?><span id="meeting-decision-title"><?= e(__('executive.meetings.create_decision')) ?></span></div>
        <div class="card-body">
          <form method="post" action="/executive/meetings/<?= (int) $meeting['id'] ?>/decision">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label" for="decision-subject"><?= e(__('executive.decisions.subject')) ?></label><input class="form-control mb-2" id="decision-subject" name="subject" maxlength="200" required>
            <label class="form-label" for="decision-body"><?= e(__('executive.decisions.body')) ?></label><textarea class="form-control mb-2" id="decision-body" name="body" rows="4" required></textarea>
            <button class="btn btn-outline-primary" type="submit"><?= icon('plus') ?><?= e(__('executive.create')) ?></button>
          </form>
        </div>
      </section>

      <section class="card mb-3" aria-labelledby="meeting-action-title">
        <div class="card-header"><?= icon('clipboard-list') ?><span id="meeting-action-title"><?= e(__('executive.meetings.create_action')) ?></span></div>
        <div class="card-body">
          <form method="post" action="/executive/meetings/<?= (int) $meeting['id'] ?>/action" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-6"><label class="form-label" for="action-title"><?= e(__('executive.tasks.title')) ?></label><input class="form-control" id="action-title" name="title" maxlength="200" required></div>
            <div class="col-md-6"><label class="form-label" for="action-assignee"><?= e(__('executive.assignee')) ?></label><select class="form-select" id="action-assignee" name="assignee_membership_id" required><option value=""><?= e(__('executive.select')) ?></option><?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['person_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><label class="form-label" for="action-due"><?= e(__('executive.due')) ?></label><input class="form-control" type="date" id="action-due" name="due_on"></div>
            <div class="col-md-4"><label class="form-label" for="action-priority"><?= e(__('executive.priority')) ?></label><select class="form-select" id="action-priority" name="priority"><?php foreach (['normal','high','urgent','critical','low'] as $p): ?><option value="<?= e($p) ?>"><?= e(__('executive.priority.' . $p)) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4 d-grid"><button class="btn btn-primary" type="submit"><?= icon('plus') ?><?= e(__('executive.create')) ?></button></div>
          </form>
        </div>
      </section>
    <?php endif; ?>

    <?php $documentEntityType = 'meeting'; $documentEntityId = (int) $meeting['id']; require dirname(__DIR__) . '/_linked_documents.php'; ?>
  </div>

  <div class="col-xl-4">
    <section class="card mb-3" aria-labelledby="linked-decisions-title">
      <div class="card-header"><?= icon('shield-check') ?><span id="linked-decisions-title"><?= e(__('executive.meetings.linked_decisions')) ?></span></div>
      <?php if ($decisions === []): ?><div class="card-body text-muted small"><?= e(__('executive.meetings.none_linked')) ?></div><?php else: ?>
        <ul class="list-group list-group-flush"><?php foreach ($decisions as $d): ?><li class="list-group-item"><a href="/executive/decisions/<?= (int) $d['id'] ?>"><?= e($d['subject']) ?></a><small class="d-block text-muted"><?= e(__('executive.decision_status.' . $d['status'])) ?></small></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>

    <section class="card" aria-labelledby="linked-actions-title">
      <div class="card-header"><?= icon('clipboard-list') ?><span id="linked-actions-title"><?= e(__('executive.meetings.linked_actions')) ?></span></div>
      <?php if ($actionItems === []): ?><div class="card-body text-muted small"><?= e(__('executive.meetings.none_linked')) ?></div><?php else: ?>
        <ul class="list-group list-group-flush"><?php foreach ($actionItems as $item): ?><li class="list-group-item d-flex justify-content-between gap-2"><a href="/executive/tasks/<?= (int) $item['id'] ?>"><?= e($item['title']) ?></a><small class="text-muted" dir="ltr"><?= e($item['due_on'] ?? '') ?></small></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
