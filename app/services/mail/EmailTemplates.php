<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Bilingual transactional e-mail bodies (Arabic first, English second).
 *
 * Every rendered message is a table-based, inline-styled document that
 * survives Outlook and Gmail's CSS stripping. No secret is ever interpolated
 * into a stored body: the reset link is single-use and expires, and the
 * recovery-code notice never carries the codes themselves.
 */
final class EmailTemplates
{
    private const BRAND = '#0d5c4a';
    private const BRAND_DARK = '#0a463a';
    private const INK = '#1f2933';
    private const MUTED = '#66717c';
    private const PAGE = '#f3f6f5';

    /**
     * @param array<string,mixed> $vars
     * @return array{subject:string, html:string, text:string}
     */
    public static function render(string $type, string $locale, array $vars): array
    {
        $locale = $locale === 'ar' ? 'ar' : 'en';
        $school = trim((string) ($vars['school_name'] ?? '')) ?: 'NIZAM';

        return match ($type) {
            'password_reset' => self::passwordReset($locale, $school, $vars),
            'password_changed' => self::passwordChanged($locale, $school, $vars),
            'recovery_codes_issued' => self::recoveryCodesIssued($locale, $school, $vars),
            default => throw new \InvalidArgumentException('Unknown e-mail template: ' . $type),
        };
    }

    /** @param array<string,mixed> $vars */
    private static function passwordReset(string $locale, string $school, array $vars): array
    {
        $name = (string) ($vars['name'] ?? '');
        $username = (string) ($vars['username'] ?? '');
        $url = (string) ($vars['reset_url'] ?? '');
        $minutes = max(5, (int) ($vars['expires_minutes'] ?? 30));

        if ($locale === 'ar') {
            $subject = 'إعادة تعيين كلمة المرور — ' . $school;
            $title = 'طلب إعادة تعيين كلمة المرور';
            $greeting = $name !== '' ? 'مرحبًا ' . $name . '،' : 'مرحبًا،';
            $intro = 'وصلنا طلب لإعادة تعيين كلمة المرور الخاصة بحسابك في ' . $school
                . '. اضغط الزر أدناه لاختيار كلمة مرور جديدة. الرابط صالح لمدة ' . $minutes . ' دقيقة ويعمل مرة واحدة فقط.';
            $button = 'اختيار كلمة مرور جديدة';
            $fallback = 'إذا لم يعمل الزر، انسخ هذا الرابط والصقه في المتصفح:';
            $ignore = 'إذا لم تطلب هذا التغيير، تجاهل هذه الرسالة؛ كلمة مرورك الحالية تبقى كما هي ولن يُفتح رابط آخر بنجاح.';
            $usernameLabel = 'اسم المستخدم';
            $foot = 'رسالة آلية من ' . $school . '. لا تشارك هذا الرابط مع أي شخص.';
        } else {
            $subject = 'Reset your password — ' . $school;
            $title = 'Password reset request';
            $greeting = $name !== '' ? 'Hello ' . $name . ',' : 'Hello,';
            $intro = 'We received a request to reset the password for your ' . $school
                . ' account. Choose a new password with the button below. The link is valid for ' . $minutes
                . ' minutes and works once.';
            $button = 'Choose a new password';
            $fallback = 'If the button does not work, copy this link into your browser:';
            $ignore = 'If you did not request this change, ignore this message; your current password stays in place and the link will not work for anyone else.';
            $usernameLabel = 'Username';
            $foot = 'Automated message from ' . $school . '. Never share this link with anyone.';
        }

        $body = self::paragraph($greeting)
            . self::paragraph($intro)
            . self::button($url, $button)
            . self::paragraph(self::e($fallback), self::MUTED, '13px')
            . self::linkFallback($url)
            . self::paragraph(self::e($ignore), self::MUTED, '13px');

        $meta = '';
        if ($username !== '') {
            $meta = self::metaRow($usernameLabel, $username);
        }

        $html = self::shell($locale, $school, $title, $body . $meta, $foot);

        $text = implode("\n\n", array_filter([
            $greeting,
            $intro,
            $button . ': ' . $url,
            $ignore,
            $foot,
        ]));

        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    /** @param array<string,mixed> $vars */
    private static function passwordChanged(string $locale, string $school, array $vars): array
    {
        $name = (string) ($vars['name'] ?? '');
        $username = (string) ($vars['username'] ?? '');
        $changedAt = (string) ($vars['changed_at'] ?? '');

        if ($locale === 'ar') {
            $subject = 'تم تغيير كلمة المرور — ' . $school;
            $title = 'تم تغيير كلمة المرور';
            $greeting = $name !== '' ? 'مرحبًا ' . $name . '،' : 'مرحبًا،';
            $intro = 'تم تغيير كلمة المرور الخاصة بحسابك في ' . $school
                . '، وتم إنهاء كل الجلسات الأخرى المفتوحة على أجهزة أخرى.';
            $advice = 'إذا لم تقم بهذا التغيير، تواصل مع إدارة المدرسة فورًا لاستعادة الحساب.';
            $usernameLabel = 'اسم المستخدم';
            $timeLabel = 'وقت التغيير';
            $foot = 'رسالة آلية من ' . $school . ' لأغراض الأمان.';
        } else {
            $subject = 'Your password was changed — ' . $school;
            $title = 'Password changed';
            $greeting = $name !== '' ? 'Hello ' . $name . ',' : 'Hello,';
            $intro = 'The password for your ' . $school
                . ' account was changed, and every other open session on other devices was signed out.';
            $advice = 'If you did not make this change, contact the school office immediately so the account can be recovered.';
            $usernameLabel = 'Username';
            $timeLabel = 'Changed at';
            $foot = 'Automated security message from ' . $school . '.';
        }

        $body = self::paragraph($greeting)
            . self::paragraph($intro)
            . self::notice($advice)
            . ($username !== '' ? self::metaRow($usernameLabel, $username) : '')
            . ($changedAt !== '' ? self::metaRow($timeLabel, $changedAt) : '');

        $html = self::shell($locale, $school, $title, $body, $foot);
        $text = implode("\n\n", array_filter([$greeting, $intro, $advice, $foot]));

        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    /** @param array<string,mixed> $vars */
    private static function recoveryCodesIssued(string $locale, string $school, array $vars): array
    {
        $name = (string) ($vars['name'] ?? '');
        $username = (string) ($vars['username'] ?? '');
        $count = max(1, (int) ($vars['count'] ?? 10));
        $generatedAt = (string) ($vars['generated_at'] ?? '');

        if ($locale === 'ar') {
            $subject = 'أكواد استرداد جديدة — ' . $school;
            $title = 'تم إنشاء أكواد استرداد جديدة';
            $greeting = $name !== '' ? 'مرحبًا ' . $name . '،' : 'مرحبًا،';
            $intro = 'أُنشئت مجموعة جديدة من ' . $count . ' أكواد استرداد لحسابك في ' . $school
                . '، وأصبحت المجموعة السابقة غير صالحة. الأكواد الجديدة تظهر لك على الشاشة فقط ولم تُرسل في هذا البريد.';
            $advice = 'إذا لم تطلب هذه الأكواد، غيّر كلمة المرور فورًا وتواصل مع إدارة المدرسة.';
            $usernameLabel = 'اسم المستخدم';
            $timeLabel = 'وقت الإنشاء';
            $foot = 'رسالة آلية من ' . $school . ' لأغراض الأمان.';
        } else {
            $subject = 'New recovery codes — ' . $school;
            $title = 'New recovery codes were created';
            $greeting = $name !== '' ? 'Hello ' . $name . ',' : 'Hello,';
            $intro = 'A new set of ' . $count . ' recovery codes was created for your ' . $school
                . ' account, and the previous set no longer works. The codes themselves are shown on screen only and are never included in this message.';
            $advice = 'If you did not request new codes, change your password now and contact the school office.';
            $usernameLabel = 'Username';
            $timeLabel = 'Created at';
            $foot = 'Automated security message from ' . $school . '.';
        }

        $body = self::paragraph($greeting)
            . self::paragraph($intro)
            . self::notice($advice)
            . ($username !== '' ? self::metaRow($usernameLabel, $username) : '')
            . ($generatedAt !== '' ? self::metaRow($timeLabel, $generatedAt) : '');

        $html = self::shell($locale, $school, $title, $body, $foot);
        $text = implode("\n\n", array_filter([$greeting, $intro, $advice, $foot]));

        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    private static function shell(string $locale, string $school, string $title, string $body, string $footer): string    {
        $dir = $locale === 'ar' ? 'rtl' : 'ltr';
        $align = $locale === 'ar' ? 'right' : 'left';
        $schoolName = self::e($school);

        return '<!DOCTYPE html><html lang="' . $locale . '" dir="' . $dir . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . self::e($title) . '</title></head>'
            . '<body style="margin:0;padding:0;background:' . self::PAGE . ';font-family:\'Segoe UI\',Tahoma,Arial,sans-serif;color:' . self::INK . ';">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::PAGE . ';padding:28px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 10px 30px rgba(15,42,36,.10);">'
            . '<tr><td style="background:' . self::BRAND . ';padding:22px 28px;" align="' . $align . '">'
            . '<div style="color:#ffffff;font-size:18px;font-weight:700;letter-spacing:.2px;">' . $schoolName . '</div>'
            . '<div style="color:rgba(255,255,255,.75);font-size:12px;margin-top:2px;">NIZAM</div>'
            . '</td></tr>'
            . '<tr><td style="padding:30px 28px 10px;" align="' . $align . '">'
            . '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.35;color:' . self::INK . ';">' . self::e($title) . '</h1>'
            . $body
            . '</td></tr>'
            . '<tr><td style="padding:8px 28px 28px;" align="' . $align . '">'
            . '<div style="border-top:1px solid #e4eae7;padding-top:16px;color:' . self::MUTED . ';font-size:12px;line-height:1.7;">' . self::e($footer) . '</div>'
            . '</td></tr>'
            . '</table>'
            . '</td></tr></table></body></html>';
    }

    private static function paragraph(string $text, string $color = self::INK, string $size = '15px'): string
    {
        return '<p style="margin:0 0 16px;font-size:' . $size . ';line-height:1.75;color:' . $color . ';">' . $text . '</p>';
    }

    private static function button(string $url, string $label): string
    {
        if ($url === '') {
            return '';
        }

        return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:6px 0 20px;"><tr>'
            . '<td style="background:' . self::BRAND . ';border-radius:10px;">'
            . '<a href="' . self::e($url) . '" target="_blank" rel="noopener" '
            . 'style="display:inline-block;padding:14px 26px;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;">'
            . self::e($label) . '</a></td></tr></table>';
    }

    private static function linkFallback(string $url): string
    {
        if ($url === '') {
            return '';
        }

        return '<p style="margin:0 0 18px;font-size:12px;line-height:1.7;color:' . self::BRAND_DARK
            . ';word-break:break-all;">' . self::e($url) . '</p>';
    }

    private static function notice(string $text): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;">'
            . '<tr><td style="background:#f4f8f6;border:1px solid #dbe7e1;border-radius:10px;padding:12px 14px;'
            . 'font-size:13px;line-height:1.7;color:' . self::INK . ';">' . self::e($text) . '</td></tr></table>';
    }

    private static function metaRow(string $label, string $value): string
    {
        return '<p style="margin:0 0 6px;font-size:13px;color:' . self::MUTED . ';">'
            . self::e($label) . ': <span style="color:' . self::INK . ';font-weight:600;">' . self::e($value) . '</span></p>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
