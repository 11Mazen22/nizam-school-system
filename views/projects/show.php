<?php
/**
 * One project: objectives, team and members, milestones, progress, evidence,
 * evaluation and the lifecycle actions.
 *
 * @var array<string,mixed> $project
 * @var list<array<string,mixed>> $objectives
 * @var list<array<string,mixed>> $teams
 * @var list<array<string,mixed>> $members
 * @var list<array<string,mixed>> $milestones
 * @var list<array<string,mixed>> $progress
 * @var list<array<string,mixed>> $attachments
 * @var list<array<string,mixed>> $evaluations
 * @var array<int,list<array<string,mixed>>> $evaluation_scores
 * @var array<string,mixed>|null $rubric
 * @var list<array<string,mixed>> $criteria
 * @var list<array<string,mixed>> $levels
 * @var array<string,mixed> $summary
 * @var bool $editable
 * @var bool $submittable
 * @var bool $completable
 * @var bool $canManage
 * @var bool $canEvaluate
 * @var list<array<string,mixed>> $roster
 */
use App\Middleware\CsrfMiddleware;

$pid = (int) $project['id'];
$status = (string) $project['status'];
$title = currentLocale() === 'ar' ? (string) $project['title_ar'] : (string) $project['title_en'];
$pageTitle = $title;
$activeNav = 'projects';
$pageSubtitle = __('projects.detail_subtitle');
$statusTone = ['draft' => 'secondary', 'active' => 'primary', 'submitted' => 'info', 'completed' => 'success', 'archived' => 'light'][$status] ?? 'secondary';
$memberIds = array_map(static fn (array $m): int => (int) $m['student_id'], $members);
$availableStudents = array_values(array_filter($roster, static fn (array $s): bool => !in_array((int) $s['id'], $memberIds, true)));
$today = date('Y-m-d');

ob_start(); ?>
<a href="/projects" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('projects.title')) ?></span>
</a>
<?php if ($editable): ?>
  <a href="/projects/<?= $pid ?>/edit" class="btn btn-outline-primary d-inline-flex align-items-center gap-2">
    <?= icon('edit') ?><span><?= e(__('common.edit')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <span class="badge text-bg-<?= $statusTone ?><?= $status === 'archived' ? ' border' : '' ?>"><?= e(__('projects.status_' . $status)) ?></span>
  <span class="badge text-bg-light border"><?= e(__('projects.type_' . (string) $project['project_type'])) ?></span>
  <?php if (!empty($project['class_name'])): ?>
    <span class="badge text-bg-light border"><?= e((string) $project['class_name']) ?></span>
  <?php endif; ?>
  <?php if ($project['is_overdue']): ?>
    <span class="badge text-bg-danger"><?= e(__('projects.overdue')) ?></span>
  <?php endif; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-md-3">
    <div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= e(__('projects.starts_on')) ?></div>
      <div class="fw-semibold" dir="ltr"><?= e((string) $project['starts_on']) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= e(__('projects.due_on')) ?></div>
      <div class="fw-semibold" dir="ltr"><?= e((string) $project['due_on']) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= e(__('projects.supervisor')) ?></div>
      <div class="fw-semibold"><?= e((string) ($project['supervisor_teacher_name'] ?? $project['supervisor_user_name'] ?? __('projects.supervisor_any'))) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= e(__('projects.milestones')) ?></div>
      <div class="fw-semibold" dir="ltr"><?= (int) $summary['milestones_done'] ?>/<?= (int) $summary['milestones'] ?>
        <?php if ($summary['progress'] !== null): ?><span class="small text-muted">(<?= (int) $summary['progress'] ?>%)</span><?php endif; ?>
      </div>
    </div></div>
  </div>
</div>

<?php if (!empty($project['description_en']) || !empty($project['description_ar'])): ?>
  <div class="card mb-4"><div class="card-body">
    <p class="mb-0 small"><?= nl2br(e(currentLocale() === 'ar' ? (string) ($project['description_ar'] ?? '') : (string) ($project['description_en'] ?? ''))) ?></p>
  </div></div>
<?php endif; ?>

<div class="alert alert-info d-flex gap-2 align-items-start" role="status">
  <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
  <div class="small"><?= e(__('projects.not_grades_note')) ?></div>
</div>

<?php if ($canManage): ?>
  <div class="d-flex flex-wrap gap-2 mb-4 no-print">
    <?php if ($status === 'draft'): ?>
      <form method="post" action="/projects/<?= $pid ?>/activate" class="d-inline">
        <?= CsrfMiddleware::field() ?>
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('play') ?><?= e(__('projects.activate')) ?></button>
      </form>
    <?php endif; ?>
    <?php if ($submittable): ?>
      <form method="post" action="/projects/<?= $pid ?>/submit" class="d-inline">
        <?= CsrfMiddleware::field() ?>
        <button type="submit" class="btn btn-info btn-sm text-white"><?= icon('upload') ?><?= e(__('projects.mark_submitted')) ?></button>
      </form>
    <?php endif; ?>
    <?php if ($completable): ?>
      <form method="post" action="/projects/<?= $pid ?>/complete" class="d-inline">
        <?= CsrfMiddleware::field() ?>
        <button type="submit" class="btn btn-success btn-sm" data-confirm="<?= e(__('projects.confirm_complete')) ?>"><?= icon('check-circle') ?><?= e(__('projects.mark_complete')) ?></button>
      </form>
    <?php endif; ?>
    <?php if ($status !== 'archived'): ?>
      <form method="post" action="/projects/<?= $pid ?>/archive" class="d-inline">
        <?= CsrfMiddleware::field() ?>
        <button type="submit" class="btn btn-outline-secondary btn-sm" data-confirm="<?= e(__('projects.confirm_archive')) ?>"><?= icon('lock') ?><?= e(__('projects.archive')) ?></button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<!-- Objectives -->
<section class="card mb-4" aria-labelledby="objectivesTitle">
  <div class="card-header"><span id="objectivesTitle" class="fw-semibold"><?= e(__('projects.objectives')) ?></span></div>
  <?php if ($objectives === []): ?>
    <div class="card-body"><p class="small text-muted mb-0"><?= e(__('projects.no_objectives')) ?></p></div>
  <?php else: ?>
    <ol class="list-group list-group-numbered list-group-flush">
      <?php foreach ($objectives as $objective): ?>
        <li class="list-group-item small"><?= e(currentLocale() === 'ar' ? (string) $objective['objective_ar'] : (string) $objective['objective_en']) ?></li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
</section>

<!-- Members and teams -->
<section class="card mb-4" id="members" aria-labelledby="membersTitle">
  <div class="card-header d-flex align-items-center gap-2">
    <span id="membersTitle" class="fw-semibold"><?= e(__('projects.members')) ?></span>
    <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($members) ?></span>
  </div>

  <?php if ($teams !== []): ?>
    <div class="card-body pb-0">
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ($teams as $team): ?>
          <?php $teamCount = count(array_filter($members, static fn (array $m): bool => (int) ($m['team_id'] ?? 0) === (int) $team['id'])); ?>
          <span class="badge text-bg-light border"><?= e((string) $team['name']) ?> · <?= $teamCount ?></span>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($members === []): ?>
    <div class="card-body"><p class="small text-muted mb-0"><?= e(__('projects.no_members')) ?></p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0 n-table-stack">
        <thead>
          <tr>
            <th><?= e(__('rubrics.student')) ?></th>
            <th><?= e(__('projects.team')) ?></th>
            <th><?= e(__('projects.role')) ?></th>
            <th><?= e(__('projects.contribution')) ?></th>
            <?php if ($canManage): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($members as $member): ?>
            <tr>
              <td data-label="<?= e(__('rubrics.student')) ?>">
                <a href="/students/<?= (int) $member['student_id'] ?>" class="text-decoration-none fw-semibold"><?= e((string) $member['full_name']) ?></a>
                <div class="small text-muted" dir="ltr"><?= e((string) $member['student_code']) ?></div>
              </td>
              <td data-label="<?= e(__('projects.team')) ?>" class="small"><?= e((string) ($member['team_name'] ?? '—')) ?></td>
              <td data-label="<?= e(__('projects.role')) ?>" class="small"><?= e((string) ($member['role'] ?? '—')) ?></td>
              <td data-label="<?= e(__('projects.contribution')) ?>" class="small"><?= e((string) ($member['contribution'] ?? '—')) ?></td>
              <?php if ($canManage): ?>
                <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                  <form method="post" action="/projects/<?= $pid ?>/members/remove" class="d-inline">
                    <?= CsrfMiddleware::field() ?>
                    <input type="hidden" name="student_id" value="<?= (int) $member['student_id'] ?>">
                    <button type="submit" class="btn btn-sm btn-ghost text-danger" data-confirm="<?= e(__('projects.confirm_remove_member')) ?>"><?= icon('trash') ?></button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($canManage && !in_array($status, ['completed', 'archived'], true)): ?>
    <div class="card-body border-top">
      <form method="post" action="/projects/<?= $pid ?>/members" class="row g-2 align-items-end">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-4">
          <label class="form-label small" for="addMemberStudent"><?= e(__('rubrics.student')) ?></label>
          <select id="addMemberStudent" name="student_id" class="form-select form-select-sm" required>
            <?php foreach ($availableStudents as $student): ?>
              <option value="<?= (int) $student['id'] ?>"><?= e((string) $student['full_name']) ?> (<?= e((string) $student['student_code']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <?php if ($availableStudents === []): ?><div class="form-text"><?= e(__('projects.all_added')) ?></div><?php endif; ?>
        </div>
        <div class="col-md-3">
          <label class="form-label small" for="addMemberTeam"><?= e(__('projects.team')) ?></label>
          <select id="addMemberTeam" name="team_id" class="form-select form-select-sm">
            <option value=""><?= e(__('projects.team_none')) ?></option>
            <?php foreach ($teams as $team): ?>
              <option value="<?= (int) $team['id'] ?>"><?= e((string) $team['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small" for="addMemberRole"><?= e(__('projects.role')) ?></label>
          <input type="text" id="addMemberRole" name="role" class="form-control form-control-sm" maxlength="80">
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-sm btn-primary w-100" <?= $availableStudents === [] ? 'disabled' : '' ?>><?= icon('plus') ?><?= e(__('common.add')) ?></button>
        </div>
      </form>

      <?php if ((string) $project['project_type'] !== 'individual'): ?>
        <form method="post" action="/projects/<?= $pid ?>/teams" class="row g-2 align-items-end mt-1">
          <?= CsrfMiddleware::field() ?>
          <div class="col-md-6">
            <label class="form-label small" for="newTeamName"><?= e(__('projects.new_team')) ?></label>
            <input type="text" id="newTeamName" name="team_name" class="form-control form-control-sm" maxlength="120" placeholder="<?= e(__('projects.team_placeholder')) ?>">
          </div>
          <div class="col-md-3">
            <button type="submit" class="btn btn-sm btn-outline-primary"><?= icon('users-group') ?><?= e(__('projects.add_team')) ?></button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Milestones -->
<section class="card mb-4" id="milestones" aria-labelledby="milestonesTitle">
  <div class="card-header d-flex align-items-center gap-2">
    <span id="milestonesTitle" class="fw-semibold"><?= e(__('projects.milestones')) ?></span>
    <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($milestones) ?></span>
  </div>
  <?php if ($milestones === []): ?>
    <div class="card-body"><p class="small text-muted mb-0"><?= e(__('projects.no_milestones')) ?></p></div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($milestones as $milestone): ?>
        <?php $isDone = (string) $milestone['status'] === 'done'; ?>
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
          <?php if ($canManage && !in_array($status, ['completed', 'archived'], true)): ?>
            <form method="post" action="/projects/<?= $pid ?>/milestones/status" class="d-inline">
              <?= CsrfMiddleware::field() ?>
              <input type="hidden" name="milestone_id" value="<?= (int) $milestone['id'] ?>">
              <input type="hidden" name="done" value="<?= $isDone ? '0' : '1' ?>">
              <button type="submit" class="btn btn-sm <?= $isDone ? 'btn-success' : 'btn-outline-secondary' ?>" aria-label="<?= e(__('projects.toggle_milestone')) ?>">
                <?= icon($isDone ? 'check-circle' : 'circle') ?>
              </button>
            </form>
          <?php else: ?>
            <span class="badge text-bg-<?= $isDone ? 'success' : 'secondary' ?>"><?= icon($isDone ? 'check' : 'circle') ?></span>
          <?php endif; ?>
          <span class="<?= $isDone ? 'text-decoration-line-through text-muted' : '' ?>">
            <?= e(currentLocale() === 'ar' ? (string) $milestone['title_ar'] : (string) $milestone['title_en']) ?>
          </span>
          <span class="ms-auto small text-muted" dir="ltr">
            <?= $milestone['due_on'] === null ? '' : e((string) $milestone['due_on']) ?>
            <?php if ($milestone['done_on'] !== null): ?> · <?= e((string) $milestone['done_on']) ?><?php endif; ?>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php if ($canManage && in_array($status, ['draft', 'active'], true)): ?>
    <div class="card-body border-top">
      <form method="post" action="/projects/<?= $pid ?>/milestones" class="row g-2 align-items-end">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-4">
          <label class="form-label small" for="msEn"><?= e(__('projects.milestone_en')) ?></label>
          <input type="text" id="msEn" name="title_en" class="form-control form-control-sm" maxlength="160">
        </div>
        <div class="col-md-4">
          <label class="form-label small" for="msAr"><?= e(__('projects.milestone_ar')) ?></label>
          <input type="text" id="msAr" name="title_ar" class="form-control form-control-sm" maxlength="160" dir="rtl">
        </div>
        <div class="col-md-2">
          <label class="form-label small" for="msDue"><?= e(__('projects.due_on')) ?></label>
          <input type="date" id="msDue" name="due_on" class="form-control form-control-sm" max="<?= e((string) $project['due_on']) ?>">
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-sm btn-outline-primary w-100"><?= icon('plus') ?><?= e(__('common.add')) ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>

<!-- Progress -->
<section class="card mb-4" id="progress" aria-labelledby="progressTitle">
  <div class="card-header d-flex align-items-center gap-2">
    <span id="progressTitle" class="fw-semibold"><?= e(__('projects.progress_title')) ?></span>
    <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($progress) ?></span>
  </div>
  <?php if ($progress === []): ?>
    <div class="card-body"><p class="small text-muted mb-0"><?= e(__('projects.no_progress_notes')) ?></p></div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach (array_reverse($progress) as $entry): ?>
        <li class="list-group-item">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span class="small text-muted" dir="ltr"><?= e((string) $entry['recorded_on']) ?></span>
            <?php if ($entry['progress_pct'] !== null): ?>
              <span class="badge text-bg-info" dir="ltr"><?= (int) $entry['progress_pct'] ?>%</span>
            <?php endif; ?>
            <?php if (!empty($entry['recorded_by_name'])): ?>
              <span class="small text-muted">· <?= e((string) $entry['recorded_by_name']) ?></span>
            <?php endif; ?>
          </div>
          <p class="mb-0 small"><?= nl2br(e((string) $entry['note'])) ?></p>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php if ($canManage && !in_array($status, ['completed', 'archived'], true)): ?>
    <div class="card-body border-top">
      <form method="post" action="/projects/<?= $pid ?>/progress" class="row g-2 align-items-end">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-7">
          <label class="form-label small" for="progressNote"><?= e(__('projects.progress_note')) ?></label>
          <textarea id="progressNote" name="note" class="form-control form-control-sm" rows="2" maxlength="2000" required></textarea>
        </div>
        <div class="col-md-2">
          <label class="form-label small" for="progressPct"><?= e(__('projects.progress_pct')) ?></label>
          <input type="number" id="progressPct" name="progress_pct" class="form-control form-control-sm" min="0" max="100">
        </div>
        <div class="col-md-2">
          <label class="form-label small" for="progressDate"><?= e(__('common.date')) ?></label>
          <input type="date" id="progressDate" name="recorded_on" class="form-control form-control-sm" value="<?= e($today) ?>" max="<?= e($today) ?>">
        </div>
        <div class="col-md-1">
          <button type="submit" class="btn btn-sm btn-outline-primary w-100" aria-label="<?= e(__('common.add')) ?>"><?= icon('plus') ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>

<!-- Evidence -->
<section class="card mb-4" id="evidence" aria-labelledby="evidenceTitle">
  <div class="card-header d-flex align-items-center gap-2">
    <span id="evidenceTitle" class="fw-semibold"><?= e(__('projects.evidence')) ?></span>
    <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($attachments) ?></span>
  </div>
  <?php if ($attachments === []): ?>
    <div class="card-body"><p class="small text-muted mb-0"><?= e(__('projects.no_evidence')) ?></p></div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($attachments as $attachment): ?>
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
          <?= icon('paperclip') ?>
          <a href="/projects/<?= $pid ?>/evidence/<?= (int) $attachment['id'] ?>" class="text-decoration-none"><?= e((string) $attachment['original_name']) ?></a>
          <span class="small text-muted ms-auto" dir="ltr"><?= number_format(((int) $attachment['size_bytes']) / 1024, 0) ?> KB</span>
          <?php if (!empty($attachment['uploaded_by_name'])): ?>
            <span class="small text-muted"><?= e((string) $attachment['uploaded_by_name']) ?></span>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php if ($canManage && !in_array($status, ['completed', 'archived'], true)): ?>
    <div class="card-body border-top">
      <form method="post" action="/projects/<?= $pid ?>/evidence" enctype="multipart/form-data" class="row g-2 align-items-end">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-8">
          <label class="form-label small" for="evidenceFile"><?= e(__('projects.upload_evidence')) ?></label>
          <input type="file" id="evidenceFile" name="file" class="form-control form-control-sm" required
                 accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.jpg,.jpeg,.png">
          <div class="form-text"><?= e(__('projects.evidence_hint')) ?></div>
        </div>
        <div class="col-md-4">
          <button type="submit" class="btn btn-sm btn-outline-primary w-100"><?= icon('upload') ?><?= e(__('projects.upload')) ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>

<!-- Evaluation -->
<section class="card mb-4" id="evaluation" aria-labelledby="evaluationTitle">
  <div class="card-header d-flex align-items-center gap-2">
    <span id="evaluationTitle" class="fw-semibold"><?= e(__('projects.evaluation')) ?></span>
    <?php if ($rubric !== null): ?>
      <span class="badge text-bg-light border"><?= e(currentLocale() === 'ar' ? (string) $rubric['name_ar'] : (string) $rubric['name_en']) ?></span>
    <?php endif; ?>
  </div>

  <?php if ($evaluations === []): ?>
    <div class="card-body"><p class="small text-muted mb-0"><?= e(__('projects.no_evaluation')) ?></p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0 n-table-stack">
        <thead>
          <tr>
            <th><?= e(__('projects.evaluated_for')) ?></th>
            <th><?= e(__('projects.score')) ?></th>
            <th><?= e(__('projects.feedback')) ?></th>
            <th><?= e(__('projects.status')) ?></th>
            <th class="text-end"><?= e(__('common.actions')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($evaluations as $evaluation): ?>
            <?php $isFinal = (string) $evaluation['status'] === 'final'; ?>
            <tr>
              <td data-label="<?= e(__('projects.evaluated_for')) ?>">
                <?php if ($evaluation['student_id'] === null): ?>
                  <span class="fw-semibold"><?= e(__('projects.overall')) ?></span>
                <?php else: ?>
                  <a href="/students/<?= (int) $evaluation['student_id'] ?>" class="text-decoration-none"><?= e((string) $evaluation['full_name']) ?></a>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('projects.score')) ?>" dir="ltr"><?= $evaluation['score'] === null ? '—' : e((string) $evaluation['score']) ?></td>
              <td data-label="<?= e(__('projects.feedback')) ?>" class="small"><?= e((string) ($evaluation['feedback'] ?? '—')) ?></td>
              <td data-label="<?= e(__('projects.status')) ?>">
                <span class="badge text-bg-<?= $isFinal ? 'success' : 'secondary' ?>"><?= e(__($isFinal ? 'rubrics.final' : 'rubrics.draft')) ?></span>
              </td>
              <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                <?php if ($canEvaluate && !$isFinal): ?>
                  <form method="post" action="/projects/<?= $pid ?>/evaluations/<?= (int) $evaluation['id'] ?>/finalise" class="d-inline">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-success" data-confirm="<?= e(__('projects.confirm_finalise')) ?>"><?= icon('lock') ?><?= e(__('rubrics.finalise')) ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
            <?php if (!empty($evaluation_scores[(int) $evaluation['id']])): ?>
              <tr>
                <td colspan="5" class="bg-light">
                  <div class="d-flex flex-wrap gap-2 small">
                    <?php foreach ($evaluation_scores[(int) $evaluation['id']] as $score): ?>
                      <span class="badge text-bg-light border">
                        <?= e(currentLocale() === 'ar' ? (string) $score['criterion_ar'] : (string) $score['criterion_en']) ?>:
                        <?= e(currentLocale() === 'ar' ? (string) $score['level_ar'] : (string) $score['level_en']) ?>
                      </span>
                    <?php endforeach; ?>
                  </div>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($canEvaluate && !in_array($status, ['completed', 'archived'], true)): ?>
    <div class="card-body border-top">
      <form method="post" action="/projects/<?= $pid ?>/evaluate" class="row g-3">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-4">
          <label class="form-label small" for="evalStudent"><?= e(__('projects.evaluated_for')) ?></label>
          <select id="evalStudent" name="student_id" class="form-select form-select-sm">
            <option value=""><?= e(__('projects.overall')) ?></option>
            <?php foreach ($members as $member): ?>
              <option value="<?= (int) $member['student_id'] ?>"><?= e((string) $member['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small" for="evalScore"><?= e(__('projects.score')) ?></label>
          <input type="number" id="evalScore" name="score" class="form-control form-control-sm" min="0" max="100" step="0.5">
          <div class="form-text"><?= e(__('projects.score_hint')) ?></div>
        </div>
        <div class="col-md-5">
          <label class="form-label small" for="evalFeedback"><?= e(__('projects.feedback')) ?></label>
          <textarea id="evalFeedback" name="feedback" class="form-control form-control-sm" rows="2" maxlength="4000"></textarea>
        </div>

        <?php if ($criteria !== [] && $levels !== []): ?>
          <div class="col-12">
            <div class="small text-muted mb-1"><?= e(__('projects.criteria_detail')) ?></div>
            <?php foreach ($criteria as $criterion): ?>
              <div class="row g-2 align-items-center mb-1">
                <div class="col-md-6 small"><?= e(currentLocale() === 'ar' ? (string) $criterion['name_ar'] : (string) $criterion['name_en']) ?></div>
                <div class="col-md-6">
                  <select name="levels[<?= (int) $criterion['id'] ?>]" class="form-select form-select-sm" aria-label="<?= e((string) $criterion['name_en']) ?>">
                    <option value="">—</option>
                    <?php foreach ($levels as $level): ?>
                      <option value="<?= (int) $level['id'] ?>"><?= e(currentLocale() === 'ar' ? (string) $level['name_ar'] : (string) $level['name_en']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="col-12">
          <button type="submit" class="btn btn-sm btn-primary"><?= icon('check') ?><?= e(__('projects.save_evaluation')) ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
