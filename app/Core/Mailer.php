<?php
namespace UniAssist\Core;

/**
 * E-mail interface. Nothing is "sent" unless MAIL_ENABLED is true in config/local.php and PHP's mail() accepts the message.
 * Until then isConfigured() is false and callers must tell the user honestly that no e-mail was sent.
 */
class Mailer
{
    public static function isConfigured()
    {
        return MAIL_ENABLED === true;
    }

    public static function send($to, $subject, $body)
    {
        if (!self::isConfigured() || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $headers = 'From: ' . MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8";
        return @mail($to, '=?UTF-8?B?' . base64_encode(str_replace(array("\r", "\n"), ' ', $subject)) . '?=', $body, $headers);
    }
}
