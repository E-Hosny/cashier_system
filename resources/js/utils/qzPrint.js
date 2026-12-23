let qzLoadPromise = null;
let connectPromise = null;
let securityConfigured = false;

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function loadQzScript() {
    if (typeof window !== 'undefined' && window.qz) {
        return Promise.resolve(window.qz);
    }

    if (qzLoadPromise) {
        return qzLoadPromise;
    }

    qzLoadPromise = new Promise((resolve, reject) => {
        const existing = document.querySelector('script[data-qz-tray]');
        if (existing) {
            existing.addEventListener('load', () => (window.qz ? resolve(window.qz) : reject(new Error('QZ Tray failed'))));
            existing.addEventListener('error', () => reject(new Error('Failed to load QZ Tray')));
            return;
        }

        const script = document.createElement('script');
        script.src = '/js/qz-tray.js';
        script.dataset.qzTray = '1';
        script.onload = () => {
            if (window.qz) {
                resolve(window.qz);
            } else {
                reject(new Error('مكتبة QZ Tray غير متوفرة.'));
            }
        };
        script.onerror = () => reject(new Error('تعذر تحميل مكتبة QZ Tray.'));
        document.head.appendChild(script);
    });

    return qzLoadPromise;
}

async function getQz() {
    return loadQzScript();
}

async function setupQzSecurity(qz) {
    if (securityConfigured) {
        return;
    }

    qz.security.setSignatureAlgorithm('SHA512');

    qz.security.setCertificatePromise((resolve, reject) => {
        fetch('/qz/certificate', {
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { Accept: 'text/plain' },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('تعذر تحميل شهادة QZ. نفّذ: php artisan qz:generate-keys');
                }
                return response.text();
            })
            .then(resolve)
            .catch(reject);
    });

    qz.security.setSignaturePromise((toSign) => (resolve, reject) => {
        fetch('/qz/sign', {
            method: 'POST',
            cache: 'no-store',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'text/plain',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ request: toSign }),
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('تعذر توقيع طلب QZ.');
                }
                return response.text();
            })
            .then(resolve)
            .catch(reject);
    });

    securityConfigured = true;
}

export async function ensureQzConnected() {
    const qz = await getQz();

    await setupQzSecurity(qz);

    if (qz.websocket.isActive()) {
        return qz;
    }

    if (!connectPromise) {
        connectPromise = qz.websocket.connect().finally(() => {
            connectPromise = null;
        });
    }

    await connectPromise;

    return qz;
}

export async function listQzPrinters() {
    const qz = await ensureQzConnected();
    return qz.printers.find();
}

export async function fetchInvoiceHtml(orderId, copy = 'customer') {
    const url = `/invoice-html/${orderId}?copy=${encodeURIComponent(copy)}&qz=1`;
    const response = await fetch(url, {
        headers: { Accept: 'text/html' },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new Error('تعذر تحميل محتوى الفاتورة للطباعة.');
    }

    return response.text();
}

function isEmptyStaffCopy(html) {
    return /<meta\s+name=["']qz-empty["']\s+content=["']1["']/i.test(html);
}

// عرض الفاتورة بالـ CSS px تقريباً مثل ورق 80mm في طباعة المتصفح
const RECEIPT_CSS_WIDTH = 300;
const RECEIPT_RENDER_SCALE = 2;

function waitForIframeAssets(doc) {
    const images = Array.from(doc.images || []);
    const imagePromises = images.map((img) => (img.complete
        ? Promise.resolve()
        : new Promise((resolve) => {
            img.addEventListener('load', resolve, { once: true });
            img.addEventListener('error', resolve, { once: true });
        })));
    const fontsReady = doc.fonts?.ready ? doc.fonts.ready.catch(() => {}) : Promise.resolve();

    return Promise.all([...imagePromises, fontsReady]);
}

/**
 * QZ Tray يرسم HTML بمحرّك Java الذي لا يوصّل الحروف العربية على بعض الأجهزة،
 * لذلك نرسم الفاتورة بالمتصفح (تشكيل عربي صحيح) ونرسلها كصورة.
 */
async function renderHtmlToPngBase64(html) {
    const { default: html2canvas } = await import('html2canvas');

    const iframe = document.createElement('iframe');
    iframe.setAttribute('aria-hidden', 'true');
    iframe.style.cssText = `position:fixed;left:-10000px;top:0;width:${RECEIPT_CSS_WIDTH}px;height:10px;border:0;visibility:hidden;`;
    document.body.appendChild(iframe);

    try {
        const loaded = new Promise((resolve) => {
            iframe.onload = resolve;
        });
        iframe.srcdoc = html;
        await loaded;

        const doc = iframe.contentDocument;
        if (!doc?.body) {
            throw new Error('تعذر تجهيز الفاتورة للطباعة.');
        }

        await waitForIframeAssets(doc);

        const height = Math.max(doc.documentElement.scrollHeight, doc.body.scrollHeight);
        iframe.style.height = `${height}px`;

        const canvas = await html2canvas(doc.documentElement, {
            backgroundColor: '#ffffff',
            scale: RECEIPT_RENDER_SCALE,
            width: RECEIPT_CSS_WIDTH,
            height,
            windowWidth: RECEIPT_CSS_WIDTH,
            windowHeight: height,
            useCORS: true,
            logging: false,
        });

        return canvas.toDataURL('image/png').split(',')[1];
    } finally {
        iframe.remove();
    }
}

export async function printHtmlToPrinter(printerName, html) {
    if (!printerName) {
        throw new Error('اسم الطابعة غير محدد.');
    }

    const qz = await ensureQzConnected();

    let imageBase64 = null;
    try {
        imageBase64 = await renderHtmlToPngBase64(html);
    } catch (error) {
        console.warn('Receipt image render failed, sending HTML to QZ instead:', error);
    }

    if (imageBase64) {
        const config = qz.configs.create(printerName, {
            scaleContent: true,
            colorType: 'blackwhite',
        });

        return qz.print(config, [{
            type: 'pixel',
            format: 'image',
            flavor: 'base64',
            data: imageBase64,
        }]);
    }

    const config = qz.configs.create(printerName, {
        scaleContent: true,
    });

    return qz.print(config, [{
        type: 'html',
        format: 'plain',
        data: html,
    }]);
}

/**
 * @param {number|string} orderId
 * @param {{ mode: string, customer_printer: string|null, staff_printer: string|null }} settings
 */
export async function printInvoiceViaQz(orderId, settings) {
    if (settings.mode === 'dual' && settings.staff_printer) {
        const customerHtml = await fetchInvoiceHtml(orderId, 'customer');
        await printHtmlToPrinter(settings.customer_printer, customerHtml);

        const staffHtml = await fetchInvoiceHtml(orderId, 'staff');
        // لا تُرسل أمر طباعة لطابعة العامل إذا لم تكن هناك عناصر ضمن فئاتها
        if (!isEmptyStaffCopy(staffHtml)) {
            await printHtmlToPrinter(settings.staff_printer, staffHtml);
        }
    } else {
        const html = await fetchInvoiceHtml(orderId, 'customer');
        await printHtmlToPrinter(settings.customer_printer, html);
    }
}

export function isQzPrintConfigured(settings) {
    return settings?.method === 'qz' && !!settings?.customer_printer;
}
