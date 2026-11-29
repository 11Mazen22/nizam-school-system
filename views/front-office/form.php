<?php
/**
 * Front office intake form. One screen, because a receptionist is standing.
 *
 * @var list<string> $channels @var list<string> $categories @var list<string> $priorities
 * @var array<string,int> $slaHours
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('front_office.new_request');
$activeNav = 'front-office';
$pageSubtitle = __('front_office.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-lg-8">
    <form method="post" action="/front-office/requests" class="card card-body">
      <?= CsrfMiddleware::field() ?>

      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="subject"><?= e(__('front_office.subject')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="subject" name="subject" maxlength="200" required
                 value="<?= e((string) ($_POST['subject'] ?? '')) ?>"
                 placeholder="<?= e(__('front_office.subject_placeholder')) ?>">
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="requester_name"><?= e(__('front_office.requester')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="requester_name" name="requester_name" maxlength="150" required
                 value="<?= e((string) ($_POST['requester_name'] ?? '')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="requester_phone"><?= e(__('front_office.phone')) ?></label>
          <input class="form-control" id="requester_phone" name="requester_phone" maxlength="40" dir="ltr"
                 value="<?= e((string) ($_POST['requester_phone'] ?? '')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="requester_email"><?= e(__('front_office.email')) ?></label>
          <input class="form-control" id="requester_email" name="requester_email" type="email" maxlength="190" dir="ltr"
                 value="<?= e((string) ($_POST['requester_email'] ?? '')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="student_code"><?= e(__('front_office.student_code')) ?></label>
          <input class="form-control" id="student_code" name="student_code" maxlength="40" dir="ltr"
                 value="<?= e((string) ($_POST['student_code'] ?? '')) ?>">
          <div class="form-text"><?= e(__('front_office.student_code_hint')) ?></div>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="channel"><?= e(__('front_office.channel')) ?></label>
          <select class="form-select" id="channel" name="channel">
            <?php foreach ($channels as $channel): ?>
              <option value="<?= e($channel) ?>" <?= ($_POST['channel'] ?? 'counter') === $channel ? 'selected' : '' ?>><?= e(__('front_office.channel.' . $channel)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="category"><?= e(__('front_office.category')) ?></label>
          <select class="form-select" id="category" name="category">
            <?php foreach ($categories as $category): ?>
              <option value="<?= e($category) ?>" <?= ($_POST['category'] ?? 'general') === $category ? 'selected' : '' ?>><?= e(__('front_office.category.' . $category)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="priority"><?= e(__('front_office.priority')) ?></label>
          <select class="form-select" id="priority" name="priority">
            <?php foreach ($priorities as $priority): ?>
              <option value="<?= e($priority) ?>" <?= ($_POST['priority'] ?? 'normal') === $priority ? 'selected' : '' ?>>
                <?= e(__('front_office.priority.' . $priority)) ?> — <?= (int) $slaHours[$priority] ?>h
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('front_office.sla_hint')) ?></div>
        </div>

        <div class="col-12">
          <label class="form-label" for="body"><?= e(__('front_office.details')) ?></label>
          <textarea class="form-control" id="body" name="body" rows="6" maxlength="5000"><?= e((string) ($_POST['body'] ?? '')) ?></textarea>
        </div>
      </div>

      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= icon('check-circle') ?><?= e(__('front_office.record')) ?></button>
        <a href="/front-office" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card card-body">
      <h2 class="h6 mb-3"><?= e(__('front_office.sla_title')) ?></h2>
      <ul class="list-unstyled small mb-0">
        <?php foreach ($priorities as $priority): ?>
          <li class="d-flex justify-content-between border-bottom py-2">
            <span><?= e(__('front_office.priority.' . $priority)) ?></span>
            <strong dir="ltr"><?= (int) $slaHours[$priority] ?> h</strong>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="small text-muted mt-3 mb-0"><?= e(__('front_office.sla_note')) ?></p>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
