<?php

namespace App\Support;

use App\Models\Application;
use App\Models\Contest;
use App\Models\Position;
use App\Models\Setting;

class ApplicationPresenter
{
    public static function toPresentationData(Application $app): array
    {
        $posName = $app->position_name
            ?? Position::where('code', (string) $app->position)->first()?->name
            ?? '';

        $contest = $app->contest ?? Contest::find($app->contest_id) ?? Contest::latest()->first();
        $contestName = $contest?->name ?? '';
        $showScore = (bool) ($contest?->show_score ?? true);
        $positionForPrint = Position::where('code', (string) $app->position)->with('contestType')->first();

        return [
            'id' => $app->id,
            'contest_name' => $contestName,
            'show_score' => $showScore,
            'header_text' => $contest?->header_text,
            'footer_text' => Setting::getFooterText($contest?->footer_text),
            'logo_url' => $contest?->logo_path ? asset('storage/' . $contest->logo_path) : asset('cnfcpp.png'),
            'position' => (string) $app->position,
            'position_name' => $posName,
            'position_type' => $positionForPrint?->contestType?->code ?? $positionForPrint?->type ?? 'cadre',
            'base_average_field' => $positionForPrint?->contestType?->base_average_field ?? 'bac_average',
            'min_score' => $positionForPrint?->contestType?->min_score ?? 0.0,
            'name' => $app->name,
            'gender' => $app->gender,
            'birth_date' => $app->birth_date?->format('d/m/Y'),
            'age' => $app->getDetailedAgeAtReferenceDate(),
            'address' => $app->address,
            'city' => $app->city,
            'governorate' => $app->governorate,
            'postal_code' => $app->postal_code,
            'cin' => $app->cin,
            'cin_date' => $app->cin_date?->format('d/m/Y'),
            'tel' => $app->tel,
            'email' => $app->email,
            // Cadre / Technicien fields
            'degree' => $app->degree,
            'specialty' => $app->specialty,
            'graduation_year' => $app->graduation_year,
            'institution' => $app->institution,
            'equivalence_decision' => $app->equivalence_decision,
            'equivalence_date' => $app->equivalence_date?->format('d/m/Y'),
            'bac_average' => $app->bac_average,
            'btp_average' => $app->btp_average,
            'grad_average' => $app->grad_average,
            // Commis / Chauffeur / Nettoyage fields
            'school_level' => $app->school_level,
            'end_school_year' => $app->end_school_year,
            'school_institution' => $app->school_institution,
            'grade_9_average' => $app->grade_9_average,
            'grade_6_average' => $app->grade_6_average,
            // Chauffeur fields
            'driving_license_category' => $app->driving_license_category,
            'driving_license_date' => $app->driving_license_date?->format('d/m/Y'),
            'driving_license_seniority' => $app->getDetailedDrivingLicenseSeniority(),
            'driving_license_expiry_date' => $app->driving_license_expiry_date?->format('d/m/Y'),
            'score' => $app->calculated_score ?? $app->calculateScore(),
            'created_at' => $app->created_at?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
        ];
    }
}
