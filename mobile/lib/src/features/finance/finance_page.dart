import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/api_client.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/office_models.dart';
import '../office/office_ui.dart';

final financeProvider = FutureProvider<
    ({FinanceOverview overview, String? cachedAt})>((ref) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).finance();
});

/// Web /finance, split by the server: staff holding finance.view get the
/// year's books; a learner or guardian gets only their own family balances
/// computed by the same PortalService the family portal uses.
class FinancePage extends ConsumerWidget {
  const FinancePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final async = ref.watch(financeProvider);

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.officeFinance),
        actions: [
          IconButton(
            tooltip: l10n.refresh,
            icon: const Icon(Icons.refresh),
            onPressed: () => ref.invalidate(financeProvider),
          ),
        ],
      ),
      body: async.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) {
          final code = error is ApiFailure ? error.code : '';
          if (code == 'forbidden') {
            return NeedsPermission(message: l10n.financeNeedsPermission);
          }
          return ListView(
            padding: const EdgeInsets.all(24),
            children: [
              const SizedBox(height: 48),
              Icon(Icons.cloud_off_outlined, size: 44, color: scheme.outline),
              const SizedBox(height: 12),
              Text(describeError(l10n, error), textAlign: TextAlign.center),
              const SizedBox(height: 12),
              OutlinedButton(
                  onPressed: () => ref.invalidate(financeProvider),
                  child: Text(l10n.retry)),
            ],
          );
        },
        data: (result) => RefreshIndicator(
          onRefresh: () async {
            ref.invalidate(financeProvider);
            await ref.read(syncEngineProvider).syncNow();
            ref.invalidate(financeProvider);
          },
          child: result.overview.mode == 'staff'
              ? _StaffBody(result: result)
              : _FamilyBody(result: result),
        ),
      ),
    );
  }
}

class _StaffBody extends StatelessWidget {
  const _StaffBody({required this.result});

  final ({FinanceOverview overview, String? cachedAt}) result;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final overview = result.overview;
    final summary = overview.summary;
    if (summary == null) {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [Text(l10n.noActiveYear)],
      );
    }
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      children: [
        if (result.cachedAt != null) ...[
          CachedNote(fetchedAt: result.cachedAt!),
          const SizedBox(height: 8),
        ],
        _BalanceHeader(
          caption: l10n.financeOutstanding,
          amount: money(summary.totalOutstanding),
          facts: [
            (l10n.financeBilled, money(summary.totalBilled)),
            (l10n.financeCollected, money(summary.totalCollected)),
          ],
        ),
        const SizedBox(height: 6),
        Row(
          children: [
            _CountPill(
                label: l10n.invoiceStatusPending,
                value: summary.pendingCount,
                color: NizamColors.primary),
            const SizedBox(width: 8),
            _CountPill(
                label: l10n.invoiceStatusPartial,
                value: summary.partialCount,
                color: NizamColors.warning),
            const SizedBox(width: 8),
            _CountPill(
                label: l10n.invoiceStatusPaid,
                value: summary.paidCount,
                color: NizamColors.success),
          ],
        ),
        const SizedBox(height: 10),
        FilledButton.tonalIcon(
          onPressed: () => context.push('/finance/invoices'),
          icon: const Icon(Icons.list_alt_outlined),
          label: Text(l10n.financeOpenRegister),
        ),
        const SizedBox(height: 12),
        SectionCard(
          title: l10n.financeInvoicesTitle,
          trailing: Text(
            l10n.financeInvoiceCount(overview.invoices.length),
            style: Theme.of(context)
                .textTheme
                .bodySmall
                ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
          ),
          child: overview.invoices.isEmpty
              ? Text(l10n.financeNoInvoices)
              : Column(
                  children: [
                    for (final invoice in overview.invoices)
                      InvoiceTile(
                        invoice: invoice,
                        onTap: () =>
                            context.push('/finance/invoices/${invoice.id}'),
                      ),
                  ],
                ),
        ),
      ],
    );
  }
}

class _FamilyBody extends StatelessWidget {
  const _FamilyBody({required this.result});

  final ({FinanceOverview overview, String? cachedAt}) result;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final overview = result.overview;
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      children: [
        if (result.cachedAt != null) ...[
          CachedNote(fetchedAt: result.cachedAt!),
          const SizedBox(height: 8),
        ],
        if (overview.members.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 40),
            child: Text(l10n.noChildren, textAlign: TextAlign.center),
          )
        else
          for (final member in overview.members)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(member.fullName,
                              style: Theme.of(context)
                                  .textTheme
                                  .titleMedium
                                  ?.copyWith(fontWeight: FontWeight.w700)),
                        ),
                        Text(money(member.balance),
                            style: Theme.of(context)
                                .textTheme
                                .titleLarge
                                ?.copyWith(
                                    fontWeight: FontWeight.w800,
                                    color: member.balance > 0
                                        ? NizamColors.warning
                                        : NizamColors.success)),
                      ],
                    ),
                    Text(l10n.financeFamilyBalance,
                        style: Theme.of(context)
                            .textTheme
                            .bodySmall
                            ?.copyWith(color: scheme.onSurfaceVariant)),
                    const SizedBox(height: 10),
                    if (member.invoices.isEmpty)
                      Text(l10n.financeNoInvoices,
                          style: Theme.of(context).textTheme.bodySmall)
                    else
                      for (final invoice in member.invoices)
                        InvoiceTile(invoice: invoice),
                    const SizedBox(height: 6),
                    Text(l10n.financeFamilyPayAtSchool,
                        style: Theme.of(context)
                            .textTheme
                            .bodySmall
                            ?.copyWith(color: scheme.onSurfaceVariant)),
                  ],
                ),
              ),
            ),
      ],
    );
  }
}

class _BalanceHeader extends StatelessWidget {
  const _BalanceHeader({
    required this.caption,
    required this.amount,
    required this.facts,
  });

  final String caption;
  final String amount;
  final List<(String, String)> facts;

  @override
  Widget build(BuildContext context) {
    final isRtl = Directionality.of(context) == TextDirection.rtl;
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        gradient: LinearGradient(
          begin: isRtl ? Alignment.topRight : Alignment.topLeft,
          end: isRtl ? Alignment.bottomLeft : Alignment.bottomRight,
          colors: const [
            NizamColors.primaryStrong,
            NizamColors.primary,
            NizamColors.teal,
          ],
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(caption,
              style: TextStyle(
                  color: Colors.white.withValues(alpha: 0.85),
                  fontSize: 13)),
          const SizedBox(height: 4),
          Text(amount,
              style: const TextStyle(
                  color: Colors.white,
                  fontSize: 30,
                  fontWeight: FontWeight.w800)),
          const SizedBox(height: 14),
          Row(
            children: [
              for (final fact in facts)
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(fact.$2,
                          style: const TextStyle(
                              color: Colors.white,
                              fontSize: 15,
                              fontWeight: FontWeight.w700)),
                      Text(fact.$1,
                          style: TextStyle(
                              color: Colors.white.withValues(alpha: 0.8),
                              fontSize: 11.5)),
                    ],
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _CountPill extends StatelessWidget {
  const _CountPill({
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
        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 10),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.1),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Row(
          children: [
            Text('$value',
                style: TextStyle(
                    color: color, fontSize: 18, fontWeight: FontWeight.w800)),
            const SizedBox(width: 6),
            Expanded(
              child: Text(label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(color: color, fontSize: 11.5)),
            ),
          ],
        ),
      ),
    );
  }
}
