// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for English (`en`).
class AppLocalizationsEn extends AppLocalizations {
  AppLocalizationsEn([String locale = 'en']) : super(locale);

  @override
  String get appName => 'Nizam';

  @override
  String get cancel => 'Cancel';

  @override
  String get save => 'Save';

  @override
  String get close => 'Close';

  @override
  String get retry => 'Retry';

  @override
  String get copy => 'Copy';

  @override
  String get copied => 'Copied to clipboard';

  @override
  String get loading => 'Loading…';

  @override
  String get errorGeneric => 'Something went wrong. Please try again.';

  @override
  String get offline => 'Offline';

  @override
  String get online => 'Online';

  @override
  String get confirm => 'Confirm';

  @override
  String get done => 'Done';

  @override
  String get refresh => 'Refresh';

  @override
  String get never => 'Never';

  @override
  String get signIn => 'Sign in';

  @override
  String get username => 'Username';

  @override
  String get password => 'Password';

  @override
  String get signOut => 'Sign out';

  @override
  String get signOutConfirm => 'Sign out and revoke this device\'s token?';

  @override
  String get mfaCode => 'Authenticator code';

  @override
  String get mfaRequired =>
      'Enter the 6-digit code from your authenticator app.';

  @override
  String get errInvalid => 'Wrong username or password.';

  @override
  String get errLocked =>
      'This account is temporarily locked after too many attempts. Try again later.';

  @override
  String get errThrottled =>
      'Too many attempts from this network. Please wait a moment.';

  @override
  String get errPending =>
      'This account is not activated yet. Use the activation code from your slip.';

  @override
  String get errPasswordChangeRequired =>
      'A password change is required. Sign in on the school website to set a new password, then return to the app.';

  @override
  String get errDeviceRevoked =>
      'This device was revoked. Sign in again to register a new device.';

  @override
  String get errGatewayMode =>
      'The school gateway cannot sign in new devices. Connect to the cloud service to register.';

  @override
  String get errNetwork =>
      'No connection to the server. Check the address in Settings.';

  @override
  String get errSessionExpired =>
      'Your session ended (password change or revoked device). Sign in again.';

  @override
  String get errNotFound => 'Not found.';

  @override
  String get errForbidden => 'You do not have permission for this action.';

  @override
  String get activationTitle => 'Activate your account';

  @override
  String get activationIntro =>
      'Enter the activation code printed on your account slip, then choose your own password.';

  @override
  String get activationCode => 'Activation code';

  @override
  String get newPassword => 'New password';

  @override
  String get confirmPassword => 'Confirm password';

  @override
  String get activateButton => 'Activate';

  @override
  String get haveCode => 'Have an activation code?';

  @override
  String get backToSignIn => 'Back to sign in';

  @override
  String get activationInvalid => 'This activation code is not valid.';

  @override
  String get activationExpired =>
      'This activation code has expired. Ask the office for a new slip.';

  @override
  String get activationThrottled =>
      'Too many attempts. Please wait before trying again.';

  @override
  String get activationInactive =>
      'This account is not active. Contact the school office.';

  @override
  String get activationUnavailable =>
      'Activation is temporarily unavailable. Try again later.';

  @override
  String get policyRequired => 'Enter a password.';

  @override
  String policyTooShort(int min) {
    return 'Use at least $min characters.';
  }

  @override
  String policyTooLong(int max) {
    return 'Use at most $max characters.';
  }

  @override
  String get policyMismatch => 'The passwords do not match.';

  @override
  String get policyCommon =>
      'This password is too common. Choose a longer, unique phrase.';

  @override
  String get policyIdentity =>
      'The password must not contain your name or username.';

  @override
  String get policyReused =>
      'The new password must be different from the current one.';

  @override
  String get policyWeak =>
      'Avoid a single repeated character or a simple sequence.';

  @override
  String get passwordHint =>
      'A long phrase is best — at least 12 characters, no forced symbols.';

  @override
  String get recoveryCodesTitle => 'Your recovery codes';

  @override
  String get recoveryCodesOnce =>
      'Store these codes somewhere safe now. They are shown only once and each works a single time.';

  @override
  String get navHome => 'Home';

  @override
  String get navMissions => 'Missions';

  @override
  String get navNotifications => 'Alerts';

  @override
  String get navSync => 'Sync';

  @override
  String get navSecurity => 'Security';

  @override
  String get settings => 'Settings';

  @override
  String get workspaceTitle => 'Workspace';

  @override
  String get kindStudent => 'Student';

  @override
  String get kindTeacher => 'Teacher';

  @override
  String get kindGuardian => 'Guardian';

  @override
  String get kindStaff => 'School';

  @override
  String get attendanceRate => 'Attendance';

  @override
  String get homeworkPending => 'Homework pending';

  @override
  String get activeProjects => 'Active projects';

  @override
  String get assessmentsAverage => 'Assessments avg.';

  @override
  String get examAverage => 'Exams avg.';

  @override
  String get classesCount => 'Classes';

  @override
  String get learners => 'Learners';

  @override
  String get periodsPerWeek => 'Periods / week';

  @override
  String get reviewsPending => 'Reviews pending';

  @override
  String get supportPlans => 'Support plans';

  @override
  String get todayTimetable => 'Today\'s timetable';

  @override
  String get noTimetableToday => 'No periods scheduled today.';

  @override
  String get upcoming => 'Coming up';

  @override
  String get noUpcoming => 'Nothing scheduled soon.';

  @override
  String get recentAttendance => 'Recent attendance';

  @override
  String get children => 'Children';

  @override
  String get noChildren => 'No verified children are linked to this account.';

  @override
  String get balance => 'Balance';

  @override
  String get students => 'Students';

  @override
  String get teachers => 'Teachers';

  @override
  String get subjects => 'Subjects';

  @override
  String get noActiveYear => 'No active academic year.';

  @override
  String workspaceCached(String when) {
    return 'Showing cached data from $when';
  }

  @override
  String get workspaceUnavailable =>
      'This workspace needs a connection the first time.';

  @override
  String get notificationsTitle => 'Notifications';

  @override
  String get markAllRead => 'Mark all read';

  @override
  String get noNotifications => 'No notifications yet.';

  @override
  String unreadCount(int count) {
    return '$count unread';
  }

  @override
  String get syncTitle => 'Sync center';

  @override
  String get syncNow => 'Sync now';

  @override
  String get lastPull => 'Last pull';

  @override
  String get lastPush => 'Last push';

  @override
  String get serverSequence => 'Server sequence';

  @override
  String get origin => 'Answering installation';

  @override
  String get originCloud => 'Cloud';

  @override
  String get originGateway => 'School gateway';

  @override
  String get outbox => 'Operations';

  @override
  String get statusQueued => 'Queued';

  @override
  String get statusAccepted => 'Accepted';

  @override
  String get statusRejected => 'Rejected';

  @override
  String get statusConflicted => 'Conflicted';

  @override
  String get statusPendingReview => 'Pending review';

  @override
  String get noOperations => 'No queued or recent operations.';

  @override
  String get actionAttendance => 'Attendance record';

  @override
  String get actionHomework => 'Homework';

  @override
  String get actionAnnouncement => 'Announcement';

  @override
  String get actionNotificationRead => 'Notification read';

  @override
  String get queuedHint =>
      'Queued work is stored on this device and is NOT official until the server accepts it.';

  @override
  String get resolve => 'Resolve';

  @override
  String get acceptLocal => 'Apply my version';

  @override
  String get acceptServer => 'Keep server version';

  @override
  String get resolveHint =>
      'A conflicted operation needs a decision by a member with settings permission.';

  @override
  String get leaseExpires => 'Offline lease expires';

  @override
  String get leaseExpired =>
      'The offline lease has expired. Reconnect to renew it.';

  @override
  String get takeAttendance => 'Take attendance';

  @override
  String get attendanceTitle => 'Attendance';

  @override
  String get selectClass => 'Class';

  @override
  String get selectDate => 'Date';

  @override
  String get present => 'Present';

  @override
  String get late => 'Late';

  @override
  String get absent => 'Absent';

  @override
  String get excused => 'Excused';

  @override
  String get notesOptional => 'Notes (optional)';

  @override
  String get queueAttendance => 'Queue attendance';

  @override
  String get attendanceQueued =>
      'Attendance queued on this device. It becomes official when the server accepts it.';

  @override
  String get attendanceNeedsPermission =>
      'Your current permissions do not allow recording attendance.';

  @override
  String get securityTitle => 'Security & recovery';

  @override
  String get recoveryCodes => 'Recovery codes';

  @override
  String activeCodes(int count, int size) {
    return '$count of $size codes remaining';
  }

  @override
  String get generateCodes => 'Generate new codes';

  @override
  String get generateCodesHint =>
      'Generating replaces the previous set. You will need your current password.';

  @override
  String get currentPassword => 'Current password';

  @override
  String get changePassword => 'Change password';

  @override
  String get passwordChanged =>
      'Password changed. Other devices were signed out; this device stays signed in.';

  @override
  String get devices => 'Devices';

  @override
  String get currentDevice => 'This device';

  @override
  String get revokeDevice => 'Revoke';

  @override
  String get revokeConfirm =>
      'Revoke this device? Its offline lease and token stop working immediately.';

  @override
  String get deviceRevoked => 'Device revoked.';

  @override
  String get mfaEnabled => 'Two-factor authentication is on.';

  @override
  String get mfaDisabled =>
      'Two-factor authentication is off. Manage it on the school website.';

  @override
  String get securityEvents => 'Recent security activity';

  @override
  String get noEvents => 'No recent security activity.';

  @override
  String get codesUnavailable => 'Recovery codes are temporarily unavailable.';

  @override
  String get serverUrl => 'Server address';

  @override
  String get serverUrlHint =>
      'The school\'s Nizam address, e.g. https://nizam.example.com';

  @override
  String get invalidUrl => 'Enter a valid http(s) address.';

  @override
  String get language => 'Language';

  @override
  String get languageAuto => 'Device language';

  @override
  String get english => 'English';

  @override
  String get arabic => 'العربية';

  @override
  String get saved => 'Saved';

  @override
  String get connectionSection => 'Connection';

  @override
  String get aboutSection => 'About';

  @override
  String version(String value) {
    return 'Version $value';
  }

  @override
  String signedInAs(String name) {
    return 'Signed in as $name';
  }

  @override
  String get missionsTitle => 'My missions';

  @override
  String get missionsSubtitle =>
      'Everything that needs you now, drawn from your live school records.';

  @override
  String get missionsOpen => 'Open';

  @override
  String get missionsOverdue => 'Overdue';

  @override
  String get missionsHigh => 'High priority';

  @override
  String get missionsDueSoon => 'Due soon';

  @override
  String get missionsSectionOverdue => 'Requires attention now';

  @override
  String get missionsSectionDueSoon => 'Due soon';

  @override
  String get missionsSectionOther => 'Other open work';

  @override
  String get missionsEmpty => 'Nothing needs you right now';

  @override
  String get missionsEmptyHint =>
      'When work is assigned, published or becomes due, it appears here.';

  @override
  String get missionsPartialTitle => 'Some lists could not be loaded';

  @override
  String missionsPartialBody(String sources) {
    return 'These sources are unavailable right now: $sources. The counts above are incomplete.';
  }

  @override
  String missionsCachedAt(String date) {
    return 'Showing the last saved list from $date.';
  }

  @override
  String missionsDueOn(String date) {
    return 'Due $date';
  }

  @override
  String missionsForYouAs(String role) {
    return 'For you as $role';
  }

  @override
  String get missionsPriorityCritical => 'Critical';

  @override
  String get missionsPriorityHigh => 'High priority';

  @override
  String get missionsPriorityNormal => 'Normal';

  @override
  String get missionsStatusOverdue => 'Overdue';

  @override
  String get missionsStatusDueSoon => 'Due soon';

  @override
  String get missionsStatusUpcoming => 'Scheduled';

  @override
  String get missionsStatusActionRequired => 'Action required';

  @override
  String get missionsRoleStudent => 'Student';

  @override
  String get missionsRoleTeacher => 'Teacher';

  @override
  String get missionsRoleGuardian => 'Guardian';

  @override
  String get missionsRoleAdministrator => 'Administration';

  @override
  String get missionsRoleFinance => 'Finance';

  @override
  String get missionsSourceHomework => 'Homework';

  @override
  String get missionsSourceAttendance => 'Attendance';

  @override
  String get missionsSourceRecovery => 'Account recovery';

  @override
  String get missionsSourceAdmissions => 'Admissions';

  @override
  String get missionsSourceHr => 'Staff leave';

  @override
  String get missionsSourceFinance => 'Finance';

  @override
  String get missionsOnWebOnly =>
      'This task is completed in the school web portal on a larger screen.';

  @override
  String get reviewTitle => 'Homework review';

  @override
  String get reviewOpenQueue => 'Review homework';

  @override
  String get reviewNeedsPermission => 'Your account does not review homework.';

  @override
  String get reviewQueueEmpty => 'Nothing is waiting for review';

  @override
  String get reviewQueueEmptyHint =>
      'Published homework with learners still unreviewed appears here.';

  @override
  String reviewCachedAt(String date) {
    return 'Showing the last saved queue from $date.';
  }

  @override
  String reviewUnreviewed(int count) {
    return '$count unreviewed';
  }

  @override
  String reviewProgress(int done, int total) {
    return '$done of $total recorded';
  }

  @override
  String reviewOverdue(int days) {
    return '$days days overdue';
  }

  @override
  String get reviewSheetTitle => 'Review sheet';

  @override
  String get reviewNotReviewable =>
      'This homework is still a draft, so it cannot be reviewed.';

  @override
  String reviewReviewedProgress(int done, int total) {
    return '$done of $total learners reviewed';
  }

  @override
  String get reviewStatus => 'Outcome';

  @override
  String get reviewStatusPending => 'Not reviewed';

  @override
  String get reviewStatusSubmitted => 'Submitted';

  @override
  String get reviewStatusLate => 'Late';

  @override
  String get reviewStatusMissing => 'Missing';

  @override
  String get reviewStatusExcused => 'Excused';

  @override
  String reviewScore(String max) {
    return 'Score out of $max';
  }

  @override
  String get reviewFeedback => 'Feedback';

  @override
  String get reviewSave => 'Save review';

  @override
  String get reviewSaved => 'Review saved';

  @override
  String get reviewSaveOffline =>
      'Reviewing needs a connection. Nothing was saved.';

  @override
  String reviewScoreRange(String max) {
    return 'Score must be between 0 and $max.';
  }

  @override
  String get officeAdmissions => 'Admissions office';

  @override
  String get officeRecovery => 'Recovery requests';

  @override
  String get officeFinance => 'Finance';

  @override
  String get officeMyBalance => 'My balance';

  @override
  String get officeSectionTitle => 'Office work';

  @override
  String get filterAll => 'All';

  @override
  String queueCachedAt(String date) {
    return 'Showing the last saved view from $date.';
  }

  @override
  String get admissionsNeedsPermission =>
      'Your account does not handle admissions.';

  @override
  String get admissionsQueueEmpty => 'No applications in this stage.';

  @override
  String admissionsApplication(String number) {
    return 'Application $number';
  }

  @override
  String admissionsDocsProgress(int received, int total) {
    return '$received of $total documents';
  }

  @override
  String get admissionsDecisionReady => 'A decision can be recorded.';

  @override
  String get admissionsDecide => 'Record decision';

  @override
  String get admissionsMoveStage => 'Move stage';

  @override
  String get admissionsMoveStageTitle => 'Move to stage';

  @override
  String get admissionsNoteHint => 'Note (optional)';

  @override
  String get admissionsStageUpdated => 'Stage updated.';

  @override
  String get admissionsDecisionTitle => 'Record the decision';

  @override
  String get admissionsDecisionSaved => 'Decision recorded.';

  @override
  String get admissionsOfferNeedsDocs =>
      'An offer needs every document received first.';

  @override
  String get admissionsWriteOffline =>
      'This action needs a connection. Nothing was saved.';

  @override
  String get admissionsReadOnly => 'You can read this file but not act on it.';

  @override
  String get admissionsGuardian => 'Guardian';

  @override
  String get admissionsChecklist => 'Document checklist';

  @override
  String get admissionsTrail => 'Trail';

  @override
  String get admissionsReceived => 'Received';

  @override
  String get admissionsOutstanding => 'Outstanding';

  @override
  String get admissionsDob => 'Date of birth';

  @override
  String get admissionsGenderM => 'Male';

  @override
  String get admissionsGenderF => 'Female';

  @override
  String get admissionsAssessment => 'Assessment';

  @override
  String get admissionsDecision => 'Decision';

  @override
  String get admissionsDecideOffer => 'Offer a place';

  @override
  String get admissionsDecideWaitlist => 'Waitlist';

  @override
  String get admissionsDecideReject => 'Reject';

  @override
  String get stageInquiry => 'Inquiry';

  @override
  String get stageApplication => 'Application';

  @override
  String get stageReview => 'Review';

  @override
  String get stageAssessment => 'Assessment';

  @override
  String get stageDecision => 'Decision';

  @override
  String get stageOffer => 'Offer';

  @override
  String get stageEnrolled => 'Enrolled';

  @override
  String get stageWaitlisted => 'Waitlisted';

  @override
  String get stageRejected => 'Rejected';

  @override
  String get recoveryNeedsPermission =>
      'Your account does not review account recovery.';

  @override
  String get recoveryEmpty => 'No open recovery requests.';

  @override
  String get recoveryOffline =>
      'Recovery review is online-only. Reconnect to continue.';

  @override
  String get recoveryStatusPending => 'Pending';

  @override
  String get recoveryStatusVerified => 'Verified';

  @override
  String get recoveryStatusApproved => 'Approved';

  @override
  String get recoveryStatusRejected => 'Rejected';

  @override
  String get recoveryStatusRedeemed => 'Redeemed';

  @override
  String get recoveryStatusExpired => 'Expired';

  @override
  String get recoveryStatusCancelled => 'Cancelled';

  @override
  String recoveryRequestedAt(String date) {
    return 'Requested $date';
  }

  @override
  String get recoveryClaimed => 'Claimed identifier';

  @override
  String get recoveryVerifiedByYou =>
      'You verified this request; a different officer must approve it.';

  @override
  String get recoveryNeedsIndependent =>
      'Another officer must approve this request.';

  @override
  String get recoveryStateChanged =>
      'This request has moved on. Refresh the queue.';

  @override
  String get recoveryVerify => 'Verify identity';

  @override
  String get recoveryVerifyTitle => 'Verify the requester';

  @override
  String get recoveryUsername => 'Account username (optional)';

  @override
  String get recoveryNote => 'Officer note (optional)';

  @override
  String get recoveryVerifiedSaved => 'Identity verified.';

  @override
  String get recoveryApprove => 'Approve and issue code';

  @override
  String get recoveryApproveTitle => 'Approve recovery';

  @override
  String recoveryApproveBody(String name) {
    return 'A single-use code will be issued to $name. Hand it over in person.';
  }

  @override
  String get recoveryReject => 'Reject';

  @override
  String get recoveryRejectTitle => 'Reject request';

  @override
  String get recoveryReason => 'Reason';

  @override
  String get recoveryReasonRequired => 'A reason is required.';

  @override
  String get recoveryRejectedSaved => 'Request rejected.';

  @override
  String get recoveryCodeTitle => 'One-time recovery code';

  @override
  String get recoveryCodeWarning =>
      'Show it to the member now. It cannot be retrieved later.';

  @override
  String recoveryCodeExpires(String date) {
    return 'Valid until $date';
  }

  @override
  String get recoveryCopy => 'Copy code';

  @override
  String get recoveryCopied => 'Code copied.';

  @override
  String get recoveryDone => 'Done';

  @override
  String get recoveryActionOffline =>
      'This needs a connection. Nothing was sent.';

  @override
  String get financeNeedsPermission =>
      'Your account does not have finance access.';

  @override
  String get financeBilled => 'Billed';

  @override
  String get financeCollected => 'Collected';

  @override
  String get financeOutstanding => 'Outstanding';

  @override
  String get financeOpenRegister => 'Invoice register';

  @override
  String get financeInvoicesTitle => 'Invoices';

  @override
  String get financeNoInvoices => 'No invoices found.';

  @override
  String get invoiceStatusPending => 'Pending';

  @override
  String get invoiceStatusPartial => 'Partial';

  @override
  String get invoiceStatusPaid => 'Paid';

  @override
  String get invoiceStatusCancelled => 'Cancelled';

  @override
  String financeDue(String date) {
    return 'Due $date';
  }

  @override
  String get financeBalance => 'Balance';

  @override
  String get financeTotal => 'Total';

  @override
  String get financeDiscount => 'Discount';

  @override
  String get financePaidAmount => 'Paid';

  @override
  String get financeFamilyBalance => 'Outstanding balance';

  @override
  String get financeFamilyPayAtSchool =>
      'Payments are recorded by the school office.';

  @override
  String get financeDetailTitle => 'Invoice';

  @override
  String get financePaymentsTitle => 'Receipts';

  @override
  String get financeNoPayments => 'No payments recorded yet.';

  @override
  String get financeWaiversTitle => 'Waivers';

  @override
  String get financeRecordPayment => 'Record payment';

  @override
  String get financeAmount => 'Amount';

  @override
  String get financeMethod => 'Method';

  @override
  String get financeMethodCash => 'Cash';

  @override
  String get financeMethodBank => 'Bank transfer';

  @override
  String get financeMethodCard => 'Card';

  @override
  String get financeMethodCheque => 'Cheque';

  @override
  String get financeDate => 'Payment date';

  @override
  String get financeReference => 'Reference (optional)';

  @override
  String get financeNotes => 'Notes (optional)';

  @override
  String get financeInvalidAmount => 'Enter an amount greater than zero.';

  @override
  String financePaymentSaved(String receipt) {
    return 'Payment recorded: $receipt';
  }

  @override
  String get financePaymentOffline =>
      'Recording a payment needs a connection. Nothing was saved.';

  @override
  String get financeExceeds => 'Amount exceeds the outstanding balance.';

  @override
  String get financeSettled => 'This invoice is already settled.';

  @override
  String get financeCancelled => 'This invoice is cancelled.';

  @override
  String get financePeriodLocked => 'The accounting period is closed.';

  @override
  String get financeStudent => 'Student';

  @override
  String financeInvoiceCount(int count) {
    return '$count invoices';
  }

  @override
  String get errModuleDisabled => 'This module is turned off for your school.';
}
