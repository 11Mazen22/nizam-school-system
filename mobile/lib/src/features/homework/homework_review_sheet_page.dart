import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/api_client.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/models.dart';
import 'homework_review_page.dart';

final homeworkSheetProvider = FutureProvider.family<
    ({HomeworkReviewSheet sheet, String? cachedAt}), int>((ref, id) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).homeworkSheet(id);
});

/// The native review sheet. It reads the authoritative roster and writes
/// through the same `HomeworkService::saveReview` rules the web uses, so a
/// score above the maximum or an off-roster learner is refused by the server,
/// not only by the form.
class HomeworkReviewSheetPage extends ConsumerStatefulWidget {
  const HomeworkReviewSheetPage({required this.assignmentId, super.key});

  final int assignmentId;

  @override
  ConsumerState<HomeworkReviewSheetPage> createState() =>
      _HomeworkReviewSheetPageState();
}

class _HomeworkReviewSheetPageState
    extends ConsumerState<HomeworkReviewSheetPage> {
  final Map<int, String> _statuses = {};
  final Map<int, TextEditingController> _scores = {};
  final Map<int, TextEditingController> _feedback = {};
  int? _seeded;
  bool _saving = false;

  @override
  void dispose() {
    for (final c in _scores.values) {
      c.dispose();
    }
    for (final c in _feedback.values) {
      c.dispose();
    }
    super.dispose();
  }

  void _seed(HomeworkReviewSheet sheet) {
    if (_seeded == sheet.id) return;
    _seeded = sheet.id;
    for (final row in sheet.rows) {
      _statuses[row.studentId] = row.status == 'pending' ? '' : row.status;
      _scores[row.studentId] = TextEditingController(
          text: row.score == null ? '' : _number(row.score!));
      _feedback[row.studentId] = TextEditingController(text: row.feedback);
    }
  }

  static String _number(double value) =>
      value == value.truncateToDouble()
          ? value.toStringAsFixed(0)
          : value.toStringAsFixed(2);

  Future<void> _save(HomeworkReviewSheet sheet) async {
    final l10n = AppLocalizations.of(context);
    final rows = <Map<String, dynamic>>[];
    for (final row in sheet.rows) {
      final status = _statuses[row.studentId] ?? '';
      final rawScore = _scores[row.studentId]?.text.trim() ?? '';
      if (rawScore.isNotEmpty && status != 'submitted' && status != 'late') {
        continue;
      }
      if (rawScore.isNotEmpty) {
        final score = double.tryParse(rawScore);
        if (score == null ||
            score < 0 ||
            (sheet.maxScore != null && score > sheet.maxScore!)) {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(l10n.reviewScoreRange(
                _number(sheet.maxScore ?? 0))),
          ));
          return;
        }
      }
      rows.add({
        'student_id': row.studentId,
        'status': status,
        'score': rawScore.isEmpty ? null : rawScore,
        'feedback': _feedback[row.studentId]?.text.trim() ?? '',
      });
    }
    if (rows.isEmpty) {
      return;
    }

    setState(() => _saving = true);
    try {
      await ref
          .read(mobileRepositoryProvider)
          .saveHomeworkReview(sheet.id, rows);
      ref.invalidate(homeworkSheetProvider(sheet.id));
      ref.invalidate(homeworkQueueProvider);
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(l10n.reviewSaved)));
      if (ModalRoute.of(context)?.canPop ?? false) {
        Navigator.of(context).maybePop();
      }
    } on ApiFailure catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(e.isNetwork
            ? l10n.reviewSaveOffline
            : describeError(l10n, e)),
      ));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final async = ref.watch(homeworkSheetProvider(widget.assignmentId));

    return Scaffold(
      appBar: AppBar(title: Text(l10n.reviewSheetTitle)),
      body: async.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.cloud_off_outlined, size: 42, color: scheme.outline),
              const SizedBox(height: 12),
              Text(describeError(l10n, error), textAlign: TextAlign.center),
              const SizedBox(height: 12),
              OutlinedButton(
                onPressed: () =>
                    ref.invalidate(homeworkSheetProvider(widget.assignmentId)),
                child: Text(l10n.retry),
              ),
            ],
          ),
        ),
        data: (result) {
          final sheet = result.sheet;
          _seed(sheet);
          return ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
            children: [
              if (result.cachedAt != null)
                Container(
                  margin: const EdgeInsets.only(bottom: 10),
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: NizamColors.warning.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(
                    l10n.reviewCachedAt(result.cachedAt!),
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ),
              _SheetHeader(sheet: sheet),
              const SizedBox(height: 12),
              if (!sheet.canReview)
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: NizamColors.warning.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(l10n.reviewNotReviewable),
                )
              else ...[
                for (final row in sheet.rows) _RowEditor(
                  row: row,
                  maxScore: sheet.maxScore,
                  status: _statuses[row.studentId] ?? '',
                  scoreController: _scores[row.studentId]!,
                  feedbackController: _feedback[row.studentId]!,
                  onStatus: (value) =>
                      setState(() => _statuses[row.studentId] = value),
                ),
                const SizedBox(height: 12),
                FilledButton.icon(
                  onPressed: _saving ? null : () => _save(sheet),
                  icon: _saving
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.save_outlined),
                  label: Text(l10n.reviewSave),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

class _SheetHeader extends StatelessWidget {
  const _SheetHeader({required this.sheet});

  final HomeworkReviewSheet sheet;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final done = sheet.summary.roster - sheet.summary.pending;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(sheet.title,
                style: Theme.of(context)
                    .textTheme
                    .titleLarge
                    ?.copyWith(fontWeight: FontWeight.w800)),
            const SizedBox(height: 4),
            Text('${sheet.className} · ${sheet.subject} · ${sheet.dueOn}',
                style: Theme.of(context)
                    .textTheme
                    .bodySmall
                    ?.copyWith(color: scheme.onSurfaceVariant)),
            const SizedBox(height: 12),
            ClipRRect(
              borderRadius: BorderRadius.circular(6),
              child: LinearProgressIndicator(
                value: sheet.summary.roster == 0
                    ? 0
                    : done / sheet.summary.roster,
                minHeight: 8,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              l10n.reviewReviewedProgress(done, sheet.summary.roster),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
      ),
    );
  }
}

class _RowEditor extends StatelessWidget {
  const _RowEditor({
    required this.row,
    required this.maxScore,
    required this.status,
    required this.scoreController,
    required this.feedbackController,
    required this.onStatus,
  });

  final HomeworkReviewRow row;
  final double? maxScore;
  final String status;
  final TextEditingController scoreController;
  final TextEditingController feedbackController;
  final ValueChanged<String> onStatus;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final scored = status == 'submitted' || status == 'late';
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(row.fullName,
                      style: Theme.of(context)
                          .textTheme
                          .titleSmall
                          ?.copyWith(fontWeight: FontWeight.w700)),
                ),
                if (row.studentCode.isNotEmpty)
                  Text(row.studentCode,
                      style: Theme.of(context)
                          .textTheme
                          .bodySmall
                          ?.copyWith(color: scheme.onSurfaceVariant)),
              ],
            ),
            const SizedBox(height: 8),
            DropdownButtonFormField<String>(
              initialValue: status,
              isExpanded: true,
              decoration: InputDecoration(
                labelText: l10n.reviewStatus,
                isDense: true,
              ),
              items: [
                DropdownMenuItem(
                    value: '', child: Text(l10n.reviewStatusPending)),
                DropdownMenuItem(
                    value: 'submitted', child: Text(l10n.reviewStatusSubmitted)),
                DropdownMenuItem(
                    value: 'late', child: Text(l10n.reviewStatusLate)),
                DropdownMenuItem(
                    value: 'missing', child: Text(l10n.reviewStatusMissing)),
                DropdownMenuItem(
                    value: 'excused', child: Text(l10n.reviewStatusExcused)),
              ],
              onChanged: (value) => onStatus(value ?? ''),
            ),
            if (scored && maxScore != null) ...[
              const SizedBox(height: 10),
              TextField(
                controller: scoreController,
                keyboardType:
                    const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(
                  labelText: l10n.reviewScore(_number(maxScore!)),
                  isDense: true,
                ),
              ),
            ],
            if (status.isNotEmpty) ...[
              const SizedBox(height: 10),
              TextField(
                controller: feedbackController,
                maxLength: 255,
                decoration: InputDecoration(
                  labelText: l10n.reviewFeedback,
                  isDense: true,
                  counterText: '',
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  static String _number(double value) =>
      value == value.truncateToDouble()
          ? value.toStringAsFixed(0)
          : value.toStringAsFixed(2);
}
