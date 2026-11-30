<?php
/**
 * One learner's Baccalaureate readiness, explained.
 *
 * Shared by the staff screen (/baccalaureate/{id}) and the learner's own
 * portal, so the framework, requirements, subject coverage and assessment
 * attempts can never disagree between the two. Every number is traceable to a
 * record a teacher entered; nothing is recomputed here.
 *
 * @var array<string,mixed> $detail
 * @var array<string,mixed> $student
 * @var bool|null $readinessShowIdentity      show the class/grade identity card
 * @var bool|null $readinessShowStaffNotes    show the "notes for staff" block
 * @var bool|null $readinessShowStaffLinks    show links into staff-only screens
 */
$locale = currentLocale();
$showIdentity = $readinessShowIdentity ?? true;
$showStaffNotes = $readinessShowStaffNotes ?? true;
$showStaffLinks = $readinessShowStaffLinks ?? true;

$componentKeys = (array) ($detail['component_keys'] ?? []);
$eligibility = (string) $detail['eligibility'];
$tone = match ($eligibility) {
    'eligible' => 'success',
    'not_eligible' => 'danger',
    'pending' => 'warning',
    default => 'secondary',
};
$explainKey = match ($eligibility) {
    'eligible' => 'baccalaureate.explain_eligible',
    'not_eligible' => 'baccalaureate.explain_not_eligible',
    'pending' => 'baccalaureate.explain_pending',
    default => 'baccalaureate.explain_not_applicable',
};
$statusLabel = __(match ($eligibility) {
    'eligible' => 'baccalaureate.status_eligible',
    'not_eligible' => 'baccalaureate.status_not_eligible',
    'pending' => 'baccalaureate.status_pending',
    default => 'baccalaureate.status_not_applicable',
});
?>
<div class="row g-4">
  <?php if ($showIdentity): ?>
    <div class="col-lg-4">
      <section class="card h-100" aria-labelledby="bac-identity-title">
        <div class="card-header">
          <?= icon('users') ?>
          <span id="bac-identity-title"><?= e(__('baccalaureate.student')) ?></span>
        </div>
        <div class="card-body">
          <h2 class="h5 mb-1"><?= e((string) $detail['class_name']) ?></h2>
          <p class="text-muted small mb-3">
            <?= e($locale === 'ar' ? (string) $detail['grade_ar'] : (string) $detail['grade_en']) ?>
            · <?= e($locale === 'ar' ? (string) $detail['track_name_ar'] : (string) $detail['track_name_en']) ?>
          </p>
          <dl class="row small mb-0">
            <dt class="col-5 text-muted fw-normal"><?= e(__('baccalaureate.pathway')) ?></dt>
            <dd class="col-7 mb-2">
              <?= e($locale === 'ar' ? (string) $detail['pathway_ar'] : (string) $detail['pathway_en']) ?>
              <?php if ((string) $detail['class_pathway'] !== '' && (string) $detail['class_pathway'] !== (string) $detail['pathway_ar']): ?>
                <small class="d-block text-muted"><?= e((string) $detail['class_pathway']) ?></small>
              <?php endif; ?>
            </dd>

            <?php $options = $locale === 'ar' ? (array) $detail['pathway_options_ar'] : (array) $detail['pathway_options_en']; ?>
            <?php if ($options !== []): ?>
              <dt class="col-5 text-muted fw-normal"><?= e(__('baccalaureate.pathway_options')) ?></dt>
              <dd class="col-7 mb-2"><?= e(implode(' / ', array_map('strval', $options))) ?></dd>
            <?php endif; ?>

            <dt class="col-5 text-muted fw-normal"><?= e(__('baccalaureate.required_threshold')) ?></dt>
            <dd class="col-7 mb-0"><span dir="ltr"><?= (int) $detail['rules']['completion_percent'] ?>%</span></dd>
          </dl>
        </div>
      </section>
    </div>
  <?php endif; ?>

  <div class="<?= $showIdentity ? 'col-lg-8' : 'col-12' ?>">
    <section class="card h-100" aria-labelledby="bac-eligibility-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('shield-check') ?>
        <span id="bac-eligibility-title"><?= e(__('baccalaureate.eligibility')) ?></span>
        <span class="badge text-bg-<?= e($tone) ?> ms-auto"><?= e($statusLabel) ?></span>
      </div>
      <div class="card-body">
        <p class="mb-3"><?= e(__($explainKey)) ?></p>

        <div class="d-flex flex-wrap gap-2 mb-3">
          <?php if ((int) ($detail['subject_scheduled_count'] ?? 0) > 0): ?>
            <span class="badge text-bg-light border">
              <?= e(__('baccalaureate.rule_subjects', [
                  'met' => (string) $detail['subject_met_count'],
                  'scheduled' => (string) $detail['subject_scheduled_count'],
              ])) ?>
            </span>
          <?php endif; ?>
          <?php if ($detail['subject_lowest_percent'] !== null): ?>
            <span class="badge text-bg-light border">
              <?= e(__('baccalaureate.rule_lowest')) ?>: <span dir="ltr"><?= (int) $detail['subject_lowest_percent'] ?>%</span>
            </span>
          <?php endif; ?>
        </div>

        <?php if ($eligibility !== 'not_applicable'): ?>
          <section class="border rounded p-3 mb-3" aria-labelledby="bac-rule-title">
            <h3 class="h6 mb-1" id="bac-rule-title"><?= e(__('baccalaureate.rule_title')) ?></h3>
            <p class="small text-muted mb-2"><?= e(__('baccalaureate.rule_explain')) ?></p>
            <p class="small text-muted mb-2"><?= e(__('baccalaureate.rule_counted_note', ['statuses' => implode('، ', array_map(static fn ($s): string => __('assessments.status_' . $s), ['scored']))])) ?></p>
            <?php if ((array) ($detail['subject_eligibility'] ?? []) === []): ?>
              <p class="small text-muted mb-0"><?= e(__('baccalaureate.rule_empty')) ?></p>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                  <thead class="table-light">
                    <tr>
                      <th><?= e(__('assessments.subject')) ?></th>
                      <th><?= e(__('baccalaureate.subject_expected')) ?></th>
                      <th><?= e(__('baccalaureate.subject_recorded')) ?></th>
                      <th><?= e(__('baccalaureate.rule_required_short')) ?></th>
                      <th><?= e(__('baccalaureate.eligibility')) ?></th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ((array) $detail['subject_eligibility'] as $subjectRule): ?>
                      <tr>
                        <td class="fw-semibold"><?= e($locale === 'ar' ? (string) $subjectRule['name_ar'] : (string) $subjectRule['name_en']) ?></td>
                        <td dir="ltr"><?= (int) $subjectRule['expected'] ?></td>
                        <td dir="ltr"><?= (int) $subjectRule['recorded'] ?></td>
                        <td dir="ltr"><?= (int) $subjectRule['required'] ?></td>
                        <td>
                          <span class="badge text-bg-<?= $subjectRule['met'] ? 'success' : 'danger' ?>">
                            <?= e($subjectRule['met'] ? __('baccalaureate.rule_met') : __('baccalaureate.rule_short')) ?>
                            <span dir="ltr"><?= (int) $subjectRule['percent'] ?>%</span>
                          </span>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </section>
        <?php endif; ?>

        <h3 class="h6 mb-2 d-flex align-items-center gap-2">
          <span><?= e(__('baccalaureate.year_work_title')) ?></span>
          <?php if ($detail['year_work_percent'] !== null): ?>
            <span class="badge text-bg-light border" dir="ltr"><?= (int) $detail['year_work_percent'] ?>%</span>
          <?php endif; ?>
        </h3>
        <?php if ($componentKeys === []): ?>
          <p class="text-muted small mb-0"><?= e(__('baccalaureate.explain_not_applicable')) ?></p>
        <?php else: ?>
        <div class="row g-2">
          <?php foreach ($componentKeys as $key): ?>
            <?php $component = $detail['components'][$key] ?? null; if ($component === null) { continue; } ?>
            <?php
              $componentTone = $component['status'] === 'met' ? 'success'
                : ($component['status'] === 'short' ? 'danger' : 'secondary');
              $componentLabel = $component['status'] === 'met'
                ? __('baccalaureate.component_met')
                : ($component['status'] === 'short'
                    ? __('baccalaureate.component_short')
                    : __('baccalaureate.not_scheduled_short'));
              $percent = $component['percent'];
            ?>
            <div class="col-sm-6 col-xl-4">
              <div class="border rounded p-2 h-100">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                  <strong class="small"><?= e(__('baccalaureate.component_' . $key)) ?></strong>
                  <span class="badge text-bg-<?= e($componentTone) ?>"><?= e($componentLabel) ?></span>
                </div>
                <?php if ($component['expected'] === 0): ?>
                  <small class="text-muted"><?= e(__('baccalaureate.component_not_scheduled')) ?></small>
                <?php else: ?>
                  <small class="text-muted d-block mb-1">
                    <?= e(__('baccalaureate.component_progress', [
                        'recorded' => (string) $component['recorded'],
                        'expected' => (string) $component['expected'],
                    ])) ?>
                  </small>
                  <div class="progress" role="progressbar" aria-valuenow="<?= (int) $percent ?>"
                       aria-valuemin="0" aria-valuemax="100"
                       aria-label="<?= e(__('baccalaureate.component_' . $key)) ?>">
                    <div class="progress-bar bg-<?= e($componentTone) ?>" style="width: <?= (int) $percent ?>%"></div>
                  </div>
                  <small class="d-block mt-1" dir="ltr"><?= (int) $percent ?>%</small>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ((array) ($detail['unmeasured'] ?? []) !== []): ?>
          <p class="small text-warning-emphasis mt-3 mb-0">
            <?= e(__('baccalaureate.policy_unmeasured', ['components' => implode(', ', array_map('strval', (array) $detail['unmeasured']))])) ?>
          </p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<section class="card mt-4" aria-labelledby="bac-missing-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('alert-triangle') ?>
    <span id="bac-missing-title"><?= e(__('baccalaureate.missing_title')) ?></span>
  </div>
  <div class="card-body">
    <?php if ((array) ($detail['subject_short'] ?? []) !== []): ?>
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ((array) $detail['subject_eligibility'] as $subjectRule): ?>
          <?php if ($subjectRule['met']) { continue; } ?>
          <span class="badge text-bg-danger">
            <?= e($locale === 'ar' ? (string) $subjectRule['name_ar'] : (string) $subjectRule['name_en']) ?>:
            <span dir="ltr"><?= (int) $subjectRule['recorded'] ?>/<?= (int) $subjectRule['expected'] ?></span>
            · <?= e(__('baccalaureate.rule_short')) ?>
          </span>
        <?php endforeach; ?>
      </div>
    <?php elseif ($eligibility === 'eligible'): ?>
      <p class="text-success mb-0"><?= icon('check-circle') ?> <?= e(__('baccalaureate.missing_none')) ?></p>
    <?php elseif ($eligibility === 'pending'): ?>
      <p class="text-muted mb-0"><?= icon('info') ?> <?= e(__('baccalaureate.missing_pending')) ?></p>
    <?php else: ?>
      <p class="text-muted mb-0"><?= e(__('baccalaureate.explain_not_applicable')) ?></p>
    <?php endif; ?>
  </div>
</section>

<section class="card mt-4" aria-labelledby="bac-subjects-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('book') ?>
    <span id="bac-subjects-title"><?= e(__('baccalaureate.subjects_title')) ?></span>
  </div>
  <?php if ((array) $detail['subjects'] === []): ?>
    <div class="card-body n-empty py-4"><p class="text-muted small mb-0"><?= e(__('baccalaureate.subjects_empty')) ?></p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle mb-0 n-table-stack">
        <thead class="table-light">
          <tr>
            <th><?= e(__('assessments.subject')) ?></th>
            <th><?= e(__('baccalaureate.subject_expected')) ?></th>
            <th><?= e(__('baccalaureate.subject_recorded')) ?></th>
            <th><?= e(__('baccalaureate.subject_completion')) ?></th>
            <th><?= e(__('baccalaureate.subject_average')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ((array) $detail['subjects'] as $subject): ?>
            <tr>
              <td data-label="<?= e(__('assessments.subject')) ?>" class="fw-semibold">
                <?= e($locale === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
              </td>
              <td data-label="<?= e(__('baccalaureate.subject_expected')) ?>" dir="ltr"><?= (int) $subject['expected'] ?></td>
              <td data-label="<?= e(__('baccalaureate.subject_recorded')) ?>" dir="ltr"><?= (int) $subject['recorded'] ?></td>
              <td data-label="<?= e(__('baccalaureate.subject_completion')) ?>">
                <?php if ($subject['percent'] === null): ?>
                  <span class="text-muted">—</span>
                <?php else: ?>
                  <?php $subjectTone = $subject['percent'] >= (int) $detail['rules']['completion_percent'] ? 'success' : 'warning'; ?>
                  <span class="badge text-bg-<?= e($subjectTone) ?>"><span dir="ltr"><?= (int) $subject['percent'] ?>%</span></span>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('baccalaureate.subject_average')) ?>" dir="ltr">
                <?= $subject['average_percent'] === null ? '—' : number_format((float) $subject['average_percent'], 1) . '%' ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php $article10 = (array) ($detail['article10'] ?? []); ?>
<?php if ($article10 !== []): ?>
<section class="card mt-4" aria-labelledby="bac-article10-title">
  <div class="card-header d-flex align-items-center gap-2 flex-wrap">
    <?= icon('clipboard-check') ?>
    <span id="bac-article10-title"><?= e(__('article10.readiness_title')) ?></span>
    <?php if (!empty($article10['year_not_counted'])): ?>
      <span class="badge text-bg-warning ms-auto"><?= e(__('article10.year_not_counted')) ?></span>
    <?php elseif (!empty($article10['second_opportunity_available'])): ?>
      <span class="badge text-bg-info ms-auto"><?= e(__('article10.second')) ?></span>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <p class="small text-muted mb-2">
      <?= e(__('article10.readiness_note', [
          'approved' => (string) ($article10['approved'] ?? 0),
          'pending' => (string) ($article10['pending'] ?? 0),
          'excused' => (string) ($article10['excused_absences'] ?? 0),
      ])) ?>
    </p>
    <?php if (!empty($article10['unsupported_excused'])): ?>
      <p class="small text-warning-emphasis mb-2"><?= e(__('article10.unsupported_excused')) ?></p>
    <?php endif; ?>
    <?php if ($showStaffLinks && hasPermission('students.view')): ?>
      <a href="/students/<?= (int) $detail['student_id'] ?>/exceptions" class="btn btn-sm btn-outline-secondary">
        <?= e(__('article10.cases')) ?>
      </a>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php $finalResult = (array) ($detail['final_result'] ?? []); ?>
<section class="card mt-4" aria-labelledby="bac-final-title">
  <div class="card-header d-flex align-items-center gap-2 flex-wrap">
    <?= icon('award') ?>
    <span id="bac-final-title"><?= e(__('baccalaureate.final_title')) ?></span>
    <?php if ((int) ($finalResult['subject_count'] ?? 0) > 0): ?>
      <span class="badge text-bg-primary ms-auto" dir="ltr">
        <?= number_format((float) $finalResult['total'], 2) ?> / <?= number_format((float) $finalResult['max_total'], 2) ?>
      </span>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <?php if ((array) ($finalResult['subjects'] ?? []) === []): ?>
      <p class="text-muted small mb-0"><?= e(__('baccalaureate.final_empty')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-2">
          <thead class="table-light">
            <tr>
              <th><?= e(__('assessments.subject')) ?></th>
              <th><?= e(__('baccalaureate.final_mark')) ?></th>
              <th><?= e(__('baccalaureate.final_max')) ?></th>
              <th><?= e(__('baccalaureate.final_year')) ?></th>
              <th><?= e(__('baccalaureate.final_attempts')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ((array) $finalResult['subjects'] as $mark): ?>
              <tr>
                <td class="fw-semibold"><?= e($locale === 'ar' ? (string) $mark['name_ar'] : (string) $mark['name_en']) ?></td>
                <td dir="ltr"><?= number_format((float) $mark['score'], 2) ?></td>
                <td dir="ltr"><?= number_format((float) $mark['max_score'], 2) ?></td>
                <td dir="ltr" class="small"><?= e((string) ($mark['exam_year'] ?? '—')) ?></td>
                <td dir="ltr"><?= (int) ($mark['attempts'] ?? 1) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot class="table-light">
            <tr>
              <th><?= e(__('baccalaureate.final_total')) ?></th>
              <th dir="ltr"><?= number_format((float) $finalResult['total'], 2) ?></th>
              <th dir="ltr"><?= number_format((float) $finalResult['max_total'], 2) ?></th>
            </tr>
          </tfoot>
        </table>
      </div>
      <p class="small text-muted mb-0"><?= e(__('baccalaureate.final_note')) ?></p>
      <p class="small text-muted mb-0">
        <?= e(__('baccalaureate.final_scope_note', [
            'scope' => __((string) ($finalResult['attempt_scope'] ?? 'same_year') === 'all_years'
                ? 'baccalaureate.final_scope_all_years'
                : 'baccalaureate.final_scope_same_year'),
        ])) ?>
      </p>
      <?php if (!$finalResult['complete']): ?>
        <?php
        // The number of subjects the certificate needs is policy, not a view
        // constant: a school that configures a different subject count must
        // see that count in the shortfall, not a hardcoded six.
        $finalShortfall = max(0, (int) ($finalResult['required'] ?? 0) - (int) $finalResult['subject_count']);
        ?>
        <p class="small text-warning-emphasis mb-0">
          <?= e(__('baccalaureate.final_incomplete', ['count' => (string) $finalShortfall])) ?>
        </p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<section class="card mt-4" aria-labelledby="bac-assessments-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('clipboard-check') ?>
    <span id="bac-assessments-title"><?= e(__('baccalaureate.assessments_title')) ?></span>
    <span class="badge text-bg-light border ms-auto"><?= count((array) $detail['assessments']) ?></span>
  </div>
  <?php if ((array) $detail['assessments'] === []): ?>
    <div class="card-body n-empty py-4"><p class="text-muted small mb-0"><?= e(__('baccalaureate.assessments_empty')) ?></p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle mb-0 n-table-stack">
        <thead class="table-light">
          <tr>
            <th><?= e(__('assessments.date')) ?></th>
            <th><?= e(__('assessments.subject')) ?></th>
            <th><?= e(__('baccalaureate.assessment_type')) ?></th>
            <th><?= e(__('baccalaureate.assessment_outcome')) ?></th>
            <th><?= e(__('assessments.feedback')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ((array) $detail['assessments'] as $assessment): ?>
            <?php
              $outcomeTone = match ((string) $assessment['status']) {
                  'scored' => 'success',
                  'missing', 'absent' => 'danger',
                  'excused' => 'info',
                  'exempt' => 'secondary',
                  default => 'secondary',
              };
              $label = __(match ((string) $assessment['status']) {
                  'scored' => 'assessments.status_scored',
                  'absent' => 'assessments.status_absent',
                  'excused' => 'assessments.status_excused',
                  'missing' => 'assessments.status_missing',
                  'exempt' => 'assessments.status_exempt',
                  default => 'assessments.status_scored',
              });
            ?>
            <tr>
              <td data-label="<?= e(__('assessments.date')) ?>" dir="ltr"><?= e((string) $assessment['assessment_date']) ?></td>
              <td data-label="<?= e(__('assessments.subject')) ?>" class="fw-semibold">
                <?= e($locale === 'ar' ? (string) $assessment['subject_ar'] : (string) $assessment['subject_en']) ?>
              </td>
              <td data-label="<?= e(__('baccalaureate.assessment_type')) ?>">
                <?= e(__('assessments.type_' . (string) $assessment['assessment_type'])) ?>
                <?php if ((string) ($assessment['assessment_status'] ?? 'scheduled') === 'cancelled'): ?>
                  <span class="badge text-bg-secondary ms-1"><?= e(__('assessments.cancelled_state')) ?></span>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('baccalaureate.assessment_outcome')) ?>">
                <span class="badge text-bg-<?= e($outcomeTone) ?>"><?= e($label) ?></span>
                <?php if ($assessment['status'] === 'scored' && $assessment['score'] !== null): ?>
                  <small class="d-block mt-1" dir="ltr">
                    <?= e(__('baccalaureate.score_of', [
                        'score' => (string) (float) $assessment['score'],
                        'max' => (string) (float) $assessment['max_score'],
                    ])) ?>
                  </small>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('assessments.feedback')) ?>" class="small text-muted">
                <?= $assessment['feedback'] === null || $assessment['feedback'] === '' ? '—' : e((string) $assessment['feedback']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php if ($showStaffNotes): ?>
  <div class="alert alert-info d-flex gap-2 mt-4">
    <?= icon('info', 'n-icon-lg flex-shrink-0') ?>
    <div class="small">
      <strong class="d-block mb-1"><?= e(__('baccalaureate.notes_for_staff')) ?></strong>
      <ul class="mb-1 ps-3">
        <li><?= e(__('baccalaureate.source_assessments')) ?></li>
        <li><?= e(__('baccalaureate.source_homework')) ?></li>
        <li><?= e(__('baccalaureate.source_projects')) ?></li>
      </ul>
      <?= e(__('baccalaureate.note')) ?>
    </div>
  </div>
<?php endif; ?>
