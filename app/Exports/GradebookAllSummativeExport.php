<?php

declare(strict_types=1);

namespace App\Exports;

/**
 * Exportación detallada con las notas formativas, examen, proyecto y sumativa ponderada.
 */
final class GradebookAllSummativeExport extends GradebookSummativeExport
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(array $data)
    {
        parent::__construct($data, true);
    }
}
