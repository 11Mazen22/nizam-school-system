import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/api_client.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/models.dart';
import 'recovery_codes_view.dart';

final securityProvider = FutureProvider<SecurityInfo>((ref) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).security();
});

final devicesProvider = FutureProvider<List<DeviceInfo>>((ref) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).devices();
});

class SecurityPage extends ConsumerWidget {
  const SecurityPage({super.key});

  Future<void> _generateCodes(BuildContext context, WidgetRef ref) async {
    final l10n = AppLocalizations.of(context);
    final password = await _askPassword(context, l10n.generateCodesHint);
    if (password == null || !context.mounted) return;
    try {
      final codes = await ref
          .read(mobileRepositoryProvider)
          .generateRecoveryCodes(password);
      if (context.mounted) {
        await showRecoveryCodes(context, codes);
        ref.invalidate(securityProvider);
      }
    } on ApiFailure catch (e) {
      if (context.mounted) {
        _toast(context, describeErrorCode(l10n, e.code));
      }
    }
  }

  Future<void> _changePassword(BuildContext context, WidgetRef ref) async {
    final l10n = AppLocalizations.of(context);
    final result = await showDialog<({String current, String next, String confirm})>(
      context: context,
      builder: (context) => const _ChangePasswordDialog(),
    );
    if (result == null || !context.mounted) return;
    try {
      final rotated = await ref.read(mobileRepositoryProvider).changePassword(
            current: result.current,
            password: result.next,
            confirm: result.confirm,
          );
      await ref.read(sessionStoreProvider).saveTokenRotation(rotated);
      ref.read(sessionControllerProvider.notifier).rotated();
      if (context.mounted) {
        _toast(context, l10n.passwordChanged);
        ref.invalidate(securityProvider);
        ref.invalidate(devicesProvider);
      }
    } on ApiFailure catch (e) {
      if (context.mounted) {
        _toast(context, describeErrorCode(l10n, e.code));
      }
    }
  }

  Future<void> _revoke(BuildContext context, WidgetRef ref, DeviceInfo device) async {
    final l10n = AppLocalizations.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.revokeDevice),
        content: Text(l10n.revokeConfirm),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: Text(l10n.cancel),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: Text(l10n.confirm),
          ),
        ],
      ),
    );
    if (confirmed != true || !context.mounted) return;
    try {
      await ref.read(mobileRepositoryProvider).revokeDevice(device.id);
      if (context.mounted) {
        _toast(context, l10n.deviceRevoked);
        ref.invalidate(devicesProvider);
      }
    } on ApiFailure catch (e) {
      if (context.mounted) {
        _toast(context, describeErrorCode(l10n, e.code));
      }
    }
  }

  static void _toast(BuildContext context, String message) {
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
  }

  static Future<String?> _askPassword(BuildContext context, String hint) {
    final controller = TextEditingController();
    final l10n = AppLocalizations.of(context);
    return showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.currentPassword),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(hint),
            const SizedBox(height: 12),
            TextField(
              controller: controller,
              obscureText: true,
              autofocus: true,
              decoration: InputDecoration(labelText: l10n.currentPassword),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: Text(l10n.cancel),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text),
            child: Text(l10n.confirm),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final security = ref.watch(securityProvider);
    final devices = ref.watch(devicesProvider);
    return Scaffold(
      appBar: AppBar(title: Text(l10n.securityTitle)),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          security.when(
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (e, _) => _ErrorText(error: e),
            data: (info) => Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l10n.recoveryCodes,
                        style: Theme.of(context).textTheme.titleMedium),
                    const SizedBox(height: 4),
                    Text(l10n.activeCodes(info.activeCodes, info.setSize)),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Icon(
                          info.mfaEnabled
                              ? Icons.verified_user
                              : Icons.gpp_maybe_outlined,
                          size: 18,
                          color: info.mfaEnabled
                              ? NizamColors.success
                              : scheme.outline,
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            info.mfaEnabled ? l10n.mfaEnabled : l10n.mfaDisabled,
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        FilledButton.tonal(
                          onPressed: info.codesAvailable
                              ? () => _generateCodes(context, ref)
                              : null,
                          child: Text(l10n.generateCodes),
                        ),
                        OutlinedButton(
                          onPressed: () => _changePassword(context, ref),
                          child: Text(l10n.changePassword),
                        ),
                      ],
                    ),
                    if (!info.codesAvailable)
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: Text(l10n.codesUnavailable,
                            style: TextStyle(color: scheme.error)),
                      ),
                  ],
                ),
              ),
            ),
          ),
          const SizedBox(height: 12),
          Text(l10n.devices,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
          devices.when(
            loading: () => const Padding(
              padding: EdgeInsets.all(16),
              child: Center(child: CircularProgressIndicator()),
            ),
            error: (e, _) => _ErrorText(error: e),
            data: (list) => Column(
              children: [
                for (final device in list)
                  Card(
                    child: ListTile(
                      leading: Icon(switch (device.platform) {
                        'android' => Icons.phone_android,
                        'gateway' => Icons.router_outlined,
                        _ => Icons.language,
                      }),
                      title: Text(device.name),
                      subtitle: Text(
                        '${device.platform}'
                        '${device.revokedAt != null ? ' · ${l10n.deviceRevoked}' : ''}'
                        '${device.lastSeenAt != null ? '\n${device.lastSeenAt}' : ''}',
                      ),
                      trailing: device.current
                          ? Chip(label: Text(l10n.currentDevice))
                          : device.revokedAt != null
                              ? null
                              : IconButton(
                                  icon: Icon(Icons.block, color: scheme.error),
                                  tooltip: l10n.revokeDevice,
                                  onPressed: () =>
                                      _revoke(context, ref, device),
                                ),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          Text(l10n.securityEvents,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
          security.maybeWhen(
            data: (info) => info.events.isEmpty
                ? Padding(
                    padding: const EdgeInsets.all(12),
                    child: Text(l10n.noEvents,
                        style: TextStyle(color: scheme.outline)),
                  )
                : Column(
                    children: [
                      for (final event in info.events.take(12))
                        ListTile(
                          dense: true,
                          contentPadding: EdgeInsets.zero,
                          leading: const Icon(Icons.history, size: 20),
                          title: Text(event.description),
                          subtitle: Text(event.createdAt),
                        ),
                    ],
                  ),
            orElse: () => const SizedBox.shrink(),
          ),
        ],
      ),
    );
  }
}

class _ErrorText extends StatelessWidget {
  const _ErrorText({required this.error});

  final Object error;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(12),
      child: Text(
        describeError(AppLocalizations.of(context), error),
        style: TextStyle(color: Theme.of(context).colorScheme.error),
      ),
    );
  }
}

class _ChangePasswordDialog extends StatefulWidget {
  const _ChangePasswordDialog();

  @override
  State<_ChangePasswordDialog> createState() => _ChangePasswordDialogState();
}

class _ChangePasswordDialogState extends State<_ChangePasswordDialog> {
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _confirm = TextEditingController();

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    return AlertDialog(
      title: Text(l10n.changePassword),
      content: SizedBox(
        width: 360,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: _current,
              obscureText: true,
              decoration: InputDecoration(labelText: l10n.currentPassword),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _next,
              obscureText: true,
              decoration: InputDecoration(
                labelText: l10n.newPassword,
                helperText: l10n.passwordHint,
                helperMaxLines: 2,
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _confirm,
              obscureText: true,
              decoration: InputDecoration(labelText: l10n.confirmPassword),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text(l10n.cancel),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(
            context,
            (
              current: _current.text,
              next: _next.text,
              confirm: _confirm.text,
            ),
          ),
          child: Text(l10n.save),
        ),
      ],
    );
  }
}