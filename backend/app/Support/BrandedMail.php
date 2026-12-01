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
        $from = (string) (\eSpace\Config\Config::get('MAIL_FROM_ADDRESS') ?: 'no-reply@tusome.ug');
        $fromName = (string) (\eSpace\Config\Config::get('MAIL_FROM_NAME') ?: 'Tusome');
        $enc = static fn (string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $headers = ['MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8', 'From: ' . $enc($fromName) . " <{$from}>"];
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = "Reply-To: {$replyTo}";
        }
        return @mail($to, $enc($subject), $html, implode("\r\n", $headers));
    }
}
