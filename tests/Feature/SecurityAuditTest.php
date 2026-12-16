<?php

use App\Auth\FortiTokenAuthentication;
use App\Filament\Resources\Applications\Tables\ApplicationsTable;
use App\Models\Contest;
use App\Models\ContestType;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

test('http security headers and no-store cache headers are enforced', function () {
    $reprintResponse = $this->get('/reprint');

    $reprintResponse->assertOk();
    $reprintResponse->assertHeader('X-Frame-Options', 'DENY');
    $reprintResponse->assertHeader('X-Content-Type-Options', 'nosniff');
    $reprintResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $reprintResponse->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    $reprintResponse->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
    $reprintResponse->assertHeader('Pragma', 'no-cache');
    expect($reprintResponse->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
    expect($reprintResponse->headers->get('Cache-Control'))->toContain('no-store');
    expect($reprintResponse->headers->has('X-Powered-By'))->toBeFalse();

    $adminLoginResponse = $this->get('/admin/login');
    $adminLoginResponse->assertOk();
    $adminLoginResponse->assertHeader('X-Frame-Options', 'DENY');
    expect($adminLoginResponse->headers->get('Cache-Control'))->toContain('no-store');
});

test('mandatory FortiToken Mobile 2FA is enforced on admin panel with anti-replay and single-use recovery codes', function () {
    $panel = Filament::getPanel('admin');

    expect($panel->hasMultiFactorAuthentication())->toBeTrue();
    expect($panel->isMultiFactorAuthenticationRequired())->toBeTrue();

    $providers = $panel->getMultiFactorAuthenticationProviders();
    expect(array_keys($providers))->toBe(['app']);
    expect($providers['app'])->toBeInstanceOf(FortiTokenAuthentication::class);
    expect($providers['app']->getCodeWindow())->toBe(1);

    $admin = User::factory()->create([
        'role' => 'admin',
        'is_admin' => true,
        'email_verified_at' => now(),
    ]);

    /** @var FortiTokenAuthentication $forti */
    $forti = $providers['app'];
    $secret = $forti->generateSecret();
    $recoveryCodes = $forti->generateRecoveryCodes();

    $forti->saveSecret($admin, $secret);
    $forti->saveRecoveryCodes($admin, $recoveryCodes);
    $admin->refresh();

    expect($admin->hasFortiTokenEnabled())->toBeTrue();

    // Recovery codes are strictly single-use
    $firstCode = $recoveryCodes[0];
    $secondCode = $recoveryCodes[1];
    expect($forti->verifyAndConsumeRecoveryCode($firstCode, $admin))->toBeTrue();
    $admin->refresh();
    expect(count($admin->getAppAuthenticationRecoveryCodes()))->toBe(7);
    expect($forti->verifyAndConsumeRecoveryCode($firstCode, $admin))->toBeFalse();
    expect($forti->verifyAndConsumeRecoveryCode($secondCode, $admin))->toBeTrue();

    // Super Admin reset clears FortiToken secret and recovery codes
    $admin->resetFortiToken();
    $admin->refresh();
    expect($admin->hasFortiTokenEnabled())->toBeFalse();
    expect($admin->getAppAuthenticationSecret())->toBeNull();
    expect($admin->getAppAuthenticationRecoveryCodes())->toBeNull();
});

test('super admin cannot delete their own account via UserPolicy', function () {
    $superAdmin = User::factory()->create([
        'role' => 'super_admin',
        'is_admin' => true,
    ]);

    $otherAdmin = User::factory()->create([
        'role' => 'admin',
        'is_admin' => true,
    ]);

    expect($superAdmin->can('delete', $superAdmin))->toBeFalse();
    expect($superAdmin->can('forceDelete', $superAdmin))->toBeFalse();
    expect($superAdmin->can('delete', $otherAdmin))->toBeTrue();
});

test('rate limiting blocks brute force on /unlock-test-mode and /reprint', function () {
    $contest = Contest::create([
        'name' => 'مناظرة تجريبية',
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(5),
        'is_test_mode' => true,
        'test_code' => 'SECRET2026',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/unlock-test-mode', ['test_code' => 'WRONG'])->assertRedirect();
    }
    $this->post('/unlock-test-mode', ['test_code' => 'WRONG'])->assertStatus(429);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/reprint', [
            'cin' => '12345678',
            'tel' => '22334455',
            'registration_date' => '01/01/2026',
        ])->assertRedirect();
    }
    $this->post('/reprint', [
        'cin' => '12345678',
        'tel' => '22334455',
        'registration_date' => '01/01/2026',
    ])->assertStatus(429);
});

test('closed contest and unattached position tampering are rejected on /apply', function () {
    $contestType = ContestType::create([
        'code' => 'cadre',
        'name' => 'إطار',
        'min_score' => 12.0,
        'coeff_bac_btp' => 0.6,
        'coeff_grad_degree' => 0.4,
    ]);

    $openPos = Position::create([
        'code' => '01',
        'name' => 'مهندس أول',
        'type' => 'cadre',
        'contest_type_id' => $contestType->id,
    ]);

    $closedPos = Position::create([
        'code' => '02',
        'name' => 'خطة غير مفتوحة',
        'type' => 'cadre',
        'contest_type_id' => $contestType->id,
    ]);

    $contest = Contest::create([
        'name' => 'مناظرة 2026',
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(5),
        'is_test_mode' => false,
    ]);
    $contest->positions()->attach($openPos->id);

    $response = $this->post('/apply', [
        'position' => '02',
        'name' => 'مترشح',
        'gender' => 'ذكر',
        'birth_date' => '2000-01-01',
        'address' => 'تونس',
        'governorate' => 'تونس',
        'city' => 'تونس',
        'postal_code' => '1000',
        'cin' => '11223344',
        'cin_date' => '2020-01-01',
        'tel' => '22334455',
        'email' => 'candidate@example.com',
        'specialty' => 'إعلامية',
        'graduation_year' => 2023,
        'bac_average' => 14,
        'grad_average' => 15,
        'agreement' => 'on',
    ]);

    $response->assertSessionHasErrors(['position']);
});

test('footer_text XSS payloads are neutralized while safe spans are preserved', function () {
    $malicious = '<script>alert(1)</script><span onclick="evil()" class="font-semibold text-sky-700">CNFCPP</span>';
    $sanitized = Setting::getFooterText($malicious);

    expect($sanitized)->not->toContain('<script>');
    expect($sanitized)->not->toContain('onclick');
    expect($sanitized)->toContain('<span class="font-semibold text-sky-700">CNFCPP</span>');
});

test('spreadsheet formula injection payloads are neutralized in Excel exports', function () {
    expect(ApplicationsTable::sanitizeSpreadsheetValue("=CMD|' /C calc'!A0"))->toBe("'=CMD|' /C calc'!A0");
    expect(ApplicationsTable::sanitizeSpreadsheetValue('@SUM(1+1)'))->toBe("'@SUM(1+1)");
    expect(ApplicationsTable::sanitizeSpreadsheetValue('+1+1'))->toBe("'+1+1");
    expect(ApplicationsTable::sanitizeSpreadsheetValue('-10.5'))->toBe('-10.5');
    expect(ApplicationsTable::sanitizeSpreadsheetValue('أحمد التونسي'))->toBe('أحمد التونسي');
});
