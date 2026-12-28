<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AuditLogRetensiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_logs_older_than_retention_are_deleted(): void
    {
        config(['audit.retention_days' => 7]);
        $lama = $this->log(8);
        $baru = $this->log(6);

        $this->artisan('audit:bersihkan')->assertSuccessful();

        $this->assertDatabaseMissing('core_audit_logs', ['id' => $lama->id]);
        $this->assertDatabaseHas('core_audit_logs', ['id' => $baru->id]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'delete', 'table_name' => 'core_audit_logs']);
    }

    public function test_search_looks_into_old_and_new_values(): void
    {
        Passport::actingAs(User::factory()->create()); // id 1 diperlakukan sebagai superadmin
        $log = $this->log(0);

        foreach (['search=HEMAT', 'payload=HEMAT'] as $query) {
            $this->getJson('/api/admin/audit-logs?'.$query)->assertOk()->assertJsonPath('data.0.id', $log->id);
        }
    }

    private function log(int $umurHari): AuditLog
    {
        $log = AuditLog::create(['module' => 'SPMB', 'action' => 'update', 'table_name' => 'uji', 'new_values' => ['kode_diskon' => 'HEMAT']]);
        $log->forceFill(['created_at' => now()->subDays($umurHari)])->save();

        return $log;
    }
}
