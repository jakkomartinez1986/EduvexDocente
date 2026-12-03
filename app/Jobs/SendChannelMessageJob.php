<?php

namespace App\Jobs;

use App\Models\Incidents\NotificationChannel;
use App\Services\Messaging\MessagingManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Envío de mensajería por canal (whatsapp/telegram/email).
 *
 * Robustez (H-04): el job es único por canal+destino+mensaje (evita envíos
 * duplicados por doble clic), con reintentos con backoff exponencial y timeout
 * amplio para redes externas, enrutado a la cola `notifications`.
 */
class SendChannelMessageJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 60, 120, 240];

    public int $timeout = 180;

    public function __construct(
        public readonly string $channel,
        public readonly string $to,
        public readonly string $message,
        public readonly ?string $pdfPath = null,
        public readonly ?string $pdfName = null,
        public readonly ?int $notificationChannelId = null,
        public readonly ?string $pdfDisk = null,
    ) {
        $this->onQueue('notifications');
    }

    /**
     * Clave de unicidad: no enviar dos veces el mismo contenido al mismo
     * destinatario en una ventana corta (dedupe de envíos duplicados).
     */
    public function uniqueId(): string
    {
        return "{$this->channel}:{$this->to}:{$this->message}";
    }

    public function handle(MessagingManager $messaging): void
    {
        $pdfPath = $this->resolvePdfPath();

        try {
            $result = $messaging->send($this->channel, $this->to, $this->message, $pdfPath, $this->pdfName);
        } finally {
            $this->cleanupTemporaryPdf($pdfPath);
        }

        $this->updateChannelStatus($result->success ? 'sent' : 'failed');

        if (! $result->success) {
            Log::warning('Envío de canal falló', [
                'channel' => $this->channel,
                'to' => $this->to,
                'error' => $result->error,
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->notificationChannelId !== null) {
            $this->updateChannelStatus('failed');
        }

        Log::error('Envío de canal agotó reintentos', [
            'channel' => $this->channel,
            'to' => $this->to,
            'exception' => $exception?->getMessage(),
        ]);
    }

    private function updateChannelStatus(string $status): void
    {
        if ($this->notificationChannelId === null) {
            return;
        }

        NotificationChannel::query()
            ->where('id', $this->notificationChannelId)
            ->where('status', 'pending')
            ->update([
                'status' => $status,
                'sent_at' => now(),
            ]);
    }

    /**
     * Devuelve una ruta local del adjunto. Cuando el PDF vive en Object Storage
     * (Laravel Cloud) se descarga a un temporal; los canales de mensajería solo
     * saben adjuntar archivos locales.
     */
    private function resolvePdfPath(): ?string
    {
        if ($this->pdfPath === null || $this->pdfDisk === null) {
            return $this->pdfPath;
        }

        $disk = Storage::disk($this->pdfDisk);

        if (! $disk->exists($this->pdfPath)) {
            return null;
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'eduvex-report-');

        if ($temporaryPath === false) {
            return null;
        }

        file_put_contents($temporaryPath, $disk->get($this->pdfPath));

        return $temporaryPath;
    }

    private function cleanupTemporaryPdf(?string $pdfPath): void
    {
        if ($pdfPath === null || $pdfPath === $this->pdfPath) {
            return;
        }

        @unlink($pdfPath);
    }
}
