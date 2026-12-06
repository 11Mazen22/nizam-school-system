import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/intl.dart' as intl;

import 'app_localizations_ar.dart';
import 'app_localizations_en.dart';

// ignore_for_file: type=lint

/// Callers can lookup localized strings with an instance of AppLocalizations
/// returned by `AppLocalizations.of(context)`.
///
/// Applications need to include `AppLocalizations.delegate()` in their app's
/// `localizationDelegates` list, and the locales they support in the app's
/// `supportedLocales` list. For example:
///
/// ```dart
/// import 'generated/app_localizations.dart';
///
/// return MaterialApp(
///   localizationsDelegates: AppLocalizations.localizationsDelegates,
///   supportedLocales: AppLocalizations.supportedLocales,
///   home: MyApplicationHome(),
/// );
/// ```
///
/// ## Update pubspec.yaml
///
/// Please make sure to update your pubspec.yaml to include the following
/// packages:
///
/// ```yaml
/// dependencies:
///   # Internationalization support.
///   flutter_localizations:
///     sdk: flutter
///   intl: any # Use the pinned version from flutter_localizations
///
///   # Rest of dependencies
/// ```
///
/// ## iOS Applications
///
/// iOS applications define key application metadata, including supported
/// locales, in an Info.plist file that is built into the application bundle.
/// To configure the locales supported by your app, you’ll need to edit this
/// file.
///
/// First, open your project’s ios/Runner.xcworkspace Xcode workspace file.
/// Then, in the Project Navigator, open the Info.plist file under the Runner
/// project’s Runner folder.
///
/// Next, select the Information Property List item, select Add Item from the
/// Editor menu, then select Localizations from the pop-up menu.
///
/// Select and expand the newly-created Localizations item then, for each
/// locale your application supports, add a new item and select the locale
/// you wish to add from the pop-up menu in the Value field. This list should
/// be consistent with the languages listed in the AppLocalizations.supportedLocales
/// property.
abstract class AppLocalizations {
  AppLocalizations(String locale)
    : localeName = intl.Intl.canonicalizedLocale(locale.toString());

  final String localeName;

  static AppLocalizations of(BuildContext context) {
    return Localizations.of<AppLocalizations>(context, AppLocalizations)!;
  }

  static const LocalizationsDelegate<AppLocalizations> delegate =
      _AppLocalizationsDelegate();

  /// A list of this localizations delegate along with the default localizations
  /// delegates.
  ///
  /// Returns a list of localizations delegates containing this delegate along with
  /// GlobalMaterialLocalizations.delegate, GlobalCupertinoLocalizations.delegate,
  /// and GlobalWidgetsLocalizations.delegate.
  ///
  /// Additional delegates can be added by appending to this list in
  /// MaterialApp. This list does not have to be used at all if a custom list
  /// of delegates is preferred or required.
  static const List<LocalizationsDelegate<dynamic>> localizationsDelegates =
      <LocalizationsDelegate<dynamic>>[
        delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
      ];

  /// A list of this localizations delegate's supported locales.
  static const List<Locale> supportedLocales = <Locale>[
    Locale('ar'),
    Locale('en'),
  ];

  /// No description provided for @appName.
  ///
  /// In en, this message translates to:
  /// **'Nizam'**
  String get appName;

  /// No description provided for @cancel.
  ///
  /// In en, this message translates to:
  /// **'Cancel'**
  String get cancel;

  /// No description provided for @save.
  ///
  /// In en, this message translates to:
  /// **'Save'**
  String get save;

  /// No description provided for @close.
  ///
  /// In en, this message translates to:
  /// **'Close'**
  String get close;

  /// No description provided for @retry.
  ///
  /// In en, this message translates to:
  /// **'Retry'**
  String get retry;

  /// No description provided for @copy.
  ///
  /// In en, this message translates to:
  /// **'Copy'**
  String get copy;

  /// No description provided for @copied.
  ///
  /// In en, this message translates to:
  /// **'Copied to clipboard'**
  String get copied;

  /// No description provided for @loading.
  ///
  /// In en, this message translates to:
  /// **'Loading…'**
  String get loading;

  /// No description provided for @errorGeneric.
  ///
  /// In en, this message translates to:
  /// **'Something went wrong. Please try again.'**
  String get errorGeneric;

  /// No description provided for @offline.
  ///
  /// In en, this message translates to:
  /// **'Offline'**
  String get offline;

  /// No description provided for @online.
  ///
  /// In en, this message translates to:
  /// **'Online'**
  String get online;

  /// No description provided for @confirm.
  ///
  /// In en, this message translates to:
  /// **'Confirm'**
  String get confirm;

  /// No description provided for @done.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get done;

  /// No description provided for @refresh.
  ///
  /// In en, this message translates to:
  /// **'Refresh'**
  String get refresh;

  /// No description provided for @never.
  ///
  /// In en, this message translates to:
  /// **'Never'**
  String get never;

  /// No description provided for @signIn.
  ///
  /// In en, this message translates to:
  /// **'Sign in'**
  String get signIn;

  /// No description provided for @username.
  ///
  /// In en, this message translates to:
  /// **'Username'**
  String get username;

  /// No description provided for @password.
  ///
  /// In en, this message translates to:
  /// **'Password'**
  String get password;

  /// No description provided for @signOut.
  ///
  /// In en, this message translates to:
  /// **'Sign out'**
  String get signOut;

  /// No description provided for @signOutConfirm.
  ///
  /// In en, this message translates to:
  /// **'Sign out and revoke this device\'s token?'**
  String get signOutConfirm;

  /// No description provided for @mfaCode.
  ///
  /// In en, this message translates to:
  /// **'Authenticator code'**
  String get mfaCode;

  /// No description provided for @mfaRequired.
  ///
  /// In en, this message translates to:
  /// **'Enter the 6-digit code from your authenticator app.'**
  String get mfaRequired;

  /// No description provided for @errInvalid.
  ///
  /// In en, this message translates to:
  /// **'Wrong username or password.'**
  String get errInvalid;

  /// No description provided for @errLocked.
  ///
  /// In en, this message translates to:
  /// **'This account is temporarily locked after too many attempts. Try again later.'**
  String get errLocked;

  /// No description provided for @errThrottled.
  ///
  /// In en, this message translates to:
  /// **'Too many attempts from this network. Please wait a moment.'**
  String get errThrottled;

  /// No description provided for @errPending.
  ///
  /// In en, this message translates to:
  /// **'This account is not activated yet. Use the activation code from your slip.'**
  String get errPending;

  /// No description provided for @errPasswordChangeRequired.
  ///
  /// In en, this message translates to:
  /// **'A password change is required. Sign in on the school website to set a new password, then return to the app.'**
  String get errPasswordChangeRequired;

  /// No description provided for @errDeviceRevoked.
  ///
  /// In en, this message translates to:
  /// **'This device was revoked. Sign in again to register a new device.'**
  String get errDeviceRevoked;

  /// No description provided for @errGatewayMode.
  ///
  /// In en, this message translates to:
  /// **'The school gateway cannot sign in new devices. Connect to the cloud service to register.'**
  String get errGatewayMode;

  /// No description provided for @errNetwork.
  ///
  /// In en, this message translates to:
  /// **'No connection to the server. Check the address in Settings.'**
  String get errNetwork;

  /// No description provided for @errSessionExpired.
  ///
  /// In en, this message translates to:
  /// **'Your session ended (password change or revoked device). Sign in again.'**
  String get errSessionExpired;

  /// No description provided for @errNotFound.
  ///
  /// In en, this message translates to:
  /// **'Not found.'**
  String get errNotFound;

  /// No description provided for @errForbidden.
  ///
  /// In en, this message translates to:
  /// **'You do not have permission for this action.'**
  String get errForbidden;

  /// No description provided for @activationTitle.
  ///
  /// In en, this message translates to:
  /// **'Activate your account'**
  String get activationTitle;

  /// No description provided for @activationIntro.
  ///
  /// In en, this message translates to:
  /// **'Enter the activation code printed on your account slip, then choose your own password.'**
  String get activationIntro;

  /// No description provided for @activationCode.
  ///
  /// In en, this message translates to:
  /// **'Activation code'**
  String get activationCode;

  /// No description provided for @newPassword.
  ///
  /// In en, this message translates to:
  /// **'New password'**
  String get newPassword;

  /// No description provided for @confirmPassword.
  ///
  /// In en, this message translates to:
  /// **'Confirm password'**
  String get confirmPassword;

  /// No description provided for @activateButton.
  ///
  /// In en, this message translates to:
  /// **'Activate'**
  String get activateButton;

  /// No description provided for @haveCode.
  ///
  /// In en, this message translates to:
  /// **'Have an activation code?'**
  String get haveCode;

  /// No description provided for @backToSignIn.
  ///
  /// In en, this message translates to:
  /// **'Back to sign in'**
  String get backToSignIn;

  /// No description provided for @activationInvalid.
  ///
  /// In en, this message translates to:
  /// **'This activation code is not valid.'**
  String get activationInvalid;

  /// No description provided for @activationExpired.
  ///
  /// In en, this message translates to:
  /// **'This activation code has expired. Ask the office for a new slip.'**
  String get activationExpired;

  /// No description provided for @activationThrottled.
  ///
  /// In en, this message translates to:
  /// **'Too many attempts. Please wait before trying again.'**
  String get activationThrottled;

  /// No description provided for @activationInactive.
  ///
  /// In en, this message translates to:
  /// **'This account is not active. Contact the school office.'**
  String get activationInactive;

  /// No description provided for @activationUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Activation is temporarily unavailable. Try again later.'**
  String get activationUnavailable;

  /// No description provided for @policyRequired.
  ///
  /// In en, this message translates to:
  /// **'Enter a password.'**
  String get policyRequired;

  /// No description provided for @policyTooShort.
  ///
  /// In en, this message translates to:
  /// **'Use at least {min} characters.'**
  String policyTooShort(int min);

  /// No description provided for @policyTooLong.
  ///
  /// In en, this message translates to:
  /// **'Use at most {max} characters.'**
  String policyTooLong(int max);

  /// No description provided for @policyMismatch.
  ///
  /// In en, this message translates to:
  /// **'The passwords do not match.'**
  String get policyMismatch;

  /// No description provided for @policyCommon.
  ///
  /// In en, this message translates to:
  /// **'This password is too common. Choose a longer, unique phrase.'**
  String get policyCommon;

  /// No description provided for @policyIdentity.
  ///
  /// In en, this message translates to:
  /// **'The password must not contain your name or username.'**
  String get policyIdentity;

  /// No description provided for @policyReused.
  ///
  /// In en, this message translates to:
  /// **'The new password must be different from the current one.'**
  String get policyReused;

  /// No description provided for @policyWeak.
  ///
  /// In en, this message translates to:
  /// **'Avoid a single repeated character or a simple sequence.'**
  String get policyWeak;

  /// No description provided for @passwordHint.
  ///
  /// In en, this message translates to:
  /// **'A long phrase is best — at least 12 characters, no forced symbols.'**
  String get passwordHint;

  /// No description provided for @recoveryCodesTitle.
  ///
  /// In en, this message translates to:
  /// **'Your recovery codes'**
  String get recoveryCodesTitle;

  /// No description provided for @recoveryCodesOnce.
  ///
  /// In en, this message translates to:
  /// **'Store these codes somewhere safe now. They are shown only once and each works a single time.'**
  String get recoveryCodesOnce;

  /// No description provided for @navHome.
  ///
  /// In en, this message translates to:
  /// **'Home'**
  String get navHome;

  /// No description provided for @navMissions.
  ///
  /// In en, this message translates to:
  /// **'Missions'**
  String get navMissions;

  /// No description provided for @navNotifications.
  ///
  /// In en, this message translates to:
  /// **'Alerts'**
  String get navNotifications;

  /// No description provided for @navSync.
  ///
  /// In en, this message translates to:
  /// **'Sync'**
  String get navSync;

  /// No description provided for @navSecurity.
  ///
  /// In en, this message translates to:
  /// **'Security'**
  String get navSecurity;

  /// No description provided for @settings.
  ///
  /// In en, this message translates to:
  /// **'Settings'**
  String get settings;

  /// No description provided for @workspaceTitle.
  ///
  /// In en, this message translates to:
  /// **'Workspace'**
  String get workspaceTitle;

  /// No description provided for @kindStudent.
  ///
  /// In en, this message translates to:
  /// **'Student'**
  String get kindStudent;

  /// No description provided for @kindTeacher.
  ///
  /// In en, this message translates to:
  /// **'Teacher'**
  String get kindTeacher;

  /// No description provided for @kindGuardian.
  ///
  /// In en, this message translates to:
  /// **'Guardian'**
  String get kindGuardian;

  /// No description provided for @kindStaff.
  ///
  /// In en, this message translates to:
  /// **'School'**
  String get kindStaff;

  /// No description provided for @attendanceRate.
  ///
  /// In en, this message translates to:
  /// **'Attendance'**
  String get attendanceRate;

  /// No description provided for @homeworkPending.
  ///
  /// In en, this message translates to:
  /// **'Homework pending'**
  String get homeworkPending;

  /// No description provided for @activeProjects.
  ///
  /// In en, this message translates to:
  /// **'Active projects'**
  String get activeProjects;

  /// No description provided for @assessmentsAverage.
  ///
  /// In en, this message translates to:
  /// **'Assessments avg.'**
  String get assessmentsAverage;

  /// No description provided for @examAverage.
  ///
  /// In en, this message translates to:
  /// **'Exams avg.'**
  String get examAverage;

  /// No description provided for @classesCount.
  ///
  /// In en, this message translates to:
  /// **'Classes'**
  String get classesCount;

  /// No description provided for @learners.
  ///
  /// In en, this message translates to:
  /// **'Learners'**
  String get learners;

  /// No description provided for @periodsPerWeek.
  ///
  /// In en, this message translates to:
  /// **'Periods / week'**
  String get periodsPerWeek;

  /// No description provided for @reviewsPending.
  ///
  /// In en, this message translates to:
  /// **'Reviews pending'**
  String get reviewsPending;

  /// No description provided for @supportPlans.
  ///
  /// In en, this message translates to:
  /// **'Support plans'**
  String get supportPlans;

  /// No description provided for @todayTimetable.
  ///
  /// In en, this message translates to:
  /// **'Today\'s timetable'**
  String get todayTimetable;

  /// No description provided for @noTimetableToday.
  ///
  /// In en, this message translates to:
  /// **'No periods scheduled today.'**
  String get noTimetableToday;

  /// No description provided for @upcoming.
  ///
  /// In en, this message translates to:
  /// **'Coming up'**
  String get upcoming;

  /// No description provided for @noUpcoming.
  ///
  /// In en, this message translates to:
  /// **'Nothing scheduled soon.'**
  String get noUpcoming;

  /// No description provided for @recentAttendance.
  ///
  /// In en, this message translates to:
  /// **'Recent attendance'**
  String get recentAttendance;

  /// No description provided for @children.
  ///
  /// In en, this message translates to:
  /// **'Children'**
  String get children;

  /// No description provided for @noChildren.
  ///
  /// In en, this message translates to:
  /// **'No verified children are linked to this account.'**
  String get noChildren;

  /// No description provided for @balance.
  ///
  /// In en, this message translates to:
  /// **'Balance'**
  String get balance;

  /// No description provided for @students.
  ///
  /// In en, this message translates to:
  /// **'Students'**
  String get students;

  /// No description provided for @teachers.
  ///
  /// In en, this message translates to:
  /// **'Teachers'**
  String get teachers;

  /// No description provided for @subjects.
  ///
  /// In en, this message translates to:
  /// **'Subjects'**
  String get subjects;

  /// No description provided for @noActiveYear.
  ///
  /// In en, this message translates to:
  /// **'No active academic year.'**
  String get noActiveYear;

  /// No description provided for @workspaceCached.
  ///
  /// In en, this message translates to:
  /// **'Showing cached data from {when}'**
  String workspaceCached(String when);

  /// No description provided for @workspaceUnavailable.
  ///
  /// In en, this message translates to:
  /// **'This workspace needs a connection the first time.'**
  String get workspaceUnavailable;

  /// No description provided for @notificationsTitle.
  ///
  /// In en, this message translates to:
  /// **'Notifications'**
  String get notificationsTitle;

  /// No description provided for @markAllRead.
  ///
  /// In en, this message translates to:
  /// **'Mark all read'**
  String get markAllRead;

  /// No description provided for @noNotifications.
  ///
  /// In en, this message translates to:
  /// **'No notifications yet.'**
  String get noNotifications;

  /// No description provided for @unreadCount.
  ///
  /// In en, this message translates to:
  /// **'{count} unread'**
  String unreadCount(int count);

  /// No description provided for @syncTitle.
  ///
  /// In en, this message translates to:
  /// **'Sync center'**
  String get syncTitle;

  /// No description provided for @syncNow.
  ///
  /// In en, this message translates to:
  /// **'Sync now'**
  String get syncNow;

  /// No description provided for @lastPull.
  ///
  /// In en, this message translates to:
  /// **'Last pull'**
  String get lastPull;

  /// No description provided for @lastPush.
  ///
  /// In en, this message translates to:
  /// **'Last push'**
  String get lastPush;

  /// No description provided for @serverSequence.
  ///
  /// In en, this message translates to:
  /// **'Server sequence'**
  String get serverSequence;

  /// No description provided for @origin.
  ///
  /// In en, this message translates to:
  /// **'Answering installation'**
  String get origin;

  /// No description provided for @originCloud.
  ///
  /// In en, this message translates to:
  /// **'Cloud'**
  String get originCloud;

  /// No description provided for @originGateway.
  ///
  /// In en, this message translates to:
  /// **'School gateway'**
  String get originGateway;

  /// No description provided for @outbox.
  ///
  /// In en, this message translates to:
  /// **'Operations'**
  String get outbox;

  /// No description provided for @statusQueued.
  ///
  /// In en, this message translates to:
  /// **'Queued'**
  String get statusQueued;

  /// No description provided for @statusAccepted.
  ///
  /// In en, this message translates to:
  /// **'Accepted'**
  String get statusAccepted;

  /// No description provided for @statusRejected.
  ///
  /// In en, this message translates to:
  /// **'Rejected'**
  String get statusRejected;

  /// No description provided for @statusConflicted.
  ///
  /// In en, this message translates to:
  /// **'Conflicted'**
  String get statusConflicted;

  /// No description provided for @statusPendingReview.
  ///
  /// In en, this message translates to:
  /// **'Pending review'**
  String get statusPendingReview;

  /// No description provided for @noOperations.
  ///
  /// In en, this message translates to:
  /// **'No queued or recent operations.'**
  String get noOperations;

  /// No description provided for @actionAttendance.
  ///
  /// In en, this message translates to:
  /// **'Attendance record'**
  String get actionAttendance;

  /// No description provided for @actionHomework.
  ///
  /// In en, this message translates to:
  /// **'Homework'**
  String get actionHomework;

  /// No description provided for @actionAnnouncement.
  ///
  /// In en, this message translates to:
  /// **'Announcement'**
  String get actionAnnouncement;

  /// No description provided for @actionNotificationRead.
  ///
  /// In en, this message translates to:
  /// **'Notification read'**
  String get actionNotificationRead;

  /// No description provided for @queuedHint.
  ///
  /// In en, this message translates to:
  /// **'Queued work is stored on this device and is NOT official until the server accepts it.'**
  String get queuedHint;

  /// No description provided for @resolve.
  ///
  /// In en, this message translates to:
  /// **'Resolve'**
  String get resolve;

  /// No description provided for @acceptLocal.
  ///
  /// In en, this message translates to:
  /// **'Apply my version'**
  String get acceptLocal;

  /// No description provided for @acceptServer.
  ///
  /// In en, this message translates to:
  /// **'Keep server version'**
  String get acceptServer;

  /// No description provided for @resolveHint.
  ///
  /// In en, this message translates to:
  /// **'A conflicted operation needs a decision by a member with settings permission.'**
  String get resolveHint;

  /// No description provided for @leaseExpires.
  ///
  /// In en, this message translates to:
  /// **'Offline lease expires'**
  String get leaseExpires;

  /// No description provided for @leaseExpired.
  ///
  /// In en, this message translates to:
  /// **'The offline lease has expired. Reconnect to renew it.'**
  String get leaseExpired;

  /// No description provided for @takeAttendance.
  ///
  /// In en, this message translates to:
  /// **'Take attendance'**
  String get takeAttendance;

  /// No description provided for @attendanceTitle.
  ///
  /// In en, this message translates to:
  /// **'Attendance'**
  String get attendanceTitle;

  /// No description provided for @selectClass.
  ///
  /// In en, this message translates to:
  /// **'Class'**
  String get selectClass;

  /// No description provided for @selectDate.
  ///
  /// In en, this message translates to:
  /// **'Date'**
  String get selectDate;

  /// No description provided for @present.
  ///
  /// In en, this message translates to:
  /// **'Present'**
  String get present;

  /// No description provided for @late.
  ///
  /// In en, this message translates to:
  /// **'Late'**
  String get late;

  /// No description provided for @absent.
  ///
  /// In en, this message translates to:
  /// **'Absent'**
  String get absent;

  /// No description provided for @excused.
  ///
  /// In en, this message translates to:
  /// **'Excused'**
  String get excused;

  /// No description provided for @notesOptional.
  ///
  /// In en, this message translates to:
  /// **'Notes (optional)'**
  String get notesOptional;

  /// No description provided for @queueAttendance.
  ///
  /// In en, this message translates to:
  /// **'Queue attendance'**
  String get queueAttendance;

  /// No description provided for @attendanceQueued.
  ///
  /// In en, this message translates to:
  /// **'Attendance queued on this device. It becomes official when the server accepts it.'**
  String get attendanceQueued;

  /// No description provided for @attendanceNeedsPermission.
  ///
  /// In en, this message translates to:
  /// **'Your current permissions do not allow recording attendance.'**
  String get attendanceNeedsPermission;

  /// No description provided for @securityTitle.
  ///
  /// In en, this message translates to:
  /// **'Security & recovery'**
  String get securityTitle;

  /// No description provided for @recoveryCodes.
  ///
  /// In en, this message translates to:
  /// **'Recovery codes'**
  String get recoveryCodes;

  /// No description provided for @activeCodes.
  ///
  /// In en, this message translates to:
  /// **'{count} of {size} codes remaining'**
  String activeCodes(int count, int size);

  /// No description provided for @generateCodes.
  ///
  /// In en, this message translates to:
  /// **'Generate new codes'**
  String get generateCodes;

  /// No description provided for @generateCodesHint.
  ///
  /// In en, this message translates to:
  /// **'Generating replaces the previous set. You will need your current password.'**
  String get generateCodesHint;

  /// No description provided for @currentPassword.
  ///
  /// In en, this message translates to:
  /// **'Current password'**
  String get currentPassword;

  /// No description provided for @changePassword.
  ///
  /// In en, this message translates to:
  /// **'Change password'**
  String get changePassword;

  /// No description provided for @passwordChanged.
  ///
  /// In en, this message translates to:
  /// **'Password changed. Other devices were signed out; this device stays signed in.'**
  String get passwordChanged;

  /// No description provided for @devices.
  ///
  /// In en, this message translates to:
  /// **'Devices'**
  String get devices;

  /// No description provided for @currentDevice.
  ///
  /// In en, this message translates to:
  /// **'This device'**
  String get currentDevice;

  /// No description provided for @revokeDevice.
  ///
  /// In en, this message translates to:
  /// **'Revoke'**
  String get revokeDevice;

  /// No description provided for @revokeConfirm.
  ///
  /// In en, this message translates to:
  /// **'Revoke this device? Its offline lease and token stop working immediately.'**
  String get revokeConfirm;

  /// No description provided for @deviceRevoked.
  ///
  /// In en, this message translates to:
  /// **'Device revoked.'**
  String get deviceRevoked;

  /// No description provided for @mfaEnabled.
  ///
  /// In en, this message translates to:
  /// **'Two-factor authentication is on.'**
  String get mfaEnabled;

  /// No description provided for @mfaDisabled.
  ///
  /// In en, this message translates to:
  /// **'Two-factor authentication is off. Manage it on the school website.'**
  String get mfaDisabled;

  /// No description provided for @securityEvents.
  ///
  /// In en, this message translates to:
  /// **'Recent security activity'**
  String get securityEvents;

  /// No description provided for @noEvents.
  ///
  /// In en, this message translates to:
  /// **'No recent security activity.'**
  String get noEvents;

  /// No description provided for @codesUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Recovery codes are temporarily unavailable.'**
  String get codesUnavailable;

  /// No description provided for @serverUrl.
  ///
  /// In en, this message translates to:
  /// **'Server address'**
  String get serverUrl;

  /// No description provided for @serverUrlHint.
  ///
  /// In en, this message translates to:
  /// **'The school\'s Nizam address, e.g. https://nizam.example.com'**
  String get serverUrlHint;

  /// No description provided for @invalidUrl.
  ///
  /// In en, this message translates to:
  /// **'Enter a valid http(s) address.'**
  String get invalidUrl;

  /// No description provided for @language.
  ///
  /// In en, this message translates to:
  /// **'Language'**
  String get language;

  /// No description provided for @languageAuto.
  ///
  /// In en, this message translates to:
  /// **'Device language'**
  String get languageAuto;

  /// No description provided for @english.
  ///
  /// In en, this message translates to:
  /// **'English'**
  String get english;

  /// No description provided for @arabic.
  ///
  /// In en, this message translates to:
  /// **'العربية'**
  String get arabic;

  /// No description provided for @saved.
  ///
  /// In en, this message translates to:
  /// **'Saved'**
  String get saved;

  /// No description provided for @connectionSection.
  ///
  /// In en, this message translates to:
  /// **'Connection'**
  String get connectionSection;

  /// No description provided for @aboutSection.
  ///
  /// In en, this message translates to:
  /// **'About'**
  String get aboutSection;

  /// No description provided for @version.
  ///
  /// In en, this message translates to:
  /// **'Version {value}'**
  String version(String value);

  /// No description provided for @signedInAs.
  ///
  /// In en, this message translates to:
  /// **'Signed in as {name}'**
  String signedInAs(String name);

  /// No description provided for @missionsTitle.
  ///
  /// In en, this message translates to:
  /// **'My missions'**
  String get missionsTitle;

  /// No description provided for @missionsSubtitle.
  ///
  /// In en, this message translates to:
  /// **'Everything that needs you now, drawn from your live school records.'**
  String get missionsSubtitle;

  /// No description provided for @missionsOpen.
  ///
  /// In en, this message translates to:
  /// **'Open'**
  String get missionsOpen;

  /// No description provided for @missionsOverdue.
  ///
  /// In en, this message translates to:
  /// **'Overdue'**
  String get missionsOverdue;

  /// No description provided for @missionsHigh.
  ///
  /// In en, this message translates to:
  /// **'High priority'**
  String get missionsHigh;

  /// No description provided for @missionsDueSoon.
  ///
  /// In en, this message translates to:
  /// **'Due soon'**
  String get missionsDueSoon;

  /// No description provided for @missionsSectionOverdue.
  ///
  /// In en, this message translates to:
  /// **'Requires attention now'**
  String get missionsSectionOverdue;

  /// No description provided for @missionsSectionDueSoon.
  ///
  /// In en, this message translates to:
  /// **'Due soon'**
  String get missionsSectionDueSoon;

  /// No description provided for @missionsSectionOther.
  ///
  /// In en, this message translates to:
  /// **'Other open work'**
  String get missionsSectionOther;

  /// No description provided for @missionsEmpty.
  ///
  /// In en, this message translates to:
  /// **'Nothing needs you right now'**
  String get missionsEmpty;

  /// No description provided for @missionsEmptyHint.
  ///
  /// In en, this message translates to:
  /// **'When work is assigned, published or becomes due, it appears here.'**
  String get missionsEmptyHint;

  /// No description provided for @missionsPartialTitle.
  ///
  /// In en, this message translates to:
  /// **'Some lists could not be loaded'**
  String get missionsPartialTitle;

  /// No description provided for @missionsPartialBody.
  ///
  /// In en, this message translates to:
  /// **'These sources are unavailable right now: {sources}. The counts above are incomplete.'**
  String missionsPartialBody(String sources);

  /// No description provided for @missionsCachedAt.
  ///
  /// In en, this message translates to:
  /// **'Showing the last saved list from {date}.'**
  String missionsCachedAt(String date);

  /// No description provided for @missionsDueOn.
  ///
  /// In en, this message translates to:
  /// **'Due {date}'**
  String missionsDueOn(String date);

  /// No description provided for @missionsForYouAs.
  ///
  /// In en, this message translates to:
  /// **'For you as {role}'**
  String missionsForYouAs(String role);

  /// No description provided for @missionsPriorityCritical.
  ///
  /// In en, this message translates to:
  /// **'Critical'**
  String get missionsPriorityCritical;

  /// No description provided for @missionsPriorityHigh.
  ///
  /// In en, this message translates to:
  /// **'High priority'**
  String get missionsPriorityHigh;

  /// No description provided for @missionsPriorityNormal.
  ///
  /// In en, this message translates to:
  /// **'Normal'**
  String get missionsPriorityNormal;

  /// No description provided for @missionsStatusOverdue.
  ///
  /// In en, this message translates to:
  /// **'Overdue'**
  String get missionsStatusOverdue;

  /// No description provided for @missionsStatusDueSoon.
  ///
  /// In en, this message translates to:
  /// **'Due soon'**
  String get missionsStatusDueSoon;

  /// No description provided for @missionsStatusUpcoming.
  ///
  /// In en, this message translates to:
  /// **'Scheduled'**
  String get missionsStatusUpcoming;

  /// No description provided for @missionsStatusActionRequired.
  ///
  /// In en, this message translates to:
  /// **'Action required'**
  String get missionsStatusActionRequired;

  /// No description provided for @missionsRoleStudent.
  ///
  /// In en, this message translates to:
  /// **'Student'**
  String get missionsRoleStudent;

  /// No description provided for @missionsRoleTeacher.
  ///
  /// In en, this message translates to:
  /// **'Teacher'**
  String get missionsRoleTeacher;

  /// No description provided for @missionsRoleGuardian.
  ///
  /// In en, this message translates to:
  /// **'Guardian'**
  String get missionsRoleGuardian;

  /// No description provided for @missionsRoleAdministrator.
  ///
  /// In en, this message translates to:
  /// **'Administration'**
  String get missionsRoleAdministrator;

  /// No description provided for @missionsRoleFinance.
  ///
  /// In en, this message translates to:
  /// **'Finance'**
  String get missionsRoleFinance;

  /// No description provided for @missionsSourceHomework.
  ///
  /// In en, this message translates to:
  /// **'Homework'**
  String get missionsSourceHomework;

  /// No description provided for @missionsSourceAttendance.
  ///
  /// In en, this message translates to:
  /// **'Attendance'**
  String get missionsSourceAttendance;

  /// No description provided for @missionsSourceRecovery.
  ///
  /// In en, this message translates to:
  /// **'Account recovery'**
  String get missionsSourceRecovery;

  /// No description provided for @missionsSourceAdmissions.
  ///
  /// In en, this message translates to:
  /// **'Admissions'**
  String get missionsSourceAdmissions;

  /// No description provided for @missionsSourceHr.
  ///
  /// In en, this message translates to:
  /// **'Staff leave'**
  String get missionsSourceHr;

  /// No description provided for @missionsSourceFinance.
  ///
  /// In en, this message translates to:
  /// **'Finance'**
  String get missionsSourceFinance;

  /// No description provided for @missionsOnWebOnly.
  ///
  /// In en, this message translates to:
  /// **'This task is completed in the school web portal on a larger screen.'**
  String get missionsOnWebOnly;

  /// No description provided for @reviewTitle.
  ///
  /// In en, this message translates to:
  /// **'Homework review'**
  String get reviewTitle;

  /// No description provided for @reviewOpenQueue.
  ///
  /// In en, this message translates to:
  /// **'Review homework'**
  String get reviewOpenQueue;

  /// No description provided for @reviewNeedsPermission.
  ///
  /// In en, this message translates to:
  /// **'Your account does not review homework.'**
  String get reviewNeedsPermission;

  /// No description provided for @reviewQueueEmpty.
  ///
  /// In en, this message translates to:
  /// **'Nothing is waiting for review'**
  String get reviewQueueEmpty;

  /// No description provided for @reviewQueueEmptyHint.
  ///
  /// In en, this message translates to:
  /// **'Published homework with learners still unreviewed appears here.'**
  String get reviewQueueEmptyHint;

  /// No description provided for @reviewCachedAt.
  ///
  /// In en, this message translates to:
  /// **'Showing the last saved queue from {date}.'**
  String reviewCachedAt(String date);

  /// No description provided for @reviewUnreviewed.
  ///
  /// In en, this message translates to:
  /// **'{count} unreviewed'**
  String reviewUnreviewed(int count);

  /// No description provided for @reviewProgress.
  ///
  /// In en, this message translates to:
  /// **'{done} of {total} recorded'**
  String reviewProgress(int done, int total);

  /// No description provided for @reviewOverdue.
  ///
  /// In en, this message translates to:
  /// **'{days} days overdue'**
  String reviewOverdue(int days);

  /// No description provided for @reviewSheetTitle.
  ///
  /// In en, this message translates to:
  /// **'Review sheet'**
  String get reviewSheetTitle;

  /// No description provided for @reviewNotReviewable.
  ///
  /// In en, this message translates to:
  /// **'This homework is still a draft, so it cannot be reviewed.'**
  String get reviewNotReviewable;

  /// No description provided for @reviewReviewedProgress.
  ///
  /// In en, this message translates to:
  /// **'{done} of {total} learners reviewed'**
  String reviewReviewedProgress(int done, int total);

  /// No description provided for @reviewStatus.
  ///
  /// In en, this message translates to:
  /// **'Outcome'**
  String get reviewStatus;

  /// No description provided for @reviewStatusPending.
  ///
  /// In en, this message translates to:
  /// **'Not reviewed'**
  String get reviewStatusPending;

  /// No description provided for @reviewStatusSubmitted.
  ///
  /// In en, this message translates to:
  /// **'Submitted'**
  String get reviewStatusSubmitted;

  /// No description provided for @reviewStatusLate.
  ///
  /// In en, this message translates to:
  /// **'Late'**
  String get reviewStatusLate;

  /// No description provided for @reviewStatusMissing.
  ///
  /// In en, this message translates to:
  /// **'Missing'**
  String get reviewStatusMissing;

  /// No description provided for @reviewStatusExcused.
  ///
  /// In en, this message translates to:
  /// **'Excused'**
  String get reviewStatusExcused;

  /// No description provided for @reviewScore.
  ///
  /// In en, this message translates to:
  /// **'Score out of {max}'**
  String reviewScore(String max);

  /// No description provided for @reviewFeedback.
  ///
  /// In en, this message translates to:
  /// **'Feedback'**
  String get reviewFeedback;

  /// No description provided for @reviewSave.
  ///
  /// In en, this message translates to:
  /// **'Save review'**
  String get reviewSave;

  /// No description provided for @reviewSaved.
  ///
  /// In en, this message translates to:
  /// **'Review saved'**
  String get reviewSaved;

  /// No description provided for @reviewSaveOffline.
  ///
  /// In en, this message translates to:
  /// **'Reviewing needs a connection. Nothing was saved.'**
  String get reviewSaveOffline;

  /// No description provided for @reviewScoreRange.
  ///
  /// In en, this message translates to:
  /// **'Score must be between 0 and {max}.'**
  String reviewScoreRange(String max);

  /// No description provided for @officeAdmissions.
  ///
  /// In en, this message translates to:
  /// **'Admissions office'**
  String get officeAdmissions;

  /// No description provided for @officeRecovery.
  ///
  /// In en, this message translates to:
  /// **'Recovery requests'**
  String get officeRecovery;

  /// No description provided for @officeFinance.
  ///
  /// In en, this message translates to:
  /// **'Finance'**
  String get officeFinance;

  /// No description provided for @officeMyBalance.
  ///
  /// In en, this message translates to:
  /// **'My balance'**
  String get officeMyBalance;

  /// No description provided for @officeSectionTitle.
  ///
  /// In en, this message translates to:
  /// **'Office work'**
  String get officeSectionTitle;

  /// No description provided for @filterAll.
  ///
  /// In en, this message translates to:
  /// **'All'**
  String get filterAll;

  /// No description provided for @queueCachedAt.
  ///
  /// In en, this message translates to:
  /// **'Showing the last saved view from {date}.'**
  String queueCachedAt(String date);

  /// No description provided for @admissionsNeedsPermission.
  ///
  /// In en, this message translates to:
  /// **'Your account does not handle admissions.'**
  String get admissionsNeedsPermission;

  /// No description provided for @admissionsQueueEmpty.
  ///
  /// In en, this message translates to:
  /// **'No applications in this stage.'**
  String get admissionsQueueEmpty;

  /// No description provided for @admissionsApplication.
  ///
  /// In en, this message translates to:
  /// **'Application {number}'**
  String admissionsApplication(String number);

  /// No description provided for @admissionsDocsProgress.
  ///
  /// In en, this message translates to:
  /// **'{received} of {total} documents'**
  String admissionsDocsProgress(int received, int total);

  /// No description provided for @admissionsDecisionReady.
  ///
  /// In en, this message translates to:
  /// **'A decision can be recorded.'**
  String get admissionsDecisionReady;

  /// No description provided for @admissionsDecide.
  ///
  /// In en, this message translates to:
  /// **'Record decision'**
  String get admissionsDecide;

  /// No description provided for @admissionsMoveStage.
  ///
  /// In en, this message translates to:
  /// **'Move stage'**
  String get admissionsMoveStage;

  /// No description provided for @admissionsMoveStageTitle.
  ///
  /// In en, this message translates to:
  /// **'Move to stage'**
  String get admissionsMoveStageTitle;

  /// No description provided for @admissionsNoteHint.
  ///
  /// In en, this message translates to:
  /// **'Note (optional)'**
  String get admissionsNoteHint;

  /// No description provided for @admissionsStageUpdated.
  ///
  /// In en, this message translates to:
  /// **'Stage updated.'**
  String get admissionsStageUpdated;

  /// No description provided for @admissionsDecisionTitle.
  ///
  /// In en, this message translates to:
  /// **'Record the decision'**
  String get admissionsDecisionTitle;

  /// No description provided for @admissionsDecisionSaved.
  ///
  /// In en, this message translates to:
  /// **'Decision recorded.'**
  String get admissionsDecisionSaved;

  /// No description provided for @admissionsOfferNeedsDocs.
  ///
  /// In en, this message translates to:
  /// **'An offer needs every document received first.'**
  String get admissionsOfferNeedsDocs;

  /// No description provided for @admissionsWriteOffline.
  ///
  /// In en, this message translates to:
  /// **'This action needs a connection. Nothing was saved.'**
  String get admissionsWriteOffline;

  /// No description provided for @admissionsReadOnly.
  ///
  /// In en, this message translates to:
  /// **'You can read this file but not act on it.'**
  String get admissionsReadOnly;

  /// No description provided for @admissionsGuardian.
  ///
  /// In en, this message translates to:
  /// **'Guardian'**
  String get admissionsGuardian;

  /// No description provided for @admissionsChecklist.
  ///
  /// In en, this message translates to:
  /// **'Document checklist'**
  String get admissionsChecklist;

  /// No description provided for @admissionsTrail.
  ///
  /// In en, this message translates to:
  /// **'Trail'**
  String get admissionsTrail;

  /// No description provided for @admissionsReceived.
  ///
  /// In en, this message translates to:
  /// **'Received'**
  String get admissionsReceived;

  /// No description provided for @admissionsOutstanding.
  ///
  /// In en, this message translates to:
  /// **'Outstanding'**
  String get admissionsOutstanding;

  /// No description provided for @admissionsDob.
  ///
  /// In en, this message translates to:
  /// **'Date of birth'**
  String get admissionsDob;

  /// No description provided for @admissionsGenderM.
  ///
  /// In en, this message translates to:
  /// **'Male'**
  String get admissionsGenderM;

  /// No description provided for @admissionsGenderF.
  ///
  /// In en, this message translates to:
  /// **'Female'**
  String get admissionsGenderF;

  /// No description provided for @admissionsAssessment.
  ///
  /// In en, this message translates to:
  /// **'Assessment'**
  String get admissionsAssessment;

  /// No description provided for @admissionsDecision.
  ///
  /// In en, this message translates to:
  /// **'Decision'**
  String get admissionsDecision;

  /// No description provided for @admissionsDecideOffer.
  ///
  /// In en, this message translates to:
  /// **'Offer a place'**
  String get admissionsDecideOffer;

  /// No description provided for @admissionsDecideWaitlist.
  ///
  /// In en, this message translates to:
  /// **'Waitlist'**
  String get admissionsDecideWaitlist;

  /// No description provided for @admissionsDecideReject.
  ///
  /// In en, this message translates to:
  /// **'Reject'**
  String get admissionsDecideReject;

  /// No description provided for @stageInquiry.
  ///
  /// In en, this message translates to:
  /// **'Inquiry'**
  String get stageInquiry;

  /// No description provided for @stageApplication.
  ///
  /// In en, this message translates to:
  /// **'Application'**
  String get stageApplication;

  /// No description provided for @stageReview.
  ///
  /// In en, this message translates to:
  /// **'Review'**
  String get stageReview;

  /// No description provided for @stageAssessment.
  ///
  /// In en, this message translates to:
  /// **'Assessment'**
  String get stageAssessment;

  /// No description provided for @stageDecision.
  ///
  /// In en, this message translates to:
  /// **'Decision'**
  String get stageDecision;

  /// No description provided for @stageOffer.
  ///
  /// In en, this message translates to:
  /// **'Offer'**
  String get stageOffer;

  /// No description provided for @stageEnrolled.
  ///
  /// In en, this message translates to:
  /// **'Enrolled'**
  String get stageEnrolled;

  /// No description provided for @stageWaitlisted.
  ///
  /// In en, this message translates to:
  /// **'Waitlisted'**
  String get stageWaitlisted;

  /// No description provided for @stageRejected.
  ///
  /// In en, this message translates to:
  /// **'Rejected'**
  String get stageRejected;

  /// No description provided for @recoveryNeedsPermission.
  ///
  /// In en, this message translates to:
  /// **'Your account does not review account recovery.'**
  String get recoveryNeedsPermission;

  /// No description provided for @recoveryEmpty.
  ///
  /// In en, this message translates to:
  /// **'No open recovery requests.'**
  String get recoveryEmpty;

  /// No description provided for @recoveryOffline.
  ///
  /// In en, this message translates to:
  /// **'Recovery review is online-only. Reconnect to continue.'**
  String get recoveryOffline;

  /// No description provided for @recoveryStatusPending.
  ///
  /// In en, this message translates to:
  /// **'Pending'**
  String get recoveryStatusPending;

  /// No description provided for @recoveryStatusVerified.
  ///
  /// In en, this message translates to:
  /// **'Verified'**
  String get recoveryStatusVerified;

  /// No description provided for @recoveryStatusApproved.
  ///
  /// In en, this message translates to:
  /// **'Approved'**
  String get recoveryStatusApproved;

  /// No description provided for @recoveryStatusRejected.
  ///
  /// In en, this message translates to:
  /// **'Rejected'**
  String get recoveryStatusRejected;

  /// No description provided for @recoveryStatusRedeemed.
  ///
  /// In en, this message translates to:
  /// **'Redeemed'**
  String get recoveryStatusRedeemed;

  /// No description provided for @recoveryStatusExpired.
  ///
  /// In en, this message translates to:
  /// **'Expired'**
  String get recoveryStatusExpired;

  /// No description provided for @recoveryStatusCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get recoveryStatusCancelled;

  /// No description provided for @recoveryRequestedAt.
  ///
  /// In en, this message translates to:
  /// **'Requested {date}'**
  String recoveryRequestedAt(String date);

  /// No description provided for @recoveryClaimed.
  ///
  /// In en, this message translates to:
  /// **'Claimed identifier'**
  String get recoveryClaimed;

  /// No description provided for @recoveryVerifiedByYou.
  ///
  /// In en, this message translates to:
  /// **'You verified this request; a different officer must approve it.'**
  String get recoveryVerifiedByYou;

  /// No description provided for @recoveryNeedsIndependent.
  ///
  /// In en, this message translates to:
  /// **'Another officer must approve this request.'**
  String get recoveryNeedsIndependent;

  /// No description provided for @recoveryStateChanged.
  ///
  /// In en, this message translates to:
  /// **'This request has moved on. Refresh the queue.'**
  String get recoveryStateChanged;

  /// No description provided for @recoveryVerify.
  ///
  /// In en, this message translates to:
  /// **'Verify identity'**
  String get recoveryVerify;

  /// No description provided for @recoveryVerifyTitle.
  ///
  /// In en, this message translates to:
  /// **'Verify the requester'**
  String get recoveryVerifyTitle;

  /// No description provided for @recoveryUsername.
  ///
  /// In en, this message translates to:
  /// **'Account username (optional)'**
  String get recoveryUsername;

  /// No description provided for @recoveryNote.
  ///
  /// In en, this message translates to:
  /// **'Officer note (optional)'**
  String get recoveryNote;

  /// No description provided for @recoveryVerifiedSaved.
  ///
  /// In en, this message translates to:
  /// **'Identity verified.'**
  String get recoveryVerifiedSaved;

  /// No description provided for @recoveryApprove.
  ///
  /// In en, this message translates to:
  /// **'Approve and issue code'**
  String get recoveryApprove;

  /// No description provided for @recoveryApproveTitle.
  ///
  /// In en, this message translates to:
  /// **'Approve recovery'**
  String get recoveryApproveTitle;

  /// No description provided for @recoveryApproveBody.
  ///
  /// In en, this message translates to:
  /// **'A single-use code will be issued to {name}. Hand it over in person.'**
  String recoveryApproveBody(String name);

  /// No description provided for @recoveryReject.
  ///
  /// In en, this message translates to:
  /// **'Reject'**
  String get recoveryReject;

  /// No description provided for @recoveryRejectTitle.
  ///
  /// In en, this message translates to:
  /// **'Reject request'**
  String get recoveryRejectTitle;

  /// No description provided for @recoveryReason.
  ///
  /// In en, this message translates to:
  /// **'Reason'**
  String get recoveryReason;

  /// No description provided for @recoveryReasonRequired.
  ///
  /// In en, this message translates to:
  /// **'A reason is required.'**
  String get recoveryReasonRequired;

  /// No description provided for @recoveryRejectedSaved.
  ///
  /// In en, this message translates to:
  /// **'Request rejected.'**
  String get recoveryRejectedSaved;

  /// No description provided for @recoveryCodeTitle.
  ///
  /// In en, this message translates to:
  /// **'One-time recovery code'**
  String get recoveryCodeTitle;

  /// No description provided for @recoveryCodeWarning.
  ///
  /// In en, this message translates to:
  /// **'Show it to the member now. It cannot be retrieved later.'**
  String get recoveryCodeWarning;

  /// No description provided for @recoveryCodeExpires.
  ///
  /// In en, this message translates to:
  /// **'Valid until {date}'**
  String recoveryCodeExpires(String date);

  /// No description provided for @recoveryCopy.
  ///
  /// In en, this message translates to:
  /// **'Copy code'**
  String get recoveryCopy;

  /// No description provided for @recoveryCopied.
  ///
  /// In en, this message translates to:
  /// **'Code copied.'**
  String get recoveryCopied;

  /// No description provided for @recoveryDone.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get recoveryDone;

  /// No description provided for @recoveryActionOffline.
  ///
  /// In en, this message translates to:
  /// **'This needs a connection. Nothing was sent.'**
  String get recoveryActionOffline;

  /// No description provided for @financeNeedsPermission.
  ///
  /// In en, this message translates to:
  /// **'Your account does not have finance access.'**
  String get financeNeedsPermission;

  /// No description provided for @financeBilled.
  ///
  /// In en, this message translates to:
  /// **'Billed'**
  String get financeBilled;

  /// No description provided for @financeCollected.
  ///
  /// In en, this message translates to:
  /// **'Collected'**
  String get financeCollected;

  /// No description provided for @financeOutstanding.
  ///
  /// In en, this message translates to:
  /// **'Outstanding'**
  String get financeOutstanding;

  /// No description provided for @financeOpenRegister.
  ///
  /// In en, this message translates to:
  /// **'Invoice register'**
  String get financeOpenRegister;

  /// No description provided for @financeInvoicesTitle.
  ///
  /// In en, this message translates to:
  /// **'Invoices'**
  String get financeInvoicesTitle;

  /// No description provided for @financeNoInvoices.
  ///
  /// In en, this message translates to:
  /// **'No invoices found.'**
  String get financeNoInvoices;

  /// No description provided for @invoiceStatusPending.
  ///
  /// In en, this message translates to:
  /// **'Pending'**
  String get invoiceStatusPending;

  /// No description provided for @invoiceStatusPartial.
  ///
  /// In en, this message translates to:
  /// **'Partial'**
  String get invoiceStatusPartial;

  /// No description provided for @invoiceStatusPaid.
  ///
  /// In en, this message translates to:
  /// **'Paid'**
  String get invoiceStatusPaid;

  /// No description provided for @invoiceStatusCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get invoiceStatusCancelled;

  /// No description provided for @financeDue.
  ///
  /// In en, this message translates to:
  /// **'Due {date}'**
  String financeDue(String date);

  /// No description provided for @financeBalance.
  ///
  /// In en, this message translates to:
  /// **'Balance'**
  String get financeBalance;

  /// No description provided for @financeTotal.
  ///
  /// In en, this message translates to:
  /// **'Total'**
  String get financeTotal;

  /// No description provided for @financeDiscount.
  ///
  /// In en, this message translates to:
  /// **'Discount'**
  String get financeDiscount;

  /// No description provided for @financePaidAmount.
  ///
  /// In en, this message translates to:
  /// **'Paid'**
  String get financePaidAmount;

  /// No description provided for @financeFamilyBalance.
  ///
  /// In en, this message translates to:
  /// **'Outstanding balance'**
  String get financeFamilyBalance;

  /// No description provided for @financeFamilyPayAtSchool.
  ///
  /// In en, this message translates to:
  /// **'Payments are recorded by the school office.'**
  String get financeFamilyPayAtSchool;

  /// No description provided for @financeDetailTitle.
  ///
  /// In en, this message translates to:
  /// **'Invoice'**
  String get financeDetailTitle;

  /// No description provided for @financePaymentsTitle.
  ///
  /// In en, this message translates to:
  /// **'Receipts'**
  String get financePaymentsTitle;

  /// No description provided for @financeNoPayments.
  ///
  /// In en, this message translates to:
  /// **'No payments recorded yet.'**
  String get financeNoPayments;

  /// No description provided for @financeWaiversTitle.
  ///
  /// In en, this message translates to:
  /// **'Waivers'**
  String get financeWaiversTitle;

  /// No description provided for @financeRecordPayment.
  ///
  /// In en, this message translates to:
  /// **'Record payment'**
  String get financeRecordPayment;

  /// No description provided for @financeAmount.
  ///
  /// In en, this message translates to:
  /// **'Amount'**
  String get financeAmount;

  /// No description provided for @financeMethod.
  ///
  /// In en, this message translates to:
  /// **'Method'**
  String get financeMethod;

  /// No description provided for @financeMethodCash.
  ///
  /// In en, this message translates to:
  /// **'Cash'**
  String get financeMethodCash;

  /// No description provided for @financeMethodBank.
  ///
  /// In en, this message translates to:
  /// **'Bank transfer'**
  String get financeMethodBank;

  /// No description provided for @financeMethodCard.
  ///
  /// In en, this message translates to:
  /// **'Card'**
  String get financeMethodCard;

  /// No description provided for @financeMethodCheque.
  ///
  /// In en, this message translates to:
  /// **'Cheque'**
  String get financeMethodCheque;

  /// No description provided for @financeDate.
  ///
  /// In en, this message translates to:
  /// **'Payment date'**
  String get financeDate;

  /// No description provided for @financeReference.
  ///
  /// In en, this message translates to:
  /// **'Reference (optional)'**
  String get financeReference;

  /// No description provided for @financeNotes.
  ///
  /// In en, this message translates to:
  /// **'Notes (optional)'**
  String get financeNotes;

  /// No description provided for @financeInvalidAmount.
  ///
  /// In en, this message translates to:
  /// **'Enter an amount greater than zero.'**
  String get financeInvalidAmount;

  /// No description provided for @financePaymentSaved.
  ///
  /// In en, this message translates to:
  /// **'Payment recorded: {receipt}'**
  String financePaymentSaved(String receipt);

  /// No description provided for @financePaymentOffline.
  ///
  /// In en, this message translates to:
  /// **'Recording a payment needs a connection. Nothing was saved.'**
  String get financePaymentOffline;

  /// No description provided for @financeExceeds.
  ///
  /// In en, this message translates to:
  /// **'Amount exceeds the outstanding balance.'**
  String get financeExceeds;

  /// No description provided for @financeSettled.
  ///
  /// In en, this message translates to:
  /// **'This invoice is already settled.'**
  String get financeSettled;

  /// No description provided for @financeCancelled.
  ///
  /// In en, this message translates to:
  /// **'This invoice is cancelled.'**
  String get financeCancelled;

  /// No description provided for @financePeriodLocked.
  ///
  /// In en, this message translates to:
  /// **'The accounting period is closed.'**
  String get financePeriodLocked;

  /// No description provided for @financeStudent.
  ///
  /// In en, this message translates to:
  /// **'Student'**
  String get financeStudent;

  /// No description provided for @financeInvoiceCount.
  ///
  /// In en, this message translates to:
  /// **'{count} invoices'**
  String financeInvoiceCount(int count);

  /// No description provided for @errModuleDisabled.
  ///
  /// In en, this message translates to:
  /// **'This module is turned off for your school.'**
  String get errModuleDisabled;
}

class _AppLocalizationsDelegate
    extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  Future<AppLocalizations> load(Locale locale) {
    return SynchronousFuture<AppLocalizations>(lookupAppLocalizations(locale));
  }

  @override
  bool isSupported(Locale locale) =>
      <String>['ar', 'en'].contains(locale.languageCode);

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}

AppLocalizations lookupAppLocalizations(Locale locale) {
  // Lookup logic when only language code is specified.
  switch (locale.languageCode) {
    case 'ar':
      return AppLocalizationsAr();
    case 'en':
      return AppLocalizationsEn();
  }

  throw FlutterError(
    'AppLocalizations.delegate failed to load unsupported locale "$locale". This is likely '
    'an issue with the localizations generation tool. Please file an issue '
    'on GitHub with a reproducible sample app and the gen-l10n configuration '
    'that was used.',
  );
}
