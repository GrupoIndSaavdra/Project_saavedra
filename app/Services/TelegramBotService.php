<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramBotService
{
    protected string $apiBase = 'https://api.telegram.org';

    public function isEnabled(): bool
    {
        return (bool) config('services.telegram.enabled', false)
            && trim((string) config('services.telegram.token', '')) !== '';
    }

    public function getToken(): string
    {
        return trim((string) config('services.telegram.token', ''));
    }

    /**
     * @return array<int, string>
     */
    public function getAllowedChatIds(): array
    {
        $ids = config('services.telegram.allowed_chat_ids', []);
        return is_array($ids) ? array_values(array_filter(array_map('strval', $ids))) : [];
    }

    /**
     * Verdadero si no se ha configurado aún TELEGRAM_ALLOWED_CHAT_IDS (modo configuración inicial).
     */
    public function isSetupMode(): bool
    {
        return count($this->getAllowedChatIds()) === 0;
    }

    public function isAuthorizedChat(string|int $chatId): bool
    {
        $allowed = $this->getAllowedChatIds();
        if (empty($allowed)) {
            return false;
        }
        return in_array((string) $chatId, $allowed, true);
    }

    /**
     * Obtiene actualizaciones vía Long Polling sin necesidad de abrir puertos públicos.
     *
     * @return array{ok: bool, updates: array<int, array<string, mixed>>, error: string|null}
     */
    public function getUpdates(int $offset = 0, ?int $timeout = null): array
    {
        if (!$this->isEnabled()) {
            return ['ok' => false, 'updates' => [], 'error' => 'Telegram bot deshabilitado o sin token'];
        }

        $pollTimeout = $timeout ?? (int) config('services.telegram.poll_timeout', 30);
        $httpTimeout = $pollTimeout + 15;

        try {
            $response = $this->client($httpTimeout)->get($this->endpoint('getUpdates'), [
                'offset' => $offset,
                'timeout' => $pollTimeout,
                'allowed_updates' => json_encode(['message', 'callback_query']),
            ]);

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'updates' => [],
                    'error' => "HTTP {$response->status()}: " . mb_substr($response->body(), 0, 200),
                ];
            }

            $json = $response->json();
            if (!is_array($json) || empty($json['ok'])) {
                return [
                    'ok' => false,
                    'updates' => [],
                    'error' => (string) ($json['description'] ?? 'Respuesta inválida de Telegram'),
                ];
            }

            return [
                'ok' => true,
                'updates' => is_array($json['result'] ?? null) ? $json['result'] : [],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'updates' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Envía un mensaje HTML a un chat específico (con fragmentación automática si supera 4000 chars).
     */
    public function sendMessage(string|int $chatId, string $htmlText, ?array $replyMarkup = null): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $chunks = $this->splitMessage($htmlText, 3900);
        $allOk = true;

        foreach ($chunks as $idx => $chunk) {
            $payload = [
                'chat_id' => (string) $chatId,
                'text' => $chunk,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ];

            if ($replyMarkup !== null && $idx === count($chunks) - 1) {
                $payload['reply_markup'] = $replyMarkup;
            }

            try {
                $resp = $this->client(15)->post($this->endpoint('sendMessage'), $payload);
                if (!$resp->successful() || empty($resp->json('ok'))) {
                    $allOk = false;
                    $this->log("Error sendMessage a {$chatId}: HTTP {$resp->status()} " . mb_substr($resp->body(), 0, 200), 'warning');
                }
            } catch (\Throwable $e) {
                $allOk = false;
                $this->log("Excepción sendMessage a {$chatId}: {$e->getMessage()}", 'error');
            }
        }

        return $allOk;
    }

    /**
     * Responde un callback_query (quita el relojito del botón inline).
     */
    public function answerCallbackQuery(string $callbackQueryId, string $text = ''): void
    {
        if (!$this->isEnabled() || $callbackQueryId === '') {
            return;
        }

        try {
            $this->client(8)->post($this->endpoint('answerCallbackQuery'), [
                'callback_query_id' => $callbackQueryId,
                'text' => mb_substr($text, 0, 180),
            ]);
        } catch (\Throwable $e) {
            // Silencioso
        }
    }

    /**
     * Muestra indicador "escribiendo..." en Telegram mientras corre un comando pesado.
     */
    public function sendChatAction(string|int $chatId, string $action = 'typing'): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        try {
            $this->client(5)->post($this->endpoint('sendChatAction'), [
                'chat_id' => (string) $chatId,
                'action' => $action,
            ]);
        } catch (\Throwable $e) {
            // Silencioso
        }
    }

    /**
     * Envía una notificación automática al chat configurado (o a todos los chats autorizados).
     */
    public function notifyAdmins(string $htmlText): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $notifyId = trim((string) config('services.telegram.notify_chat_id', ''));
        $targets = $notifyId !== '' ? [$notifyId] : $this->getAllowedChatIds();

        if (empty($targets)) {
            return false;
        }

        $sentAny = false;
        foreach ($targets as $chatId) {
            if ($this->sendMessage($chatId, $htmlText)) {
                $sentAny = true;
            }
        }

        return $sentAny;
    }

    /**
     * Teclado principal interactivo (botones táctiles inline).
     */
    public function getMainMenuKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '📊 Estado General', 'callback_data' => '/status'],
                    ['text' => '💾 Espacio Disco', 'callback_data' => '/disco'],
                ],
                [
                    ['text' => '🗄️ Estado MySQL', 'callback_data' => '/bd'],
                    ['text' => '🔄 Sync cPanel', 'callback_data' => '/sync'],
                ],
                [
                    ['text' => '🚀 Hacer Backup Ahora', 'callback_data' => '/backup'],
                    ['text' => '📦 Últimos Backups', 'callback_data' => '/backups'],
                ],
            ],
        ];
    }

    public function formatBackupResultMessage(array $r): string
    {
        $sourceMap = [
            'cron' => 'Automático (Programado)',
            'telegram' => 'Bajo demanda (Telegram)',
            'manual' => 'Manual (Consola)',
        ];
        $sourceLabel = $sourceMap[$r['source'] ?? 'manual'] ?? (string) ($r['source'] ?? 'manual');
        $host = $this->esc((string) gethostname());

        if (empty($r['success'])) {
            $icon = !empty($r['busy']) ? '⏳' : '🔴';
            $title = !empty($r['busy']) ? 'RESPALDO EN CURSO' : 'ERROR EN RESPALDO DE BD';
            $err = $this->esc((string) ($r['error'] ?? 'Error desconocido'));

            return "{$icon} <b>{$title}</b>\n"
                . "🖥️ Servidor: <code>{$host}</code>\n"
                . "📌 Origen: {$this->esc($sourceLabel)}\n"
                . "🕒 Fecha: {$this->esc((string) ($r['finished_at_human'] ?? now()->format('d/m/Y H:i:s')))}\n"
                . "❌ Detalle: <code>{$err}</code>";
        }

        $deltaText = '';
        if (isset($r['tables_delta']) && $r['tables_delta'] !== null && (int) $r['tables_delta'] !== 0) {
            $sign = (int) $r['tables_delta'] > 0 ? '+' : '';
            $deltaText = " (<b>{$sign}{$r['tables_delta']}</b> vs anterior)";
        }

        $lines = [
            '✅ <b>RESPALDO COMPLETADO Y VERIFICADO</b>',
            "🖥️ Servidor: <code>{$host}</code>",
            "📌 Origen: {$this->esc($sourceLabel)}",
            "🗄️ Base de datos: <code>{$this->esc((string) $r['database'])}</code>",
            "📦 Archivo: <code>{$this->esc((string) $r['filename'])}</code>",
            "📊 Tamaño: <b>{$r['gz_size_mb']} MB</b> (SQL crudo {$r['raw_size_mb']} MB · -{$r['compression_ratio']}%)",
            "📋 Tablas respaldadas: <b>{$r['tables_count']}</b>{$deltaText}" . ((int) ($r['views_count'] ?? 0) > 0 ? " + {$r['views_count']} vistas" : ''),
            "⚙️ Motor: <code>{$this->esc((string) $r['engine'])}</code> · Integridad GZIP: <b>OK</b>",
            "⏱️ Duración: <b>{$r['duration_sec']}s</b>" . ((int) ($r['waited_sync_sec'] ?? 0) > 0 ? " (esperó sync {$r['waited_sync_sec']}s)" : ''),
        ];

        if ($r['disk_free_gb'] !== null) {
            $lines[] = "💿 Espacio libre en disco: <b>{$r['disk_free_gb']} GB</b>";
        }

        if ((int) ($r['purged_count'] ?? 0) > 0) {
            $lines[] = "🗑️ Purgados antiguos: {$r['purged_count']} (retención {$r['retention_days']}d / mín. {$r['min_keep']})";
        }

        if (!empty($r['secondary_configured'])) {
            $secLine = !empty($r['secondary_copied'])
                ? '🟢 Copia secundaria: <b>OK</b>'
                : '🟡 Copia secundaria falló: ' . $this->esc((string) ($r['secondary_error'] ?? ''));
            $lines[] = $secLine;
        }

        $lines[] = "🕒 {$this->esc((string) $r['finished_at_human'])}";

        return implode("\n", $lines);
    }

    public function formatBackupsListMessage(array $list): string
    {
        $lines = [
            '📦 <b>ÚLTIMOS RESPALDOS LOCALES</b>',
            "📁 Carpeta: <code>{$this->esc((string) $list['dir'])}</code>",
            "📊 Total guardados: <b>{$list['total_count']}</b> archivos ({$list['total_size_mb']} MB)",
        ];

        if (!empty($list['secondary_dir'])) {
            $lines[] = "🪞 Espejo: <code>{$this->esc((string) $list['secondary_dir'])}</code>";
        }

        $lines[] = '';

        if (empty($list['items'])) {
            $lines[] = '⚠️ No se encontraron respaldos <code>.sql.gz</code> todavía.';
            return implode("\n", $lines);
        }

        foreach ($list['items'] as $idx => $item) {
            $num = $idx + 1;
            $secBadge = !empty($item['has_secondary']) ? ' 🪞' : '';
            $lines[] = "{$num}. <code>{$this->esc((string) $item['filename'])}</code>\n   🕒 {$item['modified_at']} · <b>{$item['size_mb']} MB</b>{$secBadge}";
        }

        return implode("\n", $lines);
    }

    public function formatDiskReportMessage(array $disk): string
    {
        $lines = [
            '💾 <b>ESPACIO EN DISCO DEL SERVIDOR</b>',
            "🖥️ Host: <code>{$this->esc((string) $disk['hostname'])}</code>",
            '',
        ];

        if (!empty($disk['drives'])) {
            foreach ($disk['drives'] as $d) {
                $emoji = $this->statusEmoji((string) ($d['status'] ?? 'ok'));
                $bar = $this->progressBar((float) ($d['used_percent'] ?? 0));
                $lines[] = "{$emoji} <b>Unidad {$this->esc((string) $d['drive'])}</b> — <b>{$d['used_percent']}%</b> usado\n"
                    . "   {$bar}\n"
                    . "   Libre: <b>{$this->esc((string) $d['free_human'])}</b> / Total: {$this->esc((string) $d['total_human'])}";
            }
        } elseif (!empty($disk['primary']['available'])) {
            $p = $disk['primary'];
            $emoji = $this->statusEmoji((string) ($p['status'] ?? 'ok'));
            $lines[] = "{$emoji} <b>Unidad {$this->esc((string) $p['drive'])}</b>: {$p['used_percent']}% usado (Libre: <b>{$this->esc((string) $p['free_human'])}</b> / {$this->esc((string) $p['total_human'])})";
        }

        $bk = $disk['backups'] ?? [];
        $lines[] = '';
        $lines[] = '📂 <b>Desglose relevante:</b>';
        $lines[] = "• Respaldos BD: <b>" . ($bk['total_size_mb'] ?? 0) . " MB</b> (" . ($bk['count'] ?? 0) . " archivos)";

        $breakdown = $disk['primary']['breakdown'] ?? [];
        if (is_array($breakdown)) {
            foreach ($breakdown as $item) {
                if (!empty($item['label']) && !empty($item['human'])) {
                    $lines[] = "• {$this->esc((string) $item['label'])}: <b>{$this->esc((string) $item['human'])}</b>";
                }
            }
        }

        $lines[] = "\n🕒 {$this->esc((string) $disk['checked_at'])}";

        return implode("\n", $lines);
    }

    public function formatDatabaseStatusMessage(array $db, ?array $lastBackup = null): string
    {
        $proc = $db['processes'] ?? [];
        $mysqlProc = $proc['mysql_running'] === true ? '🟢 Activo' : ($proc['mysql_running'] === false ? '🔴 Detenido' : '⚪ N/D');
        $apacheProc = $proc['apache_running'] === true ? '🟢 Activo' : ($proc['apache_running'] === false ? '🔴 Detenido' : '⚪ N/D');

        if (empty($db['online'])) {
            $lines = [
                '🔴 <b>BASE DE DATOS INACCESIBLE / CAÍDA</b>',
                "🗄️ BD: <code>{$this->esc((string) $db['database'])}</code> ({$this->esc((string) $db['host'])})",
                "⚙️ Proceso <code>mysqld.exe</code>: {$mysqlProc}",
                "🌐 Proceso <code>httpd.exe</code> (Apache): {$apacheProc}",
                "❌ Error: <code>{$this->esc((string) ($db['error'] ?? 'Sin detalle'))}</code>",
                "🕒 {$this->esc((string) $db['checked_at'])}",
            ];
            return implode("\n", $lines);
        }

        $engineParts = [];
        foreach (($db['engines'] ?? []) as $eng => $cnt) {
            $engineParts[] = "{$eng}: {$cnt}";
        }

        $lines = [
            '🟢 <b>BASE DE DATOS EN LÍNEA (XAMPP / MySQL)</b>',
            "🗄️ BD: <code>{$this->esc((string) $db['database'])}</code> ({$this->esc((string) $db['host'])})",
            "⚙️ <code>mysqld.exe</code>: {$mysqlProc} · <code>httpd.exe</code>: {$apacheProc}",
            "⚡ Latencia: <b>{$db['latency_ms']} ms</b> · Versión: <code>{$this->esc((string) $db['version'])}</code>",
            "⏱️ Uptime MySQL: <b>{$this->esc((string) $db['uptime_human'])}</b>",
            "🔌 Conexiones: <b>{$db['threads_connected']}</b> / {$db['max_connections']}",
            "📊 Tamaño BD: <b>{$this->esc((string) $db['size_human'])}</b> ({$db['tables_count']} tablas"
                . ((int) $db['views_count'] > 0 ? ", {$db['views_count']} vistas" : '') . ')',
        ];

        if (!empty($engineParts)) {
            $lines[] = '🔧 Motores: ' . $this->esc(implode(' · ', $engineParts));
        }

        if (!empty($db['top_tables'])) {
            $lines[] = '';
            $lines[] = '🏆 <b>Top 5 tablas más pesadas:</b>';
            foreach ($db['top_tables'] as $t) {
                $rowsFmt = number_format((int) ($t['approx_rows'] ?? 0));
                $lines[] = "• <code>{$this->esc((string) $t['name'])}</code>: <b>{$t['size_mb']} MB</b> (~{$rowsFmt} filas)";
            }
        }

        if (is_array($lastBackup)) {
            $bkIcon = !empty($lastBackup['success']) ? '✅' : '❌';
            $lines[] = '';
            $lines[] = "{$bkIcon} <b>Último respaldo:</b> {$this->esc((string) ($lastBackup['finished_at_human'] ?? '—'))}"
                . (!empty($lastBackup['gz_size_mb']) ? " ({$lastBackup['gz_size_mb']} MB)" : '');
        }

        $lines[] = "\n🕒 {$this->esc((string) $db['checked_at'])}";

        return implode("\n", $lines);
    }

    public function formatSyncStatusMessage(array $sync): string
    {
        $cloudIcon = !empty($sync['cloud_reachable']) ? '🟢 Conectado' : '🔴 Sin conexión';
        $pingStr = $sync['cloud_ping_ms'] !== null ? " ({$sync['cloud_ping_ms']} ms)" : '';
        $offlineBadge = !empty($sync['offline_window']) ? '🟡 ACTIVA (acumulando cambios locales)' : '🟢 Normal (en línea)';
        $runningBadge = !empty($sync['running_now']) ? '🔄 Ejecutándose ahora mismo' : '⏸️ En espera (corre cada 5 min)';

        $lines = [
            '🔄 <b>SINCRONIZACIÓN LOCAL ↔ cPANEL</b>',
            "☁️ Enlace cPanel: {$cloudIcon}{$pingStr}",
            "🌐 Destino: <code>{$this->esc((string) $sync['cloud_url'])}</code>",
            "📡 Modo offline: {$offlineBadge}",
            "⚙️ Estado actual: {$runningBadge}",
        ];

        if (!empty($sync['cloud_error'])) {
            $lines[] = "⚠️ Error ping: <code>{$this->esc((string) $sync['cloud_error'])}</code>";
        }

        if ($sync['recent_conflicts_24h'] !== null) {
            $cIcon = (int) $sync['recent_conflicts_24h'] > 0 ? '🟡' : '🟢';
            $lines[] = "{$cIcon} Conflictos (24h): <b>{$sync['recent_conflicts_24h']}</b>";
        }

        $last = $sync['last_status'] ?? null;
        if (is_array($last)) {
            $st = (string) ($last['status'] ?? 'N/D');
            $stIcon = $st === 'OK' ? '✅' : ($st === 'OFFLINE' ? '🟡' : '🔴');
            $lines[] = '';
            $lines[] = '📋 <b>Último ciclo registrado:</b>';
            $lines[] = "• Resultado: {$stIcon} <b>{$this->esc($st)}</b> ({$this->esc((string) ($last['finished_at_human'] ?? '—'))})";
            if ($st === 'OK') {
                $lines[] = "• ⬇️ Bajados de cPanel (PULL): <b>" . number_format((int) ($last['pull_rows'] ?? 0)) . '</b> filas';
                $lines[] = "• ⬆️ Subidos de operadores (PUSH): <b>" . number_format((int) ($last['push_rows'] ?? 0)) . '</b> filas';
                $lines[] = "• 📁 Archivos GIS: ⬇️ " . (int) ($last['fs_pull'] ?? 0) . ' · ⬆️ ' . (int) ($last['fs_push'] ?? 0);
                $lines[] = "• ⏱️ Duración: <b>{$this->esc((string) ($last['elapsed_human'] ?? '—'))}</b>";
            } elseif (!empty($last['error'])) {
                $lines[] = "• Detalle: <code>{$this->esc((string) $last['error'])}</code>";
            }
        } elseif (!empty($sync['last_log_line'])) {
            $lines[] = '';
            $lines[] = '📝 <b>Última entrada en sync.log:</b>';
            $lines[] = '<code>' . $this->esc((string) $sync['last_log_line']) . '</code>';
        } else {
            $lines[] = "\nℹ️ Aún no hay registro estructurado de ciclos previos.";
        }

        $lines[] = "\n🕒 {$this->esc((string) $sync['checked_at'])}";

        return implode("\n", $lines);
    }

    public function formatQuickSummaryMessage(array $summary): string
    {
        $db = $summary['db'] ?? [];
        $disk = $summary['disk'] ?? [];
        $sync = $summary['sync'] ?? [];
        $bk = $summary['last_backup'] ?? null;

        $primary = $disk['primary'] ?? ($disk['drives'][0] ?? null);
        $diskLine = is_array($primary) && !empty($primary['free_human'])
            ? $this->statusEmoji((string) ($primary['status'] ?? 'ok'))
                . " {$primary['drive']} <b>{$primary['used_percent']}%</b> usado (Libre: <b>{$this->esc((string) $primary['free_human'])}</b>)"
            : '⚪ No disponible';

        $dbLine = !empty($db['online'])
            ? "🟢 En línea ({$db['latency_ms']} ms · {$this->esc((string) $db['size_human'])} · {$db['tables_count']} tablas)"
            : '🔴 CAÍDA / INACCESIBLE';

        $syncLine = !empty($sync['cloud_reachable'])
            ? '🟢 Conectado' . ($sync['cloud_ping_ms'] !== null ? " ({$sync['cloud_ping_ms']} ms)" : '')
            : '🔴 Sin enlace a cPanel';
        if (is_array($sync['last_status'] ?? null) && !empty($sync['last_status']['finished_at_human'])) {
            $syncLine .= " · Último: {$this->esc((string) $sync['last_status']['finished_at_human'])}";
        }

        if (is_array($bk)) {
            $bkLine = !empty($bk['success'])
                ? "✅ {$this->esc((string) $bk['finished_at_human'])} ({$bk['gz_size_mb']} MB)"
                : "❌ Falló el {$this->esc((string) ($bk['finished_at_human'] ?? '—'))}";
        } else {
            $bkLine = '⚠️ Sin respaldos registrados aún';
        }

        return "🖥️ <b>ESTADO GENERAL — SERVIDOR PLANTA</b>\n"
            . "🏷️ Host: <code>{$this->esc((string) $summary['hostname'])}</code> ({$this->esc((string) $summary['local_ip'])})\n\n"
            . "💾 <b>Disco:</b> {$diskLine}\n"
            . "🗄️ <b>MySQL:</b> {$dbLine}\n"
            . "🔄 <b>Sync cPanel:</b> {$syncLine}\n"
            . "📦 <b>Último Backup:</b> {$bkLine}\n"
            . "🗓️ <b>Programado:</b> {$this->esc((string) $summary['backup_schedule'])}\n\n"
            . "🕒 {$this->esc((string) $summary['checked_at'])}";
    }

    protected function client(int $timeout)
    {
        $http = Http::connectTimeout(10)->timeout($timeout);
        if (!config('services.telegram.ssl_verify', false)) {
            $http = $http->withoutVerifying();
        }
        return $http;
    }

    protected function endpoint(string $method): string
    {
        return "{$this->apiBase}/bot{$this->getToken()}/{$method}";
    }

    /**
     * Divide mensajes largos respetando saltos de línea.
     *
     * @return array<int, string>
     */
    protected function splitMessage(string $text, int $maxLength = 3900): array
    {
        if (mb_strlen($text) <= $maxLength) {
            return [$text];
        }

        $chunks = [];
        $current = '';
        foreach (explode("\n", $text) as $line) {
            $candidate = $current === '' ? $line : "{$current}\n{$line}";
            if (mb_strlen($candidate) > $maxLength) {
                if ($current !== '') {
                    $chunks[] = $current;
                }
                $current = mb_substr($line, 0, $maxLength);
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $chunks[] = $current;
        }
        return $chunks;
    }

    protected function statusEmoji(string $status): string
    {
        return match ($status) {
            'critical' => '🔴',
            'warning' => '🟡',
            default => '🟢',
        };
    }

    protected function progressBar(float $percent): string
    {
        $clamped = max(0.0, min(100.0, $percent));
        $filled = (int) round($clamped / 10);
        return str_repeat('█', $filled) . str_repeat('░', 10 - $filled);
    }

    protected function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function log(string $message, string $level = 'info'): void
    {
        try {
            Log::channel('telegram')->{$level}($message);
        } catch (\Throwable $e) {
            Log::{$level}("[TELEGRAM] {$message}");
        }
    }
}
