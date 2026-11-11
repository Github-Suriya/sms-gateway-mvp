// Read-only partial updates: filters, compose inputs and revealed content are never replaced.
export function startLiveUpdates() {
    const controls = document.querySelector('[data-live-controls]');
    if (!controls) return;
    const label = controls.querySelector('[data-live-label]');
    const toggle = controls.querySelector('[data-live-toggle]');
    const manual = controls.querySelector('[data-live-refresh]');
    const regions = new Map([...document.querySelectorAll('[data-live-region]')].map(el => [el.dataset.liveRegion, el]));
    let enabled = true, stopped = false, sessionEnded = false, pending = false, timer, controller, failures = 0;
    try { enabled = sessionStorage.getItem('relay-live-paused') !== 'true'; } catch { /* Storage may be unavailable. */ }
    function updateControls() {
        toggle.textContent = enabled ? 'Pause updates' : 'Resume updates';
        toggle.setAttribute('aria-pressed', String(enabled));
        controls.classList.toggle('is-paused', !enabled);
        if (!enabled) label.textContent = 'Automatic updates paused';
    }
    function schedule() {
        clearTimeout(timer);
        if (enabled && !stopped && !document.hidden) timer = setTimeout(refresh, Math.min(60000, 5000 * 2 ** failures));
    }
    async function refresh() {
        clearTimeout(timer);
        if (pending || document.hidden || stopped) return;
        pending = true;
        manual.disabled = true;
        controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('live', '1');
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
            if ([401, 403, 419].includes(response.status) || response.redirected) {
                stopped = true;
                sessionEnded = true;
                label.textContent = 'Session ended — reload and sign in';
                toggle.disabled = true;
                return;
            }
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Refresh unavailable');
            const data = await response.json();
            if (!data.regions || typeof data.updated_at !== 'string') throw new Error('Invalid refresh');
            for (const [name, html] of Object.entries(data.regions)) {
                const target = regions.get(name);
                if (target && typeof html === 'string' && !target.contains(document.activeElement)) target.innerHTML = html;
            }
            failures = 0;
            controls.classList.remove('is-error');
            label.textContent = `${enabled ? 'Live' : 'Paused'} · Updated ${new Date(data.updated_at).toLocaleTimeString()}`;
        } catch {
            if (!document.hidden) {
                failures = Math.min(failures + 1, 4);
                controls.classList.add('is-error');
                label.textContent = enabled ? 'Connection interrupted — retrying automatically' : 'Could not refresh — try again';
            }
        } finally {
            clearTimeout(timeout);
            pending = false;
            manual.disabled = stopped;
            schedule();
        }
    }
    toggle.addEventListener('click', () => {
        enabled = !enabled;
        try { sessionStorage.setItem('relay-live-paused', String(!enabled)); } catch { /* No persistence available. */ }
        updateControls();
        if (enabled) refresh(); else clearTimeout(timer);
    });
    manual.addEventListener('click', refresh);
    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);
        if (document.hidden) controller?.abort(); else if (enabled) refresh();
    });
    window.addEventListener('pagehide', () => { stopped = true; clearTimeout(timer); controller?.abort(); });
    window.addEventListener('pageshow', event => {
        if (event.persisted && !sessionEnded) { stopped = false; schedule(); }
    });
    updateControls();
    schedule();
}
