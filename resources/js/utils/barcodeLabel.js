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
 * أعمدة أعرض وأطول للمسح، مع quiet zone بسيط وتوسيط بدون قص
 */
export function renderPrintBarcode(el, code) {
    if (!el || !code) return;
    try {
        clearSvg(el);
        JsBarcode(el, code, {
            format: 'CODE128',
            width: 1.6,
            height: 42,
            displayValue: false,
            margin: 6,
            marginTop: 0,
            marginBottom: 0,
        });
        el.removeAttribute('width');
        el.removeAttribute('height');
        el.setAttribute('preserveAspectRatio', 'xMidYMid meet');
        el.style.cssText = [
            'display:block',
            'width:34mm',
            'max-width:34mm',
            'height:auto',
            'max-height:12mm',
            'margin:0 auto',
        ].join(';');
    } catch (e) {
        console.error(e);
    }
}
