/// Typed mirrors of the office/finance mobile API contracts (admissions,
/// recovery queue, finance). Coercion helpers come from models.dart.
library;

import 'models.dart';

// ---------------------------------------------------------------------------
// Admissions office
// ---------------------------------------------------------------------------

class AdmissionGuardian {
  const AdmissionGuardian({
    required this.name,
    required this.phone,
    required this.relationship,
    this.email,
  });

  factory AdmissionGuardian.fromJson(Map<String, dynamic> json) =>
      AdmissionGuardian(
        name: asString(json['name']),
        phone: asString(json['phone']),
        relationship: asString(json['relationship']),
        email: json['email'] == null ? null : asString(json['email']),
      );

  final String name;
  final String phone;
  final String relationship;
  final String? email;
}

class AdmissionDecision {
  const AdmissionDecision({this.date, this.notes});

  factory AdmissionDecision.fromJson(Map<String, dynamic> json) =>
      AdmissionDecision(
        date: json['date'] == null ? null : asString(json['date']),
        notes: json['notes'] == null ? null : asString(json['notes']),
      );

  final String? date;
  final String? notes;
}

class AdmissionSummary {
  const AdmissionSummary({
    required this.id,
    required this.applicationNumber,
    required this.applicantName,
    required this.gender,
    required this.dateOfBirth,
    required this.status,
    required this.gradeName,
    required this.academicYearLabel,
    required this.guardian,
    required this.decision,
    required this.createdAt,
    this.assessmentDate,
    this.assessmentScore,
    this.assessmentNotes,
  });

  factory AdmissionSummary.fromJson(Map<String, dynamic> json) {
    final assessment = asMap(json['assessment']);
    return AdmissionSummary(
      id: asInt(json['id']),
      applicationNumber: asString(json['application_number']),
      applicantName: asString(json['applicant_name']),
      gender: asString(json['gender']),
      dateOfBirth: asString(json['date_of_birth']),
      status: asString(json['status']),
      gradeName: asString(json['grade_name']),
      academicYearLabel: asString(json['academic_year_label']),
      guardian: AdmissionGuardian.fromJson(asMap(json['guardian'])),
      decision: AdmissionDecision.fromJson(asMap(json['decision'])),
      assessmentDate:
          assessment['date'] == null ? null : asString(assessment['date']),
      assessmentScore: asDoubleOrNull(assessment['score']),
      assessmentNotes:
          assessment['notes'] == null ? null : asString(assessment['notes']),
      createdAt: asString(json['created_at']),
    );
  }

  final int id;
  final String applicationNumber;
  final String applicantName;
  final String gender;
  final String dateOfBirth;
  final String status;
  final String gradeName;
  final String academicYearLabel;
  final AdmissionGuardian guardian;
  final AdmissionDecision decision;
  final String? assessmentDate;
  final double? assessmentScore;
  final String? assessmentNotes;
  final String createdAt;
}

class AdmissionQueue {
  const AdmissionQueue({
    required this.applications,
    required this.counts,
    required this.statuses,
    required this.canManage,
  });

  factory AdmissionQueue.fromJson(Map<String, dynamic> json) => AdmissionQueue(
        applications: asList(json['applications'])
            .map((row) => AdmissionSummary.fromJson(asMap(row)))
            .toList(),
        counts: {
          for (final entry in asMap(json['counts']).entries)
            entry.key: asInt(entry.value),
        },
        statuses: asList(json['statuses']).map(asString).toList(),
        canManage: asBool(json['can_manage']),
      );

  final List<AdmissionSummary> applications;
  final Map<String, int> counts;
  final List<String> statuses;
  final bool canManage;
}

class AdmissionDocumentLine {
  const AdmissionDocumentLine({
    required this.kind,
    required this.received,
    this.receivedOn,
    this.fileName,
    this.notes,
  });

  factory AdmissionDocumentLine.fromJson(Map<String, dynamic> json) =>
      AdmissionDocumentLine(
        kind: asString(json['kind']),
        received: asBool(json['received']),
        receivedOn:
            json['received_on'] == null ? null : asString(json['received_on']),
        fileName:
            json['file_name'] == null ? null : asString(json['file_name']),
        notes: json['notes'] == null ? null : asString(json['notes']),
      );

  final String kind;
  final bool received;
  final String? receivedOn;
  final String? fileName;
  final String? notes;
}

class AdmissionHistoryStep {
  const AdmissionHistoryStep({
    required this.to,
    required this.createdAt,
    this.from,
    this.note,
    this.actor,
  });

  factory AdmissionHistoryStep.fromJson(Map<String, dynamic> json) =>
      AdmissionHistoryStep(
        from: json['from'] == null ? null : asString(json['from']),
        to: asString(json['to']),
        note: json['note'] == null ? null : asString(json['note']),
        actor: json['actor'] == null ? null : asString(json['actor']),
        createdAt: asString(json['created_at']),
      );

  final String? from;
  final String to;
  final String? note;
  final String? actor;
  final String createdAt;
}

class AdmissionSheet {
  const AdmissionSheet({
    required this.application,
    required this.documents,
    required this.received,
    required this.totalDocuments,
    required this.missingDocuments,
    required this.history,
    required this.decidable,
    required this.statuses,
    required this.canManage,
  });

  factory AdmissionSheet.fromJson(Map<String, dynamic> json) {
    final completeness = asMap(json['completeness']);
    return AdmissionSheet(
      application: AdmissionSummary.fromJson(asMap(json['application'])),
      documents: asList(json['documents'])
          .map((row) => AdmissionDocumentLine.fromJson(asMap(row)))
          .toList(),
      received: asInt(completeness['received']),
      totalDocuments: asInt(completeness['total']),
      missingDocuments: asList(completeness['missing']).map(asString).toList(),
      history: asList(json['history'])
          .map((row) => AdmissionHistoryStep.fromJson(asMap(row)))
          .toList(),
      decidable: asBool(json['decidable']),
      statuses: asList(json['statuses']).map(asString).toList(),
      canManage: asBool(json['can_manage']),
    );
  }

  final AdmissionSummary application;
  final List<AdmissionDocumentLine> documents;
  final int received;
  final int totalDocuments;
  final List<String> missingDocuments;
  final List<AdmissionHistoryStep> history;
  final bool decidable;
  final List<String> statuses;
  final bool canManage;

  double get completeness =>
      totalDocuments == 0 ? 0 : received / totalDocuments;
}

// ---------------------------------------------------------------------------
// School-assisted recovery queue
// ---------------------------------------------------------------------------

class RecoveryRequestRow {
  const RecoveryRequestRow({
    required this.id,
    required this.reference,
    required this.status,
    required this.effectiveStatus,
    required this.claimedIdentifier,
    required this.requestedAt,
    required this.verifiedByMe,
    required this.approvableByMe,
    this.requesterName,
    this.contactNote,
    this.reason,
    this.username,
    this.fullName,
    this.verifiedAt,
    this.tokenPrefix,
    this.tokenExpiresAt,
  });

  factory RecoveryRequestRow.fromJson(Map<String, dynamic> json) =>
      RecoveryRequestRow(
        id: asInt(json['id']),
        reference: asString(json['reference']),
        status: asString(json['status']),
        effectiveStatus: asString(json['effective_status']),
        claimedIdentifier: asString(json['claimed_identifier']),
        requestedAt: asString(json['requested_at']),
        verifiedByMe: asBool(json['verified_by_me']),
        approvableByMe: asBool(json['approvable_by_me']),
        requesterName: json['requester_name'] == null
            ? null
            : asString(json['requester_name']),
        contactNote: json['contact_note'] == null
            ? null
            : asString(json['contact_note']),
        reason: json['reason'] == null ? null : asString(json['reason']),
        username: json['username'] == null ? null : asString(json['username']),
        fullName:
            json['full_name'] == null ? null : asString(json['full_name']),
        verifiedAt:
            json['verified_at'] == null ? null : asString(json['verified_at']),
        tokenPrefix: json['token_prefix'] == null
            ? null
            : asString(json['token_prefix']),
        tokenExpiresAt: json['token_expires_at'] == null
            ? null
            : asString(json['token_expires_at']),
      );

  final int id;
  final String reference;
  final String status;
  final String effectiveStatus;
  final String claimedIdentifier;
  final String requestedAt;
  final bool verifiedByMe;
  final bool approvableByMe;
  final String? requesterName;
  final String? contactNote;
  final String? reason;
  final String? username;
  final String? fullName;
  final String? verifiedAt;
  final String? tokenPrefix;
  final String? tokenExpiresAt;
}

class RecoveryQueue {
  const RecoveryQueue({
    required this.requests,
    required this.pending,
    required this.verified,
    required this.issued,
    required this.awaiting,
  });

  factory RecoveryQueue.fromJson(Map<String, dynamic> json) {
    final counts = asMap(json['counts']);
    return RecoveryQueue(
      requests: asList(json['requests'])
          .map((row) => RecoveryRequestRow.fromJson(asMap(row)))
          .toList(),
      pending: asInt(counts['pending']),
      verified: asInt(counts['verified']),
      issued: asInt(counts['issued']),
      awaiting: asInt(counts['awaiting']),
    );
  }

  final int pending;
  final int verified;
  final int issued;
  final int awaiting;
  final List<RecoveryRequestRow> requests;
}

class RecoveryApproval {
  const RecoveryApproval({
    required this.code,
    required this.codePrefix,
    required this.expiresAt,
    required this.username,
    required this.fullName,
  });

  factory RecoveryApproval.fromJson(Map<String, dynamic> json) =>
      RecoveryApproval(
        code: asString(json['code']),
        codePrefix: asString(json['code_prefix']),
        expiresAt: asString(json['expires_at']),
        username: asString(json['username']),
        fullName: asString(json['full_name']),
      );

  final String code;
  final String codePrefix;
  final String expiresAt;
  final String username;
  final String fullName;
}

// ---------------------------------------------------------------------------
// Finance
// ---------------------------------------------------------------------------

class InvoiceSummary {
  const InvoiceSummary({
    required this.id,
    required this.invoiceNumber,
    required this.studentId,
    required this.title,
    required this.totalAmount,
    required this.discountAmount,
    required this.paidAmount,
    required this.balance,
    required this.status,
    required this.dueDate,
    this.studentName,
    this.studentCode,
  });

  factory InvoiceSummary.fromJson(Map<String, dynamic> json) => InvoiceSummary(
        id: asInt(json['id']),
        invoiceNumber: asString(json['invoice_number']),
        studentId: asInt(json['student_id']),
        studentName: json['student_name'] == null
            ? null
            : asString(json['student_name']),
        studentCode: json['student_code'] == null
            ? null
            : asString(json['student_code']),
        title: asString(json['title']),
        totalAmount: asDoubleOrNull(json['total_amount']) ?? 0,
        discountAmount: asDoubleOrNull(json['discount_amount']) ?? 0,
        paidAmount: asDoubleOrNull(json['paid_amount']) ?? 0,
        balance: asDoubleOrNull(json['balance']) ?? 0,
        status: asString(json['status']),
        dueDate: asString(json['due_date']),
      );

  final int id;
  final String invoiceNumber;
  final int studentId;
  final String? studentName;
  final String? studentCode;
  final String title;
  final double totalAmount;
  final double discountAmount;
  final double paidAmount;
  final double balance;
  final String status;
  final String dueDate;
}

class InvoicePaymentLine {
  const InvoicePaymentLine({
    required this.id,
    required this.receiptNumber,
    required this.amount,
    required this.paymentDate,
    required this.paymentMethod,
    this.referenceNumber,
    this.notes,
    this.recordedBy,
  });

  factory InvoicePaymentLine.fromJson(Map<String, dynamic> json) =>
      InvoicePaymentLine(
        id: asInt(json['id']),
        receiptNumber: asString(json['receipt_number']),
        amount: asDoubleOrNull(json['amount']) ?? 0,
        paymentDate: asString(json['payment_date']),
        paymentMethod: asString(json['payment_method']),
        referenceNumber: json['reference_number'] == null
            ? null
            : asString(json['reference_number']),
        notes: json['notes'] == null ? null : asString(json['notes']),
        recordedBy:
            json['recorded_by'] == null ? null : asString(json['recorded_by']),
      );

  final int id;
  final String receiptNumber;
  final double amount;
  final String paymentDate;
  final String paymentMethod;
  final String? referenceNumber;
  final String? notes;
  final String? recordedBy;
}

class InvoiceWaiverLine {
  const InvoiceWaiverLine({
    required this.id,
    required this.amount,
    required this.reason,
    required this.status,
    required this.createdAt,
    this.requester,
    this.decider,
  });

  factory InvoiceWaiverLine.fromJson(Map<String, dynamic> json) =>
      InvoiceWaiverLine(
        id: asInt(json['id']),
        amount: asDoubleOrNull(json['amount']) ?? 0,
        reason: asString(json['reason']),
        status: asString(json['status']),
        createdAt: asString(json['created_at']),
        requester:
            json['requester'] == null ? null : asString(json['requester']),
        decider: json['decider'] == null ? null : asString(json['decider']),
      );

  final int id;
  final double amount;
  final String reason;
  final String status;
  final String createdAt;
  final String? requester;
  final String? decider;
}

class InvoiceSheet {
  const InvoiceSheet({
    required this.invoice,
    required this.payments,
    required this.waivers,
    required this.canManage,
    required this.canApproveWaivers,
  });

  factory InvoiceSheet.fromJson(Map<String, dynamic> json) => InvoiceSheet(
        invoice: InvoiceSummary.fromJson(asMap(json['invoice'])),
        payments: asList(json['payments'])
            .map((row) => InvoicePaymentLine.fromJson(asMap(row)))
            .toList(),
        waivers: asList(json['waivers'])
            .map((row) => InvoiceWaiverLine.fromJson(asMap(row)))
            .toList(),
        canManage: asBool(json['can_manage']),
        canApproveWaivers: asBool(json['can_approve_waivers']),
      );

  final InvoiceSummary invoice;
  final List<InvoicePaymentLine> payments;
  final List<InvoiceWaiverLine> waivers;
  final bool canManage;
  final bool canApproveWaivers;
}

class FinanceSummary {
  const FinanceSummary({
    required this.invoiceCount,
    required this.totalBilled,
    required this.totalCollected,
    required this.totalOutstanding,
    required this.pendingCount,
    required this.partialCount,
    required this.paidCount,
  });

  factory FinanceSummary.fromJson(Map<String, dynamic> json) => FinanceSummary(
        invoiceCount: asInt(json['invoice_count']),
        totalBilled: asDoubleOrNull(json['total_billed']) ?? 0,
        totalCollected: asDoubleOrNull(json['total_collected']) ?? 0,
        totalOutstanding: asDoubleOrNull(json['total_outstanding']) ?? 0,
        pendingCount: asInt(json['pending_count']),
        partialCount: asInt(json['partial_count']),
        paidCount: asInt(json['paid_count']),
      );

  final int invoiceCount;
  final double totalBilled;
  final double totalCollected;
  final double totalOutstanding;
  final int pendingCount;
  final int partialCount;
  final int paidCount;
}

class FamilyMember {
  const FamilyMember({
    required this.studentId,
    required this.fullName,
    required this.balance,
    required this.invoices,
  });

  factory FamilyMember.fromJson(Map<String, dynamic> json) => FamilyMember(
        studentId: asInt(json['student_id']),
        fullName: asString(json['full_name']),
        balance: asDoubleOrNull(json['balance']) ?? 0,
        invoices: asList(json['invoices'])
            .map((row) => InvoiceSummary.fromJson(asMap(row)))
            .toList(),
      );

  final int studentId;
  final String fullName;
  final double balance;
  final List<InvoiceSummary> invoices;
}

/// `GET /api/v1/finance`: either the staff books or the member's own family
/// balances. The mode is decided by the server from the account's grants.
class FinanceOverview {
  const FinanceOverview({
    required this.mode,
    this.yearLabel = '',
    this.summary,
    this.invoices = const [],
    this.members = const [],
    this.canManage = false,
  });

  factory FinanceOverview.fromJson(Map<String, dynamic> json) {
    final year = asMap(json['year']);
    return FinanceOverview(
      mode: asString(json['mode']),
      yearLabel: asString(year['label']),
      summary: json['summary'] == null
          ? null
          : FinanceSummary.fromJson(asMap(json['summary'])),
      invoices: asList(json['invoices'])
          .map((row) => InvoiceSummary.fromJson(asMap(row)))
          .toList(),
      members: asList(json['members'])
          .map((row) => FamilyMember.fromJson(asMap(row)))
          .toList(),
      canManage: asBool(json['can_manage']),
    );
  }

  final String mode;
  final String yearLabel;
  final FinanceSummary? summary;
  final List<InvoiceSummary> invoices;
  final List<FamilyMember> members;
  final bool canManage;
}
