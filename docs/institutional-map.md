# Institutional map and process inventory

Generated from the live router, controller tree, permission catalogue and installed
modules by `tests/institutional-map.php`. Do not edit by hand: run
`php tests/institutional-map.php --write`.

Every registered route is traced to the controller that owns it, the permission that
governs it and the module that gates it. Routes that are deliberately open are listed
separately with the reason they are open; the test fails if a new route is neither
guarded nor declared.

| Measure | Value |
| --- | --- |
| Capabilities (routed controllers) | 103 |
| Processes (registered routes) | 735 |
| GET processes | 284 |
| POST processes | 451 |
| Governed by a named permission | 625 |
| Authenticated, no narrower permission | 39 |
| Open by design (declared) | 63 |

## Capability inventory

| Capability | Owner controller | Processes | Authorization | Module gate |
| --- | --- | --- | --- | --- |
| Academic Config | `AcademicConfigController` | 15 | `settings.manage` | — |
| Academic Year | `AcademicYearController` | 8 | `academic_years.close`, `academic_years.manage`, `academic_years.view` | — |
| Access Review | `AccessReviewController` | 6 | `access.review` | — |
| Activity Log | `ActivityLogController` | 1 | `activity_log.view` | — |
| Admission Document | `AdmissionDocumentController` | 6 | `admissions.manage`, `admissions.view` | `admissions` |
| Admissions | `AdmissionsController` | 8 | `admissions.manage`, `admissions.view` | `admissions` |
| Announcement | `AnnouncementController` | 9 | `announcements.manage`, `announcements.view` | — |
| Announcement Template | `AnnouncementTemplateController` | 4 | `announcements.templates` | — |
| Approval | `ApprovalController` | 2 | authenticated role | — |
| Assessment | `AssessmentController` | 9 | `exams.manage`, `exams.view` | — |
| Asset | `AssetController` | 6 | `assets.manage`, `assets.view` | — |
| Assignment | `AssignmentController` | 8 | `assignments.manage`, `assignments.view` | — |
| Attendance | `AttendanceController` | 3 | `attendance.manage`, `attendance.view` | `attendance` |
| Attendance Policy | `AttendancePolicyController` | 7 | `attendance.manage`, `attendance.view` | `attendance` |
| Auth | `AuthController` | 10 | authenticated role | — |
| Baccalaureate | `BaccalaureateController` | 2 | `exams.view` | `exams` |
| Baccalaureate Exception | `BaccalaureateExceptionController` | 5 | `students.edit`, `students.view` | — |
| Backup | `BackupController` | 6 | `backups.restore`, `backups.run` | — |
| Bulk Onboarding | `BulkOnboardingController` | 2 | `users.manage` | — |
| Calendar | `CalendarController` | 10 | `calendar.manage`, `calendar.view` | `academics` |
| Class | `ClassController` | 6 | `classes.manage`, `classes.view` | — |
| Collaboration | `CollaborationController` | 10 | `collaboration.manage`, `collaboration.post`, `collaboration.view` | — |
| Committee | `CommitteeController` | 14 | `committees.manage`, `committees.view` | — |
| Csrf | `CsrfController` | 1 | authenticated role | — |
| Curriculum | `CurriculumController` | 12 | `curriculum.approve`, `curriculum.manage`, `curriculum.view` | — |
| Dashboard | `DashboardController` | 1 | authenticated role | — |
| Data Governance | `DataGovernanceController` | 5 | `data.manage` | — |
| Data Quality | `DataQualityController` | 1 | `reports.view` | — |
| Document | `DocumentController` | 7 | authenticated role | — |
| Emergency | `EmergencyController` | 7 | `emergency.approve`, `emergency.manage`, `emergency.view` | — |
| Exam | `ExamController` | 17 | `exams.manage`, `exams.publish`, `exams.view` | `exams` |
| Exam Sitting | `ExamSittingController` | 10 | `exams.manage`, `exams.view` | `exams` |
| Executive Approval | `ExecutiveApprovalController` | 1 | executive authority `executive.view` | — |
| Executive | `ExecutiveController` | 13 | executive authority `executive.configure`, `executive.manage`, `executive.reports.view`, `executive.view` | — |
| Executive Correspondence | `ExecutiveCorrespondenceController` | 7 | executive authority `executive.correspondence.manage`, `executive.correspondence.view`, `executive.documents.manage` | — |
| Executive Decision | `ExecutiveDecisionController` | 6 | executive authority `executive.decisions.approve`, `executive.decisions.view`, `executive.manage`, `executive.tasks.manage` | — |
| Executive Delegation | `ExecutiveDelegationController` | 3 | executive authority `executive.delegations.manage`, `executive.delegations.view` | — |
| Executive Document | `ExecutiveDocumentController` | 10 | executive authority `executive.documents.manage`, `executive.documents.view` | — |
| Executive Meeting | `ExecutiveMeetingController` | 10 | executive authority `executive.meetings.manage`, `executive.meetings.view`, `executive.tasks.manage` | — |
| Executive Request | `ExecutiveRequestController` | 7 | executive authority `executive.requests.process`, `executive.view` | — |
| Executive Setup | `ExecutiveSetupController` | 3 | executive authority `executive.configure` | — |
| Executive Task | `ExecutiveTaskController` | 11 | executive authority `executive.documents.manage`, `executive.tasks.manage`, `executive.tasks.review`, `executive.view` | — |
| Facility | `FacilityController` | 8 | `facilities.manage`, `facilities.view` | — |
| Finance | `FinanceController` | 17 | `finance.approve`, `finance.manage`, `finance.view` | `finance` |
| Front Office | `FrontOfficeController` | 13 | `front_office.manage`, `front_office.view` | — |
| Gate | `GateController` | 6 | `gate.manage`, `gate.view`, `pickup.manage` | — |
| Grade | `GradeController` | 5 | `grades.manage`, `grades.view` | — |
| Guardian | `GuardianController` | 10 | `guardians.manage`, `guardians.verify`, `guardians.view` | `people` |
| Help | `HelpController` | 5 | `help.manage` | — |
| Homework | `HomeworkController` | 10 | `homework.manage`, `homework.view` | — |
| Hr | `HrController` | 10 | `hr.manage`, `hr.view` | `hr` |
| Identity | `IdentityController` | 3 | `users.manage` | — |
| Import | `ImportController` | 4 | authenticated role | — |
| Improvement | `ImprovementController` | 14 | `improvement.manage`, `improvement.review`, `improvement.view` | — |
| Intervention | `InterventionController` | 8 | `welfare.manage`, `welfare.view` | `welfare` |
| Lesson Cover | `LessonCoverController` | 3 | `timetable.manage`, `timetable.view` | `academics` |
| Library | `LibraryController` | 10 | `library.manage`, `library.view` | `library` |
| Maintenance | `MaintenanceController` | 9 | `maintenance.manage`, `maintenance.view` | — |
| Metric | `MetricController` | 1 | `reports.view` | — |
| Mfa | `MfaController` | 4 | authenticated role | — |
| Mission | `MissionController` | 1 | authenticated role | — |
| Mobile Api | `MobileApiController` | 26 | authenticated role | — |
| Module | `ModuleController` | 2 | `settings.manage` | — |
| Notification | `NotificationController` | 6 | authenticated role | — |
| Offboarding | `OffboardingController` | 7 | `offboarding.manage` | — |
| Password | `PasswordController` | 2 | authenticated role | — |
| Platform | `PlatformController` | 7 | `platform.manage`, `platform.schools.view` | — |
| Portal | `PortalController` | 8 | `portal.family`, `portal.student`, `portal.teacher`, `teacher.insights.view`, `teacher.observations.manage` | `guardian_portal` |
| Privacy | `PrivacyController` | 12 | `privacy.manage`, `privacy.view` | — |
| Project | `ProjectController` | 21 | `projects.evaluate`, `projects.manage`, `projects.view` | `academics` |
| Promotion | `PromotionController` | 3 | `students.promote` | — |
| Recovery Code | `RecoveryCodeController` | 3 | authenticated role | — |
| Recovery Console Api | `RecoveryConsoleApiController` | 1 | authenticated role | — |
| Recovery | `RecoveryController` | 3 | authenticated role | — |
| Recovery Request | `RecoveryRequestController` | 6 | `users.manage` | — |
| Reflection | `ReflectionController` | 3 | `reflections.view`, `reflections.write` | — |
| Report | `ReportController` | 3 | `reports.export`, `reports.view` | — |
| Retention | `RetentionController` | 8 | `records.approve`, `records.manage` | — |
| Role | `RoleController` | 3 | `settings.manage` | — |
| Roster Import | `RosterImportController` | 4 | `students.create`, `students.view` | — |
| Roster Verification | `RosterVerificationController` | 6 | `students.edit`, `students.view` | — |
| Rubric | `RubricController` | 9 | `rubrics.manage`, `rubrics.view` | `academics` |
| Safety | `SafetyController` | 9 | `safety.manage`, `safety.verify`, `safety.view` | — |
| Scheduled | `ScheduledController` | 5 | authenticated role | — |
| Security | `SecurityController` | 2 | authenticated role | — |
| Settings | `SettingsController` | 18 | `settings.manage` | — |
| Setup | `SetupController` | 10 | authenticated role | — |
| Source Registry | `SourceRegistryController` | 4 | `sources.manage`, `sources.view` | — |
| Student Affairs | `StudentAffairsController` | 1 | `affairs.view` | `welfare` |
| Student | `StudentController` | 12 | `students.archive`, `students.create`, `students.edit`, `students.restore`, `students.view` | — |
| Student Exit | `StudentExitController` | 4 | `students.archive`, `students.view` | — |
| Subject | `SubjectController` | 7 | `subjects.manage`, `subjects.view` | — |
| Sync Api | `SyncApiController` | 16 | `settings.manage` | — |
| Teacher | `TeacherController` | 10 | `teachers.archive`, `teachers.create`, `teachers.edit`, `teachers.view` | — |
| Timetable | `TimetableController` | 8 | `timetable.manage`, `timetable.view` | `academics` |
| Timetable Gap | `TimetableGapController` | 9 | `timetable.manage`, `timetable.view` | `academics` |
| Timetable Room | `TimetableRoomController` | 8 | `timetable.manage`, `timetable.rooms`, `timetable.view` | `academics` |
| Track Change | `TrackChangeController` | 3 | `students.edit`, `students.view` | — |
| Transport | `TransportController` | 9 | `transport.manage`, `transport.view` | `transport` |
| Trip | `TripController` | 10 | `trips.approve`, `trips.manage`, `trips.view` | — |
| Upgrade | `UpgradeController` | 2 | `settings.manage` | — |
| User | `UserController` | 8 | `users.manage` | — |
| Welfare | `WelfareController` | 7 | `health.manage`, `health.view`, `welfare.manage`, `welfare.view` | `welfare`, `health_records` |

## Routes that are not school processes

| Route | Why it is open |
| --- | --- |
| `/activate` | single-use code redemption for a provisioned account, rate-limited and token-bound |
| `/activate/cancel` | abandon a pending activation and return to sign-in |
| `/activate/password` | the holder chooses their own password after the code is verified |
| `/api/v1/admissions` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/admissions/{id}` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/admissions/{id}/decision` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/admissions/{id}/stage` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/auth/activate` | single-use activation code redemption for a provisioned account, rate-limited |
| `/api/v1/auth/login` | device authentication entry point, rate-limited; issues the bearer token and lease |
| `/api/v1/auth/logout` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/devices` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/devices/revoke` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/finance` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/finance/invoices` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/finance/invoices/{id}` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/finance/invoices/{id}/payments` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/homework/queue` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/homework/{id}/review` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/me` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/missions` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/notifications` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/notifications/read` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/recovery-queue` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/recovery-queue/{id}/approve` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/recovery-queue/{id}/reject` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/recovery-queue/{id}/verify` | device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation |
| `/api/v1/security` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/security/password` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/security/recovery-codes` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/sync/entity` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/sync/pull` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/sync/push` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/sync/reference` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/sync/relay` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/sync/resolve` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/sync/status` | device bearer API, guarded by DeviceAuthMiddleware |
| `/api/v1/workspace` | device bearer API, guarded by DeviceAuthMiddleware |
| `/backups/scheduled` | scheduled token endpoint, guarded by ScheduledTokenGuard |
| `/login` | authentication entry point |
| `/login/mfa` | second authentication factor |
| `/login/mfa/cancel` | abandon a pending second factor |
| `/logo` | public school logo, no personal data |
| `/recover` | self-service account recovery, rate-limited and token-based |
| `/recover/code` | reset with a member-held single-use recovery code, rate-limited and code-bound |
| `/recover/code/reset` | the verified holder chooses a new password; the pending step expires after fifteen minutes |
| `/recover/request` | school-assisted recovery request, rate-limited and CSRF-checked; files a request only, accepts no credential and discloses no account existence |
| `/recover/reset` | self-service account recovery, rate-limited and token-based |
| `/recover/username` | self-service account recovery, rate-limited and token-based |
| `/recovery-console/api` | local recovery console, shared-secret guarded in the controller |
| `/scheduled/birthdays` | scheduled token endpoint, guarded by ScheduledTokenGuard |
| `/scheduled/cleanup` | scheduled token endpoint, guarded by ScheduledTokenGuard |
| `/scheduled/executive-reminders` | scheduled token endpoint, guarded by ScheduledTokenGuard |
| `/scheduled/test-notification` | scheduled token endpoint, guarded by ScheduledTokenGuard |
| `/scheduled/year-rollover` | scheduled token endpoint, guarded by ScheduledTokenGuard |
| `/setup` | installation wizard, reachable only while the school is not installed |
| `/setup/admin` | installation wizard, reachable only while the school is not installed |
| `/setup/complete` | installation wizard, reachable only while the school is not installed |
| `/setup/database` | installation wizard, reachable only while the school is not installed |
| `/setup/recover-admin` | administrator recovery: creates the first admin only while the users table is empty, otherwise consumes a trusted-CLI-issued one-time token |
| `/setup/recover-admin/reset` | administrator recovery: redeems a short-lived one-time token issued from the server shell |
| `/setup/schema` | installation wizard, reachable only while the school is not installed |
| `/setup/school` | installation wizard, reachable only while the school is not installed |
| `/setup/year` | installation wizard, reachable only while the school is not installed |

