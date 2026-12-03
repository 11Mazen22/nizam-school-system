# Hadaba Al-Ahram Language School Administrator Guide

Welcome to Hadaba Al-Ahram Language School. This guide covers daily operations and system management.

## 1. Access and Responsibilities
- **Login**: Access the system via the `/login` route. After 5 failed attempts, accounts are temporarily locked to prevent brute-force attacks.
- **Roles**: 
  - **Admin**: Full access, including Settings and Backup/Restore.
  - **Staff**: Limited access restricted to managing students, teachers, and academic data.

## 2. Managing Users & Permissions
- Administrators manage every account from **Users** in the sidebar (Administrator only): add a new Administrator or Staff account, edit an existing one, reset a password (leave the password field blank to keep the current one), or archive/restore an account. Archiving never deletes a user -- it only prevents sign-in, matching the same archive-only rule used everywhere else in the system.
- The system will not let you archive or demote the last active Administrator account away from the Administrator role -- there must always be at least one active Administrator who can sign in and manage the system.
- Staff accounts cannot access Backup & Restore, Settings, Users, or any other administrator-only screen, even by typing the URL directly -- this is enforced by the server, not just hidden menu items.
- **Activity Log** (sidebar) shows a history of consequential actions. Administrators see every user's actions; Staff see only their own.
- **Roles and permissions**: Settings → **Roles** is the full governance screen. Choose a role to see its permission matrix by module, create a new role (optionally copying an existing one), and save changes. The Administrator role always keeps the complete staff catalogue; the one exception is `reflections.write`, which belongs to the learner alone, so even a narrowed Administrator submission or a rename cannot hand an adult the learner's reflection page. Permission checks are enforced by the server, so changing a role takes effect on the next request even if a menu item was already open.

### Account recovery (lost password)

There are three ways back in. Use them in this order; each one is auditable and none of them reveals a password.

1. **Recovery card (self-service, works without any administrator).** Open **Users**, find the person, and choose **Security actions → Issue recovery card**. The card key (`NZM-XXXX-…-C`) is shown **once**: print it or write it down and give it to that person. They open `/recover`, enter the key, and choose a new password. Looking up a username does not use the card up; resetting the password does, and the page then prints a fresh replacement card. The same card works in the standalone **Admin Recovery Center** (`resources/recovery-center/`, started with `RecoveryCenter.cmd`) for a manager who has no browser access to the school program. Cards can be reissued or revoked from the same menu at any time; issuing a new card cancels the old one immediately.
2. **Assisted reset (an administrator is available).** **Users → Security actions → Issue recovery code** creates a single-use code, unlocks the account, and shows the code once. Give it to the person; they enter it at `/activate` and choose a new password only they know. The administrator never sees or sets that password. MFA, if the person enabled it, is not disabled by this.
3. **Operator support code (no card and no signed-in administrator).** On the school server run `RecoverAdministrator.cmd` (or `php bin/recover-admin.php`). It prints a 20-character code such as `2BCP-3KMV-9EW3-VFB7-EGSU`, valid for **60 minutes** and usable once. Enter it at `/setup/recover-admin`. If it is pasted into `/recover` by mistake, the current build recognises the shape and forwards it to the right screen instead of saying "invalid". The CLI prints the database target and the site code; the page must show the same site code, or the two are reading different databases.

The standalone **Admin Recovery Center** is the manager-facing portable app. It has its own installer, `setup/verify.php`, and Arabic-first UI; it binds only to `127.0.0.1`. It needs migration **066** (`delivered_at`, `recovery_events`, `recovery_attempts`) applied to the school database once. Until the owner applies it, use the in-app `/recover` card path, which works on migration 065 alone. The older **Portable Recovery Console** remains a technician/owner fallback; it is not the manager's first choice.

Two more tools exist for the case where the website itself will not start:

- **Portable Recovery Console**: Settings → Security → *Issue console code* and *Download console kit (ZIP)*, or run `php bin/build-recovery-console.php`. The folder runs from any machine that has PHP, without the project directory and without the website. In database mode it signs in with the restricted `nizam_recovery` account created by `grants-mysql.sql` / `grants-postgres.sql`; in API mode it uses the console code and asks the running site to act. `php verify.php` inside the folder checks every prerequisite before you need it.
- **Recovery card from the server shell**: `php bin/issue-recovery-card.php --list`, then `php bin/issue-recovery-card.php --id <Account ID>` prints an `NZM` card key when no browser is available.

Rules that apply on every path:

- Passwords are at least **12 characters**; common passwords and anything containing the username or full name are refused on self-service and recovery paths.
- A reset invalidates every other signed-in session for that account immediately.
- There are no security questions, no email-only reset, and no mandatory SMS step.
- Anyone holding a recovery card key or a console code can change that account's password. Store printed cards like keys, keep the console folder offline, and revoke a card or code the moment it is no longer needed.


## 3. Academic Year Management
- **Active Year**: The system operates on exactly one "Active" Academic Year at a time. All workload and enrollment calculations are scoped to this active year.
- **Rollover**: Use the "Create Year from Previous" tool to clone classes and staffing requirements into a new year without affecting the active year's operations.
- **Closing a Year**: A year cannot be closed if any students have an unresolved promotion status (e.g., active enrollment without a graduation, transfer, or promotion decision).

## 4. Student, Teacher, Class, and Subject Workflows
- **Students**: Create records with basic demographic data. The system automatically generates unique Student IDs (e.g., `STU-2026-000118`). Archiving a student automatically cascades to archive their active enrollments. A photo is optional -- upload or remove one any time from the student's Edit screen.
- **Teachers**: Manage teacher profiles, including an optional photo. Note that teacher assignments are soft-checked against their qualified subjects, but administrators can override this if necessary.
- **Classes & Subjects**: Define the curriculum and physical class capacities. Capacity is strictly monitored on class lists and density reports.

## 5. Promotion Workflows
The promotion engine is designed to handle mass transitions safely:
1. **Preview**: Select a source year and target year. Review all recommended outcomes (Promote, Repeat, Graduate, Transfer, Withdraw).
2. **Confirm**: Confirming the batch writes all records in a single transactional batch.
3. **Rollback**: If a mistake is made, individual student promotions can be undone from their profile, cleanly reverting their state.

## 6. Reports & Exports
- Reports (Religion Stats, Class Lists, Class Density, Teacher Workload, Staffing Shortages, Weekly Assessment Coverage) provide real-time metrics.
- **Exporting**: All tables and reports can be exported to Print (A4 CSS), PDF, or Excel. The system guarantees correct Right-To-Left (RTL) formatting and column ordering for Arabic exports.
- **Printing**: Choosing Print opens a review tab first — page count, preview, signatures, watermark, compact mode and zoom — and the browser print dialog is only reachable from that tab. Review the page before printing; a wrong export never starts from a hidden button.

## 7. Recorded Assessments, Homework and Baccalaureate Readiness
- **Assessment distribution vs record book**: `/assessments` lists the official A1–A9 distribution. `/assessments/weekly` is the record book: create one assessment, then enter one outcome per student (`scored`, `absent`, `excused`, `missing`, `exempt`). Correcting the maximum, title or outcomes is audited; a mistaken slot is deleted with confirmation rather than re-pointed at another class.
- **Homework**: create a draft, publish it to the class, attach local files, and review each student's state. Completion is not a mark and never changes a subject grade.
- **Baccalaureate readiness**: `/baccalaureate` reports completion against the active policy (versioned in `database/official/academic-rules.json`). The policy follows Ministerial Decree No. 150 of 2026, Article 8: student project 15%, weekly assessment 20%, homework and classwork 15%, behaviour and attendance 10%, first monthly assessment 20%, second monthly assessment 20%. The final examination is not one of these components. A student is `eligible`, `pending`, `not_eligible`, or `not_applicable` when year work is disabled for that pathway. The 60% figure is a completion threshold, not a mark. Print a student report or a class roster from the readiness screens; both pass through print review.
- **Policy changes**: component weights are a school decision. Do not edit the official policy to match a verbal instruction without confirming the weighted components with the school; the readiness engine will report a policy gap rather than invent a requirement. There is one year-work engine; do not reintroduce a second one.

## 8. Backup & Restore Operations
- **Backup**: We recommend taking a manual backup before any major operation (like Year Rollover or Mass Promotion). Backups generate a single `.sql` file combining schema and data.
- **Restore**: **WARNING:** Restoring a database overwrites all current system data.
  - The system will safely reject corrupt, incomplete, or foreign SQL files.
  - An emergency "pre-restore" snapshot is automatically taken before applying any uploaded file, protecting you against corrupted uploads.

## 9. Settings
Administrators reach **Settings** from the sidebar, grouped into five screens so a routine change never sits next to a security-relevant one:
- **Profile**: school name (English/Arabic), address, phone, an optional logo (JPG/PNG, shown throughout the app and on every printed/exported report), and an optional custom report footer line.
- **Localization**: the default language a new sign-in session starts in.
- **Academic Rules**: the default expected weekly teaching capacity used when a new academic year is created, and the Student/Teacher ID generation patterns.
- **Security**: maximum login attempts before lockout, lockout duration, and how long an idle session stays signed in. Changes take effect immediately for new sign-ins and new lockout decisions. The same screen carries the account-recovery controls: the site code printed on recovery cards, the support phone and email shown on `/recover`, the portable console code (issue/revoke, shown once), and the console kit download.
- **Backup**: where one-click backups are saved. Moving this to a new folder does not move backups already saved to the old one.

## 10. Operational & Security Warnings
- **Keep the System Offline**: Hadaba Al-Ahram Language School is designed for local LAN usage. Do not expose this server directly to the public internet without consulting an IT security professional to configure HTTPS and firewall rules.
- **Uploads**: All student photos and documents are stored securely. Never place custom PHP scripts in the `uploads/` or `backups/` directories.
