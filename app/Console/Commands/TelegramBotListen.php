<?php

namespace App\Console\Commands;

use App\Services\LocalBackupService;
use App\Services\ServerHealthService;
use App\Services\TelegramBotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class TelegramBotListen extends Command
{
    protected $signature = 'telegram:bot
                            {--once : Procesar un solo ciclo de updates y salir (útil para pruebas)}
                            {--timeout= : Sobrescribir segundos de long polling}';

    protected $description = 'Inicia el bot de Telegram del servidor local vía Long Polling (sin abrir puertos)';

    protected string $offsetFile;
    protected string $lockFile;

    public function handle(
        TelegramBotService $telegram,
        ServerHealthService $health,
        LocalBackupService $backupService
    ): int {
        $this->offsetFile = storage_path('app/telegram_bot_offset.txt');
        $this->lockFile = storage_path('app/telegram_bot.lock');

        if (!$telegram->isEnabled()) {
            $this->warn('Bot de Telegram deshabilitado o sin TELEGRAM_BOT_TOKEN en .env.');
            return self::FAILURE;
        }

        // Evitar múltiples instancias simultáneas (evita error 409 Conflict en Telegram API)
        $lockHandle = $this->acquireInstanceLock();
        if (!$lockHandle) {
            $this->warn('Ya existe una instancia activa de telegram:bot en este servidor.');
            return self::SUCCESS;
        }

        $pollTimeout = $this->option('timeout') !== null
            ? max(1, min(50, (int) $this->option('timeout')))
            : (int) config('services.telegram.poll_timeout', 30);

        $runOnce = (bool) $this->option('once');
        $offset = $this->readOffset();
        $backoffSeconds = 5;

        $this->info('================================================================================');
        $this->info('BOT DE TELEGRAM SAAVEDRA INICIADO (LONG POLLING)');
        $this->info('   Host:           ' . gethostname());
        $this->info('   Timeout poll:   ' . $pollTimeout . 's');
        $this->info('   Chats permitidos: ' . ($telegram->isSetupMode()
            ? 'MODO SETUP (solo /whoami activo hasta configurar TELEGRAM_ALLOWED_CHAT_IDS)'
            : implode(', ', $telegram->getAllowedChatIds())));
        $this->info('================================================================================');
        $this->logInfo('Bot de Telegram iniciado (pid=' . (function_exists('getmypid') ? getmypid() : 0) . ')');

        try {
            while (true) {
                $poll = $telegram->getUpdates($offset, $runOnce ? min(3, $pollTimeout) : $pollTimeout);

                if (!$poll['ok']) {
                    $err = (string) ($poll['error'] ?? 'Error de red');
                    $this->warn('[' . now()->format('H:i:s') . "] Error polling: {$err} (reintento en {$backoffSeconds}s)");
                    $this->logWarning("Error getUpdates: {$err}");

                    if ($runOnce) {
                        return self::FAILURE;
                    }

                    sleep($backoffSeconds);
                    $backoffSeconds = min(30, $backoffSeconds * 2);
                    continue;
                }

                // Conexión sana: resetear backoff
                $backoffSeconds = 5;

                foreach ($poll['updates'] as $update) {
                    $updateId = (int) ($update['update_id'] ?? 0);
                    if ($updateId >= $offset) {
                        $offset = $updateId + 1;
                        $this->writeOffset($offset);
                    }

                    try {
                        $this->processUpdate($update, $telegram, $health, $backupService);
                    } catch (\Throwable $e) {
                        $this->logError("Excepción procesando update {$updateId}: {$e->getMessage()}");
                    }
                }

                if ($runOnce) {
                    break;
                }

                usleep(250000); // 250ms de pausa ligera entre ciclos
            }
        } finally {
            $this->releaseInstanceLock($lockHandle);
        }

        return self::SUCCESS;
    }

    protected function processUpdate(
        array $update,
        TelegramBotService $telegram,
        ServerHealthService $health,
        LocalBackupService $backupService
    ): void {
        $chatId = null;
        $rawCommand = '';
        $username = 'desconocido';
        $callbackId = null;

        if (isset($update['callback_query'])) {
            $cb = $update['callback_query'];
            $callbackId = (string) ($cb['id'] ?? '');
            $chatId = (string) ($cb['message']['chat']['id'] ?? '');
            $rawCommand = trim((string) ($cb['data'] ?? ''));
            $username = (string) ($cb['from']['username'] ?? $cb['from']['first_name'] ?? 'usuario');
        } elseif (isset($update['message'])) {
            $msg = $update['message'];
            $chatId = (string) ($msg['chat']['id'] ?? '');
            $rawCommand = trim((string) ($msg['text'] ?? ''));
            $username = (string) ($msg['from']['username'] ?? $msg['from']['first_name'] ?? 'usuario');
        } else {
            return;
        }

        if ($chatId === '' || $rawCommand === '') {
            return;
        }

        // Normalizar comando (ej. "/disco@MiBotSaavedra" -> "/disco")
        $parts = preg_split('/\s+/', $rawCommand) ?: [];
        $command = strtolower((string) ($parts[0] ?? ''));
        if (str_contains($command, '@')) {
            $command = explode('@', $command, 2)[0];
        }

        // Modo setup inicial (cuando TELEGRAM_ALLOWED_CHAT_IDS aún está vacío): solo responde a /whoami
        if ($telegram->isSetupMode()) {
            if ($callbackId) {
                $telegram->answerCallbackQuery($callbackId);
            }
            if (in_array($command, ['/whoami', '/start'], true)) {
                $telegram->sendMessage(
                    $chatId,
                    "🛠️ <b>MODO CONFIGURACIÓN INICIAL</b>\n\n"
                    . "Tu Chat ID es: <code>{$chatId}</code>\n\n"
                    . "Agrégalo en el archivo <code>.env</code> del servidor:\n"
                    . "<code>TELEGRAM_ALLOWED_CHAT_IDS={$chatId}</code>\n"
                    . "<code>TELEGRAM_NOTIFY_CHAT_ID={$chatId}</code>\n\n"
                    . 'Después reinicia el bot para habilitar todos los comandos.'
                );
            }
            return;
        }

        // Whitelist estricta
        if (!$telegram->isAuthorizedChat($chatId)) {
            if ($callbackId) {
                $telegram->answerCallbackQuery($callbackId, 'No autorizado');
            }
            $this->logWarning("Acceso denegado a chat_id={$chatId} (@{$username}) comando='{$command}'");
            return;
        }

        if ($callbackId) {
            $telegram->answerCallbackQuery($callbackId, 'Procesando...');
        }

        $this->logInfo("Comando '{$command}' ejecutado por chat_id={$chatId} (@{$username})");
        $this->line('[' . now()->format('H:i:s') . "] [{$chatId}] {$command}");

        switch ($command) {
            case '/start':
            case '/menu':
                $telegram->sendMessage(
                    $chatId,
                    "🤖 <b>Panel Operativo — Servidor Planta Saavedra</b>\n"
                    . 'Selecciona una acción o escribe un comando:',
                    $telegram->getMainMenuKeyboard()
                );
                break;

            case '/ayuda':
            case '/help':
                $telegram->sendMessage(
                    $chatId,
                    "📖 <b>COMANDOS DISPONIBLES</b>\n\n"
                    . "• /menu — Panel interactivo con botones\n"
                    . "• /status — Resumen rápido (Disco + MySQL + Sync + Backup)\n"
                    . "• /disco — Espacio en disco de todas las unidades y carpeta de respaldos\n"
                    . "• /bd — Estado de MySQL/XAMPP, latencia, conexiones y Top 5 tablas\n"
                    . "• /sync — Estado de sincronización Local ↔ cPanel\n"
                    . "• /backup — Generar respaldo inmediato (.sql.gz) de la base de datos\n"
                    . "• /backups — Ver los últimos 10 respaldos guardados\n"
                    . "• /whoami — Mostrar tu Chat ID\n",
                    $telegram->getMainMenuKeyboard()
                );
                break;

            case '/whoami':
                $telegram->sendMessage($chatId, "🆔 Tu Chat ID autorizado es: <code>{$chatId}</code>");
                break;

            case '/status':
                $telegram->sendChatAction($chatId, 'typing');
                $summary = $health->getQuickSummary();
                $telegram->sendMessage($chatId, $telegram->formatQuickSummaryMessage($summary), $telegram->getMainMenuKeyboard());
                break;

            case '/disco':
                $telegram->sendChatAction($chatId, 'typing');
                $disk = $health->getDiskReport();
                $telegram->sendMessage($chatId, $telegram->formatDiskReportMessage($disk));
                break;

            case '/bd':
                $telegram->sendChatAction($chatId, 'typing');
                $db = $health->getDatabaseStatus();
                $lastBackup = $backupService->getLastStatus();
                $telegram->sendMessage($chatId, $telegram->formatDatabaseStatusMessage($db, $lastBackup));
                break;

            case '/sync':
                $telegram->sendChatAction($chatId, 'typing');
                $sync = $health->getSyncStatus();
                $telegram->sendMessage($chatId, $telegram->formatSyncStatusMessage($sync));
                break;

            case '/backups':
                $telegram->sendChatAction($chatId, 'typing');
                $list = $backupService->listBackups(10);
                $telegram->sendMessage($chatId, $telegram->formatBackupsListMessage($list));
                break;

            case '/backup':
                $telegram->sendChatAction($chatId, 'typing');
                $telegram->sendMessage(
                    $chatId,
                    "⏳ <b>Iniciando respaldo de base de datos...</b>\n"
                    . 'Si la sincronización con cPanel está escribiendo en este instante, esperaré a que termine para tomar una copia 100% consistente.'
                );
                $result = $backupService->run([
                    'source' => 'telegram',
                ]);
                $telegram->sendMessage($chatId, $telegram->formatBackupResultMessage($result), $telegram->getMainMenuKeyboard());
                break;

            default:
                $telegram->sendMessage(
                    $chatId,
                    "❓ Comando no reconocido: <code>" . htmlspecialchars($command, ENT_QUOTES, 'UTF-8') . "</code>\n"
                    . 'Usa /menu o /ayuda para ver las opciones disponibles.'
                );
                break;
        }
    }

    protected function readOffset(): int
    {
        if (!is_file($this->offsetFile)) {
            return 0;
        }
        return max(0, (int) trim((string) @file_get_contents($this->offsetFile)));
    }

    protected function writeOffset(int $offset): void
    {
        $dir = dirname($this->offsetFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($this->offsetFile, (string) $offset, LOCK_EX);
    }

    /**
     * @return resource|null
     */
    protected function acquireInstanceLock()
    {
        $dir = dirname($this->lockFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $fh = @fopen($this->lockFile, 'c+');
        if (!$fh) {
            return null;
        }
        if (@flock($fh, LOCK_EX | LOCK_NB)) {
            @ftruncate($fh, 0);
            @fwrite($fh, (string) (function_exists('getmypid') ? getmypid() : 0));
            @fflush($fh);
            return $fh;
        }
        @fclose($fh);
        return null;
    }

    /**
     * @param  resource|null  $handle
     */
    protected function releaseInstanceLock($handle): void
    {
        if (!is_resource($handle)) {
            return;
        }
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }

    protected function logInfo(string $msg): void
    {
        try {
            Log::channel('telegram')->info($msg);
        } catch (\Throwable $e) {
            Log::info("[TELEGRAM] {$msg}");
        }
    }

    protected function logWarning(string $msg): void
    {
        try {
            Log::channel('telegram')->warning($msg);
        } catch (\Throwable $e) {
            Log::warning("[TELEGRAM] {$msg}");
        }
    }

    protected function logError(string $msg): void
    {
        try {
            Log::channel('telegram')->error($msg);
        } catch (\Throwable $e) {
            Log::error("[TELEGRAM] {$msg}");
        }
    }
}
