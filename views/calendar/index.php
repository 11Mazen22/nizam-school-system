<?php
/**
 * The unified school calendar.
 *
 * One screen over dates that other modules own: term boundaries, assessment
 * days, homework deadlines, project milestones, Executive Office tasks and
 * meetings, and support-plan reviews. Only the school's own entries (holidays,
 * closures, events) are editable here; everything else links back to the module
 * that owns it.
 *
 * @var bool $hasActiveYear
 * @var string $view
 * @var list<array<string,mixed>> $items
 * @var array<string,list<array<string,mixed>>> $days
 * @var array<string,int> $counts
 * @var string $month
 * @var string|null $gridStart
 * @var string|null $gridEnd
 * @var list<string> $activeSources
 * @var string $anchor
 * @var array{label:string,prev:string,next:string,today:string} $nav
 * @var list<array{key:string,label:string}> $weekdays
 * @var bool $canManage
 * @var list<array<string,mixed>> $classes
 */
use App\Services\CalendarService;

$pageTitle = __('calendar.title');
$activeNav = 'calendar';
$pageSubtitle = __('calendar.subtitle');

$modes = [
    'month' => __('calendar.view_month'),
    'week' => __('calendar.view_week'),
    'day' => __('calendar.view_day'),
    'list' => __('calendar.view_list'),
];

$baseQuery = ['view' => $view, 'anchor' => $anchor];
$queryString = static function (array $extra) use ($baseQuery): string {
    $params = array_merge($baseQuery, $extra);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }

    return $params === [] ? '' : '?' . http_build_query($params);
};

$sourceIcon = [
    'term' => 'calendar',
    'assessment' => 'clipboard-check',
    'homework' => 'clipboard-list',
    'project' => 'briefcase',
    'task' => 'check-circle',
    'meeting' => 'users-group',
    'review' => 'shield',
    'event' => 'star',
];
$entryTitle = static function (array $item): string {
    $en = (string) ($item['title_en'] ?? '');
    $ar = (string) ($item['title_ar'] ?? $en ?: '');
    if (currentLocale() === 'ar') {
        return $ar !== '' ? $ar : $en;
    }

    return $en !== '' ? $en : $ar;
};
$typeTone = ['holiday' => 'success', 'closure' => 'danger', 'event' => 'primary', 'meeting' => 'dark', 'deadline' => 'warning', 'note' => 'secondary'];

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/calendar/create?date=<?= e($anchor) ?>" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?>
    <span><?= e(__('calendar.new')) ?></span>
  </a>
<?php endif; ?>
  <a href="/calendar/operating" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
    <?= icon('layers') ?>
    <span><?= e(__('calendar.operating_link')) ?></span>
  </a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('classes.no_active_year')) ?></p>
  </div>
<?php else: ?>
  <div class="n-cal-toolbar no-print">
    <div class="n-cal-nav">
      <a href="<?= e($nav['prev']) ?>" class="btn btn-sm btn-outline-secondary" aria-label="<?= e(__('calendar.previous')) ?>"><?= icon('chevron-left', 'n-flip-rtl') ?></a>
      <a href="<?= e($nav['next']) ?>" class="btn btn-sm btn-outline-secondary" aria-label="<?= e(__('calendar.next')) ?>"><?= icon('chevron-right', 'n-flip-rtl') ?></a>
      <a href="<?= e($nav['today']) ?>" class="btn btn-sm btn-light"><?= e(__('calendar.today')) ?></a>
      <span class="n-cal-range"><?= e($nav['label']) ?></span>
    </div>
    <div class="n-cal-modes" role="group" aria-label="<?= e(__('calendar.view_mode')) ?>">
      <?php foreach ($modes as $mode => $label): ?>
        <a href="<?= e($queryString(['view' => $mode])) ?>"
           class="btn btn-sm <?= $view === $mode ? 'btn-primary' : 'btn-outline-secondary' ?>"
           <?= $view === $mode ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="n-cal-export">
      <?php
      $docKey = 'calendar';
      $docParams = [
          'from' => (string) ($gridStart ?? ''),
          'to' => (string) ($gridEnd ?? ''),
          'sources' => implode(',', $activeSources),
      ];
      $docCompact = true;
      require dirname(__DIR__) . '/partials/export-menu.php';
      $docLabel = null;
      ?>
    </div>
  </div>

  <div class="n-cal-sources" role="group" aria-label="<?= e(__('calendar.sources')) ?>">
    <?php foreach (CalendarService::SOURCES as $source): ?>
      <?php $isOn = in_array($source, $activeSources, true); ?>
      <?php
      $next = $isOn
          ? array_values(array_diff($activeSources, [$source]))
          : array_merge($activeSources, [$source]);
      // A filter that would show nothing is treated as "all sources" again.
      $nextParam = $next === [] || count($next) === count(CalendarService::SOURCES) ? '' : implode(',', $next);
      ?>
      <a href="<?= e($queryString(['sources' => $nextParam])) ?>"
         class="n-cal-chip <?= $isOn ? 'is-on' : 'is-off' ?> <?= $isOn ? 'n-cal-chip-' . $source : '' ?>"
         aria-pressed="<?= $isOn ? 'true' : 'false' ?>">
        <?= icon($sourceIcon[$source] ?? 'calendar') ?>
        <span><?= e(__('calendar.source_' . $source)) ?></span>
        <span class="n-cal-chip-count"><?= (int) ($counts[$source] ?? 0) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('calendar.aggregate_note')) ?></div>
  </div>

  <?php if ($items === []): ?>
    <div class="n-empty-state mt-4">
      <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('calendar.empty')) ?></h2>
      <p class="n-empty-description"><?= e(__('calendar.empty_hint')) ?></p>
    </div>
  <?php elseif ($view === 'month'): ?>
    <?php
    $gridFrom = new DateTimeImmutable((string) $gridStart);
    $gridTo = new DateTimeImmutable((string) $gridEnd);
    $today = date('Y-m-d');
    ?>
    <div class="n-cal-grid" role="grid" aria-label="<?= e($nav['label']) ?>">
      <?php foreach ($weekdays as $weekday): ?>
        <div class="n-cal-head" role="columnheader"><?= e($weekday['label']) ?></div>
      <?php endforeach; ?>
      <?php for ($day = $gridFrom; $day <= $gridTo; $day = $day->modify('+1 day')): ?>
        <?php $date = $day->format('Y-m-d'); ?>
        <div class="n-cal-cell<?= $date === $today ? ' is-today' : '' ?><?= $day->format('Y-m') !== $month ? ' is-outside' : '' ?>" role="gridcell">
          <div class="n-cal-daynum">
            <span><?= (int) $day->format('j') ?></span>
            <?php if ($canManage): ?>
              <a href="/calendar/create?date=<?= e($date) ?>" class="n-cal-add" aria-label="<?= e(__('calendar.new_on', ['date' => $date])) ?>"><?= icon('plus') ?></a>
            <?php endif; ?>
          </div>
          <?php foreach (array_slice($days[$date] ?? [], 0, 6) as $item): ?>
            <?php $source = (string) $item['source']; ?>
            <?php $bucket = match ($source) {
                'term_start', 'term_end' => 'term',
                'milestone', 'deadline' => 'project',
                default => $source,
            }; ?>
            <a class="n-cal-event n-cal-event-<?= e($bucket) ?>" href="<?= e($item['href'] ?? '#') ?>"
               title="<?= e($entryTitle($item)) ?>">
              <?= icon($sourceIcon[$bucket] ?? 'calendar') ?>
              <span><?= e($entryTitle($item)) ?></span>
            </a>
          <?php endforeach; ?>
          <?php $overflow = max(0, count($days[$date] ?? []) - 6); ?>
          <?php if ($overflow > 0): ?>
            <a class="n-cal-more" href="<?= e($queryString(['view' => 'day', 'anchor' => $date])) ?>">
              <?= e(__('calendar.more', ['count' => (string) $overflow])) ?>
            </a>
          <?php endif; ?>
        </div>
      <?php endfor; ?>
    </div>
  <?php elseif ($view === 'week'): ?>
    <div class="n-cal-week">
      <?php
      $weekFrom = new DateTimeImmutable((string) $gridStart);
      $today = date('Y-m-d');
      for ($day = $weekFrom; $day <= $weekFrom->modify('+6 days'); $day = $day->modify('+1 day')):
          $date = $day->format('Y-m-d');
      ?>
        <section class="n-cal-week-col<?= $date === $today ? ' is-today' : '' ?>" aria-label="<?= e($date) ?>">
          <header class="n-cal-week-head">
            <span class="n-cal-week-dow"><?= e(__('weekday.' . strtolower($day->format('l')))) ?></span>
            <span class="n-cal-week-date" dir="ltr"><?= e($date) ?></span>
          </header>
          <?php if (($days[$date] ?? []) === []): ?>
            <p class="n-cal-week-empty small text-muted"><?= e(__('calendar.nothing')) ?></p>
          <?php else: ?>
            <?php foreach ($days[$date] as $item): ?>
              <?php $source = (string) $item['source']; ?>
              <?php $bucket = match ($source) {
                  'term_start', 'term_end' => 'term',
                  'milestone', 'deadline' => 'project',
                  default => $source,
              }; ?>
              <a class="n-cal-event n-cal-event-<?= e($bucket) ?>" href="<?= e($item['href'] ?? '#') ?>">
                <?= icon($sourceIcon[$bucket] ?? 'calendar') ?>
                <span><?= e($entryTitle($item)) ?></span>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </section>
      <?php endfor; ?>
    </div>
  <?php elseif ($view === 'day'): ?>
    <section class="n-cal-agenda" aria-label="<?= e(__('calendar.view_day')) ?>">
      <?php if (($days[$anchor] ?? []) === []): ?>
        <p class="text-muted small mb-0"><?= e(__('calendar.nothing')) ?></p>
      <?php else: ?>
        <ul class="n-cal-agenda-list">
          <?php foreach ($days[$anchor] as $item): ?>
            <?php $source = (string) $item['source']; ?>
            <?php $bucket = match ($source) {
                'term_start', 'term_end' => 'term',
                'milestone', 'deadline' => 'project',
                default => $source,
            }; ?>
            <li class="n-cal-agenda-row">
              <span class="n-cal-agenda-dot n-cal-event-<?= e($bucket) ?>"></span>
              <div class="n-cal-agenda-body">
                <a href="<?= e($item['href'] ?? '#') ?>" class="fw-semibold text-decoration-none"><?= e($entryTitle($item)) ?></a>
                <div class="small text-muted">
                  <span class="badge text-bg-light border"><?= e(__('calendar.source_' . $bucket)) ?></span>
                  <?php if (!empty($item['meta']['class'])): ?>
                    <span class="ms-1"><?= e((string) $item['meta']['class']) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($item['meta']['time'])): ?>
                    <span class="ms-1" dir="ltr"><?= e((string) $item['meta']['time']) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($item['meta']['location'])): ?>
                    <span class="ms-1"><?= e((string) $item['meta']['location']) ?></span>
                  <?php endif; ?>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <div class="n-cal-list">
      <?php $lastDate = null; ?>
      <?php foreach ($items as $item): ?>
        <?php if ($item['date'] !== $lastDate): ?>
          <?php $lastDate = (string) $item['date']; ?>
          <div class="n-cal-list-date" dir="ltr"><?= e($lastDate) ?></div>
        <?php endif; ?>
        <?php $source = (string) $item['source']; ?>
        <?php $bucket = match ($source) {
            'term_start', 'term_end' => 'term',
            'milestone', 'deadline' => 'project',
            default => $source,
        }; ?>
        <div class="n-cal-list-row">
          <span class="n-cal-list-source n-cal-event-<?= e($bucket) ?>">
            <?= icon($sourceIcon[$bucket] ?? 'calendar') ?>
            <span><?= e(__('calendar.source_' . $bucket)) ?></span>
          </span>
          <a href="<?= e($item['href'] ?? '#') ?>" class="n-cal-list-title text-decoration-none"><?= e($entryTitle($item)) ?></a>
          <?php if (!empty($item['meta']['class'])): ?>
            <span class="small text-muted"><?= e((string) $item['meta']['class']) ?></span>
          <?php endif; ?>
          <?php if ($bucket === 'event' && $item['href'] !== null): ?>
            <span class="badge text-bg-<?= e($typeTone[(string) ($item['meta']['event_type'] ?? 'event')] ?? 'secondary') ?>">
              <?= e(__('calendar.type_' . (string) ($item['meta']['event_type'] ?? 'event'))) ?>
            </span>
          <?php endif; ?>
          <span class="small text-muted ms-auto" dir="ltr"><?= e((string) $item['date']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($view === 'day' && $canManage): ?>
    <div class="mt-3 no-print">
      <a href="/calendar/create?date=<?= e($anchor) ?>" class="btn btn-sm btn-outline-primary">
        <?= icon('plus') ?><?= e(__('calendar.new')) ?>
      </a>
    </div>
  <?php endif; ?>

  <p class="small text-muted mt-4 mb-0">
    <?= icon('info-circle') ?>
    <span><?= e(__('calendar.total', ['count' => (string) count($items)])) ?></span>
  </p>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
