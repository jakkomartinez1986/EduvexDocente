<?php

declare(strict_types=1);

use App\Mail\Transport\BrevoApiTransport;
use App\Services\Messaging\EmailSender;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

function configureBrevoMailerForTest(): void
{
    config()->set('mail.default', 'brevo');
    config()->set('services.brevo.key', 'xkeysib-test-key');
    Mail::purge('brevo');
}

test('brevo envia por la api transaccional con la api key configurada', function () {
    configureBrevoMailerForTest();
    config()->set('mail.from.address', 'remitente@escuela.edu.ec');
    config()->set('mail.from.name', 'Eduvex');

    Http::fake([
        'api.brevo.com/v3/smtp/email' => Http::response(['messageId' => 'brevo-123'], 201),
    ]);

    $result = app(EmailSender::class)->send('representante@correo.com', 'Cuerpo de la notificación');

    expect($result->success)->toBeTrue();

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://api.brevo.com/v3/smtp/email'
            && $request->header('api-key')[0] === 'xkeysib-test-key'
            && $request['sender']['email'] === 'remitente@escuela.edu.ec'
            && $request['to'][0]['email'] === 'representante@correo.com'
            && str_contains((string) $request['textContent'], 'Cuerpo de la notificación');
    });
});

test('brevo reporta error cuando la api rechaza el envio', function () {
    config()->set('mail.default', 'brevo');
    config()->set('services.brevo.key', 'xkeysib-invalid');

    Http::fake([
        'api.brevo.com/v3/smtp/email' => Http::response(['message' => 'API key does not exist'], 401),
    ]);

    $result = app(EmailSender::class)->send('representante@correo.com', 'Cuerpo');

    expect($result->success)->toBeFalse()
        ->and($result->error)->toContain('401');
});

test('verify de brevo valida la api key contra la cuenta', function () {
    config()->set('mail.default', 'brevo');
    config()->set('services.brevo.key', 'xkeysib-test-key');

    Http::fake([
        'api.brevo.com/v3/account' => Http::response(['email' => 'admin@escuela.edu.ec'], 200),
    ]);

    expect(app(EmailSender::class)->verify()->success)->toBeTrue();

    expect(Mail::mailer('brevo')->getSymfonyTransport())->toBeInstanceOf(BrevoApiTransport::class);
});

test('verify de brevo falla si falta la api key', function () {
    config()->set('mail.default', 'brevo');
    config()->set('services.brevo.key', null);

    $result = app(EmailSender::class)->verify();

    expect($result->success)->toBeFalse()
        ->and($result->error)->toContain('BREVO_API_KEY');
});

test('envio por brevo incluye el archivo adjunto en base64', function () {
    config()->set('mail.default', 'brevo');
    config()->set('services.brevo.key', 'xkeysib-test-key');

    Http::fake([
        'api.brevo.com/v3/smtp/email' => Http::response(['messageId' => 'brevo-124'], 201),
    ]);

    $pdfPath = storage_path('app/public/whatsapp-pdfs/test-brevo.pdf');
    File::ensureDirectoryExists(dirname($pdfPath));
    file_put_contents($pdfPath, '%PDF-1.4 brevo');

    try {
        $result = app(EmailSender::class)->send('representante@correo.com', 'Cuerpo', $pdfPath, 'notificacion.pdf');

        expect($result->success)->toBeTrue($result->error ?? '');

        Http::assertSent(function ($request): bool {
            return ($request['attachment'][0]['name'] ?? null) === 'notificacion.pdf'
                && ($request['attachment'][0]['content'] ?? null) === base64_encode('%PDF-1.4 brevo');
        });
    } finally {
        @unlink($pdfPath);
    }
});
