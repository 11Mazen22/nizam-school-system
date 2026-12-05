import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/models.dart';

/// Keyed by the effective UI locale: the backend localizes mission titles at
/// projection time, so the request must carry the language the interface is
/// actually showing (the device language when the member set no override).
final missionsProvider = FutureProvider.family<
    ({MissionCollection data, String? cachedAt}), String>((ref, locale) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).missions(locale: locale);
});

/// The personal Mission Center.
///
/// Every mission comes from the backend's authoritative MissionService — the
/// same projection the web renders. The app never generates, reorders beyond
/// the server's own sections, or re-prioritizes anything locally.
class MissionsPage extends ConsumerWidget {
  const MissionsPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final async = ref.watch(missionsProvider(locale));

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.missionsTitle),
        actions: [
          IconButton(
            tooltip: l10n.refresh,
            icon: const Icon(Icons.refresh),
            onPressed: () =>
                ref.invalidate(missionsProvider(Localizations.localeOf(context).languageCode)),
          ),
        ],
      ),
      body: async.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => _MissionError(
          error: error,
          onRetry: () => ref.invalidate(missionsProvider(locale)),
        ),
        data: (result) => RefreshIndicator(
          onRefresh: () async {
            ref.invalidate(missionsProvider(locale));
            await ref.read(syncEngineProvider).syncNow();
            ref.invalidate(missionsProvider(locale));
          },
          child: _MissionBody(result: result),
        ),
      ),
    );
  }
}

class _MissionError extends StatelessWidget {
  const _MissionError({required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        const SizedBox(height: 48),
        Icon(Icons.cloud_off_outlined,
            size: 44, color: Theme.of(context).colorScheme.outline),
        const SizedBox(height: 12),
        Text(describeError(l10n, error), textAlign: TextAlign.center),
        const SizedBox(height: 16),
        Center(
          child: OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh),
            label: Text(l10n.retry),
          ),
        ),
      ],
    );
  }
}

class _MissionBody extends StatelessWidget {
  const _MissionBody({required this.result});

  final ({MissionCollection data, String? cachedAt}) result;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final data = result.data;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
      children: [
        Text(
          l10n.missionsSubtitle,
          style: Theme.of(context)
              .textTheme
              .bodyMedium
              ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
        ),
        if (data.yearLabel != null) ...[
          const SizedBox(height: 4),
          Text(data.yearLabel!, style: Theme.of(context).textTheme.bodySmall),
        ],
        if (result.cachedAt != null) ...[
          const SizedBox(height: 10),
          _Banner(
            icon: Icons.offline_bolt_outlined,
            color: NizamColors.warning,
            title: l10n.offline,
            body: l10n.missionsCachedAt(_shortDate(result.cachedAt!)),
          ),
        ],
        if (data.partial) ...[
          const SizedBox(height: 10),
          _Banner(
            icon: Icons.warning_amber_rounded,
            color: NizamColors.warning,
            title: l10n.missionsPartialTitle,
            body: l10n.missionsPartialBody(
              data.failed.isEmpty ? '—' : data.failed.join(', '),
            ),
          ),
        ],
        const SizedBox(height: 14),
        _SummaryGrid(summary: data.summary),
        const SizedBox(height: 8),
        if (data.items.isEmpty)
          _EmptyState(partial: data.partial)
        else ...[
          if (data.overdue.isNotEmpty)
            _Section(
              title: l10n.missionsSectionOverdue,
              items: data.overdue,
            ),
          if (data.dueSoon.isNotEmpty)
            _Section(
              title: l10n.missionsSectionDueSoon,
              items: data.dueSoon,
            ),
          if (data.other.isNotEmpty)
            _Section(title: l10n.missionsSectionOther, items: data.other),
        ],
      ],
    );
  }

  static String _shortDate(String iso) {
    final at = DateTime.tryParse(iso)?.toLocal();
    if (at == null) return iso;
    String two(int v) => v.toString().padLeft(2, '0');
    return '${at.year}-${two(at.month)}-${two(at.day)} ${two(at.hour)}:${two(at.minute)}';
  }
}

class _Banner extends StatelessWidget {
  const _Banner({
    required this.icon,
    required this.color,
    required this.title,
    required this.body,
  });

  final IconData icon;
  final Color color;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.09),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: color.withValues(alpha: 0.25)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 20, color: color),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title,
                    style: TextStyle(fontWeight: FontWeight.w700, color: color)),
                const SizedBox(height: 2),
                Text(body, style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _SummaryGrid extends StatelessWidget {
  const _SummaryGrid({required this.summary});

  final MissionSummary summary;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final cards = <({String label, String value, Color color})>[
      (label: l10n.missionsOpen, value: '${summary.open}', color: scheme.primary),
      (
        label: l10n.missionsOverdue,
        value: '${summary.overdue}',
        color: NizamColors.danger
      ),
      (
        label: l10n.missionsHigh,
        value: '${summary.high}',
        color: NizamColors.warning
      ),
      (
        label: l10n.missionsDueSoon,
        value: '${summary.upcoming}',
        color: NizamColors.teal
      ),
    ];

    return LayoutBuilder(builder: (context, constraints) {
      final columns = constraints.maxWidth >= 600 ? 4 : 2;
      final width = (constraints.maxWidth - (columns - 1) * 10) / columns;
      return Wrap(
        spacing: 10,
        runSpacing: 10,
        children: [
          for (final card in cards)
            SizedBox(
              width: width,
              child: Card(
                margin: EdgeInsets.zero,
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        card.value,
                        textDirection: TextDirection.ltr,
                        style: Theme.of(context)
                            .textTheme
                            .headlineSmall
                            ?.copyWith(
                              color: card.color,
                              fontWeight: FontWeight.w800,
                            ),
                      ),
                      const SizedBox(height: 2),
                      Text(card.label,
                          style: Theme.of(context).textTheme.bodySmall),
                    ],
                  ),
                ),
              ),
            ),
        ],
      );
    });
  }
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.items});

  final String title;
  final List<MissionItem> items;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  title,
                  style: Theme.of(context)
                      .textTheme
                      .titleSmall
                      ?.copyWith(fontWeight: FontWeight.w800),
                ),
              ),
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                decoration: BoxDecoration(
                  color: Theme.of(context).colorScheme.surfaceContainerHighest,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Text('${items.length}',
                    style: Theme.of(context).textTheme.labelSmall),
              ),
            ],
          ),
          const SizedBox(height: 8),
          for (final mission in items) _MissionCard(mission: mission),
        ],
      ),
    );
  }
}

class _MissionCard extends StatelessWidget {
  const _MissionCard({required this.mission});

  final MissionItem mission;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final accent = _accent(mission);
    final due = mission.due;

    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () => _openDetails(context, mission),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(_icon(mission.source), size: 20, color: accent),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      mission.title,
                      style: Theme.of(context)
                          .textTheme
                          .titleSmall
                          ?.copyWith(fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      mission.description,
                      style: Theme.of(context)
                          .textTheme
                          .bodySmall
                          ?.copyWith(color: scheme.onSurfaceVariant),
                    ),
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 8,
                      runSpacing: 6,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        _Chip(
                          label: _statusLabel(l10n, mission),
                          color: accent,
                        ),
                        if (due != null && due.isNotEmpty)
                          _Chip(
                            label: l10n.missionsDueOn(due),
                            color: scheme.outline,
                            icon: Icons.event_outlined,
                          ),
                        _Chip(
                          label: _sourceLabel(l10n, mission.source),
                          color: scheme.outline,
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip({required this.label, required this.color, this.icon});

  final String label;
  final Color color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.09),
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: color.withValues(alpha: 0.22)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[
            Icon(icon, size: 13, color: color),
            const SizedBox(width: 4),
          ],
          Text(
            label,
            style: TextStyle(
              color: color,
              fontSize: 11.5,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class _EmptyState extends StatelessWidget {
  const _EmptyState({required this.partial});

  final bool partial;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 56, horizontal: 20),
      child: Column(
        children: [
          Container(
            width: 64,
            height: 64,
            decoration: BoxDecoration(
              color: scheme.primaryContainer.withValues(alpha: 0.5),
              shape: BoxShape.circle,
            ),
            child: Icon(
              partial ? Icons.warning_amber_rounded : Icons.task_alt,
              color: scheme.primary,
              size: 30,
            ),
          ),
          const SizedBox(height: 16),
          Text(
            partial ? l10n.missionsPartialTitle : l10n.missionsEmpty,
            textAlign: TextAlign.center,
            style: Theme.of(context)
                .textTheme
                .titleMedium
                ?.copyWith(fontWeight: FontWeight.w700),
          ),
          if (!partial) ...[
            const SizedBox(height: 6),
            Text(
              l10n.missionsEmptyHint,
              textAlign: TextAlign.center,
              style: Theme.of(context)
                  .textTheme
                  .bodySmall
                  ?.copyWith(color: scheme.onSurfaceVariant),
            ),
          ],
        ],
      ),
    );
  }
}

Future<void> _openDetails(BuildContext context, MissionItem mission) {
  final l10n = AppLocalizations.of(context);
  return showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (sheetContext) {
      final scheme = Theme.of(sheetContext).colorScheme;
      final accent = _accent(mission);
      final route = _mobileRoute(mission);
      return SafeArea(
        child: Padding(
          padding: EdgeInsets.fromLTRB(
            20,
            0,
            20,
            20 + MediaQuery.of(sheetContext).viewInsets.bottom,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: accent.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Icon(_icon(mission.source), color: accent),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Text(
                      mission.title,
                      style: Theme.of(sheetContext)
                          .textTheme
                          .titleMedium
                          ?.copyWith(fontWeight: FontWeight.w700),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              Text(mission.description,
                  style: Theme.of(sheetContext).textTheme.bodyMedium),
              const SizedBox(height: 14),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                children: [
                  _Chip(
                      label: _priorityLabel(l10n, mission), color: accent),
                  _Chip(
                    label: _statusLabel(l10n, mission),
                    color: scheme.outline,
                  ),
                  if (mission.due != null)
                    _Chip(
                      label: l10n.missionsDueOn(mission.due!),
                      color: scheme.outline,
                      icon: Icons.event_outlined,
                    ),
                  _Chip(
                    label: l10n.missionsForYouAs(_roleLabel(l10n, mission.role)),
                    color: scheme.outline,
                  ),
                ],
              ),
              const SizedBox(height: 18),
              if (route != null)
                FilledButton.icon(
                  onPressed: () {
                    Navigator.of(sheetContext).pop();
                    context.go(route);
                  },
                  icon: Icon(_icon(mission.source)),
                  label: Text(mission.action),
                )
              else
                Text(
                  l10n.missionsOnWebOnly,
                  style: Theme.of(sheetContext)
                      .textTheme
                      .bodySmall
                      ?.copyWith(color: scheme.onSurfaceVariant),
                ),
            ],
          ),
        ),
      );
    },
  );
}

/// Only workflows that genuinely exist in the app are opened. Everything else
/// says so honestly instead of pushing a dead or unrelated screen.
String? _mobileRoute(MissionItem mission) {
  if (mission.source == 'attendance' && mission.role != 'guardian') {
    return '/attendance';
  }
  // A teacher's homework mission opens the real native review sheet for that
  // assignment; the id comes from the mission's own entity, never a guess.
  if (mission.source == 'homework' && mission.role == 'teacher') {
    final id = asInt(mission.entity['id']);
    if (id > 0) {
      return '/review/$id';
    }
  }
  return null;
}

Color _accent(MissionItem mission) {
  if (mission.overdue || mission.isCritical) return NizamColors.danger;
  if (mission.priority == 'high' || mission.status == 'due_soon') {
    return NizamColors.warning;
  }
  return NizamColors.primary;
}

IconData _icon(String source) => switch (source) {
      'homework' => Icons.assignment_outlined,
      'attendance' => Icons.fact_check_outlined,
      'recovery' => Icons.shield_outlined,
      'admissions' => Icons.inbox_outlined,
      'hr' => Icons.work_outline,
      'finance' => Icons.account_balance_wallet_outlined,
      _ => Icons.task_outlined,
    };

String _priorityLabel(AppLocalizations l10n, MissionItem mission) =>
    switch (mission.priority) {
      'critical' => l10n.missionsPriorityCritical,
      'high' => l10n.missionsPriorityHigh,
      _ => l10n.missionsPriorityNormal,
    };

String _statusLabel(AppLocalizations l10n, MissionItem mission) =>
    switch (mission.status) {
      'overdue' => l10n.missionsStatusOverdue,
      'due_soon' => l10n.missionsStatusDueSoon,
      'upcoming' => l10n.missionsStatusUpcoming,
      _ => l10n.missionsStatusActionRequired,
    };

String _sourceLabel(AppLocalizations l10n, String source) => switch (source) {
      'homework' => l10n.missionsSourceHomework,
      'attendance' => l10n.missionsSourceAttendance,
      'recovery' => l10n.missionsSourceRecovery,
      'admissions' => l10n.missionsSourceAdmissions,
      'hr' => l10n.missionsSourceHr,
      'finance' => l10n.missionsSourceFinance,
      _ => source,
    };

String _roleLabel(AppLocalizations l10n, String role) => switch (role) {
      'student' => l10n.missionsRoleStudent,
      'teacher' => l10n.missionsRoleTeacher,
      'guardian' => l10n.missionsRoleGuardian,
      'finance' => l10n.missionsRoleFinance,
      _ => l10n.missionsRoleAdministrator,
    };
