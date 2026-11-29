<?php
/**
 * One committee: members, meetings and actions.
 *
 * @var array<string,mixed> $committee
 * @var list<array<string,mixed>> $members
 * @var list<array<string,mixed>> $meetings
 * @var list<array<string,mixed>> $actions
 * @var list<array<string,mixed>> $users
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = currentLocale() === 'ar' ? (string) $committee['name_ar'] : (string) $committee['name_en'];
$activeNav = 'committees';
$canManage = hasPermission('committees.manage') && (int) $committee['is_active'] === 1;
$heldMeetings = array_values(array_filter($meetings, static fn (array $m): bool => (string) $m['status'] === 'held'));
$meetingTone = ['planned' => 'warning', 'held' => 'success', 'cancelled' => 'secondary'];
ob_start(); ?>
<a href="/committees" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('committees.title')) ?></span>
</a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="card mb-4">
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
      <div>
        <span class="badge text-bg-<?= (int) $committee['is_active'] === 1 ? 'success' : 'secondary' ?>">
          <?= e((int) $committee['is_active'] === 1 ? __('common.active') : __('common.inactive')) ?>
        </span>
        <div class="text-muted small mt-1">
          <span dir="ltr"><code><?= e((string) $committee['code']) ?></code></span>
          · <?= e(__('committees.kind.' . $committee['kind'])) ?>
        </div>
        <?php if (!empty($committee['purpose'])): ?>
          <p class="mt-2 mb-0"><?= e((string) $committee['purpose']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($canManage): ?>
      <details class="mt-3">
        <summary class="small"><?= e(__('committees.edit')) ?></summary>
        <form method="post" action="/committees/<?= (int) $committee['id'] ?>" class="row g-2 align-items-end mt-2">
          <?= CsrfMiddleware::field() ?>
          <div class="col-6 col-md-2">
            <label class="form-label" for="ec-code"><?= e(__('committees.code')) ?></label>
            <input class="form-control" id="ec-code" name="code" required maxlength="30" dir="ltr" value="<?= e((string) $committee['code']) ?>">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" for="ec-en"><?= e(__('committees.name_en')) ?></label>
            <input class="form-control" id="ec-en" name="name_en" required maxlength="150" dir="ltr" value="<?= e((string) $committee['name_en']) ?>">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" for="ec-ar"><?= e(__('committees.name_ar')) ?></label>
            <input class="form-control" id="ec-ar" name="name_ar" required maxlength="150" dir="rtl" value="<?= e((string) $committee['name_ar']) ?>">
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label" for="ec-kind"><?= e(__('committees.kind')) ?></label>
            <select class="form-select" id="ec-kind" name="kind">
              <?php foreach (['standing', 'ad_hoc'] as $kind): ?>
                <option value="<?= e($kind) ?>" <?= (string) $committee['kind'] === $kind ? 'selected' : '' ?>>
                  <?= e(__('committees.kind.' . $kind)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-2 d-grid">
            <button type="submit" class="btn btn-primary"><?= e(__('common.save')) ?></button>
          </div>
          <div class="col-12">
            <label class="form-label" for="ec-purpose"><?= e(__('committees.purpose')) ?></label>
            <textarea class="form-control" id="ec-purpose" name="purpose" rows="2" maxlength="1000"><?= e((string) ($committee['purpose'] ?? '')) ?></textarea>
          </div>
        </form>
      </details>
    <?php endif; ?>
  </div>
</div>

<section class="mb-5">
  <h2 class="h5 mb-3"><?= e(__('committees.members')) ?></h2>

  <?php if ($canManage): ?>
    <div class="row g-3 mb-3">
      <div class="col-12 col-lg-7">
        <form method="post" action="/committees/<?= (int) $committee['id'] ?>/members" class="card card-body h-100">
          <?= CsrfMiddleware::field() ?>
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-6">
              <label class="form-label" for="m-user"><?= e(__('committees.person')) ?></label>
              <select class="form-select" id="m-user" name="user_id" required>
                <?php foreach ($users as $user): ?>
                  <option value="<?= (int) $user['id'] ?>"><?= e($user['full_name']) ?> (<?= e($user['role_name']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label" for="m-seat"><?= e(__('committees.seat')) ?></label>
              <select class="form-select" id="m-seat" name="seat">
                <?php foreach (['member', 'secretary'] as $seat): ?>
                  <option value="<?= e($seat) ?>"><?= e(__('committees.seat.' . $seat)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6 col-md-3 d-grid">
              <button type="submit" class="btn btn-primary"><?= e(__('common.add')) ?></button>
            </div>
          </div>
        </form>
      </div>
      <div class="col-12 col-lg-5">
        <form method="post" action="/committees/<?= (int) $committee['id'] ?>/chair" class="card card-body h-100">
          <?= CsrfMiddleware::field() ?>
          <div class="row g-2 align-items-end">
            <div class="col-8">
              <label class="form-label" for="chair-user"><?= e(__('committees.replace_chair')) ?></label>
              <select class="form-select" id="chair-user" name="user_id" required>
                <?php foreach ($users as $user): ?>
                  <option value="<?= (int) $user['id'] ?>"><?= e($user['full_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-4 d-grid">
              <button type="submit" class="btn btn-outline-primary"><?= e(__('common.save')) ?></button>
            </div>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($members === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('committees.no_members')) ?></h3>
      <p class="n-empty-description"><?= e(__('committees.no_members_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('committees.person')) ?></th>
            <th><?= e(__('committees.seat')) ?></th>
            <th><?= e(__('committees.appointed_at')) ?></th>
            <th><?= e(__('committees.ended_at')) ?></th>
            <?php if ($canManage): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($members as $member): ?>
            <tr class="<?= $member['ended_at'] !== null ? 'text-muted' : '' ?>">
              <td>
                <?= e((string) $member['full_name']) ?>
                <div class="small text-muted" dir="ltr"><?= e((string) $member['username']) ?></div>
              </td>
              <td><span class="badge text-bg-light text-dark"><?= e(__('committees.seat.' . $member['seat'])) ?></span></td>
              <td dir="ltr" class="small"><?= e((string) $member['appointed_at']) ?></td>
              <td dir="ltr" class="small"><?= e((string) ($member['ended_at'] ?? '—')) ?></td>
              <?php if ($canManage): ?>
                <td class="text-end">
                  <?php if ($member['ended_at'] === null && $member['seat'] !== 'chair'): ?>
                    <form method="post" action="/committees/<?= (int) $committee['id'] ?>/members/<?= (int) $member['id'] ?>/end" class="d-inline">
                      <?= CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('committees.end_membership')) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="mb-5">
  <h2 class="h5 mb-3"><?= e(__('committees.meetings')) ?></h2>

  <?php if ($canManage): ?>
    <form method="post" action="/committees/<?= (int) $committee['id'] ?>/meetings" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
          <label class="form-label" for="mt-when"><?= e(__('committees.scheduled_at')) ?></label>
          <input type="datetime-local" class="form-control" id="mt-when" name="scheduled_at" required>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="mt-location"><?= e(__('committees.location')) ?></label>
          <input class="form-control" id="mt-location" name="location" maxlength="150">
        </div>
        <div class="col-12 col-md-4 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('committees.schedule_meeting')) ?></button>
        </div>
        <div class="col-12">
          <label class="form-label" for="mt-agenda"><?= e(__('committees.agenda')) ?></label>
          <textarea class="form-control" id="mt-agenda" name="agenda" rows="2" maxlength="2000"></textarea>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($meetings === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('committees.no_meetings')) ?></h3>
      <p class="n-empty-description"><?= e(__('committees.no_meetings_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="vstack gap-3">
      <?php foreach ($meetings as $meeting): ?>
        <div class="card">
          <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
              <div>
                <div class="fw-semibold" dir="ltr"><?= e((string) $meeting['scheduled_at']) ?></div>
                <div class="small text-muted">
                  <?= e((string) ($meeting['location'] ?? '—')) ?>
                  <?php if ($meeting['held_at'] !== null): ?>
                    · <?= e(__('committees.held_at')) ?> <span dir="ltr"><?= e((string) $meeting['held_at']) ?></span>
                  <?php endif; ?>
                </div>
              </div>
              <span class="badge text-bg-<?= $meetingTone[$meeting['status']] ?? 'secondary' ?>">
                <?= e(__('committees.meeting_status.' . $meeting['status'])) ?>
              </span>
            </div>

            <?php if (!empty($meeting['agenda'])): ?>
              <div class="mt-2">
                <div class="small text-muted"><?= e(__('committees.agenda')) ?></div>
                <div class="text-pre-wrap"><?= e((string) $meeting['agenda']) ?></div>
              </div>
            <?php endif; ?>

            <?php if (!empty($meeting['minutes'])): ?>
              <div class="mt-2">
                <div class="small text-muted"><?= e(__('committees.minutes')) ?></div>
                <div class="text-pre-wrap"><?= e((string) $meeting['minutes']) ?></div>
              </div>
            <?php endif; ?>

            <?php if ($canManage && $meeting['status'] === 'planned'): ?>
              <div class="row g-2 mt-2">
                <div class="col-12 col-lg-8">
                  <form method="post" action="/committees/<?= (int) $committee['id'] ?>/meetings/<?= (int) $meeting['id'] ?>/hold" class="row g-2 align-items-end">
                    <?= CsrfMiddleware::field() ?>
                    <div class="col-12 col-md-8">
                      <label class="form-label" for="min-<?= (int) $meeting['id'] ?>"><?= e(__('committees.minutes')) ?></label>
                      <textarea class="form-control" id="min-<?= (int) $meeting['id'] ?>" name="minutes" rows="2" required></textarea>
                    </div>
                    <div class="col-12 col-md-4 d-grid">
                      <button type="submit" class="btn btn-outline-success"><?= e(__('committees.mark_held')) ?></button>
                    </div>
                  </form>
                </div>
                <div class="col-12 col-lg-4 d-flex align-items-end">
                  <form method="post" action="/committees/<?= (int) $committee['id'] ?>/meetings/<?= (int) $meeting['id'] ?>/cancel">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-outline-secondary"><?= e(__('committees.cancel_meeting')) ?></button>
                  </form>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section>
  <h2 class="h5 mb-3"><?= e(__('committees.actions')) ?></h2>

  <?php if ($canManage): ?>
    <form method="post" action="/committees/<?= (int) $committee['id'] ?>/actions" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
          <label class="form-label" for="a-title"><?= e(__('committees.action_title')) ?></label>
          <input class="form-control" id="a-title" name="title" required maxlength="200">
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label" for="a-owner"><?= e(__('committees.owner')) ?></label>
          <select class="form-select" id="a-owner" name="owner_user_id" required>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int) $user['id'] ?>"><?= e($user['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="a-due"><?= e(__('committees.due_date')) ?></label>
          <input type="date" class="form-control" id="a-due" name="due_date" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="a-meeting"><?= e(__('committees.from_meeting')) ?></label>
          <select class="form-select" id="a-meeting" name="meeting_id">
            <option value=""><?= e(__('committees.no_meeting')) ?></option>
            <?php foreach ($heldMeetings as $held): ?>
              <option value="<?= (int) $held['id'] ?>" dir="ltr"><?= e((string) $held['scheduled_at']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-1 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('common.add')) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($actions === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('clipboard-list', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('committees.no_actions')) ?></h3>
      <p class="n-empty-description"><?= e(__('committees.no_actions_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('committees.action_title')) ?></th>
            <th><?= e(__('committees.owner')) ?></th>
            <th><?= e(__('committees.due_date')) ?></th>
            <th><?= e(__('common.status')) ?></th>
            <th class="text-end"><?= e(__('common.actions')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($actions as $action): ?>
            <tr>
              <td>
                <?= e((string) $action['title']) ?>
                <?php if (!empty($action['meeting_at'])): ?>
                  <div class="small text-muted"><?= e(__('committees.from_meeting')) ?> <span dir="ltr"><?= e((string) $action['meeting_at']) ?></span></div>
                <?php endif; ?>
                <?php if (!empty($action['outcome'])): ?>
                  <div class="small text-muted"><?= e((string) $action['outcome']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= e((string) $action['owner_name']) ?></td>
              <td dir="ltr" class="small"><?= e((string) $action['due_date']) ?></td>
              <td>
                <span class="badge text-bg-<?= $action['status'] === 'open' ? 'warning' : ($action['status'] === 'done' ? 'success' : 'secondary') ?>">
                  <?= e(__('committees.action_status.' . $action['status'])) ?>
                </span>
              </td>
              <td class="text-end">
                <?php if ($canManage && $action['status'] === 'open'): ?>
                  <form method="post" action="/committees/<?= (int) $committee['id'] ?>/actions/<?= (int) $action['id'] ?>/complete" class="d-inline-flex align-items-end gap-2">
                    <?= CsrfMiddleware::field() ?>
                    <div>
                      <label class="visually-hidden" for="out-<?= (int) $action['id'] ?>"><?= e(__('committees.outcome')) ?></label>
                      <input class="form-control form-control-sm" id="out-<?= (int) $action['id'] ?>" name="outcome" required maxlength="1000" placeholder="<?= e(__('committees.outcome')) ?>">
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-success"><?= e(__('committees.complete_action')) ?></button>
                  </form>
                  <form method="post" action="/committees/<?= (int) $committee['id'] ?>/actions/<?= (int) $action['id'] ?>/cancel" class="d-inline">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('common.cancel')) ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
