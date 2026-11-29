<?php
/** @var array $meetings @var string $scope @var bool $isManager */
$pageTitle = __('executive.meetings.title');
$activeNav = 'executive-meetings';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.meetings.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?><?php if ($isManager): ?><a class="btn btn-primary" href="/executive/meetings/create"><?= icon('plus') ?><?= e(__('executive.meetings.new')) ?></a><?php endif; ?><?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<ul class="nav nav-tabs mb-3">
  <?php foreach (['upcoming' => 'upcoming_tab', 'past' => 'past_tab', 'cancelled' => 'cancelled_tab'] as $key => $label): ?>
    <li class="nav-item"><a class="nav-link <?= $scope === $key ? 'active' : '' ?>" href="/executive/meetings?scope=<?= e($key) ?>"><?= e(__('executive.meetings.' . $label)) ?></a></li>
  <?php endforeach; ?>
</ul>

<?php if ($meetings === []): ?>
  <div class="n-empty-state"><div class="n-empty-icon"><?= icon('calendar') ?></div><h2 class="n-empty-title"><?= e(__('executive.meetings.empty_title')) ?></h2><p class="n-empty-description"><?= e(__('executive.meetings.empty_description')) ?></p><?php if ($isManager): ?><a class="btn btn-primary" href="/executive/meetings/create"><?= icon('plus') ?><?= e(__('executive.meetings.new')) ?></a><?php endif; ?></div>
<?php else: ?>
  <div class="n-data-panel"><div class="table-responsive"><table class="table table-hover align-middle n-table-stack mb-0">
    <thead><tr><th><?= e(__('executive.meetings.title')) ?></th><th><?= e(__('executive.meetings.when')) ?></th><th><?= e(__('executive.meetings.location')) ?></th><th><?= e(__('executive.meetings.attendance')) ?></th><th><?= e(__('executive.meetings.minutes')) ?></th></tr></thead>
    <tbody><?php foreach ($meetings as $meeting): ?>
      <tr>
        <td data-label="<?= e(__('executive.meetings.title')) ?>"><a href="/executive/meetings/<?= (int) $meeting['id'] ?>"><strong><?= e($meeting['title']) ?></strong></a><small class="d-block text-muted"><?= e(__('executive.meeting_type.' . $meeting['type'])) ?></small></td>
        <td data-label="<?= e(__('executive.meetings.when')) ?>" dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $meeting['scheduled_at']))) ?></td>
        <td data-label="<?= e(__('executive.meetings.location')) ?>"><?= e($meeting['location'] ?: '—') ?></td>
        <td data-label="<?= e(__('executive.meetings.attendance')) ?>" dir="ltr"><?= (int) $meeting['attended_count'] ?> / <?= (int) $meeting['attendee_count'] ?></td>
        <td data-label="<?= e(__('executive.meetings.minutes')) ?>"><span class="badge text-bg-<?= e($meeting['minutes_status'] === 'approved' ? 'success' : ($meeting['minutes_status'] === 'draft' ? 'warning' : 'secondary')) ?>"><?= e(__('executive.minutes_status.' . $meeting['minutes_status'])) ?></span></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div></div>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
