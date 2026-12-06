/// Typed mirrors of the platform's mobile/sync API contracts. PHP json_encode
/// can emit ints or numeric strings depending of the driver, so every reader
/// coerces defensively.
library;

int asInt(dynamic v, [int fallback = 0]) {
  if (v is int) return v;
  if (v is num) return v.toInt();
  if (v is String) return int.tryParse(v) ?? fallback;
  return fallback;
}

String asString(dynamic v, [String fallback = '']) =>
    v == null ? fallback : v.toString();

bool asBool(dynamic v) =>
    v == true || v == 1 || v == '1' || v == 'true';

double? asDoubleOrNull(dynamic v) {
  if (v == null) return null;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString());
}

Map<String, dynamic> asMap(dynamic v) =>
    v is Map<String, dynamic> ? v : <String, dynamic>{};

List<dynamic> asList(dynamic v) => v is List ? v : const [];

class AccountUser {
  const AccountUser({
    required this.id,
    required this.username,
    required this.fullName,
    required this.roleCode,
    this.schoolId,
  });

  factory AccountUser.fromJson(Map<String, dynamic> json) => AccountUser(
        id: asInt(json['id']),
        username: asString(json['username']),
        fullName: asString(json['full_name']),
        roleCode: asString(json['role_code']),
        schoolId: json['school_id'] == null ? null : asInt(json['school_id']),
      );

  final int id;
  final String username;
  final String fullName;
  final String roleCode;
  final int? schoolId;

  Map<String, dynamic> toJson() => {
        'id': id,
        'username': username,
        'full_name': fullName,
        'role_code': roleCode,
        'school_id': schoolId,
      };
}

class Lease {
  const Lease({
    required this.expiresAt,
    required this.roles,
    required this.permissions,
    required this.operations,
  });

  factory Lease.fromJson(Map<String, dynamic> json) => Lease(
        expiresAt: asString(json['expires_at']),
        roles: asList(json['roles']).map(asString).toList(),
        permissions: asList(json['permissions']).map(asString).toList(),
        operations: asList(json['operations']).map(asString).toList(),
      );

  final String expiresAt;
  final List<String> roles;
  final List<String> permissions;
  final List<String> operations;

  bool get isExpired {
    final at = DateTime.tryParse(expiresAt);
    return at == null || !at.isAfter(DateTime.now());
  }

  Map<String, dynamic> toJson() => {
        'expires_at': expiresAt,
        'roles': roles,
        'permissions': permissions,
        'operations': operations,
      };
}

class DeviceInfo {
  const DeviceInfo({
    required this.id,
    required this.name,
    required this.platform,
    this.deviceUid,
    this.leaseExpiresAt,
    this.lastSeenAt,
    this.revokedAt,
    this.createdAt,
    this.current = false,
  });

  factory DeviceInfo.fromJson(Map<String, dynamic> json) => DeviceInfo(
        id: asInt(json['id']),
        name: asString(json['name']),
        platform: asString(json['platform']),
        deviceUid: json['device_uid'] == null ? null : asString(json['device_uid']),
        leaseExpiresAt: json['lease_expires_at'] == null ? null : asString(json['lease_expires_at']),
        lastSeenAt: json['last_seen_at'] == null ? null : asString(json['last_seen_at']),
        revokedAt: json['revoked_at'] == null ? null : asString(json['revoked_at']),
        createdAt: json['created_at'] == null ? null : asString(json['created_at']),
        current: asBool(json['current']),
      );

  final int id;
  final String name;
  final String platform;
  final String? deviceUid;
  final String? leaseExpiresAt;
  final String? lastSeenAt;
  final String? revokedAt;
  final String? createdAt;
  final bool current;
}

class SchoolInfo {
  const SchoolInfo({
    required this.id,
    required this.name,
    required this.nameAr,
    required this.defaultLocale,
    required this.timezone,
  });

  factory SchoolInfo.fromJson(Map<String, dynamic> json) => SchoolInfo(
        id: asInt(json['id']),
        name: asString(json['name']),
        nameAr: asString(json['name_ar']),
        defaultLocale: asString(json['default_locale'], 'ar'),
        timezone: asString(json['timezone']),
      );

  final int id;
  final String name;
  final String nameAr;
  final String defaultLocale;
  final String timezone;
}

class IdentityLink {
  const IdentityLink({required this.id, required this.fullName});

  factory IdentityLink.fromJson(Map<String, dynamic> json) => IdentityLink(
        id: asInt(json['id']),
        fullName: asString(json['full_name']),
      );

  final int id;
  final String fullName;
}

class MeData {
  const MeData({
    required this.user,
    required this.permissions,
    required this.guardians,
    this.school,
    this.student,
    this.teacher,
    this.device,
  });

  factory MeData.fromJson(Map<String, dynamic> json) {
    final identities = asMap(json['identities']);
    return MeData(
      user: AccountUser.fromJson(asMap(json['user'])),
      permissions: asList(json['permissions']).map(asString).toList(),
      school: json['school'] == null ? null : SchoolInfo.fromJson(asMap(json['school'])),
      student: json['student'] == null && identities['student'] == null
          ? null
          : IdentityLink.fromJson(asMap(identities['student'])),
      teacher: identities['teacher'] == null
          ? null
          : IdentityLink.fromJson(asMap(identities['teacher'])),
      guardians: asList(identities['guardians'])
          .map((g) => IdentityLink.fromJson(asMap(g)))
          .toList(),
      device: json['device'] == null ? null : DeviceInfo.fromJson(asMap(json['device'])),
    );
  }

  final AccountUser user;
  final List<String> permissions;
  final SchoolInfo? school;
  final IdentityLink? student;
  final IdentityLink? teacher;
  final List<IdentityLink> guardians;
  final DeviceInfo? device;

  bool hasPermission(String code) => permissions.contains(code);
}

class WorkspaceYear {
  const WorkspaceYear({required this.id, required this.label});

  factory WorkspaceYear.fromJson(Map<String, dynamic> json) => WorkspaceYear(
        id: asInt(json['id']),
        label: asString(json['label']),
      );

  final int id;
  final String label;
}

class WorkspaceData {
  const WorkspaceData({
    required this.kind,
    required this.available,
    required this.payload,
    this.year,
  });

  factory WorkspaceData.fromJson(Map<String, dynamic> json) => WorkspaceData(
        kind: asString(json['kind']),
        available: asList(json['available']).map(asString).toList(),
        year: json['year'] == null ? null : WorkspaceYear.fromJson(asMap(json['year'])),
        payload: asMap(json['payload']),
      );

  final String kind;
  final List<String> available;
  final WorkspaceYear? year;
  final Map<String, dynamic> payload;
}

class NotificationItem {
  const NotificationItem({
    required this.id,
    required this.title,
    required this.body,
    required this.createdAt,
    this.category,
    this.link,
    this.readAt,
  });

  factory NotificationItem.fromJson(Map<String, dynamic> json) => NotificationItem(
        id: asInt(json['id']),
        title: asString(json['title']),
        body: asString(json['body']),
        createdAt: asString(json['created_at']),
        category: json['category'] == null ? null : asString(json['category']),
        link: json['link'] == null ? null : asString(json['link']),
        readAt: json['read_at'] == null ? null : asString(json['read_at']),
      );

  final int id;
  final String title;
  final String body;
  final String createdAt;
  final String? category;
  final String? link;
  final String? readAt;

  bool get isRead => readAt != null && readAt!.isNotEmpty;
}

class SecurityEvent {
  const SecurityEvent({
    required this.action,
    required this.description,
    required this.createdAt,
  });

  factory SecurityEvent.fromJson(Map<String, dynamic> json) => SecurityEvent(
        action: asString(json['action']),
        description: asString(json['description']),
        createdAt: asString(json['created_at']),
      );

  final String action;
  final String description;
  final String createdAt;
}

/// One mission projected by the backend MissionService. The mobile client
/// never derives missions itself: every field, including the localized title,
/// priority and completion state, comes from the authoritative service.
class MissionItem {
  const MissionItem({
    required this.id,
    required this.role,
    required this.source,
    required this.type,
    required this.status,
    required this.title,
    required this.description,
    required this.url,
    required this.action,
    required this.icon,
    required this.priority,
    required this.overdue,
    required this.entity,
    this.due,
  });

  factory MissionItem.fromJson(Map<String, dynamic> json) => MissionItem(
        id: asString(json['id']),
        role: asString(json['role']),
        source: asString(json['source']),
        type: asString(json['type']),
        status: asString(json['status'], 'action_required'),
        title: asString(json['title']),
        description: asString(json['description']),
        url: asString(json['url']),
        action: asString(json['action']),
        icon: asString(json['icon']),
        priority: asString(json['priority'], 'normal'),
        overdue: asBool(json['overdue']),
        entity: asMap(json['entity']),
        due: json['due'] == null ? null : asString(json['due']),
      );

  final String id;
  final String role;
  final String source;
  final String type;
  final String status;
  final String title;
  final String description;
  final String url;
  final String action;
  final String icon;
  final String priority;
  final bool overdue;
  final Map<String, dynamic> entity;
  final String? due;

  bool get isCritical => priority == 'critical';
  bool get needsAttention => overdue || priority == 'critical' || priority == 'high';
  String? get entityKind =>
      entity['kind'] == null ? null : asString(entity['kind']);
}

class MissionSummary {
  const MissionSummary({
    required this.open,
    required this.overdue,
    required this.high,
    required this.upcoming,
    required this.partial,
  });

  factory MissionSummary.fromJson(Map<String, dynamic> json) => MissionSummary(
        open: asInt(json['open']),
        overdue: asInt(json['overdue']),
        high: asInt(json['high']),
        upcoming: asInt(json['upcoming']),
        partial: asInt(json['partial']),
      );

  final int open;
  final int overdue;
  final int high;
  final int upcoming;
  final int partial;
}

/// The full `/api/v1/missions` answer, including the explicit partial flag so
/// the app can warn that a source failed instead of claiming an empty list.
class MissionCollection {
  const MissionCollection({
    required this.items,
    required this.summary,
    required this.partial,
    required this.failed,
    this.yearLabel,
  });

  factory MissionCollection.fromJson(Map<String, dynamic> json) {
    final year = asMap(json['year']);
    return MissionCollection(
      items: asList(json['missions'])
          .map((m) => MissionItem.fromJson(asMap(m)))
          .toList(),
      summary: MissionSummary.fromJson(asMap(json['summary'])),
      partial: asBool(json['partial']),
      failed: asList(json['failed']).map(asString).toList(),
      yearLabel: year['label'] == null ? null : asString(year['label']),
    );
  }

  final List<MissionItem> items;
  final MissionSummary summary;
  final bool partial;
  final List<String> failed;
  final String? yearLabel;

  List<MissionItem> get overdue =>
      items.where((m) => m.overdue).toList(growable: false);
  List<MissionItem> get dueSoon => items
      .where((m) => !m.overdue && m.status == 'due_soon')
      .toList(growable: false);
  List<MissionItem> get other => items
      .where((m) => !m.overdue && m.status != 'due_soon')
      .toList(growable: false);
}

class SecurityInfo {
  const SecurityInfo({
    required this.activeCodes,
    required this.setSize,
    required this.codesAvailable,
    required this.mfaEnabled,
    required this.events,
    this.lastGenerated,
  });

  factory SecurityInfo.fromJson(Map<String, dynamic> json) => SecurityInfo(
        activeCodes: asInt(json['active_codes']),
        setSize: asInt(json['set_size'], 10),
        codesAvailable: asBool(json['codes_available']),
        mfaEnabled: asBool(json['mfa_enabled']),
        lastGenerated: json['last_generated'] == null ? null : asString(json['last_generated']),
        events: asList(json['events'])
            .map((e) => SecurityEvent.fromJson(asMap(e)))
            .toList(),
      );

  final int activeCodes;
  final int setSize;
  final bool codesAvailable;
  final bool mfaEnabled;
  final String? lastGenerated;
  final List<SecurityEvent> events;
}

class AuthResult {
  const AuthResult({
    required this.user,
    required this.device,
    required this.token,
    required this.lease,
    this.recoveryCodes = const [],
  });

  factory AuthResult.fromJson(Map<String, dynamic> json) => AuthResult(
        user: AccountUser.fromJson(asMap(json['user'])),
        device: DeviceInfo.fromJson(asMap(json['device'])),
        token: asString(json['token']),
        lease: Lease.fromJson(asMap(json['lease'])),
        recoveryCodes: asList(json['recovery_codes']).map(asString).toList(),
      );

  final AccountUser user;
  final DeviceInfo device;
  final String token;
  final Lease lease;
  final List<String> recoveryCodes;
}

class PasswordChangeResult {
  const PasswordChangeResult({
    required this.token,
    required this.lease,
    required this.deviceId,
  });

  factory PasswordChangeResult.fromJson(Map<String, dynamic> json) =>
      PasswordChangeResult(
        token: asString(json['token']),
        lease: Lease.fromJson(asMap(json['lease'])),
        deviceId: asInt(asMap(json['device'])['id']),
      );

  final String token;
  final Lease lease;
  final int deviceId;
}

class SyncChange {
  const SyncChange({
    required this.seq,
    required this.entityType,
    required this.entityId,
    required this.op,
    required this.payload,
    required this.at,
  });

  factory SyncChange.fromJson(Map<String, dynamic> json) => SyncChange(
        seq: asInt(json['seq']),
        entityType: asString(json['entity_type']),
        entityId: asInt(json['entity_id']),
        op: asString(json['op']),
        payload: asMap(json['payload']),
        at: asString(json['at']),
      );

  final int seq;
  final String entityType;
  final int entityId;
  final String op;
  final Map<String, dynamic> payload;
  final String at;
}

/// One published assignment with learners still awaiting a review, from
/// `GET /api/v1/homework/queue` (the same HomeworkService query the web uses).
class HomeworkQueueItem {
  const HomeworkQueueItem({
    required this.id,
    required this.title,
    required this.className,
    required this.dueOn,
    required this.expected,
    required this.entered,
    required this.unreviewed,
    required this.daysOverdue,
  });

  factory HomeworkQueueItem.fromJson(Map<String, dynamic> json) =>
      HomeworkQueueItem(
        id: asInt(json['id']),
        title: asString(json['title']),
        className: asString(json['class_name']),
        dueOn: asString(json['due_on']),
        expected: asInt(json['expected']),
        entered: asInt(json['entered']),
        unreviewed: asInt(json['unreviewed']),
        daysOverdue: asInt(json['days_overdue']),
      );

  final int id;
  final String title;
  final String className;
  final String dueOn;
  final int expected;
  final int entered;
  final int unreviewed;
  final int daysOverdue;

  bool get overdue => daysOverdue > 0;
}

/// One learner on a review sheet. `status` is always one of the platform's
/// five review statuses; `pending` means not reviewed yet.
class HomeworkReviewRow {
  const HomeworkReviewRow({
    required this.studentId,
    required this.fullName,
    required this.studentCode,
    required this.status,
    required this.recorded,
    required this.feedback,
    this.score,
    this.percent,
  });

  factory HomeworkReviewRow.fromJson(Map<String, dynamic> json) =>
      HomeworkReviewRow(
        studentId: asInt(json['student_id']),
        fullName: asString(json['full_name']),
        studentCode: asString(json['student_code']),
        status: asString(json['status'], 'pending'),
        recorded: asBool(json['recorded']),
        score: asDoubleOrNull(json['score']),
        feedback: asString(json['feedback']),
        percent: asDoubleOrNull(json['percent']),
      );

  final int studentId;
  final String fullName;
  final String studentCode;
  final String status;
  final bool recorded;
  final double? score;
  final String feedback;
  final double? percent;
}

class HomeworkReviewSummary {
  const HomeworkReviewSummary({
    required this.roster,
    required this.pending,
    required this.submitted,
    required this.late,
    required this.missing,
    required this.excused,
    required this.reviewed,
    this.completion,
  });

  factory HomeworkReviewSummary.fromJson(Map<String, dynamic> json) =>
      HomeworkReviewSummary(
        roster: asInt(json['roster']),
        pending: asInt(json['pending']),
        submitted: asInt(json['submitted']),
        late: asInt(json['late']),
        missing: asInt(json['missing']),
        excused: asInt(json['excused']),
        reviewed: asInt(json['reviewed']),
        completion: asDoubleOrNull(json['completion']),
      );

  final int roster;
  final int pending;
  final int submitted;
  final int late;
  final int missing;
  final int excused;
  final int reviewed;
  final double? completion;
}

/// `GET /api/v1/homework/{id}/review` (and the saved answer to a POST).
class HomeworkReviewSheet {
  const HomeworkReviewSheet({
    required this.id,
    required this.title,
    required this.status,
    required this.className,
    required this.subject,
    required this.dueOn,
    required this.rows,
    required this.summary,
    required this.recording,
    this.maxScore,
  });

  factory HomeworkReviewSheet.fromJson(Map<String, dynamic> json) {
    final assignment = asMap(json['assignment']);
    return HomeworkReviewSheet(
      id: asInt(assignment['id']),
      title: asString(assignment['title']),
      status: asString(assignment['status']),
      className: asString(assignment['class_name']),
      subject: asString(assignment['subject']),
      dueOn: asString(assignment['due_on']),
      maxScore: asDoubleOrNull(assignment['max_score']),
      rows: asList(json['rows'])
          .map((r) => HomeworkReviewRow.fromJson(asMap(r)))
          .toList(),
      summary: HomeworkReviewSummary.fromJson(asMap(json['summary'])),
      recording: asBool(json['recording']),
    );
  }

  final int id;
  final String title;
  final String status;
  final String className;
  final String subject;
  final String dueOn;
  final double? maxScore;
  final List<HomeworkReviewRow> rows;
  final HomeworkReviewSummary summary;
  final bool recording;

  bool get canReview => recording && status != 'draft';
}

class PushResult {
  const PushResult({
    required this.operationId,
    required this.status,
    this.result,
    this.conflict,
  });

  factory PushResult.fromJson(Map<String, dynamic> json) => PushResult(
        operationId: asString(json['operation_id']),
        status: asString(json['status']),
        result: json['result'] == null ? null : asMap(json['result']),
        conflict: json['conflict'] == null ? null : asMap(json['conflict']),
      );

  final String operationId;
  final String status;
  final Map<String, dynamic>? result;
  final Map<String, dynamic>? conflict;
}