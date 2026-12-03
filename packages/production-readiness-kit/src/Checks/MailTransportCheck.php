<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class MailTransportCheck extends AbstractCheck
{
    public const WEIGHT = 4;

    public function id(): string
    {
        return 'mail_transport';
    }

    public function name(): string
    {
        return 'Mail transport is configured';
    }

    public function run(): CheckResult
    {
        $mailer = (string) config('mail.default');
        $config = (array) config("mail.mailers.{$mailer}", []);
        $transport = (string) ($config['transport'] ?? '');

        if ($transport === '' || in_array($transport, ['array', 'null'], true)) {
            return CheckResult::fail("Mailer \"{$mailer}\" discards every message.", 'Set MAIL_MAILER to smtp, ses, postmark or resend.');
        }

        if ($transport === 'log') {
            return CheckResult::warn("Mailer \"{$mailer}\" only writes mail to the log.", 'Set MAIL_MAILER to smtp, ses, postmark or resend.');
        }

        if ($transport === 'smtp') {
            $host = (string) ($config['host'] ?? '');

            if ($host === '' || in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
                return CheckResult::warn("SMTP host is \"{$host}\", which is usually a dev mail catcher.", 'Set MAIL_HOST to your real SMTP server.');
            }
        }

        return CheckResult::pass("Mailer \"{$mailer}\" uses the {$transport} transport.");
    }
}
