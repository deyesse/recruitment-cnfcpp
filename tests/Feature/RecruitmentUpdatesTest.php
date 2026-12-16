<?php

use App\Models\Application;
use App\Models\Contest;
use App\Models\ContestType;
use App\Models\Position;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

test('validation errors on /apply are returned purely in Arabic', function () {
    $contestType = ContestType::create([
        'code' => 'chauffeur',
        'name' => 'سائق',
        'min_score' => 12.0,
        'base_average_field' => 'grade_9_average',
        'bonus_per_extra_year' => 1.0,
        'max_extra_years' => 4,
        'has_bac' => false,
        'has_degree' => false,
        'has_school_level' => true,
        'has_driving_license' => true,
        'driving_license_min_years' => 2,
        'min_age' => 18,
        'max_age' => 40,
        'age_reference_date' => '2026-01-01',
    ]);

    $position = Position::create([
        'code' => '19',
        'name' => 'سائق',
        'type' => 'chauffeur',
        'contest_type_id' => $contestType->id,
    ]);

    $contest = Contest::create([
        'name' => 'مناظرة 2026',
        'starts_at' => '2026-12-01 08:00:00',
        'ends_at' => '2026-12-31 12:59:00',
        'is_test_mode' => false,
    ]);
    $contest->positions()->attach($position->id);

    $response = $this->post('/apply', [
        'position' => '19',
        'name' => 'أحمد التونسي',
        'gender' => 'ذكر',
        'birth_date' => '2000-12-12',
        'address' => 'نهج الحرية',
        'governorate' => 'باجة',
        'city' => 'باجة الجنوبية',
        'postal_code' => '3213',
        'cin' => '13213213',
        'cin_date' => '32/12/2022',
        'tel' => '13213213',
        'email' => 'ahmed@example.com',
        'school_level' => 'التاسعة أساسي بنجاح',
        'grade_9_average' => '12',
        'driving_license_category' => 'ب',
        'driving_license_date' => '15/15/2020',
        'driving_license_expiry_date' => '23/23/2020',
        'agreement' => 'on',
    ]);

    $response->assertSessionHasErrors([
        'cin_date',
        'driving_license_date',
        'driving_license_expiry_date',
    ]);

    $errors = session('errors')->all();
    expect($errors)->not->toBeEmpty();

    foreach ($errors as $msg) {
        expect($msg)->not->toContain('The ');
        expect($msg)->not->toContain('must be');
        expect($msg)->not->toContain('field');
        expect($msg)->toMatch('/\p{Arabic}/u');
    }
});

test('driving license seniority uses contest closing date while candidate age still uses age_reference_date', function () {
    $contestType = ContestType::create([
        'code' => 'chauffeur',
        'name' => 'سائق',
        'min_score' => 12.0,
        'base_average_field' => 'grade_9_average',
        'bonus_per_extra_year' => 1.0,
        'max_extra_years' => 4,
        'has_bac' => false,
        'has_degree' => false,
        'has_school_level' => true,
        'has_driving_license' => true,
        'driving_license_min_years' => 2,
        'min_age' => 18,
        'max_age' => 40,
        'age_reference_date' => '2026-01-01',
    ]);

    $position = Position::create([
        'code' => '19',
        'name' => 'سائق',
        'type' => 'chauffeur',
        'contest_type_id' => $contestType->id,
    ]);

    $contest = Contest::create([
        'name' => 'مناظرة 2026',
        'starts_at' => '2026-12-01 08:00:00',
        'ends_at' => '2026-12-31 12:59:00',
        'is_test_mode' => false,
    ]);
    $contest->positions()->attach($position->id);

    // License obtained on 2024-06-01:
    // - At age_reference_date (2026-01-01): 1y 7m (< 2 years)
    // - At contest closing date (2026-12-31): 2y 6m 30d (>= 2 years) -> SHOULD PASS!
    $response = $this->post('/apply', [
        'position' => '19',
        'name' => 'محمد السائق',
        'gender' => 'ذكر',
        'birth_date' => '2000-12-12',
        'address' => 'نهج الحرية',
        'governorate' => 'باجة',
        'city' => 'باجة الجنوبية',
        'postal_code' => '3213',
        'cin' => '12345678',
        'cin_date' => '2022-05-10',
        'tel' => '22334455',
        'email' => 'driver@example.com',
        'school_level' => 'التاسعة أساسي بنجاح',
        'grade_9_average' => '13',
        'driving_license_category' => 'صنف ب',
        'driving_license_date' => '2024-06-01',
        'driving_license_expiry_date' => '2030-06-01',
        'agreement' => 'on',
    ]);

    $response->assertRedirect('/success');

    $app = Application::firstOrFail();
    // Age is still computed against age_reference_date (2026-01-01): 2000-12-12 -> 25 years
    expect($app->getAgeAtReferenceDate())->toBe(25);
    expect($app->getDetailedAgeAtReferenceDate())->toContain('25 سنة');

    // Driving license seniority is computed against contest ends_at (2026-12-31): 2024-06-01 -> 2 years 6 months 30 days
    expect($app->getDetailedDrivingLicenseSeniority())->toContain('2 سنة و 6 شهر و 30 يوم');

    // License obtained on 2025-06-01 (< 2 years at 2026-12-31) -> SHOULD FAIL in Arabic mentioning closing date
    $failResponse = $this->post('/apply', [
        'position' => '19',
        'name' => 'سائق غير مؤهل',
        'gender' => 'ذكر',
        'birth_date' => '2000-12-12',
        'address' => 'نهج الحرية',
        'governorate' => 'باجة',
        'city' => 'باجة الجنوبية',
        'postal_code' => '3213',
        'cin' => '87654321',
        'cin_date' => '2022-05-10',
        'tel' => '55443322',
        'email' => 'driver2@example.com',
        'school_level' => 'التاسعة أساسي بنجاح',
        'grade_9_average' => '13',
        'driving_license_category' => 'صنف ب',
        'driving_license_date' => '2025-06-01',
        'driving_license_expiry_date' => '2030-06-01',
        'agreement' => 'on',
    ]);

    $failResponse->assertSessionHasErrors(['driving_license_date']);
    $licenseErrors = session('errors')->get('driving_license_date');
    expect($licenseErrors[0])->toContain('31/12/2026');
});
