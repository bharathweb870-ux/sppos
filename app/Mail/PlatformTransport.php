<?php

namespace App\Mail;

use App\Services\PlatformMailService;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Sends Laravel mail through the provider and sender saved in Platform Admin settings.
 */
class PlatformTransport implements TransportInterface
{
    public function __construct(private readonly PlatformMailService $mail)
    {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $envelope ??= Envelope::create($message);

        if ($message instanceof Email) {
            $subject = (string) ($message->getSubject() ?? '');
            $html = $this->htmlBody($message);

            foreach ($envelope->getRecipients() as $recipient) {
                $result = $this->mail->send($recipient->getAddress(), $subject, $html);

                if (! $result['ok']) {
                    Log::warning('Platform mail send failed.', [
                        'to' => $recipient->getAddress(),
                        'subject' => $subject,
                        'message' => $result['message'],
                    ]);
                }
            }
        }

        return new SentMessage($message, $envelope);
    }

    private function htmlBody(Email $message): string
    {
        $html = $message->getHtmlBody();

        if (is_resource($html)) {
            $html = stream_get_contents($html);
        }

        if (is_string($html) && $html !== '') {
            return $html;
        }

        $text = $message->getTextBody();

        return nl2br(htmlspecialchars((string) $text));
    }

    public function __toString(): string
    {
        return 'platform://';
    }
}
