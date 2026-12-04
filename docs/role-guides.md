# Role guides

Generated from the live `roles`, `permissions` and `role_permissions` tables and the
sidebar definition in `app/helpers/functions.php` by `tests/role-guides.php`.
Do not edit the generated block by hand: run `php tests/role-guides.php --write`.

Each guide names the screens the role may actually open. Nothing is promised here that the
request guard would refuse.

<!-- role-guides:start -->
### Accountant / المحاسب المالي (`accountant`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.finance](/finance) — `/finance`
- [nav.finance_governance](/finance/governance) — `/finance/governance`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`

**Rights your role holds (12).**

`announcements.view`, `assets.view`, `executive.delegations.view`, `executive.view`, `finance.manage`, `finance.view`, `front_office.view`, `maintenance.manage`, `maintenance.view`, `reports.export`, `reports.view`, `students.view`

### Administrator / مدير النظام (`admin`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.academic_years](/academic-years) — `/academic-years`
- [nav.grades](/grades) — `/grades`
- [nav.subjects](/subjects) — `/subjects`
- [nav.classes](/classes) — `/classes`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.timetable](/timetable) — `/timetable`
- [nav.assessments](/assessments) — `/assessments`
- [nav.baccalaureate](/baccalaureate) — `/baccalaureate`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.guardians](/guardians) — `/guardians`
- [nav.teachers](/teachers) — `/teachers`
- [nav.users](/users) — `/users`
- [nav.recovery_queue](/recovery-queue) — `/recovery-queue`
- [nav.committees](/committees) — `/committees`
- [nav.admissions](/admissions) — `/admissions`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.approvals](/approvals) — `/approvals`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.access_reviews](/access-reviews) — `/access-reviews`
- [nav.offboarding](/offboarding) — `/offboarding`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.assignments](/assignments) — `/assignments`
- [nav.exams](/exams) — `/exams`
- [nav.exams_administration](/exams/administration) — `/exams/administration`
- [nav.promotion](/students/promotion) — `/students/promotion`
- [nav.transport](/transport) — `/transport`
- [nav.library](/library) — `/library`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.student_affairs](/student-affairs) — `/student-affairs`
- [nav.interventions](/interventions) — `/interventions`
- [nav.health](/welfare/health) — `/welfare/health`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.finance](/finance) — `/finance`
- [nav.finance_governance](/finance/governance) — `/finance/governance`
- [nav.retention](/records/retention) — `/records/retention`
- [nav.data_governance](/data-governance) — `/data-governance`
- [nav.privacy](/privacy) — `/privacy`
- [nav.sources](/sources) — `/sources`
- [nav.identity](/settings/identity) — `/settings/identity`
- [nav.hr](/hr) — `/hr`
- [nav.workspaces](/portal) — `/portal`
- [nav.portal_teacher](/portal/teacher) — `/portal/teacher`
- [nav.portal_student](/portal/student) — `/portal/student`
- [nav.portal_family](/portal/family) — `/portal/family`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`
- [nav.activity_log](/activity-log) — `/activity-log`
- [nav.settings](/settings/profile) — `/settings/profile`
- [nav.modules](/settings/modules) — `/settings/modules`
- [nav.upgrade](/settings/upgrade) — `/settings/upgrade`
- [nav.backups](/backups) — `/backups`

**Rights your role holds (134).**

`academic_years.close`, `academic_years.manage`, `academic_years.view`, `access.review`, `activity_log.view`, `admissions.convert`, `admissions.manage`, `admissions.view`, `affairs.view`, `announcements.manage`, `announcements.templates`, `announcements.view`, `assets.manage`, `assets.view`, `assignments.manage`, `assignments.view`, `attendance.manage`, `attendance.view`, `backups.restore`, `backups.run`, `calendar.manage`, `calendar.view`, `classes.manage`, `classes.view`, `collaboration.manage`, `collaboration.post`, `collaboration.view`, `committees.manage`, `committees.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `data.manage`, `emergency.approve`, `emergency.manage`, `emergency.view`, `exams.manage`, `exams.publish`, `exams.view`, `executive.configure`, `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`, `facilities.manage`, `facilities.view`, `finance.approve`, `finance.manage`, `finance.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `grades.manage`, `grades.view`, `guardians.manage`, `guardians.verify`, `guardians.view`, `health.manage`, `health.view`, `help.manage`, `homework.manage`, `homework.view`, `hr.manage`, `hr.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `library.manage`, `library.view`, `maintenance.manage`, `maintenance.view`, `modules.manage`, `offboarding.manage`, `pickup.manage`, `portal.family`, `portal.student`, `portal.teacher`, `privacy.manage`, `privacy.view`, `projects.evaluate`, `projects.manage`, `projects.view`, `records.approve`, `records.manage`, `reflections.view`, `reports.export`, `reports.view`, `rubrics.manage`, `rubrics.view`, `safety.manage`, `safety.verify`, `safety.view`, `settings.manage`, `sources.manage`, `sources.view`, `students.archive`, `students.create`, `students.edit`, `students.promote`, `students.restore`, `students.view`, `subjects.manage`, `subjects.view`, `teacher.insights.view`, `teacher.observations.manage`, `teachers.archive`, `teachers.create`, `teachers.edit`, `teachers.view`, `timetable.manage`, `timetable.rooms`, `timetable.view`, `transport.manage`, `transport.view`, `trips.approve`, `trips.manage`, `trips.view`, `users.manage`, `welfare.manage`, `welfare.view`

### Admissions Officer / مسؤول القبول والتسجيل (`admissions`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.academic_years](/academic-years) — `/academic-years`
- [nav.grades](/grades) — `/grades`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.guardians](/guardians) — `/guardians`
- [nav.admissions](/admissions) — `/admissions`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.gate](/gate) — `/gate`

**Rights your role holds (15).**

`academic_years.view`, `admissions.convert`, `admissions.manage`, `admissions.view`, `announcements.view`, `assets.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `grades.view`, `guardians.manage`, `guardians.view`, `maintenance.view`, `students.view`

### Attendance Supervisor / مسؤول الغياب والحضور (`attendance_officer`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.grades](/grades) — `/grades`
- [nav.classes](/classes) — `/classes`
- [nav.timetable](/timetable) — `/timetable`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`

**Rights your role holds (15).**

`announcements.view`, `assets.view`, `attendance.manage`, `attendance.view`, `classes.view`, `executive.delegations.view`, `executive.view`, `front_office.view`, `gate.manage`, `gate.view`, `grades.view`, `maintenance.view`, `reports.view`, `students.view`, `timetable.view`

### Read-only Auditor / مدقق / مراجع خارجي (`auditor`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.academic_years](/academic-years) — `/academic-years`
- [nav.grades](/grades) — `/grades`
- [nav.subjects](/subjects) — `/subjects`
- [nav.classes](/classes) — `/classes`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.timetable](/timetable) — `/timetable`
- [nav.assessments](/assessments) — `/assessments`
- [nav.baccalaureate](/baccalaureate) — `/baccalaureate`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.guardians](/guardians) — `/guardians`
- [nav.teachers](/teachers) — `/teachers`
- [nav.committees](/committees) — `/committees`
- [nav.admissions](/admissions) — `/admissions`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.access_reviews](/access-reviews) — `/access-reviews`
- [nav.offboarding](/offboarding) — `/offboarding`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.assignments](/assignments) — `/assignments`
- [nav.exams](/exams) — `/exams`
- [nav.exams_administration](/exams/administration) — `/exams/administration`
- [nav.transport](/transport) — `/transport`
- [nav.library](/library) — `/library`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.student_affairs](/student-affairs) — `/student-affairs`
- [nav.interventions](/interventions) — `/interventions`
- [nav.health](/welfare/health) — `/welfare/health`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.finance](/finance) — `/finance`
- [nav.privacy](/privacy) — `/privacy`
- [nav.sources](/sources) — `/sources`
- [nav.hr](/hr) — `/hr`
- [nav.workspaces](/portal) — `/portal`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`
- [nav.activity_log](/activity-log) — `/activity-log`

**Rights your role holds (51).**

`academic_years.view`, `access.review`, `activity_log.view`, `admissions.view`, `affairs.view`, `announcements.view`, `assets.view`, `assignments.view`, `attendance.view`, `calendar.view`, `classes.view`, `collaboration.view`, `committees.view`, `curriculum.view`, `emergency.view`, `exams.view`, `executive.correspondence.view`, `executive.decisions.view`, `executive.delegations.view`, `executive.documents.view`, `executive.meetings.view`, `executive.reports.view`, `executive.view`, `facilities.view`, `finance.view`, `front_office.view`, `gate.view`, `grades.view`, `guardians.view`, `health.view`, `homework.view`, `hr.view`, `improvement.view`, `library.view`, `maintenance.view`, `offboarding.manage`, `privacy.view`, `projects.view`, `reflections.view`, `reports.view`, `rubrics.view`, `safety.view`, `sources.view`, `students.view`, `subjects.view`, `teacher.insights.view`, `teachers.view`, `timetable.view`, `transport.view`, `trips.view`, `welfare.view`

### Class Teacher / رائد الفصل (`class_teacher`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.guardians](/guardians) — `/guardians`
- [nav.committees](/committees) — `/committees`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.reflections](/reflections/shared) — `/reflections/shared`

**Rights your role holds (30).**

`announcements.view`, `assets.view`, `calendar.view`, `collaboration.post`, `collaboration.view`, `committees.view`, `curriculum.manage`, `curriculum.view`, `emergency.view`, `executive.delegations.view`, `executive.view`, `facilities.view`, `front_office.view`, `gate.manage`, `gate.view`, `guardians.view`, `homework.manage`, `homework.view`, `improvement.view`, `maintenance.view`, `projects.evaluate`, `projects.view`, `reflections.view`, `rubrics.manage`, `rubrics.view`, `safety.view`, `teacher.insights.view`, `teacher.observations.manage`, `trips.view`, `welfare.manage`

### Academic Director / المشرف الأكاديمي (`director`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.teachers](/teachers) — `/teachers`
- [nav.committees](/committees) — `/committees`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.approvals](/approvals) — `/approvals`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.access_reviews](/access-reviews) — `/access-reviews`
- [nav.offboarding](/offboarding) — `/offboarding`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.student_affairs](/student-affairs) — `/student-affairs`
- [nav.health](/welfare/health) — `/welfare/health`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.retention](/records/retention) — `/records/retention`
- [nav.data_governance](/data-governance) — `/data-governance`
- [nav.privacy](/privacy) — `/privacy`
- [nav.sources](/sources) — `/sources`
- [nav.workspaces](/portal) — `/portal`

**Rights your role holds (83).**

`academic_years.manage`, `access.review`, `affairs.view`, `announcements.manage`, `announcements.templates`, `announcements.view`, `assets.manage`, `assets.view`, `assignments.manage`, `calendar.manage`, `calendar.view`, `classes.manage`, `collaboration.manage`, `collaboration.post`, `collaboration.view`, `committees.manage`, `committees.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `data.manage`, `emergency.approve`, `emergency.manage`, `emergency.view`, `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`, `facilities.manage`, `facilities.view`, `finance.approve`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `grades.manage`, `health.view`, `help.manage`, `homework.manage`, `homework.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `maintenance.manage`, `maintenance.view`, `offboarding.manage`, `pickup.manage`, `privacy.view`, `projects.evaluate`, `projects.manage`, `projects.view`, `records.approve`, `records.manage`, `reflections.view`, `reports.export`, `rubrics.manage`, `rubrics.view`, `safety.manage`, `safety.verify`, `safety.view`, `sources.view`, `students.view`, `subjects.manage`, `teacher.insights.view`, `teacher.observations.manage`, `teachers.view`, `timetable.rooms`, `trips.approve`, `trips.manage`, `trips.view`

### Health Officer / الزائرة الصحية / الطبيب (`health_officer`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.interventions](/interventions) — `/interventions`
- [nav.health](/welfare/health) — `/welfare/health`

**Rights your role holds (18).**

`announcements.view`, `assets.view`, `emergency.manage`, `emergency.view`, `executive.delegations.view`, `executive.view`, `front_office.view`, `gate.manage`, `gate.view`, `health.manage`, `health.view`, `maintenance.view`, `safety.manage`, `safety.view`, `students.view`, `trips.view`, `welfare.manage`, `welfare.view`

### HR Manager / مسؤول الموارد البشرية (`hr_officer`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.teachers](/teachers) — `/teachers`
- [nav.committees](/committees) — `/committees`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.approvals](/approvals) — `/approvals`
- [nav.assets](/assets) — `/assets`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.access_reviews](/access-reviews) — `/access-reviews`
- [nav.offboarding](/offboarding) — `/offboarding`
- [nav.improvement](/improvement) — `/improvement`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.hr](/hr) — `/hr`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`

**Rights your role holds (18).**

`access.review`, `announcements.manage`, `announcements.view`, `assets.view`, `attendance.view`, `committees.view`, `executive.delegations.view`, `executive.view`, `front_office.view`, `hr.manage`, `hr.view`, `improvement.view`, `maintenance.view`, `offboarding.manage`, `reports.view`, `teachers.create`, `teachers.edit`, `teachers.view`

### Librarian / أمين المكتبة (`librarian`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.teachers](/teachers) — `/teachers`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.library](/library) — `/library`

**Rights your role holds (11).**

`announcements.view`, `assets.view`, `executive.delegations.view`, `executive.view`, `facilities.view`, `front_office.view`, `library.manage`, `library.view`, `maintenance.view`, `students.view`, `teachers.view`

### School Owner / Board / مالك المدرسة / مجلس الإدارة (`owner`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.academic_years](/academic-years) — `/academic-years`
- [nav.grades](/grades) — `/grades`
- [nav.subjects](/subjects) — `/subjects`
- [nav.classes](/classes) — `/classes`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.timetable](/timetable) — `/timetable`
- [nav.assessments](/assessments) — `/assessments`
- [nav.baccalaureate](/baccalaureate) — `/baccalaureate`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.guardians](/guardians) — `/guardians`
- [nav.teachers](/teachers) — `/teachers`
- [nav.committees](/committees) — `/committees`
- [nav.admissions](/admissions) — `/admissions`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.approvals](/approvals) — `/approvals`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.access_reviews](/access-reviews) — `/access-reviews`
- [nav.offboarding](/offboarding) — `/offboarding`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.assignments](/assignments) — `/assignments`
- [nav.exams](/exams) — `/exams`
- [nav.exams_administration](/exams/administration) — `/exams/administration`
- [nav.transport](/transport) — `/transport`
- [nav.library](/library) — `/library`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.student_affairs](/student-affairs) — `/student-affairs`
- [nav.interventions](/interventions) — `/interventions`
- [nav.health](/welfare/health) — `/welfare/health`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.finance](/finance) — `/finance`
- [nav.finance_governance](/finance/governance) — `/finance/governance`
- [nav.retention](/records/retention) — `/records/retention`
- [nav.data_governance](/data-governance) — `/data-governance`
- [nav.privacy](/privacy) — `/privacy`
- [nav.sources](/sources) — `/sources`
- [nav.hr](/hr) — `/hr`
- [nav.workspaces](/portal) — `/portal`
- [nav.portal_teacher](/portal/teacher) — `/portal/teacher`
- [nav.portal_student](/portal/student) — `/portal/student`
- [nav.portal_family](/portal/family) — `/portal/family`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`
- [nav.activity_log](/activity-log) — `/activity-log`
- [nav.modules](/settings/modules) — `/settings/modules`
- [nav.backups](/backups) — `/backups`

**Rights your role holds (113).**

`academic_years.view`, `access.review`, `activity_log.view`, `admissions.convert`, `admissions.manage`, `admissions.view`, `affairs.view`, `announcements.manage`, `announcements.templates`, `announcements.view`, `assets.manage`, `assets.view`, `assignments.view`, `attendance.view`, `backups.run`, `calendar.manage`, `calendar.view`, `classes.view`, `collaboration.manage`, `collaboration.post`, `collaboration.view`, `committees.manage`, `committees.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `data.manage`, `emergency.approve`, `emergency.manage`, `emergency.view`, `exams.publish`, `exams.view`, `executive.configure`, `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`, `facilities.manage`, `facilities.view`, `finance.approve`, `finance.manage`, `finance.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `grades.view`, `guardians.manage`, `guardians.verify`, `guardians.view`, `health.manage`, `health.view`, `help.manage`, `homework.manage`, `homework.view`, `hr.manage`, `hr.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `library.manage`, `library.view`, `maintenance.manage`, `maintenance.view`, `modules.manage`, `offboarding.manage`, `pickup.manage`, `portal.family`, `portal.student`, `portal.teacher`, `privacy.manage`, `privacy.view`, `projects.evaluate`, `projects.manage`, `projects.view`, `records.approve`, `records.manage`, `reflections.view`, `reports.export`, `reports.view`, `rubrics.manage`, `rubrics.view`, `safety.manage`, `safety.verify`, `safety.view`, `sources.manage`, `sources.view`, `students.view`, `subjects.view`, `teacher.insights.view`, `teacher.observations.manage`, `teachers.view`, `timetable.rooms`, `timetable.view`, `transport.manage`, `transport.view`, `trips.approve`, `trips.manage`, `trips.view`, `welfare.view`

### Parent / Guardian / ولي الأمر (`parent`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.announcements](/announcements) — `/announcements`
- [nav.workspaces](/portal) — `/portal`
- [nav.portal_family](/portal/family) — `/portal/family`

**Rights your role holds (2).**

`announcements.view`, `portal.family`

### Platform Administrator / مسؤول المنصة (`platform_admin`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.platform](/platform) — `/platform`

**Rights your role holds (2).**

`platform.manage`, `platform.schools.view`

### School Principal / مدير المدرسة (`principal`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.academic_years](/academic-years) — `/academic-years`
- [nav.grades](/grades) — `/grades`
- [nav.subjects](/subjects) — `/subjects`
- [nav.classes](/classes) — `/classes`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.timetable](/timetable) — `/timetable`
- [nav.assessments](/assessments) — `/assessments`
- [nav.baccalaureate](/baccalaureate) — `/baccalaureate`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.guardians](/guardians) — `/guardians`
- [nav.teachers](/teachers) — `/teachers`
- [nav.committees](/committees) — `/committees`
- [nav.admissions](/admissions) — `/admissions`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.approvals](/approvals) — `/approvals`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.access_reviews](/access-reviews) — `/access-reviews`
- [nav.offboarding](/offboarding) — `/offboarding`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.assignments](/assignments) — `/assignments`
- [nav.exams](/exams) — `/exams`
- [nav.exams_administration](/exams/administration) — `/exams/administration`
- [nav.transport](/transport) — `/transport`
- [nav.library](/library) — `/library`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.student_affairs](/student-affairs) — `/student-affairs`
- [nav.interventions](/interventions) — `/interventions`
- [nav.health](/welfare/health) — `/welfare/health`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.finance](/finance) — `/finance`
- [nav.retention](/records/retention) — `/records/retention`
- [nav.data_governance](/data-governance) — `/data-governance`
- [nav.privacy](/privacy) — `/privacy`
- [nav.sources](/sources) — `/sources`
- [nav.hr](/hr) — `/hr`
- [nav.workspaces](/portal) — `/portal`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`
- [nav.activity_log](/activity-log) — `/activity-log`

**Rights your role holds (99).**

`academic_years.view`, `access.review`, `activity_log.view`, `admissions.view`, `affairs.view`, `announcements.manage`, `announcements.templates`, `announcements.view`, `assets.manage`, `assets.view`, `assignments.view`, `attendance.view`, `calendar.manage`, `calendar.view`, `classes.view`, `collaboration.manage`, `collaboration.post`, `collaboration.view`, `committees.manage`, `committees.view`, `curriculum.approve`, `curriculum.manage`, `curriculum.view`, `data.manage`, `emergency.approve`, `emergency.manage`, `emergency.view`, `exams.publish`, `exams.view`, `executive.correspondence.manage`, `executive.correspondence.view`, `executive.decisions.approve`, `executive.decisions.view`, `executive.delegations.manage`, `executive.delegations.view`, `executive.documents.confidential`, `executive.documents.manage`, `executive.documents.view`, `executive.manage`, `executive.meetings.manage`, `executive.meetings.view`, `executive.reports.view`, `executive.requests.process`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view`, `facilities.manage`, `facilities.view`, `finance.approve`, `finance.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `grades.view`, `guardians.verify`, `guardians.view`, `health.view`, `help.manage`, `homework.manage`, `homework.view`, `hr.view`, `improvement.manage`, `improvement.review`, `improvement.view`, `library.view`, `maintenance.manage`, `maintenance.view`, `offboarding.manage`, `pickup.manage`, `privacy.manage`, `privacy.view`, `projects.evaluate`, `projects.manage`, `projects.view`, `records.approve`, `records.manage`, `reflections.view`, `reports.export`, `reports.view`, `rubrics.manage`, `rubrics.view`, `safety.manage`, `safety.verify`, `safety.view`, `sources.manage`, `sources.view`, `students.view`, `subjects.view`, `teacher.insights.view`, `teacher.observations.manage`, `teachers.view`, `timetable.rooms`, `timetable.view`, `transport.view`, `trips.approve`, `trips.manage`, `trips.view`, `welfare.view`

### Registrar / مسجل شؤون الطلاب (`registrar`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.academic_years](/academic-years) — `/academic-years`
- [nav.grades](/grades) — `/grades`
- [nav.classes](/classes) — `/classes`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.guardians](/guardians) — `/guardians`
- [nav.committees](/committees) — `/committees`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`

**Rights your role holds (35).**

`academic_years.view`, `announcements.manage`, `announcements.view`, `assets.view`, `classes.view`, `collaboration.post`, `collaboration.view`, `committees.view`, `curriculum.manage`, `curriculum.view`, `emergency.view`, `exams.publish`, `executive.delegations.view`, `executive.view`, `facilities.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `grades.view`, `guardians.manage`, `guardians.verify`, `guardians.view`, `improvement.view`, `maintenance.manage`, `maintenance.view`, `pickup.manage`, `reports.view`, `safety.view`, `students.archive`, `students.create`, `students.edit`, `students.restore`, `students.view`, `trips.view`

### Staff / موظف (`staff`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.academic_years](/academic-years) — `/academic-years`
- [nav.grades](/grades) — `/grades`
- [nav.subjects](/subjects) — `/subjects`
- [nav.classes](/classes) — `/classes`
- [nav.timetable](/timetable) — `/timetable`
- [nav.assessments](/assessments) — `/assessments`
- [nav.baccalaureate](/baccalaureate) — `/baccalaureate`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.teachers](/teachers) — `/teachers`
- [nav.committees](/committees) — `/committees`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.assignments](/assignments) — `/assignments`
- [nav.exams](/exams) — `/exams`
- [nav.exams_administration](/exams/administration) — `/exams/administration`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.interventions](/interventions) — `/interventions`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`
- [nav.activity_log](/activity-log) — `/activity-log`

**Rights your role holds (37).**

`academic_years.view`, `activity_log.view`, `announcements.view`, `assets.view`, `assignments.view`, `attendance.manage`, `attendance.view`, `calendar.view`, `classes.view`, `collaboration.post`, `collaboration.view`, `committees.view`, `emergency.view`, `exams.view`, `executive.delegations.view`, `executive.view`, `facilities.view`, `front_office.view`, `gate.manage`, `gate.view`, `grades.view`, `homework.view`, `improvement.view`, `maintenance.view`, `projects.view`, `reports.export`, `reports.view`, `rubrics.view`, `safety.view`, `students.create`, `students.edit`, `students.view`, `subjects.view`, `teachers.view`, `timetable.view`, `trips.view`, `welfare.view`

### Student / الطالب (`student`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.announcements](/announcements) — `/announcements`
- [nav.workspaces](/portal) — `/portal`
- [nav.portal_student](/portal/student) — `/portal/student`

**Rights your role holds (3).**

`announcements.view`, `portal.student`, `reflections.write`

### Student Affairs Officer / أخصائي شؤون الطلاب (`student_affairs`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.guardians](/guardians) — `/guardians`
- [nav.committees](/committees) — `/committees`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.student_affairs](/student-affairs) — `/student-affairs`
- [nav.interventions](/interventions) — `/interventions`
- [nav.health](/welfare/health) — `/welfare/health`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.workspaces](/portal) — `/portal`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`

**Rights your role holds (37).**

`affairs.view`, `announcements.view`, `assets.view`, `attendance.view`, `calendar.view`, `collaboration.post`, `collaboration.view`, `committees.view`, `curriculum.view`, `emergency.manage`, `emergency.view`, `executive.delegations.view`, `executive.view`, `facilities.view`, `front_office.manage`, `front_office.view`, `gate.manage`, `gate.view`, `guardians.view`, `health.manage`, `health.view`, `homework.view`, `improvement.view`, `maintenance.view`, `pickup.manage`, `projects.view`, `reflections.view`, `reports.view`, `rubrics.view`, `safety.manage`, `safety.view`, `students.edit`, `students.view`, `trips.manage`, `trips.view`, `welfare.manage`, `welfare.view`

### Teacher / معلم (`teacher`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.grades](/grades) — `/grades`
- [nav.subjects](/subjects) — `/subjects`
- [nav.classes](/classes) — `/classes`
- [nav.curriculum](/curriculum) — `/curriculum`
- [nav.timetable](/timetable) — `/timetable`
- [nav.assessments](/assessments) — `/assessments`
- [nav.baccalaureate](/baccalaureate) — `/baccalaureate`
- [nav.homework](/homework) — `/homework`
- [nav.rubrics](/rubrics) — `/rubrics`
- [nav.projects](/projects) — `/projects`
- [nav.calendar](/calendar) — `/calendar`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.committees](/committees) — `/committees`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.improvement](/improvement) — `/improvement`
- [nav.collaboration](/collaboration) — `/collaboration`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.attendance](/attendance) — `/attendance`
- [nav.attendance_policy](/attendance/policy) — `/attendance/policy`
- [nav.assignments](/assignments) — `/assignments`
- [nav.exams](/exams) — `/exams`
- [nav.exams_administration](/exams/administration) — `/exams/administration`
- [nav.discipline](/welfare/discipline) — `/welfare/discipline`
- [nav.interventions](/interventions) — `/interventions`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.workspaces](/portal) — `/portal`
- [nav.portal_teacher](/portal/teacher) — `/portal/teacher`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`

**Rights your role holds (41).**

`announcements.view`, `assets.view`, `assignments.view`, `attendance.manage`, `attendance.view`, `calendar.view`, `classes.view`, `collaboration.post`, `collaboration.view`, `committees.view`, `curriculum.manage`, `curriculum.view`, `emergency.view`, `exams.manage`, `exams.view`, `executive.delegations.view`, `executive.view`, `facilities.view`, `front_office.view`, `gate.manage`, `gate.view`, `grades.view`, `homework.manage`, `homework.view`, `improvement.view`, `maintenance.view`, `portal.teacher`, `projects.evaluate`, `projects.view`, `reflections.view`, `reports.view`, `rubrics.manage`, `rubrics.view`, `safety.view`, `students.view`, `subjects.view`, `teacher.insights.view`, `teacher.observations.manage`, `timetable.view`, `trips.view`, `welfare.view`

### Transport Supervisor / مشرف النقل والمواصلات (`transport_manager`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.executive_overview](/executive) — `/executive`
- [nav.students](/students) — `/students`
- [nav.roster_verification](/students/verification) — `/students/verification`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
- [nav.facilities](/facilities) — `/facilities`
- [nav.maintenance](/maintenance) — `/maintenance`
- [nav.announcements](/announcements) — `/announcements`
- [nav.emergency](/emergency) — `/emergency`
- [nav.safety](/safety) — `/safety`
- [nav.trips](/trips) — `/trips`
- [nav.gate](/gate) — `/gate`
- [nav.transport](/transport) — `/transport`

**Rights your role holds (19).**

`announcements.view`, `assets.view`, `emergency.manage`, `emergency.view`, `executive.delegations.view`, `executive.view`, `facilities.view`, `front_office.view`, `gate.manage`, `gate.view`, `maintenance.manage`, `maintenance.view`, `safety.manage`, `safety.view`, `students.view`, `transport.manage`, `transport.view`, `trips.manage`, `trips.view`

<!-- role-guides:end -->
