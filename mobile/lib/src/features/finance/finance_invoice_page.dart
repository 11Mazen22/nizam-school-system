import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/api_client.dart';
import '../../core/errors.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../data/office_models.dart';
import '../office/office_ui.dart';
import 'finance_invoices_page.dart';
import 'finance_page.dart';

final financeInvoiceProvider = FutureProvider.family<
    ({InvoiceSheet sheet, String? cachedAt}), int>((ref, id) async {
  ref.watch(sessionControllerProvider);
  return ref.watch(mobileRepositoryProvider).financeInvoice(id);
});

class FinanceInvoicePage extends ConsumerStatefulWidget {
  const FinanceInvoicePage({required this.invoiceId, super.key});

  final int invoiceId;

  @override
  ConsumerState<FinanceInvoicePage> createState() =>
      _FinanceInvoicePageState();
}

class _FinanceInvoicePageState extends ConsumerState<FinanceInvoicePage> {
  bool _busy = false;

  Future<void> _record(InvoiceSummary invoice) async {
    final l10n = AppLocalizations.of(context);
    final payment = await showModalBottomSheet<({double amount, String method, String date, String reference, String notes})>(
      context: context,
      isScrollControlled: true,
      builder: (context) => _PaymentSheet(invoice: invoice),
    );
    if (payment == null || !mounted) return;

    setState(() => _busy = true);
    try {
      final receipt = await ref.read(mobileRepositoryProvider).recordPayment(
            invoice.id,
            amount: payment.amount,
            method: payment.method,
            date: payment.date,
            reference: payment.reference,
            notes: payment.notes,
          );
      ref.invalidate(financeInvoiceProvider);
      ref.invalidate(financeInvoicesProvider);
      ref.invalidate(financeProvider);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(l10n.financePaymentSaved(receipt))));
    } on ApiFailure catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(e.isNetwork
            ? l10n.financePaymentOffline
            : describeError(l10n, e)),
      ));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final async = ref.watch(financeInvoiceProvider(widget.invoiceId));

    return Scaffold(
      appBar: AppBar(title: Text(l10n.financeDetailTitle)),
      body: async.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 48),
            Text(describeError(l10n, error), textAlign: TextAlign.center),
            const SizedBox(height: 12),
            OutlinedButton(
              onPressed: () => ref.invalidate(financeInvoiceProvider),
              child: Text(l10n.retry),
            ),
          ],
        ),
        data: (result) => _Body(
          result: result,
          busy: _busy,
          onRecord: () => _record(result.sheet.invoice),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.result,
    required this.busy,
    required this.onRecord,
  });

  final ({InvoiceSheet sheet, String? cachedAt}) result;
  final bool busy;
  final VoidCallback onRecord;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final sheet = result.sheet;
    final invoice = sheet.invoice;
    final color = invoiceStatusColor(invoice.status);
    final offline = result.cachedAt != null;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      children: [
        if (offline) ...[
          CachedNote(fetchedAt: result.cachedAt!),
          const SizedBox(height: 8),
        ],
        Container(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(
            color: color.withValues(alpha: 0.1),
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: color.withValues(alpha: 0.25)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(invoice.title,
                        style: Theme.of(context)
                            .textTheme
                            .titleMedium
                            ?.copyWith(fontWeight: FontWeight.w800)),
                  ),
                  StatusChip(
                      label: invoiceStatusLabel(l10n, invoice.status),
                      color: color),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                [
                  invoice.invoiceNumber,
                  if (invoice.studentName != null) invoice.studentName!,
                  if (invoice.studentCode != null) invoice.studentCode!,
                  l10n.financeDue(invoice.dueDate),
                ].join(' · '),
                style: Theme.of(context)
                    .textTheme
                    .bodySmall
                    ?.copyWith(color: scheme.onSurfaceVariant),
              ),
              const SizedBox(height: 14),
              Row(
                children: [
                  Expanded(
                    child: _MoneyFact(
                        label: l10n.financeTotal,
                        value: money(invoice.totalAmount)),
                  ),
                  Expanded(
                    child: _MoneyFact(
                        label: l10n.financeDiscount,
                        value: money(invoice.discountAmount)),
                  ),
                  Expanded(
                    child: _MoneyFact(
                        label: l10n.financePaidAmount,
                        value: money(invoice.paidAmount)),
                  ),
                  Expanded(
                    child: _MoneyFact(
                        label: l10n.financeBalance,
                        value: money(invoice.balance),
                        strong: true),
                  ),
                ],
              ),
            ],
          ),
        ),
        SectionCard(
          title: l10n.financePaymentsTitle,
          child: sheet.payments.isEmpty
              ? Text(l10n.financeNoPayments,
                  style: Theme.of(context).textTheme.bodySmall)
              : Column(
                  children: [
                    for (final payment in sheet.payments)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 5),
                        child: Row(
                          children: [
                            Icon(Icons.receipt_outlined,
                                size: 18, color: scheme.outline),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                      '${payment.receiptNumber} · ${money(payment.amount)}',
                                      style: Theme.of(context)
                                          .textTheme
                                          .bodyMedium
                                          ?.copyWith(
                                              fontWeight: FontWeight.w600)),
                                  Text(
                                    [
                                      payment.paymentDate,
                                      paymentMethodLabel(
                                          l10n, payment.paymentMethod),
                                      if (payment.referenceNumber != null)
                                        payment.referenceNumber!,
                                      if (payment.recordedBy != null)
                                        payment.recordedBy!,
                                    ].join(' · '),
                                    style: Theme.of(context)
                                        .textTheme
                                        .bodySmall
                                        ?.copyWith(
                                            color: scheme.onSurfaceVariant),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
        ),
        if (sheet.waivers.isNotEmpty)
          SectionCard(
            title: l10n.financeWaiversTitle,
            child: Column(
              children: [
                for (final waiver in sheet.waivers)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 4),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                              '${money(waiver.amount)} · ${waiver.reason}',
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis),
                        ),
                        StatusChip(
                            label: waiver.status,
                            color: waiver.status == 'approved'
                                ? NizamColors.success
                                : NizamColors.warning),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        if (sheet.canManage && !offline && invoice.balance > 0)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: FilledButton.icon(
              onPressed: busy ? null : onRecord,
              icon: const Icon(Icons.payments_outlined),
              label: Text(l10n.financeRecordPayment),
            ),
          ),
      ],
    );
  }
}

class _MoneyFact extends StatelessWidget {
  const _MoneyFact({
    required this.label,
    required this.value,
    this.strong = false,
  });

  final String label;
  final String value;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label,
            style: Theme.of(context)
                .textTheme
                .bodySmall
                ?.copyWith(color: scheme.onSurfaceVariant)),
        const SizedBox(height: 2),
        Text(value,
            style: Theme.of(context).textTheme.titleSmall?.copyWith(
                fontWeight: FontWeight.w800,
                color: strong ? scheme.onSurface : scheme.onSurfaceVariant)),
      ],
    );
  }
}

class _PaymentSheet extends StatefulWidget {
  const _PaymentSheet({required this.invoice});

  final InvoiceSummary invoice;

  @override
  State<_PaymentSheet> createState() => _PaymentSheetState();
}

class _PaymentSheetState extends State<_PaymentSheet> {
  final _amount = TextEditingController();
  final _reference = TextEditingController();
  final _notes = TextEditingController();
  String _method = 'cash';
  late DateTime _date = DateTime.now();

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    _notes.dispose();
    super.dispose();
  }

  String _iso(DateTime date) =>
      '${date.year}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

  void _submit() {
    final l10n = AppLocalizations.of(context);
    final amount = double.tryParse(_amount.text.trim());
    if (amount == null || amount <= 0) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(l10n.financeInvalidAmount)));
      return;
    }
    if (amount > widget.invoice.balance + 0.001) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(l10n.financeExceeds)));
      return;
    }
    Navigator.of(context).pop((
      amount: amount,
      method: _method,
      date: _iso(_date),
      reference: _reference.text.trim(),
      notes: _notes.text.trim(),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    return Padding(
      padding: EdgeInsets.only(
        left: 20,
        right: 20,
        top: 20,
        bottom: MediaQuery.of(context).viewInsets.bottom + 20,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(l10n.financeRecordPayment,
              style: Theme.of(context)
                  .textTheme
                  .titleMedium
                  ?.copyWith(fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          Text(
              '${widget.invoice.invoiceNumber} · ${l10n.financeBalance}: ${money(widget.invoice.balance)}',
              style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 14),
          TextField(
            controller: _amount,
            keyboardType:
                const TextInputType.numberWithOptions(decimal: true),
            decoration: InputDecoration(labelText: l10n.financeAmount),
          ),
          const SizedBox(height: 10),
          DropdownButtonFormField<String>(
            initialValue: _method,
            decoration: InputDecoration(labelText: l10n.financeMethod),
            items: [
              for (final method in const [
                'cash',
                'bank_transfer',
                'card',
                'cheque'
              ])
                DropdownMenuItem(
                    value: method,
                    child: Text(paymentMethodLabel(l10n, method))),
            ],
            onChanged: (value) =>
                setState(() => _method = value ?? 'cash'),
          ),
          const SizedBox(height: 10),
          OutlinedButton.icon(
            icon: const Icon(Icons.event_outlined),
            label: Text('${l10n.financeDate}: ${_iso(_date)}'),
            onPressed: () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: _date,
                firstDate: DateTime(2020),
                lastDate: DateTime.now().add(const Duration(days: 365)),
              );
              if (picked != null) setState(() => _date = picked);
            },
          ),
          const SizedBox(height: 10),
          TextField(
            controller: _reference,
            decoration: InputDecoration(labelText: l10n.financeReference),
          ),
          const SizedBox(height: 10),
          TextField(
            controller: _notes,
            maxLength: 200,
            decoration: InputDecoration(labelText: l10n.financeNotes),
          ),
          const SizedBox(height: 4),
          FilledButton.icon(
            onPressed: _submit,
            icon: const Icon(Icons.check_circle_outline),
            label: Text(l10n.save),
          ),
        ],
      ),
    );
  }
}
