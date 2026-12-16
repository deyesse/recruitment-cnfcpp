<?php

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

test('all admin pages render for super admin with strict authorization', function () {
    $u = User::factory()->create(['role' => 'super_admin', 'is_admin' => true, 'email_verified_at' => now()]);
    $forti = Filament::getPanel('admin')->getMultiFactorAuthenticationProviders()['app'];
    $forti->saveSecret($u, $forti->generateSecret());
    $this->actingAs($u);

    foreach (['/admin', '/admin/users', '/admin/applications', '/admin/contests', '/admin/contest-types', '/admin/positions', '/admin/manage-settings'] as $url) {
        $this->get($url)->assertOk();
    }
});
