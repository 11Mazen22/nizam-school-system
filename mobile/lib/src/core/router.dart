import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../features/attendance/attendance_page.dart';
import '../features/auth/activate_page.dart';
import '../features/auth/sign_in_page.dart';
import '../features/missions/missions_page.dart';
import '../features/notifications/notifications_page.dart';
import '../features/security/security_page.dart';
import '../features/settings/settings_page.dart';
import '../features/shell/home_shell.dart';
import '../features/sync/sync_page.dart';
import '../features/workspace/workspace_page.dart';
import 'providers.dart';

final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier<int>(0);
  ref.listen(sessionControllerProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);

  return GoRouter(
    initialLocation: '/home',
    refreshListenable: refresh,
    redirect: (context, state) {
      final signedIn = ref.read(sessionControllerProvider).signedIn;
      final location = state.matchedLocation;
      const publicRoutes = {'/signin', '/activate', '/settings'};
      if (!signedIn && !publicRoutes.contains(location)) {
        return '/signin';
      }
      if (signedIn && (location == '/signin' || location == '/activate')) {
        return '/home';
      }
      return null;
    },
    routes: [
      GoRoute(path: '/signin', builder: (context, state) => const SignInPage()),
      GoRoute(
          path: '/activate', builder: (context, state) => const ActivatePage()),
      GoRoute(
          path: '/settings', builder: (context, state) => const SettingsPage()),
      GoRoute(
          path: '/attendance',
          builder: (context, state) => const AttendancePage()),
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) =>
            HomeShell(navigationShell: navigationShell),
        branches: [
          StatefulShellBranch(routes: [
            GoRoute(
                path: '/home',
                builder: (context, state) => const WorkspacePage()),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
                path: '/missions',
                builder: (context, state) => const MissionsPage()),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
                path: '/alerts',
                builder: (context, state) => const NotificationsPage()),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
                path: '/sync', builder: (context, state) => const SyncPage()),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
                path: '/security',
                builder: (context, state) => const SecurityPage()),
          ]),
        ],
      ),
    ],
  );
});