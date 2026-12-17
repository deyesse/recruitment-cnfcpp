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

test('admin tables format dates in Tunisian Arabic', function () {
    $u = User::factory()->create([
        'role' => 'super_admin',
        'is_admin' => true,
        'email_verified_at' => '2026-08-13 15:43:27',
    ]);
    $forti = Filament::getPanel('admin')->getMultiFactorAuthenticationProviders()['app'];
    $forti->saveSecret($u, $forti->generateSecret());
    $this->actingAs($u);

    $response = $this->get('/admin/users');
    $response->assertOk();
    $response->assertSee('13 أوت 2026 15:43:27');
    $response->assertDontSee('أغسطس');
});

test('admin print route opens application printout directly and blocks guests', function () {
    $contest = \App\Models\Contest::create([
        'name' => 'مناظرة 2026',
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(5),
    ]);

    $app = \App\Models\Application::create([
        'contest_id' => $contest->id,
        'position' => '05',
        'position_name' => 'مهندس أول',
        'name' => 'مريم بن علي',
        'gender' => 'انثى',
        'birth_date' => '1987-02-02',
        'address' => '5 نهج تونس',
        'governorate' => 'سيدي بوزيد',
        'city' => 'المزونة',
        'postal_code' => '1022',
        'cin' => '05555555',
        'cin_date' => '2020-11-12',
        'tel' => '55555555',
        'email' => '555@gmail.com',
        'specialty' => 'هندسة البرمجيات',
        'graduation_year' => 2022,
        'bac_average' => 15.35,
        'grad_average' => 14.65,
    ]);

    $this->get(route('admin.applications.print', $app))->assertRedirect();

    $u = User::factory()->create([
        'role' => 'super_admin',
        'is_admin' => true,
        'email_verified_at' => now(),
    ]);
    $forti = Filament::getPanel('admin')->getMultiFactorAuthenticationProviders()['app'];
    $forti->saveSecret($u, $forti->generateSecret());
    $this->actingAs($u);

    $this->get(route('admin.applications.print', $app))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('success')
            ->where('data.name', 'مريم بن علي')
            ->where('data.email', '555@gmail.com')
            ->where('data.position', '05')
        );
});
