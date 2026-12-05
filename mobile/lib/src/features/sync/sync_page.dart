import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/api_client.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/db.dart';

final syncOverviewProvider =
    FutureProvider<({SyncStateData state, List<OutboxOp> ops})>((ref) async {
  ref.watch(sessionControllerProvider);
  final db = ref.watch(dbProvider);
  return (state: await db.state(), ops: await db.recentOperations());
});

class SyncPage extends ConsumerStatefulWidget {
  const SyncPage({super.key});

  @override
  ConsumerState<SyncPage> createState() => _SyncPageState();
}

class _SyncPageState extends ConsumerState<SyncPage> {
  bool _busy = false;
  String? _message;
  bool _messageIsError = false;

  Future<void> _sync() async {
    final l10n = AppLocalizations.of(context);
    setState(() {
      _busy = true;
      _message = null;
    });
    final report = await ref.read(syncEngineProvider).syncNow();
    if (!mounted) return;
    setState(() {
      _busy = false;
      if (report.ok) {
        _messageIsError = false;
        _message =
            '${l10n.statusAccepted}: ${report.accepted} · ${l10n.statusRejected}: ${report.rejected} · ${l10n.statusConflicted}: ${report.conflicted} · ↓${report.pulled}';
      } else {
        _messageIsError = true;
        _message = describeErrorCode(l10n, report.error!);
      }
    });
    ref.invalidate(syncOverviewProvider);
  }

  String _statusLabel(AppLocalizations l10n, String status) => switch (status) {
        'queued' => l10n.statusQueued,
        'accepted' => l10n.statusAccepted,
        'rejected' => l10n.statusRejected,
        'conflicted' => l10n.statusConflicted,
        'pending_review' => l10n.statusPendingReview,
        _ => status,
      };

  Future<void> _resolve(OutboxOp op) async {
    final l10n = AppLocalizations.of(context);
    final choice = await showDialog<String>(
      context: context,
      builder: (context) => SimpleDialog(
        title: Text(l10n.resolve),
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            child: Text(l10n.resolveHint),
          ),
          SimpleDialogOption(
            onPressed: () => Navigator.pop(context, 'accept_local'),
            child: Text(l10n.acceptLocal),
          ),
          SimpleDialogOption(
            onPressed: () => Navigator.pop(context, 'accept_server'),
            child: Text(l10n.acceptServer),
          ),
          SimpleDialogOption(
            onPressed: () => Navigator.pop(context),
            child: Text(l10n.cancel),
          ),
        ],
      ),
    );
    if (choice == null || !mounted) return;
    try {
      await ref.read(syncEngineProvider).resolve(op.operationId, choice);
    } on ApiFailure catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(describeErrorCode(l10n, e.code))),
        );
      }
    }
    ref.invalidate(syncOverviewProvider);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final overview = ref.watch(syncOverviewProvider);
    final session = ref.watch(sessionControllerProvider);
    final me = ref.watch(meProvider).valueOrNull;
    final canResolve = me?.hasPermission('settings.manage') ?? false;
    final lease = session.lease;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.syncTitle)),
      body: overview.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => Center(child: Text(describeError(l10n, e))),
        data: (data) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(l10n.syncNow,
                              style: Theme.of(context).textTheme.titleMedium),
                        ),
                        FilledButton.tonal(
                          onPressed: _busy ? null : _sync,
                          child: _busy
                              ? const SizedBox(
                                  height: 18,
                                  width: 18,
                                  child:
                                      CircularProgressIndicator(strokeWidth: 2),
                                )
                              : Text(l10n.syncNow),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    _kv(l10n.lastPull, _time(data.state.lastPullAt)),
                    _kv(l10n.lastPush, _time(data.state.lastPushAt)),
                    _kv(l10n.serverSequence, '${data.state.sequence}'),
                    if (data.state.origin != null)
                      _kv(
                        l10n.origin,
                        data.state.origin == 'gateway'
                            ? l10n.originGateway
                            : l10n.originCloud,
                      ),
                    if (lease != null)
                      _kv(
                        l10n.leaseExpires,
                        lease.isExpired ? l10n.leaseExpired : lease.expiresAt,
                      ),
                    if (_message != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: Text(
                          _message!,
                          style: TextStyle(
                            color: _messageIsError
                                ? scheme.error
                                : scheme.onSurfaceVariant,
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: scheme.primary.withValues(alpha: 0.06),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Row(
                children: [
                  Icon(Icons.info_outline, size: 18, color: scheme.primary),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(l10n.queuedHint,
                        style: Theme.of(context).textTheme.bodySmall),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            Text(l10n.outbox,
                style: Theme.of(context)
                    .textTheme
                    .titleSmall
                    ?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 4),
            if (data.ops.isEmpty)
              Padding(
                padding: const EdgeInsets.all(16),
                child: Text(l10n.noOperations,
                    style: TextStyle(color: scheme.outline)),
              ),
            for (final op in data.ops)
              Card(
                child: ListTile(
                  title: Text(_actionLabel(op.action)),
                  subtitle: Text(
                    '${op.operationId.substring(0, 8)} · ${_time(op.createdAt)}'
                    '${op.status == 'rejected' && op.result != null ? '\n${_errorOf(op.result!)}' : ''}',
                  ),
                  isThreeLine: op.status == 'rejected',
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 10, vertical: 4),
                        decoration: BoxDecoration(
                          color: syncStatusColor(op.status, scheme)
                              .withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          _statusLabel(l10n, op.status),
                          style: TextStyle(
                            color: syncStatusColor(op.status, scheme),
                            fontWeight: FontWeight.w600,
                            fontSize: 12,
                          ),
                        ),
                      ),
                      if (canResolve &&
                          (op.status == 'conflicted' ||
                              op.status == 'pending_review'))
                        IconButton(
                          icon: const Icon(Icons.gavel_outlined),
                          tooltip: l10n.resolve,
                          onPressed: () => _resolve(op),
                        ),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _kv(String label, String value) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 2),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(
              width: 150,
              child: Text(label,
                  style: Theme.of(context).textTheme.bodySmall),
            ),
            Expanded(child: Text(value)),
          ],
        ),
      );

  String _time(String? iso) {
    if (iso == null || iso.isEmpty) return AppLocalizations.of(context).never;
    final at = DateTime.tryParse(iso)?.toLocal();
    if (at == null) return iso;
    String two(int v) => v.toString().padLeft(2, '0');
    return '${at.year}-${two(at.month)}-${two(at.day)} ${two(at.hour)}:${two(at.minute)}';
  }

  String _actionLabel(String action) => switch (action) {
        'attendance.record' => AppLocalizations.of(context).actionAttendance,
        'homework.create' => AppLocalizations.of(context).actionHomework,
        'announcement.create' || 'announcement.update' =>
          AppLocalizations.of(context).actionAnnouncement,
        'notification.read' => AppLocalizations.of(context).actionNotificationRead,
        _ => action,
      };

  String _errorOf(String resultJson) {
    try {
      final map = jsonDecode(resultJson);
      if (map is Map && map['error'] != null) return map['error'].toString();
    } on FormatException {
      // fall through
    }
    return '';
  }
}