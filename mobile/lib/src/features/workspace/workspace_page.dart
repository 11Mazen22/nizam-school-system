import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/models.dart';

final workspaceProvider = FutureProvider.family<
    ({WorkspaceData data, String? cachedAt}), String>((ref, kind) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).workspace(kind);
});

/// The role-aware home. Which workspaces exist is decided by the server-side
/// identity links (me.identities), never by a client-side role guess.
class WorkspacePage extends ConsumerStatefulWidget {
  const WorkspacePage({super.key});

  @override
  ConsumerState<WorkspacePage> createState() => _WorkspacePageState();
}

class _WorkspacePageState extends ConsumerState<WorkspacePage> {
  String? _kind;

  List<String> _availableKinds(MeData me) => [
        if (me.student != null) 'student',
        if (me.teacher != null) 'teacher',
        if (me.guardians.isNotEmpty) 'guardian',
        'staff',
      ];

  String _kindLabel(AppLocalizations l10n, String kind) => switch (kind) {
        'student' => l10n.kindStudent,
        'teacher' => l10n.kindTeacher,
        'guardian' => l10n.kindGuardian,
        _ => l10n.kindStaff,
      };

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final meAsync = ref.watch(meProvider);
    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.workspaceTitle),
        actions: [
          IconButton(
            icon: const Icon(Icons.settings_outlined),
            onPressed: () => context.push('/settings'),
          ),
        ],
      ),
      body: meAsync.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => _ErrorPane(error: e),
        data: (me) {
          final kinds = _availableKinds(me);
          final kind = _kind != null && kinds.contains(_kind) ? _kind! : kinds.first;
          final workspaceAsync = ref.watch(workspaceProvider(kind));
          return RefreshIndicator(
            onRefresh: () async {
              ref.invalidate(meProvider);
              ref.invalidate(workspaceProvider(kind));
              await ref.read(syncEngineProvider).syncNow();
            },
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
              children: [
                Text(
                  me.school == null
                      ? l10n.signedInAs(me.user.fullName)
                      : (Localizations.localeOf(context).languageCode == 'ar' &&
                              me.school!.nameAr.isNotEmpty
                          ? me.school!.nameAr
                          : me.school!.name),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 8),
                if (kinds.length > 1)
                  Wrap(
                    spacing: 8,
                    children: [
                      for (final k in kinds)
                        ChoiceChip(
                          label: Text(_kindLabel(l10n, k)),
                          selected: k == kind,
                          onSelected: (_) => setState(() => _kind = k),
                        ),
                    ],
                  ),
                const SizedBox(height: 8),
                workspaceAsync.when(
                  loading: () => const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: CircularProgressIndicator()),
                  ),
                  error: (e, _) => _ErrorPane(error: e),
                  data: (result) => _WorkspaceBody(
                    kind: kind,
                    result: result,
                    me: me,
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _ErrorPane extends ConsumerWidget {
  const _ErrorPane({required this.error});

  final Object error;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    return Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.cloud_off, size: 40, color: Theme.of(context).colorScheme.outline),
          const SizedBox(height: 12),
          Text(describeError(l10n, error), textAlign: TextAlign.center),
          const SizedBox(height: 12),
          OutlinedButton(
            onPressed: () {
              ref.invalidate(meProvider);
              ref.invalidate(workspaceProvider);
            },
            child: Text(l10n.retry),
          ),
        ],
      ),
    );
  }
}

class _WorkspaceBody extends StatelessWidget {
  const _WorkspaceBody({
    required this.kind,
    required this.result,
    required this.me,
  });

  final String kind;
  final ({WorkspaceData data, String? cachedAt}) result;
  final MeData me;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final data = result.data;
    final payload = data.payload;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (result.cachedAt != null)
          Container(
            margin: const EdgeInsets.only(bottom: 8),
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: NizamColors.warning.withValues(alpha: 0.1),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                const Icon(Icons.offline_bolt_outlined, size: 18),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    l10n.workspaceCached(_shortDate(result.cachedAt!)),
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ),
              ],
            ),
          ),
        if (data.year != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(data.year!.label,
                style: Theme.of(context).textTheme.bodySmall),
          ),
        switch (kind) {
          'student' => _StudentView(payload: payload),
          'teacher' => _TeacherView(payload: payload),
          'guardian' => _GuardianView(payload: payload),
          _ => _StaffView(payload: payload),
        },
        const SizedBox(height: 10),
        _OfficeActions(me: me),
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

class _Stat {
  const _Stat(this.label, this.value);
  final String label;
  final String value;
}

class _StatGrid extends StatelessWidget {
  const _StatGrid({required this.stats});

  final List<_Stat> stats;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return LayoutBuilder(builder: (context, constraints) {
      final columns = constraints.maxWidth > 560 ? 4 : 2;
      final width =
          (constraints.maxWidth - (columns - 1) * 10) / columns;
      return Wrap(
        spacing: 10,
        runSpacing: 10,
        children: [
          for (final stat in stats)
            SizedBox(
              width: width,
              child: Card(
                margin: EdgeInsets.zero,
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(stat.value,
                          style: Theme.of(context)
                              .textTheme
                              .headlineSmall
                              ?.copyWith(
                                color: scheme.primary,
                                fontWeight: FontWeight.w800,
                              )),
                      const SizedBox(height: 4),
                      Text(stat.label,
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
  const _Section({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title,
                style: Theme.of(context)
                    .textTheme
                    .titleSmall
                    ?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 10),
            child,
          ],
        ),
      ),
    );
  }
}

String _percent(dynamic v) {
  final d = asDoubleOrNull(v);
  return d == null ? '—' : '${d.toStringAsFixed(d.truncateToDouble() == d ? 0 : 1)}%';
}

class _StudentView extends StatelessWidget {
  const _StudentView({required this.payload});

  final Map<String, dynamic> payload;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final workspace = asMap(payload['workspace']);
    final summary = asMap(workspace['summary']);
    final events = asList(workspace['attendance_events']);
    final calendar = asList(workspace['calendar']);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StatGrid(stats: [
          _Stat(l10n.attendanceRate, _percent(summary['attendance_rate'])),
          _Stat(l10n.homeworkPending, '${asInt(summary['homework_pending'])}'),
          _Stat(l10n.activeProjects, '${asInt(summary['projects_active'])}'),
          _Stat(l10n.assessmentsAverage, _percent(summary['assessments_average'])),
          _Stat(l10n.examAverage, _percent(summary['exam_average'])),
        ]),
        const SizedBox(height: 10),
        if (calendar.isNotEmpty)
          _Section(
            title: l10n.upcoming,
            child: Column(
              children: [
                for (final event in calendar.take(6))
                  ListTile(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.event_outlined, size: 20),
                    title: Text(asString(asMap(event)['title'])),
                    subtitle: Text(asString(asMap(event)['date'])),
                  ),
              ],
            ),
          ),
        if (events.isNotEmpty)
          _Section(
            title: l10n.recentAttendance,
            child: Column(
              children: [
                for (final event in events)
                  ListTile(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    title: Text(asString(asMap(event)['record_date'])),
                    trailing: _AttendanceChip(status: asString(asMap(event)['status'])),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

class _AttendanceChip extends StatelessWidget {
  const _AttendanceChip({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final (label, color) = switch (status) {
      'present' => (l10n.present, NizamColors.success),
      'late' => (l10n.late, NizamColors.warning),
      'absent' => (l10n.absent, NizamColors.danger),
      'excused' => (l10n.excused, NizamColors.teal),
      _ => (status, Theme.of(context).colorScheme.outline),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(label,
          style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 12)),
    );
  }
}

class _TeacherView extends ConsumerWidget {
  const _TeacherView({required this.payload});

  final Map<String, dynamic> payload;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    final lease = ref.watch(sessionControllerProvider).lease;
    final canReview = lease?.permissions.contains('homework.manage') ?? false;
    final workspace = asMap(payload['workspace']);
    final summary = asMap(workspace['summary']);
    final timetable = asList(workspace['today_timetable']);
    final isAr = Localizations.localeOf(context).languageCode == 'ar';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StatGrid(stats: [
          _Stat(l10n.classesCount, '${asInt(summary['classes'])}'),
          _Stat(l10n.learners, '${asInt(summary['learners'])}'),
          _Stat(l10n.periodsPerWeek, '${asInt(summary['periods_per_week'])}'),
          _Stat(l10n.reviewsPending, '${asInt(summary['reviews_pending'])}'),
          _Stat(l10n.activeProjects, '${asInt(summary['projects'])}'),
          _Stat(l10n.supportPlans, '${asInt(summary['support_plans'])}'),
        ]),
        const SizedBox(height: 10),
        FilledButton.tonalIcon(
          onPressed: () => context.push('/attendance'),
          icon: const Icon(Icons.fact_check_outlined),
          label: Text(l10n.takeAttendance),
        ),
        if (canReview) ...[
          const SizedBox(height: 8),
          FilledButton.tonalIcon(
            onPressed: () => context.push('/review'),
            icon: const Icon(Icons.assignment_turned_in_outlined),
            label: Text(l10n.reviewOpenQueue),
          ),
        ],
        const SizedBox(height: 10),
        _Section(
          title: l10n.todayTimetable,
          child: timetable.isEmpty
              ? Text(l10n.noTimetableToday)
              : Column(
                  children: [
                    for (final period in timetable)
                      ListTile(
                        dense: true,
                        contentPadding: EdgeInsets.zero,
                        leading: CircleAvatar(
                          radius: 14,
                          child: Text('${asInt(asMap(period)['period_number'])}'),
                        ),
                        title: Text(asString(asMap(period)['class_name'])),
                        subtitle: Text(isAr
                            ? asString(asMap(period)['subject_name_ar'])
                            : asString(asMap(period)['subject_name_en'])),
                      ),
                  ],
                ),
        ),
      ],
    );
  }
}

class _GuardianView extends StatelessWidget {
  const _GuardianView({required this.payload});

  final Map<String, dynamic> payload;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final children = asList(payload['children']);
    final profiles = asMap(payload['profiles']);
    if (children.isEmpty) {
      return _Section(title: l10n.children, child: Text(l10n.noChildren));
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final child in children)
          _Section(
            title: asString(asMap(child)['full_name']),
            child: Builder(builder: (context) {
              final profile = asMap(profiles['${asInt(asMap(child)['id'])}']);
              final summary = asMap(profile['summary']);
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _StatGrid(stats: [
                    _Stat(l10n.attendanceRate, _percent(summary['attendance_rate'])),
                    _Stat(l10n.homeworkPending, '${asInt(summary['homework_pending'])}'),
                    _Stat(l10n.examAverage, _percent(summary['exam_average'])),
                    _Stat(l10n.balance, asDoubleOrNull(profile['balance'])?.toStringAsFixed(2) ?? '—'),
                  ]),
                ],
              );
            }),
          ),
      ],
    );
  }
}

class _StaffView extends StatelessWidget {  const _StaffView({required this.payload});

  final Map<String, dynamic> payload;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final stats = asMap(payload['stats']);
    if (!asBool(stats['hasActiveYear'])) {
      return _Section(title: l10n.kindStaff, child: Text(l10n.noActiveYear));
    }
    return _StatGrid(stats: [
      _Stat(l10n.students, '${asInt(stats['students'])}'),
      _Stat(l10n.teachers, '${asInt(stats['teachers'])}'),
      _Stat(l10n.classesCount, '${asInt(stats['classes'])}'),
      _Stat(l10n.subjects, '${asInt(stats['subjects'])}'),
    ]);
  }
}

/// Shortcuts into the office surfaces, each shown only when the signed-in
/// lease actually grants the destination's permission. Learners and guardians
/// always reach their own balance: the server decides family scope.
class _OfficeActions extends ConsumerWidget {
  const _OfficeActions({required this.me});

  final MeData me;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    final permissions =
        ref.watch(sessionControllerProvider).lease?.permissions ??
            const <String>{};
    final actions = <({IconData icon, String label, String route})>[
      if (permissions.contains('admissions.view'))
        (
          icon: Icons.how_to_reg_outlined,
          label: l10n.officeAdmissions,
          route: '/office/admissions'
        ),
      if (permissions.contains('users.manage'))
        (
          icon: Icons.key_outlined,
          label: l10n.officeRecovery,
          route: '/office/recovery'
        ),
      if (permissions.contains('finance.view'))
        (
          icon: Icons.account_balance_wallet_outlined,
          label: l10n.officeFinance,
          route: '/finance'
        ),
      if (me.student != null || me.guardians.isNotEmpty)
        (
          icon: Icons.receipt_long_outlined,
          label: l10n.officeMyBalance,
          route: '/finance'
        ),
    ];
    if (actions.isEmpty) return const SizedBox.shrink();
    final scheme = Theme.of(context).colorScheme;
    return _Section(
      title: l10n.officeSectionTitle,
      child: Wrap(
        spacing: 8,
        runSpacing: 8,
        children: [
          for (final action in actions)
            ActionChip(
              avatar: Icon(action.icon, size: 18, color: scheme.primary),
              label: Text(action.label),
              onPressed: () => context.push(action.route),
            ),
        ],
      ),
    );
  }
}