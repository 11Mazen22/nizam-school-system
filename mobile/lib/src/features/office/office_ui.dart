import 'package:flutter/material.dart';

import '../../../l10n/generated/app_localizations.dart';
import '../../core/theme.dart';
import '../../data/office_models.dart';

/// Shared presentation helpers for the office and finance surfaces. Labels
/// come from the server-provided codes only -- nothing here invents a stage
/// or a status the platform does not have.
String stageLabel(AppLocalizations l10n, String code) => switch (code) {
      'inquiry' => l10n.stageInquiry,
      'application' => l10n.stageApplication,
      'review' => l10n.stageReview,
      'assessment' => l10n.stageAssessment,
      'decision' => l10n.stageDecision,
      'offer' => l10n.stageOffer,
      'enrolled' => l10n.stageEnrolled,
      'waitlisted' => l10n.stageWaitlisted,
      'rejected' => l10n.stageRejected,
      _ => code,
    };

Color stageColor(String code) => switch (code) {
      'offer' || 'enrolled' => NizamColors.success,
      'waitlisted' || 'assessment' => NizamColors.warning,
      'rejected' => NizamColors.danger,
      'review' || 'decision' => NizamColors.primary,
      _ => NizamColors.teal,
    };

String recoveryStatusLabel(AppLocalizations l10n, String code) =>
    switch (code) {
      'pending' => l10n.recoveryStatusPending,
      'verified' => l10n.recoveryStatusVerified,
      'approved' => l10n.recoveryStatusApproved,
      'rejected' => l10n.recoveryStatusRejected,
      'redeemed' => l10n.recoveryStatusRedeemed,
      'expired' => l10n.recoveryStatusExpired,
      'cancelled' => l10n.recoveryStatusCancelled,
      _ => code,
    };

Color recoveryStatusColor(String code) => switch (code) {
      'verified' => NizamColors.teal,
      'approved' => NizamColors.success,
      'rejected' => NizamColors.danger,
      'expired' || 'cancelled' => NizamColors.warning,
      'redeemed' => NizamColors.ink,
      _ => NizamColors.primary,
    };

String invoiceStatusLabel(AppLocalizations l10n, String code) =>
    switch (code) {
      'pending' => l10n.invoiceStatusPending,
      'partial' => l10n.invoiceStatusPartial,
      'paid' => l10n.invoiceStatusPaid,
      'cancelled' => l10n.invoiceStatusCancelled,
      _ => code,
    };

Color invoiceStatusColor(String code) => switch (code) {
      'paid' => NizamColors.success,
      'partial' => NizamColors.warning,
      'cancelled' => NizamColors.danger,
      _ => NizamColors.primary,
    };

/// Money is always printed with two decimals and no currency symbol: the
/// school's currency is not part of the API contract, and inventing one
/// would misstate the books.
String money(double value) => value.toStringAsFixed(2);

String paymentMethodLabel(AppLocalizations l10n, String code) =>
    switch (code) {
      'cash' => l10n.financeMethodCash,
      'bank_transfer' => l10n.financeMethodBank,
      'card' => l10n.financeMethodCard,
      'cheque' => l10n.financeMethodCheque,
      _ => code,
    };

class StatusChip extends StatelessWidget {
  const StatusChip({required this.label, required this.color, super.key});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(label,
          style: TextStyle(
              color: color, fontSize: 12, fontWeight: FontWeight.w700)),
    );
  }
}

class SectionCard extends StatelessWidget {
  const SectionCard({
    required this.title,
    required this.child,
    this.trailing,
    super.key,
  });

  final String title;
  final Widget child;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(title,
                      style: Theme.of(context)
                          .textTheme
                          .titleSmall
                          ?.copyWith(fontWeight: FontWeight.w700)),
                ),
                if (trailing != null) ?trailing,
              ],
            ),
            const SizedBox(height: 10),
            child,
          ],
        ),
      ),
    );
  }
}

class CachedNote extends StatelessWidget {
  const CachedNote({required this.fetchedAt, super.key});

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
            child: Text(l10n.queueCachedAt(shortStamp(fetchedAt)),
                style: Theme.of(context).textTheme.bodySmall),
          ),
        ],
      ),
    );
  }
}

String shortStamp(String iso) {
  final at = DateTime.tryParse(iso)?.toLocal();
  if (at == null) return iso;
  String two(int v) => v.toString().padLeft(2, '0');
  return '${at.year}-${two(at.month)}-${two(at.day)} ${two(at.hour)}:${two(at.minute)}';
}

/// A read-only permission hint used by every office page when the account's
/// lease lacks the destination's grant.
class NeedsPermission extends StatelessWidget {
  const NeedsPermission({required this.message, super.key});

  final String message;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.lock_outline, size: 42, color: scheme.outline),
            const SizedBox(height: 12),
            Text(message, textAlign: TextAlign.center),
          ],
        ),
      ),
    );
  }
}

class InvoiceTile extends StatelessWidget {
  const InvoiceTile({required this.invoice, this.onTap, super.key});

  final InvoiceSummary invoice;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final color = invoiceStatusColor(invoice.status);
    return Card(
      margin: const EdgeInsets.symmetric(vertical: 4),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: color.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(Icons.receipt_long_outlined, color: color),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(invoice.title,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context)
                            .textTheme
                            .titleSmall
                            ?.copyWith(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 2),
                    Text(
                        [
                          invoice.invoiceNumber,
                          if (invoice.studentName != null)
                            invoice.studentName!,
                          l10n.financeDue(invoice.dueDate),
                        ].join(' · '),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context)
                            .textTheme
                            .bodySmall
                            ?.copyWith(color: scheme.onSurfaceVariant)),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(money(invoice.balance),
                      style: Theme.of(context)
                          .textTheme
                          .titleSmall
                          ?.copyWith(
                              fontWeight: FontWeight.w800,
                              color: invoice.balance > 0
                                  ? scheme.onSurface
                                  : NizamColors.success)),
                  const SizedBox(height: 4),
                  StatusChip(
                      label: invoiceStatusLabel(l10n, invoice.status),
                      color: color),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
