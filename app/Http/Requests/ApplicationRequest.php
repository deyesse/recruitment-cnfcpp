<?php

namespace App\Http\Requests;

use App\Models\Application;
use App\Models\Position;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApplicationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $code = (string) $this->input('position');
        $pos = Position::where('code', $code)->with('contestType')->first();
        $type = $pos?->contestType?->code ?? $pos?->type ?? (
            $code === '16' ? 'technicien' :
            (in_array($code, ['17', '18']) ? 'commis' :
            ($code === '19' ? 'chauffeur' :
            (in_array($code, ['20', '21']) ? 'nettoyage' : 'cadre')))
        );

        $rules = [
            'position' => 'required|string|exists:positions,code',
            'name' => 'required|string|max:255',
            'gender' => 'required|string|max:10',
            'birth_date' => 'required|date',
            'address' => 'required|string|max:500',
            'governorate' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'postal_code' => 'required|numeric|digits:4',
            'cin' => 'required|numeric|digits:8',
            'cin_date' => 'required|date',
            'tel' => 'required|numeric|digits:8',
            'email' => 'required|email|max:255',
            'agreement' => 'accepted',
        ];

        if ($type === 'commis') {
            // Commis
            $rules['school_level'] = 'required|string|max:255';
            $rules['end_school_year'] = 'nullable|integer|min:1950|max:2026';
            $rules['school_institution'] = 'nullable|string|max:255';
            $rules['grade_9_average'] = 'required|numeric|min:0|max:20';
        } elseif ($type === 'chauffeur') {
            // Chauffeur
            $rules['school_level'] = 'required|string|max:255';
            $rules['end_school_year'] = 'nullable|integer|min:1950|max:2026';
            $rules['school_institution'] = 'nullable|string|max:255';
            $rules['grade_9_average'] = 'required|numeric|min:0|max:20';
            $rules['driving_license_category'] = 'required|string|max:50';
            $rules['driving_license_date'] = 'required|date';
            $rules['driving_license_expiry_date'] = 'required|date|after:driving_license_date';
        } elseif ($type === 'nettoyage') {
            // Nettoyage
            $rules['school_level'] = 'required|string|max:255';
            $rules['end_school_year'] = 'nullable|integer|min:1950|max:2026';
            $rules['school_institution'] = 'nullable|string|max:255';
            $rules['grade_6_average'] = 'required|numeric|min:0|max:20';
        } elseif ($type === 'technicien') {
            // Technicien Supérieur
            $rules['degree'] = 'nullable|string|max:255';
            $rules['specialty'] = 'required|string|max:255';
            $rules['graduation_year'] = 'required|integer|min:1900|max:2100';
            $rules['institution'] = 'nullable|string|max:255';
            $rules['equivalence_decision'] = 'nullable|string|max:255';
            $rules['equivalence_date'] = 'required_with:equivalence_decision|nullable|date';
            $rules['bac_average'] = 'nullable|numeric|max:20|min:0';
            $rules['btp_average'] = 'nullable|numeric|max:20|min:0';
            $rules['grad_average'] = 'required|numeric|max:20|min:0';
        } else {
            // Cadres (01 - 15)
            $rules['degree'] = 'nullable|string|max:255';
            $rules['specialty'] = 'required|string|max:255';
            $rules['graduation_year'] = 'required|integer|min:1900|max:2100';
            $rules['institution'] = 'nullable|string|max:255';
            $rules['equivalence_decision'] = 'nullable|string|max:255';
            $rules['equivalence_date'] = 'required_with:equivalence_decision|nullable|date';
            $rules['bac_average'] = 'required|numeric|max:20|min:0';
            $rules['grad_average'] = 'required|numeric|max:20|min:0';
        }

        if ($pos?->contestType?->has_driving_license && $type !== 'chauffeur') {
            $rules['driving_license_category'] = 'required|string|max:50';
            $rules['driving_license_date'] = 'required|date';
            $rules['driving_license_expiry_date'] = 'required|date|after:driving_license_date';
        }

        return $rules;
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->any()) {
                return;
            }

            $code = (string) $this->input('position');
            $birthDate = $this->input('birth_date');
            $cin = $this->input('cin');
            $email = $this->input('email');

            // Resolve active contest and verify position scope
            $contest = \App\Models\Contest::activeQuery()->first();
            if (! $contest) {
                $validator->errors()->add('position', 'عذراً، باب الترشح مغلق حالياً.');
                return;
            }

            if ($contest->positions()->exists() && ! $contest->positions()->where('positions.code', $code)->exists()) {
                $validator->errors()->add('position', 'الخطة الوظيفية المختارة غير مفتوحة في هذه المناظرة.');
                return;
            }

            $uniquenessMode = $contest->uniqueness_mode ?? 'per_contest';
            $contestId = $contest->id;

            // -----------------------------------------------
            // Duplicate Check based on uniqueness mode
            // -----------------------------------------------
            $duplicateQuery = \App\Models\Application::where('contest_id', $contestId)
                ->where('cin', $cin);

            if ($uniquenessMode === 'per_type') {
                // Find the contest_type_id of the selected position
                $selectedPos = Position::where('code', $code)->first();
                $contestTypeId = $selectedPos?->contest_type_id;
                // Restrict check to applications that share the same contest_type
                if ($contestTypeId) {
                    $positionCodesOfSameType = Position::where('contest_type_id', $contestTypeId)
                        ->pluck('code');
                    $duplicateQuery->whereIn('position', $positionCodesOfSameType);
                }
            } elseif ($uniquenessMode === 'per_position') {
                // Restrict check to the exact same position code
                $duplicateQuery->where('position', $code);
            }
            // 'per_contest' => no extra filter, check CIN across entire contest

            if ($duplicateQuery->exists()) {
                $modeMsg = match($uniquenessMode) {
                    'per_type'     => 'لقد قمت بالتسجيل مسبقاً في هذا الصنف من المناظرة.',
                    'per_position' => 'لقد قمت بالتسجيل مسبقاً في هذه الخطة الوظيفية.',
                    default        => 'لقد قمت بالتسجيل مسبقاً في هذه المناظرة.',
                };
                $validator->errors()->add('cin', $modeMsg);
                return;
            }

            // Email uniqueness scoped to contest
            if (\App\Models\Application::where('contest_id', $contestId)->where('email', $email)->exists()) {
                $validator->errors()->add('email', 'تم استعمال هذا البريد الإلكتروني في هذه المناظرة من قبل.');
                return;
            }

            if ($code) {
                $pos = Position::where('code', $code)->first();
                $contestType = $pos?->contestType;

                // 1. Check Age Limit (Min & Max)
                if ($birthDate && $contestType && ! $contestType->isAgeEligible($birthDate)) {
                    $minAge = $contestType->min_age;
                    $maxAge = $contestType->max_age;
                    $refDate = $contestType->age_reference_date
                        ? $contestType->age_reference_date->format('d/m/Y')
                        : 'غرة جانفي';

                    $refCarbon = $contestType->age_reference_date ?? now()->startOfYear();
                    $candidateAge = \Carbon\Carbon::parse($birthDate)->diffInYears($refCarbon);

                    if ($minAge && $candidateAge < $minAge) {
                        $validator->errors()->add(
                            'birth_date',
                            "عذراً، سن المترشح ({$candidateAge} سنة) أقل من السن الأدنى المسموح به لهذا الصنف ({$minAge} سنة بتاريخ {$refDate})."
                        );
                    } elseif ($maxAge && $candidateAge > $maxAge) {
                        $validator->errors()->add(
                            'birth_date',
                            "عذراً، يتجاوز سن المترشح ({$candidateAge} سنة) السن الأقصى المسموح به لهذا الصنف ({$maxAge} سنة بتاريخ {$refDate})."
                        );
                    }
                }

                // 2. Check Minimum Score Eligibility
                $tempApp = new Application($this->all());
                $score = $tempApp->calculateScore();
                $minScore = $contestType?->min_score ?? 0.0;

                if ($minScore > 0 && $score < $minScore) {
                    $formattedScore = number_format($score, 2);
                    $formattedMin = number_format($minScore, 2);
                    $profileType = $contestType?->code ?? $pos->type ?? 'cadre';
                    $scoreField = match (true) {
                        $profileType === 'nettoyage' => 'grade_6_average',
                        in_array($profileType, ['commis', 'chauffeur']) => 'grade_9_average',
                        default => 'bac_average',
                    };
                    $validator->errors()->add(
                        $scoreField,
                        "عذراً، مجموع النقاط المتحصل عليه ({$formattedScore}) دون الحد الأدنى المطلوب لقبول الترشح ({$formattedMin})."
                    );
                }

                // 3. Check Driving License Seniority (Configurable, against contest closing date)
                if ($code === '19' || ($pos && $pos->type === 'chauffeur') || ($contestType && $contestType->has_driving_license)) {
                    $licenseDateInput = $this->input('driving_license_date');
                    $minYears = $contestType?->driving_license_min_years ?? 0;
                    if ($licenseDateInput && $minYears > 0) {
                        $refCarbon = $contest?->ends_at
                            ? \Carbon\Carbon::parse($contest->ends_at)->startOfDay()
                            : now()->startOfDay();
                        $licenseCarbon = \Carbon\Carbon::parse($licenseDateInput)->startOfDay();

                        if ($licenseCarbon->copy()->addYears($minYears)->isAfter($refCarbon)) {
                            $refFormatted = $refCarbon->format('d/m/Y');
                            $validator->errors()->add(
                                'driving_license_date',
                                "عذراً، يجب أن يكون المترشح متحصلاً على رخصة السياقة منذ {$minYears} سنوات على الأقل بتاريخ غلق باب الترشحات ({$refFormatted})."
                            );
                        }
                    }
                }
            }
        });
    }

    public function messages()
    {
        return [
            'position.required' => 'حقل الخطة الوظيفية إلزامي.',
            'position.string' => 'قيمة الخطة الوظيفية غير صالحة.',
            'position.exists' => 'الخطة الوظيفية المختارة غير موجودة.',

            'name.required' => 'حقل الاسم واللقب إلزامي.',
            'name.string' => 'الاسم واللقب يجب أن يكون نصاً.',
            'name.max' => 'الاسم واللقب يجب ألا يتجاوز 255 حرفاً.',

            'gender.required' => 'حقل الجنس إلزامي.',
            'gender.string' => 'الجنس يجب أن يكون نصاً.',
            'gender.max' => 'الجنس يجب ألا يتجاوز 10 أحرف.',

            'birth_date.required' => 'حقل تاريخ الولادة إلزامي.',
            'birth_date.date' => 'تاريخ الولادة غير صالح.',

            'birth_place.required' => 'حقل مكان الولادة إلزامي.',
            'birth_place.string' => 'مكان الولادة يجب أن يكون نصاً.',
            'birth_place.max' => 'مكان الولادة يجب ألا يتجاوز 255 حرفاً.',

            'address.required' => 'حقل العنوان إلزامي.',
            'address.string' => 'العنوان يجب أن يكون نصاً.',
            'address.max' => 'العنوان يجب ألا يتجاوز 500 حرفاً.',

            'governorate.required' => 'حقل الولاية إلزامي.',
            'governorate.string' => 'الولاية يجب أن تكون نصاً.',
            'governorate.max' => 'الولاية يجب ألا تتجاوز 255 حرفاً.',

            'city.required' => 'حقل المعتمدية إلزامي.',
            'city.string' => 'المعتمدية يجب أن تكون نصاً.',
            'city.max' => 'المعتمدية يجب ألا تتجاوز 255 حرفاً.',

            'postal_code.required' => 'حقل الترقيم البريدي إلزامي.',
            'postal_code.integer' => 'الترقيم البريدي يجب أن يكون رقماً.',
            'postal_code.numeric' => 'الترقيم البريدي يجب أن يتكون من أرقام فقط.',
            'postal_code.digits' => 'الترقيم البريدي يجب أن يحتوي على 4 أرقام.',

            'cin.required' => 'حقل رقم بطاقة التعريف الوطنية إلزامي.',
            'cin.unique' => 'تم استعمال رقم بطاقة التعريف الوطنية من قبل.',
            'cin.numeric' => 'رقم بطاقة التعريف يجب أن يكون رقماً.',
            'cin.digits' => 'رقم بطاقة التعريف يجب أن يحتوي على 8 أرقام بالضبط.',

            'agreement.accepted' => 'يجب المصادقة على صحة البيانات.',

            'cin_date.required' => 'حقل تاريخ إصدار بطاقة التعريف إلزامي.',
            'cin_date.date' => 'تاريخ إصدار بطاقة التعريف غير صالح.',

            'tel.required' => 'رقم الهاتف الجوال إلزامي.',
            'tel.numeric' => 'رقم الهاتف الجوال يجب أن يتكون من أرقام فقط.',
            'tel.digits' => 'رقم الهاتف الجوال يجب أن يتكون من 8 أرقام بالضبط.',

            'grad_average.max' => 'معدل سنة التخرج يجب ألا يتجاوز 20.',
            'grad_average.min' => 'معدل سنة التخرج يجب ألا يقل عن 0.',
            'bac_average.min' => 'معدل البكالوريا يجب ألا يقل عن 0.',
            'bac_average.max' => 'معدل البكالوريا يجب ألا يتجاوز 20.',

            'btp_average.numeric' => 'معدل مؤهل التقني المهني يجب أن يكون رقماً.',
            'btp_average.min' => 'معدل مؤهل التقني المهني يجب ألا يقل عن 0.',
            'btp_average.max' => 'معدل مؤهل التقني المهني يجب ألا يتجاوز 20.',

            'email.required' => 'البريد الإلكتروني إلزامي.',
            'email.email' => 'صيغة البريد الإلكتروني غير صالحة.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفاً.',
            'email.unique' => 'تم استعمال البريد الإلكتروني من قبل.',

            'degree.string' => 'الشهادة العلمية يجب أن تكون نصاً.',
            'degree.max' => 'الشهادة العلمية يجب ألا تتجاوز 255 حرفاً.',

            'specialty.required' => 'حقل الاختصاص إلزامي.',
            'specialty.string' => 'الاختصاص يجب أن يكون نصاً.',
            'specialty.max' => 'الاختصاص يجب ألا يتجاوز 255 حرفاً.',

            'graduation_year.required' => 'سنة التخرج إلزامية.',
            'graduation_year.integer' => 'سنة التخرج يجب أن تكون رقماً.',
            'graduation_year.min' => 'سنة التخرج لا يمكن أن تكون أقل من 1900.',
            'graduation_year.max' => 'سنة التخرج لا يمكن أن تتجاوز 2100.',

            'institution.string' => 'اسم المؤسسة يجب أن يكون نصاً.',
            'institution.max' => 'اسم المؤسسة يجب ألا يتجاوز 255 حرفاً.',

            'equivalence_decision.string' => 'قرار المعادلة يجب أن يكون نصاً.',
            'equivalence_decision.max' => 'قرار المعادلة يجب ألا يتجاوز 255 حرفاً.',

            'equivalence_date.required_with' => 'تاريخ المعادلة إلزامي.',
            'equivalence_date.date' => 'تاريخ المعادلة غير صالح.',

            'bac_average.required' => 'معدل البكالوريا إلزامي.',
            'bac_average.numeric' => 'معدل البكالوريا يجب أن يكون رقماً.',

            'grad_average.required' => 'معدل سنة التخرج إلزامي.',
            'grad_average.numeric' => 'معدل سنة التخرج يجب أن يكون رقماً.',

            'school_level.required' => 'حقل المستوى الدراسي إلزامي.',
            'school_level.string' => 'المستوى الدراسي يجب أن يكون نصاً.',
            'school_level.max' => 'المستوى الدراسي يجب ألا يتجاوز 255 حرفاً.',

            'end_school_year.integer' => 'سنة الانقطاع عن الدراسة يجب أن تكون رقماً صحيحاً.',
            'end_school_year.numeric' => 'سنة الانقطاع عن الدراسة يجب أن تكون رقماً.',
            'end_school_year.min' => 'سنة الانقطاع عن الدراسة لا يمكن أن تكون أقل من 1950.',
            'end_school_year.max' => 'سنة الانقطاع عن الدراسة لا يمكن أن تتجاوز 2026.',

            'school_institution.string' => 'اسم المؤسسة التعليمية يجب أن يكون نصاً.',
            'school_institution.max' => 'اسم المؤسسة التعليمية يجب ألا يتجاوز 255 حرفاً.',

            'grade_9_average.required' => 'معدل السنة التاسعة من التعليم الأساسي إلزامي.',
            'grade_9_average.numeric' => 'معدل السنة التاسعة من التعليم الأساسي يجب أن يكون رقماً.',
            'grade_9_average.min' => 'معدل السنة التاسعة من التعليم الأساسي يجب ألا يقل عن 0.',
            'grade_9_average.max' => 'معدل السنة التاسعة من التعليم الأساسي يجب ألا يتجاوز 20.',

            'grade_6_average.required' => 'معدل السنة السادسة من التعليم الأساسي إلزامي.',
            'grade_6_average.numeric' => 'معدل السنة السادسة من التعليم الأساسي يجب أن يكون رقماً.',
            'grade_6_average.min' => 'معدل السنة السادسة من التعليم الأساسي يجب ألا يقل عن 0.',
            'grade_6_average.max' => 'معدل السنة السادسة من التعليم الأساسي يجب ألا يتجاوز 20.',

            'driving_license_category.required' => 'حقل صنف رخصة السياقة إلزامي.',
            'driving_license_category.string' => 'صنف رخصة السياقة يجب أن يكون نصاً.',
            'driving_license_category.max' => 'صنف رخصة السياقة يجب ألا يتجاوز 50 حرفاً.',

            'driving_license_date.required' => 'حقل تاريخ الإصدار / الحصول على رخصة السياقة إلزامي.',
            'driving_license_date.date' => 'تاريخ الإصدار / الحصول على رخصة السياقة غير صالح.',

            'driving_license_expiry_date.required' => 'حقل تاريخ انتهاء صلاحية رخصة السياقة إلزامي.',
            'driving_license_expiry_date.date' => 'تاريخ انتهاء صلاحية رخصة السياقة غير صالح.',
            'driving_license_expiry_date.after' => 'تاريخ انتهاء صلاحية رخصة السياقة يجب أن يكون بعد تاريخ الحصول على الرخصة.',
        ];
    }
}
