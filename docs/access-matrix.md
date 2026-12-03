# Access matrix

Generated from the live `roles`, `permissions` and `role_permissions` tables by
`tests/access-matrix.php`. Do not edit the generated block by hand: run
`php tests/access-matrix.php --write`.

**Restrictions that are not visible in a permission list**

- A guardian portal identity additionally requires a *verified, non-revoked* relationship link
  (migration 090). A data-entry draft link grants nothing, and revocation takes access away
  the moment it is recorded.
- A learner sees only their own record, and a guardian only the children returned for that
  guardian; no portal route accepts an identity from the query string.
- `reflections.write` is the learner's own voice and is deliberately not held by any staff
  role, including the administrator.

<!-- access-matrix:start -->
## Permission catalogue

Every permission the application knows, with its bilingual label and module. A permission that appears here but on no role is a permission no account can exercise.

| Code | English | Arabic | Module |
| --- | --- | --- | --- |
| `academic_years.close` | Close Academic Years | إغلاق الأعوام الدراسية | `academic_years` |
| `academic_years.manage` | Manage Academic Years | إدارة الأعوام الدراسية | `academic_years` |
| `academic_years.view` | View Academic Years | عرض الأعوام الدراسية | `academic_years` |
| `collaboration.manage` | Create and deactivate planning spaces | إنشاء مساحات التخطيط وتعطيلها | `academics` |
| `collaboration.post` | Post notes and replies in planning spaces | نشر الملاحظات والردود في مساحات التخطيط | `academics` |
| `collaboration.view` | Read shared planning spaces | قراءة مساحات التخطيط المشترك | `academics` |
| `curriculum.approve` | Approve or archive curriculum plans | اعتماد خطط المنهج أو أرشفتها | `academics` |
| `curriculum.manage` | Create and edit curriculum plans | إنشاء خطط المنهج وتعديلها | `academics` |
| `curriculum.view` | View curriculum plans and coverage | عرض خطط المنهج ونسب التغطية | `academics` |
| `teacher.insights.view` | View educational attention insights | عرض مؤشرات اهتمام المعلم | `academics` |
| `teacher.observations.manage` | Record private teacher observations | تسجيل ملاحظات المعلم الخاصة | `academics` |
| `activity_log.view` | View Activity Log | عرض سجل النشاط | `activity_log` |
| `admissions.convert` | Convert Applicants to Students | تحويل المتقدمين لطلاب رسميين | `admissions` |
| `admissions.manage` | Manage Admissions | إدارة القبول والتسجيل | `admissions` |
| `admissions.view` | View Admissions | عرض طلبات القبول | `admissions` |
| `assignments.manage` | Manage Assignments | إدارة التكليفات | `assignments` |
| `assignments.view` | View Assignments | عرض التكليفات | `assignments` |
| `attendance.manage` | Manage Attendance | إدارة سجل الحضور | `attendance` |
| `attendance.view` | View Attendance | عرض سجل الحضور | `attendance` |
| `backups.restore` | Restore Backups | استعادة النسخ الاحتياطية | `backups` |
| `backups.run` | Run Backups | إنشاء نسخ احتياطية | `backups` |
| `calendar.manage` | Add calendar events | إضافة فعاليات التقويم | `calendar` |
| `calendar.view` | View the school calendar | عرض تقويم المدرسة | `calendar` |
| `classes.manage` | Manage Classes | إدارة الفصول | `classes` |
| `classes.view` | View Classes | عرض الفصول | `classes` |
| `committees.manage` | Manage committees, meetings and actions | إدارة اللجان والاجتماعات والقرارات | `committees` |
| `committees.view` | View committees, meetings and actions | عرض اللجان والاجتماعات والقرارات | `committees` |
| `announcements.manage` | Draft, publish and withdraw announcements | إعداد الإعلانات ونشرها وسحبها | `communication` |
| `announcements.templates` | Maintain bilingual announcement templates | إدارة قوالب الإعلانات ثنائية اللغة | `communication` |
| `announcements.view` | Read school announcements | قراءة إعلانات المدرسة | `communication` |
| `data.manage` | Manage data ownership and the data dictionary | إدارة ملكية البيانات وقاموس البيانات | `data` |
| `sources.manage` | Record, review and retire institutional sources | تسجيل مصادر البيانات ومراجعتها وسحبها | `data` |
| `sources.view` | View the institutional source registry | عرض سجل مصادر البيانات المؤسسية | `data` |
| `exams.manage` | Manage Exams & Grades | إدارة الامتحانات والدرجات | `exams` |
| `exams.publish` | Publish or withdraw exam results | نشر نتائج الامتحانات أو سحبها | `exams` |
| `exams.view` | View Exams & Grades | عرض الامتحانات والدرجات | `exams` |
| `executive.configure` | Configure Executive Office | تهيئة المكتب التنفيذي | `executive` |
| `executive.correspondence.manage` | Manage official correspondence | إدارة المراسلات الرسمية | `executive` |
| `executive.correspondence.view` | View official correspondence | عرض المراسلات الرسمية | `executive` |
| `executive.decisions.approve` | Approve and issue executive decisions | اعتماد وإصدار القرارات التنفيذية | `executive` |
| `executive.decisions.view` | View executive decisions | عرض القرارات التنفيذية | `executive` |
| `executive.delegations.manage` | Manage delegated authority | إدارة التفويضات | `executive` |
| `executive.delegations.view` | View delegated authority | عرض التفويضات | `executive` |
| `executive.documents.confidential` | Access confidential executive documents | الوصول إلى الوثائق التنفيذية المقيدة | `executive` |
| `executive.documents.manage` | Manage executive documents | إدارة وثائق المكتب التنفيذي | `executive` |
| `executive.documents.view` | View executive documents | عرض وثائق المكتب التنفيذي | `executive` |
| `executive.manage` | Manage Executive Office | إدارة المكتب التنفيذي | `executive` |
| `executive.meetings.manage` | Manage executive meetings | إدارة الاجتماعات التنفيذية | `executive` |
| `executive.meetings.view` | View executive meetings | عرض الاجتماعات التنفيذية | `executive` |
| `executive.reports.view` | View executive reports | عرض تقارير المكتب التنفيذي | `executive` |
| `executive.requests.process` | Process administrative requests | معالجة الطلبات الإدارية | `executive` |
| `executive.tasks.manage` | Create and assign executive tasks | إنشاء وإسناد المهام التنفيذية | `executive` |
| `executive.tasks.review` | Review and verify executive tasks | مراجعة واعتماد المهام التنفيذية | `executive` |
| `executive.view` | View Executive Office | عرض المكتب التنفيذي | `executive` |
| `facilities.manage` | Manage buildings, floors and room locations | إدارة المباني والأدوار ومواقع القاعات | `facilities` |
| `facilities.view` | View buildings, floors and room locations | عرض المباني والأدوار ومواقع القاعات | `facilities` |
| `finance.approve` | Approve waivers, close finance periods and set limits | اعتماد الإعفاءات وإغلاق الفترات المالية | `finance` |
| `finance.manage` | Manage Fees & Invoices | إدارة الرسوم وتسجيل الدفعات | `finance` |
| `finance.view` | View Invoices & Fees | عرض الفواتير والرسوم | `finance` |
| `grades.manage` | Manage Grades | إدارة الصفوف | `grades` |
| `grades.view` | View Grades | عرض الصفوف | `grades` |
| `help.manage` | Review and answer help feedback | مراجعة ملاحظات المساعدة والرد عليها | `help` |
| `homework.manage` | Create and review homework | إنشاء ومراجعة الواجبات | `homework` |
| `homework.view` | View homework | عرض الواجبات | `homework` |
| `hr.manage` | Manage Staff & Leaves | إدارة شؤون الموظفين والإجازات | `hr` |
| `hr.view` | View Staff HR & Leaves | عرض شؤون الموظفين والإجازات | `hr` |
| `library.manage` | Manage Library Catalog | إدارة كتب المكتبة وتسجيل الإعارات | `library` |
| `library.view` | View Library Catalog | عرض كتب المكتبة والإعارات | `library` |
| `assets.manage` | Register, edit and retire assets | تسجيل الأصول وتعديلها وإخراجها من الخدمة | `operations` |
| `assets.view` | View the asset register | عرض سجل الأصول | `operations` |
| `front_office.manage` | Record, assign and resolve front office requests | تسجيل طلبات مكتب الاستقبال وإسنادها ومعالجتها | `operations` |
| `front_office.view` | View front office requests and the visitor log | عرض طلبات مكتب الاستقبال وسجل الزوار | `operations` |
| `gate.manage` | Release learners and record departures | تسليم الطلاب وتسجيل المغادرة | `operations` |
| `gate.view` | View the gate board and pickup authorizations | عرض لوحة البوابة وتفويضات الاستلام | `operations` |
| `improvement.manage` | Create and run improvement plans | إنشاء خطط التحسين وتنفيذها | `operations` |
| `improvement.review` | Review improvement goals | مراجعة أهداف التحسين | `operations` |
| `improvement.view` | View school improvement plans | عرض خطط تحسين المدرسة | `operations` |
| `maintenance.manage` | Report, assign and complete maintenance | تسجيل طلبات الصيانة وإسنادها وإنجازها | `operations` |
| `maintenance.view` | View maintenance requests | عرض طلبات الصيانة | `operations` |
| `pickup.manage` | Manage pickup authorizations and restrictions | إدارة تفويضات الاستلام والقيود | `operations` |
| `guardians.manage` | Manage Guardians | إدارة أولياء الأمور | `people` |
| `guardians.verify` | Verify or revoke guardian relationships | التحقق من صلة ولي الأمر وإلغاؤها | `people` |
| `guardians.view` | View Guardians | عرض أولياء الأمور | `people` |
| `platform.manage` | Operate the multi-school platform | إدارة منصة المدارس | `platform` |
| `platform.schools.view` | View the school registry | عرض سجل المدارس | `platform` |
| `portal.family` | Access Family Portal | دخول بوابة أولياء الأمور | `portal` |
| `portal.student` | Access Student Portal | دخول بوابة الطالب | `portal` |
| `portal.teacher` | Access Teacher Workspace | دخول مساحة المعلم الأكاديمية | `portal` |
| `privacy.manage` | Record consents, requests and breaches | تسجيل الموافقات وطلبات أصحاب البيانات والحوادث | `privacy` |
| `privacy.view` | View the privacy register | عرض سجل الخصوصية | `privacy` |
| `projects.evaluate` | Evaluate project work | تقييم أعمال المشاريع | `projects` |
| `projects.manage` | Create and manage projects | إنشاء المشاريع وإدارتها | `projects` |
| `projects.view` | View projects | عرض المشاريع | `projects` |
| `records.approve` | Approve retention disposals | اعتماد إتلاف السجلات | `records` |
| `records.manage` | Manage retention policies and legal holds | إدارة سياسات الاحتفاظ والحجز القانوني | `records` |
| `reports.export` | Export Reports | تصدير التقارير | `reports` |
| `reports.view` | View Reports | عرض التقارير | `reports` |
| `rubrics.manage` | Record classroom observations | تسجيل الملاحظات الصفية | `rubrics` |
| `rubrics.view` | View classroom-performance rubrics | عرض بطاقات الأداء الصفي | `rubrics` |
| `emergency.approve` | Approve and retire emergency plans | اعتماد خطط الطوارئ وإنهاء العمل بها | `safety` |
| `emergency.manage` | Draft emergency plans and record drills | إعداد خطط الطوارئ وتسجيل التدريبات | `safety` |
| `emergency.view` | View emergency plans and drill records | عرض خطط الطوارئ وسجلات التدريبات | `safety` |
| `safety.manage` | Record inspections, checklist items and findings | تسجيل عمليات التفتيش وقوائم الفحص والملاحظات | `safety` |
| `safety.verify` | Verify corrections and close inspections | التحقق من التصحيحات وإتمام التفتيش | `safety` |
| `safety.view` | View safety inspections and findings | عرض عمليات تفتيش السلامة والملاحظات | `safety` |
| `access.review` | Run access reviews | مراجعة صلاحيات الوصول | `security` |
| `offboarding.manage` | Offboard accounts and revoke access | إنهاء حسابات الموظفين وسحب الوصول | `security` |
| `modules.manage` | Manage Installed Modules | إدارة تفعيل وحدات المنصة | `settings` |
| `settings.manage` | Manage Settings | إدارة الإعدادات | `settings` |
| `students.archive` | Archive Students | أرشفة الطلاب | `students` |
| `students.create` | Add Students | إضافة طلاب | `students` |
| `students.edit` | Edit Students | تعديل بيانات الطلاب | `students` |
| `students.promote` | Promote Students | ترفيع الطلاب | `students` |
| `students.restore` | Restore Students | استعادة الطلاب | `students` |
| `students.view` | View Students | عرض الطلاب | `students` |
| `subjects.manage` | Manage Subjects | إدارة المواد | `subjects` |
| `subjects.view` | View Subjects | عرض المواد | `subjects` |
| `teachers.archive` | Archive Teachers | أرشفة المعلمين | `teachers` |
| `teachers.create` | Add Teachers | إضافة معلمين | `teachers` |
| `teachers.edit` | Edit Teachers | تعديل بيانات المعلمين | `teachers` |
| `teachers.view` | View Teachers | عرض المعلمين | `teachers` |
| `timetable.manage` | Manage Timetable | إدارة الجدول الدراسي | `timetable` |
| `timetable.rooms` | Manage rooms | إدارة القاعات | `timetable` |
| `timetable.view` | View Timetable | عرض الجدول الدراسي | `timetable` |
| `transport.manage` | Manage Transport Routes | إدارة خطوط النقل والحافلات | `transport` |
| `transport.view` | View Transport Routes | عرض خطوط النقل والحافلات | `transport` |
| `trips.approve` | Approve, complete and cancel trips | اعتماد الرحلات وإتمامها وإلغاؤها | `trips` |
| `trips.manage` | Plan trips and record guardian decisions | تخطيط الرحلات وتسجيل قرارات أولياء الأمور | `trips` |
| `trips.view` | View trips, activities and participant consent | عرض الرحلات والأنشطة وموافقات المشاركين | `trips` |
| `users.manage` | Manage Users | إدارة المستخدمين | `users` |
| `affairs.view` | View the Student Affairs workspace | عرض مساحة شؤون الطلاب | `welfare` |
| `health.manage` | Manage Student Health Records | إدارة السجلات الصحية للطلاب | `welfare` |
| `health.view` | View Student Health Records | عرض السجلات الصحية للطلاب | `welfare` |
| `reflections.view` | Read reflections shared with staff | قراءة التأملات المشتركة مع الموظفين | `welfare` |
| `reflections.write` | Write the learner's own reflections | كتابة تأملات الطالب الخاصة | `welfare` |
| `welfare.manage` | Manage Student Welfare | إدارة رعاية الطلاب | `welfare` |
| `welfare.view` | View Student Welfare | عرض رعاية الطلاب | `welfare` |

## Roles

Each role lists the permission codes it actually holds, grouped by module. The count is the number of grants, not the number of modules.

### accountant -- Accountant / المحاسب المالي

**12 of 137 permissions.**

- **communication** (1): `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **finance** (2): `finance.manage`, `finance.view`

- **operations** (4): `assets.view`, `front_office.view`, `maintenance.manage`, `maintenance.view`

- **reports** (2): `reports.export`, `reports.view`

- **students** (1): `students.view`

### admin -- Administrator / مدير النظام

**134 of 137 permissions.**

- **academic_years** (3): `academic_years.close`, `academic_years.manage`, `academic_years.view`

- **academics** (8): `collaboration.manage`, `collaboration.post`, `collaboration.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `teacher.insights.view`, `teacher.observations.manage`

- **activity_log** (1): `activity_log.view`

- **admissions** (3): `admissions.convert`, `admissions.manage`, `admissions.view`

- **assignments** (2): `assignments.manage`, `assignments.view`

- **attendance** (2): `attendance.manage`, `attendance.view`

- **backups** (2): `backups.restore`, `backups.run`

- **calendar** (2): `calendar.manage`, `calendar.view`

- **classes** (2): `classes.manage`, `classes.view`

- **committees** (2): `committees.manage`, `committees.view`

- **communication** (3): `announcements.manage`, `announcements.templates`, `announcements.view`

- **data** (3): `data.manage`, `sources.manage`, `sources.view`

- **exams** (3): `exams.manage`, `exams.publish`, `exams.view`

- **executive** (18): `executive.configure`, `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`

- **facilities** (2): `facilities.manage`, `facilities.view`

- **finance** (3): `finance.approve`, `finance.manage`, `finance.view`

- **grades** (2): `grades.manage`, `grades.view`

- **help** (1): `help.manage`

- **homework** (2): `homework.manage`, `homework.view`

- **hr** (2): `hr.manage`, `hr.view`

- **library** (2): `library.manage`, `library.view`

- **operations** (12): `assets.manage`, `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `maintenance.manage`, `maintenance.view`, `pickup.manage`

- **people** (3): `guardians.manage`, `guardians.verify`, `guardians.view`

- **portal** (3): `portal.family`, `portal.student`, `portal.teacher`

- **privacy** (2): `privacy.manage`, `privacy.view`

- **projects** (3): `projects.evaluate`, `projects.manage`, `projects.view`

- **records** (2): `records.approve`, `records.manage`

- **reports** (2): `reports.export`, `reports.view`

- **rubrics** (2): `rubrics.manage`, `rubrics.view`

- **safety** (6): `emergency.approve`, `emergency.manage`, `emergency.view`, `safety.manage`, `safety.verify`, `safety.view`

- **security** (2): `access.review`, `offboarding.manage`

- **settings** (2): `modules.manage`, `settings.manage`

- **students** (6): `students.archive`, `students.create`, `students.edit`, `students.promote`, `students.restore`, `students.view`

- **subjects** (2): `subjects.manage`, `subjects.view`

- **teachers** (4): `teachers.archive`, `teachers.create`, `teachers.edit`, `teachers.view`

- **timetable** (3): `timetable.manage`, `timetable.rooms`, `timetable.view`

- **transport** (2): `transport.manage`, `transport.view`

- **trips** (3): `trips.approve`, `trips.manage`, `trips.view`

- **users** (1): `users.manage`

- **welfare** (6): `affairs.view`, `health.manage`, `health.view`, `reflections.view`, `welfare.manage`, `welfare.view`

### admissions -- Admissions Officer / مسؤول القبول والتسجيل

**15 of 137 permissions.**

- **academic_years** (1): `academic_years.view`

- **admissions** (3): `admissions.convert`, `admissions.manage`, `admissions.view`

- **communication** (1): `announcements.view`

- **grades** (1): `grades.view`

- **operations** (6): `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `maintenance.view`

- **people** (2): `guardians.manage`, `guardians.view`

- **students** (1): `students.view`

### attendance_officer -- Attendance Supervisor / مسؤول الغياب والحضور

**15 of 137 permissions.**

- **attendance** (2): `attendance.manage`, `attendance.view`

- **classes** (1): `classes.view`

- **communication** (1): `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **grades** (1): `grades.view`

- **operations** (5): `assets.view`, `front_office.view`, `gate.manage`, `gate.view`, `maintenance.view`

- **reports** (1): `reports.view`

- **students** (1): `students.view`

- **timetable** (1): `timetable.view`

### auditor -- Read-only Auditor / مدقق / مراجع خارجي

**51 of 137 permissions.**

- **academic_years** (1): `academic_years.view`

- **academics** (3): `collaboration.view`, `curriculum.view`, `teacher.insights.view`

- **activity_log** (1): `activity_log.view`

- **admissions** (1): `admissions.view`

- **assignments** (1): `assignments.view`

- **attendance** (1): `attendance.view`

- **calendar** (1): `calendar.view`

- **classes** (1): `classes.view`

- **committees** (1): `committees.view`

- **communication** (1): `announcements.view`

- **data** (1): `sources.view`

- **exams** (1): `exams.view`

- **executive** (7): `executive.correspondence.view`, `executive.decisions.view`, `executive.delegations.view`, `executive.documents.view`, `executive.meetings.view`, `executive.reports.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **finance** (1): `finance.view`

- **grades** (1): `grades.view`

- **homework** (1): `homework.view`

- **hr** (1): `hr.view`

- **library** (1): `library.view`

- **operations** (5): `assets.view`, `front_office.view`, `gate.view`, `improvement.view`, `maintenance.view`

- **people** (1): `guardians.view`

- **privacy** (1): `privacy.view`

- **projects** (1): `projects.view`

- **reports** (1): `reports.view`

- **rubrics** (1): `rubrics.view`

- **safety** (2): `emergency.view`, `safety.view`

- **security** (2): `access.review`, `offboarding.manage`

- **students** (1): `students.view`

- **subjects** (1): `subjects.view`

- **teachers** (1): `teachers.view`

- **timetable** (1): `timetable.view`

- **transport** (1): `transport.view`

- **trips** (1): `trips.view`

- **welfare** (4): `affairs.view`, `health.view`, `reflections.view`, `welfare.view`

### class_teacher -- Class Teacher / رائد الفصل

**30 of 137 permissions.**

- **academics** (6): `collaboration.post`, `collaboration.view`, `curriculum.manage`, `curriculum.view`, `teacher.insights.view`, `teacher.observations.manage`

- **calendar** (1): `calendar.view`

- **committees** (1): `committees.view`

- **communication** (1): `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **homework** (2): `homework.manage`, `homework.view`

- **operations** (6): `assets.view`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.view`, `maintenance.view`

- **people** (1): `guardians.view`

- **projects** (2): `projects.evaluate`, `projects.view`

- **rubrics** (2): `rubrics.manage`, `rubrics.view`

- **safety** (2): `emergency.view`, `safety.view`

- **trips** (1): `trips.view`

- **welfare** (2): `reflections.view`, `welfare.manage`

### director -- Academic Director / المشرف الأكاديمي

**83 of 137 permissions.**

- **academic_years** (1): `academic_years.manage`

- **academics** (8): `collaboration.manage`, `collaboration.post`, `collaboration.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `teacher.insights.view`, `teacher.observations.manage`

- **assignments** (1): `assignments.manage`

- **calendar** (2): `calendar.manage`, `calendar.view`

- **classes** (1): `classes.manage`

- **committees** (2): `committees.manage`, `committees.view`

- **communication** (3): `announcements.manage`, `announcements.templates`, `announcements.view`

- **data** (2): `data.manage`, `sources.view`

- **executive** (17): `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`

- **facilities** (2): `facilities.manage`, `facilities.view`

- **finance** (1): `finance.approve`

- **grades** (1): `grades.manage`

- **help** (1): `help.manage`

- **homework** (2): `homework.manage`, `homework.view`

- **operations** (12): `assets.manage`, `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `maintenance.manage`, `maintenance.view`, `pickup.manage`

- **privacy** (1): `privacy.view`

- **projects** (3): `projects.evaluate`, `projects.manage`, `projects.view`

- **records** (2): `records.approve`, `records.manage`

- **reports** (1): `reports.export`

- **rubrics** (2): `rubrics.manage`, `rubrics.view`

- **safety** (6): `emergency.approve`, `emergency.manage`, `emergency.view`, `safety.manage`, `safety.verify`, `safety.view`

- **security** (2): `access.review`, `offboarding.manage`

- **students** (1): `students.view`

- **subjects** (1): `subjects.manage`

- **teachers** (1): `teachers.view`

- **timetable** (1): `timetable.rooms`

- **trips** (3): `trips.approve`, `trips.manage`, `trips.view`

- **welfare** (3): `affairs.view`, `health.view`, `reflections.view`

### health_officer -- Health Officer / الزائرة الصحية / الطبيب

**18 of 137 permissions.**

- **communication** (1): `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **operations** (5): `assets.view`, `front_office.view`, `gate.manage`, `gate.view`, `maintenance.view`

- **safety** (4): `emergency.manage`, `emergency.view`, `safety.manage`, `safety.view`

- **students** (1): `students.view`

- **trips** (1): `trips.view`

- **welfare** (4): `health.manage`, `health.view`, `welfare.manage`, `welfare.view`

### hr_officer -- HR Manager / مسؤول الموارد البشرية

**18 of 137 permissions.**

- **attendance** (1): `attendance.view`

- **committees** (1): `committees.view`

- **communication** (2): `announcements.manage`, `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **hr** (2): `hr.manage`, `hr.view`

- **operations** (4): `assets.view`, `front_office.view`, `improvement.view`, `maintenance.view`

- **reports** (1): `reports.view`

- **security** (2): `access.review`, `offboarding.manage`

- **teachers** (3): `teachers.create`, `teachers.edit`, `teachers.view`

### librarian -- Librarian / أمين المكتبة

**11 of 137 permissions.**

- **communication** (1): `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **library** (2): `library.manage`, `library.view`

- **operations** (3): `assets.view`, `front_office.view`, `maintenance.view`

- **students** (1): `students.view`

- **teachers** (1): `teachers.view`

### owner -- School Owner / Board / مالك المدرسة / مجلس الإدارة

**113 of 137 permissions.**

- **academic_years** (1): `academic_years.view`

- **academics** (8): `collaboration.manage`, `collaboration.post`, `collaboration.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `teacher.insights.view`, `teacher.observations.manage`

- **activity_log** (1): `activity_log.view`

- **admissions** (3): `admissions.convert`, `admissions.manage`, `admissions.view`

- **assignments** (1): `assignments.view`

- **attendance** (1): `attendance.view`

- **backups** (1): `backups.run`

- **calendar** (2): `calendar.manage`, `calendar.view`

- **classes** (1): `classes.view`

- **committees** (2): `committees.manage`, `committees.view`

- **communication** (3): `announcements.manage`, `announcements.templates`, `announcements.view`

- **data** (3): `data.manage`, `sources.manage`, `sources.view`

- **exams** (2): `exams.publish`, `exams.view`

- **executive** (18): `executive.configure`, `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`

- **facilities** (2): `facilities.manage`, `facilities.view`

- **finance** (3): `finance.approve`, `finance.manage`, `finance.view`

- **grades** (1): `grades.view`

- **help** (1): `help.manage`

- **homework** (2): `homework.manage`, `homework.view`

- **hr** (2): `hr.manage`, `hr.view`

- **library** (2): `library.manage`, `library.view`

- **operations** (12): `assets.manage`, `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `maintenance.manage`, `maintenance.view`, `pickup.manage`

- **people** (3): `guardians.manage`, `guardians.verify`, `guardians.view`

- **portal** (3): `portal.family`, `portal.student`, `portal.teacher`

- **privacy** (2): `privacy.manage`, `privacy.view`

- **projects** (3): `projects.evaluate`, `projects.manage`, `projects.view`

- **records** (2): `records.approve`, `records.manage`

- **reports** (2): `reports.export`, `reports.view`

- **rubrics** (2): `rubrics.manage`, `rubrics.view`

- **safety** (6): `emergency.approve`, `emergency.manage`, `emergency.view`, `safety.manage`, `safety.verify`, `safety.view`

- **security** (2): `access.review`, `offboarding.manage`

- **settings** (1): `modules.manage`

- **students** (1): `students.view`

- **subjects** (1): `subjects.view`

- **teachers** (1): `teachers.view`

- **timetable** (2): `timetable.rooms`, `timetable.view`

- **transport** (2): `transport.manage`, `transport.view`

- **trips** (3): `trips.approve`, `trips.manage`, `trips.view`

- **welfare** (5): `affairs.view`, `health.manage`, `health.view`, `reflections.view`, `welfare.view`

### parent -- Parent / Guardian / ولي الأمر

**2 of 137 permissions.**

- **communication** (1): `announcements.view`

- **portal** (1): `portal.family`

### platform_admin -- Platform Administrator / مسؤول المنصة

**2 of 137 permissions.**

- **platform** (2): `platform.manage`, `platform.schools.view`

### principal -- School Principal / مدير المدرسة

**99 of 137 permissions.**

- **academic_years** (1): `academic_years.view`

- **academics** (8): `collaboration.manage`, `collaboration.post`, `collaboration.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `teacher.insights.view`, `teacher.observations.manage`

- **activity_log** (1): `activity_log.view`

- **admissions** (1): `admissions.view`

- **assignments** (1): `assignments.view`

- **attendance** (1): `attendance.view`

- **calendar** (2): `calendar.manage`, `calendar.view`

- **classes** (1): `classes.view`

- **committees** (2): `committees.manage`, `committees.view`

- **communication** (3): `announcements.manage`, `announcements.templates`, `announcements.view`

- **data** (3): `data.manage`, `sources.manage`, `sources.view`

- **exams** (2): `exams.publish`, `exams.view`

- **executive** (17): `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`

- **facilities** (2): `facilities.manage`, `facilities.view`

- **finance** (2): `finance.approve`, `finance.view`

- **grades** (1): `grades.view`

- **help** (1): `help.manage`

- **homework** (2): `homework.manage`, `homework.view`

- **hr** (1): `hr.view`

- **library** (1): `library.view`

- **operations** (12): `assets.manage`, `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `maintenance.manage`, `maintenance.view`, `pickup.manage`

- **people** (2): `guardians.verify`, `guardians.view`

- **privacy** (2): `privacy.manage`, `privacy.view`

- **projects** (3): `projects.evaluate`, `projects.manage`, `projects.view`

- **records** (2): `records.approve`, `records.manage`

- **reports** (2): `reports.export`, `reports.view`

- **rubrics** (2): `rubrics.manage`, `rubrics.view`

- **safety** (6): `emergency.approve`, `emergency.manage`, `emergency.view`, `safety.manage`, `safety.verify`, `safety.view`

- **security** (2): `access.review`, `offboarding.manage`

- **students** (1): `students.view`

- **subjects** (1): `subjects.view`

- **teachers** (1): `teachers.view`

- **timetable** (2): `timetable.rooms`, `timetable.view`

- **transport** (1): `transport.view`

- **trips** (3): `trips.approve`, `trips.manage`, `trips.view`

- **welfare** (4): `affairs.view`, `health.view`, `reflections.view`, `welfare.view`

### registrar -- Registrar / مسجل شؤون الطلاب

**35 of 137 permissions.**

- **academic_years** (1): `academic_years.view`

- **academics** (4): `collaboration.post`, `collaboration.view`, `curriculum.manage`, `curriculum.view`

- **classes** (1): `classes.view`

- **committees** (1): `committees.view`

- **communication** (2): `announcements.manage`, `announcements.view`

- **exams** (1): `exams.publish`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **grades** (1): `grades.view`

- **operations** (9): `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.view`, `maintenance.manage`, `maintenance.view`, `pickup.manage`

- **people** (3): `guardians.manage`, `guardians.verify`, `guardians.view`

- **reports** (1): `reports.view`

- **safety** (2): `emergency.view`, `safety.view`

- **students** (5): `students.archive`, `students.create`, `students.edit`, `students.restore`, `students.view`

- **trips** (1): `trips.view`

### staff -- Staff / موظف

**37 of 137 permissions.**

- **academic_years** (1): `academic_years.view`

- **academics** (2): `collaboration.post`, `collaboration.view`

- **activity_log** (1): `activity_log.view`

- **assignments** (1): `assignments.view`

- **attendance** (2): `attendance.manage`, `attendance.view`

- **calendar** (1): `calendar.view`

- **classes** (1): `classes.view`

- **committees** (1): `committees.view`

- **communication** (1): `announcements.view`

- **exams** (1): `exams.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **grades** (1): `grades.view`

- **homework** (1): `homework.view`

- **operations** (6): `assets.view`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.view`, `maintenance.view`

- **projects** (1): `projects.view`

- **reports** (2): `reports.export`, `reports.view`

- **rubrics** (1): `rubrics.view`

- **safety** (2): `emergency.view`, `safety.view`

- **students** (3): `students.create`, `students.edit`, `students.view`

- **subjects** (1): `subjects.view`

- **teachers** (1): `teachers.view`

- **timetable** (1): `timetable.view`

- **trips** (1): `trips.view`

- **welfare** (1): `welfare.view`

### student -- Student / الطالب

**3 of 137 permissions.**

- **communication** (1): `announcements.view`

- **portal** (1): `portal.student`

- **welfare** (1): `reflections.write`

### student_affairs -- Student Affairs Officer / أخصائي شؤون الطلاب

**37 of 137 permissions.**

- **academics** (3): `collaboration.post`, `collaboration.view`, `curriculum.view`

- **attendance** (1): `attendance.view`

- **calendar** (1): `calendar.view`

- **committees** (1): `committees.view`

- **communication** (1): `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **homework** (1): `homework.view`

- **operations** (8): `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.view`, `maintenance.view`, `pickup.manage`

- **people** (1): `guardians.view`

- **projects** (1): `projects.view`

- **reports** (1): `reports.view`

- **rubrics** (1): `rubrics.view`

- **safety** (4): `emergency.manage`, `emergency.view`, `safety.manage`, `safety.view`

- **students** (2): `students.edit`, `students.view`

- **trips** (2): `trips.manage`, `trips.view`

- **welfare** (6): `affairs.view`, `health.manage`, `health.view`, `reflections.view`, `welfare.manage`, `welfare.view`

### teacher -- Teacher / معلم

**41 of 137 permissions.**

- **academics** (6): `collaboration.post`, `collaboration.view`, `curriculum.manage`, `curriculum.view`, `teacher.insights.view`, `teacher.observations.manage`

- **assignments** (1): `assignments.view`

- **attendance** (2): `attendance.manage`, `attendance.view`

- **calendar** (1): `calendar.view`

- **classes** (1): `classes.view`

- **committees** (1): `committees.view`

- **communication** (1): `announcements.view`

- **exams** (2): `exams.manage`, `exams.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **grades** (1): `grades.view`

- **homework** (2): `homework.manage`, `homework.view`

- **operations** (6): `assets.view`, `front_office.view`, `gate.manage`, `gate.view`, `improvement.view`, `maintenance.view`

- **portal** (1): `portal.teacher`

- **projects** (2): `projects.evaluate`, `projects.view`

- **reports** (1): `reports.view`

- **rubrics** (2): `rubrics.manage`, `rubrics.view`

- **safety** (2): `emergency.view`, `safety.view`

- **students** (1): `students.view`

- **subjects** (1): `subjects.view`

- **timetable** (1): `timetable.view`

- **trips** (1): `trips.view`

- **welfare** (2): `reflections.view`, `welfare.view`

### transport_manager -- Transport Supervisor / مشرف النقل والمواصلات

**19 of 137 permissions.**

- **communication** (1): `announcements.view`

- **executive** (2): `executive.delegations.view`, `executive.view`

- **facilities** (1): `facilities.view`

- **operations** (6): `assets.view`, `front_office.view`, `gate.manage`, `gate.view`, `maintenance.manage`, `maintenance.view`

- **safety** (4): `emergency.manage`, `emergency.view`, `safety.manage`, `safety.view`

- **students** (1): `students.view`

- **transport** (2): `transport.manage`, `transport.view`

- **trips** (2): `trips.manage`, `trips.view`

<!-- access-matrix:end -->
