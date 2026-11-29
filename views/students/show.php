<?php
/**
 * @var array $student
 * @var array $history
 * @var ?array $currentEnrollment
 * @var array $availableClasses
 * @var ?array $attendanceSummary
 * @var array $disciplineRecords
 * @var array $healthRecords
 * @var ?array $assessmentResults
 * @var ?array $performanceTrend
 */
$pageTitle = $student['full_name'];
$suppressPageTitle = true;
$activeNav = 'students';
require dirname(__DIR__) . '/layout/start.php';
use App\Middleware\CsrfMiddleware;

$canReassign = hasPermission('students.edit') && $currentEnrollment !== null && $currentEnrollment['status'] === 'active' && !empty($availableClasses);
$canUndo = hasPermission('students.promote') && $currentEnrollment !== null && $currentEnrollment['status'] === 'active' && $currentEnrollment['previous_enrollment_id'] !== null;
$currentHistory = null;
if ($currentEnrollment !== null) {
    foreach ($history as $entry) {
        if ((int) $entry['id'] === (int) $currentEnrollment['id']) { $currentHistory = $entry; break; }
    }
}

$attTotal = $attendanceSummary['total_records'] ?? 0;
$attPresent = $attendanceSummary['present_count'] ?? 0;
$attLate = $attendanceSummary['late_count'] ?? 0;
$attAbsent = $attendanceSummary['absent_count'] ?? 0;
$attExcused = $attendanceSummary['excused_count'] ?? 0;
$attRate = $attTotal > 0 ? (int) round((($attPresent + $attLate) / $attTotal) * 100) : null;
$rosterImported = ($student['import_source'] ?? '') === 'roster_csv';
$missingLabel = $rosterImported ? __('students.not_printed') : __('students.not_recorded');
$missingPersonal = [];
if (empty($student['gender'])) { $missingPersonal[] = __('students.gender'); }
if (empty($student['date_of_birth'])) { $missingPersonal[] = __('students.date_of_birth'); }
if (empty($student['religion'])) { $missingPersonal[] = __('students.religion'); }
$missingContact = empty($student['phone']) && empty($student['guardian_phone']) && empty($student['address']);
$classAttribute = trim((string) ($student['class_attribute_raw'] ?? ''));
$secondLanguage = trim((string) ($student['second_language'] ?? ''));
$religionEvidence = (string) ($student['religion_source'] ?? '');
$officialSource = static fn (?string $source): bool => is_string($source) && str_starts_with($source, 'official_roster');
$publicNotes = trim((string) ($student['notes'] ?? ''));
if (preg_match('/^(row|L|R)\s*[LR]?\s*\d+$/iu', $publicNotes) === 1) {
    $publicNotes = '';
}
?>

<section class="n-profile-hero" aria-labelledby="student-name">
  <div class="n-profile-identity">
    <?php if (!empty($student['photo_path'])): ?>
      <img src="/students/<?= (int) $student['id'] ?>/photo" alt="" class="n-profile-photo">
    <?php else: ?>
      <span class="n-profile-placeholder" aria-hidden="true"><?= e(mb_substr($student['full_name'], 0, 1)) ?></span>
    <?php endif; ?>
    <div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <h1 class="n-profile-title" id="student-name"><?= e($student['full_name']) ?></h1>
        <span class="badge <?= $student['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>">
          <?= e($student['status'] === 'active' ? __('common.status_active') : __('common.status_archived')) ?>
        </span>
      </div>
      <div class="n-profile-code mono" dir="ltr"><?= e($student['student_code']) ?></div>
      <?php if ($currentHistory !== null): ?>
        <div class="mt-2 d-flex flex-wrap gap-1">
          <span class="badge text-bg-primary">
            <?= e(currentLocale() === 'ar' ? $currentHistory['grade_name_ar'] : $currentHistory['grade_name_en']) ?> · <?= e($currentHistory['class_name'] ?? __('promotion.unassigned')) ?>
          </span>
          <?php if ($secondLanguage !== ''): ?>
            <span class="badge text-bg-light border"><?= e(__('students.second_language')) ?>: <?= e(__('students.second_language_' . $secondLanguage)) ?></span>
          <?php elseif ($classAttribute !== ''): ?>
            <span class="badge text-bg-light border"><?= e(__('students.class_attribute')) ?>: <?= e($classAttribute) ?></span>
          <?php endif; ?>
          <?php if ($rosterImported): ?>
            <span class="badge text-bg-light border"><?= e(__('students.data_source')) ?>: <?= e(__('students.roster_source')) ?></span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="n-profile-actions">
    <a href="/students" class="btn btn-ghost"><?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('students.title')) ?></span></a>
    <?php
    $docKey = 'student';
    $docParams = ['id' => (string) ((int) $student['id'])];
    require dirname(__DIR__) . '/partials/export-menu.php';
    ?>
    <?php
    $docKey = 'report-card';
    $docLabel = __('document.title.report-card');
    require dirname(__DIR__) . '/partials/export-menu.php';
    $docLabel = null;
    ?>
    <?php if (hasPermission('attendance.view')): ?>
      <a href="/attendance" class="btn btn-outline-secondary"><?= icon('check-circle') ?><span><?= e(__('nav.attendance')) ?></span></a>
    <?php endif; ?>
    <?php if (hasPermission('exams.view')): ?>
      <a href="/exams/report-card/<?= (int) $student['id'] ?>" class="btn btn-outline-secondary"><?= icon('file-text') ?><span><?= e(__('exams.report_card')) ?></span></a>
    <?php endif; ?>
    <?php if (hasPermission('students.edit')): ?>
      <a href="/students/<?= (int) $student['id'] ?>/edit" class="btn btn-primary"><?= icon('edit') ?><span><?= e(__('common.edit')) ?></span></a>
    <?php endif; ?>
    <?php if ($student['status'] === 'active' && hasPermission('students.archive')): ?>
      <form method="post" action="/students/<?= (int) $student['id'] ?>/archive" data-confirm="<?= e(__('students.confirm_archive')) ?>">
        <?= CsrfMiddleware::field() ?>
        <button type="submit" class="btn btn-outline-danger"><?= icon('archive') ?><span><?= e(__('common.archive')) ?></span></button>
      </form>
    <?php endif; ?>
  </div>
</section>

<div class="row g-3 mb-3">
  <div class="col-xl-7">
    <div class="d-flex flex-column gap-3">
      <section class="card" aria-labelledby="personal-info-title">
        <div class="card-header"><?= icon('user') ?><span id="personal-info-title"><?= e(__('students.personal_information')) ?></span></div>
        <div class="card-body">
          <?php if ($missingPersonal !== []): ?>
            <div class="alert alert-warning d-flex flex-column gap-1 mb-3" role="status">
              <div class="fw-semibold d-flex align-items-center gap-2">
                <?= icon('alert-triangle') ?>
                <?= e(__('students.missing_fields_title')) ?>
              </div>
              <div class="small">
                <?= e(__('students.missing_fields_hint')) ?>
                <strong><?= e(implode(currentLocale() === 'ar' ? '، ' : ', ', $missingPersonal)) ?></strong>
              </div>
              <?php if (hasPermission('students.edit')): ?>
                <a class="btn btn-sm btn-warning align-self-start" href="/students/<?= (int) $student['id'] ?>/edit">
                  <?= icon('edit') ?><span><?= e(__('students.complete_data')) ?></span>
                </a>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <dl class="n-detail-list">
            <dt><?= e(__('students.full_name')) ?></dt><dd><?= e($student['full_name']) ?></dd>
            <dt><?= e(__('students.gender')) ?></dt>
            <dd>
              <?= $student['gender'] ? e(__('students.gender_' . $student['gender'])) : '<span class="text-muted">—</span> <span class="badge text-bg-light border">' . e($missingLabel) . '</span>' ?>
              <?php if (!empty($student['gender']) && $officialSource($student['gender_source'] ?? null)): ?><span class="badge text-bg-light border"><?= e(__('students.source_official_roster')) ?></span><?php endif; ?>
            </dd>
            <dt><?= e(__('students.date_of_birth')) ?></dt><dd dir="ltr"><?= $student['date_of_birth'] ? e($student['date_of_birth']) : '<span class="text-muted">—</span> <span class="badge text-bg-light border">' . e($missingLabel) . '</span>' ?></dd>
            <dt><?= e(__('students.religion')) ?></dt>
            <dd>
              <?php if (!empty($student['religion'])): ?>
                <?= e(__('students.religion_' . $student['religion'])) ?>
                <?php if ($officialSource($religionEvidence)): ?><span class="badge text-bg-light border"><?= e(__('students.source_official_roster')) ?></span><?php endif; ?>
              <?php else: ?>
                <span class="text-muted">—</span> <span class="badge text-bg-light border"><?= e($missingLabel) ?></span>
              <?php endif; ?>
            </dd>
            <dt><?= e(__('students.second_language')) ?></dt>
            <dd>
              <?php if ($secondLanguage !== ''): ?>
                <?= e(__('students.second_language_' . $secondLanguage)) ?>
                <?php if (in_array((string) ($student['second_language_source'] ?? ''), ['printed_cell', 'class_heading'], true)): ?><span class="badge text-bg-light border"><?= e(__('students.source_official_roster')) ?></span><?php endif; ?>
              <?php else: ?>
                <span class="text-muted">—</span> <span class="badge text-bg-light border"><?= e($missingLabel) ?></span>
              <?php endif; ?>
            </dd>
          </dl>
        </div>
      </section>

      <section class="card" aria-labelledby="contact-info-title">
        <div class="card-header"><?= icon('phone') ?><span id="contact-info-title"><?= e(__('students.contact_information')) ?></span></div>
        <div class="card-body">
          <?php if ($missingContact): ?>
            <p class="small text-muted mb-3"><?= e(__('students.contact_missing_hint')) ?></p>
          <?php endif; ?>
          <dl class="n-detail-list">
            <dt><?= e(__('students.phone')) ?></dt><dd dir="ltr"><?= e($student['phone'] ?? '—') ?></dd>
            <dt><?= e(__('students.guardian_phone')) ?></dt><dd dir="ltr"><?= e($student['guardian_phone'] ?? '—') ?></dd>
            <dt><?= e(__('students.address')) ?></dt><dd><?= e($student['address'] ?? '—') ?></dd>
            <?php if ($publicNotes !== ''): ?><dt><?= e(__('students.notes')) ?></dt><dd><?= nl2br(e($publicNotes)) ?></dd><?php endif; ?>
          </dl>
        </div>
      </section>

      <section class="card" id="guardians" aria-labelledby="family-guardians-title">
        <div class="card-header justify-content-between flex-wrap">
          <span class="d-flex align-items-center gap-2">
            <?= icon('users-group') ?>
            <span id="family-guardians-title"><?= e(__('guardians.title')) ?></span>
          </span>
          <?php if (hasPermission('guardians.manage') && !empty($allGuardians)): ?>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#linkGuardianModal">
              <?= icon('plus') ?>
              <span><?= e(__('guardians.link_guardian')) ?></span>
            </button>
          <?php endif; ?>
        </div>
        <div class="card-body p-0">
          <?php if (empty($studentGuardians)): ?>
            <div class="n-empty border-0 py-3">
              <div class="n-empty-icon"><?= icon('users-group') ?></div>
              <p class="text-muted small mb-2"><?= e(__('students.guardian_missing_hint')) ?></p>
              <?php if (hasPermission('guardians.manage')): ?>
                <a href="/guardians/create" class="btn btn-sm btn-outline-primary"><?= icon('plus') ?><span><?= e(__('students.add_guardian')) ?></span></a>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <ul class="list-group list-group-flush">
              <?php foreach ($studentGuardians as $g): ?>
                <?php
                $linkVerified = $g['verified_at'] !== null && $g['revoked_at'] === null;
                $linkRevoked = $g['revoked_at'] !== null;
                ?>
                <li class="list-group-item">
                  <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                      <a href="/guardians/<?= (int) $g['id'] ?>" class="fw-semibold text-decoration-none">
                        <?= e($g['full_name']) ?>
                      </a>
                      <span class="badge text-bg-light border ms-1"><?= e(__('guardians.rel_' . ($g['relationship'] ?? 'father'))) ?></span>
                      <?php if (dbBool($g['is_primary'])): ?><span class="badge text-bg-success small ms-1"><?= e(__('guardians.primary')) ?></span><?php endif; ?>
                      <?php if (dbBool($g['is_emergency'])): ?><span class="badge text-bg-danger small ms-1"><?= e(__('guardians.emergency')) ?></span><?php endif; ?>
                      <div dir="ltr" class="font-monospace small text-muted"><?= e($g['phone']) ?></div>
                      <div class="small mt-1 d-flex flex-wrap align-items-center gap-2">
                        <?php if ($linkVerified): ?>
                          <span class="badge text-bg-success"><?= e(__('guardians.verified')) ?></span>
                          <span class="text-muted" dir="ltr"><?= e((string) $g['verified_at']) ?></span>
                          <?php if (!empty($g['verification_reference'])): ?>
                            <span class="text-muted">· <?= e((string) $g['verification_reference']) ?></span>
                          <?php endif; ?>
                        <?php elseif ($linkRevoked): ?>
                          <span class="badge text-bg-secondary"><?= e(__('guardians.revoked')) ?></span>
                          <span class="text-muted" dir="ltr"><?= e((string) $g['revoked_at']) ?></span>
                          <?php if (!empty($g['revocation_reason'])): ?>
                            <span class="text-muted">· <?= e((string) $g['revocation_reason']) ?></span>
                          <?php endif; ?>
                        <?php else: ?>
                          <span class="badge text-bg-warning"><?= e(__('guardians.not_verified')) ?></span>
                          <span class="text-muted"><?= e(__('guardians.not_verified_hint')) ?></span>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="d-flex flex-column align-items-end gap-1">
                      <?php if (hasPermission('guardians.verify')): ?>
                        <?php if ($linkVerified): ?>
                          <details class="small">
                            <summary class="text-danger"><?= e(__('guardians.revoke')) ?></summary>
                            <form method="post" action="/students/<?= (int) $student['id'] ?>/guardians/<?= (int) $g['id'] ?>/revoke" class="d-flex gap-1 mt-1">
                              <?= CsrfMiddleware::field() ?>
                              <input class="form-control form-control-sm" name="revocation_reason" required minlength="3" maxlength="255" placeholder="<?= e(__('guardians.revocation_reason')) ?>" aria-label="<?= e(__('guardians.revocation_reason')) ?>">
                              <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('guardians.revoke')) ?></button>
                            </form>
                          </details>
                        <?php else: ?>
                          <details class="small">
                            <summary class="text-primary"><?= e(__('guardians.verify')) ?></summary>
                            <form method="post" action="/students/<?= (int) $student['id'] ?>/guardians/<?= (int) $g['id'] ?>/verify" class="d-flex gap-1 mt-1">
                              <?= CsrfMiddleware::field() ?>
                              <input class="form-control form-control-sm" name="verification_reference" required minlength="2" maxlength="150" placeholder="<?= e(__('guardians.verification_reference')) ?>" aria-label="<?= e(__('guardians.verification_reference')) ?>">
                              <button type="submit" class="btn btn-sm btn-outline-success"><?= e(__('guardians.verify')) ?></button>
                            </form>
                          </details>
                        <?php endif; ?>
                      <?php endif; ?>
                      <?php if (hasPermission('guardians.manage') && !$linkVerified): ?>
                        <form method="post" action="/students/<?= (int) $student['id'] ?>/guardians/<?= (int) $g['id'] ?>/unlink" data-confirm="<?= e(__('guardians.confirm_unlink')) ?>">
                          <?= CsrfMiddleware::field() ?>
                          <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= e(__('guardians.unlink')) ?>">
                            <?= icon('trash') ?>
                          </button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </section>

      <section class="card" aria-labelledby="academic-info-title">
        <div class="card-header justify-content-between flex-wrap">
          <span class="d-flex align-items-center gap-2"><?= icon('graduation-cap') ?><span id="academic-info-title"><?= e(__('students.academic_information')) ?></span></span>
          <span class="d-flex gap-2 flex-wrap">
            <?php if ($canReassign): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#reassignModal"><?= icon('refresh') ?><span><?= e(__('students.reassign_class')) ?></span></button><?php endif; ?>
            <?php if ($canUndo): ?><form method="post" action="/students/<?= (int) $currentEnrollment['id'] ?>/undo-promotion" data-confirm="<?= e(__('students.confirm_undo_promotion')) ?>"><?= CsrfMiddleware::field() ?><button type="submit" class="btn btn-sm btn-outline-warning"><?= icon('refresh') ?><span><?= e(__('students.undo_promotion')) ?></span></button></form><?php endif; ?>
          </span>
        </div>
        <?php if (empty($history)): ?>
          <div class="card-body"><div class="n-empty border-0 py-3"><div class="n-empty-icon"><?= icon('inbox') ?></div><p><?= e(__('common.no_results')) ?></p></div></div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle n-table-stack mb-0">
              <thead><tr><th><?= e(__('academic_years.title')) ?></th><th><?= e(__('students.grade')) ?></th><th><?= e(__('students.class')) ?></th><th><?= e(__('academic_years.status')) ?></th></tr></thead>
              <tbody><?php foreach ($history as $row): ?><tr><td data-label="<?= e(__('academic_years.title')) ?>" dir="ltr"><?= e($row['year_label']) ?></td><td data-label="<?= e(__('students.grade')) ?>"><?= e(currentLocale() === 'ar' ? $row['grade_name_ar'] : $row['grade_name_en']) ?></td><td data-label="<?= e(__('students.class')) ?>"><?= e($row['class_name'] ?? '—') ?></td><td data-label="<?= e(__('academic_years.status')) ?>"><span class="badge <?= $row['status'] === 'active' ? 'text-bg-success' : 'text-bg-light' ?>"><?= e(__('students.enrollment_status_' . $row['status'])) ?></span></td></tr><?php endforeach; ?></tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

      <?php if ($performanceTrend !== null): ?>
        <?php
        $signalCount = count($performanceTrend['flags']);
        $insufficientCount = count(array_filter(
            $performanceTrend['subjects'],
            static fn (array $subject): bool => $subject['trend'] === 'insufficient'
        ));
        ?>
        <section class="card" aria-labelledby="student-signals-title">
          <div class="card-header justify-content-between flex-wrap">
            <span class="d-flex align-items-center gap-2">
              <?= icon('activity') ?>
              <span id="student-signals-title"><?= e(__('students.learning_signals')) ?></span>
            </span>
            <span class="badge text-bg-<?= $signalCount > 0 ? 'warning' : 'light' ?> <?= $signalCount > 0 ? '' : 'border' ?>">
              <?= e(__('students.learning_signals_count', ['count' => $signalCount])) ?>
            </span>
          </div>
          <div class="card-body">
            <p class="small text-muted">
              <?= e(__('students.learning_signals_thresholds', [
                  'window' => $performanceTrend['thresholds']['window'],
                  'decline' => $performanceTrend['thresholds']['decline_points'],
                  'gap' => $performanceTrend['thresholds']['gap_percent'],
              ])) ?>
            </p>

            <?php if ($signalCount === 0): ?>
              <p class="mb-0 small"><?= e(__('students.learning_signals_none')) ?></p>
            <?php else: ?>
              <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                <?php foreach ($performanceTrend['flags'] as $flag): ?>
                  <?php $subjectName = currentLocale() === 'ar' ? $flag['subject_ar'] : $flag['subject_en']; ?>
                  <li class="d-flex align-items-start gap-2">
                    <span class="badge text-bg-<?= $flag['type'] === 'declining' ? 'danger' : 'warning' ?>">
                      <?= e(__('students.signal_' . $flag['type'])) ?>
                    </span>
                    <span class="small">
                      <strong><?= e((string) $subjectName) ?></strong>
                      <?php if ($flag['type'] === 'declining'): ?>
                        <span dir="ltr"><?= e((string) $flag['earlier_average']) ?>% → <?= e((string) $flag['later_average']) ?>%</span>
                        (<?= e(__('students.signal_decline_detail', [
                            'delta' => abs((float) $flag['delta']),
                            'from' => $flag['from'],
                            'to' => $flag['to'],
                            'count' => $flag['point_count'],
                        ])) ?>)
                      <?php else: ?>
                        <?= e(__('students.signal_gap_detail', [
                            'below' => $flag['below_percent'],
                            'count' => $flag['below_count'],
                            'total' => $flag['point_count'],
                            'lowest' => $flag['lowest'],
                        ])) ?>
                      <?php endif; ?>
                    </span>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

            <?php if ($insufficientCount > 0): ?>
              <p class="small text-muted mt-2 mb-0">
                <?= e(__('students.learning_signals_insufficient', [
                    'count' => $insufficientCount,
                    'min' => $performanceTrend['thresholds']['min_points'],
                ])) ?>
              </p>
            <?php endif; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php if ($assessmentResults !== null): ?>
        <section class="card" aria-labelledby="student-assessments-title">
          <div class="card-header justify-content-between flex-wrap">
            <span class="d-flex align-items-center gap-2">
              <?= icon('clipboard-check') ?>
              <span id="student-assessments-title"><?= e(__('students.assessment_results')) ?></span>
              <?php if (!empty($assessmentResults['year_label'])): ?>
                <span class="text-muted small fw-normal" dir="ltr"><?= e((string) $assessmentResults['year_label']) ?></span>
              <?php endif; ?>
            </span>
            <span class="d-flex align-items-center gap-2 flex-wrap">
              <?php if ($assessmentResults['summary']['average_percent'] !== null): ?>
                <span class="badge text-bg-primary" dir="ltr">
                  <?= e(number_format((float) $assessmentResults['summary']['average_percent'], 1, '.', '')) ?>%
                </span>
              <?php endif; ?>
              <a class="btn btn-sm btn-outline-secondary" href="/assessments/weekly">
                <?= icon('clipboard-check') ?>
                <span><?= e(__('assessments.records_tab')) ?></span>
              </a>
            </span>
          </div>
          <?php if ((int) $assessmentResults['summary']['recorded'] === 0): ?>
            <div class="card-body">
              <div class="n-empty border-0 py-3">
                <div class="n-empty-icon"><?= icon('clipboard-check') ?></div>
                <p class="text-muted small mb-0"><?= e(__('students.no_assessments')) ?></p>
              </div>
            </div>
          <?php else: ?>
            <div class="card-body pb-0">
              <div class="d-flex flex-wrap gap-2 small">
                <span class="badge text-bg-light border"><?= e(__('assessments.scored_count')) ?>: <?= (int) $assessmentResults['summary']['scored'] ?></span>
                <span class="badge text-bg-light border"><?= e(__('assessments.status_absent')) ?>: <?= (int) $assessmentResults['summary']['absent'] ?></span>
                <span class="badge text-bg-light border"><?= e(__('assessments.status_missing')) ?>: <?= (int) $assessmentResults['summary']['missing'] ?></span>
                <?php if ((int) $assessmentResults['summary']['below_half'] > 0): ?>
                  <span class="badge text-bg-warning"><?= e(__('assessments.below_half')) ?>: <?= (int) $assessmentResults['summary']['below_half'] ?></span>
                <?php endif; ?>
              </div>
            </div>
            <div class="table-responsive mt-3">
              <table class="table align-middle n-table-stack mb-0">
                <thead>
                  <tr>
                    <th><?= e(__('assessments.date')) ?></th>
                    <th><?= e(__('assessments.subject')) ?></th>
                    <th><?= e(__('assessments.type')) ?></th>
                    <th><?= e(__('assessments.status_scored')) ?></th>
                    <th><?= e(__('assessments.result')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($assessmentResults['rows'] as $result): ?>
                    <?php
                    $statusTone = match ($result['status']) {
                        'scored' => 'text-bg-success',
                        'absent' => 'text-bg-danger',
                        'missing' => 'text-bg-warning',
                        default => 'text-bg-secondary',
                    };
                    ?>
                    <tr>
                      <td dir="ltr" data-label="<?= e(__('assessments.date')) ?>"><?= e((string) $result['assessment_date']) ?></td>
                      <td data-label="<?= e(__('assessments.subject')) ?>">
                        <span class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $result['subject_ar'] : (string) $result['subject_en']) ?></span>
                        <div class="small text-muted"><?= e((string) $result['class_name']) ?><?php if (!empty($result['title'])): ?> · <?= e((string) $result['title']) ?><?php endif; ?></div>
                      </td>
                      <td data-label="<?= e(__('assessments.type')) ?>">
                        <span class="badge text-bg-light border"><?= e(__('assessments.type_' . $result['assessment_type'])) ?></span>
                      </td>
                      <td data-label="<?= e(__('assessments.status_scored')) ?>">
                        <span class="badge <?= e($statusTone) ?>"><?= e(__('assessments.status_' . $result['status'])) ?></span>
                      </td>
                      <td dir="ltr" data-label="<?= e(__('assessments.result')) ?>">
                        <?php if ($result['score'] === null): ?>
                          <span class="text-muted">—</span>
                        <?php else: ?>
                          <?= e(number_format((float) $result['score'], 2, '.', '')) ?> / <?= e(number_format((float) $result['max_score'], 2, '.', '')) ?>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="card-footer">
              <div class="n-insight-note">
                <?= icon('info') ?>
                <span><?= e(__('students.assessments_note')) ?></span>
              </div>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($homeworkResults !== null): ?>
        <section class="card mt-3" aria-labelledby="student-homework-title">
          <div class="card-header justify-content-between flex-wrap">
            <span class="d-flex align-items-center gap-2">
              <?= icon('clipboard-list') ?>
              <span id="student-homework-title"><?= e(__('students.homework_results')) ?></span>
            </span>
            <span class="d-flex align-items-center gap-2 flex-wrap">
              <?php if ($homeworkResults['summary']['completion'] !== null): ?>
                <span class="badge text-bg-primary" dir="ltr"><?= (int) $homeworkResults['summary']['completion'] ?>%</span>
              <?php endif; ?>
              <a class="btn btn-sm btn-outline-secondary" href="/homework">
                <?= icon('clipboard-list') ?>
                <span><?= e(__('nav.homework')) ?></span>
              </a>
            </span>
          </div>
          <?php if ((int) $homeworkResults['summary']['assigned'] === 0): ?>
            <div class="card-body">
              <div class="n-empty border-0 py-3">
                <div class="n-empty-icon"><?= icon('clipboard-list') ?></div>
                <p class="text-muted small mb-0"><?= e(__('students.no_homework')) ?></p>
              </div>
            </div>
          <?php else: ?>
            <div class="card-body pb-0">
              <div class="d-flex flex-wrap gap-2 small">
                <span class="badge text-bg-success"><?= e(__('homework.status_submitted')) ?>: <?= (int) $homeworkResults['summary']['submitted'] ?></span>
                <?php if ((int) $homeworkResults['summary']['late'] > 0): ?>
                  <span class="badge text-bg-warning"><?= e(__('homework.status_late')) ?>: <?= (int) $homeworkResults['summary']['late'] ?></span>
                <?php endif; ?>
                <?php if ((int) $homeworkResults['summary']['missing'] > 0): ?>
                  <span class="badge text-bg-danger"><?= e(__('homework.status_missing')) ?>: <?= (int) $homeworkResults['summary']['missing'] ?></span>
                <?php endif; ?>
                <?php if ((int) $homeworkResults['summary']['excused'] > 0): ?>
                  <span class="badge text-bg-secondary"><?= e(__('homework.status_excused')) ?>: <?= (int) $homeworkResults['summary']['excused'] ?></span>
                <?php endif; ?>
                <span class="badge text-bg-light border"><?= e(__('homework.status_pending')) ?>: <?= (int) $homeworkResults['summary']['pending'] ?></span>
              </div>
            </div>
            <div class="table-responsive mt-3">
              <table class="table align-middle n-table-stack mb-0">
                <thead>
                  <tr>
                    <th><?= e(__('homework.due')) ?></th>
                    <th><?= e(__('homework.column_title')) ?></th>
                    <th><?= e(__('homework.review_status')) ?></th>
                    <th><?= e(__('homework.score')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach (array_slice($homeworkResults['rows'], 0, 6) as $item): ?>
                    <?php
                    $itemStatus = (string) ($item['review_status'] ?? 'pending');
                    $itemStatus = $itemStatus === '' ? 'pending' : $itemStatus;
                    $itemTone = match ($itemStatus) {
                        'submitted' => 'text-bg-success',
                        'late' => 'text-bg-warning',
                        'missing' => 'text-bg-danger',
                        'excused' => 'text-bg-secondary',
                        default => 'text-bg-light border',
                    };
                    ?>
                    <tr>
                      <td dir="ltr" data-label="<?= e(__('homework.due')) ?>"><?= e((string) $item['due_on']) ?></td>
                      <td data-label="<?= e(__('homework.column_title')) ?>">
                        <span class="fw-semibold"><?= e((string) $item['title']) ?></span>
                        <div class="small text-muted">
                          <?= e(currentLocale() === 'ar' ? (string) $item['subject_ar'] : (string) $item['subject_en']) ?>
                          · <?= e(__('homework.type_' . (string) $item['homework_type'])) ?>
                        </div>
                      </td>
                      <td data-label="<?= e(__('homework.review_status')) ?>">
                        <span class="badge <?= e($itemTone) ?>"><?= e(__('homework.status_' . $itemStatus)) ?></span>
                      </td>
                      <td dir="ltr" data-label="<?= e(__('homework.score')) ?>">
                        <?php if ($item['score'] === null || $item['max_score'] === null): ?>
                          <span class="text-muted">—</span>
                        <?php else: ?>
                          <?= e(number_format((float) $item['score'], 2, '.', '')) ?> / <?= e(number_format((float) $item['max_score'], 2, '.', '')) ?>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="card-footer">
              <div class="n-insight-note">
                <?= icon('info') ?>
                <span><?= e(__('students.homework_note')) ?></span>
              </div>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-xl-5">
    <div class="d-flex flex-column gap-3">
      <?php if ($rubricHistory !== null): ?>
        <section class="card" aria-labelledby="student-rubrics-title">
          <div class="card-header">
            <?= icon('clipboard-check') ?>
            <span id="student-rubrics-title"><?= e(__('rubrics.title')) ?></span>
            <?php if ((int) $rubricHistory['observations'] > 0): ?>
              <span class="badge text-bg-light ms-auto"><?= (int) $rubricHistory['observations'] ?></span>
            <?php endif; ?>
          </div>
          <?php if ($rubricHistory['rows'] === []): ?>
            <div class="card-body">
              <p class="text-muted small mb-0"><?= e(__('rubrics.empty_observations')) ?></p>
            </div>
          <?php else: ?>
            <div class="card-body pb-0">
              <ul class="list-unstyled mb-0">
                <?php foreach (array_slice($rubricHistory['rows'], 0, 4) as $observation): ?>
                  <li class="py-2 border-bottom">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                      <a href="/rubrics/observations/<?= (int) $observation['observation_id'] ?>" class="small fw-semibold text-decoration-none">
                        <?= e(currentLocale() === 'ar' ? (string) $observation['rubric_ar'] : (string) $observation['rubric_en']) ?>
                      </a>
                      <span class="badge text-bg-light border" dir="ltr"><?= e((string) $observation['observed_on']) ?></span>
                    </div>
                    <div class="small text-muted">
                      <?= e((string) $observation['class_name']) ?>
                      <?php if ($observation['percent'] !== null): ?>
                        · <span dir="ltr"><?= e((string) $observation['percent']) ?>%</span>
                      <?php endif; ?>
                      <?php if (!$observation['is_final']): ?>
                        · <?= e(__('rubrics.draft')) ?>
                      <?php endif; ?>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
            <div class="card-footer">
              <div class="n-insight-note"><?= e(__('rubrics.not_grades_note')) ?></div>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($projectResults !== null): ?>
        <section class="card" aria-labelledby="student-projects-title">
          <div class="card-header">
            <?= icon('briefcase') ?>
            <span id="student-projects-title"><?= e(__('projects.title')) ?></span>
            <?php if ((int) ($projectResults['active'] + $projectResults['completed']) > 0): ?>
              <span class="badge text-bg-light ms-auto" dir="ltr"><?= (int) ($projectResults['active'] + $projectResults['completed']) ?></span>
            <?php endif; ?>
          </div>
          <?php if ($projectResults['rows'] === []): ?>
            <div class="card-body">
              <p class="text-muted small mb-0"><?= e(__('projects.empty')) ?></p>
            </div>
          <?php else: ?>
            <div class="card-body pb-0">
              <div class="d-flex flex-wrap gap-2 mb-2">
                <span class="badge text-bg-primary"><?= e(__('projects.status_active')) ?>: <?= (int) $projectResults['active'] ?></span>
                <span class="badge text-bg-success"><?= e(__('projects.status_completed')) ?>: <?= (int) $projectResults['completed'] ?></span>
                <?php if ($projectResults['average'] !== null): ?>
                  <span class="badge text-bg-light border" dir="ltr"><?= e((string) $projectResults['average']) ?>%</span>
                <?php endif; ?>
              </div>
              <ul class="list-unstyled mb-0">
                <?php foreach (array_slice($projectResults['rows'], 0, 4) as $item): ?>
                  <li class="py-2 border-bottom">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                      <a href="/projects/<?= (int) $item['id'] ?>" class="small fw-semibold text-decoration-none">
                        <?= e(currentLocale() === 'ar' ? (string) $item['title_ar'] : (string) $item['title_en']) ?>
                      </a>
                      <span class="badge text-bg-<?= ['draft' => 'secondary', 'active' => 'primary', 'submitted' => 'info', 'completed' => 'success', 'archived' => 'light'][(string) $item['status']] ?? 'secondary' ?>">
                        <?= e(__('projects.status_' . (string) $item['status'])) ?>
                      </span>
                    </div>
                    <div class="small text-muted">
                      <?php if (!empty($item['team_name'])): ?><?= e((string) $item['team_name']) ?> · <?php endif; ?>
                      <span dir="ltr"><?= e((string) $item['due_on']) ?></span>
                      <?php if ($item['is_final'] && $item['score'] !== null): ?>
                        · <span dir="ltr"><?= e((string) $item['score']) ?>%</span>
                      <?php endif; ?>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
            <div class="card-footer">
              <div class="n-insight-note"><?= e(__('projects.not_grades_note')) ?></div>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($interventionResults !== null): ?>
        <section class="card" aria-labelledby="student-interventions-title">
          <div class="card-header justify-content-between flex-wrap">
            <span class="d-flex align-items-center gap-2">
              <?= icon('shield') ?>
              <span id="student-interventions-title"><?= e(__('interventions.title')) ?></span>
            </span>
            <span class="d-flex align-items-center gap-2 flex-wrap">
              <?php if ((int) $interventionResults['overdue'] > 0): ?>
                <span class="badge text-bg-warning"><?= e(__('interventions.overdue')) ?>: <?= (int) $interventionResults['overdue'] ?></span>
              <?php endif; ?>
              <?php if (hasPermission('welfare.manage')): ?>
                <a class="btn btn-sm btn-outline-primary" href="/interventions/create?student_id=<?= (int) $student['id'] ?>">
                  <?= icon('plus') ?>
                  <span><?= e(__('interventions.new')) ?></span>
                </a>
              <?php endif; ?>
            </span>
          </div>
          <?php if ($interventionResults['rows'] === []): ?>
            <div class="card-body">
              <p class="text-muted small mb-0"><?= e(__('interventions.empty')) ?></p>
            </div>
          <?php else: ?>
            <div class="card-body pb-0">
              <ul class="list-unstyled mb-0">
                <?php foreach (array_slice($interventionResults['rows'], 0, 4) as $plan): ?>
                  <?php
                    $planTone = match ((string) $plan['status']) {
                        'open' => 'primary',
                        'monitoring' => 'info',
                        'achieved' => 'success',
                        default => 'secondary',
                    };
                  ?>
                  <li class="py-2 border-bottom">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                      <a href="/interventions/<?= (int) $plan['id'] ?>" class="small fw-semibold text-decoration-none">
                        <?= e(__('interventions.reason_' . (string) $plan['reason'])) ?>
                      </a>
                      <span class="badge text-bg-<?= $planTone ?>"><?= e(__('interventions.status_' . (string) $plan['status'])) ?></span>
                    </div>
                    <div class="small text-muted"><?= e((string) $plan['target']) ?></div>
                    <?php if ($plan['review_on'] !== null): ?>
                      <div class="small <?= $plan['review_overdue'] ? 'text-warning-emphasis' : 'text-muted' ?>" dir="ltr">
                        <?= e((string) $plan['review_on']) ?>
                      </div>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
            <div class="card-footer">
              <div class="n-insight-note">
                <?= icon('info') ?>
                <span><?= e(__('students.interventions_note')) ?></span>
              </div>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if (hasPermission('attendance.view')): ?>
        <section class="card" aria-labelledby="student-attendance-title">
          <div class="card-header">
            <?= icon('check-circle') ?>
            <span id="student-attendance-title"><?= e(__('students.attendance_summary')) ?></span>
            <?php if ($attRate !== null): ?>
              <span class="badge text-bg-primary ms-auto" dir="ltr"><?= (int) $attRate ?>%</span>
            <?php endif; ?>
          </div>
          <div class="card-body">
            <?php if ($attTotal === 0): ?>
              <div class="n-empty border-0 py-3">
                <div class="n-empty-icon"><?= icon('check-circle') ?></div>
                <p class="text-muted small mb-0"><?= e(__('students.no_attendance')) ?></p>
              </div>
            <?php else: ?>
              <div class="n-att-rate">
                <span class="n-att-rate-value" dir="ltr"><?= (int) $attRate ?>%</span>
                <span class="n-att-rate-label"><?= e(__('dashboard.attendance_rate')) ?><small><?= (int) $attTotal ?> <?= e(__('common.days_total')) ?></small></span>
              </div>
              <div class="n-att-bar" role="img" aria-label="<?= e(__('students.attendance_summary')) ?>">
                <?php if ($attPresent > 0): ?><span class="n-att-seg n-att-present" style="flex-grow: <?= (int) $attPresent ?>"></span><?php endif; ?>
                <?php if ($attLate > 0): ?><span class="n-att-seg n-att-late" style="flex-grow: <?= (int) $attLate ?>"></span><?php endif; ?>
                <?php if ($attExcused > 0): ?><span class="n-att-seg n-att-excused" style="flex-grow: <?= (int) $attExcused ?>"></span><?php endif; ?>
                <?php if ($attAbsent > 0): ?><span class="n-att-seg n-att-absent" style="flex-grow: <?= (int) $attAbsent ?>"></span><?php endif; ?>
              </div>
              <ul class="n-att-legend">
                <li><i class="n-att-dot n-att-present" aria-hidden="true"></i><span><?= e(__('attendance.status_present')) ?></span><strong dir="ltr"><?= (int) $attPresent ?></strong></li>
                <li><i class="n-att-dot n-att-late" aria-hidden="true"></i><span><?= e(__('attendance.status_late')) ?></span><strong dir="ltr"><?= (int) $attLate ?></strong></li>
                <li><i class="n-att-dot n-att-excused" aria-hidden="true"></i><span><?= e(__('attendance.status_excused')) ?></span><strong dir="ltr"><?= (int) $attExcused ?></strong></li>
                <li><i class="n-att-dot n-att-absent" aria-hidden="true"></i><span><?= e(__('attendance.status_absent')) ?></span><strong dir="ltr"><?= (int) $attAbsent ?></strong></li>
              </ul>
            <?php endif; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php if (hasPermission('welfare.view') || hasPermission('health.view')): ?>
        <section class="card" aria-labelledby="student-welfare-title">
          <div class="card-header">
            <?= icon('shield') ?>
            <span id="student-welfare-title"><?= e(__('students.welfare_records')) ?></span>
            <?php $totalWelfare = count($disciplineRecords) + count($healthRecords); if ($totalWelfare > 0): ?>
              <span class="badge text-bg-light ms-auto"><?= $totalWelfare ?></span>
            <?php endif; ?>
          </div>
          <div class="card-body">
            <?php if (empty($disciplineRecords) && empty($healthRecords)): ?>
              <div class="d-flex align-items-center gap-2 text-muted small py-2">
                <?= icon('check-circle', 'text-success flex-shrink-0') ?>
                <span><?= e(__('students.no_welfare')) ?></span>
              </div>
            <?php else: ?>
              <?php if (hasPermission('welfare.view') && !empty($disciplineRecords)): ?>
                <h2 class="h6 text-uppercase text-muted small fw-bold mb-2"><?= e(__('welfare.discipline_title')) ?></h2>
                <ul class="list-unstyled mb-3">
                  <?php foreach ($disciplineRecords as $record): ?>
                    <li class="py-2 border-bottom">
                      <div class="d-flex justify-content-between align-items-start gap-2">
                        <span class="badge <?= $record['severity'] === 'high' ? 'text-bg-danger' : ($record['severity'] === 'medium' ? 'text-bg-warning' : 'text-bg-secondary') ?>">
                          <?= e(__('welfare.severity_' . $record['severity'])) ?>
                        </span>
                        <time class="small text-muted" dir="ltr"><?= e($record['incident_date']) ?></time>
                      </div>
                      <p class="small mb-1 mt-1"><?= e($record['description']) ?></p>
                      <?php if (!empty($record['action_taken'])): ?>
                        <small class="text-muted d-block"><?= e(__('welfare.action_taken')) ?>: <?= e($record['action_taken']) ?></small>
                      <?php endif; ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>

              <?php if (hasPermission('health.view') && !empty($healthRecords)): ?>
                <h6 class="text-uppercase text-muted small fw-bold mb-2"><?= e(__('welfare.health_title')) ?></h6>
                <ul class="list-unstyled mb-0">
                  <?php foreach ($healthRecords as $record): ?>
                    <li class="py-2 border-bottom">
                      <div class="d-flex justify-content-between align-items-start gap-2">
                        <strong><?= e($record['title']) ?></strong>
                        <time class="small text-muted" dir="ltr"><?= e($record['date_logged']) ?></time>
                      </div>
                      <p class="small text-muted mb-0"><?= e($record['details']) ?></p>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            <?php endif; ?>
          </div>
          <div class="card-footer">
            <div class="n-insight-note">
              <?= icon('lock') ?>
              <span><?= e(__('students.confidential_note')) ?></span>
            </div>
          </div>
        </section>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($canReassign): ?>
  <div class="modal fade" id="reassignModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post" action="/students/<?= (int) $student['id'] ?>/reassign-class" data-loading-submit>
    <?= CsrfMiddleware::field() ?>
    <div class="modal-header"><h2 class="modal-title"><?= e(__('students.reassign_class')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button></div>
    <div class="modal-body"><label class="form-label" for="reassign_class_id"><?= e(__('students.reassign_to')) ?></label><select class="form-select" id="reassign_class_id" name="class_id" required><?php foreach ($availableClasses as $class): ?><?php if ((int) $class['id'] !== (int) ($currentEnrollment['class_id'] ?? 0)): ?><option value="<?= (int) $class['id'] ?>"><?= e($class['name']) ?></option><?php endif; ?><?php endforeach; ?></select><div class="form-text"><?= e(__('students.edit_class_help')) ?></div></div>
    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button><button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('common.save')) ?></button></div>
  </form></div></div></div>
<?php endif; ?>

<?php if (hasPermission('guardians.manage') && !empty($allGuardians)): ?>
  <div class="modal fade" id="linkGuardianModal" tabindex="-1" aria-labelledby="linkGuardianModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <form method="post" action="/students/<?= (int) $student['id'] ?>/guardians/link">
          <?= CsrfMiddleware::field() ?>
          <div class="modal-header">
            <h5 class="modal-title" id="linkGuardianModalLabel"><?= e(__('guardians.link_guardian')) ?></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label" for="guardian_id"><?= e(__('guardians.select_guardian')) ?></label>
              <select class="form-select" id="guardian_id" name="guardian_id" required>
                <?php foreach ($allGuardians as $ag): ?>
                  <option value="<?= (int) $ag['id'] ?>">
                    <?= e($ag['full_name']) ?> (<?= e($ag['phone']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label" for="rel"><?= e(__('guardians.relationship')) ?></label>
              <select class="form-select" id="rel" name="relationship">
                <option value="father"><?= e(__('guardians.rel_father')) ?></option>
                <option value="mother"><?= e(__('guardians.rel_mother')) ?></option>
                <option value="guardian"><?= e(__('guardians.rel_guardian')) ?></option>
                <option value="sponsor"><?= e(__('guardians.rel_sponsor')) ?></option>
                <option value="other"><?= e(__('guardians.rel_other')) ?></option>
              </select>
            </div>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" id="is_primary" name="is_primary" value="1" checked>
              <label class="form-check-label" for="is_primary"><?= e(__('guardians.primary_contact')) ?></label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="is_emergency" name="is_emergency" value="1" checked>
              <label class="form-check-label" for="is_emergency"><?= e(__('guardians.emergency_contact')) ?></label>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button>
            <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2">
              <?= icon('check') ?>
              <span><?= e(__('guardians.link_submit')) ?></span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php
// REQ-6.2: the exit end of the learner lifecycle.
$openExit = null;
foreach ($exitHistory as $exitRow) {
    if (($exitRow['reversed_at'] ?? null) === null) {
        $openExit = $exitRow;
        break;
    }
}
?>
<section class="card" id="exit" aria-labelledby="exit-title">
  <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <span class="d-inline-flex align-items-center gap-2"><?= icon('logout') ?><span id="exit-title"><?= e(__('students.exit_register')) ?></span></span>
    <?php if ($openExit === null && $student['status'] === 'active' && hasPermission('students.archive')): ?>
      <a href="#exit-form" class="btn btn-sm btn-outline-danger"><?= e(__('students.record_exit')) ?></a>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <?php if ($exitHistory === []): ?>
      <p class="small text-muted mb-0"><?= e(__('students.no_exits')) ?></p>
    <?php else: ?>
      <ul class="list-unstyled small mb-0">
        <?php foreach ($exitHistory as $exitRow): ?>
          <li class="mb-3 pb-2 border-bottom">
            <span class="badge text-bg-<?= $exitRow['reversed_at'] === null ? 'secondary' : 'light' ?>">
              <?= e(__('students.exit_type.' . $exitRow['exit_type'])) ?>
            </span>
            <span class="font-monospace"><?= e((string) $exitRow['exit_date']) ?></span>
            <?= e(__('students.recorded_by')) ?>:
            <?= e((string) ($exitRow['recorded_by_name'] ?? __('students.system_actor'))) ?>
            <div class="mt-1"><?= e((string) $exitRow['reason']) ?></div>
            <?php if (!empty($exitRow['destination'])): ?>
              <div class="text-muted"><?= e(__('students.destination')) ?>: <?= e((string) $exitRow['destination']) ?></div>
            <?php endif; ?>
            <?php if ($exitRow['reversed_at'] !== null): ?>
              <div class="text-muted mt-1">
                <?= e(__('students.exit_reversed_on')) ?> <span class="font-monospace"><?= e((string) $exitRow['reversed_at']) ?></span>
                — <?= e((string) ($exitRow['reverse_reason'] ?? '')) ?>
              </div>
            <?php elseif (hasPermission('students.archive')): ?>
              <form method="post" action="/students/exit/reverse" class="d-flex flex-wrap gap-2 mt-2">
                <?= CsrfMiddleware::field() ?>
                <input type="hidden" name="exit_id" value="<?= (int) $exitRow['id'] ?>">
                <input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
                <input type="text" class="form-control form-control-sm w-auto" name="reverse_reason" required maxlength="255"
                       placeholder="<?= e(__('students.reverse_reason')) ?>" aria-label="<?= e(__('students.reverse_reason')) ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('students.reverse_exit')) ?></button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if ($openExit === null && $student['status'] === 'active' && hasPermission('students.archive')): ?>
      <hr>
      <form method="post" action="/students/<?= (int) $student['id'] ?>/exit" id="exit-form" class="row g-2">
        <?= CsrfMiddleware::field() ?>
        <div class="col-12 col-md-4">
          <label class="form-label" for="exit_type"><?= e(__('students.exit_type')) ?></label>
          <select class="form-select" id="exit_type" name="exit_type" required>
            <?php foreach ($exitTypes as $exitType): ?>
              <option value="<?= e($exitType) ?>"><?= e(__('students.exit_type.' . $exitType)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="exit_date"><?= e(__('students.exit_date')) ?></label>
          <input type="date" class="form-control" id="exit_date" name="exit_date" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="destination"><?= e(__('students.destination')) ?></label>
          <input type="text" class="form-control" id="destination" name="destination" maxlength="160">
        </div>
        <div class="col-12">
          <label class="form-label" for="exit_reason"><?= e(__('students.exit_reason')) ?></label>
          <textarea class="form-control" id="exit_reason" name="reason" rows="2" required maxlength="2000"></textarea>
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-danger"><?= e(__('students.record_exit')) ?></button>
        </div>
      </form>
      <p class="small text-muted mt-2 mb-0"><?= e(__('students.exits_rule')) ?></p>
    <?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
