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
