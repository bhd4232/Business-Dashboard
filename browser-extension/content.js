/* global chrome */
(() => {
    const MEDIA_HOSTS = ['alicdn.com', 'alibaba.com', '1688.com', 'taobao.com', 'tbcdn.cn', '126.net'];

    const text = (value) => (value || '').replace(/\s+/g, ' ').trim();

    function absolute(url) {
        if (!url) return '';
        if (url.startsWith('//')) return `https:${url}`;
        try {
            return new URL(url, location.href).href;
        } catch {
            return '';
        }
    }

    function allowed(url) {
        try {
            const host = new URL(absolute(url)).hostname.toLowerCase();
            return MEDIA_HOSTS.some((domain) => host === domain || host.endsWith(`.${domain}`));
        } catch {
            return false;
        }
    }

    function meta(name) {
        return document.querySelector(`meta[property="${name}"], meta[name="${name}"]`)?.content || '';
    }

    function jsonLdProduct() {
        for (const node of document.querySelectorAll('script[type="application/ld+json"]')) {
            try {
                const parsed = JSON.parse(node.textContent || '');
                const candidates = Array.isArray(parsed) ? parsed : [parsed, ...(parsed['@graph'] || [])];
                const product = candidates.find((item) => item && (item['@type'] === 'Product' || (Array.isArray(item['@type']) && item['@type'].includes('Product'))));
                if (product) return product;
            } catch {
                // A broken block does not stop the others.
            }
        }
        return null;
    }

    function title() {
        return text(
            jsonLdProduct()?.name
            || meta('og:title')
            || document.querySelector('h1')?.innerText
            || document.title
        ).slice(0, 500);
    }

    function description() {
        const fromLd = text(jsonLdProduct()?.description);
        if (fromLd) return fromLd.slice(0, 20000);

        const fromMeta = text(meta('og:description') || meta('description'));
        if (fromMeta) return fromMeta.slice(0, 20000);

        const detail = document.querySelector('[class*="detail"], [class*="overview"], [class*="description"]');
        return text(detail?.innerText || '').slice(0, 20000);
    }

    function price() {
        const offers = jsonLdProduct()?.offers;
        const offer = Array.isArray(offers) ? offers[0] : offers;
        const fromOffer = parseFloat(offer?.price || offer?.lowPrice || '');
        if (Number.isFinite(fromOffer) && fromOffer > 0) return fromOffer;

        const fromMeta = parseFloat(meta('product:price:amount') || meta('og:price:amount') || '');
        if (Number.isFinite(fromMeta) && fromMeta > 0) return fromMeta;

        const body = text(document.body.innerText).slice(0, 12000);
        const match = body.match(/(?:US\s*\$|USD|\$|¥|￥|CNY)\s*([0-9]+(?:\.[0-9]{1,2})?)/i);
        const parsed = parseFloat(match?.[1] || '');

        return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
    }

    function currency() {
        const body = `${jsonLdProduct()?.offers?.priceCurrency || ''} ${meta('product:price:currency') || ''} ${document.body.innerText.slice(0, 4000)}`;
        if (/CNY|¥|￥/.test(body)) return 'CNY';
        return 'USD';
    }

    function moq() {
        const body = text(document.body.innerText).slice(0, 12000);
        const match = body.match(/(?:minimum order|min\.?\s*order|MOQ)[^0-9]{0,20}([0-9,]+)/i)
            || body.match(/([0-9,]+)\s*(?:pieces|pcs|units)\s*(?:minimum|min\.?\s*order)/i);
        const value = parseInt((match?.[1] || '').replace(/,/g, ''), 10);
        return Number.isFinite(value) && value > 0 ? value : 1;
    }

    function images() {
        const found = [];
        const add = (url) => {
            const full = absolute(url);
            if (full && allowed(full) && !full.startsWith('data:') && !found.includes(full)) found.push(full);
        };

        const ldImage = jsonLdProduct()?.image;
        (Array.isArray(ldImage) ? ldImage : [ldImage]).forEach(add);
        add(meta('og:image'));

        document.querySelectorAll('img').forEach((img) => {
            if (found.length >= 15) return;
            add(img.currentSrc || img.src || img.getAttribute('data-src'));
        });

        return found.slice(0, 15);
    }

    function videos() {
        const found = [];
        const add = (url) => {
            const full = absolute(url);
            if (full && allowed(full) && /\.(mp4|webm|mov|m3u8)(\?|$)/i.test(full) && !found.includes(full)) found.push(full);
        };

        add(meta('og:video') || meta('og:video:url'));
        document.querySelectorAll('video, video source, a[href]').forEach((node) => {
            if (found.length >= 8) return;
            add(node.currentSrc || node.src || node.getAttribute('data-src') || node.href);
        });

        return found.slice(0, 8);
    }

    /**
     * Best-effort variation capture. Alibaba/1688 change their markup often;
     * the review panel still lets the owner edit the product before import.
     */
    function variants() {
        const groups = [];

        document.querySelectorAll('[class*="sku" i], [class*="attribute" i]').forEach((container) => {
            const options = [...container.querySelectorAll('[role="option"], li, button, [class*="item" i]')]
                .map((node) => text(node.innerText))
                .filter((value) => value && value.length <= 40);

            const unique = [...new Set(options)];
            if (unique.length > 1 && unique.length <= 12) {
                groups.push(unique);
            }
        });

        const capped = groups.slice(0, 2);
        if (capped.length === 0) return [];

        let combinations = [{}];

        capped.forEach((values, groupIndex) => {
            const key = groupIndex === 0 ? 'Option 1' : 'Option 2';
            combinations = combinations.flatMap((combination) => values.map((value) => ({ ...combination, [key]: value })));
        });

        return combinations.slice(0, 50).map((options) => ({ options, price: price(), moq: 1 }));
    }

    function extract() {
        const is1688 = location.hostname.endsWith('1688.com');

        return {
            source: is1688 ? '1688' : 'alibaba',
            source_url: location.href,
            title: title(),
            items: [{
                title: title(),
                price: price(),
                currency: currency(),
                moq: moq(),
                description: description(),
                images: images(),
                videos: videos(),
                variants: variants(),
            }],
        };
    }

    chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
        if (message.type === 'extract') {
            try {
                sendResponse({ ok: true, payload: extract() });
            } catch (error) {
                sendResponse({ ok: false, error: error.message || String(error) });
            }
        }
        return true;
    });
})();
