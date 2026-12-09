import JsBarcode from 'jsbarcode';

/** مقاس الاستيكر الفعلي: عرض × ارتفاع */
export const STICKER_WIDTH_MM = 38;
export const STICKER_HEIGHT_MM = 25;

function clearSvg(el) {
    while (el?.firstChild) {
        el.removeChild(el.firstChild);
    }
}

/** معاينة على الشاشة — واضحة للعين */
export function renderPreviewBarcode(el, code) {
    if (!el || !code) return;
    try {
        clearSvg(el);
        JsBarcode(el, code, {
            format: 'CODE128',
            width: 2,
            height: 72,
            displayValue: false,
            margin: 8,
        });
    } catch (e) {
        console.error(e);
    }
}

/**
 * باركود للطباعة على استيكر 38×25mm
 * يُرسم بعرض ثابت ومتماثل (quiet zone على الجانبين) ثم يُوسَّط بـ CSS
 */
export function renderPrintBarcode(el, code) {
    if (!el || !code) return;
    try {
        clearSvg(el);
        JsBarcode(el, code, {
            format: 'CODE128',
            width: 1.2,
            height: 26,
            displayValue: false,
            margin: 8,
            marginTop: 0,
            marginBottom: 0,
        });
        el.removeAttribute('width');
        el.removeAttribute('height');
        el.setAttribute('preserveAspectRatio', 'xMidYMid meet');
        el.style.cssText = [
            'display:block',
            'width:30mm',
            'max-width:30mm',
            'height:auto',
            'max-height:8mm',
            'margin:0 auto',
        ].join(';');
    } catch (e) {
        console.error(e);
    }
}
