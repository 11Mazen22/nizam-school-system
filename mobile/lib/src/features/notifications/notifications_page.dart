import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../data/models.dart';

final notificationsProvider = FutureProvider<
    ({List<NotificationItem> items, int unread, String? cachedAt})>((ref) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).notifications();
});

class NotificationsPage extends ConsumerWidget {
  const NotificationsPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    final async = ref.watch(notificationsProvider);
    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.notificationsTitle),
        actions: [
          async.maybeWhen(
            data: (result) => result.unread > 0
                ? TextButton(
                    onPressed: () async {
                      await ref
                          .read(mobileRepositoryProvider)
                          .markRead(all: true);
                      ref.invalidate(notificationsProvider);
                    },
                    child: Text(l10n.markAllRead),
                  )
                : const SizedBox.shrink(),
            orElse: () => const SizedBox.shrink(),
          ),
        ],
      ),
      body: async.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Text(describeError(l10n, e), textAlign: TextAlign.center),
          ),
        ),
        data: (result) => RefreshIndicator(
          onRefresh: () async => ref.invalidate(notificationsProvider),
          child: result.items.isEmpty
              ? ListView(
                  children: [
                    const SizedBox(height: 80),
                    Icon(Icons.notifications_none,
                        size: 48,
                        color: Theme.of(context).colorScheme.outline),
                    const SizedBox(height: 12),
                    Center(child: Text(l10n.noNotifications)),
                  ],
                )
              : ListView.builder(
                  padding: const EdgeInsets.all(12),
                  itemCount: result.items.length,
                  itemBuilder: (context, index) {
                    final item = result.items[index];
                    return Card(
                      child: ListTile(
                        leading: Icon(
                          item.isRead
                              ? Icons.notifications_none
                              : Icons.notifications_active,
                          color: item.isRead
                              ? Theme.of(context).colorScheme.outline
                              : Theme.of(context).colorScheme.primary,
                        ),
                        title: Text(item.title,
                            style: TextStyle(
                              fontWeight: item.isRead
                                  ? FontWeight.w400
                                  : FontWeight.w700,
                            )),
                        subtitle: Text(
                          '${item.body}\n${item.createdAt}',
                          maxLines: 3,
                          overflow: TextOverflow.ellipsis,
                        ),
                        isThreeLine: true,
                        onTap: item.isRead
                            ? null
                            : () async {
                                await ref
                                    .read(mobileRepositoryProvider)
                                    .markRead(id: item.id);
                                ref.invalidate(notificationsProvider);
                              },
                      ),
                    );
                  },
                ),
        ),
      ),
    );
  }
}