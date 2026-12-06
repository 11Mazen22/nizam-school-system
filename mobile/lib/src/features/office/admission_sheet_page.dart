import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/api_client.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/office_models.dart';
import 'admissions_page.dart';
import 'office_ui.dart';

typedef AdmissionSheetKey = ({int id, String locale});

final admissionSheetProvider = FutureProvider.family<
    ({AdmissionSheet sheet, String? cachedAt}), AdmissionSheetKey>(
  (ref, key) async {
    ref.watch(sessionControllerProvider);
    return ref
        .watch(mobileRepositoryProvider)
        .admissionSheet(key.id, locale: key.locale);
  },
);

/// One admissions file (web: /admissions/{id}): the checklist, the trail and
/// the decision. Writes go through AdmissionDocumentService, so an offer on
/// an incomplete file is refused by the school's own rule, not only the form.
class AdmissionSheetPage extends ConsumerStatefulWidget {
  const AdmissionSheetPage({required this.applicationId, super.key});

  final int applicationId;

  @override
  ConsumerState<AdmissionSheetPage> createState() =>
      _AdmissionSheetPageState();
}

class _AdmissionSheetPageState extends ConsumerState<AdmissionSheetPage> {
  bool _busy = false;

  AdmissionSheetKey get _key => (
        id: widget.applicationId,
        locale: Localizations.localeOf(context).languageCode,
      );

  Future<void> _refresh() async {
    ref.invalidate(admissionSheetProvider);
    ref.invalidate(admissionsQueueProvider);
  }

  Future<void> _act(Future<AdmissionSheet> Function() action,
      {required String success}) async {
    final l10n = AppLocalizations.of(context);
    setState(() => _busy = true);
    try {
      await action();
      await _refresh();
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(success)));
    } on ApiFailure catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(e.isNetwork
            ? l10n.admissionsWriteOffline
            : describeError(l10n, e)),
      ));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _moveStage(AdmissionSheet sheet) async {
    final l10n = AppLocalizations.of(context);
    final options =
        sheet.statuses.where((s) => s != sheet.application.status).toList();
    if (options.isEmpty) return;
    final noteController = TextEditingController();
    String? chosen;
    final answer = await showDialog<({String status, String note})>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialog) => AlertDialog(
          title: Text(l10n.admissionsMoveStageTitle),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: options.first,
                decoration: InputDecoration(labelText: l10n.admissionsMoveStage),
                items: [
                  for (final status in options)
                    DropdownMenuItem(
                        value: status,
                        child: Text(stageLabel(l10n, status))),
                ],
                onChanged: (value) => setDialog(() => chosen = value),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: noteController,
                maxLength: 200,
                decoration:
                    InputDecoration(labelText: l10n.admissionsNoteHint),
              ),
            ],
          ),
          actions: [
            TextButton(
                onPressed: () => Navigator.of(context).pop(),
                child: Text(l10n.cancel)),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(
                  (status: chosen ?? options.first, note: noteController.text)),
              child: Text(l10n.save),
            ),
          ],
        ),
      ),
    );
    noteController.dispose();
    if (answer == null) return;
    await _act(
      () => ref.read(mobileRepositoryProvider).moveAdmissionStage(
            widget.applicationId,
            status: answer.status,
            note: answer.note,
          ),
      success: l10n.admissionsStageUpdated,
    );
  }

  Future<void> _decide(AdmissionSheet sheet, String decision) async {
    final l10n = AppLocalizations.of(context);
    final title = switch (decision) {
      'offer' => l10n.admissionsDecideOffer,
      'waitlist' => l10n.admissionsDecideWaitlist,
      _ => l10n.admissionsDecideReject,
    };
    final noteController = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.admissionsDecisionTitle),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title),
            const SizedBox(height: 12),
            TextField(
              controller: noteController,
              maxLength: 200,
              decoration: InputDecoration(labelText: l10n.admissionsNoteHint),
            ),
          ],
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: Text(l10n.cancel)),
          FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: Text(l10n.save)),
        ],
      ),
    );
    final note = noteController.text;
    noteController.dispose();
    if (confirmed != true) return;
    await _act(
      () => ref.read(mobileRepositoryProvider).recordAdmissionDecision(
            widget.applicationId,
            decision: decision,
            note: note,
          ),
      success: l10n.admissionsDecisionSaved,
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final async = ref.watch(admissionSheetProvider(_key));

    return Scaffold(
      appBar: AppBar(title: Text(l10n.officeAdmissions)),
      body: async.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 48),
            Icon(Icons.cloud_off_outlined,
                size: 44, color: Theme.of(context).colorScheme.outline),
            const SizedBox(height: 12),
            Text(describeError(l10n, error), textAlign: TextAlign.center),
            const SizedBox(height: 12),
            OutlinedButton(
                onPressed: _refresh, child: Text(l10n.retry)),
          ],
        ),
        data: (result) => _SheetBody(
          result: result,
          busy: _busy,
          onMoveStage: () => _moveStage(result.sheet),
          onDecide: (decision) => _decide(result.sheet, decision),
        ),
      ),
    );
  }
}

class _SheetBody extends StatelessWidget {
  const _SheetBody({
    required this.result,
    required this.busy,
    required this.onMoveStage,
    required this.onDecide,
  });

  final ({AdmissionSheet sheet, String? cachedAt}) result;
  final bool busy;
  final VoidCallback onMoveStage;
  final ValueChanged<String> onDecide;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final sheet = result.sheet;
    final application = sheet.application;
    final color = stageColor(application.status);
    final offline = result.cachedAt != null;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      children: [
        if (offline) ...[
          CachedNote(fetchedAt: result.cachedAt!),
          const SizedBox(height: 8),
        ],
        _HeaderCard(application: application, color: color),
        SectionCard(
          title: l10n.admissionsGuardian,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _FactRow(
                  icon: Icons.person_outline,
                  value:
                      '${application.guardian.name} · ${application.guardian.relationship}'),
              _FactRow(
                  icon: Icons.phone_outlined,
                  value: application.guardian.phone),
              if (application.guardian.email != null)
                _FactRow(
                    icon: Icons.mail_outline,
                    value: application.guardian.email!),
            ],
          ),
        ),
        SectionCard(
          title: l10n.admissionsChecklist,
          trailing: Text(
            l10n.admissionsDocsProgress(sheet.received, sheet.totalDocuments),
            style: Theme.of(context)
                .textTheme
                .bodySmall
                ?.copyWith(color: scheme.onSurfaceVariant),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(6),
                child: LinearProgressIndicator(
                  value: sheet.completeness,
                  minHeight: 8,
                  backgroundColor: scheme.surfaceContainerHighest,
                  color: sheet.completeness >= 1
                      ? NizamColors.success
                      : NizamColors.warning,
                ),
              ),
              const SizedBox(height: 10),
              for (final document in sheet.documents)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Row(
                    children: [
                      Icon(
                        document.received
                            ? Icons.check_circle
                            : Icons.radio_button_unchecked,
                        size: 20,
                        color: document.received
                            ? NizamColors.success
                            : scheme.outline,
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(_documentLabel(document.kind),
                            style: Theme.of(context).textTheme.bodyMedium),
                      ),
                      StatusChip(
                        label: document.received
                            ? l10n.admissionsReceived
                            : l10n.admissionsOutstanding,
                        color: document.received
                            ? NizamColors.success
                            : NizamColors.warning,
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
        if (application.assessmentDate != null)
          SectionCard(
            title: l10n.admissionsAssessment,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _FactRow(
                    icon: Icons.event_outlined,
                    value: application.assessmentDate!),
                if (application.assessmentScore != null)
                  _FactRow(
                      icon: Icons.grading_outlined,
                      value: money(application.assessmentScore!)),
                if (application.assessmentNotes != null)
                  _FactRow(
                      icon: Icons.notes_outlined,
                      value: application.assessmentNotes!),
              ],
            ),
          ),
        if (application.decision.date != null)
          SectionCard(
            title: l10n.admissionsDecision,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _FactRow(
                    icon: Icons.event_outlined,
                    value: application.decision.date!),
                if (application.decision.notes != null)
                  _FactRow(
                      icon: Icons.notes_outlined,
                      value: application.decision.notes!),
              ],
            ),
          ),
        SectionCard(
          title: l10n.admissionsTrail,
          child: sheet.history.isEmpty
              ? Text(l10n.admissionsQueueEmpty,
                  style: Theme.of(context)
                      .textTheme
                      .bodySmall
                      ?.copyWith(color: scheme.onSurfaceVariant))
              : Column(
                  children: [
                    for (final step in sheet.history)
                      _TrailRow(step: step),
                  ],
                ),
        ),
        if (sheet.decidable && sheet.canManage && !offline)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: SectionCard(
              title: l10n.admissionsDecisionTitle,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(l10n.admissionsDecisionReady,
                      style: Theme.of(context)
                          .textTheme
                          .bodySmall
                          ?.copyWith(color: scheme.onSurfaceVariant)),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: FilledButton(
                          onPressed: busy ? null : () => onDecide('offer'),
                          child: Text(l10n.admissionsDecideOffer),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton(
                          onPressed: busy ? null : () => onDecide('waitlist'),
                          child: Text(l10n.admissionsDecideWaitlist),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton(
                          onPressed: busy ? null : () => onDecide('reject'),
                          child: Text(l10n.admissionsDecideReject),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        if (sheet.canManage && !offline)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: FilledButton.tonalIcon(
              onPressed: busy ? null : onMoveStage,
              icon: const Icon(Icons.swap_horiz),
              label: Text(l10n.admissionsMoveStage),
            ),
          )
        else if (!sheet.canManage)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Text(l10n.admissionsReadOnly,
                textAlign: TextAlign.center,
                style: Theme.of(context)
                    .textTheme
                    .bodySmall
                    ?.copyWith(color: scheme.onSurfaceVariant)),
          ),
      ],
    );
  }

  static String _documentLabel(String kind) {
    final words = kind.replaceAll('_', ' ');
    return words.isEmpty
        ? kind
        : '${words[0].toUpperCase()}${words.substring(1)}';
  }
}

class _HeaderCard extends StatelessWidget {
  const _HeaderCard({required this.application, required this.color});

  final AdmissionSummary application;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final isRtl = Directionality.of(context) == TextDirection.rtl;
    return Container(
      margin: const EdgeInsets.only(bottom: 6),
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        gradient: LinearGradient(
          begin: isRtl ? Alignment.topRight : Alignment.topLeft,
          end: isRtl ? Alignment.bottomLeft : Alignment.bottomRight,
          colors: [color, color.withValues(alpha: 0.72)],
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(application.applicantName,
                    style: const TextStyle(
                        color: Colors.white,
                        fontSize: 20,
                        fontWeight: FontWeight.w800)),
              ),
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.22),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(stageLabel(l10n, application.status),
                    style: const TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        fontSize: 12)),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            l10n.admissionsApplication(application.applicationNumber),
            style: TextStyle(
                color: Colors.white.withValues(alpha: 0.9), fontSize: 13),
          ),
          const SizedBox(height: 14),
          Wrap(
            spacing: 16,
            runSpacing: 8,
            children: [
              _HeaderFact(icon: Icons.school_outlined, text: application.gradeName),
              if (application.academicYearLabel.isNotEmpty)
                _HeaderFact(
                    icon: Icons.event_available_outlined,
                    text: application.academicYearLabel),
              _HeaderFact(
                  icon: Icons.cake_outlined,
                  text: application.dateOfBirth),
              _HeaderFact(
                  icon: Icons.wc_outlined,
                  text: application.gender == 'f'
                      ? l10n.admissionsGenderF
                      : l10n.admissionsGenderM),
            ],
          ),
        ],
      ),
    );
  }
}

class _HeaderFact extends StatelessWidget {
  const _HeaderFact({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 16, color: Colors.white.withValues(alpha: 0.85)),
        const SizedBox(width: 5),
        Text(text,
            style: TextStyle(
                color: Colors.white.withValues(alpha: 0.95), fontSize: 12.5)),
      ],
    );
  }
}

class _FactRow extends StatelessWidget {
  const _FactRow({required this.icon, required this.value});

  final IconData icon;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: Theme.of(context).colorScheme.outline),
          const SizedBox(width: 8),
          Expanded(child: Text(value)),
        ],
      ),
    );
  }
}

class _TrailRow extends StatelessWidget {
  const _TrailRow({required this.step});

  final AdmissionHistoryStep step;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.alt_route, size: 18, color: stageColor(step.to)),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  step.from == null
                      ? stageLabel(l10n, step.to)
                      : '${stageLabel(l10n, step.from!)} ← ${stageLabel(l10n, step.to)}',
                  style: Theme.of(context)
                      .textTheme
                      .bodyMedium
                      ?.copyWith(fontWeight: FontWeight.w600),
                ),
                Text(
                  [
                    shortStamp(step.createdAt),
                    if (step.actor != null) step.actor!,
                    if (step.note != null && step.note!.isNotEmpty) step.note!,
                  ].join(' · '),
                  style: Theme.of(context)
                      .textTheme
                      .bodySmall
                      ?.copyWith(color: scheme.onSurfaceVariant),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
