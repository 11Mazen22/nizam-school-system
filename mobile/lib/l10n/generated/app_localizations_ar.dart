// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Arabic (`ar`).
class AppLocalizationsAr extends AppLocalizations {
  AppLocalizationsAr([String locale = 'ar']) : super(locale);

  @override
  String get appName => 'نظام';

  @override
  String get cancel => 'إلغاء';

  @override
  String get save => 'حفظ';

  @override
  String get close => 'إغلاق';

  @override
  String get retry => 'إعادة المحاولة';

  @override
  String get copy => 'نسخ';

  @override
  String get copied => 'تم النسخ إلى الحافظة';

  @override
  String get loading => 'جارٍ التحميل…';

  @override
  String get errorGeneric => 'حدث خطأ ما. حاول مرة أخرى.';

  @override
  String get offline => 'دون اتصال';

  @override
  String get online => 'متصل';

  @override
  String get confirm => 'تأكيد';

  @override
  String get done => 'تم';

  @override
  String get refresh => 'تحديث';

  @override
  String get never => 'أبدًا';

  @override
  String get signIn => 'تسجيل الدخول';

  @override
  String get username => 'اسم المستخدم';

  @override
  String get password => 'كلمة المرور';

  @override
  String get signOut => 'تسجيل الخروج';

  @override
  String get signOutConfirm => 'تسجيل الخروج وإبطال رمز هذا الجهاز؟';

  @override
  String get mfaCode => 'رمز المصادقة';

  @override
  String get mfaRequired => 'أدخل الرمز المكوّن من 6 أرقام من تطبيق المصادقة.';

  @override
  String get errInvalid => 'اسم المستخدم أو كلمة المرور غير صحيحة.';

  @override
  String get errLocked =>
      'تم قفل الحساب مؤقتًا بعد محاولات كثيرة. حاول لاحقًا.';

  @override
  String get errThrottled => 'محاولات كثيرة من هذه الشبكة. انتظر قليلًا.';

  @override
  String get errPending =>
      'هذا الحساب غير مفعّل بعد. استخدم رمز التفعيل من البطاقة.';

  @override
  String get errPasswordChangeRequired =>
      'يلزم تغيير كلمة المرور. سجّل الدخول عبر موقع المدرسة لتعيين كلمة مرور جديدة ثم عد إلى التطبيق.';

  @override
  String get errDeviceRevoked =>
      'تم إبطال هذا الجهاز. سجّل الدخول من جديد لتسجيل جهاز جديد.';

  @override
  String get errGatewayMode =>
      'بوابة المدرسة لا تسجّل أجهزة جديدة. اتصل بالخدمة السحابية للتسجيل.';

  @override
  String get errNetwork =>
      'لا يوجد اتصال بالخادم. تحقق من العنوان في الإعدادات.';

  @override
  String get errSessionExpired =>
      'انتهت جلستك (تغيير كلمة المرور أو إبطال الجهاز). سجّل الدخول من جديد.';

  @override
  String get errNotFound => 'غير موجود.';

  @override
  String get errForbidden => 'ليست لديك صلاحية لهذا الإجراء.';

  @override
  String get activationTitle => 'تفعيل الحساب';

  @override
  String get activationIntro =>
      'أدخل رمز التفعيل المطبوع على بطاقة الحساب، ثم اختر كلمة مرورك الخاصة.';

  @override
  String get activationCode => 'رمز التفعيل';

  @override
  String get newPassword => 'كلمة المرور الجديدة';

  @override
  String get confirmPassword => 'تأكيد كلمة المرور';

  @override
  String get activateButton => 'تفعيل';

  @override
  String get haveCode => 'لديك رمز تفعيل؟';

  @override
  String get backToSignIn => 'العودة لتسجيل الدخول';

  @override
  String get activationInvalid => 'رمز التفعيل غير صالح.';

  @override
  String get activationExpired =>
      'انتهت صلاحية رمز التفعيل. اطلب بطاقة جديدة من الإدارة.';

  @override
  String get activationThrottled => 'محاولات كثيرة. انتظر قبل المحاولة مجددًا.';

  @override
  String get activationInactive =>
      'هذا الحساب غير نشط. تواصل مع إدارة المدرسة.';

  @override
  String get activationUnavailable => 'التفعيل غير متاح مؤقتًا. حاول لاحقًا.';

  @override
  String get policyRequired => 'أدخل كلمة المرور.';

  @override
  String policyTooShort(int min) {
    return 'استخدم $min حرفًا على الأقل.';
  }

  @override
  String policyTooLong(int max) {
    return 'استخدم $max حرفًا على الأكثر.';
  }

  @override
  String get policyMismatch => 'كلمتا المرور غير متطابقتين.';

  @override
  String get policyCommon => 'كلمة المرور شائعة جدًا. اختر عبارة أطول وفريدة.';

  @override
  String get policyIdentity =>
      'يجب ألا تتضمن كلمة المرور اسمك أو اسم المستخدم.';

  @override
  String get policyReused => 'يجب أن تختلف كلمة المرور الجديدة عن الحالية.';

  @override
  String get policyWeak => 'تجنّب حرفًا واحدًا مكررًا أو تسلسلًا بسيطًا.';

  @override
  String get passwordHint =>
      'العبارة الطويلة أفضل — 12 حرفًا على الأقل، دون رموز إجبارية.';

  @override
  String get recoveryCodesTitle => 'رموز الاسترداد الخاصة بك';

  @override
  String get recoveryCodesOnce =>
      'احفظ هذه الرموز في مكان آمن الآن. تُعرض مرة واحدة فقط وكل رمز يعمل مرة واحدة.';

  @override
  String get navHome => 'الرئيسية';

  @override
  String get navMissions => 'مهامي';

  @override
  String get navNotifications => 'التنبيهات';

  @override
  String get navSync => 'المزامنة';

  @override
  String get navSecurity => 'الأمان';

  @override
  String get settings => 'الإعدادات';

  @override
  String get workspaceTitle => 'مساحة العمل';

  @override
  String get kindStudent => 'طالب';

  @override
  String get kindTeacher => 'معلّم';

  @override
  String get kindGuardian => 'ولي أمر';

  @override
  String get kindStaff => 'المدرسة';

  @override
  String get attendanceRate => 'الحضور';

  @override
  String get homeworkPending => 'واجبات معلّقة';

  @override
  String get activeProjects => 'مشاريع نشطة';

  @override
  String get assessmentsAverage => 'متوسط التقييمات';

  @override
  String get examAverage => 'متوسط الاختبارات';

  @override
  String get classesCount => 'الصفوف';

  @override
  String get learners => 'المتعلمون';

  @override
  String get periodsPerWeek => 'حصص / أسبوع';

  @override
  String get reviewsPending => 'مراجعات معلّقة';

  @override
  String get supportPlans => 'خطط دعم';

  @override
  String get todayTimetable => 'جدول اليوم';

  @override
  String get noTimetableToday => 'لا توجد حصص مجدولة اليوم.';

  @override
  String get upcoming => 'القادم';

  @override
  String get noUpcoming => 'لا يوجد شيء مجدول قريبًا.';

  @override
  String get recentAttendance => 'الحضور الأخير';

  @override
  String get children => 'الأبناء';

  @override
  String get noChildren => 'لا يوجد أبناء موثّقون مرتبطون بهذا الحساب.';

  @override
  String get balance => 'الرصيد';

  @override
  String get students => 'الطلاب';

  @override
  String get teachers => 'المعلمون';

  @override
  String get subjects => 'المواد';

  @override
  String get noActiveYear => 'لا توجد سنة دراسية نشطة.';

  @override
  String workspaceCached(String when) {
    return 'عرض بيانات مخزنة من $when';
  }

  @override
  String get workspaceUnavailable =>
      'تحتاج مساحة العمل إلى اتصال في المرة الأولى.';

  @override
  String get notificationsTitle => 'الإشعارات';

  @override
  String get markAllRead => 'تعليم الكل كمقروء';

  @override
  String get noNotifications => 'لا توجد إشعارات بعد.';

  @override
  String unreadCount(int count) {
    return '$count غير مقروء';
  }

  @override
  String get syncTitle => 'مركز المزامنة';

  @override
  String get syncNow => 'زامن الآن';

  @override
  String get lastPull => 'آخر سحب';

  @override
  String get lastPush => 'آخر دفع';

  @override
  String get serverSequence => 'تسلسل الخادم';

  @override
  String get origin => 'الجهة المستجيبة';

  @override
  String get originCloud => 'السحابة';

  @override
  String get originGateway => 'بوابة المدرسة';

  @override
  String get outbox => 'العمليات';

  @override
  String get statusQueued => 'في الانتظار';

  @override
  String get statusAccepted => 'مقبولة';

  @override
  String get statusRejected => 'مرفوضة';

  @override
  String get statusConflicted => 'متعارضة';

  @override
  String get statusPendingReview => 'بانتظار المراجعة';

  @override
  String get noOperations => 'لا توجد عمليات في الانتظار أو حديثة.';

  @override
  String get actionAttendance => 'تسجيل حضور';

  @override
  String get actionHomework => 'واجب';

  @override
  String get actionAnnouncement => 'إعلان';

  @override
  String get actionNotificationRead => 'قراءة إشعار';

  @override
  String get queuedHint =>
      'العمل المنتظر مخزّن على هذا الجهاز وليس رسميًا حتى يقبله الخادم.';

  @override
  String get resolve => 'حل التعارض';

  @override
  String get acceptLocal => 'تطبيق نسختي';

  @override
  String get acceptServer => 'الإبقاء على نسخة الخادم';

  @override
  String get resolveHint =>
      'العملية المتعارضة تحتاج قرارًا من عضو يملك صلاحية الإعدادات.';

  @override
  String get leaseExpires => 'انتهاء رخصة العمل دون اتصال';

  @override
  String get leaseExpired =>
      'انتهت رخصة العمل دون اتصال. أعد الاتصال لتجديدها.';

  @override
  String get takeAttendance => 'تسجيل الحضور';

  @override
  String get attendanceTitle => 'الحضور';

  @override
  String get selectClass => 'الصف';

  @override
  String get selectDate => 'التاريخ';

  @override
  String get present => 'حاضر';

  @override
  String get late => 'متأخر';

  @override
  String get absent => 'غائب';

  @override
  String get excused => 'بعذر';

  @override
  String get notesOptional => 'ملاحظات (اختياري)';

  @override
  String get queueAttendance => 'إضافة الحضور إلى الانتظار';

  @override
  String get attendanceQueued =>
      'تم حفظ الحضور على هذا الجهاز. يصبح رسميًا عندما يقبله الخادم.';

  @override
  String get attendanceNeedsPermission =>
      'صلاحياتك الحالية لا تسمح بتسجيل الحضور.';

  @override
  String get securityTitle => 'الأمان والاسترداد';

  @override
  String get recoveryCodes => 'رموز الاسترداد';

  @override
  String activeCodes(int count, int size) {
    return '$count من $size رمزًا متبقية';
  }

  @override
  String get generateCodes => 'توليد رموز جديدة';

  @override
  String get generateCodesHint =>
      'التوليد يستبدل المجموعة السابقة. ستحتاج كلمة مرورك الحالية.';

  @override
  String get currentPassword => 'كلمة المرور الحالية';

  @override
  String get changePassword => 'تغيير كلمة المرور';

  @override
  String get passwordChanged =>
      'تم تغيير كلمة المرور. تم تسجيل خروج الأجهزة الأخرى؛ هذا الجهاز يبقى متصلًا.';

  @override
  String get devices => 'الأجهزة';

  @override
  String get currentDevice => 'هذا الجهاز';

  @override
  String get revokeDevice => 'إبطال';

  @override
  String get revokeConfirm => 'إبطال هذا الجهاز؟ ستتوقف رخصته ورمزه فورًا.';

  @override
  String get deviceRevoked => 'تم إبطال الجهاز.';

  @override
  String get mfaEnabled => 'المصادقة الثنائية مفعّلة.';

  @override
  String get mfaDisabled =>
      'المصادقة الثنائية غير مفعّلة. أدرها عبر موقع المدرسة.';

  @override
  String get securityEvents => 'النشاط الأمني الأخير';

  @override
  String get noEvents => 'لا يوجد نشاط أمني حديث.';

  @override
  String get codesUnavailable => 'رموز الاسترداد غير متاحة مؤقتًا.';

  @override
  String get serverUrl => 'عنوان الخادم';

  @override
  String get serverUrlHint =>
      'عنوان نظام المدرسة، مثال: https://nizam.example.com';

  @override
  String get invalidUrl => 'أدخل عنوان http(s) صالحًا.';

  @override
  String get language => 'اللغة';

  @override
  String get languageAuto => 'لغة الجهاز';

  @override
  String get english => 'English';

  @override
  String get arabic => 'العربية';

  @override
  String get saved => 'تم الحفظ';

  @override
  String get connectionSection => 'الاتصال';

  @override
  String get aboutSection => 'حول';

  @override
  String version(String value) {
    return 'الإصدار $value';
  }

  @override
  String signedInAs(String name) {
    return 'مسجّل الدخول باسم $name';
  }

  @override
  String get missionsTitle => 'مهامي';

  @override
  String get missionsSubtitle =>
      'كل ما يحتاجك الآن، مستخرجًا من سجلاتك المدرسية الحيّة.';

  @override
  String get missionsOpen => 'مفتوحة';

  @override
  String get missionsOverdue => 'متأخرة';

  @override
  String get missionsHigh => 'أولوية عالية';

  @override
  String get missionsDueSoon => 'قريبة الاستحقاق';

  @override
  String get missionsSectionOverdue => 'تحتاج انتباهك الآن';

  @override
  String get missionsSectionDueSoon => 'مستحقة قريبًا';

  @override
  String get missionsSectionOther => 'أعمال أخرى مفتوحة';

  @override
  String get missionsEmpty => 'لا شيء يحتاجك الآن';

  @override
  String get missionsEmptyHint =>
      'عند إسناد عمل أو نشره أو حلول موعده، سيظهر هنا.';

  @override
  String get missionsPartialTitle => 'تعذّر تحميل بعض القوائم';

  @override
  String missionsPartialBody(String sources) {
    return 'هذه المصادر غير متاحة الآن: $sources. الأعداد أعلاه غير مكتملة.';
  }

  @override
  String missionsCachedAt(String date) {
    return 'تُعرض آخر قائمة محفوظة من $date.';
  }

  @override
  String missionsDueOn(String date) {
    return 'الاستحقاق $date';
  }

  @override
  String missionsForYouAs(String role) {
    return 'بصفتك $role';
  }

  @override
  String get missionsPriorityCritical => 'حرجة';

  @override
  String get missionsPriorityHigh => 'أولوية عالية';

  @override
  String get missionsPriorityNormal => 'عادية';

  @override
  String get missionsStatusOverdue => 'متأخرة';

  @override
  String get missionsStatusDueSoon => 'مستحقة قريبًا';

  @override
  String get missionsStatusUpcoming => 'مجدولة';

  @override
  String get missionsStatusActionRequired => 'إجراء مطلوب';

  @override
  String get missionsRoleStudent => 'طالب';

  @override
  String get missionsRoleTeacher => 'معلّم';

  @override
  String get missionsRoleGuardian => 'وليّ أمر';

  @override
  String get missionsRoleAdministrator => 'الإدارة';

  @override
  String get missionsRoleFinance => 'المالية';

  @override
  String get missionsSourceHomework => 'الواجبات';

  @override
  String get missionsSourceAttendance => 'الحضور';

  @override
  String get missionsSourceRecovery => 'استعادة الحساب';

  @override
  String get missionsSourceAdmissions => 'القبول';

  @override
  String get missionsSourceHr => 'إجازات الموظفين';

  @override
  String get missionsSourceFinance => 'المالية';

  @override
  String get missionsOnWebOnly =>
      'تُنجز هذه المهمة في بوابة المدرسة على شاشة أكبر.';
}
