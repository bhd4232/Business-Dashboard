/* global chrome */
(() => {
    const MEDIA_HOSTS = ['alicdn.com', 'alibaba.com', '1688.com', 'taobao.com', 'tbcdn.cn', '126.net', 'media-amazon.com', 'ssl-images-amazon.com', 'images-amazon.com'];
    const AMAZON_HOSTS = ['amazon.com', 'amazon.ae', 'amazon.co.uk', 'amazon.de', 'amazon.in'];

    const text = (value) => (value || '').replace(/\s+/g, ' ').trim();

    function isAmazon() {
        const host = location.hostname.toLowerCase();

        return AMAZON_HOSTS.some((domain) => host === domain || host.endsWith(`.${domain}`));
    }

    function siteSource() {
        if (location.hostname.toLowerCase().endsWith('1688.com')) return '1688';
        if (isAmazon()) return 'amazon';

        return 'alibaba';
    }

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
            document.querySelector('#productTitle')?.innerText
            || jsonLdProduct()?.name
            || meta('og:title')
            || document.querySelector('h1')?.innerText
            || document.title
        ).slice(0, 500);
    }

    function description() {
        if (isAmazon()) {
            const parts = ['#productDescription', '#feature-bullets']
                .map((selector) => document.querySelector(selector)?.innerText || '')
                .filter(Boolean);

            if (parts.length > 0) {
                return text(parts.join('\n\n')).slice(0, 20000);
            }
        }

        const fromLd = text(jsonLdProduct()?.description);
        if (fromLd) return fromLd.slice(0, 20000);

        const fromMeta = text(meta('og:description') || meta('description'));
        if (fromMeta) return fromMeta.slice(0, 20000);

        const detail = document.querySelector('[class*="detail"], [class*="overview"], [class*="description"]');
        return text(detail?.innerText || '').slice(0, 20000);
    }

    function moneyNumber(value) {
        const raw = text(value).replace(/[^\d.,]/g, '');

        if (!raw) return null;

        let normalized = raw;

        if (raw.includes(',') && raw.includes('.')) {
            normalized = raw.lastIndexOf(',') > raw.lastIndexOf('.')
                ? raw.replace(/\./g, '').replace(',', '.')
                : raw.replace(/,/g, '');
        } else if (raw.includes(',')) {
            normalized = /,\d{2}$/.test(raw) ? raw.replace(',', '.') : raw.replace(/,/g, '');
        }

        const parsed = parseFloat(normalized);

        return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
    }

    function price() {
        if (isAmazon()) {
            for (const selector of ['.a-price .a-offscreen', '#corePrice_feature_div .a-offscreen', '#priceblock_ourprice', '#priceblock_dealprice', '#price_inside_buybox']) {
                const parsed = moneyNumber(document.querySelector(selector)?.textContent || '');

                if (parsed) return parsed;
            }
        }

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
        if (isAmazon()) {
            const host = location.hostname.toLowerCase();
            if (host.endsWith('amazon.ae')) return 'AED';
            if (host.endsWith('amazon.co.uk')) return 'GBP';
            if (host.endsWith('amazon.de')) return 'EUR';
            if (host.endsWith('amazon.in')) return 'INR';
            return 'USD';
        }

        const body = `${jsonLdProduct()?.offers?.priceCurrency || ''} ${meta('product:price:currency') || ''} ${document.body.innerText.slice(0, 4000)}`;
        if (/CNY|¥|￥/.test(body)) return 'CNY';
        return 'USD';
    }

    function moq() {
        if (isAmazon()) return 1;

        const body = text(document.body.innerText).slice(0, 12000);
        const match = body.match(/(?:minimum order|min\.?\s*order|MOQ)[^0-9]{0,20}([0-9,]+)/i)
            || body.match(/([0-9,]+)\s*(?:pieces|pcs|units)\s*(?:minimum|min\.?\s*order)/i);
        const value = parseInt((match?.[1] || '').replace(/,/g, ''), 10);
        return Number.isFinite(value) && value > 0 ? value : 1;
    }

    function amazonHighRes(url) {
        return absolute(url).replace(/\._[^/.]+_\.(jpg|jpeg|png|webp)$/i, '._SL1500_.$1');
    }

    function images() {
        const found = [];
        const add = (url) => {
            const full = absolute(url);
            if (full && allowed(full) && !full.startsWith('data:') && !found.includes(full)) found.push(full);
        };

        if (isAmazon()) {
            const landing = document.querySelector('#landingImage');
            add(landing?.getAttribute('data-old-hires') || landing?.getAttribute('src'));

            try {
                const dynamic = JSON.parse(landing?.getAttribute('data-a-dynamic-image') || '{}');
                Object.keys(dynamic).slice(0, 12).forEach(add);
            } catch {
                // Amazon sometimes ships an empty or malformed map.
            }

            document.querySelectorAll('#altImages img').forEach((img) => add(amazonHighRes(img.getAttribute('src') || '')));
        }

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
        document.querySelectorAll('video, video source, [data-video-url], [data-video-src], a[href]').forEach((node) => {
            if (found.length >= 8) return;
            add(node.currentSrc || node.src || node.getAttribute('data-src') || node.getAttribute('data-video-url') || node.getAttribute('data-video-src') || node.href);
        });

        return found.slice(0, 8);
    }

    function combineGroups(groups) {
        const capped = groups.slice(0, 2);
        if (capped.length === 0) return [];

        let combinations = [{}];
        const usedNames = new Set();

        capped.forEach((group, groupIndex) => {
            const base = group.name || `Option ${groupIndex + 1}`;
            let key = base;
            let suffix = 2;
            while (usedNames.has(key)) key = `${base} ${suffix++}`;
            usedNames.add(key);

            combinations = combinations.flatMap((combination) => group.values.map((value) => ({ ...combination, [key]: value })));
        });

        return combinations.slice(0, 50).map((options) => ({ options, price: price(), moq: 1 }));
    }

    function amazonVariants() {
        const bad = /^(select|choose|please|see options|add to cart|buy now|quantity|qty|price)\b/i;
        const money = /(?:US?\s*\$|USD|GBP|EUR|AED|INR|\$|£|€|¥|￥|CNY)\s*[0-9]/i;
        const groups = [];
        const seen = new Set();
        const labelFrom = (container) => {
            const label = text(container.querySelector('label, .a-form-label, [class*="label" i]')?.innerText || '').replace(/[:：]+$/, '').trim();
            if (label && label.length <= 40) return label;

            const id = (container.id || '').toLowerCase();
            for (const [part, name] of Object.entries({ color: 'Color', size: 'Size', style: 'Style', configuration: 'Configuration', pattern: 'Pattern' })) {
                if (id.includes(part)) return name;
            }

            return '';
        };
        const add = (name, values) => {
            const clean = [...new Set(values.filter((value) => value && value.length <= 40 && !bad.test(value) && !money.test(value)))].slice(0, 12);
            if (clean.length < 2 || seen.has(clean.join('|'))) return;
            seen.add(clean.join('|'));
            groups.push({ name, values: clean });
        };

        document.querySelectorAll('#twister [id^="variation_"]').forEach((container) => {
            const values = [];
            container.querySelectorAll('li, option, .a-button-toggle, [role="option"]').forEach((node) => {
                const value = text(node.getAttribute('title') || node.getAttribute('aria-label') || node.innerText || node.textContent || '');
                if (value && !values.includes(value)) values.push(value);
            });
            add(labelFrom(container), values);
        });

        document.querySelectorAll('select[id^="native_dropdown"], #twister select').forEach((select) => {
            add(labelFrom(select), [...select.options].map((option) => text(option.textContent)));
        });

        return combineGroups(groups);
    }

    /**
     * Best-effort variation capture. Alibaba/1688 change their markup often;
     * the review panel previews the result and lets the owner import a
     * simple product when the guessed options are wrong.
     */
    function variants() {
        if (isAmazon()) return amazonVariants();

        const BAD_OPTION = /^(select|choose|please|add to cart|buy now|start order|contact supplier|chat now|view|more|details?|share|favorite|compare|quantity|qty|moq|price)\b/i;
        const MONEY = /(?:US?\s*\$|USD|\$|¥|￥|CNY|৳|BDT)\s*[0-9]|[0-9]+(?:\.[0-9]{1,2})?\s*(?:pieces|pcs|units|sets|boxes|cartons|bags)\b/i;
        const GROUP_LABELS = {
            '颜色': 'Color', '顏色': 'Color', '色彩': 'Color',
            '尺寸': 'Size', '大小': 'Size',
            '规格': 'Specification', '規格': 'Specification',
            '型号': 'Model', '型號': 'Model',
            '材质': 'Material', '材質': 'Material',
            '款式': 'Style', '风格': 'Style', '風格': 'Style',
        };
        const nodeText = (node) => text((node.innerText || node.textContent || ''));
        const optionLabel = (node) => text(
            node.getAttribute('title')
            || node.getAttribute('aria-label')
            || node.getAttribute('data-value')
            || node.getAttribute('data-name')
            || node.getAttribute('alt')
            || node.innerText
            || node.textContent
            || ''
        );
        const groupLabel = (container, options) => {
            const own = text(container.getAttribute('data-name') || container.getAttribute('aria-label') || container.getAttribute('title'));
            if (own && own.length <= 40 && !MONEY.test(own)) return GROUP_LABELS[own] || own;

            for (const node of container.querySelectorAll('[class*="title" i], [class*="name" i], [class*="label" i], legend, dt, h3, h4, h5, strong')) {
                const value = nodeText(node).replace(/[:：]+$/, '').trim();
                if (!value || value.length > 40 || MONEY.test(value) || BAD_OPTION.test(value)) continue;
                if (options.includes(value)) continue;
                return GROUP_LABELS[value] || value;
            }

            return '';
        };

        const groups = [];
        const seenValues = new Set();

        document.querySelectorAll('[class*="sku" i], [class*="attribute" i], [class*="prop" i], [class*="spec" i]').forEach((container) => {
            const options = [];
            container.querySelectorAll('[role="option"], [class*="sku-item" i], [class*="prop-value" i], [class*="attr-value" i], [class*="attribute-value" i], [class*="value-item" i], [class*="option" i], li, button, label, a[title]').forEach((node) => {
                if (options.length >= 12) return;

                const value = optionLabel(node);
                if (!value || value.length > 40 || BAD_OPTION.test(value) || MONEY.test(value)) return;
                if (!options.includes(value)) options.push(value);
            });

            if (options.length < 2 || seenValues.has(options.join('|'))) return;

            seenValues.add(options.join('|'));
            groups.push({ name: groupLabel(container, options), values: options });
        });

        return combineGroups(groups);
    }

    function extract() {
        return {
            source: siteSource(),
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
