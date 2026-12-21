<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Application extends Model
{
    use HasFactory;

    protected $fillable = [
        'contest_id',
        'position',
        'position_name',
        'name',
        'gender',
        'birth_date',
        'address',
        'governorate',
        'city',
        'postal_code',
        'cin',
        'cin_date',
        'tel',
        'email',
        'status',
        'degree',
        'specialty',
        'graduation_year',
        'institution',
        'equivalence_decision',
        'equivalence_date',
        'bac_average',
        'btp_average',
        'grad_average',
        'school_level',
        'end_school_year',
        'school_institution',
        'grade_9_average',
        'grade_6_average',
        'driving_license_category',
        'driving_license_date',
        'driving_license_expiry_date',
    ];

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    public function getProfileType(): string
    {
        $pos = Position::where('code', (string) $this->position)->with('contestType')->first();
        if ($pos) {
            if ($pos->contestType?->code) {
                return $pos->contestType->code;
            }
            if ($pos->type) {
                return $pos->type;
            }
        }
        $posNum = intval($this->position);
        if ($posNum >= 1 && $posNum <= 15) return 'cadre';
        if ($this->position == '16') return 'technicien';
        if (in_array((string) $this->position, ['17', '18'])) return 'commis';
        if ((string) $this->position == '19') return 'chauffeur';
        if (in_array((string) $this->position, ['20', '21'])) return 'nettoyage';
        return 'cadre';
    }

    public function getAgeAtReferenceDate(): ?int
    {
        if (! $this->birth_date) {
            return null;
        }

        $pos = Position::where('code', (string) $this->position)->first();
        $contestType = $this->contest?->contestType
            ?? $pos?->contestType
            ?? ContestType::where('code', $pos?->type ?? 'cadre')->first();

        $refDate = $contestType?->age_reference_date
            ?? ($this->contest?->starts_at ? $this->contest->starts_at->copy()->startOfYear() : null)
            ?? Carbon::create(2026, 1, 1);

        return (int) Carbon::parse($this->birth_date)->diffInYears(Carbon::parse($refDate));
    }

    /**
     * Get the candidate's age at the reference date as a detailed string (years, months, days).
     */
    public function getDetailedAgeAtReferenceDate(): ?string
    {
        if (! $this->birth_date) {
            return null;
        }

        $pos = Position::where('code', (string) $this->position)->first();
        $contestType = $this->contest?->contestType
            ?? $pos?->contestType
            ?? ContestType::where('code', $pos?->type ?? 'cadre')->first();

        $refDate = $contestType?->age_reference_date
            ?? ($this->contest?->starts_at ? $this->contest->starts_at->copy()->startOfYear() : null)
            ?? Carbon::create(2026, 1, 1);

        $birthDate = Carbon::parse($this->birth_date);
        $ref = Carbon::parse($refDate);
        if ($birthDate->gt($ref)) {
            return '0 سنة و 0 شهر و 0 يوم';
        }

        $diff = $birthDate->diff($ref);

        return "\u{200F}{$diff->y} سنة و {$diff->m} شهر و {$diff->d} يوم";
    }

    /**
     * Get driving license seniority at the contest closing date as a detailed string (years, months, days).
     */
    public function getDetailedDrivingLicenseSeniority(): ?string
    {
        if (! $this->driving_license_date) {
            return '-';
        }

        $contest = $this->contest
            ?? ($this->contest_id ? Contest::find($this->contest_id) : null)
            ?? Contest::where('ends_at', '>', now())->first()
            ?? Contest::latest('ends_at')->first();

        $ref = $contest?->ends_at
            ? Carbon::parse($contest->ends_at)->startOfDay()
            : Carbon::now()->startOfDay();

        $licenseDate = Carbon::parse($this->driving_license_date)->startOfDay();
        if ($licenseDate->gt($ref)) {
            return "\u{200F}0 سنة و 0 شهر و 0 يوم";
        }

        $diff = $licenseDate->diff($ref);

        return "\u{200F}{$diff->y} سنة و {$diff->m} شهر و {$diff->d} يوم";
    }

    public function calculateScore(): float
    {
        $code = (string) $this->position;
        $pos = Position::where('code', $code)->first();
        $contestType = $this->contest?->contestType
            ?? $pos?->contestType
            ?? ContestType::where('code', $pos?->type ?? 'cadre')->first();

        $typeCode       = $contestType?->code ?? ($pos?->type ?? ($this->contest?->type ?? 'cadre'));
        $bacFactor      = $contestType?->coeff_bac_btp      ?? ($this->contest?->bac_factor ?? 0.6);
        $gradFactor     = $contestType?->coeff_grad_degree   ?? ($this->contest?->grad_factor ?? 0.4);
        $bonusPerYear   = $contestType?->bonus_per_extra_year ?? 1.0;
        $maxExtraYears  = $contestType?->max_extra_years      ?? 4;

        // Champ de la moyenne de base : configurable par ContestType
        $baseAverageField = $contestType?->base_average_field ?? 'bac_average';

        $score = 0.0;

        // --- Types avec BAC/diplôme : cadre, technicien ---
        if ($typeCode === 'cadre' || $typeCode === 'technicien') {
            $baseAvg = match ($baseAverageField) {
                'btp_average'   => $this->btp_average ?? $this->bac_average ?? 0,
                'grade_9_average' => $this->grade_9_average ?? 0,
                'grade_6_average' => $this->grade_6_average ?? 0,
                default          => $this->bac_average ?? 0,  // 'bac_average'
            };
            $score = ($baseAvg * $bacFactor) + (($this->grad_average ?? 0) * $gradFactor);

        // --- Types avec niveau scolaire + bonus d'années : commis, chauffeur, nettoyage ---
        } elseif (in_array($typeCode, ['commis', 'chauffeur', 'nettoyage'])) {

            // Résolution du nombre d'années supplémentaires
            // 1. Via school_levels JSON du ContestType (paramétrable depuis l'admin)
            // 2. Fallback : 0
            $extraYears = 0;
            if ($this->school_level && $contestType) {
                $extraYears = $contestType->getExtraYears($this->school_level);
            }

            $cappedYears = min($maxExtraYears, $extraYears);

            // Moyenne de base selon le champ configuré
            $baseAvg = match ($baseAverageField) {
                'grade_6_average' => $this->grade_6_average ?? 0,
                'grade_9_average' => $this->grade_9_average ?? $this->grade_6_average ?? 0,
                default           => $this->grade_9_average ?? $this->grade_6_average ?? 0,
            };

            $score = $baseAvg + ($cappedYears * $bonusPerYear);
            // Note : l'âge n'est PAS un bonus de score.
            // Il est vérifié comme critère d'éligibilité dans booted().
        }

        return round($score, 3);
    }

    protected function score(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $attributes['calculated_score'] ?? $this->calculateScore()
        );
    }

    protected static function booted(): void
    {
        static::saving(function (Application $app) {
            // 1. Calcul du score
            $score = $app->calculateScore();
            $app->calculated_score = $score;

            // 2. Récupération du ContestType pour les critères d'éligibilité
            $pos         = Position::where('code', (string) $app->position)->first();
            $contestType = $app->contest?->contestType
                ?? $pos?->contestType
                ?? ContestType::where('code', $pos?->type ?? 'cadre')->first();

            // 3. Vérification du score minimum (priorité au ContestType)
            $minScore     = $contestType?->min_score ?? $app->contest?->min_score ?? 0.0;
            $scoreOk      = ($minScore <= 0) || ($score >= $minScore);

            // 4. Vérification de l'âge maximum (critère d'éligibilité, pas un bonus)
            //    Si le ContestType définit un max_age + age_reference_date,
            //    le candidat est rejeté s'il dépasse l'âge limite à cette date.
            $ageOk = $contestType
                ? $contestType->isAgeEligible($app->birth_date)
                : true;

            // 5. Le candidat est admissible seulement si les deux critères sont remplis
            $app->is_admissible = $scoreOk && $ageOk;
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'cin_date' => 'date',
            'graduation_year' => 'integer',
            'equivalence_date' => 'date',
            'bac_year' => 'integer',
            'driving_license_date' => 'date',
            'driving_license_expiry_date' => 'date',
            'is_admissible' => 'boolean',
        ];
    }

    public static function purgeTestApplicationsAndResetCounter(?int $contestId = null): int
    {
        $query = static::query();
        if ($contestId) {
            $query->where('contest_id', $contestId);
        }
        $count = $query->delete();

        if (static::count() === 0) {
            if (\Illuminate\Support\Facades\DB::getDriverName() === 'sqlite') {
                \Illuminate\Support\Facades\DB::statement("DELETE FROM sqlite_sequence WHERE name='applications'");
            } else {
                \Illuminate\Support\Facades\DB::statement("ALTER TABLE applications AUTO_INCREMENT = 1");
            }
        }

        return $count;
    }
}
