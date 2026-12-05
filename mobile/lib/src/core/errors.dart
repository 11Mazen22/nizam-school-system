import '../../l10n/generated/app_localizations.dart';
import 'api_client.dart';

/// Maps the platform's error codes to localized, honest messages. Policy and
/// activation codes arrive prefixed (`policy:password_too_short`).
String describeError(AppLocalizations l10n, Object error) =>
    describeErrorCode(l10n, error is ApiFailure ? error.code : error.toString());

String describeErrorCode(AppLocalizations l10n, String code) {
  if (code.startsWith('policy:')) {
    return switch (code.substring(7)) {
      'password_required' => l10n.policyRequired,
      'password_too_short' => l10n.policyTooShort(12),
      'password_too_long' => l10n.policyTooLong(200),
      'password_mismatch' => l10n.policyMismatch,
      'password_common' => l10n.policyCommon,
      'password_identity' => l10n.policyIdentity,
      'password_reused' => l10n.policyReused,
      'password_weak' => l10n.policyWeak,
      _ => l10n.errorGeneric,
    };
  }
  if (code.startsWith('activation:')) {
    return switch (code.substring(11)) {
      'invalid' || 'invalid_purpose' => l10n.activationInvalid,
      'expired' => l10n.activationExpired,
      'throttled' => l10n.activationThrottled,
      'inactive' => l10n.activationInactive,
      _ => l10n.activationUnavailable,
    };
  }
  return switch (code) {
    'invalid' => l10n.errInvalid,
    'locked' => l10n.errLocked,
    'throttled' => l10n.errThrottled,
    'pending' => l10n.errPending,
    'password_change_required' => l10n.errPasswordChangeRequired,
    'device_revoked' => l10n.errDeviceRevoked,
    'gateway_mode' => l10n.errGatewayMode,
    'mfa_required' => l10n.mfaRequired,
    'unauthorized' => l10n.errSessionExpired,
    'current_password_required' => l10n.errInvalid,
    'not_found' || 'invoice_not_found' => l10n.errNotFound,
    'forbidden' || 'forbidden_kind' => l10n.errForbidden,
    'network' || 'no_server' => l10n.errNetwork,
    'unavailable' => l10n.activationUnavailable,
    'module_disabled' => l10n.errModuleDisabled,
    'received' || 'attachment' => l10n.admissionsOfferNeedsDocs,
    'needs_independent_approver' => l10n.recoveryNeedsIndependent,
    'not_pending' || 'not_verified' || 'conflict' =>
      l10n.recoveryStateChanged,
    'reason_required' => l10n.recoveryReasonRequired,
    'status' || 'decision' || 'kind' => l10n.errInvalid,
    'payment_exceeds_balance' => l10n.financeExceeds,
    'invoice_already_paid' => l10n.financeSettled,
    'invoice_cancelled' => l10n.financeCancelled,
    'period_locked' => l10n.financePeriodLocked,
    'invalid_payment_amount' => l10n.financeInvalidAmount,
    _ => l10n.errorGeneric,
  };
}