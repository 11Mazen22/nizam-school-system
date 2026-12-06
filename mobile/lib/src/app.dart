import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../l10n/generated/app_localizations.dart';
import 'core/providers.dart';
import 'core/router.dart';
import 'core/theme.dart';

class NizamApp extends ConsumerWidget {
  const NizamApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return MaterialApp.router(
      title: 'Nizam',
      debugShowCheckedModeBanner: false,
      theme: NizamTheme.light(),
      darkTheme: NizamTheme.dark(),
      locale: ref.watch(localeControllerProvider),
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      supportedLocales: AppLocalizations.supportedLocales,
      routerConfig: ref.watch(routerProvider),
    );
  }
}