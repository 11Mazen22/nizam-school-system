import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nizam_mobile/l10n/generated/app_localizations.dart';
import 'package:nizam_mobile/l10n/generated/app_localizations_en.dart';
import 'package:nizam_mobile/src/core/api_client.dart';
import 'package:nizam_mobile/src/core/errors.dart';
import 'package:nizam_mobile/src/core/providers.dart';
import 'package:nizam_mobile/src/core/session.dart';
import 'package:nizam_mobile/src/core/theme.dart';
import 'package:nizam_mobile/src/data/db.dart';
import 'package:nizam_mobile/src/data/office_models.dart';
import 'package:nizam_mobile/src/features/finance/finance_invoice_page.dart';
import 'package:nizam_mobile/src/features/finance/finance_page.dart';
import 'package:nizam_mobile/src/features/office/admission_sheet_page.dart';
import 'package:nizam_mobile/src/features/office/admissions_page.dart';
import 'package:nizam_mobile/src/features/office/recovery_page.dart';

import 'helpers.dart';

const _statuses = [
  'inquiry',
  'application',
  'review',
  'assessment',
  'decision',
  'offer',
  'enrolled',
  'waitlisted',
  'rejected',
];

Map<String, dynamic> applicationJson({String status = 'review'}) => {
      'id': 41,
      'application_number': 'APP-2027-0041',
      'applicant_name': 'Omar Khaled',
      'gender': 'm',
      'date_of_birth': '2016-04-12',
      'status': status,
      'grade_id': 2,
      'grade_name': 'Grade 1',
      'academic_year_label': '2026/2027',
      'guardian': {
        'name': 'Khaled Sami',
        'phone': '01000000000',
        'email': null,
        'relationship': 'father',
      },
      'assessment': {'date': null, 'score': null, 'notes': null},
      'decision': {'date': null, 'notes': null},
      'created_at': '2026-11-01 09:00:00',
    };

Map<String, dynamic> admissionsQueueBody() => {
      'ok': true,
      'applications': [applicationJson()],
      'counts': {
        'inquiry': 0,
        'application': 0,
        'review': 1,
        'assessment': 0,
        'decision': 0,
        'offer': 0,
        'enrolled': 0,
        'waitlisted': 0,
        'rejected': 0,
      },
      'statuses': _statuses,
      'can_manage': true,
    };

Map<String, dynamic> admissionSheetBody({bool decidable = true}) => {
      'ok': true,
      'application': applicationJson(),
      'documents': [
        {
          'kind': 'birth_certificate',
          'received': true,
          'received_on': '2026-11-05',
          'file_name': 'birth.pdf',
          'notes': null,
        },
        {
          'kind': 'report_card',
          'received': false,
          'received_on': null,
          'file_name': null,
          'notes': null,
        },
      ],
      'completeness': {
        'received': 1,
        'total': 2,
        'missing': ['report_card'],
      },
      'history': [
        {
          'from': null,
          'to': 'application',
          'note': null,
          'actor': 'Registrar',
          'created_at': '2026-11-01 09:10:00',
        },
      ],
      'decidable': decidable,
      'statuses': _statuses,
      'can_manage': true,
    };

Map<String, dynamic> invoiceJson({
  double paid = 0,
  String status = 'pending',
}) =>
    {
      'id': 77,
      'invoice_number': 'INV-2027-0077',
      'student_id': 5,
      'student_name': 'Yara Hassan',
      'student_code': 'S-005',
      'title': 'Term 1 tuition',
      'total_amount': 500.0,
      'discount_amount': 0.0,
      'paid_amount': paid,
      'balance': 500.0 - paid,
      'status': status,
      'due_date': '2026-12-31',
    };

Map<String, dynamic> invoiceSheetBody() => {
      'ok': true,
      'invoice': invoiceJson(),
      'payments': [],
      'waivers': [],
      'can_manage': true,
      'can_approve_waivers': false,
    };

Map<String, dynamic> financeStaffBody() => {
      'ok': true,
      'mode': 'staff',
      'year': {'id': 1, 'label': '2026/2027'},
      'summary': {
        'invoice_count': 1,
        'total_billed': 500.0,
        'total_collected': 0.0,
        'total_outstanding': 500.0,
        'pending_count': 1,
        'partial_count': 0,
        'paid_count': 0,
      },
      'invoices': [invoiceJson()],
      'can_manage': true,
    };

Map<String, dynamic> financeFamilyBody() => {
      'ok': true,
      'mode': 'family',
      'year': {'id': 1, 'label': '2026/2027'},
      'members': [
        {
          'student_id': 5,
          'full_name': 'Yara Hassan',
          'balance': 500.0,
          'invoices': [invoiceJson()],
        },
      ],
    };

Map<String, dynamic> recoveryQueueBody() => {
      'ok': true,
      'requests': [
        {
          'id': 12,
          'reference': 'RCOV-000012',
          'status': 'verified',
          'effective_status': 'verified',
          'claimed_identifier': 'yara.h',
          'requester_name': 'Yara Hassan',
          'contact_note': 'Called the office',
          'reason': 'Lost phone',
          'requested_at': '2026-12-04 10:00:00',
          'username': null,
          'full_name': null,
          'verified_at': '2026-12-04 11:00:00',
          'verified_by_me': false,
          'approvable_by_me': true,
          'token_prefix': null,
          'token_expires_at': null,
        },
      ],
      'counts': {'pending': 0, 'verified': 1, 'issued': 0, 'awaiting': 0},
    };

Map<String, dynamic> approvalBody() => {
      'ok': true,
      'code': 'ABCD-EFGH-IJKL',
      'code_prefix': 'ABCD',
      'expires_at': '2026-12-06 11:00:00',
      'username': 'yara.h',
      'full_name': 'Yara Hassan',
    };

void main() {
  late NizamDb db;
  late FakeApi api;
  late SessionStore session;
  final l10n = AppLocalizationsEn();

  Future<void> signIn(List<String> permissions) async {
    session = await signedInSession(permissions: permissions);
  }

  setUp(() async {
    db = openTestDb();
    api = FakeApi();
  });

  tearDown(() async {
    await db.close();
  });

  Widget wrap(Widget child) => ProviderScope(
        overrides: [
          sessionStoreProvider.overrideWithValue(session),
          dbProvider.overrideWithValue(db),
          apiProvider.overrideWithValue(api),
        ],
        child: MaterialApp(
          theme: NizamTheme.light(),
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: child,
        ),
      );

  testWidgets('admissions queue renders stage counts in the UI language',
      (tester) async {
    await signIn(const ['admissions.view']);
    api.on('/api/v1/admissions', [admissionsQueueBody()]);
    await tester.pumpWidget(wrap(const AdmissionsPage()));
    await tester.pumpAndSettle();

    expect(find.text('Omar Khaled'), findsOneWidget);
    expect(
        find.text('${l10n.stageReview} · 1'), findsOneWidget);
    expect(api.calls.single.query?['locale'], 'en');
  });

  testWidgets('without admissions.view the queue refuses to guess',
      (tester) async {
    await signIn(const ['attendance.view']);
    await tester.pumpWidget(wrap(const AdmissionsPage()));
    await tester.pumpAndSettle();

    expect(find.text(l10n.admissionsNeedsPermission), findsOneWidget);
    expect(api.calls, isEmpty);
  });

  testWidgets('an offer on an incomplete file is refused by the school rule',
      (tester) async {
    await signIn(const ['admissions.view', 'admissions.manage']);
    api.on('/api/v1/admissions/41', [admissionSheetBody()]);
    api.on('/api/v1/admissions/41/decision', [ApiFailure('received', 409)]);
    await tester.pumpWidget(wrap(const AdmissionSheetPage(applicationId: 41)));
    await tester.pumpAndSettle();

    expect(find.text(l10n.admissionsDocsProgress(1, 2)), findsOneWidget);

    await tester.ensureVisible(find.text(l10n.admissionsDecideOffer));
    await tester.pumpAndSettle();
    await tester.tap(find.text(l10n.admissionsDecideOffer));
    await tester.pumpAndSettle();
    await tester.tap(find.text(l10n.save));
    await tester.pumpAndSettle();

    final post = api.calls.where((c) => c.method == 'POST').single;
    expect(post.path, '/api/v1/admissions/41/decision');
    expect((post.body as Map)['decision'], 'offer');
    expect(find.text(l10n.admissionsOfferNeedsDocs), findsOneWidget);
  });

  testWidgets('a verified recovery request delivers a one-time code on approve',
      (tester) async {
    await signIn(const ['users.manage']);
    api.on('/api/v1/recovery-queue', [recoveryQueueBody()]);
    api.on('/api/v1/recovery-queue/12/approve', [approvalBody()]);
    await tester.pumpWidget(wrap(const RecoveryQueuePage()));
    await tester.pumpAndSettle();

    expect(find.text('Yara Hassan'), findsOneWidget);

    await tester.tap(find.text(l10n.recoveryApprove));
    await tester.pumpAndSettle();
    await tester.tap(find.text(l10n.recoveryApprove).last);
    await tester.pumpAndSettle();

    final post = api.calls.where((c) => c.method == 'POST').single;
    expect(post.path, '/api/v1/recovery-queue/12/approve');
    expect(find.text('ABCD-EFGH-IJKL'), findsOneWidget);
    expect(find.text(l10n.recoveryCodeWarning), findsOneWidget);

    await tester.tap(find.text(l10n.recoveryDone));
    await tester.pumpAndSettle();
  });

  testWidgets('staff finance shows the year books', (tester) async {
    await signIn(const ['finance.view']);
    api.on('/api/v1/finance', [financeStaffBody()]);
    await tester.pumpWidget(wrap(const FinancePage()));
    await tester.pumpAndSettle();

    expect(find.text(l10n.financeOutstanding), findsOneWidget);
    expect(find.text('500.00'), findsWidgets);
    expect(find.text('Term 1 tuition'), findsOneWidget);
  });

  testWidgets('family finance shows only the member balances the server sent',
      (tester) async {
    await signIn(const []);
    api.on('/api/v1/finance', [financeFamilyBody()]);
    await tester.pumpWidget(wrap(const FinancePage()));
    await tester.pumpAndSettle();

    expect(find.text('Yara Hassan'), findsOneWidget);
    expect(find.text(l10n.financeFamilyBalance), findsOneWidget);
    expect(find.text(l10n.financeFamilyPayAtSchool), findsOneWidget);
  });

  testWidgets('the invoice sheet records a receipt through the books',
      (tester) async {
    await signIn(const ['finance.view', 'finance.manage']);
    api.on('/api/v1/finance/invoices/77', [invoiceSheetBody()]);
    api.on('/api/v1/finance/invoices/77/payments', [
      {
        'ok': true,
        'receipt_number': 'REC-2026-1042',
        'invoice': invoiceJson(paid: 150, status: 'partial'),
      },
    ]);
    await tester.pumpWidget(wrap(const FinanceInvoicePage(invoiceId: 77)));
    await tester.pumpAndSettle();

    expect(find.text('500.00'), findsWidgets);

    await tester.tap(find.text(l10n.financeRecordPayment));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).first, '150');
    await tester.tap(find.text(l10n.save).last);
    await tester.pumpAndSettle();

    final post = api.calls.where((c) => c.method == 'POST').single;
    expect(post.path, '/api/v1/finance/invoices/77/payments');
    final body = post.body as Map;
    expect(body['amount'], '150.00');
    expect(body['payment_method'], 'cash');
    expect(RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(body['payment_date']),
        isTrue);
    expect(find.text(l10n.financePaymentSaved('REC-2026-1042')),
        findsOneWidget);
  });

  testWidgets('a payment above the balance never reaches the server',
      (tester) async {
    await signIn(const ['finance.view', 'finance.manage']);
    api.on('/api/v1/finance/invoices/77', [invoiceSheetBody()]);
    await tester.pumpWidget(wrap(const FinanceInvoicePage(invoiceId: 77)));
    await tester.pumpAndSettle();

    await tester.tap(find.text(l10n.financeRecordPayment));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).first, '800');
    await tester.tap(find.text(l10n.save).last);
    await tester.pumpAndSettle();

    expect(find.text(l10n.financeExceeds), findsOneWidget);
    expect(api.calls.where((c) => c.method == 'POST'), isEmpty);
  });

  test('the office contracts keep the server vocabulary', () {
    final sheet = AdmissionSheet.fromJson(admissionSheetBody());
    expect(sheet.completeness, 0.5);
    expect(sheet.decidable, isTrue);
    expect(sheet.missingDocuments.single, 'report_card');

    final invoice = InvoiceSheet.fromJson(invoiceSheetBody());
    expect(invoice.invoice.balance, 500);
    expect(invoice.canManage, isTrue);

    final queue = RecoveryQueue.fromJson(recoveryQueueBody());
    expect(queue.verified, 1);
    expect(queue.requests.single.approvableByMe, isTrue);
  });

  test('server refusals map to the honest message', () {
    expect(describeErrorCode(l10n, 'received'), l10n.admissionsOfferNeedsDocs);
    expect(describeErrorCode(l10n, 'payment_exceeds_balance'),
        l10n.financeExceeds);
    expect(describeErrorCode(l10n, 'invoice_already_paid'),
        l10n.financeSettled);
    expect(describeErrorCode(l10n, 'needs_independent_approver'),
        l10n.recoveryNeedsIndependent);
    expect(describeErrorCode(l10n, 'module_disabled'), l10n.errModuleDisabled);
  });
}
