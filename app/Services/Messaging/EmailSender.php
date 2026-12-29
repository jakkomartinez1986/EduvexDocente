<?php

namespace App\Services\Messaging;

use App\Mail\GenericChannelMail;
use App\Mail\Transport\BrevoApiTransport;
use App\Services\Messaging\Contracts\ChannelSender;
use Illuminate\Support\Facades\Mail;

class EmailSender implements ChannelSender
{
    public function send(string $to, string $message, ?string $pdfPath = null, ?string $pdfName = null): SendResult
    {
        try {
            $mailable = new GenericChannelMail($message);

            if ($pdfPath !== null && is_file($pdfPath)) {
                $mailable->attach($pdfPath, ['as' => $pdfName ?? basename($pdfPath)]);
            }

            Mail::to($to)->sendNow($mailable);

            return SendResult::ok();
        } catch (\Throwable $e) {
            return SendResult::fail($e->getMessage());
        }
    }

    public function verify(): SendResult
    {
        $mailer = (string) config('mail.default');

        if ($mailer === '') {
            return SendResult::fail('MAIL_MAILER no configurado.');
        }

        if ($mailer === 'brevo') {
            if (blank(config('services.brevo.key'))) {
                return SendResult::fail('BREVO_API_KEY no configurada en .env.');
            }

            try {
                /** @var BrevoApiTransport $transport */
                $transport = Mail::mailer('brevo')->getSymfonyTransport();

                return $transport->verify()
                    ? SendResult::ok()
                    : SendResult::fail('No se pudo validar la API key de Brevo.');
            } catch (\Throwable $e) {
                return SendResult::fail($e->getMessage());
            }
        }

        return SendResult::ok();
    }
}
