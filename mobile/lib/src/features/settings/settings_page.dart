import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/providers.dart';

const String kAppVersion = '1.0.0';

class SettingsPage extends ConsumerStatefulWidget {
  const SettingsPage({super.key});

  @override
  ConsumerState<SettingsPage> createState() => _SettingsPageState();
}

class _SettingsPageState extends ConsumerState<SettingsPage> {
  late final TextEditingController _server;
  String? _error;

  @override
  void initState() {
    super.initState();
    _server =
        TextEditingController(text: ref.read(sessionStoreProvider).baseUrl);
  }

  @override
  void dispose() {
    _server.dispose();
    super.dispose();
  }

  Future<void> _saveServer() async {
    final l10n = AppLocalizations.of(context);
    final value = _server.text.trim().replaceAll(RegExp(r'/+$'), '');
    final uri = Uri.tryParse(value);
    if (uri == null ||
        !uri.hasScheme ||
        (uri.scheme != 'http' && uri.scheme != 'https') ||
        uri.host.isEmpty) {
      setState(() => _error = l10n.invalidUrl);
      return;
    }
    await ref.read(sessionStoreProvider).setBaseUrl(value);
    if (!mounted) return;
    setState(() => _error = null);
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(l10n.saved)));
  }

  Future<void> _signOut() async {
    final l10n = AppLocalizations.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.signOut),
        content: Text(l10n.signOutConfirm),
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
    if (confirmed != true || !mounted) return;
    await ref.read(sessionControllerProvider.notifier).signOut();
    if (mounted) context.go('/signin');
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final locale = ref.watch(localeControllerProvider);
    final session = ref.watch(sessionControllerProvider);
    return Scaffold(
      appBar: AppBar(title: Text(l10n.settings)),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text(l10n.connectionSection,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          TextField(
            controller: _server,
            autocorrect: false,
            enableSuggestions: false,
            keyboardType: TextInputType.url,
            decoration: InputDecoration(
              labelText: l10n.serverUrl,
              helperText: l10n.serverUrlHint,
              errorText: _error,
            ),
          ),
          const SizedBox(height: 8),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: FilledButton.tonal(
              onPressed: _saveServer,
              child: Text(l10n.save),
            ),
          ),
          const SizedBox(height: 24),
          Text(l10n.language,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
          RadioGroup<String?>(
            groupValue: locale?.languageCode,
            onChanged: (value) =>
                ref.read(localeControllerProvider.notifier).set(value),
            child: Column(
              children: [
                RadioListTile<String?>(
                  value: null,
                  title: Text(l10n.languageAuto),
                ),
                RadioListTile<String?>(
                  value: 'en',
                  title: Text(l10n.english),
                ),
                RadioListTile<String?>(
                  value: 'ar',
                  title: Text(l10n.arabic),
                ),
              ],
            ),
          ),
          const SizedBox(height: 24),
          if (session.signedIn) ...[
            Text(l10n.signedInAs(session.user!.fullName)),
            const SizedBox(height: 8),
            OutlinedButton.icon(
              onPressed: _signOut,
              icon: const Icon(Icons.logout),
              label: Text(l10n.signOut),
            ),
            const SizedBox(height: 24),
          ],
          Text(l10n.aboutSection,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          Text(l10n.version(kAppVersion)),
        ],
      ),
    );
  }
}