<?php

namespace Tests\Feature;

use Tests\TestCase;

class SyncTest extends TestCase
{
    /**
     * Prueba que el ping sin token sea rechazado con 401.
     */
    public function test_ping_without_token_returns_401(): void
    {
        $response = $this->getJson('/api/sync/ping');
        $response->assertStatus(401);
        $response->assertJson(['success' => false]);
    }

    /**
     * Prueba que el ping con token válido responda con éxito 200.
     */
    public function test_ping_with_valid_token_returns_200(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->getJson('/api/sync/ping');

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'version' => '2.0.0',
        ]);
    }

    /**
     * Prueba que el listado de tablas devuelva un arreglo válido.
     */
    public function test_tables_endpoint_returns_syncable_tables(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->getJson('/api/sync/tables');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'tables',
            'count',
        ]);
    }

    /**
     * Prueba el endpoint PULL para consultar registros de una tabla.
     */
    public function test_pull_endpoint_returns_records_structure(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->getJson('/api/sync/pull?table=users&limit=5');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'table',
            'records',
            'count',
            'has_more',
        ]);
    }

    /**
     * Prueba el endpoint PUSH con un lote vacío o válido.
     */
    public function test_push_endpoint_handles_batch_gracefully(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->postJson('/api/sync/push', [
            'table' => 'users',
            'records' => [],
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'processed' => 0,
        ]);
    }

    /**
     * Prueba el endpoint del manifiesto de archivos físicos.
     */
    public function test_files_manifest_returns_valid_structure(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->getJson('/api/sync/files/manifest');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'base_dir',
            'total_files',
            'files',
        ]);
    }

    /**
     * Prueba que el download rechace rutas inválidas o con directory traversal.
     */
    public function test_files_download_blocks_directory_traversal(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->getJson('/api/sync/files/download?path=../../test.pdf');

        $response->assertStatus(400);
        $response->assertJson(['success' => false]);
    }

    /**
     * Prueba que el upload rechace peticiones sin archivo adjunto.
     */
    public function test_files_upload_validates_file_presence(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->postJson('/api/sync/files/upload', [
            'path' => 'DIBUJOS_MAQUINADOS/test.pdf',
        ]);

        $response->assertStatus(400);
        $response->assertJson(['success' => false]);
    }

    /**
     * Prueba que el token de desarrollador pueda hacer ping exitosamente.
     */
    public function test_dev_token_allows_ping(): void
    {
        config(['sync.dev_token' => 'dev_test_secret_token_12345']);

        $response = $this->withHeaders(['X-Sync-Token' => 'dev_test_secret_token_12345'])->getJson('/api/sync/ping');
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    /**
     * Prueba que el token de desarrollador pueda descargar registros (PULL).
     */
    public function test_dev_token_allows_pull(): void
    {
        config(['sync.dev_token' => 'dev_test_secret_token_12345']);

        $response = $this->withHeaders(['X-Sync-Token' => 'dev_test_secret_token_12345'])->getJson('/api/sync/pull?table=users&limit=1');
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    /**
     * Prueba que el token de desarrollador tenga PUSH bloqueado con 403 Forbidden.
     */
    public function test_dev_token_blocks_push_with_403(): void
    {
        config(['sync.dev_token' => 'dev_test_secret_token_12345']);

        $response = $this->withHeaders(['X-Sync-Token' => 'dev_test_secret_token_12345'])->postJson('/api/sync/push', [
            'table' => 'users',
            'records' => [],
        ]);

        $response->assertStatus(403);
        $response->assertJson(['success' => false]);
    }

    /**
     * Prueba que el token de desarrollador tenga upload de archivos bloqueado con 403 Forbidden.
     */
    public function test_dev_token_blocks_files_upload_with_403(): void
    {
        config(['sync.dev_token' => 'dev_test_secret_token_12345']);

        $response = $this->withHeaders(['X-Sync-Token' => 'dev_test_secret_token_12345'])->postJson('/api/sync/files/upload', [
            'path' => 'DIBUJOS_MAQUINADOS/test.pdf',
        ]);

        $response->assertStatus(403);
        $response->assertJson(['success' => false]);
    }

    /**
     * Prueba que el endpoint público /api/health responda 200 OK sin token.
     */
    public function test_public_health_endpoint_returns_ok(): void
    {
        $response = $this->getJson('/api/health');
        $response->assertStatus(200);
        $response->assertJson(['ok' => true]);
        $response->assertJsonStructure(['ok', 'node', 'ts']);
    }

    /**
     * Prueba que el endpoint de tombstones (/api/sync/deletions) devuelva estructura válida.
     */
    public function test_deletions_endpoint_returns_valid_structure(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->getJson('/api/sync/deletions?since_id=0&limit=10');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonStructure(['success', 'deletions', 'count', 'has_more', 'next_id']);
    }

    /**
     * Prueba que /api/sync/verify-ids detecte IDs eliminados/inexistentes como missing_ids.
     */
    public function test_verify_ids_detects_missing_ids(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->postJson('/api/sync/verify-ids', [
            'table' => 'users',
            'ids' => [99999991, 99999992],
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'table' => 'users',
            'missing_ids' => [99999991, 99999992],
        ]);
    }

    /**
     * Prueba que el token de desarrollador tenga bloqueado /api/sync/push-deletions con 403.
     */
    public function test_dev_token_blocks_push_deletions_with_403(): void
    {
        config(['sync.dev_token' => 'dev_test_secret_token_12345']);

        $response = $this->withHeaders(['X-Sync-Token' => 'dev_test_secret_token_12345'])->postJson('/api/sync/push-deletions', [
            'deletions' => [],
        ]);

        $response->assertStatus(403);
        $response->assertJson(['success' => false]);
    }

    /**
     * Prueba que el servicio NodeHandoffService firme y consuma tokens SSO de uso único.
     */
    public function test_node_handoff_token_is_single_use(): void
    {
        $service = app(\App\Services\NodeHandoffService::class);
        $fakeUser = new \App\Models\User();
        $fakeUser->id = 12345;
        $fakeUser->matricula = 'TEST_HANDOFF_999';

        $token = $service->generateToken($fakeUser, 'local', 60);

        // Primera validación exitosa
        $payload = $service->consumeToken($token, 'local');
        $this->assertNotNull($payload);
        $this->assertSame('TEST_HANDOFF_999', $payload['mat']);

        // Segunda validación con el mismo token debe fallar (anti-replay)
        $replay = $service->consumeToken($token, 'local');
        $this->assertNull($replay);
    }

    /**
     * Prueba que /api/sync/table-counts devuelva conteos reales para acelerar --reconcile.
     */
    public function test_table_counts_endpoint_returns_counts(): void
    {
        $token = config('sync.token');
        $response = $this->withHeaders(['X-Sync-Token' => $token])->postJson('/api/sync/table-counts', [
            'tables' => ['users'],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertIsInt($response->json('counts.users'));
    }
}
