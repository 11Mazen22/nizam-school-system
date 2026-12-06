import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/models.dart';
import '../sync/sync_page.dart';

/// Offline attendance for teachers. The roster comes from the replicated
/// (minimized) class/enrollment rows; queued records are honest local work,
/// official only once the server accepts them.
class AttendancePage extends ConsumerStatefulWidget {
  const AttendancePage({super.key});

  @override
  ConsumerState<AttendancePage> createState() => _AttendancePageState();
}

class _AttendancePageState extends ConsumerState<AttendancePage> {
  int? _classId;
  DateTime _date = DateTime.now();
  final Map<int, String> _statuses = {};
  bool _busy = false;
  List<Map<String, dynamic>> _classes = [];
  List<Map<String, dynamic>> _students = [];
  Map<int, Map<String, dynamic>> _studentById = {};
  Set<int> _alreadyRecorded = {};
  int? _yearId;
  bool _loaded = false;

  @override
  void initState() {
    super.initState();
    Future.microtask(_load);
  }

  Future<void> _load() async {
    final db = ref.read(dbProvider);
    final cached = await db.readJson('workspace:teacher');
    int? yearId;
    List<int> teacherClassIds = [];
    if (cached != null) {
      final data = WorkspaceData.fromJson(cached.payload);
      yearId = data.year?.id;
      final workspace = asMap(data.payload['workspace']);
      teacherClassIds =
          asList(workspace['class_ids']).map((v) => asInt(v)).toList();
    }
    final classes = (await db.entitiesOfType('classes'))
        .where((c) =>
            (yearId == null || asInt(c['academic_year_id']) == yearId) &&
            asBool(c['is_active']) &&
            (teacherClassIds.isEmpty ||
                teacherClassIds.contains(asInt(c['id']))))
        .toList();
    final enrollments = await db.entitiesOfType('student_enrollments');
    final students = await db.entitiesOfType('students');
    final attendance = await db.entitiesOfType('attendance_records');
    if (!mounted) return;
    _enrollments = enrollments;
    setState(() {
      _classes = classes;
      _yearId = yearId;
      _studentById = {
        for (final s in students) asInt(s['id']): s,
      };
      _alreadyRecorded = attendance
          .where((a) => asString(a['record_date']) == _dateKey(_date))
          .map((a) => asInt(a['student_id']))
          .toSet();
      _loaded = true;
      if (_classId == null && classes.isNotEmpty) {
        _classId = asInt(classes.first['id']);
        _rebuildRoster(enrollments);
      }
    });
  }

  List<Map<String, dynamic>> _enrollments = [];

  void _rebuildRoster(List<Map<String, dynamic>> enrollments) {
    final ids = enrollments
        .where((e) =>
            asInt(e['class_id']) == _classId &&
            (_yearId == null || asInt(e['academic_year_id']) == _yearId))
        .map((e) => asInt(e['student_id']))
        .toSet();
    _students = [
      for (final id in ids)
        if (_studentById[id] != null) _studentById[id]!,
    ]..sort((a, b) =>
        asString(a['full_name']).compareTo(asString(b['full_name'])));
    _statuses.clear();
    for (final s in _students) {
      _statuses[asInt(s['id'])] = 'present';
    }
  }

  static String _dateKey(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime.now().subtract(const Duration(days: 60)),
      lastDate: DateTime.now(),
    );
    if (picked == null || !mounted) return;
    final db = ref.read(dbProvider);
    final attendance = await db.entitiesOfType('attendance_records');
    setState(() {
      _date = picked;
      _alreadyRecorded = attendance
          .where((a) => asString(a['record_date']) == _dateKey(picked))
          .map((a) => asInt(a['student_id']))
          .toSet();
    });
  }

  Future<void> _queue() async {
    final l10n = AppLocalizations.of(context);
    final engine = ref.read(syncEngineProvider);
    setState(() => _busy = true);
    for (final student in _students) {
      final id = asInt(student['id']);
      await engine.queue('attendance.record', {
        'academic_year_id': _yearId,
        'class_id': _classId,
        'student_id': id,
        'record_date': _dateKey(_date),
        'status': _statuses[id] ?? 'present',
      });
    }
    ref.invalidate(syncOverviewProvider);
    if (!mounted) return;
    setState(() => _busy = false);
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(l10n.attendanceQueued)));
    // Opportunistic push when online; failures keep the outbox queued.
    engine.syncNow();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final lease = ref.watch(sessionControllerProvider).lease;
    final allowed = lease?.operations.contains('attendance.record') ?? false;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.attendanceTitle)),
      body: !_loaded
          ? const Center(child: CircularProgressIndicator())
          : !allowed
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text(l10n.attendanceNeedsPermission,
                        textAlign: TextAlign.center),
                  ),
                )
              : _classes.isEmpty
                  ? Center(
                      child: Padding(
                        padding: const EdgeInsets.all(24),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.cloud_download_outlined,
                                size: 40, color: scheme.outline),
                            const SizedBox(height: 12),
                            Text(l10n.workspaceUnavailable,
                                textAlign: TextAlign.center),
                            const SizedBox(height: 12),
                            FilledButton.tonal(
                              onPressed: () async {
                                await ref.read(syncEngineProvider).syncNow();
                                await _load();
                              },
                              child: Text(l10n.syncNow),
                            ),
                          ],
                        ),
                      ),
                    )
                  : Column(
                      children: [
                        Padding(
                          padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
                          child: Row(
                            children: [
                              Expanded(
                                child: DropdownButtonFormField<int>(
                                  initialValue: _classId,
                                  decoration:
                                      InputDecoration(labelText: l10n.selectClass),
                                  items: [
                                    for (final c in _classes)
                                      DropdownMenuItem(
                                        value: asInt(c['id']),
                                        child: Text(asString(c['name'])),
                                      ),
                                  ],
                                  onChanged: (value) {
                                    setState(() {
                                      _classId = value;
                                      _rebuildRoster(_enrollments);
                                    });
                                  },
                                ),
                              ),
                              const SizedBox(width: 12),
                              OutlinedButton.icon(
                                onPressed: _pickDate,
                                icon: const Icon(Icons.calendar_today, size: 18),
                                label: Text(_dateKey(_date)),
                              ),
                            ],
                          ),
                        ),
                        Expanded(
                          child: ListView.builder(
                            padding: const EdgeInsets.all(16),
                            itemCount: _students.length,
                            itemBuilder: (context, index) {
                              final student = _students[index];
                              final id = asInt(student['id']);
                              final recorded = _alreadyRecorded.contains(id);
                              return Card(
                                child: Padding(
                                  padding: const EdgeInsets.all(12),
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Expanded(
                                            child: Text(
                                              asString(student['full_name']),
                                              style: const TextStyle(
                                                  fontWeight: FontWeight.w600),
                                            ),
                                          ),
                                          if (recorded)
                                            Icon(Icons.check_circle,
                                                size: 16,
                                                color: NizamColors.success),
                                        ],
                                      ),
                                      const SizedBox(height: 8),
                                      SegmentedButton<String>(
                                        segments: [
                                          ButtonSegment(
                                              value: 'present',
                                              label: Text(l10n.present)),
                                          ButtonSegment(
                                              value: 'late',
                                              label: Text(l10n.late)),
                                          ButtonSegment(
                                              value: 'absent',
                                              label: Text(l10n.absent)),
                                          ButtonSegment(
                                              value: 'excused',
                                              label: Text(l10n.excused)),
                                        ],
                                        selected: {
                                          _statuses[id] ?? 'present'
                                        },
                                        onSelectionChanged: (selection) {
                                          setState(() => _statuses[id] =
                                              selection.first);
                                        },
                                        style: const ButtonStyle(
                                          visualDensity: VisualDensity.compact,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              );
                            },
                          ),
                        ),
                        SafeArea(
                          child: Padding(
                            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                            child: FilledButton.icon(
                              onPressed: _busy || _students.isEmpty
                                  ? null
                                  : _queue,
                              icon: const Icon(Icons.outbox_outlined),
                              label: Text(l10n.queueAttendance),
                            ),
                          ),
                        ),
                      ],
                    ),
      floatingActionButton: null,
      persistentFooterButtons: [
        TextButton(
          onPressed: () => context.pop(),
          child: Text(l10n.close),
        ),
      ],
    );
  }
}