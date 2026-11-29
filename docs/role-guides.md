# Role guides

Generated from the live `roles`, `permissions` and `role_permissions` tables and the
sidebar definition in `app/helpers/functions.php` by `tests/role-guides.php`.
Do not edit the generated block by hand: run `php tests/role-guides.php --write`.

Each guide names the screens the role may actually open. Nothing is promised here that the
request guard would refuse.

<!-- role-guides:start -->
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

**Rights your role holds (132).**

`students.view`, `students.create`, `students.edit`, `students.archive`, `students.restore`, `students.promote`, `teachers.view`, `teachers.create`, `teachers.edit`, `teachers.archive`, `subjects.view`, `subjects.manage`, `classes.view`, `classes.manage`, `grades.view`, `grades.manage`, `assignments.view`, `assignments.manage`, `academic_years.view`, `academic_years.manage`, `academic_years.close`, `reports.view`, `reports.export`, `backups.run`, `backups.restore`, `settings.manage`, `users.manage`, `activity_log.view`, `attendance.view`, `attendance.manage`, `exams.view`, `exams.manage`, `welfare.view`, `welfare.manage`, `timetable.view`, `timetable.manage`, `guardians.view`, `guardians.manage`, `admissions.view`, `admissions.manage`, `admissions.convert`, `finance.view`, `finance.manage`, `hr.view`, `hr.manage`, `transport.view`, `transport.manage`, `library.view`, `library.manage`, `modules.manage`, `portal.family`, `portal.teacher`, `portal.student`, `executive.view`, `executive.manage`, `executive.configure`, `executive.tasks.manage`, `executive.tasks.review`, `executive.decisions.view`, `executive.decisions.approve`, `executive.meetings.view`, `executive.meetings.manage`, `executive.requests.process`, `executive.correspondence.view`, `executive.correspondence.manage`, `executive.reports.view`, `executive.documents.view`, `executive.documents.manage`, `executive.documents.confidential`, `executive.delegations.view`, `executive.delegations.manage`, `homework.view`, `homework.manage`, `rubrics.view`, `rubrics.manage`, `projects.view`, `projects.manage`, `projects.evaluate`, `calendar.view`, `calendar.manage`, `timetable.rooms`, `affairs.view`, `exams.publish`, `curriculum.view`, `curriculum.manage`, `curriculum.approve`, `front_office.view`, `front_office.manage`, `gate.view`, `gate.manage`, `pickup.manage`, `assets.view`, `assets.manage`, `maintenance.view`, `maintenance.manage`, `announcements.view`, `announcements.manage`, `announcements.templates`, `access.review`, `offboarding.manage`, `improvement.view`, `improvement.manage`, `improvement.review`, `collaboration.view`, `collaboration.post`, `collaboration.manage`, `emergency.view`, `emergency.manage`, `emergency.approve`, `safety.view`, `safety.manage`, `safety.verify`, `reflections.view`, `trips.view`, `trips.manage`, `trips.approve`, `finance.approve`, `records.manage`, `records.approve`, `data.manage`, `help.manage`, `facilities.view`, `facilities.manage`, `committees.view`, `committees.manage`, `guardians.verify`, `health.view`, `health.manage`, `privacy.view`, `privacy.manage`, `sources.view`, `sources.manage`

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

`students.view`, `students.create`, `students.edit`, `teachers.view`, `subjects.view`, `classes.view`, `grades.view`, `assignments.view`, `academic_years.view`, `reports.view`, `reports.export`, `activity_log.view`, `attendance.view`, `attendance.manage`, `exams.view`, `welfare.view`, `timetable.view`, `executive.view`, `executive.delegations.view`, `homework.view`, `rubrics.view`, `projects.view`, `calendar.view`, `front_office.view`, `gate.view`, `gate.manage`, `assets.view`, `maintenance.view`, `announcements.view`, `improvement.view`, `collaboration.view`, `collaboration.post`, `emergency.view`, `safety.view`, `trips.view`, `facilities.view`, `committees.view`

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
- [nav.users](/users) — `/users`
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

**Rights your role holds (132).**

`students.view`, `students.create`, `students.edit`, `students.archive`, `students.restore`, `students.promote`, `teachers.view`, `teachers.create`, `teachers.edit`, `teachers.archive`, `subjects.view`, `subjects.manage`, `classes.view`, `classes.manage`, `grades.view`, `grades.manage`, `assignments.view`, `assignments.manage`, `academic_years.view`, `academic_years.manage`, `academic_years.close`, `reports.view`, `reports.export`, `backups.run`, `backups.restore`, `settings.manage`, `users.manage`, `activity_log.view`, `attendance.view`, `attendance.manage`, `exams.view`, `exams.manage`, `welfare.view`, `welfare.manage`, `timetable.view`, `timetable.manage`, `guardians.view`, `guardians.manage`, `admissions.view`, `admissions.manage`, `admissions.convert`, `finance.view`, `finance.manage`, `hr.view`, `hr.manage`, `transport.view`, `transport.manage`, `library.view`, `library.manage`, `modules.manage`, `portal.family`, `portal.teacher`, `portal.student`, `executive.view`, `executive.manage`, `executive.configure`, `executive.tasks.manage`, `executive.tasks.review`, `executive.decisions.view`, `executive.decisions.approve`, `executive.meetings.view`, `executive.meetings.manage`, `executive.requests.process`, `executive.correspondence.view`, `executive.correspondence.manage`, `executive.reports.view`, `executive.documents.view`, `executive.documents.manage`, `executive.documents.confidential`, `executive.delegations.view`, `executive.delegations.manage`, `homework.view`, `homework.manage`, `rubrics.view`, `rubrics.manage`, `projects.view`, `projects.manage`, `projects.evaluate`, `calendar.view`, `calendar.manage`, `timetable.rooms`, `affairs.view`, `exams.publish`, `curriculum.view`, `curriculum.manage`, `curriculum.approve`, `front_office.view`, `front_office.manage`, `gate.view`, `gate.manage`, `pickup.manage`, `assets.view`, `assets.manage`, `maintenance.view`, `maintenance.manage`, `announcements.view`, `announcements.manage`, `announcements.templates`, `access.review`, `offboarding.manage`, `improvement.view`, `improvement.manage`, `improvement.review`, `collaboration.view`, `collaboration.post`, `collaboration.manage`, `emergency.view`, `emergency.manage`, `emergency.approve`, `safety.view`, `safety.manage`, `safety.verify`, `reflections.view`, `trips.view`, `trips.manage`, `trips.approve`, `finance.approve`, `records.manage`, `records.approve`, `data.manage`, `help.manage`, `facilities.view`, `facilities.manage`, `committees.view`, `committees.manage`, `guardians.verify`, `health.view`, `health.manage`, `privacy.view`, `privacy.manage`, `sources.view`, `sources.manage`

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

**Rights your role holds (97).**

`students.view`, `teachers.view`, `subjects.view`, `classes.view`, `grades.view`, `assignments.view`, `academic_years.view`, `reports.view`, `reports.export`, `activity_log.view`, `attendance.view`, `exams.view`, `welfare.view`, `timetable.view`, `guardians.view`, `admissions.view`, `finance.view`, `hr.view`, `transport.view`, `library.view`, `executive.view`, `executive.manage`, `executive.tasks.manage`, `executive.tasks.review`, `executive.decisions.view`, `executive.decisions.approve`, `executive.meetings.view`, `executive.meetings.manage`, `executive.requests.process`, `executive.correspondence.view`, `executive.correspondence.manage`, `executive.reports.view`, `executive.documents.view`, `executive.documents.manage`, `executive.documents.confidential`, `executive.delegations.view`, `executive.delegations.manage`, `homework.view`, `homework.manage`, `rubrics.view`, `rubrics.manage`, `projects.view`, `projects.manage`, `projects.evaluate`, `calendar.view`, `calendar.manage`, `timetable.rooms`, `affairs.view`, `exams.publish`, `curriculum.view`, `curriculum.manage`, `curriculum.approve`, `front_office.view`, `front_office.manage`, `gate.view`, `gate.manage`, `pickup.manage`, `assets.view`, `assets.manage`, `maintenance.view`, `maintenance.manage`, `announcements.view`, `announcements.manage`, `announcements.templates`, `access.review`, `offboarding.manage`, `improvement.view`, `improvement.manage`, `improvement.review`, `collaboration.view`, `collaboration.post`, `collaboration.manage`, `emergency.view`, `emergency.manage`, `emergency.approve`, `safety.view`, `safety.manage`, `safety.verify`, `reflections.view`, `trips.view`, `trips.manage`, `trips.approve`, `finance.approve`, `records.manage`, `records.approve`, `data.manage`, `help.manage`, `facilities.view`, `facilities.manage`, `committees.view`, `committees.manage`, `guardians.verify`, `health.view`, `privacy.view`, `privacy.manage`, `sources.view`, `sources.manage`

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

**Rights your role holds (81).**

`students.view`, `teachers.view`, `subjects.manage`, `classes.manage`, `grades.manage`, `assignments.manage`, `academic_years.manage`, `reports.export`, `executive.view`, `executive.manage`, `executive.tasks.manage`, `executive.tasks.review`, `executive.decisions.view`, `executive.decisions.approve`, `executive.meetings.view`, `executive.meetings.manage`, `executive.requests.process`, `executive.correspondence.view`, `executive.correspondence.manage`, `executive.reports.view`, `executive.documents.view`, `executive.documents.manage`, `executive.documents.confidential`, `executive.delegations.view`, `executive.delegations.manage`, `homework.view`, `homework.manage`, `rubrics.view`, `rubrics.manage`, `projects.view`, `projects.manage`, `projects.evaluate`, `calendar.view`, `calendar.manage`, `timetable.rooms`, `affairs.view`, `curriculum.view`, `curriculum.manage`, `curriculum.approve`, `front_office.view`, `front_office.manage`, `gate.view`, `gate.manage`, `pickup.manage`, `assets.view`, `assets.manage`, `maintenance.view`, `maintenance.manage`, `announcements.view`, `announcements.manage`, `announcements.templates`, `access.review`, `offboarding.manage`, `improvement.view`, `improvement.manage`, `improvement.review`, `collaboration.view`, `collaboration.post`, `collaboration.manage`, `emergency.view`, `emergency.manage`, `emergency.approve`, `safety.view`, `safety.manage`, `safety.verify`, `reflections.view`, `trips.view`, `trips.manage`, `trips.approve`, `finance.approve`, `records.manage`, `records.approve`, `data.manage`, `help.manage`, `facilities.view`, `facilities.manage`, `committees.view`, `committees.manage`, `health.view`, `privacy.view`, `sources.view`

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

`students.view`, `students.create`, `students.edit`, `students.archive`, `students.restore`, `classes.view`, `grades.view`, `academic_years.view`, `reports.view`, `guardians.view`, `guardians.manage`, `executive.view`, `executive.delegations.view`, `exams.publish`, `curriculum.view`, `curriculum.manage`, `front_office.view`, `front_office.manage`, `gate.view`, `gate.manage`, `pickup.manage`, `assets.view`, `maintenance.view`, `maintenance.manage`, `announcements.view`, `announcements.manage`, `improvement.view`, `collaboration.view`, `collaboration.post`, `emergency.view`, `safety.view`, `trips.view`, `facilities.view`, `committees.view`, `guardians.verify`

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

`students.view`, `grades.view`, `academic_years.view`, `guardians.view`, `guardians.manage`, `admissions.view`, `admissions.manage`, `admissions.convert`, `front_office.view`, `front_office.manage`, `gate.view`, `gate.manage`, `assets.view`, `maintenance.view`, `announcements.view`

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

**Rights your role holds (39).**

`students.view`, `subjects.view`, `classes.view`, `grades.view`, `assignments.view`, `reports.view`, `attendance.view`, `attendance.manage`, `exams.view`, `exams.manage`, `welfare.view`, `timetable.view`, `portal.teacher`, `executive.view`, `executive.delegations.view`, `homework.view`, `homework.manage`, `rubrics.view`, `rubrics.manage`, `projects.view`, `projects.evaluate`, `calendar.view`, `curriculum.view`, `curriculum.manage`, `front_office.view`, `gate.view`, `gate.manage`, `assets.view`, `maintenance.view`, `announcements.view`, `improvement.view`, `collaboration.view`, `collaboration.post`, `emergency.view`, `safety.view`, `reflections.view`, `trips.view`, `facilities.view`, `committees.view`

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

**Rights your role holds (28).**

`welfare.manage`, `guardians.view`, `executive.view`, `executive.delegations.view`, `homework.view`, `homework.manage`, `rubrics.view`, `rubrics.manage`, `projects.view`, `projects.evaluate`, `calendar.view`, `curriculum.view`, `curriculum.manage`, `front_office.view`, `gate.view`, `gate.manage`, `assets.view`, `maintenance.view`, `announcements.view`, `improvement.view`, `collaboration.view`, `collaboration.post`, `emergency.view`, `safety.view`, `reflections.view`, `trips.view`, `facilities.view`, `committees.view`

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

`students.view`, `classes.view`, `grades.view`, `reports.view`, `attendance.view`, `attendance.manage`, `timetable.view`, `executive.view`, `executive.delegations.view`, `front_office.view`, `gate.view`, `gate.manage`, `assets.view`, `maintenance.view`, `announcements.view`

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

`students.view`, `reports.view`, `reports.export`, `finance.view`, `finance.manage`, `executive.view`, `executive.delegations.view`, `front_office.view`, `assets.view`, `maintenance.view`, `maintenance.manage`, `announcements.view`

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

`teachers.view`, `teachers.create`, `teachers.edit`, `reports.view`, `attendance.view`, `hr.view`, `hr.manage`, `executive.view`, `executive.delegations.view`, `front_office.view`, `assets.view`, `maintenance.view`, `announcements.view`, `announcements.manage`, `access.review`, `offboarding.manage`, `improvement.view`, `committees.view`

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

`students.view`, `students.edit`, `reports.view`, `attendance.view`, `welfare.view`, `welfare.manage`, `guardians.view`, `executive.view`, `executive.delegations.view`, `homework.view`, `rubrics.view`, `projects.view`, `calendar.view`, `affairs.view`, `curriculum.view`, `front_office.view`, `front_office.manage`, `gate.view`, `gate.manage`, `pickup.manage`, `assets.view`, `maintenance.view`, `announcements.view`, `improvement.view`, `collaboration.view`, `collaboration.post`, `emergency.view`, `emergency.manage`, `safety.view`, `safety.manage`, `reflections.view`, `trips.view`, `trips.manage`, `facilities.view`, `committees.view`, `health.view`, `health.manage`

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

`students.view`, `welfare.view`, `welfare.manage`, `executive.view`, `executive.delegations.view`, `front_office.view`, `gate.view`, `gate.manage`, `assets.view`, `maintenance.view`, `announcements.view`, `emergency.view`, `emergency.manage`, `safety.view`, `safety.manage`, `trips.view`, `health.view`, `health.manage`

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

`students.view`, `teachers.view`, `library.view`, `library.manage`, `executive.view`, `executive.delegations.view`, `front_office.view`, `assets.view`, `maintenance.view`, `announcements.view`, `facilities.view`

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

`students.view`, `transport.view`, `transport.manage`, `executive.view`, `executive.delegations.view`, `front_office.view`, `gate.view`, `gate.manage`, `assets.view`, `maintenance.view`, `maintenance.manage`, `announcements.view`, `emergency.view`, `emergency.manage`, `safety.view`, `safety.manage`, `trips.view`, `trips.manage`, `facilities.view`

### Parent / Guardian / ولي الأمر (`parent`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.announcements](/announcements) — `/announcements`
- [nav.workspaces](/portal) — `/portal`
- [nav.portal_family](/portal/family) — `/portal/family`

**Rights your role holds (2).**

`portal.family`, `announcements.view`

### Student / الطالب (`student`)

**Your workspace.** Every account opens the dashboard; the tasks below are the ones your role may perform.

**What you do here.**

- [nav.announcements](/announcements) — `/announcements`
- [nav.workspaces](/portal) — `/portal`
- [nav.portal_student](/portal/student) — `/portal/student`

**Rights your role holds (3).**

`portal.student`, `announcements.view`, `reflections.write`

### Read-only Auditor / مدقق / مراجع خارجي (`auditor`)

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
- [nav.guardians](/guardians) — `/guardians`
- [nav.teachers](/teachers) — `/teachers`
- [nav.admissions](/admissions) — `/admissions`
- [nav.front_office](/front-office) — `/front-office`
- [nav.request_desk](/requests) — `/requests`
- [nav.assets](/assets) — `/assets`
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
- [nav.interventions](/interventions) — `/interventions`
- [nav.health](/welfare/health) — `/welfare/health`
- [nav.reflections](/reflections/shared) — `/reflections/shared`
- [nav.finance](/finance) — `/finance`
- [nav.privacy](/privacy) — `/privacy`
- [nav.sources](/sources) — `/sources`
- [nav.hr](/hr) — `/hr`
- [nav.reports](/reports) — `/reports`
- [nav.data_quality](/data-quality) — `/data-quality`
- [nav.metrics](/metrics) — `/metrics`
- [nav.activity_log](/activity-log) — `/activity-log`

**Rights your role holds (46).**

`students.view`, `teachers.view`, `subjects.view`, `classes.view`, `grades.view`, `assignments.view`, `academic_years.view`, `reports.view`, `activity_log.view`, `attendance.view`, `exams.view`, `welfare.view`, `timetable.view`, `guardians.view`, `admissions.view`, `finance.view`, `hr.view`, `transport.view`, `library.view`, `executive.view`, `executive.decisions.view`, `executive.meetings.view`, `executive.correspondence.view`, `executive.reports.view`, `executive.documents.view`, `executive.delegations.view`, `homework.view`, `rubrics.view`, `projects.view`, `calendar.view`, `front_office.view`, `gate.view`, `assets.view`, `maintenance.view`, `announcements.view`, `access.review`, `offboarding.manage`, `improvement.view`, `collaboration.view`, `emergency.view`, `safety.view`, `reflections.view`, `trips.view`, `health.view`, `privacy.view`, `sources.view`

<!-- role-guides:end -->
