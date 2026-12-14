<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class NodeHandoffService
{
    /**
     * URL principal en la nube (cPanel / API).
     */
    public function getCloudUrl(): string
    {
        return rtrim((string) config('sync.cloud_url', 'https://api.grupoindsaavedra.com'), '/');
    }

    /**
     * URL normal / local de Planta Tecámac.
     */
    public function getLocalUrl(): string
    {
        return rtrim((string) config('sync.local_url', 'http://192.168.1.81/Project_saavedra/public'), '/');
    }

    /**
     * Determina si el request actual está corriendo en el servidor principal (cPanel / API).
     */
    public function isCloudHost(?Request $request = null): bool
    {
        $cloudHost = strtolower((string) (parse_url($this->getCloudUrl(), PHP_URL_HOST) ?? ''));
        if ($cloudHost === '') {
            return false;
        }

        if ($request !== null) {
            return strtolower((string) $request->getHost()) === $cloudHost;
        }

        $appHost = strtolower((string) (parse_url((string) config('app.url', ''), PHP_URL_HOST) ?? ''));
        return $appHost === $cloudHost;
    }

    /**
     * Determina si el request actual está corriendo en el servidor local de planta.
     */
    public function isLocalHost(?Request $request = null): bool
    {
        if ($this->isCloudHost($request)) {
            return false;
        }

        $host = $request !== null
            ? strtolower((string) $request->getHost())
            : strtolower((string) (parse_url((string) config('app.url', ''), PHP_URL_HOST) ?? ''));

        $localHost = strtolower((string) (parse_url($this->getLocalUrl(), PHP_URL_HOST) ?? ''));

        if ($localHost !== '' && $host === $localHost) {
            return true;
        }

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || (bool) preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $host);
    }

    /**
     * Genera un token SSO efímero (60s) firmado con HMAC-SHA256 usando SYNC_API_TOKEN.
     */
    public function generateToken(User $user, string $targetNode, int $ttlSeconds = 60): string
    {
        $secret = (string) config('sync.token', '');
        $payload = [
            'uid' => $user->getKey(),
            'mat' => (string) $user->matricula,
            'target' => $targetNode,
            'exp' => time() + max(15, $ttlSeconds),
            'nonce' => Str::random(20),
        ];

        $payloadB64 = rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $payloadB64, $secret);

        return "{$payloadB64}.{$sig}";
    }

    /**
     * Valida y consume un token SSO (uso único anti-replay).
     *
     * @return array{uid: mixed, mat: string, target: string, exp: int, nonce: string}|null
     */
    public function consumeToken(string $token, string $expectedTargetNode): ?array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadB64, $providedSig] = $parts;
        $secret = (string) config('sync.token', '');
        if ($secret === '' || $payloadB64 === '' || $providedSig === '') {
            return null;
        }

        $expectedSig = hash_hmac('sha256', $payloadB64, $secret);
        if (!hash_equals($expectedSig, $providedSig)) {
            return null;
        }

        $padded = strtr($payloadB64, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder > 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = json_decode((string) base64_decode($padded, true), true);
        if (!is_array($decoded)) {
            return null;
        }

        $exp = (int) ($decoded['exp'] ?? 0);
        $target = (string) ($decoded['target'] ?? '');
        $nonce = (string) ($decoded['nonce'] ?? '');
        $mat = (string) ($decoded['mat'] ?? '');

        if ($exp < time() || $target !== $expectedTargetNode || $nonce === '' || $mat === '') {
            return null;
        }

        // Uso único: si el nonce ya se usó, rechazar
        $cacheKey = 'sync_handoff_nonce:' . $nonce;
        if (!Cache::add($cacheKey, 1, 180)) {
            return null;
        }

        return $decoded;
    }

    /**
     * Construye la URL completa de handoff SSO hacia el nodo destino.
     */
    public function buildHandoffUrl(User $user, string $targetNode): string
    {
        $baseUrl = $targetNode === 'cloud' ? $this->getCloudUrl() : $this->getLocalUrl();
        $token = $this->generateToken($user, $targetNode);

        return "{$baseUrl}/auth/handoff?token=" . urlencode($token);
    }

    /**
     * Sondea rápidamente si la URL principal (API/cPanel) está en línea.
     * Cachea el resultado brevemente (8s) para no frenar múltiples logins simultáneos.
     */
    public function isCloudReachable(bool $bypassCache = false): bool
    {
        $cacheKey = 'sync_cloud_health_reachable';
        if (!$bypassCache && Cache::has($cacheKey)) {
            return (bool) Cache::get($cacheKey);
        }

        $cloudUrl = $this->getCloudUrl();
        $timeoutSec = max(1.5, ((int) config('sync.failover_timeout_ms', 2500)) / 1000);

        $reachable = false;
        try {
            $client = Http::connectTimeout($timeoutSec)->timeout($timeoutSec);
            if (!config('sync.ssl_verify', false)) {
                $client = $client->withoutVerifying();
            }

            $res = $client->acceptJson()->get("{$cloudUrl}/api/health");
            $reachable = $res->successful() && ($res->json('ok') === true);
        } catch (\Throwable $e) {
            $reachable = false;
        }

        Cache::put($cacheKey, $reachable, 8);

        if (!$reachable && !$this->isCloudHost()) {
            SyncDeletionTracker::markOffline();
        }

        return $reachable;
    }

    /**
     * Decide si un operador (Perfil 9) autenticado en la nube debe ser redirigido automáticamente
     * a la URL local de planta (192.168.1.81).
     */
    public function shouldRedirectOperatorToLocal(User $user, Request $request): bool
    {
        if (!config('sync.failover_enabled', true) || !config('sync.operator_local_redirect', true)) {
            return false;
        }

        if ((string) $user->perfil !== '9') {
            return false;
        }

        if (!$this->isCloudHost($request)) {
            return false;
        }

        $allowedPlants = array_map(
            static fn ($p) => strtolower(trim((string) $p)),
            (array) config('sync.operator_redirect_plants', ['tecamac'])
        );

        if (empty($allowedPlants)) {
            return false;
        }

        // 1. Verificar por planta asignada al usuario (ej. "Tecámac", "Planta Tecamac", "La Raza")
        $userPlantRaw = strtolower(str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], trim((string) ($user->planta ?? ''))));
        if ($userPlantRaw !== '') {
            foreach ($allowedPlants as $plantKey) {
                $normalizedKey = str_replace('_', ' ', $plantKey);
                if (str_contains($userPlantRaw, $normalizedKey) || str_contains($userPlantRaw, $plantKey)) {
                    return true;
                }
            }
        }

        // 2. Verificar por IP de salida de la planta
        $clientIp = (string) $request->ip();
        if (in_array('tecamac', $allowedPlants, true) && $this->ipMatchesList($clientIp, (string) config('app.planta_tecamac_allowed_ips', ''))) {
            return true;
        }
        if (in_array('la_raza', $allowedPlants, true) && $this->ipMatchesList($clientIp, (string) config('app.planta_la_raza_allowed_ips', ''))) {
            return true;
        }

        return false;
    }

    /**
     * Decide si un administrativo/CEO/Calidad/Almacén (Perfil != 9) autenticado en el servidor local
     * debe ser redirigido automáticamente a la URL principal (API/cPanel).
     */
    public function shouldRedirectAdminToCloud(User $user, Request $request): bool
    {
        if (!config('sync.failover_enabled', true) || !config('sync.admin_cloud_redirect', true)) {
            return false;
        }

        // En modo dev local no redirigir automáticamente a producción
        if ((bool) config('sync.is_dev', false)) {
            return false;
        }

        if ((string) $user->perfil === '9') {
            return false;
        }

        if (!$this->isLocalHost($request)) {
            return false;
        }

        return $this->isCloudReachable();
    }

    protected function ipMatchesList(string $clientIp, string $rawCsv): bool
    {
        $ips = array_filter(array_map('trim', explode(',', $rawCsv)));
        foreach ($ips as $allowed) {
            if ($clientIp === $allowed || ($allowed !== '' && str_starts_with($clientIp, $allowed))) {
                return true;
            }
        }
        return false;
    }
}

