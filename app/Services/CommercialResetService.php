<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CommercialResetService
{
    public const CONFIRM_EXECUTE = 'REINICIO-COMERCIAL';
    public const CONFIRM_ROLLBACK = 'REVERTIR-REINICIO';

    private function validateLote(string $lote): string
    {
        if (!preg_match('/^[a-z0-9_]{4,24}$/', $lote)) {
            throw new RuntimeException("Lote inválido '{$lote}'. Usa solo minúsculas, números y guion bajo (4–24 caracteres).");
        }

        return $lote;
    }

    public function archiveTableNames(string $lote): array
    {
        $lote = $this->validateLote($lote);

        return [
            'master' => "archive_{$lote}_prospectos_master",
            'rel' => "archive_{$lote}_prospecto_organizacion",
            'hist' => "archive_{$lote}_historial_extracciones",
            'suppression' => "archive_{$lote}_supresion_no_contacto",
        ];
    }

    public function dryRun(string $lote): array
    {
        $tables = $this->archiveTableNames($lote);
        $alreadyExists = Schema::hasTable($tables['master']) || Schema::hasTable($tables['rel']);

        return [
            'mode' => 'dry-run',
            'lote' => $lote,
            'already_executed' => $alreadyExists,
            'archive_tables' => $tables,
            'counts_to_archive' => [
                'prospectos_master' => DB::table('prospectos_master')->count(),
                'prospecto_organizacion' => DB::table('prospecto_organizacion')->count(),
                'historial_extracciones' => DB::table('historial_extracciones')->count(),
                'no_contacto_descartados' => DB::table('prospecto_organizacion')->where('estado_contacto', 'descartado')->count(),
            ],
            'preserved_counts' => [
                'users' => DB::table('users')->count(),
                'organizaciones' => DB::table('organizaciones')->count(),
                'organizacion_user' => DB::table('organizacion_user')->count(),
                'plantillas_whatsapp' => DB::table('plantillas_whatsapp')->count(),
                'configuraciones_extraccion' => DB::table('configuraciones_extraccion')->count(),
            ],
        ];
    }

    private function verifyBackupFile(?string $backupPath): void
    {
        if (!$backupPath || !is_file($backupPath) || filesize($backupPath) <= 0) {
            throw new RuntimeException('Se requiere un archivo de respaldo físico válido (--backup-file) antes de ejecutar el reinicio.');
        }

        if (str_ends_with($backupPath, '.gz')) {
            $gz = @gzopen($backupPath, 'rb');
            if (!$gz) {
                throw new RuntimeException("No se pudo abrir el respaldo comprimido: {$backupPath}");
            }
            $sample = @gzread($gz, 512);
            @gzclose($gz);
            if ($sample === false || $sample === '') {
                throw new RuntimeException("El respaldo gzip parece vacío o corrupto: {$backupPath}");
            }
        }
    }

    private function cloneTable(string $source, string $target): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("CREATE TABLE `{$target}` LIKE `{$source}`");
            DB::statement("INSERT INTO `{$target}` SELECT * FROM `{$source}`");
        } else {
            DB::statement("CREATE TABLE \"{$target}\" AS SELECT * FROM \"{$source}\"");
        }
    }

    private function protectArchiveTableImmutable(string $table): void
    {
        $driver = DB::getDriverName();
        $trgUpd = "trg_{$table}_no_upd";
        $trgDel = "trg_{$table}_no_del";

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$trgUpd}`");
            DB::unprepared("DROP TRIGGER IF EXISTS `{$trgDel}`");
            DB::unprepared("
                CREATE TRIGGER `{$trgUpd}` BEFORE UPDATE ON `{$table}`
                FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tabla historica inmutable: modificacion prohibida'
            ");
            DB::unprepared("
                CREATE TRIGGER `{$trgDel}` BEFORE DELETE ON `{$table}`
                FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tabla historica inmutable: eliminacion prohibida'
            ");
        } elseif ($driver === 'sqlite') {
            DB::unprepared("DROP TRIGGER IF EXISTS \"{$trgUpd}\"");
            DB::unprepared("DROP TRIGGER IF EXISTS \"{$trgDel}\"");
            DB::unprepared("
                CREATE TRIGGER \"{$trgUpd}\" BEFORE UPDATE ON \"{$table}\"
                BEGIN
                    SELECT RAISE(ABORT, 'Tabla historica inmutable: modificacion prohibida');
                END
            ");
            DB::unprepared("
                CREATE TRIGGER \"{$trgDel}\" BEFORE DELETE ON \"{$table}\"
                BEGIN
                    SELECT RAISE(ABORT, 'Tabla historica inmutable: eliminacion prohibida');
                END
            ");
        }
    }

    public function execute(string $lote, ?string $backupPath, bool $skipBackupCheck = false): array
    {
        $tables = $this->archiveTableNames($lote);

        if (Schema::hasTable($tables['master']) || Schema::hasTable($tables['rel']) || Schema::hasTable($tables['hist'])) {
            throw new RuntimeException("El lote de archivado '{$lote}' ya fue ejecutado anteriormente. Operación bloqueada contra duplicación.");
        }

        if (!$skipBackupCheck) {
            $this->verifyBackupFile($backupPath);
        }

        $lockPath = storage_path('app/commercial_reset.lock');
        @mkdir(dirname($lockPath), 0775, true);
        if (file_exists($lockPath)) {
            throw new RuntimeException("Existe un proceso de reinicio comercial en curso ({$lockPath}).");
        }

        file_put_contents($lockPath, json_encode(['lote' => $lote, 'started_at' => now()->toIso8601String()]));
        $statusPath = storage_path('app/motor_status.txt');
        @file_put_contents($statusPath, 'en_mantenimiento|' . now()->toIso8601String());

        try {
            $origMaster = DB::table('prospectos_master')->count();
            $origRel = DB::table('prospecto_organizacion')->count();
            $origHist = DB::table('historial_extracciones')->count();

            // 1. Clonar tablas a archivo histórico
            $this->cloneTable('prospectos_master', $tables['master']);
            $this->cloneTable('prospecto_organizacion', $tables['rel']);
            $this->cloneTable('historial_extracciones', $tables['hist']);

            // 2. Preservar explícitamente solicitudes previas de no contacto (descartados)
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("
                    CREATE TABLE `{$tables['suppression']}` AS
                    SELECT po.id AS relation_id, po.organizacion_id, po.prospecto_id, pm.empresa, pm.telefono_whatsapp, pm.correo_corporativo, po.updated_at AS descartado_en
                    FROM prospecto_organizacion po
                    JOIN prospectos_master pm ON pm.id = po.prospecto_id
                    WHERE po.estado_contacto = 'descartado'
                ");
            } else {
                DB::statement("
                    CREATE TABLE \"{$tables['suppression']}\" AS
                    SELECT po.id AS relation_id, po.organizacion_id, po.prospecto_id, pm.empresa, pm.telefono_whatsapp, pm.correo_corporativo, po.updated_at AS descartado_en
                    FROM prospecto_organizacion po
                    JOIN prospectos_master pm ON pm.id = po.prospecto_id
                    WHERE po.estado_contacto = 'descartado'
                ");
            }

            // 3. Verificar integridad de conteos antes de retirar datos activos
            $archMaster = DB::table($tables['master'])->count();
            $archRel = DB::table($tables['rel'])->count();
            $archHist = DB::table($tables['hist'])->count();

            if ($archMaster !== $origMaster || $archRel !== $origRel || $archHist !== $origHist) {
                throw new RuntimeException('Discrepancia de conteos al archivar. Reinicio abortado sin retirar datos activos.');
            }

            // 4. Aplicar protección efectiva contra modificaciones (triggers de inmutabilidad)
            foreach ($tables as $t) {
                $this->protectArchiveTableImmutable($t);
            }

            // 5. Retirar registros activos respetando claves foráneas (sin reiniciar AUTO_INCREMENT)
            DB::transaction(function () {
                if (Schema::hasTable('oportunidad_senal')) {
                    DB::table('oportunidad_senal')->delete();
                }
                if (Schema::hasTable('oportunidades')) {
                    DB::table('oportunidades')->delete();
                }
                if (Schema::hasTable('contactos')) {
                    DB::table('contactos')->delete();
                }
                if (Schema::hasTable('evidencias_fuente')) {
                    DB::table('evidencias_fuente')->delete();
                }
                if (Schema::hasTable('vacantes')) {
                    DB::table('vacantes')->delete();
                }
                if (Schema::hasTable('senales_comerciales')) {
                    DB::table('senales_comerciales')->delete();
                }
                DB::table('prospecto_organizacion')->delete();
                DB::table('prospectos_master')->delete();
                DB::table('historial_extracciones')->delete();
            });

            Cache::flush();

            return [
                'mode' => 'executed',
                'lote' => $lote,
                'archived' => [
                    'prospectos_master' => $archMaster,
                    'prospecto_organizacion' => $archRel,
                    'historial_extracciones' => $archHist,
                    'supresion_no_contacto' => DB::table($tables['suppression'])->count(),
                ],
                'active_after_reset' => [
                    'prospectos_master' => DB::table('prospectos_master')->count(),
                    'prospecto_organizacion' => DB::table('prospecto_organizacion')->count(),
                    'historial_extracciones' => DB::table('historial_extracciones')->count(),
                ],
            ];
        } finally {
            @unlink($lockPath);
            @file_put_contents($statusPath, 'pausado_post_reinicio|' . now()->toIso8601String());
        }
    }

    public function rollback(string $lote): array
    {
        $tables = $this->archiveTableNames($lote);

        if (!Schema::hasTable($tables['master']) || !Schema::hasTable($tables['rel']) || !Schema::hasTable($tables['hist'])) {
            throw new RuntimeException("No existen las tablas de archivo para el lote '{$lote}'.");
        }

        if (DB::table('prospectos_master')->count() > 0 || DB::table('prospecto_organizacion')->count() > 0) {
            throw new RuntimeException('Las tablas activas ya contienen registros. Vacíalas o usa recuperación selectiva para evitar colisiones.');
        }

        $expectedMaster = DB::table($tables['master'])->count();
        $expectedRel = DB::table($tables['rel'])->count();
        $expectedHist = DB::table($tables['hist'])->count();

        DB::transaction(function () use ($tables) {
            DB::statement("INSERT INTO prospectos_master SELECT * FROM {$tables['master']}");
            DB::statement("INSERT INTO prospecto_organizacion SELECT * FROM {$tables['rel']}");
            DB::statement("INSERT INTO historial_extracciones SELECT * FROM {$tables['hist']}");
        });

        Cache::flush();

        $restoredMaster = DB::table('prospectos_master')->count();
        $restoredRel = DB::table('prospecto_organizacion')->count();
        $restoredHist = DB::table('historial_extracciones')->count();

        if ($restoredMaster !== $expectedMaster || $restoredRel !== $expectedRel || $restoredHist !== $expectedHist) {
            throw new RuntimeException('Error de paridad al revertir el reinicio comercial.');
        }

        return [
            'mode' => 'rolled_back',
            'lote' => $lote,
            'restored' => [
                'prospectos_master' => $restoredMaster,
                'prospecto_organizacion' => $restoredRel,
                'historial_extracciones' => $restoredHist,
            ],
        ];
    }

    public function recoverSelective(string $lote, int $organizacionId, array $relationIds, bool $dryRun = true): array
    {
        $tables = $this->archiveTableNames($lote);
        if (!Schema::hasTable($tables['master']) || !Schema::hasTable($tables['rel'])) {
            throw new RuntimeException("No existen tablas de archivo para el lote '{$lote}'.");
        }

        $cleanIds = array_values(array_unique(array_map('intval', $relationIds)));
        if (empty($cleanIds)) {
            throw new RuntimeException('Debes indicar al menos un ID de relación comercial para recuperación selectiva.');
        }

        // Acotado estrictamente a la organización solicitada (nunca cruza organizaciones)
        $relations = DB::table($tables['rel'])
            ->where('organizacion_id', $organizacionId)
            ->whereIn('id', $cleanIds)
            ->get();

        $suppressedPhones = [];
        if (Schema::hasTable($tables['suppression'])) {
            $suppressedPhones = DB::table($tables['suppression'])
                ->where('organizacion_id', $organizacionId)
                ->whereNotNull('telefono_whatsapp')
                ->pluck('telefono_whatsapp')
                ->all();
        }

        if ($dryRun) {
            return [
                'mode' => 'dry-run',
                'lote' => $lote,
                'organizacion_id' => $organizacionId,
                'requested_ids' => $cleanIds,
                'authorized_matches' => $relations->pluck('id')->all(),
                'ignored_unauthorized_ids' => array_values(array_diff($cleanIds, $relations->pluck('id')->all())),
            ];
        }

        $recovered = 0;
        $skippedSuppressed = 0;

        DB::transaction(function () use ($tables, $relations, $suppressedPhones, &$recovered, &$skippedSuppressed) {
            foreach ($relations as $rel) {
                $master = DB::table($tables['master'])->where('id', $rel->prospecto_id)->first();
                if (!$master) {
                    continue;
                }

                if ($master->telefono_whatsapp && in_array($master->telefono_whatsapp, $suppressedPhones, true)) {
                    $skippedSuppressed++;
                    continue;
                }

                $masterExists = DB::table('prospectos_master')->where('id', $master->id)->exists();
                if (!$masterExists) {
                    $masterArr = (array) $master;
                    if (Schema::hasColumn('prospectos_master', 'legacy_archive_id')) {
                        $masterArr['legacy_archive_id'] = $master->id;
                    }
                    DB::table('prospectos_master')->insert($masterArr);
                }

                $relExists = DB::table('prospecto_organizacion')
                    ->where('prospecto_id', $rel->prospecto_id)
                    ->where('organizacion_id', $rel->organizacion_id)
                    ->exists();

                if (!$relExists) {
                    DB::table('prospecto_organizacion')->insert((array) $rel);
                    $recovered++;
                }
            }
        });

        Cache::flush();

        return [
            'mode' => 'recovered',
            'lote' => $lote,
            'organizacion_id' => $organizacionId,
            'recovered_relations' => $recovered,
            'skipped_no_contact' => $skippedSuppressed,
        ];
    }
}
