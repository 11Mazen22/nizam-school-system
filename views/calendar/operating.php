<?php
/**
 * REQ-A.3 -- the operating calendar: daily pattern, weekly routines, annual roll-up.
 *
 * @var list<array{weekday:int,is_operating:bool,configured:bool}> $weekdays
 * @var array<string,int|string|bool> $summary
 * @var list<array<string,mixed>> $routines
 * @var list<string> $eventTypes
 * @var list<string> $audiences
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('calendar.operating_title');
$pageSubtitle = __('calendar.operating_subtitle');
$activeNav = 'calendar';
require dirname(__DIR__) . '/layout/start.php';

$isoKeys = [1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday', 7 => 'sunday'];
$canManage = hasPermission('calendar.manage');
$figures = [
    'total_days' => __('calendar.operating_total_days'),
    'operating_days' => __('calendar.operating_days'),
    'teaching_days' => __('calendar.teaching_days'),
    'closure_days' => __('calendar.closure_days'),
    'term_days' => __('calendar.term_days'),
    'routines' => __('calendar.active_routines'),
];
?>

<div class="row g-3 mb-4">
  <?php foreach ($figures as $key => $label): ?>
    <div class="col-6 col-lg-2">
      <div class="card h-100">
        <div class="card-body">
          <div class="text-muted small"><?= e($label) ?></div>
          <div class="h4 mb-0 font-monospace" data-operating-figure="<?= e($key) ?>"><?= e((string) ($summary[$key] ?? 0)) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="alert alert-light border d-flex gap-2 align-items-start">
  <?= icon('calendar') ?>
  <div class="small">
    <?= e(__('calendar.operating_window')) ?>:
    <span class="font-monospace"><?= e((string) ($summary['from'] ?? '')) ?></span>
    —
    <span class="font-monospace"><?= e((string) ($summary['to'] ?? '')) ?></span>
    <?php if (!($summary['configured'] ?? false)): ?>
      <span class="badge text-bg-warning ms-2"><?= e(__('calendar.operating_default')) ?></span>
    <?php endif; ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-12 col-xl-5">
    <section class="card h-100" id="operating-week">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('layers') ?><?= e(__('calendar.operating_week')) ?></div>
      <div class="card-body">
        <?php if (!$canManage): ?>
          <p class="small text-muted mb-0"><?= e(__('calendar.operating_read_only')) ?></p>
        <?php else: ?>
          <form method="post" action="/calendar/operating/weekdays">
            <?= CsrfMiddleware::field() ?>
            <ul class="list-unstyled mb-3">
              <?php foreach ($weekdays as $day): ?>
                <li class="form-check mb-2">
                  <input class="form-check-input" type="checkbox" id="wd-<?= (int) $day['weekday'] ?>"
                         name="weekday[<?= (int) $day['weekday'] ?>]" value="1"
                         <?= $day['is_operating'] ? 'checked' : '' ?>>
                  <label class="form-check-label" for="wd-<?= (int) $day['weekday'] ?>">
                    <?= e(__('weekday.' . $isoKeys[(int) $day['weekday']])) ?>
                    <?php if (!$day['configured']): ?>
                      <span class="badge text-bg-light ms-1"><?= e(__('calendar.operating_inherited')) ?></span>
                    <?php endif; ?>
                  </label>
                </li>
              <?php endforeach; ?>
            </ul>
            <button type="submit" class="btn btn-primary"><?= e(__('calendar.operating_save')) ?></button>
          </form>
          <p class="small text-muted mt-3 mb-0"><?= e(__('calendar.operating_rule')) ?></p>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-7">
    <section class="card mb-4" id="routines">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('clock') ?><?= e(__('calendar.routines_title')) ?></div>
      <div class="card-body p-0">
        <?php if ($routines === []): ?>
          <p class="text-muted small p-3 mb-0"><?= e(__('calendar.routines_empty')) ?></p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th><?= e(__('calendar.routine_title')) ?></th>
                  <th><?= e(__('calendar.routine_day')) ?></th>
                  <th><?= e(__('calendar.routine_type')) ?></th>
                  <th><?= e(__('calendar.routine_audience')) ?></th>
                  <th class="text-end"><?= e(__('common.actions')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($routines as $routine): ?>
                  <tr>
                    <td>
                      <?= e((string) $routine['title_en']) ?>
                      <div class="small text-muted" dir="rtl"><?= e((string) $routine['title_ar']) ?></div>
                    </td>
                    <td class="small"><?= e(__('weekday.' . $isoKeys[(int) $routine['weekday']])) ?></td>
                    <td class="small"><?= e(__('calendar.type_' . $routine['event_type'])) ?></td>
                    <td class="small"><?= e(__('calendar.audience_' . $routine['audience'])) ?></td>
                    <td class="text-end">
                      <span class="badge text-bg-<?= $routine['is_active'] ? 'success' : 'secondary' ?>">
                        <?= e($routine['is_active'] ? __('calendar.routine_on') : __('calendar.routine_off')) ?>
                      </span>
                      <?php if ($canManage): ?>
                        <form method="post" action="/calendar/routines/<?= (int) $routine['id'] ?>/toggle" class="d-inline">
                          <?= CsrfMiddleware::field() ?>
                          <input type="hidden" name="state" value="<?= $routine['is_active'] ? 'off' : 'on' ?>">
                          <button type="submit" class="btn btn-sm btn-outline-secondary">
                            <?= e($routine['is_active'] ? __('calendar.routine_deactivate') : __('calendar.routine_activate')) ?>
                          </button>
                        </form>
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

    <?php if ($canManage): ?>
      <section class="card" id="new-routine">
        <div class="card-header d-flex align-items-center gap-2"><?= icon('plus') ?><?= e(__('calendar.routine_new')) ?></div>
        <div class="card-body">
          <form method="post" action="/calendar/routines" class="row g-2">
            <?= CsrfMiddleware::field() ?>
            <div class="col-12 col-md-6">
              <label class="form-label" for="r-en"><?= e(__('calendar.title_en')) ?></label>
              <input type="text" class="form-control" id="r-en" name="title_en" required maxlength="180" dir="ltr">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="r-ar"><?= e(__('calendar.title_ar')) ?></label>
              <input type="text" class="form-control" id="r-ar" name="title_ar" required maxlength="180" dir="rtl">
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label" for="r-day"><?= e(__('calendar.routine_day')) ?></label>
              <select class="form-select" id="r-day" name="weekday" required>
                <?php foreach ($weekdays as $day): ?>
                  <?php if ($day['is_operating']): ?>
                    <option value="<?= (int) $day['weekday'] ?>"><?= e(__('weekday.' . $isoKeys[(int) $day['weekday']])) ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label" for="r-type"><?= e(__('calendar.routine_type')) ?></label>
              <select class="form-select" id="r-type" name="event_type">
                <?php foreach ($eventTypes as $type): ?>
                  <option value="<?= e($type) ?>"><?= e(__('calendar.type_' . $type)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label" for="r-aud"><?= e(__('calendar.routine_audience')) ?></label>
              <select class="form-select" id="r-aud" name="audience">
                <?php foreach ($audiences as $audience): ?>
                  <option value="<?= e($audience) ?>"><?= e(__('calendar.audience_' . $audience)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label" for="r-notes"><?= e(__('common.notes')) ?></label>
              <textarea class="form-control" id="r-notes" name="notes" rows="2" maxlength="2000"></textarea>
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-primary"><?= e(__('calendar.routine_create')) ?></button>
            </div>
          </form>
          <p class="small text-muted mt-2 mb-0"><?= e(__('calendar.routine_rule')) ?></p>
        </div>
      </section>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
