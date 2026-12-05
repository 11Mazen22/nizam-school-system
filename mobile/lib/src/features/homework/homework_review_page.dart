import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/models.dart';

/// Keyed by the effective UI locale, like the mission center: the backend
/// localizes the subject on the sheet, so the request carries the language
/// the interface is actually showing.
final homeworkQueueProvider = FutureProvider.family<
    ({List<HomeworkQueueItem> items, String? cachedAt}), String>((ref, locale) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).homeworkQueue(locale: locale);
});

/// The teacher's review queue.
///
/// Which assignments appear is decided by the backend from the teacher's own
/// homework records; the app only renders them. A learner or an account
/// without `homework.manage` is told so instead of seeing an empty list that
/// could be mistaken for "nothing to do".
class HomeworkReviewPage extends ConsumerWidget {
  const HomeworkReviewPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final locale = Localizations.localeOf(context).languageCode;
    final lease = ref.watch(sessionControllerProvider).lease;
    final allowed = lease?.permissions.contains('homework.manage') ?? false;
    final async = ref.watch(homeworkQueueProvider(locale));

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.reviewTitle),
        actions: [
          IconButton(
            tooltip: l10n.refresh,
            icon: const Icon(Icons.refresh),
            onPressed: () => ref.invalidate(
                homeworkQueueProvider(Localizations.localeOf(context).languageCode)),
          ),
        ],
      ),
      body: !allowed
          ? Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.lock_outline, size: 42, color: scheme.outline),
                    const SizedBox(height: 12),
                    Text(l10n.reviewNeedsPermission,
                        textAlign: TextAlign.center),
                  ],
                ),
              ),
            )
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
                    onPressed: () =>
                        ref.invalidate(homeworkQueueProvider(locale)),
                    child: Text(l10n.retry),
                  ),
                ],
              ),
              data: (result) => RefreshIndicator(
                onRefresh: () async {
                  ref.invalidate(homeworkQueueProvider(locale));
                  await ref.read(syncEngineProvider).syncNow();
                  ref.invalidate(homeworkQueueProvider(locale));
                },
                child: _QueueBody(result: result),
              ),
            ),
    );
  }
}

class _QueueBody extends StatelessWidget {
  const _QueueBody({required this.result});

  final ({List<HomeworkQueueItem> items, String? cachedAt}) result;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    if (result.items.isEmpty) {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [
          const SizedBox(height: 48),
          Icon(Icons.task_alt, size: 46, color: NizamColors.success),
          const SizedBox(height: 14),
          Text(l10n.reviewQueueEmpty,
              textAlign: TextAlign.center,
              style: Theme.of(context)
                  .textTheme
                  .titleMedium
                  ?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 6),
          Text(l10n.reviewQueueEmptyHint,
              textAlign: TextAlign.center,
              style: Theme.of(context)
                  .textTheme
                  .bodySmall
                  ?.copyWith(color: scheme.onSurfaceVariant)),
        ],
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      itemCount: result.items.length + (result.cachedAt == null ? 0 : 1),
      separatorBuilder: (_, _) => const SizedBox(height: 10),
      itemBuilder: (context, index) {
        if (result.cachedAt != null) {
          if (index == 0) {
            return _CachedBanner(fetchedAt: result.cachedAt!);
          }
          index -= 1;
        }
        final item = result.items[index];
        return _QueueCard(item: item);
      },
    );
  }
}

class _CachedBanner extends StatelessWidget {
  const _CachedBanner({required this.fetchedAt});

  final String fetchedAt;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    return Container(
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
            child: Text(l10n.reviewCachedAt(_short(fetchedAt)),
                style: Theme.of(context).textTheme.bodySmall),
          ),
        ],
      ),
    );
  }
}

String _short(String iso) {
  final at = DateTime.tryParse(iso)?.toLocal();
  if (at == null) return iso;
  String two(int v) => v.toString().padLeft(2, '0');
  return '${at.year}-${two(at.month)}-${two(at.day)} ${two(at.hour)}:${two(at.minute)}';
}

class _QueueCard extends StatelessWidget {
  const _QueueCard({required this.item});

  final HomeworkQueueItem item;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final accent = item.overdue ? NizamColors.danger : NizamColors.warning;
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => context.push('/review/${item.id}'),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: accent.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Icon(Icons.assignment_outlined, color: accent),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(item.title,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: Theme.of(context)
                                .textTheme
                                .titleMedium
                                ?.copyWith(fontWeight: FontWeight.w700)),
                        const SizedBox(height: 2),
                        Text('${item.className} · ${item.dueOn}',
                            style: Theme.of(context)
                                .textTheme
                                .bodySmall
                                ?.copyWith(color: scheme.onSurfaceVariant)),
                      ],
                    ),
                  ),
                  const Icon(Icons.chevron_right),
                ],
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                children: [
                  _Pill(
                    label: l10n.reviewUnreviewed(item.unreviewed),
                    color: accent,
                  ),
                  _Pill(
                    label: l10n.reviewProgress(
                        item.entered, item.expected),
                    color: scheme.outline,
                  ),
                  if (item.overdue)
                    _Pill(
                      label: l10n.reviewOverdue(item.daysOverdue),
                      color: NizamColors.danger,
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(label,
          style: TextStyle(
              color: color, fontSize: 12, fontWeight: FontWeight.w600)),
    );
  }
}
