<?php

namespace App\Services\Agents;

use App\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\AgentEnrollment;
use App\Models\AgentSetting;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/*
|--------------------------------------------------------------------------
| EnrollmentService — secure, single-use agent enrollment
|--------------------------------------------------------------------------
| Admin generates a temporary code (plaintext shown once; only its SHA-256
| hash is stored). The installer exchanges the code for a permanent, per-agent
| Sanctum token. Codes expire and burn on redemption.
*/
class EnrollmentService
{
    public function __construct(private readonly AgentConfigService $config) {}

    /**
     * Create an enrollment code for a client.
     * @return array{enrollment: AgentEnrollment, code: string}
     */
    public function createCode(Client $client, ?User $createdBy = null): array
    {
        $code = strtoupper(Str::random(6) . '-' . Str::random(6)); // shown once
        $ttl  = (int) config('gateway.enrollment.code_ttl_minutes', 15);

        $enrollment = AgentEnrollment::create([
            'client_id'  => $client->id,
            'code_hash'  => $this->hash($code),
            'expires_at' => now()->addMinutes($ttl),
            'created_by' => $createdBy?->id,
        ]);

        return ['enrollment' => $enrollment, 'code' => $code];
    }

    /**
     * Redeem a code → create the agent + issue a token.
     * @return array{agent: Agent, token: string, config: array}
     */
    public function redeem(string $code, array $agentData, ?string $ip = null): array
    {
        return DB::transaction(function () use ($code, $agentData, $ip) {
            $enrollment = AgentEnrollment::where('code_hash', $this->hash($code))
                ->lockForUpdate()
                ->first();

            if (! $enrollment || ! $enrollment->isRedeemable()) {
                throw new RuntimeException('Código de inscripción inválido o expirado.');
            }

            $agent = Agent::create([
                'client_id'   => $enrollment->client_id,
                'name'        => $agentData['name'] ?? 'Agente',
                'hostname'    => $agentData['hostname'] ?? null,
                'app_version' => $agentData['app_version'] ?? null,
                'status'      => AgentStatus::Provisioning->value,
                'enabled'     => true,
            ]);

            AgentSetting::create(['agent_id' => $agent->id]); // defaults; config_version = 1

            $enrollment->update([
                'agent_id'    => $agent->id,
                'redeemed_at' => now(),
                'redeemed_ip' => $ip,
            ]);

            // Per-agent token with a restricted 'agent' ability.
            $token = $agent->createToken('agent', ['agent'])->plainTextToken;

            return [
                'agent'  => $agent,
                'token'  => $token,
                'config' => $this->config->forAgent($agent->fresh()),
            ];
        });
    }

    /** Revoke all tokens for an agent and disable it. */
    public function revoke(Agent $agent): void
    {
        $agent->tokens()->delete();
        $agent->update(['enabled' => false, 'status' => AgentStatus::Disabled->value]);
    }

    private function hash(string $code): string
    {
        return hash('sha256', trim($code));
    }
}
