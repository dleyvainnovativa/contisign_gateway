<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\ClientSetting;
use App\Models\SystemSetting;
use App\Models\Template;
use App\Models\User;
use App\Services\Agents\EnrollmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/*
| Development seed: global settings, one demo client with a template + limits,
| an admin user, and a fresh enrollment code printed to the console so you can
| enroll a test agent immediately.
*/
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // --- Global runtime settings (SettingsService reads these) ---
        foreach ([
            'processing_enabled'      => config('gateway.processing_enabled', true),
            'reception_enabled'       => config('gateway.reception_enabled', true),
            'emergency_stop'          => config('gateway.emergency_stop', false),
            'max_uploads_per_minute'  => config('gateway.max_uploads_per_minute', 60),
            'max_concurrent_uploads'  => config('gateway.max_concurrent_uploads', 8),
        ] as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        // --- Admin user ---
        User::updateOrCreate(
            ['email' => 'admin@contisign.local'],
            ['name' => 'Administrador', 'password' => Hash::make('password'), 'role' => UserRole::Admin->value],
        );

        // --- Demo client + template + settings ---
        $client = Client::updateOrCreate(
            ['slug' => 'cliente-001'],
            ['name' => 'Cliente 001', 'enabled' => true],
        );

        $template = Template::updateOrCreate(
            ['client_id' => $client->id, 'name' => 'Registro documental (NOM-151)'],
            ['contisign_template_id' => null, 'active' => true],
        );

        ClientSetting::updateOrCreate(
            ['client_id' => $client->id],
            [
                'assigned_template_id'   => $template->id,
                'max_uploads_per_minute' => 30,
                'min_interval_seconds'   => 2,
                'max_concurrent_uploads' => 4,
                'max_pages'              => 100,
                'max_file_mb'            => 15,
                'priority'               => 100,
            ],
        );

        // --- Client-portal user (scoped to the demo client) ---
        User::updateOrCreate(
            ['email' => 'cliente@contisign.local'],
            [
                'name'      => 'Cliente 001',
                'password'  => Hash::make('password'),
                'role'      => UserRole::Client->value,
                'client_id' => $client->id,
            ],
        );

        // --- A ready-to-use enrollment code ---
        $enroll = app(EnrollmentService::class)->createCode($client);
        $this->command?->warn('─────────────────────────────────────────────');
        $this->command?->warn("Enrollment code for Cliente 001: {$enroll['code']}");
        $this->command?->warn("Expires at: {$enroll['enrollment']->expires_at}");
        $this->command?->warn('Admin login:  admin@contisign.local / password');
        $this->command?->warn('Client login: cliente@contisign.local / password');
        $this->command?->warn('─────────────────────────────────────────────');
    }
}
