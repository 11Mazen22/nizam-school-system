<?php
/** @var string $month @var string $first @var string $last @var array $byDay @var string $prevMonth @var string $nextMonth @var bool $isManager */
$pageTitle = __('executive.calendar.title');
$activeNav = 'executive-calendar';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.calendar.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$monthLabel = \IntlDateFormatter::class && class_exists(\IntlDateFormatter::class)
    ? (new \IntlDateFormatter(currentLocale() === 'ar' ? 'ar_EG' : 'en_US', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'MMMM yyyy'))->format(new \DateTimeImmutable($first))
    : date('F Y', strtotime($first));
if ($monthLabel === false || $monthLabel === '') {
    $monthLabel = $month;
}
$daysInMonth = (int) date('t', strtotime($first));
$startWeekday = (int) date('w', strtotime($first));
$today = date('Y-m-d');
$kindIcon = ['meeting' => 'calendar', 'task' => 'clipboard-list', 'decision' => 'shield-check', 'request' => 'inbox'];
?>
<div class="d-flex align-items-center gap-2 mb-3">
  <a class="btn btn-outline-secondary btn-sm" href="/executive/calendar?month=<?= e($prevMonth) ?>" aria-label="<?= e(__('executive.calendar.previous')) ?>"><?= icon('chevron-left') ?></a>
  <h2 class="h5 mb-0"><?= e($monthLabel) ?></h2>
  <a class="btn btn-outline-secondary btn-sm" href="/executive/calendar?month=<?= e($nextMonth) ?>" aria-label="<?= e(__('executive.calendar.next')) ?>"><?= icon('chevron-right') ?></a>
  <a class="btn btn-sm btn-ghost ms-auto" href="/executive/calendar"><?= e(__('executive.calendar.today')) ?></a>
</div>

<div class="n-exec-calendar" role="grid" aria-label="<?= e(__('executive.calendar.title')) ?>">
  <?php foreach ([__('executive.weekday.sun'), __('executive.weekday.mon'), __('executive.weekday.tue'), __('executive.weekday.wed'), __('executive.weekday.thu'), __('executive.weekday.fri'), __('executive.weekday.sat')] as $weekday): ?>
    <div class="n-exec-calendar-head" role="columnheader"><?= e($weekday) ?></div>
  <?php endforeach; ?>
  <?php for ($i = 0; $i < $startWeekday; $i++): ?><div class="n-exec-calendar-cell is-empty" role="gridcell"></div><?php endfor; ?>
  <?php for ($day = 1; $day <= $daysInMonth; $day++): $date = sprintf('%s-%02d', $month, $day); ?>
    <div class="n-exec-calendar-cell <?= $date === $today ? 'is-today' : '' ?>" role="gridcell">
      <div class="n-exec-calendar-day"><span><?= $day ?></span></div>
      <?php foreach ($byDay[$date] ?? [] as $event): ?>
        <a class="n-exec-event n-exec-event-<?= e($event['kind']) ?>" href="<?= e($event['href']) ?>" title="<?= e($event['title']) ?>">
          <?= icon($kindIcon[$event['kind']] ?? 'calendar') ?><span><?= e($event['title']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endfor; ?>
</div>

<div class="d-flex flex-wrap gap-3 mt-3 small text-muted">
  <?php foreach (['meeting','task','decision','request'] as $kind): if (!$isManager && $kind === 'decision') continue; ?>
    <span class="d-inline-flex align-items-center gap-1"><span class="n-exec-legend n-exec-event-<?= e($kind) ?>"></span><?= e(__('executive.event_kind.' . $kind)) ?></span>
  <?php endforeach; ?>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
