<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Academic\BehavioralEvaluationService;
use App\Services\AcademicYearService;
use App\Services\Identity\SuperAdminService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('behavioral:recalculate {--year= : Id del año lectivo; por defecto el activo} {--actor= : Id del usuario ADMIN o SUPER-ADMIN que autoriza} {--reason=Correccion tras cierre de Junta : Motivo de la trazabilidad}')]
#[Description('Recalcula autorizadamente las consolidaciones comportamentales divergentes tras un cierre de Junta.')]
class RecalculateBehavioralConsolidations extends Command
{
    public function handle(AcademicYearService $yearService, BehavioralEvaluationService $behavioral): int
    {
        $yearId = (int) ($this->option('year') ?: $yearService->getActiveYearId());

        if ($yearId === 0) {
            $this->warn('No hay año lectivo activo. Nada que recalcular.');

            return self::SUCCESS;
        }

        $actor = User::find((int) $this->option('actor'));

        if ($actor === null || ! $actor->hasAnyRole(['ADMIN', SuperAdminService::ROLE_NAME])) {
            $this->error('Se requiere un --actor con rol ADMIN o SUPER-ADMIN.');

            return self::FAILURE;
        }

        $reason = $this->option('reason');
        $count = $behavioral->recalculateDivergences($yearId, $actor, is_string($reason) ? $reason : 'Correccion tras cierre de Junta');

        $this->info("Recalculadas {$count} consolidación(es) comportamentales autorizadas.");

        return self::SUCCESS;
    }
}
