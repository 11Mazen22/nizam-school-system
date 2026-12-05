import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../data/office_models.dart';
import '../office/office_ui.dart';

final financeInvoicesProvider = FutureProvider.family<
    ({List<InvoiceSummary> invoices, String? cachedAt}), String>(
  (ref, status) async {
    ref.watch(sessionControllerProvider);
    return ref
        .watch(mobileRepositoryProvider)
        .financeInvoices(status: status.isEmpty ? null : status);
  },
);

/// The register (web: /finance/invoices) with the same statuses the invoice
/// table stores. Only finance.view is required, exactly like the web route.
class FinanceInvoicesPage extends ConsumerStatefulWidget {
  const FinanceInvoicesPage({super.key});

  @override
  ConsumerState<FinanceInvoicesPage> createState() =>
      _FinanceInvoicesPageState();
}

class _FinanceInvoicesPageState extends ConsumerState<FinanceInvoicesPage> {
  String _status = '';

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final lease = ref.watch(sessionControllerProvider).lease;
    final allowed = lease?.permissions.contains('finance.view') ?? false;
    final async =
        allowed ? ref.watch(financeInvoicesProvider(_status)) : null;

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.financeInvoicesTitle),
        actions: [
          IconButton(
            tooltip: l10n.refresh,
            icon: const Icon(Icons.refresh),
            onPressed: () => ref.invalidate(financeInvoicesProvider),
          ),
        ],
      ),
      body: !allowed
          ? NeedsPermission(message: l10n.financeNeedsPermission)
          : Column(
              children: [
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
                  child: Row(
                    children: [
                      for (final option in const [
                        '',
                        'pending',
                        'partial',
                        'paid',
                        'cancelled'
                      ])
                        Padding(
                          padding: const EdgeInsetsDirectional.only(end: 8),
                          child: ChoiceChip(
                            label: Text(option.isEmpty
                                ? l10n.filterAll
                                : invoiceStatusLabel(l10n, option)),
                            selected: _status == option,
                            onSelected: (_) =>
                                setState(() => _status = option),
                          ),
                        ),
                    ],
                  ),
                ),
                Expanded(
                  child: async!.when(
                    loading: () =>
                        const Center(child: CircularProgressIndicator()),
                    error: (error, _) => ListView(
                      padding: const EdgeInsets.all(24),
                      children: [
                        const SizedBox(height: 36),
                        Text(describeError(l10n, error),
                            textAlign: TextAlign.center),
                        const SizedBox(height: 12),
                        OutlinedButton(
                          onPressed: () =>
                              ref.invalidate(financeInvoicesProvider),
                          child: Text(l10n.retry),
                        ),
                      ],
                    ),
                    data: (result) {
                      if (result.invoices.isEmpty) {
                        return Center(
                          child: Padding(
                            padding: const EdgeInsets.all(24),
                            child: Text(l10n.financeNoInvoices,
                                textAlign: TextAlign.center),
                          ),
                        );
                      }
                      return RefreshIndicator(
                        onRefresh: () async {
                          ref.invalidate(financeInvoicesProvider);
                          await ref.read(syncEngineProvider).syncNow();
                          ref.invalidate(financeInvoicesProvider);
                        },
                        child: ListView(
                          padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                          children: [
                            if (result.cachedAt != null) ...[
                              CachedNote(fetchedAt: result.cachedAt!),
                              const SizedBox(height: 8),
                            ],
                            for (final invoice in result.invoices)
                              InvoiceTile(
                                invoice: invoice,
                                onTap: () => context
                                    .push('/finance/invoices/${invoice.id}'),
                              ),
                          ],
                        ),
                      );
                    },
                  ),
                ),
              ],
            ),
    );
  }
}
