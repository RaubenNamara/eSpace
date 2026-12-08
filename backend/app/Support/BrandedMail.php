<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * A plain Tusome-branded email (wordmark, white card on cream), sent with PHP's mail() - the
 * server's own mail, as the demo links are (DemoRequestController::emailLink). The body is plain
 * text: escaped, with its line breaks kept.
 */
final class BrandedMail
{
    /** True when the server accepted the email for delivery */
    public static function send(string $to, string $subject, string $text, ?string $replyTo = null, string $footer = ''): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $body = nl2br($e(trim($text)), false);
        $foot = $footer !== '' ? '<p style="color:#94a3b8;font-size:12px;margin:16px 4px">' . $e($footer) . '</p>' : '';
        $html = "<!doctype html><html><body style=\"margin:0;background:#faf5e8;font-family:Segoe UI,Arial,sans-serif\">
<div style=\"max-width:560px;margin:0 auto;padding:24px\">
  <p style=\"font-size:22px;font-weight:700;margin:0 0 16px;color:#14307d\">Tusome<span style=\"color:#d9a520\">.</span></p>
  <div style=\"background:#fff;border:1px solid #e7dcc0;border-radius:16px;padding:24px;color:#334155;line-height:1.6;font-size:15px\">{$body}</div>
  {$foot}
</div></body></html>";
        return self::deliver($to, $subject, $html, $replyTo);
    }

    // Tusome's own mailbox: every email the site sends comes from it, and replies land in it
    public const SUPPORT_ADDRESS = 'support@tusome.ug';

    /**
     * The address emails come from: MAIL_FROM_ADDRESS, unless it is unset or a placeholder on a
     * domain Tusome doesn't own (the old "noreply@espace.com") - mail from there fails the
     * receiving server's checks and lands in spam, so support@tusome.ug is used instead.
     */
    public static function fromAddress(): string
    {
        $from = trim((string) \eSpace\Config\Config::get('MAIL_FROM_ADDRESS', ''));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) || preg_match('/@(espace\.com|example\.com|localhost)$/i', $from)) {
            return self::SUPPORT_ADDRESS;
        }
        return $from;
    }

    public static function fromName(): string
    {
        $name = trim((string) \eSpace\Config\Config::get('MAIL_FROM_NAME', ''));
        return ($name === '' || strcasecmp($name, 'eSpace') === 0) ? 'Tusome' : $name;
    }

    /**
     * Sends a finished HTML email with PHP's mail(): From Tusome's mailbox, Reply-To it (or the
     * given address), and the envelope sender (-f) the same, so the server signs it for tusome.ug
     * and SPF/DKIM pass. True when the server accepted it for delivery.
     */
    public static function deliver(string $to, string $subject, string $html, ?string $replyTo = null): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $from = self::fromAddress();
        $enc = static fn (string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $reply = ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) ? $replyTo : $from;
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $enc(self::fromName()) . " <{$from}>",
            "Reply-To: {$reply}",
        ];
        return @mail($to, $enc($subject), $html, implode("\r\n", $headers), '-f' . $from);
    }
}
