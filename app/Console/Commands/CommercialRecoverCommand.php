<?php

namespace App\Console\Commands;

use App\Services\CommercialResetService;
use Illuminate\Console\Command;

class CommercialRecoverCommand extends Command
{
    protected $signature = 'locknode:commercial-recover
        {--lote=2026_11 : Lote de archivo origen}
        {--org= : ID de la organización autorizada}
        {--ids= : Lista de IDs de prospecto_organizacion separados por coma}
        {--execute : Ejecuta la recuperación (por defecto dry-run)}';

    protected $description = 'Recupera selectivamente registros comerciales archivados para una organización específica (dry-run por defecto).';

    public function handle(CommercialResetService $service): int
    {
        $orgId = (int) $this->option('org');
        $rawIds = (string) $this->option('ids');
        $ids = array_filter(array_map('intval', explode(',', $rawIds)), fn ($v) => $v > 0);

        if ($orgId <= 0 || empty($ids)) {
            $this->error('Debes especificar --org=<id> y --ids=<id1,id2,...>.');
            return self::FAILURE;
        }

        $result = $service->recoverSelective(
            (string) $this->option('lote'),
            $orgId,
            $ids,
            !$this->option('execute')
        );

        $this->info(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }
}
