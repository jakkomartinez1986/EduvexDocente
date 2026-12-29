<?php

namespace App\Mail\Transport;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class BrevoApiTransport extends AbstractTransport
{
    public function __construct(
        protected string $apiKey,
        protected string $endpoint = 'https://api.brevo.com/v3',
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($dispatcher, $logger);
    }

    protected function doSend(SentMessage $message): void
    {
        $email = $message->getOriginalMessage();
        $envelope = $message->getEnvelope();

        if (! $email instanceof Email) {
            throw new TransportException('Brevo solo admite mensajes de tipo Email.');
        }

        $sender = $envelope->getSender();
        $payload = [
            'sender' => [
                'name' => $sender->getName() !== '' ? $sender->getName() : config('mail.from.name'),
                'email' => $sender->getAddress(),
            ],
            'to' => $this->formatRecipients($envelope->getRecipients()),
            'subject' => $email->getSubject() ?? '',
        ];

        $textContent = $email->getTextBody();
        $htmlContent = $email->getHtmlBody();

        if ($textContent !== null) {
            $payload['textContent'] = $textContent;
        }

        if ($htmlContent !== null) {
            $payload['htmlContent'] = $htmlContent;
        }

        if ($textContent === null && $htmlContent === null) {
            $payload['textContent'] = $email->getBody()?->toString() ?? '';
        }

        $attachments = [];

        foreach ($email->getAttachments() as $attachment) {
            if (! $attachment instanceof DataPart) {
                continue;
            }

            $attachments[] = [
                'name' => $attachment->getFilename() ?? 'adjunto',
                'content' => base64_encode((string) $attachment->getBody()),
                'contentType' => $attachment->getMediaType().'/'.$attachment->getMediaSubtype(),
            ];
        }

        if ($attachments !== []) {
            $payload['attachment'] = $attachments;
        }

        $response = $this->http()
            ->post('/smtp/email', $payload);

        if ($response->status() !== 201) {
            throw new TransportException(
                'Brevo API devolvió HTTP '.$response->status().': '.((string) ($response->json('message') ?? 'Error al enviar el correo')),
            );
        }
    }

    public function verify(): bool
    {
        return $this->http()->get('/account')->successful();
    }

    public function __toString(): string
    {
        return 'brevo+api://default';
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, array{email: string, name?: string}>
     */
    protected function formatRecipients(array $addresses): array
    {
        $recipients = [];

        foreach ($addresses as $address) {
            $recipient = ['email' => $address->getAddress()];

            if ($address->getName() !== '') {
                $recipient['name'] = $address->getName();
            }

            $recipients[] = $recipient;
        }

        return $recipients;
    }

    protected function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->endpoint, '/'))
            ->withHeaders(['api-key' => $this->apiKey])
            ->acceptJson()
            ->timeout(30);
    }
}
