(() => {
    const root = document.querySelector('[data-odin-catalog]');
    if (!root) return;
    const status = root.querySelector('[data-odin-status]');
    const list = root.querySelector('[data-odin-list]');
    const next = root.querySelector('[data-odin-next]');
    let url = root.dataset.odinCatalog;
    const load = async () => {
        if (!url || next.disabled) return;
        next.disabled = true;
        try {
            const target = new URL(url, location.origin);
            if (target.origin !== location.origin) throw new Error('Invalid origin');
            const response = await fetch(target, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok) throw new Error('Unavailable');
            const page = await response.json();
            for (const row of page.data) {
                const item = document.createElement('div');
                item.className = 'odin-entry';
                const title = document.createElement('strong');
                title.textContent = row.title;
                const meta = document.createElement('small');
                const date = row.started_at ? new Date(row.started_at).toLocaleString('es-ES', { timeZone: 'Europe/Madrid' }) : 'Fecha desconocida';
                meta.textContent = [row.world?.id || 'Terreno desconocido', date, row.closed ? 'Completa' : 'Incompleta'].join(' · ');
                item.append(title, meta);
                list.append(item);
            }
            url = page.next_page_url;
            next.hidden = !url;
            status.textContent = list.children.length ? '' : 'Todavía no hay grabaciones disponibles.';
        } catch (_) {
            status.textContent = 'No se pudieron cargar las grabaciones.';
            next.hidden = false;
        } finally { next.disabled = false; }
    };
    next.addEventListener('click', load);
    load();
})();
