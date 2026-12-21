import React, { useState, useCallback, useEffect } from 'react';
import { CandidateData, INITIAL_DATA, TUNISIAN_GOVERNORATES, TUNISIAN_DELEGATIONS, BAC_SPECIALTIES, SCHOOL_LEVEL_OPTIONS } from './types';
import { InputGroup, SelectGroup } from './InputGroup';
import { SectionHeader } from './SectionHeader';
import { Send, Clock, AlertTriangle } from 'lucide-react';
import { Form, usePage } from '@inertiajs/react';
import { formatTunisianDate } from '../utils/tunisianDate';
import { clearArabicInvalidCapture, handleArabicInvalidCapture } from '../utils/arabicValidity';

export const RecruitmentForm: React.FC<any> = (deadlineDate, positions) => {
    const [data, setData] = useState<CandidateData>(INITIAL_DATA);
    const { errors } = usePage().props;
    const [serverErrors, setServerErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        const nextErrors = (errors as Record<string, string>) || {};
        setServerErrors(nextErrors);
        if (Object.keys(nextErrors).length > 0) {
            requestAnimationFrame(() => {
                const el = document.querySelector('[data-has-error="true"]');
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        }
    }, [errors]);

    // Countdown State
    positions = deadlineDate.positions;
    let degrees = deadlineDate.degrees;
    const [deadline] = useState<Date>(() => {
        return new Date(deadlineDate.deadlineDate);
    });

    const [agreed, setAgreed] = useState(false);
    const [timeLeft, setTimeLeft] = useState({
        days: 0,
        hours: 0,
        minutes: 0,
        seconds: 0,
        isExpired: false
    });


    useEffect(() => {
        const timer = setInterval(() => {
            const now = new Date().getTime();
            const distance = deadline.getTime() - now;

            if (distance < 0) {
                clearInterval(timer);
                setTimeLeft(prev => ({ ...prev, isExpired: true }));
            } else {
                setTimeLeft({
                    days: Math.floor(distance / (1000 * 60 * 60 * 24)),
                    hours: Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60)),
                    minutes: Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60)),
                    seconds: Math.floor((distance % (1000 * 60)) / 1000),
                    isExpired: false
                });
            }
        }, 1000);

        return () => clearInterval(timer);
    }, [deadline]);


    const handleChange = useCallback((e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => {
        const { name, value } = e.target;
        setData((prev) => ({ ...prev, [name]: value }));
        setServerErrors((prev) => {
            if (!prev[name]) return prev;
            const next = { ...prev };
            delete next[name];
            return next;
        });
    }, []);

    const handleGovernorateChange = useCallback((e: React.ChangeEvent<HTMLSelectElement>) => {
        const gov = e.target.value;
        setData((prev) => {
            const available = TUNISIAN_DELEGATIONS[gov] || [];
            const newCity = available.includes(prev.city) ? prev.city : '';
            return { ...prev, governorate: gov, city: newCity };
        });
        setServerErrors((prev) => {
            if (!prev.governorate && !prev.city) return prev;
            const next = { ...prev };
            delete next.governorate;
            delete next.city;
            return next;
        });
    }, []);

    const selectedPos = Array.isArray(positions)
        ? positions.find((p: any) => (p.code || p) == data.position)
        : null;

    const profileType = selectedPos?.type || (
        ['17', '18'].includes(String(data.position)) ? 'commis' :
        String(data.position) === '19' ? 'chauffeur' :
        ['20', '21'].includes(String(data.position)) ? 'nettoyage' :
        String(data.position) === '16' ? 'technicien' : 'cadre'
    );

    let schoolLevelOptions: { value: string; label: string }[] = [];
    if (selectedPos) {
        if (Array.isArray(selectedPos.school_levels) && selectedPos.school_levels.length > 0) {
            schoolLevelOptions = selectedPos.school_levels.map((item: any) => ({
                value: item.label || item,
                label: item.label || item,
            }));
        } else {
            if (profileType === 'commis') {
                schoolLevelOptions = SCHOOL_LEVEL_OPTIONS.commis || [];
            } else if (profileType === 'chauffeur') {
                schoolLevelOptions = SCHOOL_LEVEL_OPTIONS.chauffeur || [];
            } else if (profileType === 'nettoyage') {
                schoolLevelOptions = SCHOOL_LEVEL_OPTIONS.nettoyage || [];
            }
        }
    }

    let calculatedDetailedAge: string | null = null;
    let ageError: string | null = null;
    if (data.birth_date) {
        const parts = data.birth_date.split('-');
        if (parts.length === 3 && parts[0].length === 4) {
            const birth = new Date(data.birth_date + 'T00:00:00');
            const refDateStr = selectedPos?.age_reference_date || '2026-01-01';
            const ref = new Date(refDateStr + 'T00:00:00');

            if (!isNaN(birth.getTime()) && !isNaN(ref.getTime()) && birth <= ref) {
                let years = ref.getFullYear() - birth.getFullYear();
                let months = ref.getMonth() - birth.getMonth();
                let days = ref.getDate() - birth.getDate();

                if (days < 0) {
                    months -= 1;
                    const prevMonthLastDay = new Date(ref.getFullYear(), ref.getMonth(), 0).getDate();
                    days += prevMonthLastDay;
                }
                if (months < 0) {
                    years -= 1;
                    months += 12;
                }

                calculatedDetailedAge = `${years} سنة و ${months} شهر و ${days} يوم`;

                if (selectedPos && (selectedPos.min_age || selectedPos.max_age)) {
                    const candidateAge = years;
                    const refFormatted = selectedPos.age_reference_date
                        ? new Date(selectedPos.age_reference_date).toLocaleDateString('fr-FR')
                        : '01/01/2026';

                    if (selectedPos.min_age && candidateAge < Number(selectedPos.min_age)) {
                        ageError = `تنبيه هام: سن المترشح (${calculatedDetailedAge}) أقل من السن الأدنى المسموح به لهذا الصنف (${selectedPos.min_age} سنة بتاريخ ${refFormatted}). يُرفض الملف تلقائياً.`;
                    } else if (selectedPos.max_age && candidateAge > Number(selectedPos.max_age)) {
                        ageError = `تنبيه هام: سن المترشح (${calculatedDetailedAge}) يتجاوز السن الأقصى المسموح به لهذا الصنف (${selectedPos.max_age} سنة بتاريخ ${refFormatted}). يُرفض الملف تلقائياً.`;
                    }
                }
            }
        }
    }

    let calculatedDetailedLicenseSeniority: string | null = null;
    let licenseError: string | null = null;
    if (selectedPos && (profileType === 'chauffeur' || selectedPos.has_driving_license) && data.driving_license_date) {
        const parts = data.driving_license_date.split('-');
        if (parts.length === 3 && parts[0].length === 4) {
            const licenseDate = new Date(data.driving_license_date + 'T00:00:00');
            const closingDateStr =
                deadlineDate.closingDate ||
                `${deadline.getFullYear()}-${String(deadline.getMonth() + 1).padStart(2, '0')}-${String(deadline.getDate()).padStart(2, '0')}`;
            const refDate = new Date(closingDateStr + 'T00:00:00');

            if (!isNaN(licenseDate.getTime()) && !isNaN(refDate.getTime()) && licenseDate <= refDate) {
                let years = refDate.getFullYear() - licenseDate.getFullYear();
                let months = refDate.getMonth() - licenseDate.getMonth();
                let days = refDate.getDate() - licenseDate.getDate();

                if (days < 0) {
                    months -= 1;
                    const prevMonthLastDay = new Date(refDate.getFullYear(), refDate.getMonth(), 0).getDate();
                    days += prevMonthLastDay;
                }
                if (months < 0) {
                    years -= 1;
                    months += 12;
                }

                calculatedDetailedLicenseSeniority = `${years} سنة و ${months} شهر و ${days} يوم`;
            }

            const minYears = selectedPos.driving_license_min_years != null ? Number(selectedPos.driving_license_min_years) : 0;
            if (minYears > 0 && !isNaN(licenseDate.getTime()) && !isNaN(refDate.getTime())) {
                const yearsAfter = new Date(licenseDate);
                yearsAfter.setFullYear(yearsAfter.getFullYear() + minYears);

                if (yearsAfter > refDate) {
                    const refFormatted = refDate.toLocaleDateString('fr-FR');
                    licenseError = `تنبيه هام: يجب أن يكون المترشح متحصلاً على رخصة السياقة منذ ${minYears} سنوات على الأقل بتاريخ غلق باب الترشحات (${refFormatted}). يُرفض الملف تلقائياً.`;
                }
            }
        }
    }

    let licenseExpiryError: string | null = null;
    if (selectedPos && (profileType === 'chauffeur' || selectedPos.has_driving_license) && data.driving_license_expiry_date && data.driving_license_date) {
        const expiryParts = data.driving_license_expiry_date.split('-');
        const issueParts = data.driving_license_date.split('-');
        if (expiryParts.length === 3 && expiryParts[0].length === 4 && issueParts.length === 3 && issueParts[0].length === 4) {
            const expiryDate = new Date(data.driving_license_expiry_date);
            const issueDate = new Date(data.driving_license_date);
            if (expiryDate <= issueDate) {
                licenseExpiryError = 'تاريخ انتهاء صلاحية رخصة السياقة يجب أن يكون بعد تاريخ الإصدار / الحصول على الرخصة.';
            }
        }
    }

    // Real-time score calculation
    let calculatedScore: number | null = null;
    let scoreError: string | null = null;
    const minScore = selectedPos?.min_score != null ? Number(selectedPos.min_score) : 0;

    if (data.position && selectedPos) {
        if (profileType === 'cadre' || profileType === 'technicien') {
            const bac = parseFloat(data.bac_average);
            const grad = parseFloat(data.grad_average);
            if (!isNaN(bac) && !isNaN(grad)) {
                const coeffBac = selectedPos.coeff_bac_btp != null
                    ? Number(selectedPos.coeff_bac_btp)
                    : (profileType === 'technicien' ? 0.4 : 0.6);
                const coeffGrad = selectedPos.coeff_grad_degree != null
                    ? Number(selectedPos.coeff_grad_degree)
                    : (profileType === 'technicien' ? 0.6 : 0.4);
                calculatedScore = Math.round((bac * coeffBac + grad * coeffGrad) * 1000) / 1000;
                if (minScore > 0 && calculatedScore < minScore) {
                    scoreError = `مجموع النقاط المحسوب (${calculatedScore.toFixed(2)}) أقل من الحد الأدنى المطلوب لقبول الترشح (${minScore.toFixed(2)}).`;
                }
            }
        }
    }

    return (

        <Form
            action="/apply"
            method="POST"
            onInvalidCapture={handleArabicInvalidCapture}
            onInputCapture={clearArabicInvalidCapture}
            onChangeCapture={clearArabicInvalidCapture}
            className="bg-white rounded-2xl shadow-xl overflow-hidden border border-gray-100 max-w-7xl mx-auto">
            {/* Header */}
            <div className="bg-gradient-to-l from-primary-800 to-primary-600 p-8 text-white text-center">
                <h1 className="text-3xl font-extrabold mb-2">{deadlineDate.contestName || 'استمارة ترشح للمشاركة في المناظرة الخارجية لانتداب إطارات بعنوان سنة 2025'}</h1>
                <p className="opacity-90 max-w-3xl mx-auto mb-4">الرجاء تعمير البيانات المطلوبة بكلّ دقة باللغة

                    العربية ثم المصادقة عليها.
                    ولا يمكن تعديلها بعد المصادقة.
                    وطباعتها وإرفاقها بملف الترشح.</p>

                <a
                    href="/reprint"
                    className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/30 backdrop-blur-sm text-sm font-bold transition-all shadow-sm"
                >
                    <span>🖨️ هل قمت بالتسجيل سابقاً وتريد طباعة استمارة الترشح؟ اضغط هنا</span>
                </a>
            </div>

            {/* Deadline Countdown Banner */}
            <div className={`p-4 border-b flex flex-col md:flex-row items-center justify-between gap-4 transition-colors ${timeLeft.isExpired ? 'bg-red-50 border-red-200' : 'bg-orange-50 border-orange-200'}`}>
                <div className="flex items-center gap-3">
                    <div className={`p-3 rounded-full ${timeLeft.isExpired ? 'bg-red-100 text-red-600' : 'bg-orange-100 text-orange-600'}`}>
                        {timeLeft.isExpired ? <AlertTriangle size={24} /> : <Clock size={24} />}
                    </div>
                    <div>
                        <p className={`text-sm font-bold ${timeLeft.isExpired ? 'text-red-800' : 'text-orange-800'}`}>
                            {timeLeft.isExpired ? 'انتهت فترة التسجيل' : 'تاريخ غلق باب الترشحات'}
                        </p>
                        <p className={`text-lg font-bold ${timeLeft.isExpired ? 'text-red-900' : 'text-orange-900'}`}>
                            {formatTunisianDate(deadline)}
                        </p>
                    </div>
                </div>

                {!timeLeft.isExpired && (
                    <div className="flex items-center gap-2" dir="ltr">
                        <div className="bg-white p-2 rounded-lg border border-orange-200 shadow-sm text-center min-w-[60px]">
                            <span className="block text-xl font-bold text-orange-600 leading-none">{timeLeft.days}</span>
                            <span className="text-[10px] text-gray-500 uppercase font-bold">يوم</span>
                        </div>
                        <span className="font-bold text-orange-300">:</span>
                        <div className="bg-white p-2 rounded-lg border border-orange-200 shadow-sm text-center min-w-[60px]">
                            <span className="block text-xl font-bold text-orange-600 leading-none">{timeLeft.hours}</span>
                            <span className="text-[10px] text-gray-500 uppercase font-bold">ساعة</span>
                        </div>
                        <span className="font-bold text-orange-300">:</span>
                        <div className="bg-white p-2 rounded-lg border border-orange-200 shadow-sm text-center min-w-[60px]">
                            <span className="block text-xl font-bold text-orange-600 leading-none">{timeLeft.minutes}</span>
                            <span className="text-[10px] text-gray-500 uppercase font-bold">دقيقة</span>
                        </div>
                        <span className="font-bold text-orange-300">:</span>
                        <div className="bg-white p-2 rounded-lg border border-orange-200 shadow-sm text-center min-w-[60px]">
                            <span className="block text-xl font-bold text-orange-600 leading-none">{timeLeft.seconds}</span>
                            <span className="text-[10px] text-gray-500 uppercase font-bold">ثانية</span>
                        </div>
                    </div>
                )}
            </div>


            <div className="p-6 md:p-10 space-y-12">

                {(Object.keys(serverErrors).length > 0 || ageError || scoreError || licenseError || licenseExpiryError) && (
                    <div className="mb-4 rounded-lg border-2 border-red-400 bg-red-50 p-4 text-red-800 font-bold shadow-sm">
                        <ul className="list-disc list-inside space-y-1">
                            {ageError && !serverErrors.birth_date && <li>{ageError}</li>}
                            {scoreError && !serverErrors.bac_average && !serverErrors.grade_9_average && !serverErrors.grade_6_average && <li>{scoreError}</li>}
                            {licenseError && !serverErrors.driving_license_date && <li>{licenseError}</li>}
                            {licenseExpiryError && !serverErrors.driving_license_expiry_date && <li>{licenseExpiryError}</li>}
                            {Object.entries(serverErrors).map(([key, error]) => (
                                <li key={key}>{error}</li>
                            ))}
                        </ul>
                    </div>
                )}

                {/* Section I: Selection of Position */}
                <section>
                    <SectionHeader number="I" title="اختيار رمز المناظرة والخطة المطلوبة" />
                    <div
                        data-has-error={serverErrors.position ? 'true' : undefined}
                        className={`p-6 rounded-xl border ${serverErrors.position ? 'bg-red-50 border-2 border-red-500 ring-2 ring-red-200' : 'bg-amber-50 border-amber-200'}`}
                    >
                        <label className={`block text-base font-bold mb-2 ${serverErrors.position ? 'text-red-700' : 'text-gray-800'}`}>
                            رمز المناظرة المزمع المشاركة فيها (الخطة المطلوبة) <span className="text-red-500">*</span>
                        </label>
                        <select
                            name="position"
                            data-label="رمز المناظرة"
                            value={data.position}
                            onChange={handleChange}
                            disabled={timeLeft.isExpired}
                            className={`w-full p-3 rounded-lg text-right text-lg font-bold outline-none focus:ring-2 ${serverErrors.position ? 'border-2 border-red-500 bg-white focus:ring-red-500' : 'border border-amber-300 bg-white focus:ring-amber-500'}`}
                            required
                        >
                            <option value="">-- اختر رمز المناظرة --</option>
                            {Array.isArray(positions) && positions.map((pos: any) => {
                                const code = typeof pos === 'object' ? pos.code : pos;
                                const paddedCode = /^\d+$/.test(String(code).trim()) ? String(code).trim().padStart(2, '0') : code;
                                const name = typeof pos === 'object' ? `${paddedCode} - ${pos.name} (${pos.specialty || pos.degree})` : paddedCode;
                                return (
                                    <option key={code} value={code}>
                                        {name}
                                    </option>
                                );
                            })}
                        </select>

                        {serverErrors.position && (
                            <div className="mt-2 flex items-start gap-1.5 text-xs text-red-600 font-bold">
                                <span aria-hidden="true">⚠️</span>
                                <span>{serverErrors.position}</span>
                            </div>
                        )}

                        {data.position && (
                            <div className="mt-3 p-3 bg-white rounded border border-amber-200 text-sm text-gray-700">
                                <strong>الخطة المختارة :</strong> {
                                    Array.isArray(positions) && positions.find((p: any) => (p.code || p) == data.position)?.name
                                } | <strong>رمز المناظرة :</strong> {/^\d+$/.test(String(data.position).trim()) ? String(data.position).trim().padStart(2, '0') : data.position}
                            </div>
                        )}
                    </div>
                </section>

                {/* Section II: Personal Info */}
                <section>
                    <SectionHeader number="II" title="الهوية والمعطيات الشخصية" />

                    <div className="grid grid-cols-1 md:grid-cols-12 gap-6">
                        {/* Row 1: Name & Gender */}
                        <div className="md:col-span-8">
                            <InputGroup
                                label="اسم ولقب المترشح"
                                name="name"
                                value={data.name}
                                onChange={handleChange}
                                required
                                placeholder="الاسم واللقب كما هو في بطاقة التعريف"
                                disabled={timeLeft.isExpired}
                                error={serverErrors.name}
                            />
                        </div>
                        <div className="md:col-span-4" data-has-error={serverErrors.gender ? 'true' : undefined}>
                            <label className={`text-sm font-bold flex items-center gap-2 mb-3 ${serverErrors.gender ? 'text-red-700' : 'text-gray-700'}`}>
                                الجنس <span className="text-red-500">*</span>
                            </label>
                            <div className="flex gap-4">
                                <label className={`flex-1 flex items-center justify-center gap-2 p-2.5 rounded-lg border cursor-pointer transition-all ${serverErrors.gender ? 'border-2 border-red-500 bg-red-50' : data.gender === 'ذكر' ? 'bg-blue-50 border-blue-500 text-blue-700' : 'border-gray-300 hover:bg-gray-50'}`}>
                                    <input
                                        type="radio"
                                        name="gender"
                                        value="ذكر"
                                        checked={data.gender === 'ذكر'}
                                        onChange={handleChange}
                                        className="w-4 h-4 accent-primary-600"
                                        disabled={timeLeft.isExpired}
                                    />
                                    <span>ذكر</span>
                                </label>
                                <label className={`flex-1 flex items-center justify-center gap-2 p-2.5 rounded-lg border cursor-pointer transition-all ${serverErrors.gender ? 'border-2 border-red-500 bg-red-50' : data.gender === 'انثى' ? 'bg-pink-50 border-pink-500 text-pink-700' : 'border-gray-300 hover:bg-gray-50'}`}>
                                    <input
                                        type="radio"
                                        name="gender"
                                        value="انثى"
                                        checked={data.gender === 'انثى'}
                                        onChange={handleChange}
                                        className="w-4 h-4 accent-pink-500"
                                        disabled={timeLeft.isExpired}
                                    />
                                    <span>أنثى</span>
                                </label>
                            </div>
                            {serverErrors.gender && (
                                <div className="mt-1.5 flex items-start gap-1.5 text-xs text-red-600 font-bold">
                                    <span aria-hidden="true">⚠️</span>
                                    <span>{serverErrors.gender}</span>
                                </div>
                            )}
                        </div>

                        {/* Row 2: Birth Info */}
                        <div className="md:col-span-6">
                            <InputGroup
                                label="تاريخ الولادة"
                                name="birth_date"
                                type="date"
                                value={data.birth_date}
                                onChange={handleChange}
                                required
                                disabled={timeLeft.isExpired}
                                error={ageError || serverErrors.birth_date || undefined}
                            />
                            {calculatedDetailedAge && (
                                <div className="mt-1.5 text-xs text-blue-700 bg-blue-50 border border-blue-200 rounded px-2.5 py-1 flex items-center justify-between">
                                    <span>العمر في تاريخ المرجع:</span>
                                    <span className="font-bold font-mono">{calculatedDetailedAge}</span>
                                </div>
                            )}
                        </div>

                        {/* Row 3: Address */}
                        <div className="md:col-span-12">
                            <div className="bg-gray-50 p-4 rounded-lg border border-gray-200 grid grid-cols-1 md:grid-cols-12 gap-4">
                                <div className="md:col-span-12">
                                    <h3 className="text-sm font-bold text-gray-700 mb-2">العنوان الشخصي الحالي</h3>
                                </div>
                                <div className="md:col-span-3">
                                    <SelectGroup
                                        label="الولاية"
                                        name="governorate"
                                        value={data.governorate}
                                        onChange={handleGovernorateChange}
                                        required
                                        options={TUNISIAN_GOVERNORATES.map(g => ({ value: g, label: g }))}
                                        disabled={timeLeft.isExpired}
                                        error={serverErrors.governorate}
                                    />
                                </div>
                                <div className="md:col-span-3">
                                    <SelectGroup
                                        label="المعتمدية"
                                        name="city"
                                        value={data.city}
                                        onChange={handleChange}
                                        required
                                        disabled={!data.governorate || timeLeft.isExpired}
                                        options={
                                            data.governorate && TUNISIAN_DELEGATIONS[data.governorate]
                                                ? TUNISIAN_DELEGATIONS[data.governorate].map(d => ({ value: d, label: d }))
                                                : []
                                        }
                                        placeholder={data.governorate ? '-- اختر المعتمدية --' : '-- اختر الولاية أولاً --'}
                                        error={serverErrors.city}
                                    />
                                </div>
                                <div className="md:col-span-4">
                                    <InputGroup
                                        label="العنوان (النهج / الحي)"
                                        name="address"
                                        value={data.address}
                                        onChange={handleChange}
                                        required
                                        placeholder="رقم المنزل، اسم النهج، الحي..."
                                        disabled={timeLeft.isExpired}
                                        error={serverErrors.address}
                                    />
                                </div>
                                <div className="md:col-span-2">
                                    <InputGroup
                                        label="الترقيم البريدي"
                                        name="postal_code"
                                        type="tel"
                                        digitsOnly={true}
                                        maxLength={4}
                                        value={data.postal_code}
                                        onChange={handleChange}
                                        required
                                        placeholder="XXXX"
                                        className="tracking-widest font-mono text-center"
                                        dir="ltr"
                                        disabled={timeLeft.isExpired}
                                        error={serverErrors.postal_code}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Row 4: ID Card */}
                        <div className="md:col-span-6">
                            <InputGroup
                                label="رقم بطاقة التعريف الوطنية"
                                name="cin"
                                type="tel"
                                digitsOnly={true}
                                maxLength={8}
                                value={data.cin}
                                onChange={handleChange}
                                required
                                placeholder="XXXXXXXX"
                                className="tracking-widest font-mono text-left"
                                dir="ltr"
                                disabled={timeLeft.isExpired}
                                error={serverErrors.cin}
                            />
                        </div>
                        <div className="md:col-span-6">
                            <InputGroup
                                label="تاريخ الإصدار"
                                name="cin_date"
                                type="date"
                                value={data.cin_date}
                                onChange={handleChange}
                                required
                                disabled={timeLeft.isExpired}
                                error={serverErrors.cin_date}
                            />
                        </div>

                        {/* Row 5: Contact */}
                        <div className="md:col-span-6">
                            <InputGroup
                                label="رقم الهاتف الجوال"
                                name="tel"
                                type="tel"
                                digitsOnly={true}
                                maxLength={8}
                                value={data.tel}
                                onChange={handleChange}
                                required
                                placeholder="XXXXXXXX"
                                className="tracking-widest text-left"
                                dir="ltr"
                                disabled={timeLeft.isExpired}
                                error={serverErrors.tel}
                            />
                        </div>
                        <div className="md:col-span-6">
                            <InputGroup
                                label="البريد الإلكتروني"
                                name="email"
                                type="email"
                                value={data.email}
                                onChange={handleChange}
                                required
                                placeholder="example@email.com"
                                className="text-left"
                                dir="ltr"
                                disabled={timeLeft.isExpired}
                                error={serverErrors.email}
                            />
                        </div>
                    </div>
                </section>

                {/* Section III: Education & Form Type Specifics */}
                <section>
                    <SectionHeader number="III" title="المستوى التعليمي والمعطيات الخاصة بالخطة" />

                    {!data.position ? (
                        <div className="p-6 bg-amber-50 border border-amber-200 rounded-xl text-center text-amber-800 font-bold">
                            الرجاء اختيار رمز المناظرة أعلاه أولاً لفتـح الحقول الخاصة بالخطة المطلوبـة.
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-12 gap-6">

                            {/* TYPE 1: CADRES */}
                            {profileType === 'cadre' && (
                                <>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="معدل البكالوريا"
                                            name="bac_average"
                                            type="text"
                                            decimalOnly={true}
                                            value={data.bac_average}
                                            onChange={handleChange}
                                            placeholder="--.--"
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.bac_average || scoreError || undefined}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="الشهادة العلمية"
                                            name="degree"
                                            value={data.degree}
                                            onChange={handleChange}
                                            required
                                            placeholder="الشهادة الوطنية لمهندس / الإجازة الوطنية / الأستاذية..."
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.degree}
                                        />
                                    </div>
                                    <div className="md:col-span-8">
                                        <InputGroup
                                            label="الاختصاص"
                                            name="specialty"
                                            value={data.specialty}
                                            onChange={handleChange}
                                            required
                                            placeholder="مثال: هندسة البرمجيات، مالية، إدارة الأعمال..."
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.specialty}
                                        />
                                    </div>
                                    <div className="md:col-span-4">
                                        <InputGroup
                                            label="سنة التخرج"
                                            name="graduation_year"
                                            type="tel"
                                            digitsOnly={true}
                                            maxLength={4}
                                            value={data.graduation_year}
                                            onChange={handleChange}
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.graduation_year}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="مؤسسة التعليم العالي"
                                            name="institution"
                                            value={data.institution}
                                            onChange={handleChange}
                                            placeholder="اسم الكلية أو المعهد العالي..."
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.institution}
                                        />
                                    </div>
                                    <div className="md:col-span-8">
                                        <InputGroup
                                            label="قرار المعادلة رقم (بالنسبة للشهادات المسلمة من قبل الجامعات الخاصة أو الأجنبية)"
                                            name="equivalence_decision"
                                            value={data.equivalence_decision}
                                            onChange={handleChange}
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.equivalence_decision}
                                        />
                                    </div>
                                    <div className="md:col-span-4">
                                        <InputGroup
                                            label="بتاريخ"
                                            name="equivalence_date"
                                            type="date"
                                            value={data.equivalence_date}
                                            onChange={handleChange}
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.equivalence_date}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="معدل سنة التخرج"
                                            name="grad_average"
                                            type="text"
                                            decimalOnly={true}
                                            value={data.grad_average}
                                            onChange={handleChange}
                                            placeholder="--.--"
                                            disabled={timeLeft.isExpired}
                                            required
                                            error={serverErrors.grad_average || scoreError || undefined}
                                        />
                                    </div>
                                </>
                            )}

                            {/* TYPE 2: TECHNICIEN SUPERIEUR */}
                            {profileType === 'technicien' && (
                                <>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="معدل الباكالوريا أو معدل سنة ختم التكوين بمؤهل التقني المهني"
                                            name="bac_average"
                                            type="number"
                                            step="0.01"
                                            min={0}
                                            max={20}
                                            value={data.bac_average}
                                            onChange={handleChange}
                                            placeholder="--.--"
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.bac_average || serverErrors.btp_average || scoreError || undefined}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="الشهادة العلمية"
                                            name="degree"
                                            value={data.degree || 'مؤهل التقني السامي'}
                                            onChange={handleChange}
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.degree}
                                        />
                                    </div>
                                    <div className="md:col-span-8">
                                        <InputGroup
                                            label="الاختصاص"
                                            name="specialty"
                                            value={data.specialty || 'مساعد مديرية'}
                                            onChange={handleChange}
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.specialty}
                                        />
                                    </div>
                                    <div className="md:col-span-4">
                                        <InputGroup
                                            label="سنة التخرج"
                                            name="graduation_year"
                                            type="number"
                                            min={1980}
                                            max={new Date().getFullYear()}
                                            value={data.graduation_year}
                                            onChange={handleChange}
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.graduation_year}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="مركز التكوين المهني"
                                            name="institution"
                                            value={data.institution}
                                            onChange={handleChange}
                                            placeholder="اسم مركز التكوين المهني..."
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.institution}
                                        />
                                    </div>
                                    <div className="md:col-span-8">
                                        <InputGroup
                                            label="قرار المعادلة رقم (بالنسبة للشهادات المسلمة من قبل المؤسسات الأجنبية)"
                                            name="equivalence_decision"
                                            value={data.equivalence_decision}
                                            onChange={handleChange}
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.equivalence_decision}
                                        />
                                    </div>
                                    <div className="md:col-span-4">
                                        <InputGroup
                                            label="بتاريخ"
                                            name="equivalence_date"
                                            type="date"
                                            value={data.equivalence_date}
                                            onChange={handleChange}
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.equivalence_date}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="معدل ختم التكوين بمؤهل التقني السامي"
                                            name="grad_average"
                                            type="number"
                                            step="0.01"
                                            min={0}
                                            max={20}
                                            value={data.grad_average}
                                            onChange={handleChange}
                                            placeholder="--.--"
                                            disabled={timeLeft.isExpired}
                                            required
                                            error={serverErrors.grad_average || scoreError || undefined}
                                        />
                                    </div>
                                </>
                            )}

                            {/* TYPE 3: COMMIS D'ADMINISTRATION */}
                            {profileType === 'commis' && (
                                <>
                                    <div className="md:col-span-8">
                                        <SelectGroup
                                            label="المستوى الدراسي"
                                            name="school_level"
                                            value={data.school_level}
                                            onChange={handleChange}
                                            required
                                            options={schoolLevelOptions}
                                            placeholder="-- اختر المستوى الدراسي المقبول --"
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.school_level}
                                        />
                                    </div>
                                    <div className="md:col-span-4">
                                        <InputGroup
                                            label="سنة الانقطاع عن الدراسة"
                                            name="end_school_year"
                                            type="tel"
                                            digitsOnly={true}
                                            maxLength={4}
                                            value={data.end_school_year}
                                            onChange={handleChange}
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.end_school_year}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="المؤسسة التعليمية"
                                            name="school_institution"
                                            value={data.school_institution}
                                            onChange={handleChange}
                                            placeholder="اسم المدرسة أو المعهد الثانوي..."
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.school_institution}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="معدل السنة التاسعة من التعليم الأساسي"
                                            name="grade_9_average"
                                            type="text"
                                            decimalOnly={true}
                                            value={data.grade_9_average}
                                            onChange={handleChange}
                                            required
                                            placeholder="--.--"
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.grade_9_average || serverErrors.bac_average || scoreError || undefined}
                                        />
                                    </div>
                                </>
                            )}

                            {/* TYPE 4: CHAUFFEUR */}
                            {profileType === 'chauffeur' && (
                                <>
                                    <div className="md:col-span-8">
                                        <SelectGroup
                                            label="المستوى الدراسي"
                                            name="school_level"
                                            value={data.school_level}
                                            onChange={handleChange}
                                            required
                                            options={schoolLevelOptions}
                                            placeholder="-- اختر المستوى الدراسي المقبول --"
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.school_level}
                                        />
                                    </div>
                                    <div className="md:col-span-4">
                                        <InputGroup
                                            label="سنة الانقطاع عن الدراسة"
                                            name="end_school_year"
                                            type="tel"
                                            digitsOnly={true}
                                            maxLength={4}
                                            value={data.end_school_year}
                                            onChange={handleChange}
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.end_school_year}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="المؤسسة التعليمية"
                                            name="school_institution"
                                            value={data.school_institution}
                                            onChange={handleChange}
                                            placeholder="اسم المدرسة أو المعهد الثانوي..."
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.school_institution}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="معدل السنة التاسعة من التعليم الأساسي"
                                            name="grade_9_average"
                                            type="text"
                                            decimalOnly={true}
                                            value={data.grade_9_average}
                                            onChange={handleChange}
                                            required
                                            placeholder="--.--"
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.grade_9_average || serverErrors.bac_average || scoreError || undefined}
                                        />
                                    </div>
                                </>
                            )}

                            {/* TYPE 5: NETTOYAGE */}
                            {profileType === 'nettoyage' && (
                                <>
                                    <div className="md:col-span-8">
                                        <SelectGroup
                                            label="المستوى الدراسي"
                                            name="school_level"
                                            value={data.school_level}
                                            onChange={handleChange}
                                            required
                                            options={schoolLevelOptions}
                                            placeholder="-- اختر المستوى الدراسي المقبول --"
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.school_level}
                                        />
                                    </div>
                                    <div className="md:col-span-4">
                                        <InputGroup
                                            label="سنة الانقطاع عن الدراسة"
                                            name="end_school_year"
                                            type="tel"
                                            digitsOnly={true}
                                            maxLength={4}
                                            value={data.end_school_year}
                                            onChange={handleChange}
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.end_school_year}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="المؤسسة التعليمية"
                                            name="school_institution"
                                            value={data.school_institution}
                                            onChange={handleChange}
                                            placeholder="اسم المدرسة الإبتدائية أو الإعدادية..."
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.school_institution}
                                        />
                                    </div>
                                    <div className="md:col-span-12">
                                        <InputGroup
                                            label="معدل السنة السادسة من التعليم الأساسي"
                                            name="grade_6_average"
                                            type="text"
                                            decimalOnly={true}
                                            value={data.grade_6_average}
                                            onChange={handleChange}
                                            required
                                            placeholder="--.--"
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.grade_6_average || serverErrors.bac_average || scoreError || undefined}
                                        />
                                    </div>
                                </>
                            )}

                            {/* DRIVING LICENSE - shown for any profile type when has_driving_license is enabled */}
                            {(selectedPos?.has_driving_license || profileType === 'chauffeur') && (
                                <>
                                    <div className={`md:col-span-6 p-4 rounded-lg border ${serverErrors.driving_license_category ? 'bg-red-50 border-red-400 ring-1 ring-red-200' : 'bg-blue-50 border-blue-200'}`}>
                                        <InputGroup
                                            label="رخصة السياقة"
                                            name="driving_license_category"
                                            value={data.driving_license_category || 'صنف ب (B)'}
                                            onChange={handleChange}
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={serverErrors.driving_license_category}
                                        />
                                    </div>
                                    <div className={`md:col-span-6 p-4 rounded-lg border ${(licenseError || serverErrors.driving_license_date) ? 'bg-red-50 border-red-400 ring-1 ring-red-200' : 'bg-blue-50 border-blue-200'}`}>
                                        <InputGroup
                                            label="تاريخ الإصدار / الحصول على الرخصة"
                                            name="driving_license_date"
                                            type="date"
                                            value={data.driving_license_date}
                                            onChange={handleChange}
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={licenseError || serverErrors.driving_license_date || undefined}
                                        />
                                        {calculatedDetailedLicenseSeniority && (
                                            <div className="mt-1.5 text-xs text-blue-700 bg-blue-50 border border-blue-200 rounded px-2.5 py-1 flex items-center justify-between">
                                                <span>أقدمية الرخصة في تاريخ غلق الترشحات:</span>
                                                <span className="font-bold font-mono">{calculatedDetailedLicenseSeniority}</span>
                                            </div>
                                        )}
                                    </div>
                                    <div className={`md:col-span-6 p-4 rounded-lg border ${(licenseExpiryError || serverErrors.driving_license_expiry_date) ? 'bg-red-50 border-red-400 ring-1 ring-red-200' : 'bg-blue-50 border-blue-200'}`}>
                                        <InputGroup
                                            label="تاريخ انتهاء صلاحية الرخصة"
                                            name="driving_license_expiry_date"
                                            type="date"
                                            value={data.driving_license_expiry_date}
                                            onChange={handleChange}
                                            required
                                            disabled={timeLeft.isExpired}
                                            error={licenseExpiryError || serverErrors.driving_license_expiry_date || undefined}
                                        />
                                    </div>
                                </>
                            )}

                        </div>
                    )}
                </section>
                <div className="md:col-span-12" data-has-error={serverErrors.agreement ? 'true' : undefined}>
                    <div className={`p-4 rounded-lg border flex items-center gap-3 ${serverErrors.agreement ? 'border-2 border-red-500 bg-red-50 ring-2 ring-red-200' : 'border-gray-200 bg-gray-50'}`}>
                        <input
                            type="checkbox"
                            name="agreement"
                            id="agreement"
                            checked={agreed}
                            onChange={(e) => {
                                setAgreed(e.target.checked);
                                setServerErrors((prev) => {
                                    if (!prev.agreement) return prev;
                                    const next = { ...prev };
                                    delete next.agreement;
                                    return next;
                                });
                            }}
                            disabled={timeLeft.isExpired}
                            className="w-5 h-5 accent-primary-600"
                        />
                        <label htmlFor="agreement" className={`text-sm font-bold cursor-pointer ${serverErrors.agreement ? 'text-red-700' : 'text-gray-700'}`}>
                            أشهد بصحة البيانات المذكورة أعلاه وأتحمل مسؤوليتي في حالة ثبوت عكس ذلك
                            <span className="text-red-500">*</span>
                        </label>
                    </div>
                    {serverErrors.agreement && (
                        <div className="mt-1.5 flex items-start gap-1.5 text-xs text-red-600 font-bold">
                            <span aria-hidden="true">⚠️</span>
                            <span>{serverErrors.agreement}</span>
                        </div>
                    )}
                </div>
                {/* Footer Actions */}
                <div className="pt-6 border-t border-gray-200 flex flex-col md:flex-row justify-between items-center gap-4">
                    <p className=" text-red-500 font-bold">
                        هام جدا: لا يمكن تحيين البيانات بعد تأكيد الترشح

                    </p>
                    <button
                        type="submit"
                        disabled={timeLeft.isExpired}
                        className={`
              flex items-center gap-2 px-8 py-3 rounded-lg cursor-pointer font-bold text-white shadow-lg
              transition-all duration-200 transform hover:-translate-y-1
              ${(timeLeft.isExpired) ? 'bg-gray-400 cursor-not-allowed hover:transform-none' : 'bg-primary-600 hover:bg-primary-700'}
            `}
                    >
                        {timeLeft.isExpired ? ('التسجيل مغلق') : (
                            <>
                                <span>تأكيد الترشح</span>
                                <Send size={18} className="rtl:rotate-180" />
                            </>
                        )}
                    </button>
                </div>
            </div>
        </Form>

    );
};
