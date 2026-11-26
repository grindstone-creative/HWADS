<?php
if (!defined('ABSPATH')) { exit; }

/** Route standard WordPress mail to one test inbox on an opted-in sandbox. */
final class HPADS_Sandbox_Mail {
    const SUBJECT_PREFIX = '[Hivertise Sandbox] ';

    static function init() {
        if (!HPADS_Metrics_Sandbox::sandbox()) { return; }
        add_filter('wp_mail', [self::class, 'route'], PHP_INT_MAX);
        add_filter('pre_wp_mail', [self::class, 'block_without_inbox'], PHP_INT_MIN);
        add_action('phpmailer_init', [self::class, 'lock_recipient'], PHP_INT_MAX);
    }

    static function inbox() {
        $address = defined('HIVERTISE_SANDBOX_EMAIL') ? HIVERTISE_SANDBOX_EMAIL : '';
        return is_string($address) ? (is_email(trim($address)) ?: '') : '';
    }

    static function route($message) {
        $message['to'] = self::inbox();
        $subject = (string)($message['subject'] ?? '');
        if (strpos($subject, self::SUBJECT_PREFIX) !== 0) {
            $message['subject'] = self::SUBJECT_PREFIX.$subject;
        }
        $headers = $message['headers'] ?? [];
        if (is_string($headers)) { $headers = preg_split('/\r\n|\r|\n/', $headers); }
        $safe = [];
        $skip = false;
        foreach ((array)$headers as $header) {
            if (!is_string($header)) { continue; }
            foreach (preg_split('/\r\n|\r|\n/', $header) as $line) {
                if ($line === '') { continue; }
                if (!preg_match('/^[ \t]/', $line) || preg_match('/^[ \t]+[a-z-]+[ \t]*:/i', $line)) {
                    $skip = (bool)preg_match('/^\s*(?:resent-)?(?:to|cc|bcc|reply-to)\s*:/i', $line);
                }
                if (!$skip) { $safe[] = $line; }
            }
        }
        $message['headers'] = $safe;
        return $message;
    }

    static function block_without_inbox($result) {
        return self::inbox() === '' ? false : $result;
    }

    /** Also remove recipients inserted directly into WordPress's standard mailer. */
    static function lock_recipient($mailer) {
        $mailer->clearAllRecipients();
        $mailer->clearReplyTos();
        $address = self::inbox();
        if ($address !== '') { $mailer->addAddress($address); }
    }
}
