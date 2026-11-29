<?php
/**
 * Data ownership and the data dictionary.
 *
 * @var list<array<string,mixed>> $domains
 * @var list<array<string,mixed>> $fields
 * @var list<array<string,mixed>> $users
 * @var array{tables:int, columns:int, documented_columns:int} $coverage
 * @var list<string> $sensitivities
 * @var list<array{level:string,label_key:string,definition_key:string,who_key:string,export_key:string,retention_key:string,examples_key:string,fields:int}> $classification
 * @var array<string,string> $documentsByLevel
 * @var int $filter
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('data.gov.title');
$pageSubtitle = __('data.gov.subtitle');
$activeNav = 'data-governance';
require dirname(__DIR__) . '/layout/start.php';

$activeDomains = array_values(array_filter($domains, static fn (array $d): bool => (string) $d['status'] === 'active'));
$percent = $coverage['columns'] > 0 ? (int) round($coverage['documented_columns'] * 100 / $coverage['columns']) : 0;
$sensitivityTone = ['public' => 'secondary', 'internal' => 'info', 'confidential' => 'warning', 'restricted' => 'danger'];
$sensitivityLabel = static fn (string $value): string => __('data.gov.sensitivity.' . $value);
$ownerOptions = static function (int $selected) use ($users): string {
    $out = '';
    foreach ($users as $user) {
        $out .= '<option value="' . (int) $user['id'] . '"' . ($selected === (int) $user['id'] ? ' selected' : '') . '>'
            . e((string) $user['full_name']) . ' (' . e((string) $user['username']) . ')</option>';
    }

    return $out;
};
?>

<div class="row g-4 mb-4">
  <div class="col-12 col-lg-8">
    <div class="alert alert-light border d-flex gap-2 align-items-start mb-0">
      <?= icon('database') ?>
      <div class="small">
        <strong><?= e(__('data.gov.scope_title')) ?></strong>
        <?= e(__('data.gov.scope_help')) ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-4">
    <div class="card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span class="small text-muted"><?= e(__('data.gov.coverage')) ?></span>
          <strong><?= $percent ?>%</strong>
        </div>
        <div class="progress" role="progressbar" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100" style="height:.5rem">
          <div class="progress-bar" style="width:<?= $percent ?>%"></div>
        </div>
        <p class="small text-muted mb-0 mt-2">
          <?= e(__('data.gov.coverage_detail', [
              'documented' => (string) $coverage['documented_columns'],
              'columns' => (string) $coverage['columns'],
              'tables' => (string) $coverage['tables'],
          ])) ?>
        </p>
      </div>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-12">
    <section class="card" id="classification">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('shield-check') ?><?= e(__('data.class.title')) ?>
      </div>
      <div class="card-body">
        <p class="small text-muted"><?= e(__('data.class.subtitle')) ?></p>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th><?= e(__('data.class.level')) ?></th>
                <th><?= e(__('data.class.definition')) ?></th>
                <th><?= e(__('data.class.who')) ?></th>
                <th><?= e(__('data.class.export')) ?></th>
                <th><?= e(__('data.class.retention')) ?></th>
                <th><?= e(__('data.class.examples')) ?></th>
                <th class="text-end"><?= e(__('data.class.fields')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($classification as $row): ?>
                <?php $level = (string) $row['level']; ?>
                <tr>
                  <td>
                    <span class="badge <?= $level === 'public' ? 'text-bg-secondary' : ($level === 'internal' ? 'text-bg-info' : ($level === 'confidential' ? 'text-bg-warning' : 'text-bg-danger')) ?>">
                      <?= e(__($row['label_key'])) ?>
                    </span>
                  </td>
                  <td class="small"><?= e(__($row['definition_key'])) ?></td>
                  <td class="small"><?= e(__($row['who_key'])) ?></td>
                  <td class="small"><?= e(__($row['export_key'])) ?></td>
                  <td class="small"><?= e(__($row['retention_key'])) ?></td>
                  <td class="small"><?= e(__($row['examples_key'])) ?></td>
                  <td class="text-end font-monospace"><?= e((string) $row['fields']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (array_sum(array_column($classification, 'fields')) === 0): ?>
          <p class="small text-muted mb-0 mt-3" role="note"><?= e(__('data.class.fields_empty')) ?></p>
        <?php endif; ?>
        <p class="small text-muted mb-0 mt-3">
          <?= e(__('data.class.documents_note')) ?>
          <?php
          $docSummary = [];
          foreach (['public', 'internal', 'confidential', 'restricted'] as $level) {
              $count = count(array_filter($documentsByLevel, static fn (string $docLevel): bool => $docLevel === $level));
              $docSummary[] = __('data.class.level.' . $level) . ': ' . $count;
          }
          echo e(implode(' · ', $docSummary));
          ?>
        </p>
      </div>
    </section>
  </div>
</div>

<div class="row g-4">
  <div class="col-12 col-xl-5">
    <section class="card" id="domains">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('layers') ?><?= e(__('data.gov.domains')) ?></div>
      <div class="card-body">
        <?php if ($domains === []): ?>
          <p class="small text-muted"><?= e(__('data.gov.no_domains')) ?></p>
        <?php else: ?>
          <?php foreach ($domains as $domain): ?>
            <div class="border rounded p-3 mb-3">
              <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                <strong><?= e((string) $domain['name_en']) ?> · <?= e((string) $domain['name_ar']) ?></strong>
                <span class="badge text-bg-<?= $domain['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e(__('data.gov.status.' . $domain['status'])) ?></span>
              </div>
              <p class="small mb-1"><?= e((string) $domain['purpose']) ?></p>
              <p class="small text-muted mb-1">
                <?= e(__('data.gov.owner')) ?>: <strong><?= e((string) $domain['owner_name']) ?></strong>
                <?php if (!empty($domain['custodian_name'])): ?>
                  · <?= e(__('data.gov.custodian')) ?>: <?= e((string) $domain['custodian_name']) ?>
                <?php endif; ?>
              </p>
              <p class="small text-muted mb-2">
                <span class="badge text-bg-<?= e($sensitivityTone[(string) $domain['sensitivity']] ?? 'secondary') ?>"><?= e($sensitivityLabel((string) $domain['sensitivity'])) ?></span>
                · <?= e(__('data.gov.field_count', ['count' => (string) (int) $domain['field_count']])) ?>
                · <a href="/data-governance?domain=<?= (int) $domain['id'] ?>#fields"><?= e(__('data.gov.show_fields')) ?></a>
              </p>
              <?php if ($domain['status'] === 'active'): ?>
                <form method="post" action="/data-governance/domains/<?= (int) $domain['id'] ?>/retire" class="d-flex gap-1">
                  <?= CsrfMiddleware::field() ?>
                  <input class="form-control form-control-sm" name="reason" maxlength="500" required placeholder="<?= e(__('data.gov.retire_reason')) ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap"><?= e(__('data.gov.retire')) ?></button>
                </form>
              <?php else: ?>
                <p class="small text-muted mb-0"><?= e((string) ($domain['retire_reason'] ?? '')) ?></p>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>

        <form method="post" action="/data-governance/domains" class="row g-2 align-items-end">
          <?= CsrfMiddleware::field() ?>
          <div class="col-6">
            <label class="form-label small" for="domain_code"><?= e(__('data.gov.code')) ?></label>
            <input class="form-control" id="domain_code" name="code" maxlength="60" dir="ltr" required placeholder="student_records">
          </div>
          <div class="col-6">
            <label class="form-label small" for="domain_sensitivity"><?= e(__('data.gov.sensitivity')) ?></label>
            <select class="form-select" id="domain_sensitivity" name="sensitivity" required>
              <?php foreach ($sensitivities as $sensitivity): ?>
                <option value="<?= e($sensitivity) ?>"><?= e($sensitivityLabel($sensitivity)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small" for="domain_name_en"><?= e(__('data.gov.name_en')) ?></label>
            <input class="form-control" id="domain_name_en" name="name_en" maxlength="120" required>
          </div>
          <div class="col-12">
            <label class="form-label small" for="domain_name_ar"><?= e(__('data.gov.name_ar')) ?></label>
            <input class="form-control" id="domain_name_ar" name="name_ar" maxlength="120" required dir="rtl">
          </div>
          <div class="col-12">
            <label class="form-label small" for="domain_purpose"><?= e(__('data.gov.purpose')) ?></label>
            <textarea class="form-control" id="domain_purpose" name="purpose" rows="2" maxlength="500" required></textarea>
          </div>
          <div class="col-12">
            <label class="form-label small" for="domain_owner"><?= e(__('data.gov.owner')) ?></label>
            <select class="form-select" id="domain_owner" name="owner_user_id" required>
              <option value=""><?= e(__('data.gov.choose_owner')) ?></option>
              <?= $ownerOptions(0) ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small" for="domain_custodian"><?= e(__('data.gov.custodian')) ?></label>
            <select class="form-select" id="domain_custodian" name="custodian_user_id">
              <option value=""><?= e(__('data.gov.none')) ?></option>
              <?= $ownerOptions(0) ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small" for="domain_reviewed"><?= e(__('data.gov.last_reviewed')) ?></label>
            <input class="form-control" type="date" id="domain_reviewed" name="last_reviewed_on" dir="ltr">
          </div>
          <div class="col-6">
            <label class="form-label small" for="domain_next"><?= e(__('data.gov.next_review')) ?></label>
            <input class="form-control" type="date" id="domain_next" name="next_review_on" dir="ltr">
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary w-100"><?= e(__('data.gov.add_domain')) ?></button>
          </div>
        </form>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-7">
    <section class="card" id="fields">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="d-inline-flex align-items-center gap-2"><?= icon('list') ?><?= e(__('data.gov.fields')) ?></span>
        <?php if ($filter > 0): ?>
          <a class="small" href="/data-governance#fields"><?= e(__('data.gov.clear_filter')) ?></a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <?php if ($fields === []): ?>
          <p class="small text-muted"><?= e(__('data.gov.no_fields')) ?></p>
        <?php else: ?>
          <div class="table-responsive mb-3">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <th><?= e(__('data.gov.column')) ?></th>
                  <th><?= e(__('data.gov.meaning')) ?></th>
                  <th><?= e(__('data.gov.sensitivity')) ?></th>
                  <th><?= e(__('data.gov.owner')) ?></th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($fields as $field): ?>
                  <tr>
                    <td>
                      <code dir="ltr"><?= e((string) $field['table_name']) ?>.<strong><?= e((string) $field['column_name']) ?></strong></code>
                      <div class="small text-muted"><?= e((string) $field['domain_name_en']) ?></div>
                    </td>
                    <td class="small">
                      <div><?= e((string) $field['meaning_en']) ?></div>
                      <div dir="rtl"><?= e((string) $field['meaning_ar']) ?></div>
                    </td>
                    <td><span class="badge text-bg-<?= e($sensitivityTone[(string) $field['sensitivity']] ?? 'secondary') ?>"><?= e($sensitivityLabel((string) $field['sensitivity'])) ?></span></td>
                    <td class="small"><?= e((string) $field['effective_owner_name']) ?></td>
                    <td>
                      <details>
                        <summary class="btn btn-sm btn-outline-secondary"><?= e(__('common.edit')) ?></summary>
                        <form method="post" action="/data-governance/fields/<?= (int) $field['id'] ?>" class="row g-2 mt-2">
                          <?= CsrfMiddleware::field() ?>
                          <div class="col-12">
                            <label class="form-label small" for="fe_<?= (int) $field['id'] ?>_en"><?= e(__('data.gov.meaning_en')) ?></label>
                            <textarea class="form-control form-control-sm" id="fe_<?= (int) $field['id'] ?>_en" name="meaning_en" rows="2" maxlength="500" required><?= e((string) $field['meaning_en']) ?></textarea>
                          </div>
                          <div class="col-12">
                            <label class="form-label small" for="fe_<?= (int) $field['id'] ?>_ar"><?= e(__('data.gov.meaning_ar')) ?></label>
                            <textarea class="form-control form-control-sm" id="fe_<?= (int) $field['id'] ?>_ar" name="meaning_ar" rows="2" maxlength="500" required dir="rtl"><?= e((string) $field['meaning_ar']) ?></textarea>
                          </div>
                          <div class="col-6">
                            <label class="form-label small" for="fe_<?= (int) $field['id'] ?>_sens"><?= e(__('data.gov.sensitivity')) ?></label>
                            <select class="form-select form-select-sm" id="fe_<?= (int) $field['id'] ?>_sens" name="sensitivity" required>
                              <?php foreach ($sensitivities as $sensitivity): ?>
                                <option value="<?= e($sensitivity) ?>"<?= $field['sensitivity'] === $sensitivity ? ' selected' : '' ?>><?= e($sensitivityLabel($sensitivity)) ?></option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div class="col-6">
                            <label class="form-label small" for="fe_<?= (int) $field['id'] ?>_owner"><?= e(__('data.gov.field_owner')) ?></label>
                            <select class="form-select form-select-sm" id="fe_<?= (int) $field['id'] ?>_owner" name="owner_user_id">
                              <option value=""><?= e(__('data.gov.domain_owner')) ?></option>
                              <?= $ownerOptions((int) ($field['owner_user_id'] ?? 0)) ?>
                            </select>
                          </div>
                          <div class="col-12">
                            <label class="form-label small" for="fe_<?= (int) $field['id'] ?>_notes"><?= e(__('data.gov.notes')) ?></label>
                            <input class="form-control form-control-sm" id="fe_<?= (int) $field['id'] ?>_notes" name="notes" maxlength="500" value="<?= e((string) ($field['notes'] ?? '')) ?>">
                          </div>
                          <div class="col-12">
                            <button type="submit" class="btn btn-sm btn-primary"><?= e(__('common.save')) ?></button>
                          </div>
                        </form>
                      </details>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <?php if ($activeDomains !== []): ?>
          <form method="post" action="/data-governance/fields" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-12">
              <label class="form-label small" for="field_domain"><?= e(__('data.gov.domain')) ?></label>
              <select class="form-select" id="field_domain" name="domain_id" required>
                <?php foreach ($activeDomains as $domain): ?>
                  <option value="<?= (int) $domain['id'] ?>"<?= $filter === (int) $domain['id'] ? ' selected' : '' ?>><?= e((string) $domain['name_en']) ?> · <?= e((string) $domain['name_ar']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small" for="field_table"><?= e(__('data.gov.table')) ?></label>
              <input class="form-control" id="field_table" name="table_name" maxlength="64" dir="ltr" required placeholder="students">
            </div>
            <div class="col-6">
              <label class="form-label small" for="field_column"><?= e(__('data.gov.column_name')) ?></label>
              <input class="form-control" id="field_column" name="column_name" maxlength="64" dir="ltr" required placeholder="full_name">
            </div>
            <div class="col-12">
              <label class="form-label small" for="field_meaning_en"><?= e(__('data.gov.meaning_en')) ?></label>
              <textarea class="form-control" id="field_meaning_en" name="meaning_en" rows="2" maxlength="500" required></textarea>
            </div>
            <div class="col-12">
              <label class="form-label small" for="field_meaning_ar"><?= e(__('data.gov.meaning_ar')) ?></label>
              <textarea class="form-control" id="field_meaning_ar" name="meaning_ar" rows="2" maxlength="500" required dir="rtl"></textarea>
            </div>
            <div class="col-6">
              <label class="form-label small" for="field_sensitivity"><?= e(__('data.gov.sensitivity')) ?></label>
              <select class="form-select" id="field_sensitivity" name="sensitivity" required>
                <?php foreach ($sensitivities as $sensitivity): ?>
                  <option value="<?= e($sensitivity) ?>"><?= e($sensitivityLabel($sensitivity)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small" for="field_owner"><?= e(__('data.gov.field_owner')) ?></label>
              <select class="form-select" id="field_owner" name="owner_user_id">
                <option value=""><?= e(__('data.gov.domain_owner')) ?></option>
                <?= $ownerOptions(0) ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label small" for="field_notes"><?= e(__('data.gov.notes')) ?></label>
              <input class="form-control" id="field_notes" name="notes" maxlength="500">
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-primary w-100"><?= e(__('data.gov.add_field')) ?></button>
            </div>
            <div class="col-12">
              <p class="small text-muted mb-0"><?= e(__('data.gov.field_help')) ?></p>
            </div>
          </form>
        <?php else: ?>
          <p class="small text-muted mb-0"><?= e(__('data.gov.need_domain')) ?></p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
