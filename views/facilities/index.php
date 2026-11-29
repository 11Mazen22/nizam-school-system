<?php
/**
 * Buildings, floors and room placement.
 *
 * @var list<array<string,mixed>> $buildings
 * @var list<array<string,mixed>> $floors
 * @var list<array<string,mixed>> $rooms
 * @var int $placed_rooms
 * @var int $unplaced_rooms
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('facilities.title');
$activeNav = 'facilities';
$pageSubtitle = __('facilities.subtitle');
$canManage = hasPermission('facilities.manage');
require dirname(__DIR__) . '/layout/start.php';
$activeBuildings = array_values(array_filter($buildings, static fn (array $b): bool => (int) $b['is_active'] === 1));
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= count($buildings) ?></div>
      <div class="text-muted small"><?= e(__('facilities.buildings')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= count($floors) ?></div>
      <div class="text-muted small"><?= e(__('facilities.floors')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $placed_rooms ?></div>
      <div class="text-muted small"><?= e(__('facilities.rooms_placed')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card <?= $unplaced_rooms > 0 ? 'stat-amber' : '' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $unplaced_rooms ?></div>
      <div class="text-muted small"><?= e(__('facilities.rooms_unplaced')) ?></div>
    </div></div>
  </div>
</div>

<section id="buildings" class="mb-5">
  <h2 class="h4 mb-3"><?= e(__('facilities.buildings')) ?></h2>

  <?php if ($canManage): ?>
    <form method="post" action="/facilities/buildings" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-2 align-items-end">
        <div class="col-6 col-md-2">
          <label class="form-label" for="b-code"><?= e(__('facilities.code')) ?></label>
          <input class="form-control" id="b-code" name="code" required maxlength="30" dir="ltr" placeholder="main">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="b-en"><?= e(__('facilities.name_en')) ?></label>
          <input class="form-control" id="b-en" name="name_en" required maxlength="120" dir="ltr">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="b-ar"><?= e(__('facilities.name_ar')) ?></label>
          <input class="form-control" id="b-ar" name="name_ar" required maxlength="120" dir="rtl">
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label" for="b-address"><?= e(__('facilities.address')) ?></label>
          <input class="form-control" id="b-address" name="address" maxlength="255">
        </div>
        <div class="col-12 col-md-1 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('common.add')) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($buildings === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('layers', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('facilities.no_buildings')) ?></h3>
      <p class="n-empty-description"><?= e(__('facilities.no_buildings_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('facilities.code')) ?></th>
            <th><?= e(__('facilities.name')) ?></th>
            <th><?= e(__('facilities.address')) ?></th>
            <th><?= e(__('facilities.floors')) ?></th>
            <th><?= e(__('facilities.rooms')) ?></th>
            <th><?= e(__('common.status')) ?></th>
            <?php if ($canManage): ?><th><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($buildings as $building): ?>
            <tr>
              <td dir="ltr"><code><?= e((string) $building['code']) ?></code></td>
              <td>
                <?= e(currentLocale() === 'ar' ? (string) $building['name_ar'] : (string) $building['name_en']) ?>
              </td>
              <td><?= e((string) ($building['address'] ?? '—')) ?></td>
              <td dir="ltr"><?= (int) $building['floor_count'] ?></td>
              <td dir="ltr"><?= (int) $building['room_count'] ?></td>
              <td>
                <span class="badge text-bg-<?= (int) $building['is_active'] === 1 ? 'success' : 'secondary' ?>">
                  <?= e((int) $building['is_active'] === 1 ? __('common.active') : __('common.inactive')) ?>
                </span>
              </td>
              <?php if ($canManage): ?>
                <td>
                  <form method="post" action="/facilities/buildings/<?= (int) $building['id'] ?>/toggle" class="d-inline">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                      <?= e((int) $building['is_active'] === 1 ? __('common.deactivate') : __('common.activate')) ?>
                    </button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
            <?php if ($canManage): ?>
              <tr class="table-light">
                <td colspan="<?= $canManage ? 7 : 6 ?>">
                  <details>
                    <summary class="small"><?= e(__('facilities.edit_building')) ?></summary>
                    <form method="post" action="/facilities/buildings/<?= (int) $building['id'] ?>" class="row g-2 align-items-end mt-2">
                      <?= CsrfMiddleware::field() ?>
                      <div class="col-6 col-md-2">
                        <label class="form-label" for="bc-<?= (int) $building['id'] ?>"><?= e(__('facilities.code')) ?></label>
                        <input class="form-control" id="bc-<?= (int) $building['id'] ?>" name="code" required maxlength="30" dir="ltr" value="<?= e((string) $building['code']) ?>">
                      </div>
                      <div class="col-6 col-md-3">
                        <label class="form-label" for="be-<?= (int) $building['id'] ?>"><?= e(__('facilities.name_en')) ?></label>
                        <input class="form-control" id="be-<?= (int) $building['id'] ?>" name="name_en" required maxlength="120" dir="ltr" value="<?= e((string) $building['name_en']) ?>">
                      </div>
                      <div class="col-6 col-md-3">
                        <label class="form-label" for="ba-<?= (int) $building['id'] ?>"><?= e(__('facilities.name_ar')) ?></label>
                        <input class="form-control" id="ba-<?= (int) $building['id'] ?>" name="name_ar" required maxlength="120" dir="rtl" value="<?= e((string) $building['name_ar']) ?>">
                      </div>
                      <div class="col-6 col-md-3">
                        <label class="form-label" for="bad-<?= (int) $building['id'] ?>"><?= e(__('facilities.address')) ?></label>
                        <input class="form-control" id="bad-<?= (int) $building['id'] ?>" name="address" maxlength="255" value="<?= e((string) ($building['address'] ?? '')) ?>">
                      </div>
                      <div class="col-12 col-md-1 d-grid">
                        <button type="submit" class="btn btn-primary"><?= e(__('common.save')) ?></button>
                      </div>
                    </form>
                  </details>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section id="floors" class="mb-5">
  <h2 class="h4 mb-3"><?= e(__('facilities.floors')) ?></h2>

  <?php if ($canManage && $activeBuildings !== []): ?>
    <form method="post" action="/facilities/floors" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-2 align-items-end">
        <div class="col-6 col-md-3">
          <label class="form-label" for="f-building"><?= e(__('facilities.building')) ?></label>
          <select class="form-select" id="f-building" name="building_id" required>
            <?php foreach ($activeBuildings as $building): ?>
              <option value="<?= (int) $building['id'] ?>">
                <?= e(currentLocale() === 'ar' ? (string) $building['name_ar'] : (string) $building['name_en']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="f-code"><?= e(__('facilities.code')) ?></label>
          <input class="form-control" id="f-code" name="code" required maxlength="30" dir="ltr" placeholder="f1">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="f-en"><?= e(__('facilities.name_en')) ?></label>
          <input class="form-control" id="f-en" name="name_en" required maxlength="120" dir="ltr">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="f-ar"><?= e(__('facilities.name_ar')) ?></label>
          <input class="form-control" id="f-ar" name="name_ar" required maxlength="120" dir="rtl">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="f-level"><?= e(__('facilities.floor_level')) ?></label>
          <input class="form-control" id="f-level" name="floor_level" type="number" min="-10" max="100" value="0" required dir="ltr">
        </div>
        <div class="col-6 col-md-1 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('common.add')) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($floors === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('layers', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('facilities.no_floors')) ?></h3>
      <p class="n-empty-description"><?= e(__('facilities.no_floors_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('facilities.building')) ?></th>
            <th><?= e(__('facilities.code')) ?></th>
            <th><?= e(__('facilities.name')) ?></th>
            <th><?= e(__('facilities.floor_level')) ?></th>
            <th><?= e(__('facilities.rooms')) ?></th>
            <th><?= e(__('common.status')) ?></th>
            <?php if ($canManage): ?><th><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($floors as $floor): ?>
            <tr>
              <td><?= e(currentLocale() === 'ar' ? (string) $floor['building_name_ar'] : (string) $floor['building_name_en']) ?></td>
              <td dir="ltr"><code><?= e((string) $floor['code']) ?></code></td>
              <td><?= e(currentLocale() === 'ar' ? (string) $floor['name_ar'] : (string) $floor['name_en']) ?></td>
              <td dir="ltr"><?= (int) $floor['floor_level'] ?></td>
              <td dir="ltr"><?= (int) $floor['room_count'] ?></td>
              <td>
                <span class="badge text-bg-<?= (int) $floor['is_active'] === 1 ? 'success' : 'secondary' ?>">
                  <?= e((int) $floor['is_active'] === 1 ? __('common.active') : __('common.inactive')) ?>
                </span>
              </td>
              <?php if ($canManage): ?>
                <td>
                  <form method="post" action="/facilities/floors/<?= (int) $floor['id'] ?>/toggle" class="d-inline">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                      <?= e((int) $floor['is_active'] === 1 ? __('common.deactivate') : __('common.activate')) ?>
                    </button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
            <?php if ($canManage): ?>
              <tr class="table-light">
                <td colspan="<?= $canManage ? 7 : 6 ?>">
                  <details>
                    <summary class="small"><?= e(__('facilities.edit_floor')) ?></summary>
                    <form method="post" action="/facilities/floors/<?= (int) $floor['id'] ?>" class="row g-2 align-items-end mt-2">
                      <?= CsrfMiddleware::field() ?>
                      <div class="col-6 col-md-2">
                        <label class="form-label" for="fc-<?= (int) $floor['id'] ?>"><?= e(__('facilities.code')) ?></label>
                        <input class="form-control" id="fc-<?= (int) $floor['id'] ?>" name="code" required maxlength="30" dir="ltr" value="<?= e((string) $floor['code']) ?>">
                      </div>
                      <div class="col-6 col-md-3">
                        <label class="form-label" for="fe-<?= (int) $floor['id'] ?>"><?= e(__('facilities.name_en')) ?></label>
                        <input class="form-control" id="fe-<?= (int) $floor['id'] ?>" name="name_en" required maxlength="120" dir="ltr" value="<?= e((string) $floor['name_en']) ?>">
                      </div>
                      <div class="col-6 col-md-3">
                        <label class="form-label" for="fa-<?= (int) $floor['id'] ?>"><?= e(__('facilities.name_ar')) ?></label>
                        <input class="form-control" id="fa-<?= (int) $floor['id'] ?>" name="name_ar" required maxlength="120" dir="rtl" value="<?= e((string) $floor['name_ar']) ?>">
                      </div>
                      <div class="col-6 col-md-2">
                        <label class="form-label" for="fl-<?= (int) $floor['id'] ?>"><?= e(__('facilities.floor_level')) ?></label>
                        <input class="form-control" id="fl-<?= (int) $floor['id'] ?>" name="floor_level" type="number" min="-10" max="100" required dir="ltr" value="<?= (int) $floor['floor_level'] ?>">
                      </div>
                      <div class="col-12 col-md-2 d-grid">
                        <button type="submit" class="btn btn-primary"><?= e(__('common.save')) ?></button>
                      </div>
                    </form>
                  </details>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section id="rooms">
  <h2 class="h4 mb-3"><?= e(__('facilities.rooms')) ?></h2>

  <?php if ($rooms === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('layers', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('facilities.no_rooms')) ?></h3>
      <p class="n-empty-description"><?= e(__('facilities.no_rooms_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('facilities.room')) ?></th>
            <th><?= e(__('facilities.capacity')) ?></th>
            <th><?= e(__('facilities.current_location')) ?></th>
            <th><?= e(__('facilities.legacy_building')) ?></th>
            <?php if ($canManage): ?><th><?= e(__('facilities.place_room')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rooms as $room): ?>
            <tr>
              <td>
                <span dir="ltr"><?= e((string) $room['code']) ?></span>
                — <?= e(currentLocale() === 'ar' ? (string) $room['name_ar'] : (string) $room['name_en']) ?>
              </td>
              <td dir="ltr"><?= $room['capacity'] === null ? '—' : (int) $room['capacity'] ?></td>
              <td>
                <?php if ($room['building_id'] === null): ?>
                  <span class="text-muted"><?= e(__('facilities.not_placed')) ?></span>
                <?php else: ?>
                  <?= e(currentLocale() === 'ar' ? (string) $room['building_name_ar'] : (string) $room['building_name_en']) ?>
                  <?php if ($room['floor_id'] !== null): ?>
                    · <?= e(currentLocale() === 'ar' ? (string) $room['floor_name_ar'] : (string) $room['floor_name_en']) ?>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
              <td><?= e((string) ($room['legacy_building'] ?? '—')) ?></td>
              <?php if ($canManage): ?>
                <td>
                  <form method="post" action="/facilities/rooms/<?= (int) $room['id'] ?>/location" class="row g-1 align-items-end">
                    <?= CsrfMiddleware::field() ?>
                    <div class="col-6 col-md-4">
                      <label class="visually-hidden" for="rb-<?= (int) $room['id'] ?>"><?= e(__('facilities.building')) ?></label>
                      <select class="form-select form-select-sm" id="rb-<?= (int) $room['id'] ?>" name="building_id">
                        <option value=""><?= e(__('facilities.no_building')) ?></option>
                        <?php foreach ($activeBuildings as $building): ?>
                          <option value="<?= (int) $building['id'] ?>" <?= (int) $room['building_id'] === (int) $building['id'] ? 'selected' : '' ?>>
                            <?= e(currentLocale() === 'ar' ? (string) $building['name_ar'] : (string) $building['name_en']) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-6 col-md-5">
                      <label class="visually-hidden" for="rf-<?= (int) $room['id'] ?>"><?= e(__('facilities.floor')) ?></label>
                      <select class="form-select form-select-sm" id="rf-<?= (int) $room['id'] ?>" name="floor_id">
                        <option value=""><?= e(__('facilities.no_floor')) ?></option>
                        <?php foreach ($floors as $floor): ?>
                          <?php if ((int) $floor['is_active'] !== 1) { continue; } ?>
                          <option value="<?= (int) $floor['id'] ?>" <?= (int) $room['floor_id'] === (int) $floor['id'] ? 'selected' : '' ?>>
                            <?= e((currentLocale() === 'ar' ? (string) $floor['building_name_ar'] : (string) $floor['building_name_en']) . ' · ' . (currentLocale() === 'ar' ? (string) $floor['name_ar'] : (string) $floor['name_en'])) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-12 col-md-3 d-grid">
                      <button type="submit" class="btn btn-sm btn-primary"><?= e(__('common.save')) ?></button>
                    </div>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
