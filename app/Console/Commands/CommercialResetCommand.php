<?php

namespace App\Console\Commands;

use App\Services\CommercialResetService;
use Illuminate\Console\Command;

class CommercialResetCommand extends Command
{
    protected $signature = 'locknode:commercial-reset
        {--lote=2026_11 : Identificador del lote de archivo inmutable}
        {--backup-file= : Ruta al dump lógico verificado previo al reinicio}
        {--backup-sha256= : SHA-256 esperado del respaldo}
        {--restore-verified-file= : Ruta al comprobante JSON de restauración aislada verificada}
        {--execute : Ejecuta el archivado y retiro (por defecto opera en dry-run)}
        {--rollback : Revierte un reinicio comercial previo desde el lote archivado}
        {--confirm= : Frase de confirmación explícita (REINICIO-COMERCIAL o REVERTIR-REINICIO)}';

    protected $description = 'Archiva y reinicia el CRM comercial de forma reversible (dry-run por defecto).';

    public function handle(CommercialResetService $service): int
    {
        $lote = (string) $this->option('lote');

        if ($this->option('rollback')) {
            if ($this->option('confirm') !== CommercialResetService::CONFIRM_ROLLBACK) {
                $this->error('Para revertir debes pasar --confirm=' . CommercialResetService::CONFIRM_ROLLBACK);
                return self::FAILURE;
            }
            $result = $service->rollback($lote);
            $this->info(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        if (!$this->option('execute')) {
            $result = $service->dryRun($lote);
            $this->info(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        if ($this->option('confirm') !== CommercialResetService::CONFIRM_EXECUTE) {
            $this->error('Confirmación explícita requerida: --confirm=' . CommercialResetService::CONFIRM_EXECUTE);
            return self::FAILURE;
        }

        $result = $service->execute(
            $lote,
            $this->option('backup-file'),
            false,
            $this->option('backup-sha256') ?: null,
            $this->option('restore-verified-file') ?: null
        );
        $this->info(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }
}
