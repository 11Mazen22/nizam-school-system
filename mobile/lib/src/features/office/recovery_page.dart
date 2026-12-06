import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/api_client.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/office_models.dart';
import 'office_ui.dart';

/// Online-only by design: the queue carries another member's identity
/// evidence. A stale offline copy could lead an officer to verify or approve
/// the wrong request, so there is deliberately no cached fallback here.
final recoveryQueueProvider = FutureProvider<RecoveryQueue>((ref) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).recoveryQueue();
});

class RecoveryQueuePage extends ConsumerStatefulWidget {
  const RecoveryQueuePage({super.key});

  @override
  ConsumerState<RecoveryQueuePage> createState() => _RecoveryQueuePageState();
}

class _RecoveryQueuePageState extends ConsumerState<RecoveryQueuePage> {
  bool _busy = false;

  Future<void> _verify(RecoveryRequestRow row) async {
    final l10n = AppLocalizations.of(context);
    final username = TextEditingController();
    final note = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.recoveryVerifyTitle),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(row.claimedIdentifier,
                style: Theme.of(context)
                    .textTheme
                    .titleSmall
                    ?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 12),
            TextField(
              controller: username,
              decoration:
                  InputDecoration(labelText: l10n.recoveryUsername),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: note,
              maxLength: 200,
              decoration: InputDecoration(labelText: l10n.recoveryNote),
            ),
          ],
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: Text(l10n.cancel)),
          FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: Text(l10n.recoveryVerify)),
        ],
      ),
    );
    final name = username.text;
    final noteText = note.text;
    username.dispose();
    note.dispose();
    if (confirmed != true) return;
    await _send(
      () => ref
          .read(mobileRepositoryProvider)
          .verifyRecovery(row.id, username: name, note: noteText),
      success: l10n.recoveryVerifiedSaved,
    );
  }

  Future<void> _approve(RecoveryRequestRow row) async {
    final l10n = AppLocalizations.of(context);
    final name = row.fullName ?? row.username ?? row.claimedIdentifier;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.recoveryApproveTitle),
        content: Text(l10n.recoveryApproveBody(name)),
        actions: [
          TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: Text(l10n.cancel)),
          FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: Text(l10n.recoveryApprove)),
        ],
      ),
    );
    if (confirmed != true) return;

    setState(() => _busy = true);
    try {
      final approval =
          await ref.read(mobileRepositoryProvider).approveRecovery(row.id);
      ref.invalidate(recoveryQueueProvider);
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        barrierDismissible: false,
        builder: (context) => _CodeDialog(approval: approval),
      );
    } on ApiFailure catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(e.isNetwork
            ? l10n.recoveryActionOffline
            : describeError(l10n, e)),
      ));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reject(RecoveryRequestRow row) async {
    final l10n = AppLocalizations.of(context);
    final reason = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.recoveryRejectTitle),
        content: TextField(
          controller: reason,
          maxLength: 200,
          decoration: InputDecoration(labelText: l10n.recoveryReason),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: Text(l10n.cancel)),
          FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: Text(l10n.recoveryReject)),
        ],
      ),
    );
    final text = reason.text.trim();
    reason.dispose();
    if (confirmed != true) return;
    if (!mounted) return;
    if (text.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(l10n.recoveryReasonRequired)));
      return;
    }
    await _send(
      () => ref.read(mobileRepositoryProvider).rejectRecovery(row.id, text),
      success: l10n.recoveryRejectedSaved,
    );
  }

  Future<void> _send(Future<void> Function() action,
      {required String success}) async {
    final l10n = AppLocalizations.of(context);
    setState(() => _busy = true);
    try {
      await action();
      ref.invalidate(recoveryQueueProvider);
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(success)));
    } on ApiFailure catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(e.isNetwork
            ? l10n.recoveryActionOffline
            : describeError(l10n, e)),
      ));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final lease = ref.watch(sessionControllerProvider).lease;
    final allowed = lease?.permissions.contains('users.manage') ?? false;
    final async = ref.watch(recoveryQueueProvider);

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.officeRecovery),
        actions: [
          IconButton(
            tooltip: l10n.refresh,
            icon: const Icon(Icons.refresh),
            onPressed: () => ref.invalidate(recoveryQueueProvider),
          ),
        ],
      ),
      body: !allowed
          ? NeedsPermission(message: l10n.recoveryNeedsPermission)
          : async.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => ListView(
                padding: const EdgeInsets.all(24),
                children: [
                  const SizedBox(height: 48),
                  Icon(Icons.cloud_off_outlined,
                      size: 44, color: scheme.outline),
                  const SizedBox(height: 12),
                  Text(describeError(l10n, error), textAlign: TextAlign.center),
                  const SizedBox(height: 12),
                  OutlinedButton(
                    onPressed: () => ref.invalidate(recoveryQueueProvider),
                    child: Text(l10n.retry),
                  ),
                ],
              ),
              data: (queue) => RefreshIndicator(
                onRefresh: () async {
                  ref.invalidate(recoveryQueueProvider);
                  await ref.read(syncEngineProvider).syncNow();
                  ref.invalidate(recoveryQueueProvider);
                },
                child: _QueueList(
                  queue: queue,
                  busy: _busy,
                  onVerify: _verify,
                  onApprove: _approve,
                  onReject: _reject,
                ),
              ),
            ),
    );
  }
}

class _QueueList extends StatelessWidget {
  const _QueueList({
    required this.queue,
    required this.busy,
    required this.onVerify,
    required this.onApprove,
    required this.onReject,
  });

  final RecoveryQueue queue;
  final bool busy;
  final ValueChanged<RecoveryRequestRow> onVerify;
  final ValueChanged<RecoveryRequestRow> onApprove;
  final ValueChanged<RecoveryRequestRow> onReject;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      children: [
        Row(
          children: [
            _CountChip(
                label: l10n.recoveryStatusPending,
                value: queue.pending,
                color: NizamColors.primary),
            const SizedBox(width: 8),
            _CountChip(
                label: l10n.recoveryStatusVerified,
                value: queue.verified,
                color: NizamColors.teal),
            const SizedBox(width: 8),
            _CountChip(
                label: l10n.recoveryStatusApproved,
                value: queue.issued,
                color: NizamColors.success),
          ],
        ),
        const SizedBox(height: 12),
        if (queue.requests.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 48),
            child: Column(
              children: [
                Icon(Icons.verified_user_outlined,
                    size: 44, color: scheme.outline),
                const SizedBox(height: 12),
                Text(l10n.recoveryEmpty, textAlign: TextAlign.center),
              ],
            ),
          )
        else
          for (final row in queue.requests)
            _RequestCard(
              row: row,
              busy: busy,
              onVerify: () => onVerify(row),
              onApprove: () => onApprove(row),
              onReject: () => onReject(row),
            ),
      ],
    );
  }
}

class _CountChip extends StatelessWidget {
  const _CountChip({
    required this.label,
    required this.value,
    required this.color,
  });

  final String label;
  final int value;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.1),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('$value',
                style: TextStyle(
                    color: color,
                    fontSize: 18,
                    fontWeight: FontWeight.w800)),
            Text(label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(color: color, fontSize: 11.5)),
          ],
        ),
      ),
    );
  }
}

class _RequestCard extends StatelessWidget {
  const _RequestCard({
    required this.row,
    required this.busy,
    required this.onVerify,
    required this.onApprove,
    required this.onReject,
  });

  final RecoveryRequestRow row;
  final bool busy;
  final VoidCallback onVerify;
  final VoidCallback onApprove;
  final VoidCallback onReject;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final color = recoveryStatusColor(row.effectiveStatus);
    final canReject = row.status == 'pending' || row.status == 'verified';

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    row.requesterName ?? row.claimedIdentifier,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context)
                        .textTheme
                        .titleMedium
                        ?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
                StatusChip(
                    label: recoveryStatusLabel(l10n, row.effectiveStatus),
                    color: color),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              [
                row.reference,
                l10n.recoveryClaimed,
                row.claimedIdentifier,
                l10n.recoveryRequestedAt(shortStamp(row.requestedAt)),
              ].join(' · '),
              style: Theme.of(context)
                  .textTheme
                  .bodySmall
                  ?.copyWith(color: scheme.onSurfaceVariant),
            ),
            if (row.reason != null && row.reason!.isNotEmpty) ...[
              const SizedBox(height: 6),
              Text(row.reason!,
                  style: Theme.of(context).textTheme.bodyMedium),
            ],
            if (row.username != null) ...[
              const SizedBox(height: 6),
              Row(
                children: [
                  Icon(Icons.badge_outlined, size: 16, color: scheme.outline),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                        '${row.username}${row.fullName == null ? '' : ' · ${row.fullName}'}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis),
                  ),
                ],
              ),
            ],
            if (row.tokenPrefix != null) ...[
              const SizedBox(height: 6),
              Text(
                '${row.tokenPrefix}…'
                '${row.tokenExpiresAt == null ? '' : ' · ${l10n.recoveryCodeExpires(shortStamp(row.tokenExpiresAt!))}'}',
                style: Theme.of(context)
                    .textTheme
                    .bodySmall
                    ?.copyWith(color: scheme.onSurfaceVariant),
              ),
            ],
            if (row.status == 'verified' && row.verifiedByMe) ...[
              const SizedBox(height: 8),
              Text(l10n.recoveryVerifiedByYou,
                  style: Theme.of(context)
                      .textTheme
                      .bodySmall
                      ?.copyWith(color: NizamColors.warning)),
            ],
            if (canReject || row.approvableByMe) ...[
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  if (row.status == 'pending')
                    FilledButton(
                      onPressed: busy ? null : onVerify,
                      child: Text(l10n.recoveryVerify),
                    ),
                  if (row.approvableByMe)
                    FilledButton(
                      onPressed: busy ? null : onApprove,
                      style: FilledButton.styleFrom(
                          backgroundColor: NizamColors.success),
                      child: Text(l10n.recoveryApprove),
                    ),
                  if (canReject)
                    OutlinedButton(
                      onPressed: busy ? null : onReject,
                      child: Text(l10n.recoveryReject),
                    ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _CodeDialog extends StatelessWidget {
  const _CodeDialog({required this.approval});

  final RecoveryApproval approval;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    return AlertDialog(
      title: Text(l10n.recoveryCodeTitle),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(approval.fullName,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          Text(approval.username,
              style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 16),
            decoration: BoxDecoration(
              color: NizamColors.ink,
              borderRadius: BorderRadius.circular(14),
            ),
            child: SelectableText(
              approval.code,
              textAlign: TextAlign.center,
              style: const TextStyle(
                  color: Colors.white,
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                  letterSpacing: 1.2),
            ),
          ),
          const SizedBox(height: 10),
          Text(l10n.recoveryCodeExpires(shortStamp(approval.expiresAt)),
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 8),
          Text(l10n.recoveryCodeWarning,
              textAlign: TextAlign.center,
              style: Theme.of(context)
                  .textTheme
                  .bodySmall
                  ?.copyWith(color: NizamColors.danger)),
        ],
      ),
      actions: [
        TextButton.icon(
          icon: const Icon(Icons.copy_all_outlined),
          label: Text(l10n.recoveryCopy),
          onPressed: () async {
            await Clipboard.setData(ClipboardData(text: approval.code));
            if (!context.mounted) return;
            ScaffoldMessenger.of(context)
                .showSnackBar(SnackBar(content: Text(l10n.recoveryCopied)));
          },
        ),
        FilledButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text(l10n.recoveryDone),
        ),
      ],
    );
  }
}
