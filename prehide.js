(function axoctWordPressPrehide(config) {
    // A moved or delayed script must never hide content after the body has begun.
    if (document.readyState !== 'loading' || document.body || document.getElementById('axoct-site-tag-js') ||
        window.__vtZonesPrehide || Date.now() >= config.expires_at) return;
    if (config.strategy === 'cookie' && !/(?:^|;\s*)vt_seg=/.test(document.cookie)) return;

    // Avoid hiding known ad slots or the zones that contain them.
    if (!window.CSS?.supports('selector(:has(*))')) return;
    const ads = ':is(.adthrive-ad,[id^="AdThrive_"],.mv-ad-box,.mediavine-ad,[id^="mediavine-"])';
    const style = document.createElement('style');
    style.id = 'vt-zones-prehide';
    document.head.appendChild(style);
    try {
        // Scope the rules to descendants, so a selector can never hide the page itself.
        for (const selector of config.selectors) {
            document.querySelector(selector);
            style.sheet.insertRule(`body :is(${selector}):not(${ads},${ads} *):not(:has(${ads})){opacity:0!important;transition:none!important;pointer-events:none!important}`);
        }
    } catch {
        style.remove();
        return;
    }

    const handle = {
        selectors: config.selectors,
        zones_hash: config.zones_hash,
        reveal(_zone, element) {
            if (!element?.style || handle.reason) return;
            element.style.setProperty('opacity', '1', 'important');
            element.style.setProperty('pointer-events', 'auto', 'important');
        },
        revealAll(reason) {
            style.remove();
            if (!handle.reason) {
                handle.reason = reason;
                handle.revealed_at = Date.now();
            }
        },
    };
    window.__vtZonesPrehide = handle;
    setTimeout(() => handle.revealAll('safety'), config.max_hide_ms);
})
