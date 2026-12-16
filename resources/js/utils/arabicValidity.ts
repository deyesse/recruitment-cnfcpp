import React from 'react';

type ValidatableElement = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;

function isValidatableElement(el: EventTarget | null): el is ValidatableElement {
    return (
        el instanceof HTMLInputElement ||
        el instanceof HTMLSelectElement ||
        el instanceof HTMLTextAreaElement
    );
}

export function handleArabicInvalidCapture(e: React.FormEvent<HTMLElement>): void {
    const target = e.target;
    if (!isValidatableElement(target)) {
        return;
    }

    target.setCustomValidity('');
    const v = target.validity;
    if (v.valid) {
        return;
    }

    const label = target.getAttribute('data-label')?.trim();
    const fieldName = label ? `«${label}»` : 'هذا الحقل';

    if (v.valueMissing) {
        if (target instanceof HTMLInputElement && target.type === 'checkbox') {
            target.setCustomValidity('يرجى التأشير على هذا الخيار للمتابعة.');
        } else if (target instanceof HTMLSelectElement) {
            target.setCustomValidity(`يرجى اختيار قيمة لـ ${fieldName}.`);
        } else {
            target.setCustomValidity(`يرجى تعمير ${fieldName}.`);
        }
        return;
    }

    if (v.typeMismatch && target instanceof HTMLInputElement && target.type === 'email') {
        target.setCustomValidity('يرجى إدخال عنوان بريد إلكتروني صحيح.');
        return;
    }

    if (v.rangeUnderflow && target instanceof HTMLInputElement && target.min !== '') {
        target.setCustomValidity(`يجب أن تكون قيمة ${fieldName} أكبر من أو تساوي ${target.min}.`);
        return;
    }

    if (v.rangeOverflow && target instanceof HTMLInputElement && target.max !== '') {
        target.setCustomValidity(`يجب أن تكون قيمة ${fieldName} أقل من أو تساوي ${target.max}.`);
        return;
    }

    if (v.tooShort && target instanceof HTMLInputElement) {
        target.setCustomValidity(`عدد الأحرف في ${fieldName} أقل من الحد الأدنى المطلوب (${target.minLength}).`);
        return;
    }

    if (v.tooLong && target instanceof HTMLInputElement) {
        target.setCustomValidity(`عدد الأحرف في ${fieldName} يتجاوز الحد الأقصى المسموح به (${target.maxLength}).`);
        return;
    }

    if (v.stepMismatch || v.badInput || v.patternMismatch) {
        target.setCustomValidity(`القيمة المدخلة في ${fieldName} غير صالحة.`);
        return;
    }

    target.setCustomValidity(`يرجى التثبت من صحة ${fieldName}.`);
}

export function clearArabicInvalidCapture(e: React.FormEvent<HTMLElement>): void {
    const target = e.target;
    if (isValidatableElement(target)) {
        target.setCustomValidity('');
    }
}
