import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../data/office_models.dart';
import 'office_ui.dart';

final admissionsQueueProvider = FutureProvider.family<
    ({AdmissionQueue queue, String? cachedAt}), String>((ref, locale) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).admissionsQueue(locale: locale);
});

/// The admissions pipeline (web: /admissions) as a native queue. Stage counts
/// and applications come from AdmissionsRepository itself; filtering is local
/// to the already-authorized range returned by the API.
class AdmissionsPage extends ConsumerStatefulWidget {
  const AdmissionsPage({super.key});

  @override
  ConsumerState<AdmissionsPage> createState() => _AdmissionsPageState();
}

class _AdmissionsPageState extends ConsumerState<AdmissionsPage> {
  String _stage = '';

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final lease = ref.watch(sessionControllerProvider).lease;
    final allowed = lease?.permissions.contains('admissions.view') ?? false;
    final async =
        allowed ? ref.watch(admissionsQueueProvider(locale)) : null;

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.officeAdmissions),
        actions: [
          IconButton(
            tooltip: l10n.refresh,
            icon: const Icon(Icons.refresh),
            onPressed: () => ref.invalidate(admissionsQueueProvider),
          ),
        ],
      ),
      body: !allowed
          ? NeedsPermission(message: l10n.admissionsNeedsPermission)
          : async!.when(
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
                    onPressed: () => ref.invalidate(admissionsQueueProvider),
                    child: Text(l10n.retry),
                  ),
                ],
              ),
              data: (result) => RefreshIndicator(
                onRefresh: () async {
                  ref.invalidate(admissionsQueueProvider);
                  await ref.read(syncEngineProvider).syncNow();
                  ref.invalidate(admissionsQueueProvider);
                },
                child: _Body(
                  result: result,
                  stage: _stage,
                  onStage: (value) => setState(() => _stage = value),
                ),
              ),
            ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.result,
    required this.stage,
    required this.onStage,
  });

  final ({AdmissionQueue queue, String? cachedAt}) result;
  final String stage;
  final ValueChanged<String> onStage;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final queue = result.queue;
    final rows = stage.isEmpty
        ? queue.applications
        : queue.applications.where((a) => a.status == stage).toList();

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      children: [
        if (result.cachedAt != null) ...[
          CachedNote(fetchedAt: result.cachedAt!),
          const SizedBox(height: 8),
        ],
        _StageScroller(
          statuses: queue.statuses,
          counts: queue.counts,
          selected: stage,
          total: queue.applications.length,
          onSelect: onStage,
        ),
        const SizedBox(height: 12),
        if (rows.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 48),
            child: Column(
              children: [
                Icon(Icons.inbox_outlined,
                    size: 44, color: Theme.of(context).colorScheme.outline),
                const SizedBox(height: 12),
                Text(l10n.admissionsQueueEmpty, textAlign: TextAlign.center),
              ],
            ),
          )
        else
          for (final application in rows)
            _ApplicationCard(application: application),
      ],
    );
  }
}

class _StageScroller extends StatelessWidget {
  const _StageScroller({
    required this.statuses,
    required this.counts,
    required this.selected,
    required this.total,
    required this.onSelect,
  });

  final List<String> statuses;
  final Map<String, int> counts;
  final String selected;
  final int total;
  final ValueChanged<String> onSelect;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    return SizedBox(
      height: 40,
      child: ListView(
        scrollDirection: Axis.horizontal,
        children: [
          Padding(
            padding: const EdgeInsetsDirectional.only(end: 8),
            child: ChoiceChip(
              label: Text('${l10n.filterAll} · $total'),
              selected: selected.isEmpty,
              onSelected: (_) => onSelect(''),
            ),
          ),
          for (final status in statuses)
            Padding(
              padding: const EdgeInsetsDirectional.only(end: 8),
              child: ChoiceChip(
                label: Text(
                    '${stageLabel(l10n, status)} · ${counts[status] ?? 0}'),
                selected: selected == status,
                onSelected: (_) => onSelect(status),
              ),
            ),
        ],
      ),
    );
  }
}

class _ApplicationCard extends StatelessWidget {
  const _ApplicationCard({required this.application});

  final AdmissionSummary application;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final color = stageColor(application.status);
    final initials = application.applicantName.trim().isEmpty
        ? '?'
        : application.applicantName.trim().characters.first;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => context.push('/office/admissions/${application.id}'),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: [
              CircleAvatar(
                radius: 22,
                backgroundColor: color.withValues(alpha: 0.12),
                child: Text(initials,
                    style: TextStyle(
                        color: color, fontWeight: FontWeight.w800)),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(application.applicantName,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: Theme.of(context)
                                  .textTheme
                                  .titleMedium
                                  ?.copyWith(fontWeight: FontWeight.w700)),
                        ),
                        StatusChip(
                            label: stageLabel(l10n, application.status),
                            color: color),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text(
                        l10n.admissionsApplication(
                            application.applicationNumber),
                        style: Theme.of(context)
                            .textTheme
                            .bodySmall
                            ?.copyWith(color: scheme.onSurfaceVariant)),
                    const SizedBox(height: 2),
                    Text(
                        [
                          application.gradeName,
                          if (application.academicYearLabel.isNotEmpty)
                            application.academicYearLabel,
                        ].join(' · '),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context)
                            .textTheme
                            .bodySmall
                            ?.copyWith(color: scheme.onSurfaceVariant)),
                  ],
                ),
              ),
              const SizedBox(width: 4),
              const Icon(Icons.chevron_right),
            ],
          ),
        ),
      ),
    );
  }
}
