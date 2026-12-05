import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/l10n/generated/app_localizations.dart';
import 'package:nizam_mobile/l10n/generated/app_localizations_en.dart';
import 'package:nizam_mobile/src/core/api_client.dart';
import 'package:nizam_mobile/src/core/providers.dart';
import 'package:nizam_mobile/src/core/session.dart';
import 'package:nizam_mobile/src/core/theme.dart';
import 'package:nizam_mobile/src/data/db.dart';
import 'package:nizam_mobile/src/features/auth/sign_in_page.dart';

import 'helpers.dart';

void main() {
  late NizamDb db;
  late SessionStore session;
  late FakeApi api;
  final l10n = AppLocalizationsEn();

  setUp(() async {
    db = openTestDb();
    session = SessionStore(InMemoryKeyValueStore());
    await session.load();
    api = FakeApi();
  });

  tearDown(() async {
    await db.close();
  });

  Widget app() => ProviderScope(
        overrides: [
          sessionStoreProvider.overrideWithValue(session),
          dbProvider.overrideWithValue(db),
          apiProvider.overrideWithValue(api),
        ],
        child: MaterialApp(
          theme: NizamTheme.light(),
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: const SignInPage(),
        ),
      );

  Map<String, dynamic> loginOk() => {
        'ok': true,
        'user': {'id': 2, 'username': 'admin', 'role_code': 'school_admin'},
        'device': {'id': 9, 'name': 'Android app', 'platform': 'android'},
        'token': 'device-token',
        'lease': {
          'expires_at': '2026-12-12 10:00:00',
          'roles': ['school_admin'],
          'permissions': ['attendance.view'],
          'operations': ['attendance.record'],
        },
      };

  Future<void> fillAndSubmit(WidgetTester tester,
      {String user = 'admin', String password = 'secret'}) async {
    await tester.enterText(find.byType(TextField).at(0), user);
    await tester.enterText(find.byType(TextField).at(1), password);
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
  }

  testWidgets('renders credential fields, no MFA field before it is needed',
      (tester) async {
    await tester.pumpWidget(app());
    expect(find.byType(TextField), findsNWidgets(2));
    expect(find.text(l10n.signIn), findsNWidgets(2)); // heading + button
    expect(find.text(l10n.mfaCode), findsNothing);
  });

  testWidgets('invalid credentials show the honest error, no session',
      (tester) async {
    api.on('/api/v1/auth/login', [ApiFailure('invalid', 401)]);
    await tester.pumpWidget(app());
    await fillAndSubmit(tester);
    expect(find.text(l10n.errInvalid), findsOneWidget);
    expect(session.isSignedIn, isFalse);
  });

  testWidgets('mfa_required reveals the code field, then signs in',
      (tester) async {
    api.on('/api/v1/auth/login', [
      ApiFailure('mfa_required', 401),
      loginOk(),
    ]);
    await tester.pumpWidget(app());
    await fillAndSubmit(tester);
    expect(find.text(l10n.mfaCode), findsOneWidget);
    expect(session.isSignedIn, isFalse);

    await tester.enterText(find.byType(TextField).at(2), '123456');
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    expect(session.isSignedIn, isTrue);
    expect(session.token, 'device-token');

    final second = api.calls.last.body as Map<String, dynamic>;
    expect(second['mfa_code'], '123456');
    expect(second['platform'], 'android');
    expect(second['device_uid'], session.deviceUid);
  });

  testWidgets('network failure is reported as offline, not as bad credentials',
      (tester) async {
    api.on('/api/v1/auth/login', [ApiFailure('network', 0)]);
    await tester.pumpWidget(app());
    await fillAndSubmit(tester);
    expect(find.text(l10n.errNetwork), findsOneWidget);
    expect(find.text(l10n.errInvalid), findsNothing);
  });
}