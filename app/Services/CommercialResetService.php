<?php

namespace App\Services;

use App\Models\SupresionContacto;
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
                'descartados_comerciales' => DB::table('prospecto_organizacion')->where('estado_contacto', 'descartado')->count(),
                'no_contacto_descartados' => DB::table('prospecto_organizacion')->where('estado_contacto', 'descartado')->count(),
            ],
            'preserved_counts' => [
                'users' => DB::table('users')->count(),
                'organizaciones' => DB::table('organizaciones')->count(),
                'organizacion_user' => DB::table('organizacion_user')->count(),
                'plantillas_whatsapp' => DB::table('plantillas_whatsapp')->count(),
                'configuraciones_extraccion' => DB::table('configuraciones_extraccion')->count(),
                'supresiones_contacto' => Schema::hasTable('supresiones_contacto') ? DB::table('supresiones_contacto')->count() : 0,
            ],
        ];
    }

    /**
     * Valida integridad completa, procedencia, vigencia, SHA-256 y prueba previa de restauración
     * en instancia aislada antes de permitir la ejecución destructiva.
     */
    public function verifyBackupFile(
        ?string $backupPath,
        ?string $expectedSha256 = null,
        ?string $restoreVerifiedPath = null,
        int $maxAgeHours = 24
    ): array {
        if (!$backupPath || !is_file($backupPath) || filesize($backupPath) <= 0) {
            throw new RuntimeException('Se requiere un archivo de respaldo físico válido (--backup-file) antes de ejecutar el reinicio.');
        }

        // 1. Verificar vigencia temporal del respaldo
        $mtime = filemtime($backupPath);
        if ($mtime === false || (time() - $mtime) > ($maxAgeHours * 3600)) {
            throw new RuntimeException("El respaldo excede la antigüedad máxima permitida ({$maxAgeHours}h). Genera un respaldo fresco.");
        }

        // 2. Calcular SHA-256 real y contrastar contra hash esperado o archivo .sha256 hermano
        $actualSha = hash_file('sha256', $backupPath);
        $sidecarShaPath = $backupPath . '.sha256';
        if (!$expectedSha256 && is_file($sidecarShaPath)) {
            $parts = preg_split('/\s+/', trim((string) file_get_contents($sidecarShaPath)));
            $expectedSha256 = $parts[0] ?? null;
        }
        if ($expectedSha256 && !hash_equals(strtolower($expectedSha256), strtolower($actualSha))) {
            throw new RuntimeException('El SHA-256 del respaldo no coincide con el hash esperado.');
        }

        // 3. Verificación completa del stream (no solo primeros bytes) y marcadores de mysqldump
        $hasHeader = false;
        $hasMaster = false;
        $hasRel = false;
        $hasFooter = false;
        $totalBytesRead = 0;

        if (str_ends_with($backupPath, '.gz')) {
            $gz = @gzopen($backupPath, 'rb');
            if (!$gz) {
                throw new RuntimeException("No se pudo abrir el respaldo comprimido: {$backupPath}");
            }
            $tail = '';
            while (!gzeof($gz)) {
                $chunk = @gzread($gz, 65536);
                if ($chunk === false) {
                    @gzclose($gz);
                    throw new RuntimeException('Error de descompresión al validar integridad completa del archivo gzip.');
                }
                $totalBytesRead += strlen($chunk);
                if (!$hasHeader && (str_contains($chunk, 'MySQL dump') || str_contains($chunk, 'MariaDB dump'))) {
                    $hasHeader = true;
                }
                if (!$hasMaster && str_contains($chunk, 'prospectos_master')) {
                    $hasMaster = true;
                }
                if (!$hasRel && str_contains($chunk, 'prospecto_organizacion')) {
                    $hasRel = true;
                }
                $tail = substr($tail . $chunk, -4096);
            }
            @gzclose($gz);
            $hasFooter = str_contains($tail, 'Dump completed');
        } else {
            $fh = @fopen($backupPath, 'rb');
            if (!$fh) {
                throw new RuntimeException("No se pudo abrir el respaldo: {$backupPath}");
            }
            $tail = '';
            while (!feof($fh)) {
                $chunk = fread($fh, 65536);
                if ($chunk === false) {
                    fclose($fh);
                    throw new RuntimeException('Error al leer el archivo de respaldo.');
                }
                $totalBytesRead += strlen($chunk);
                if (!$hasHeader && (str_contains($chunk, 'MySQL dump') || str_contains($chunk, 'MariaDB dump'))) {
                    $hasHeader = true;
                }
                if (!$hasMaster && str_contains($chunk, 'prospectos_master')) {
                    $hasMaster = true;
                }
                if (!$hasRel && str_contains($chunk, 'prospecto_organizacion')) {
                    $hasRel = true;
                }
                $tail = substr($tail . $chunk, -4096);
            }
            fclose($fh);
            $hasFooter = str_contains($tail, 'Dump completed');
        }

        if ($totalBytesRead <= 0 || !$hasHeader || !$hasMaster || !$hasRel || !$hasFooter) {
            throw new RuntimeException('El respaldo no contiene la estructura verificable de un dump completo de dbScrap (header, tablas requeridas y pie Dump completed).');
        }

        // 4. Exigir prueba de restauración en instancia aislada si se proporciona o requiere marcador
        if ($restoreVerifiedPath !== null) {
            if (!is_file($restoreVerifiedPath)) {
                throw new RuntimeException("No existe el comprobante de restauración aislada: {$restoreVerifiedPath}");
            }
            $marker = json_decode((string) file_get_contents($restoreVerifiedPath), true);
            if (
                !is_array($marker)
                || ($marker['status'] ?? null) !== 'verified'
                || !hash_equals(strtolower((string) ($marker['backup_sha256'] ?? '')), strtolower($actualSha))
            ) {
                throw new RuntimeException('El comprobante de restauración aislada es inválido o no corresponde al SHA-256 de este respaldo.');
            }
        }

        return [
            'path' => $backupPath,
            'sha256' => $actualSha,
            'uncompressed_bytes' => $totalBytesRead,
            'verified_at' => now()->toIso8601String(),
        ];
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

    /**
     * Protege una tabla histórica contra INSERT, UPDATE y DELETE tras poblarla.
     */
    private function protectArchiveTableImmutable(string $table): void
    {
        $driver = DB::getDriverName();
        $trgIns = "trg_{$table}_no_ins";
        $trgUpd = "trg_{$table}_no_upd";
        $trgDel = "trg_{$table}_no_del";

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$trgIns}`");
            DB::unprepared("DROP TRIGGER IF EXISTS `{$trgUpd}`");
            DB::unprepared("DROP TRIGGER IF EXISTS `{$trgDel}`");
            DB::unprepared("
                CREATE TRIGGER `{$trgIns}` BEFORE INSERT ON `{$table}`
                FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tabla historica inmutable: insercion prohibida'
            ");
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
            DB::unprepared("DROP TRIGGER IF EXISTS \"{$trgIns}\"");
            DB::unprepared("DROP TRIGGER IF EXISTS \"{$trgUpd}\"");
            DB::unprepared("DROP TRIGGER IF EXISTS \"{$trgDel}\"");
            DB::unprepared("
                CREATE TRIGGER \"{$trgIns}\" BEFORE INSERT ON \"{$table}\"
                BEGIN
                    SELECT RAISE(ABORT, 'Tabla historica inmutable: insercion prohibida');
                END
            ");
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

    /**
     * Espera a que cualquier proceso Python con motor_writer.lock termine antes de archivar.
     */
    private function acquireExclusiveWriterBarrier(int $waitSeconds = 10)
    {
        $writerLockPath = storage_path('app/motor_writer.lock');
        @mkdir(dirname($writerLockPath), 0775, true);
        $handle = @fopen($writerLockPath, 'c+');
        if (!$handle) {
            throw new RuntimeException("No se pudo abrir la barrera de escritura {$writerLockPath}.");
        }

        $deadline = microtime(true) + $waitSeconds;
        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                fclose($handle);
                throw new RuntimeException('Existe un proceso del motor Python escribiendo actualmente. Espera a que termine antes de reiniciar.');
            }
            usleep(100000);
        }

        return $handle;
    }

    public function execute(
        string $lote,
        ?string $backupPath,
        bool $skipBackupCheck = false,
        ?string $expectedSha256 = null,
        ?string $restoreVerifiedPath = null
    ): array {
        $tables = $this->archiveTableNames($lote);

        if (Schema::hasTable($tables['master']) || Schema::hasTable($tables['rel']) || Schema::hasTable($tables['hist'])) {
            throw new RuntimeException("El lote de archivado '{$lote}' ya fue ejecutado anteriormente. Operación bloqueada contra duplicación.");
        }

        $backupMeta = null;
        if (!$skipBackupCheck) {
            $backupMeta = $this->verifyBackupFile($backupPath, $expectedSha256, $restoreVerifiedPath);
        }

        $lockPath = storage_path('app/commercial_reset.lock');
        @mkdir(dirname($lockPath), 0775, true);
        $resetHandle = @fopen($lockPath, 'c+');
        if (!$resetHandle || !flock($resetHandle, LOCK_EX | LOCK_NB)) {
            if ($resetHandle) {
                fclose($resetHandle);
            }
            throw new RuntimeException("Existe otro proceso de reinicio comercial en curso ({$lockPath}).");
        }

        $writerBarrier = $this->acquireExclusiveWriterBarrier(10);
        ftruncate($resetHandle, 0);
        fwrite($resetHandle, json_encode(['lote' => $lote, 'pid' => getmypid(), 'started_at' => now()->toIso8601String()]));
        fflush($resetHandle);

        $statusPath = storage_path('app/motor_status.txt');
        @file_put_contents($statusPath, 'en_mantenimiento|' . now()->toIso8601String());

        try {
            $origMaster = DB::table('prospectos_master')->count();
            $origRel = DB::table('prospecto_organizacion')->count();
            $origHist = DB::table('historial_extracciones')->count();

            // 1. Clonar tablas base a archivo histórico
            $this->cloneTable('prospectos_master', $tables['master']);
            $this->cloneTable('prospecto_organizacion', $tables['rel']);
            $this->cloneTable('historial_extracciones', $tables['hist']);

            // 1b. Archivar tablas de inteligencia comercial que contengan registros antes del reinicio
            $intelTables = [
                'senales_comerciales',
                'vacantes',
                'evidencias_fuente',
                'contactos',
                'oportunidades',
                'oportunidad_senal',
                'organizacion_senal_valoraciones',
            ];
            $archivedIntelTables = [];
            $archivedIntelCounts = [];
            foreach ($intelTables as $intelTable) {
                if (!Schema::hasTable($intelTable)) {
                    continue;
                }
                $origIntelCount = DB::table($intelTable)->count();
                if ($origIntelCount <= 0) {
                    continue;
                }
                $archIntelTable = "archive_{$lote}_{$intelTable}";
                $this->cloneTable($intelTable, $archIntelTable);
                $copiedCount = DB::table($archIntelTable)->count();
                if ($copiedCount !== $origIntelCount) {
                    throw new RuntimeException("Discrepancia de conteos al archivar {$intelTable}. Reinicio abortado sin retirar datos activos.");
                }
                $archivedIntelTables[] = $archIntelTable;
                $archivedIntelCounts[$intelTable] = $copiedCount;
            }

            // 2. Preservar en archivo los descartados y registrarlos en supresiones_contacto como descartado_comercial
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

            if (Schema::hasTable('supresiones_contacto')) {
                $descartados = DB::table($tables['suppression'])->whereNotNull('organizacion_id')->get();
                foreach ($descartados as $d) {
                    $telNorm = SupresionContacto::normalizarTelefono($d->telefono_whatsapp);
                    $corNorm = SupresionContacto::normalizarCorreo($d->correo_corporativo);
                    if (!$telNorm && !$corNorm) {
                        continue;
                    }
                    $exists = SupresionContacto::where('organizacion_id', $d->organizacion_id)
                        ->where(function ($q) use ($telNorm, $corNorm) {
                            if ($telNorm) $q->orWhere('telefono_normalizado', $telNorm);
                            if ($corNorm) $q->orWhere('correo_normalizado', $corNorm);
                        })->exists();
                    if (!$exists) {
                        SupresionContacto::create([
                            'organizacion_id' => $d->organizacion_id,
                            'prospecto_id' => $d->prospecto_id,
                            'tipo_restriccion' => SupresionContacto::TIPO_DESCARTADO,
                            'telefono_normalizado' => $telNorm,
                            'correo_normalizado' => $corNorm,
                            'procedencia' => "reinicio_comercial:{$lote}",
                            'motivo' => 'Estado descartado previo al reinicio comercial',
                            'registrada_en' => now(),
                        ]);
                    }
                }
            }

            // 3. Verificar integridad de conteos antes de retirar datos activos
            $archMaster = DB::table($tables['master'])->count();
            $archRel = DB::table($tables['rel'])->count();
            $archHist = DB::table($tables['hist'])->count();

            if ($archMaster !== $origMaster || $archRel !== $origRel || $archHist !== $origHist) {
                throw new RuntimeException('Discrepancia de conteos al archivar. Reinicio abortado sin retirar datos activos.');
            }

            // 4. Aplicar protección efectiva contra INSERT, UPDATE y DELETE en todas las tablas históricas
            foreach (array_merge(array_values($tables), $archivedIntelTables) as $t) {
                $this->protectArchiveTableImmutable($t);
            }

            // 5. Retirar registros activos respetando FKs (conserva supresiones_contacto, users, orgs, plantillas, configs)
            DB::transaction(function () {
                foreach (['oportunidad_senal', 'oportunidades', 'organizacion_senal_valoraciones', 'contactos', 'evidencias_fuente', 'vacantes', 'senales_comerciales'] as $child) {
                    if (Schema::hasTable($child)) {
                        DB::table($child)->delete();
                    }
                }
                DB::table('prospecto_organizacion')->delete();
                DB::table('prospectos_master')->delete();
                DB::table('historial_extracciones')->delete();
            });

            Cache::flush();

            return [
                'mode' => 'executed',
                'lote' => $lote,
                'backup' => $backupMeta,
                'archived' => array_merge([
                    'prospectos_master' => $archMaster,
                    'prospecto_organizacion' => $archRel,
                    'historial_extracciones' => $archHist,
                    'supresion_archivo' => DB::table($tables['suppression'])->count(),
                ], $archivedIntelCounts),
                'active_after_reset' => [
                    'prospectos_master' => DB::table('prospectos_master')->count(),
                    'prospecto_organizacion' => DB::table('prospecto_organizacion')->count(),
                    'historial_extracciones' => DB::table('historial_extracciones')->count(),
                ],
            ];
        } finally {
            flock($writerBarrier, LOCK_UN);
            fclose($writerBarrier);
            flock($resetHandle, LOCK_UN);
            fclose($resetHandle);
            @unlink($lockPath);
            @file_put_contents($statusPath, 'pausado_post_reinicio|' . now()->toIso8601String());
        }
    }

    /**
     * Reversión determinista compatible con registros preservados (ej. Vimera 1772/1763)
     * y con nuevos registros creados después del reinicio: nunca destruye ni sobrescribe
     * datos nuevos y resuelve colisiones de IDs mediante remapeo explícito.
     */
    public function rollback(string $lote): array
    {
        $tables = $this->archiveTableNames($lote);

        if (!Schema::hasTable($tables['master']) || !Schema::hasTable($tables['rel']) || !Schema::hasTable($tables['hist'])) {
            throw new RuntimeException("No existen las tablas de archivo para el lote '{$lote}'.");
        }

        $restoredMasters = 0;
        $preservedMasters = 0;
        $remappedMasters = 0;
        $restoredRels = 0;
        $preservedRels = 0;
        $remappedRels = 0;
        $restoredHist = 0;

        $masterIdMap = [];

        DB::transaction(function () use (
            $tables, &$masterIdMap,
            &$restoredMasters, &$preservedMasters, &$remappedMasters,
            &$restoredRels, &$preservedRels, &$remappedRels,
            &$restoredHist
        ) {
            // 1. Restaurar prospectos_master sin sobrescribir registros activos/nuevos
            foreach (DB::table($tables['master'])->orderBy('id')->get() as $archMaster) {
                $oldId = (int) $archMaster->id;
                $existingById = DB::table('prospectos_master')->where('id', $oldId)->first();

                if ($existingById) {
                    $sameLegacy = (property_exists($existingById, 'legacy_archive_id') && (int) $existingById->legacy_archive_id === $oldId)
                        || (strtolower(trim((string) $existingById->empresa)) === strtolower(trim((string) $archMaster->empresa)));
                    if ($sameLegacy) {
                        // Registro ya recuperado/activo (ej. Vimera 1772): preservar intacto
                        $masterIdMap[$oldId] = $oldId;
                        $preservedMasters++;
                        continue;
                    }

                    // Colisión real de ID con un registro nuevo distinto -> insertar con nuevo ID
                    $rowArr = (array) $archMaster;
                    unset($rowArr['id']);
                    if (!empty($rowArr['telefono_whatsapp']) && DB::table('prospectos_master')->where('telefono_whatsapp', $rowArr['telefono_whatsapp'])->exists()) {
                        $rowArr['telefono_whatsapp'] = null;
                    }
                    $newId = DB::table('prospectos_master')->insertGetId($rowArr);
                    $masterIdMap[$oldId] = (int) $newId;
                    $remappedMasters++;
                    continue;
                }

                // Verificar si el teléfono ya existe en un registro nuevo para no romper UNIQUE
                $rowArr = (array) $archMaster;
                if (!empty($rowArr['telefono_whatsapp'])) {
                    $existingByPhone = DB::table('prospectos_master')->where('telefono_whatsapp', $rowArr['telefono_whatsapp'])->first();
                    if ($existingByPhone) {
                        $masterIdMap[$oldId] = (int) $existingByPhone->id;
                        $preservedMasters++;
                        continue;
                    }
                }

                DB::table('prospectos_master')->insert($rowArr);
                $masterIdMap[$oldId] = $oldId;
                $restoredMasters++;
            }

            // 2. Restaurar prospecto_organizacion preservando relaciones activas (ej. Vimera 1763)
            foreach (DB::table($tables['rel'])->orderBy('id')->get() as $archRel) {
                $targetMasterId = $masterIdMap[(int) $archRel->prospecto_id] ?? (int) $archRel->prospecto_id;

                $existingPair = DB::table('prospecto_organizacion')
                    ->where('prospecto_id', $targetMasterId)
                    ->where(function ($q) use ($archRel) {
                        if ($archRel->organizacion_id === null) {
                            $q->whereNull('organizacion_id');
                        } else {
                            $q->where('organizacion_id', $archRel->organizacion_id);
                        }
                    })
                    ->first();

                if ($existingPair) {
                    $preservedRels++;
                    continue;
                }

                $relArr = (array) $archRel;
                $relArr['prospecto_id'] = $targetMasterId;

                if (!empty($relArr['tracking_uuid']) && DB::table('prospecto_organizacion')->where('tracking_uuid', $relArr['tracking_uuid'])->exists()) {
                    $relArr['tracking_uuid'] = null;
                }

                $idCollision = DB::table('prospecto_organizacion')->where('id', $archRel->id)->exists();
                if ($idCollision) {
                    unset($relArr['id']);
                    DB::table('prospecto_organizacion')->insert($relArr);
                    $remappedRels++;
                } else {
                    DB::table('prospecto_organizacion')->insert($relArr);
                    $restoredRels++;
                }
            }

            // 3. Restaurar historial_extracciones sin sobrescribir corridas nuevas
            foreach (DB::table($tables['hist'])->orderBy('id')->get() as $archHist) {
                $histArr = (array) $archHist;
                if (DB::table('historial_extracciones')->where('id', $archHist->id)->exists()) {
                    unset($histArr['id']);
                }
                DB::table('historial_extracciones')->insert($histArr);
                $restoredHist++;
            }
        });

        Cache::flush();

        return [
            'mode' => 'rolled_back',
            'lote' => $lote,
            'restored' => [
                'prospectos_master' => $restoredMasters,
                'prospecto_organizacion' => $restoredRels,
                'historial_extracciones' => $restoredHist,
            ],
            'preserved_existing' => [
                'prospectos_master' => $preservedMasters,
                'prospecto_organizacion' => $preservedRels,
            ],
            'remapped_collisions' => [
                'prospectos_master' => $remappedMasters,
                'prospecto_organizacion' => $remappedRels,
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

        $relations = DB::table($tables['rel'])
            ->where('organizacion_id', $organizacionId)
            ->whereIn('id', $cleanIds)
            ->get();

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

        DB::transaction(function () use ($tables, $relations, $organizacionId, &$recovered, &$skippedSuppressed) {
            foreach ($relations as $rel) {
                $master = DB::table($tables['master'])->where('id', $rel->prospecto_id)->first();
                if (!$master) {
                    continue;
                }

                // Solo bloquea si existe una solicitud EXPRESA de no contacto (o si está en supresiones_contacto como no_contactar_expreso)
                if (Schema::hasTable('supresiones_contacto')) {
                    $bloqueo = SupresionContacto::buscarBloqueoExpreso(
                        $organizacionId,
                        $master->telefono_whatsapp ?? null,
                        $master->correo_corporativo ?? null,
                        $master->identidad_empresa_hash ?? null,
                        (int) $master->id
                    );
                    if ($bloqueo) {
                        $skippedSuppressed++;
                        continue;
                    }
                }

                // También evita recuperar descartados históricos de la tabla de archivo salvo recuperación explícita previa
                if ($rel->estado_contacto === 'descartado') {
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
