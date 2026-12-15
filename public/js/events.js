document.addEventListener('DOMContentLoaded', () => {
    const page =
        document.querySelector('.event-detail');

    const toggle =
        document.querySelector(
            '[data-event-editor-toggle]'
        );

    if (!page || !toggle) {
        return;
    }

    toggle.addEventListener('click', () => {
        const enabled =
            !page.classList.contains(
                'is-editor-mode'
            );

        page.classList.toggle(
            'is-editor-mode',
            enabled
        );

        toggle.setAttribute(
            'aria-pressed',
            enabled ? 'true' : 'false'
        );

        toggle.lastChild.textContent =
            enabled
                ? ' Salir del modo edición'
                : ' Modo edición';
    });
});

document.addEventListener('DOMContentLoaded', () => {
    const openDetailsFromHash = () => {
        const hash = window.location.hash;

        if (!hash) {
            return;
        }

        const id = decodeURIComponent(
            hash.substring(1)
        );

        const element = document.getElementById(id);

        if (element instanceof HTMLDetailsElement) {
            element.open = true;
        }
    };

    document
        .querySelectorAll('a[href^="#"]')
        .forEach((link) => {
            link.addEventListener('click', () => {
                const id = decodeURIComponent(
                    link.getAttribute('href')
                        .substring(1)
                );

                const target =
                    document.getElementById(id);

                if (
                    target
                    instanceof HTMLDetailsElement
                ) {
                    target.open = true;
                }
            });
        });

    openDetailsFromHash();

    window.addEventListener(
        'hashchange',
        openDetailsFromHash
    );
});

document.addEventListener('DOMContentLoaded', () => {
    const signatureFrames = [...document.querySelectorAll('[data-signature-frame]')];

    if (signatureFrames.length === 0) {
        return;
    }

    const signatureObservers = new WeakMap();

    const measureSignature = (frame) => {
        try {
            const signature = frame.contentDocument?.querySelector('.firma');

            if (!signature) {
                return;
            }

            // La firma original mide 600px. La ampliamos en pantallas grandes,
            // y en móvil la ajustamos al ancho del comentario sin recortarla.
            const naturalWidth = signature.offsetWidth || 600;
            const naturalHeight = signature.offsetHeight || 130;
            const availableWidth = frame.clientWidth || naturalWidth;
            const scale = Math.min(1.24, availableWidth / naturalWidth);
            signature.style.transformOrigin = 'top left';
            signature.style.transform = `scale(${scale})`;
            frame.style.height = `${Math.ceil(naturalHeight * scale) + 4}px`;
        } catch {
            // La altura inicial de CSS se conserva si la firma no es del mismo dominio.
        }
    };

    const observeSignature = (frame) => {
        try {
            const signatureDocument = frame.contentDocument;
            const signature = signatureDocument?.querySelector('.firma');

            if (!signature) {
                return;
            }

            measureSignature(frame);

            signatureObservers.get(frame)?.disconnect();

            const observer = new ResizeObserver(() => measureSignature(frame));
            observer.observe(signature);
            signatureObservers.set(frame, observer);

            signatureDocument.querySelectorAll('img').forEach((image) => {
                if (!image.complete) {
                    image.addEventListener('load', () => measureSignature(frame), { once: true });
                }
            });
        } catch {
            // La firma mantiene la altura de respaldo cuando no puede inspeccionarse.
        }
    };

    signatureFrames.forEach((frame) => {
        frame.addEventListener('load', () => observeSignature(frame));

        try {
            if (frame.contentDocument?.readyState === 'complete') {
                observeSignature(frame);
            }
        } catch {
            // Se medirá mediante el evento load si el documento aún no está disponible.
        }
    });

    let resizeFrame;

    window.addEventListener('resize', () => {
        window.cancelAnimationFrame(resizeFrame);
        resizeFrame = window.requestAnimationFrame(() => {
            signatureFrames.forEach(measureSignature);
        });
    });
});

document.addEventListener('DOMContentLoaded', () => {
    let dragState = null;
    let currentDropTarget = null;
    let busy = false;

    const getOrbatSection = () => {
        return document.querySelector('[data-orbat]');
    };

    const getOrbatContainer = () => {
        return getOrbatSection()?.querySelector('.event-orbat');
    };

    /*
    |--------------------------------------------------------------------------
    | Toast
    |--------------------------------------------------------------------------
    */

    const showOrbatToast = (message, isError = false) => {
        document.querySelector('.event-orbat-toast')?.remove();

        const toast = document.createElement('div');

        toast.className = 'event-orbat-toast';

        if (isError) {
            toast.classList.add('is-error');
        }

        toast.textContent = message;

        document.body.appendChild(toast);

        window.requestAnimationFrame(() => {
            toast.classList.add('is-visible');
        });

        window.setTimeout(() => {
            toast.classList.remove('is-visible');

            window.setTimeout(() => {
                toast.remove();
            }, 200);
        }, 3500);
    };

    /*
    |--------------------------------------------------------------------------
    | Limpiar estado visual del drag
    |--------------------------------------------------------------------------
    */

    const clearDragState = () => {
        document
            .querySelectorAll('.is-drop-target')
            .forEach((element) => {
                element.classList.remove('is-drop-target');
            });

        document
            .querySelectorAll('.is-drag-source')
            .forEach((element) => {
                element.classList.remove('is-drag-source');
            });

        document
            .querySelectorAll('.is-dragging')
            .forEach((element) => {
                element.classList.remove('is-dragging');
            });

        getOrbatContainer()?.classList.remove('is-managing');

        currentDropTarget = null;
        dragState = null;
    };

    /*
    |--------------------------------------------------------------------------
    | Refrescar únicamente el ORBAT
    |--------------------------------------------------------------------------
    |
    | Después de mover/eliminar no hacemos location.reload().
    | Pedimos el HTML actualizado y sustituimos solamente el ORBAT.
    |
    */

    const groupMarkup = new WeakMap();
    const orbatGroupMarkup = card => card.outerHTML;
    const seedGroupMarkup = root => {
        for (const card of root?.querySelectorAll('[data-orbat-flip-card]') || []) {
            if (!groupMarkup.has(card)) groupMarkup.set(card, orbatGroupMarkup(card));
        }
    };
    seedGroupMarkup(getOrbatSection());
    document.addEventListener('sqa:orbat-markings-saved', event => {
        if (event.detail?.card) groupMarkup.delete(event.detail.card);
    });

    // Keep unchanged group nodes and their event handlers. A changed group is
    // replaced as a unit because numbering and color permissions and controls may change.
    const patchOrbatGroups = (current, updated) => {
        const before = current.querySelector('.event-orbat');
        const after = updated.querySelector('.event-orbat');
        const oldCards = before ? [...before.querySelectorAll(':scope > [data-orbat-flip-card]')] : [];
        const newCards = after ? [...after.querySelectorAll(':scope > [data-orbat-flip-card]')] : [];
        // Group names are not guaranteed unique. Match by ordered group index
        // and name, and fall back safely if the structure differs.
        if (!before || !after || oldCards.length !== newCards.length
            || oldCards.some((card, index) => card.dataset.markingGroup !== newCards[index].dataset.markingGroup)) {
            current.replaceChildren(...updated.childNodes);
            seedGroupMarkup(current);
            return;
        }
        for (let index = 0; index < newCards.length; index++) {
            const oldCard = oldCards[index];
            const newCard = newCards[index];
            const markup = orbatGroupMarkup(newCard);
            if (groupMarkup.get(oldCard) === markup) continue;
            groupMarkup.set(newCard, markup);
            oldCard.replaceWith(newCard);
        }
        // Header only needs replacement if the presence of numbering and color controls changes.
        const oldHeader = current.querySelector(':scope > .event-orbat__titlebar');
        const newHeader = updated.querySelector(':scope > .event-orbat__titlebar');
        if (oldHeader && newHeader && Boolean(oldHeader.querySelector('[data-orbat-flip-all]')) !== Boolean(newHeader.querySelector('[data-orbat-flip-all]'))) {
            oldHeader.replaceWith(newHeader);
        }
        const oldModal = current.querySelector('[data-orbat-assign-modal]');
        const newModal = updated.querySelector('[data-orbat-assign-modal]');
        if (oldModal && newModal) oldModal.replaceWith(newModal);
        else if (oldModal) oldModal.remove();
        else if (newModal) current.append(newModal);
    };

    const orbatHighlightDuration = 3200;
    const orbatHighlights = new Map();
    const highlightTimers = new WeakMap();
    const occupancySnapshot = root => new Map(
        [...root.querySelectorAll('.event-orbat__slot[data-orbat-occupancy][data-slot-key]')]
            .filter(slot => slot.dataset.slotKey)
            .map(slot => [slot.dataset.slotKey, {identity: slot.dataset.orbatOccupancy, occupied: slot.dataset.orbatOccupied === '1'}])
    );

    // Animate only occupant content, not the card, layout or status glow.
    const orbatTransitionTargets = (root, changedKeys) =>
        [...root.querySelectorAll('.event-orbat__slot[data-slot-key], [data-marking-row][data-slot-key]')]
            .filter(slot => changedKeys.has(slot.dataset.slotKey))
            .map(slot => slot.querySelector('.event-orbat__slot-action, .orbat-marking-player'))
            .filter(Boolean);

    const animateOrbatOccupants = (root, changedKeys, entering) => {
        if (!changedKeys.size || document.hidden
            || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return [];
        return orbatTransitionTargets(root, changedKeys)
            .filter(target => target.getClientRects().length && typeof target.animate === 'function')
            .map(target => target.animate(
                entering ? [{opacity: 0}, {opacity: 1}] : [{opacity: 1}, {opacity: 0}],
                {duration: entering ? 160 : 90, easing: 'ease-out', fill: entering ? 'none' : 'forwards'}
            ));
    };

    const orbatTimingEnabled = () => new URLSearchParams(location.search).get('orbat_debug') === '1';
    const logOrbatTiming = (phase, started) => {
        if (orbatTimingEnabled()) console.debug(`[ORBAT] ${phase}: ${Math.round(performance.now() - started)} ms`);
    };

    const refreshOrbat = async (highlightRemote = false, fragments = null) => {
        const refreshStarted = performance.now();
        if (!fragments) {
            const url = getOrbatSection()?.dataset.orbatFragmentUrl;
            if (!url) throw new Error('No se pudo encontrar la ruta de actualización del ORBAT.');
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            if (!response.ok) throw new Error('No se pudo actualizar visualmente el ORBAT.');
            fragments = (await response.json()).fragments;
            logOrbatTiming('GET fragmentos ORBAT', refreshStarted);
        }
        if (!fragments || typeof fragments.orbat !== 'string') throw new Error('Respuesta ORBAT inválida.');
        const renderStarted = performance.now();
        // HTML is generated by the same permission-aware Blade templates as the page.
        // Parse in an inert template: no images or iframes are fetched while comparing.
        const template = document.createElement('template');
        template.innerHTML = ['reservations', 'orbat', 'history', 'departure', 'comments']
            .map(key => typeof fragments[key] === 'string' ? fragments[key] : '').join('');
        const documentUpdated = template.content;

        const currentOrbat = getOrbatSection();
        const updatedOrbat = documentUpdated.querySelector(
            '[data-orbat]'
        );

        if (!currentOrbat || !updatedOrbat) {
            throw new Error(
                'No se pudo encontrar el ORBAT actualizado.'
            );
        }

        /*
         * Sustituimos solo el contenido.
         *
         * La página NO se recarga.
         */
        const previousOccupancy = occupancySnapshot(currentOrbat);
        const nextOccupancy = occupancySnapshot(updatedOrbat);
        const changedKeys = new Set([...nextOccupancy]
            .filter(([key, occupant]) => previousOccupancy.has(key)
                && previousOccupancy.get(key).identity !== occupant.identity)
            .map(([key]) => key));
        const outgoing = animateOrbatOccupants(currentOrbat, changedKeys, false);
        if (outgoing.length) {
            // Bounded wait: hidden tabs or cancelled animations cannot block a refresh.
            await Promise.race([
                Promise.allSettled(outgoing.map(animation => animation.finished)),
                new Promise(resolve => window.setTimeout(resolve, 110)),
            ]);
        }
        const now = performance.now();
        // A departure is an occupied slot becoming empty without that occupant
        // appearing in another slot. A move highlights both ends in gold.
        const currentIdentities = new Set([...nextOccupancy.values()]
            .filter(occupant => occupant.occupied).map(occupant => occupant.identity));
        const previousIdentities = new Set([...previousOccupancy.values()]
            .filter(occupant => occupant.occupied).map(occupant => occupant.identity));
        for (const [key, occupant] of nextOccupancy) {
            const previous = previousOccupancy.get(key);
            if (previous && previous.identity !== occupant.identity) {
                if (highlightRemote === true) {
                    const departure = previous.occupied && !occupant.occupied && !currentIdentities.has(previous.identity);
                    const arrival = occupant.occupied && !previousIdentities.has(occupant.identity);
                    orbatHighlights.set(key, {expiry: now + orbatHighlightDuration, departure, arrival});
                } else orbatHighlights.delete(key);
            }
        }
        for (const [key, highlight] of orbatHighlights) {
            if (highlight.expiry <= now || !nextOccupancy.has(key)) orbatHighlights.delete(key);
        }

        const flippedGroups = [...currentOrbat.querySelectorAll('[data-orbat-flip-card].is-marking-face')]
            .map(card => card.dataset.markingGroup);
        const scrollX = window.scrollX;
        const scrollY = window.scrollY;
        patchOrbatGroups(currentOrbat, updatedOrbat);
        document.dispatchEvent(new CustomEvent('sqa:orbat-refreshed', {detail: {flippedGroups}}));
        animateOrbatOccupants(currentOrbat, changedKeys, true);
        const oldMarkingDialog = document.querySelector('[data-event-unregister-markings-dialog]');
        const newMarkingDialog = documentUpdated.querySelector('[data-event-unregister-markings-dialog]');
        if (oldMarkingDialog && newMarkingDialog) oldMarkingDialog.replaceWith(newMarkingDialog);
        else if (oldMarkingDialog) oldMarkingDialog.remove();
        else if (newMarkingDialog) document.querySelector('[data-event-unregister-dialog]')?.before(newMarkingDialog);
        // Keep comment drafts intact, but show the new automatic departure comment.
        const oldComments = document.querySelector('#comentarios');
        const newComments = documentUpdated.querySelector('#comentarios');
        if (oldComments && newComments) {
            const count = oldComments.querySelector('.event-comments__header strong');
            const newCount = newComments.querySelector('.event-comments__header strong');
            const previousList = oldComments.querySelector('.event-comments__list, .events-empty');
            const nextList = newComments.querySelector('.event-comments__list, .events-empty');
            if (previousList && nextList && count?.textContent !== newCount?.textContent
                && ![...previousList.querySelectorAll('textarea')].some(input => input.value || input === document.activeElement)) {
                previousList.replaceWith(nextList);
                if (count && newCount) count.textContent = newCount.textContent;
            }
        }

        /*
         * Actualizamos también el historial de movimientos.
         */
        const currentHistory =
            document.querySelector('#movimientos');

        const updatedHistory =
            documentUpdated.querySelector('#movimientos');

        if (currentHistory && updatedHistory) {
            const wasOpen = currentHistory.open;

            if (currentHistory.innerHTML !== updatedHistory.innerHTML) {
                currentHistory.innerHTML = updatedHistory.innerHTML;
                currentHistory.open = wasOpen;
            }
        }

        /*
         * Si la acción ha movido a una persona desde la cola de
         * reservas al ORBAT, mantenemos también esa sección al día
         * sin recargar toda la página.
         */
        const currentReservations =
            document.querySelector('#reservas');

        const updatedReservations =
            documentUpdated.querySelector('#reservas');

        if (currentReservations && updatedReservations) {
            if (currentReservations.outerHTML !== updatedReservations.outerHTML) {
                const wasOpen = currentReservations.querySelector('details')?.open;
                if (wasOpen && updatedReservations.querySelector('details')) updatedReservations.querySelector('details').open = true;
                currentReservations.replaceWith(updatedReservations);
            }
        } else if (currentReservations) {
            currentReservations.remove();
        } else if (updatedReservations) {
            currentOrbat.before(updatedReservations);
        }

        const rouletteWatch = document.querySelector('[data-event-roulette-watch]');
        if (rouletteWatch && Object.hasOwn(fragments, 'roulette_room_id')) {
            const roomId = String(fragments.roulette_room_id ?? '');
            if (rouletteWatch.dataset.rouletteRoomId !== roomId) {
                const container = rouletteWatch.querySelector('[data-event-roulette-container]');
                if (container) container.innerHTML = typeof fragments.roulette === 'string' ? fragments.roulette : '';
                rouletteWatch.dataset.rouletteRoomId = roomId;
            }
        }

        window.scrollTo({left: scrollX, top: scrollY, behavior: 'instant'});

        // Highlight both faces, so a swap is visible even in numbers and colors view.
        // Preserve the remaining duration if another refresh arrives mid-glow.
        for (const slot of currentOrbat.querySelectorAll('.event-orbat__slot[data-slot-key], [data-marking-row][data-slot-key]')) {
            const highlight = orbatHighlights.get(slot.dataset.slotKey);
            const remaining = highlight ? highlight.expiry - performance.now() : 0;
            if (remaining <= 0) continue;
            slot.style.setProperty('--orbat-highlight-delay', `-${Math.max(0, orbatHighlightDuration - remaining)}ms`);
            slot.classList.toggle('is-orbat-departure', highlight.departure);
            slot.classList.toggle('is-orbat-arrival', highlight.arrival);
            slot.classList.add('is-orbat-updated');
            window.clearTimeout(highlightTimers.get(slot));
            highlightTimers.set(slot, window.setTimeout(() => {
                slot.classList.remove('is-orbat-updated', 'is-orbat-departure', 'is-orbat-arrival');
                slot.style.removeProperty('--orbat-highlight-delay');
                highlightTimers.delete(slot);
            }, remaining));
        }
        logOrbatTiming('Actualización DOM (incluye transición)', renderStarted);
    };

    /*
    |--------------------------------------------------------------------------
    | Extraer errores de Laravel
    |--------------------------------------------------------------------------
    */

    const getResponseError = async (response) => {
        if (response.status >= 500) return 'Error del servidor al modificar el ORBAT. Comprueba el estado antes de repetir.';
        try {
            const data = await response.json();

            if (data.errors) {
                const firstErrors =
                    Object.values(data.errors);

                if (
                    firstErrors.length > 0
                    && firstErrors[0].length > 0
                ) {
                    return firstErrors[0][0];
                }
            }

            return data.message
                ?? 'No se pudo modificar el ORBAT.';
        } catch {
            return `No se pudo modificar el ORBAT (HTTP ${response.status}).`;
        }
    };

    /*
    |--------------------------------------------------------------------------
    | PATCH al backend
    |--------------------------------------------------------------------------
    */

    const confirmReservationOverride = (form) => {
        const dialog = document.querySelector('[data-reservation-warning-dialog]');
        if (!dialog || typeof dialog.showModal !== 'function') {
            showOrbatToast('No se pudo abrir la confirmación. Recarga la página.', true);
            return Promise.resolve(null);
        }
        const names = dialog.querySelector('[data-reservation-warning-names]');
        names.replaceChildren(...JSON.parse(form.dataset.reservationNames).filter(Boolean).map(name => {
            const item = document.createElement('li');
            item.textContent = name;
            return item;
        }));
        dialog.querySelector('[data-reservation-warning-slot]').textContent = form.dataset.reservationSlotName;
        const reason = dialog.querySelector('textarea');
        reason.value = '';
        reason.setCustomValidity('');
        dialog.returnValue = 'cancel';
        const dialogForm = dialog.querySelector('form');
        return new Promise(resolve => {
            const validate = event => {
                if (event.submitter?.value !== 'confirm') return;
                if (!reason.value.trim()) {
                    event.preventDefault();
                    reason.setCustomValidity('Indica un motivo para apuntarte.');
                    reason.reportValidity();
                }
            };
            const clearValidity = () => reason.setCustomValidity('');
            dialogForm.addEventListener('submit', validate);
            reason.addEventListener('input', clearValidity);
            dialog.addEventListener('close', () => {
                dialogForm.removeEventListener('submit', validate);
                reason.removeEventListener('input', clearValidity);
                resolve(dialog.returnValue === 'confirm' ? reason.value.trim() : null);
            }, {once: true});
            dialog.showModal();
        });
    };

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-orbat-mutation]')) return;
        event.preventDefault();
        if (busy) {
            showOrbatToast('Ya hay un cambio en curso.', true);
            return;
        }
        busy = true;
        let reservationReason = null;
        if (form.hasAttribute('data-reservation-warning')) {
            try {
                reservationReason = await confirmReservationOverride(form);
            } catch (_) {
                showOrbatToast('No se pudo abrir la confirmación.', true);
            }
            if (!reservationReason) {
                busy = false;
                return;
            }
        }
        const payload = new FormData(form);
        if (reservationReason) {
            payload.set('reservation_override', '1');
            payload.set('reservation_reason', reservationReason);
        }
        const buttons = [...form.querySelectorAll('button')];
        const states = buttons.map(button => ({button, disabled: button.disabled, text: button.textContent}));
        const registration = form.querySelector('.event-orbat__register-button');
        buttons.forEach(button => { button.disabled = true; });
        form.setAttribute('aria-busy', 'true');
        if (registration) registration.textContent = registration.textContent.includes('Cambiar') ? 'Cambiando…' : 'Apuntando…';
        const mutationStarted = performance.now();
        try {
            const response = await fetch(form.action, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-SQA-Orbat-Fragment': '1', 'X-Socket-ID': window.SqaOrbatRealtime?.socketId || ''},
                body: payload,
            });
            if (!response.ok) throw new Error(await getResponseError(response));
            const data = await response.json();
            logOrbatTiming('POST confirmado', mutationStarted);
            if (registration) registration.textContent = 'Confirmado';
            showOrbatToast(data.message || 'ORBAT actualizado correctamente.');
            try {
                await refreshOrbat(false, data.fragments);
            } catch (_) {
                showOrbatToast('Cambio guardado, pero no se pudo actualizar la vista. Recarga antes de repetir.', true);
                return;
            }
        } catch (error) {
            showOrbatToast(error.message || 'No se pudo confirmar el cambio.', true);
            try { await refreshOrbat(); } catch (_) {}
        } finally {
            states.forEach(({button, disabled, text}) => {
                button.disabled = disabled;
                if (button === registration) button.textContent = text;
            });
            form.removeAttribute('aria-busy');
            busy = false;
        }
    });

    // A remote invalidation is advisory: never replace controls during editing,
    // a drag or a pending local request. The transport retries only pending changes.
    let remoteRefreshing = false;
    document.addEventListener('sqa:orbat-remote-change', async event => {
        const done = event.detail?.done;
        if (typeof done !== 'function') return;
        if (busy || remoteRefreshing || dragState || document.hidden
            || document.querySelector('dialog[open], .is-marking-editing, .is-flipping')
            || document.activeElement?.closest('[data-orbat] input, [data-orbat] select, [data-orbat] textarea, [data-orbat] [contenteditable=true]')) {
            done(false);
            return;
        }
        remoteRefreshing = true;
        busy = true;
        try {
            await refreshOrbat(event.detail?.highlight === true);
            done(true);
        } catch (_) {
            done(false);
        } finally {
            busy = false;
            remoteRefreshing = false;
        }
    });

    const sendOrbatAction = async (
        slot,
        payload,
        highlightSlotKey = null
    ) => {
        if (busy) {
            return false;
        }

        const orbatSection = getOrbatSection();

        if (!orbatSection) {
            return false;
        }

        const url = slot.dataset.manageUrl;

        const csrfToken =
            orbatSection.dataset.csrfToken;

        if (!url || !csrfToken) {
            showOrbatToast(
                'Falta la configuración necesaria para gestionar el ORBAT.',
                true
            );

            return false;
        }

        busy = true;

        slot.setAttribute('aria-busy', 'true');
        const mutationStarted = performance.now();

        try {
            const response = await fetch(url, {
                method: 'PATCH',

                credentials: 'same-origin',

                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-SQA-Orbat-Fragment': '1',
                    'X-Socket-ID': window.SqaOrbatRealtime?.socketId || '',
                },

                body: JSON.stringify({
                    expected_target_user_id: slot.dataset.occupantUserId || null,
                    expected_target_ally_id: slot.dataset.occupantAllyId || null,
                    ...payload,
                }),
            });

            if (!response.ok) {
                throw new Error(
                    await getResponseError(response)
                );
            }

            const data =
                await response.json();
            logOrbatTiming('PATCH confirmado', mutationStarted);
            showOrbatToast(data.message ?? 'ORBAT actualizado correctamente.');

            try {
                await refreshOrbat(false, data.fragments);
            } catch (error) {
                showOrbatToast('Cambio guardado, pero no se pudo actualizar la vista. Recarga antes de repetir.', true);
                return true;
            }

            return true;

        } catch (error) {
            console.error(error);
            try { await refreshOrbat(); } catch (_) { /* preserve original error */ }

            showOrbatToast(
                error.message
                ?? 'No se pudo modificar el ORBAT.',
                true
            );

            return false;

        } finally {
            slot.removeAttribute('aria-busy');

            busy = false;
        }
    };

    /*
    |--------------------------------------------------------------------------
    | ASIGNACIÓN MANUAL
    |--------------------------------------------------------------------------
    */

    const getAssignModal = () => {
        return document.querySelector(
            '[data-orbat-assign-modal]'
        );
    };


    /*
    |--------------------------------------------------------------------------
    | Normalizar búsqueda
    |--------------------------------------------------------------------------
    */

    const normalizeAssigneeSearch = (
        value
    ) => {
        return String(value ?? '')
            .normalize('NFD')
            .replace(
                /[\u0300-\u036f]/g,
                ''
            )
            .toLowerCase()
            .trim();
    };


    /*
    |--------------------------------------------------------------------------
    | Resetear búsqueda
    |--------------------------------------------------------------------------
    */

    const resetAssignSearch = (
        modal
    ) => {
        const search =
            modal.querySelector(
                '[data-orbat-assignee-search]'
            );

        if (search) {
            search.value = '';
        }

        modal
            .querySelectorAll(
                '[data-orbat-assignee]'
            )
            .forEach((option) => {
                option.hidden = false;
            });

        modal
            .querySelectorAll(
                '[data-orbat-assignee-group]'
            )
            .forEach((group) => {
                group.hidden = false;
            });

        const empty =
            modal.querySelector(
                '[data-orbat-assignee-empty]'
            );

        if (empty) {
            empty.hidden = true;
        }
    };


    /*
    |--------------------------------------------------------------------------
    | Abrir modal de asignación
    |--------------------------------------------------------------------------
    */

    const openAssignModal = (
        button
    ) => {
        const modal =
            getAssignModal();

        const slot =
            button.closest(
                '[data-orbat-slot]'
            );

        if (
            !modal
            || !slot
            || busy
        ) {
            return;
        }

        const slotKey =
            slot.dataset.slotKey;

        if (!slotKey) {
            return;
        }

        /*
        * Guardamos qué slot estamos gestionando.
        */
        modal.dataset.slotKey =
            slotKey;

        const slotName =
            button.dataset.slotName
            || 'Slot';

        const groupName =
            button.dataset.groupName
            || 'Grupo';

        const context =
            modal.querySelector(
                '[data-orbat-assign-context]'
            );

        if (context) {
            context.textContent =
                `${groupName} · ${slotName}`;
        }

        resetAssignSearch(
            modal
        );

        if (
            modal instanceof
            HTMLDialogElement
        ) {
            if (!modal.open) {
                modal.showModal();
            }
        }

        window.requestAnimationFrame(
            () => {
                modal
                    .querySelector(
                        '[data-orbat-assignee-search]'
                    )
                    ?.focus();
            }
        );
    };


    /*
    |--------------------------------------------------------------------------
    | Cerrar modal
    |--------------------------------------------------------------------------
    */

    const closeAssignModal = () => {
        const modal =
            getAssignModal();

        if (!modal) {
            return;
        }

        delete modal.dataset.slotKey;

        modal.classList.remove(
            'is-submitting'
        );

        resetAssignSearch(
            modal
        );

        if (
            modal instanceof
            HTMLDialogElement
            && modal.open
        ) {
            modal.close();
        }
    };


    /*
    |--------------------------------------------------------------------------
    | Localizar nuevamente un slot
    |--------------------------------------------------------------------------
    |
    | No conservamos referencias DOM antiguas porque refreshOrbat()
    | sustituye el HTML completo del ORBAT.
    |
    */

    const findOrbatSlot = (
        slotKey
    ) => {
        if (!slotKey) {
            return null;
        }

        return [
            ...document.querySelectorAll(
                '[data-orbat-slot]'
            ),
        ].find(
            (slot) =>
                slot.dataset.slotKey
                === slotKey
        ) ?? null;
    };

    /*
    |--------------------------------------------------------------------------
    | COMENZAR A ARRASTRAR
    |--------------------------------------------------------------------------
    */

    // Context actions use the same permission-aware fragments and PATCH endpoint as drag/drop.
    const contextFreeSlots = () => [...document.querySelectorAll('.event-orbat__slot[data-orbat-slot]')]
        .filter(slot => !slot.classList.contains('is-occupied') && !slot.dataset.occupantUserId && !slot.dataset.occupantAllyId);
    let contextMenu = null;
    const closeContextMenu = () => { contextMenu?.remove(); contextMenu = null; };
    const contextButton = (label, callback) => {
        const button = document.createElement('button');
        button.type = 'button'; button.textContent = label;
        button.addEventListener('click', callback);
        return button;
    };
    const contextPicker = (title, items, onChoose) => {
        const dialog = document.createElement('dialog');
        dialog.className = 'event-orbat-context-picker';
        const heading = document.createElement('h3'); heading.textContent = title;
        const search = document.createElement('input'); search.type = 'search'; search.placeholder = 'Buscar…'; search.setAttribute('aria-label', 'Buscar');
        const list = document.createElement('div'); list.className = 'event-orbat-context-list';
        const render = () => {
            const filtered = items.filter(item => normalizeAssigneeSearch(item.label).includes(normalizeAssigneeSearch(search.value)));
            list.replaceChildren(...filtered.map(item => contextButton(item.label, async () => {
                dialog.close(); await onChoose(item);
            })));
            if (!filtered.length) list.textContent = 'No hay opciones disponibles.';
        };
        search.addEventListener('input', render);
        dialog.append(heading, search, list, contextButton('Cancelar', () => dialog.close()));
        dialog.addEventListener('close', () => dialog.remove(), {once: true});
        document.body.append(dialog); render(); dialog.showModal(); search.focus();
    };
    const openContextMenu = (player, x, y) => {
        closeContextMenu();
        if (busy || !player) return;
        const source = player.closest('[data-orbat-slot]');
        if (!source || !player.dataset.userId) return;
        const userId = player.dataset.userId, sourceKey = source.dataset.slotKey;
        const name = player.dataset.userName;
        const fromReserve = sourceKey === '__reservation__';
        const currentSource = () => {
            const slot = findOrbatSlot(sourceKey);
            const stillReserved = fromReserve && slot && [...slot.querySelectorAll('[data-orbat-context-player]')]
                .some(member => member.dataset.userId === userId && member.dataset.sourceSlotKey === '__reservation__');
            if (!slot || (fromReserve ? !stillReserved : slot.dataset.occupantUserId !== userId)) {
                showOrbatToast('El jugador ha cambiado de slot. Comprueba el ORBAT.', true); return null;
            }
            return slot;
        };
        const move = async targetKey => {
            if (!currentSource()) return;
            const target = findOrbatSlot(targetKey);
            if (!target || (targetKey !== '__reservation__' && !contextFreeSlots().includes(target))) {
                showOrbatToast('El destino ya no está disponible.', true); return;
            }
            if (fromReserve) {
                if (targetKey === '__reservation__') return;
                await sendOrbatAction(target, {action:'assign', assignee_type:'user', assignee_id:userId,
                    expected_source_slot:'__reservation__', expected_target_user_id:null, expected_target_ally_id:null}, targetKey);
                return;
            }
            await sendOrbatAction(target, {action:'move', user_id:userId, expected_source_slot:sourceKey,
                expected_target_user_id:null, expected_target_ally_id:null}, targetKey);
        };
        const menu = document.createElement('div'); menu.className = 'event-orbat-context-menu';
        const heading = document.createElement('strong'); heading.textContent = name; menu.append(heading);
        const add = (label, action) => menu.append(contextButton(label, () => { closeContextMenu(); action(); }));
        const pickFreeSlot = () => contextPicker(`Mover a ${name}`, contextFreeSlots().map(slot => ({key:slot.dataset.slotKey, label:slot.dataset.contextSlotName || slot.dataset.slotKey})), item => move(item.key));
        if (fromReserve) {
            add('Asignar desde reserva', pickFreeSlot);
        } else {
            if (player.hasAttribute('data-context-can-reserve') && findOrbatSlot('__reservation__')) add('Mover a la reserva', () => move('__reservation__'));
            add('Desapuntar del slot', async () => {
                if (!currentSource()) return;
                const confirmed = await (window.SqaDialog?.confirm ? window.SqaDialog.confirm(`¿Desapuntar a ${name}?`) : window.confirm(`¿Desapuntar a ${name}?`));
                const slot = confirmed && currentSource();
                if (slot) await sendOrbatAction(slot, {action:'clear', expected_target_user_id:userId, expected_target_ally_id:null}, sourceKey);
            });
            add('Mover de slot', pickFreeSlot);
        }
        add('Cancelar', () => {});
        document.body.append(menu); contextMenu = menu;
        menu.style.left = `${Math.max(4, Math.min(x, innerWidth-menu.offsetWidth-4))}px`;
        menu.style.top = `${Math.max(4, Math.min(y, innerHeight-menu.offsetHeight-4))}px`;
        menu.querySelector('button')?.focus();
    };
    document.addEventListener('contextmenu', event => {
        const player = event.target.closest('[data-orbat-context-player]');
        if (!player) return;
        event.preventDefault(); openContextMenu(player,event.clientX,event.clientY);
    });
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-orbat-context-open]');
        if (trigger) {
            if (!window.matchMedia('(hover: none) and (pointer: coarse)').matches) return;
            const rect = trigger.getBoundingClientRect(); openContextMenu(trigger.closest('[data-orbat-context-player]'),rect.left,rect.bottom); return;
        }
        if (contextMenu && !contextMenu.contains(event.target)) closeContextMenu();
        if (!event.target.closest('[data-reservation-admin-add]') || busy) return;
        const items = [...document.querySelectorAll('[data-reservation-candidates] [data-candidate-id]')].map(node => ({id:node.dataset.candidateId,label:`${node.dataset.candidateName} · ${node.dataset.candidateStatus}`}));
        contextPicker('Añadir persona a reserva', items, async item => {
            const target = findOrbatSlot('__reservation__');
            if (!target) { showOrbatToast('La reserva ya no está disponible.',true); return; }
            await sendOrbatAction(target,{action:'assign',assignee_type:'user',assignee_id:item.id},'__reservation__');
        });
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeContextMenu(); });
    window.addEventListener('resize', closeContextMenu);

    document.addEventListener('dragstart', (event) => {
        const player = event.target.closest(
            '[data-orbat-player]'
        );

        if (!player) {
            return;
        }

        /*
         * Evita iniciar drag al intentar pulsar la X.
         */
        if (
            event.target.closest(
                '[data-orbat-remove], [data-event-unregister-open]'
            )
        ) {
            event.preventDefault();

            return;
        }

        const sourceSlot = player.closest(
            '[data-orbat-slot]'
        );

        if (!sourceSlot) {
            event.preventDefault();

            return;
        }

        dragState = {
            userId: player.dataset.userId,
            userName: player.dataset.userName,
            sourceSlotKey:
                sourceSlot.dataset.slotKey,
            sourceSlot,
            player,
        };

        event.dataTransfer.effectAllowed = 'move';

        event.dataTransfer.setData(
            'text/plain',
            dragState.userId
        );

        /*
         * Dejamos que el navegador genere primero
         * la imagen fantasma del jugador.
         */
        window.requestAnimationFrame(() => {
            player.classList.add('is-dragging');

            sourceSlot.classList.add(
                'is-drag-source'
            );

            getOrbatContainer()?.classList.add(
                'is-managing'
            );
        });
    });

    /*
    |--------------------------------------------------------------------------
    | PASAR POR ENCIMA DE UN SLOT
    |--------------------------------------------------------------------------
    */

    document.addEventListener('dragover', (event) => {
        if (!dragState) {
            return;
        }

        const slot = event.target.closest(
            '[data-orbat-slot]'
        );

        /*
         * Estamos fuera del ORBAT.
         */
        if (!slot || !slot.dataset.manageUrl ||
            (dragState.sourceSlotKey === '__reservation__' && slot.classList.contains('is-occupied'))) {
            currentDropTarget?.classList.remove(
                'is-drop-target'
            );

            currentDropTarget = null;

            return;
        }

        /*
         * No marcamos como destino el propio slot.
         */
        if (
            slot.dataset.slotKey
            === dragState.sourceSlotKey
        ) {
            currentDropTarget?.classList.remove(
                'is-drop-target'
            );

            currentDropTarget = null;

            return;
        }

        event.preventDefault();

        event.dataTransfer.dropEffect = 'move';

        if (currentDropTarget !== slot) {
            currentDropTarget?.classList.remove(
                'is-drop-target'
            );

            currentDropTarget = slot;

            currentDropTarget.classList.add(
                'is-drop-target'
            );
        }
    });

    /*
    |--------------------------------------------------------------------------
    | SOLTAR JUGADOR
    |--------------------------------------------------------------------------
    */

    document.addEventListener('drop', async (event) => {
        if (!dragState) {
            return;
        }

        const targetSlot = event.target.closest(
            '[data-orbat-slot]'
        );

        if (!targetSlot || !targetSlot.dataset.manageUrl) {
            clearDragState();

            return;
        }

        event.preventDefault();

        /*
         * Soltar sobre su propio slot.
         */
        if (
            targetSlot.dataset.slotKey
            === dragState.sourceSlotKey
        ) {
            clearDragState();

            return;
        }

        const sourceSlotKey = dragState.sourceSlotKey;
        const draggedUserId = dragState.userId;
        const draggedUserName =
            dragState.userName;

        const targetSlotKey =
            targetSlot.dataset.slotKey;

        const targetUserId =
            targetSlot.dataset.occupantUserId
                ?.trim();

        const targetName =
            targetSlot.dataset.occupantName
                ?.trim();

        const targetIsOccupied =
            targetSlot.classList.contains(
                'is-occupied'
            );

        // Reserve entries can only be promoted into an empty slot. The queue
        // itself is an unoccupied destination and never swaps participants.
        if (sourceSlotKey === '__reservation__') {
            clearDragState();
            if (targetIsOccupied || targetUserId || targetSlot.dataset.occupantAllyId) {
                showOrbatToast('Solo puedes mover una persona de reserva a un slot libre.', true);
                return;
            }
            await sendOrbatAction(targetSlot, {
                action: 'assign', assignee_type: 'user', assignee_id: draggedUserId,
                expected_source_slot: '__reservation__',
            }, targetSlotKey);
            return;
        }

        /*
         * Slot ocupado por aliado externo.
         *
         * No hacemos intercambio usuario ↔ aliado.
         */
        if (
            targetIsOccupied
            && !targetUserId
        ) {
            clearDragState();

            showOrbatToast(
                'Ese slot está ocupado por un aliado externo. Elimínalo primero con la X.',
                true
            );

            return;
        }

        /*
         * Destino ocupado por otro usuario:
         * pedimos confirmación antes del intercambio.
         */
        if (
            targetUserId
            && String(targetUserId)
                !== String(draggedUserId)
        ) {
            const confirmed = await (window.SqaDialog?.confirm ? window.SqaDialog.confirm.bind(window.SqaDialog) : window.confirm.bind(window))(
                `¿Está seguro de intercambiar a ${draggedUserName} con ${targetName}?`
            );

            if (!confirmed) {
                clearDragState();

                return;
            }
        }

        /*
         * Guardamos referencias antes de limpiar
         * el estado visual.
         */
        const requestSlot = targetSlot;

        clearDragState();

        await sendOrbatAction(
            requestSlot,
            {
                action: 'move',
                user_id: draggedUserId,
                expected_source_slot: sourceSlotKey,
                expected_target_user_id: targetUserId || null,
            },
            targetSlotKey
        );
    });

    /*
    |--------------------------------------------------------------------------
    | FINAL DEL DRAG
    |--------------------------------------------------------------------------
    */

    document.addEventListener('dragend', () => {
        clearDragState();
    });

    /*
    |--------------------------------------------------------------------------
    | ABRIR SELECTOR DE ASIGNACIÓN
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'click',
        (event) => {
            const assignButton =
                event.target.closest(
                    '[data-orbat-assign]'
                );

            if (!assignButton) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            openAssignModal(
                assignButton
            );
        }
    );


    /*
    |--------------------------------------------------------------------------
    | CERRAR SELECTOR
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'click',
        (event) => {
            const closeButton =
                event.target.closest(
                    '[data-orbat-assign-close]'
                );

            if (!closeButton) {
                return;
            }

            event.preventDefault();

            if (busy) {
                return;
            }

            closeAssignModal();
        }
    );


    /*
    |--------------------------------------------------------------------------
    | Cerrar pulsando fuera del panel
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'click',
        (event) => {
            const modal =
                event.target.closest(
                    '[data-orbat-assign-modal]'
                );

            if (!modal) {
                return;
            }

            /*
            * En un <dialog>, el clic sobre
            * el fondo tiene como target el propio dialog.
            */

            if (
                event.target === modal
                && !busy
            ) {
                closeAssignModal();
            }
        }
    );


    /*
    |--------------------------------------------------------------------------
    | BUSCADOR
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'input',
        (event) => {
            const search =
                event.target.closest(
                    '[data-orbat-assignee-search]'
                );

            if (!search) {
                return;
            }

            const modal =
                search.closest(
                    '[data-orbat-assign-modal]'
                );

            if (!modal) {
                return;
            }

            const term =
                normalizeAssigneeSearch(
                    search.value
                );

            let totalVisible = 0;

            modal
                .querySelectorAll(
                    '[data-orbat-assignee]'
                )
                .forEach((option) => {

                    const name =
                        normalizeAssigneeSearch(
                            option.dataset
                                .assigneeName
                        );

                    const matches =
                        term === ''
                        || name.includes(term);

                    option.hidden =
                        !matches;

                    if (matches) {
                        totalVisible++;
                    }
                });


            /*
            * Ocultar completamente una categoría
            * si no contiene resultados.
            */

            modal
                .querySelectorAll(
                    '[data-orbat-assignee-group]'
                )
                .forEach((group) => {

                    const hasVisible =
                        [
                            ...group.querySelectorAll(
                                '[data-orbat-assignee]'
                            ),
                        ].some(
                            (option) =>
                                !option.hidden
                        );

                    group.hidden =
                        !hasVisible;
                });


            /*
            * Mensaje sin resultados.
            */

            const empty =
                modal.querySelector(
                    '[data-orbat-assignee-empty]'
                );

            if (empty) {
                empty.hidden =
                    totalVisible > 0;
            }
        }
    );


    /*
    |--------------------------------------------------------------------------
    | SELECCIONAR MIEMBRO / ALIADO
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'click',
        async (event) => {
            const option =
                event.target.closest(
                    '[data-orbat-assignee]'
                );

            if (!option) {
                return;
            }

            event.preventDefault();

            if (busy) {
                return;
            }

            const modal =
                option.closest(
                    '[data-orbat-assign-modal]'
                );

            if (!modal) {
                return;
            }

            const slotKey =
                modal.dataset.slotKey;

            const slot =
                findOrbatSlot(
                    slotKey
                );

            if (!slot) {
                showOrbatToast(
                    'No se pudo localizar el slot seleccionado.',
                    true
                );

                closeAssignModal();

                return;
            }

            const assigneeType =
                option.dataset.assigneeType;

            const assigneeId =
                option.dataset.assigneeId;

            const assigneeName =
                option.dataset.assigneeName
                || 'Jugador';

            if (
                !assigneeType
                || !assigneeId
            ) {
                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Estado visual
            |--------------------------------------------------------------------------
            */

            modal.classList.add(
                'is-submitting'
            );


            /*
            |--------------------------------------------------------------------------
            | Enviar
            |--------------------------------------------------------------------------
            */

            const success =
                await sendOrbatAction(
                    slot,
                    {
                        action:
                            'assign',

                        assignee_type:
                            assigneeType,

                        assignee_id:
                            assigneeId,

                        ally_nickname: assigneeType === 'ally'
                            ? (modal.querySelector('[data-orbat-ally-nickname]')?.value || '').trim()
                            : null,
                    },
                    slotKey
                );


            /*
            * refreshOrbat() sustituye el HTML del ORBAT.
            *
            * Por tanto, si salió bien, el modal antiguo
            * incluso puede haber desaparecido ya del DOM.
            */

            if (success) {
                closeAssignModal();

                return;
            }


            /*
            * Si falló, permitimos volver a intentarlo.
            */

            getAssignModal()
                ?.classList
                .remove(
                    'is-submitting'
                );
        }
    );

    /*
    |--------------------------------------------------------------------------
    | ELIMINAR CON X
    |--------------------------------------------------------------------------
    */

    document.addEventListener('click', async (event) => {
        const removeButton = event.target.closest(
            '[data-orbat-remove]'
        );

        if (!removeButton) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (busy) {
            return;
        }

        const slot = removeButton.closest(
            '[data-orbat-slot]'
        );

        if (!slot) {
            return;
        }

        const userName =
            removeButton.dataset.userName
            || slot.dataset.occupantName
            || 'este jugador';

        /*
         * Confirmación destructiva.
         */
        const confirmed = await (window.SqaDialog?.confirm ? window.SqaDialog.confirm.bind(window.SqaDialog) : window.confirm.bind(window))(
            `¿Está seguro de eliminar a ${userName} del ORBAT?`
        );

        if (!confirmed) {
            return;
        }

        await sendOrbatAction(
            slot,
            {
                action: 'clear',
            },
            slot.dataset.slotKey
        );
    });
});
/*
|--------------------------------------------------------------------------
| INDICADOR EN DIRECTO DEL EVENTO
|--------------------------------------------------------------------------
|
| Comprueba periódicamente /directos/estado.
|
| Si existe al menos un stream activo asociado
| al evento actual:
|
|     ● EN DIRECTO
|
| aparece automáticamente.
|
| Si termina el último directo del evento,
| desaparece sin recargar la página.
|
*/

document.addEventListener(
    'DOMContentLoaded',
    () => {

        const liveIndicator =
            document.querySelector(
                '[data-event-live]'
            );

        /*
         * Esta página no tiene indicador
         * de evento en directo.
         */
        if (!liveIndicator) {
            return;
        }


        const eventId =
            String(
                liveIndicator.dataset.eventId
                ?? ''
            );

        const statusUrl =
            liveIndicator.dataset
                .streamStatusUrl;


        if (
            !eventId
            || !statusUrl
        ) {
            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Evitar peticiones simultáneas
        |--------------------------------------------------------------------------
        */

        let checking = false;


        /*
        |--------------------------------------------------------------------------
        | Mostrar / ocultar indicador
        |--------------------------------------------------------------------------
        */

        const setLiveState = (
            isLive
        ) => {

            const wasLive =
                !liveIndicator.hidden;

            /*
             * No hacemos nada si
             * el estado no ha cambiado.
             */
            if (wasLive === isLive) {
                return;
            }

            liveIndicator.hidden =
                !isLive;


            /*
             * Pequeña clase temporal cuando
             * comienza el directo.
             *
             * Luego podremos usarla para una
             * animación de entrada si queremos.
             */
            if (isLive) {

                liveIndicator.classList.add(
                    'is-appearing'
                );

                window.setTimeout(
                    () => {
                        liveIndicator
                            .classList
                            .remove(
                                'is-appearing'
                            );
                    },
                    600
                );
            }
        };


        /*
        |--------------------------------------------------------------------------
        | Consultar estado
        |--------------------------------------------------------------------------
        */

        const checkEventLiveStatus =
            async () => {

                /*
                 * No hacemos varias consultas
                 * simultáneas.
                 */
                if (checking) {
                    return;
                }


                /*
                 * Si el usuario tiene la pestaña
                 * en segundo plano, no hacemos
                 * peticiones innecesarias.
                 */
                if (document.hidden) {
                    return;
                }


                checking = true;


                try {

                    const response =
                        await fetch(
                            statusUrl,
                            {
                                method: 'GET',

                                headers: {
                                    Accept:
                                        'application/json',

                                    'X-Requested-With':
                                        'XMLHttpRequest',
                                },

                                cache:
                                    'no-store',

                                credentials:
                                    'same-origin',
                            }
                        );


                    if (!response.ok) {
                        return;
                    }


                    const data =
                        await response.json();


                    const streams =
                        Array.isArray(
                            data.streams
                        )
                            ? data.streams
                            : [];


                    /*
                    |--------------------------------------------------------------------------
                    | ¿Hay un directo de ESTE evento?
                    |--------------------------------------------------------------------------
                    */

                    const isLive =
                        streams.some(
                            (stream) =>
                                String(
                                    stream.event_id
                                    ?? ''
                                )
                                === eventId
                        );


                    setLiveState(
                        isLive
                    );

                } catch (error) {

                    /*
                     * Si hay un fallo puntual de red,
                     * mantenemos el estado actual.
                     *
                     * No ocultamos EN DIRECTO por
                     * un timeout o una petición fallida.
                     */

                    console.error(
                        'No se pudo comprobar el estado del directo:',
                        error
                    );

                } finally {

                    checking = false;
                }
            };


        /*
        |--------------------------------------------------------------------------
        | Primera comprobación
        |--------------------------------------------------------------------------
        |
        | No esperamos 10 segundos al cargar.
        |
        */

        checkEventLiveStatus();


        /*
        |--------------------------------------------------------------------------
        | Polling
        |--------------------------------------------------------------------------
        */

        const liveStatusInterval =
            window.setInterval(
                checkEventLiveStatus,
                10000
            );

        /*
        |--------------------------------------------------------------------------
        | Al volver a la pestaña
        |--------------------------------------------------------------------------
        |
        | Mientras estaba oculta no consultamos.
        | En cuanto el usuario vuelve, actualizamos
        | inmediatamente.
        |
        */

        document.addEventListener(
            'visibilitychange',
            () => {

                if (!document.hidden) {
                    checkEventLiveStatus();
                }
            }
        );


        /*
        |--------------------------------------------------------------------------
        | Limpieza
        |--------------------------------------------------------------------------
        */

        window.addEventListener(
            'pagehide',
            () => {
                window.clearInterval(
                    liveStatusInterval
                );
            }
        );
    }
);

/*
|--------------------------------------------------------------------------
| MULTIMEDIA DE EVENTOS
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'DOMContentLoaded',
    () => {

        /*
        |--------------------------------------------------------------------------
        | FORMULARIO AÑADIR MULTIMEDIA
        |--------------------------------------------------------------------------
        */

        const mediaFormContainer =
            document.querySelector(
                '[data-event-media-form]'
            );

        const mediaFormToggle =
            document.querySelector(
                '[data-event-media-form-toggle]'
            );

        const mediaFormCancel =
            document.querySelector(
                '[data-event-media-form-cancel]'
            );


        /*
        |--------------------------------------------------------------------------
        | Abrir / cerrar formulario
        |--------------------------------------------------------------------------
        */

        const setMediaFormOpen = (
            open
        ) => {

            if (!mediaFormContainer) {
                return;
            }


            mediaFormContainer.hidden =
                !open;


            if (mediaFormToggle) {

                mediaFormToggle.setAttribute(
                    'aria-expanded',
                    open
                        ? 'true'
                        : 'false'
                );
            }


            /*
             * Focus al primer campo cuando
             * se abre manualmente.
             */

            if (open) {

                window.requestAnimationFrame(
                    () => {

                        mediaFormContainer
                            .querySelector(
                                'select, input'
                            )
                            ?.focus();
                    }
                );
            }
        };


        /*
        |--------------------------------------------------------------------------
        | Botón + Añadir contenido
        |--------------------------------------------------------------------------
        */

        mediaFormToggle
            ?.addEventListener(
                'click',
                () => {

                    const isCurrentlyOpen =
                        !mediaFormContainer
                            ?.hidden;

                    setMediaFormOpen(
                        !isCurrentlyOpen
                    );
                }
            );


        /*
        |--------------------------------------------------------------------------
        | Cancelar
        |--------------------------------------------------------------------------
        */

        mediaFormCancel
            ?.addEventListener(
                'click',
                () => {

                    setMediaFormOpen(
                        false
                    );
                }
            );


        /*
        |--------------------------------------------------------------------------
        | Evitar doble envío
        |--------------------------------------------------------------------------
        */

        const mediaForm =
            mediaFormContainer
                ?.querySelector(
                    'form'
                );


        mediaForm
            ?.addEventListener(
                'submit',
                () => {

                    const submitButton =
                        mediaForm.querySelector(
                            'button[type="submit"]'
                        );

                    if (!submitButton) {
                        return;
                    }


                    submitButton.disabled =
                        true;

                    submitButton.dataset
                        .originalText =
                        submitButton.textContent;

                    submitButton.textContent =
                        'Publicando...';
                }
            );


        /*
        |--------------------------------------------------------------------------
        | CARRUSELES
        |--------------------------------------------------------------------------
        */

        document
            .querySelectorAll(
                '[data-event-media-carousel]'
            )
            .forEach(
                (carousel) => {

                    const track =
                        carousel.querySelector(
                            '[data-event-media-track]'
                        );

                    const slides =
                        [
                            ...carousel
                                .querySelectorAll(
                                    '[data-event-media-slide]'
                                ),
                        ];


                    if (
                        !track
                        || slides.length === 0
                    ) {
                        return;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Controles
                    |--------------------------------------------------------------------------
                    */

                    const clipsSection =
                        carousel.closest(
                            '.event-media__clips'
                        );

                    const prevButton =
                        clipsSection
                            ?.querySelector(
                                '[data-event-media-prev]'
                            );

                    const nextButton =
                        clipsSection
                            ?.querySelector(
                                '[data-event-media-next]'
                            );

                    const counter =
                        clipsSection
                            ?.querySelector(
                                '[data-event-media-counter]'
                            );


                    /*
                    |--------------------------------------------------------------------------
                    | Estado inicial
                    |--------------------------------------------------------------------------
                    */

                    let activeIndex =
                        Math.max(
                            0,
                            slides.findIndex(
                                (slide) =>
                                    slide.classList
                                        .contains(
                                            'is-active'
                                        )
                            )
                        );


                    /*
                     * Permitimos usar flechas del
                     * teclado cuando el carrusel
                     * tiene foco.
                     */

                    carousel.tabIndex =
                        0;


                    /*
                    |--------------------------------------------------------------------------
                    | Posicionar carrusel
                    |--------------------------------------------------------------------------
                    */

                    const positionCarousel =
                        (
                            animate = true
                        ) => {

                            const activeSlide =
                                slides[
                                    activeIndex
                                ];

                            if (!activeSlide) {
                                return;
                            }


                            /*
                             * Posición necesaria para que
                             * el centro del slide coincida
                             * con el centro del carrusel.
                             */

                            const desiredPosition =
                                activeSlide.offsetLeft
                                - (
                                    (
                                        carousel
                                            .clientWidth
                                        - activeSlide
                                            .offsetWidth
                                    )
                                    / 2
                                );


                            /*
                             * Evitamos salirnos físicamente
                             * de los extremos del track.
                             */

                            const maxPosition =
                                Math.max(
                                    0,
                                    track.scrollWidth
                                    - carousel
                                        .clientWidth
                                );


                            const position =
                                Math.min(
                                    Math.max(
                                        desiredPosition,
                                        0
                                    ),
                                    maxPosition
                                );


                            if (!animate) {

                                track.style
                                    .transition =
                                    'none';
                            }


                            track.style.transform =
                                `translate3d(${-position}px, 0, 0)`;


                            if (!animate) {

                                window
                                    .requestAnimationFrame(
                                        () => {
                                            track.style
                                                .transition =
                                                '';
                                        }
                                    );
                            }
                        };


                    /*
                    |--------------------------------------------------------------------------
                    | Actualizar estado visual
                    |--------------------------------------------------------------------------
                    */

                    const updateCarousel =
                        (
                            animate = true
                        ) => {

                            slides.forEach(
                                (
                                    slide,
                                    index
                                ) => {

                                    const isActive =
                                        index
                                        === activeIndex;


                                    slide.classList
                                        .toggle(
                                            'is-active',
                                            isActive
                                        );


                                    slide.setAttribute(
                                        'aria-hidden',
                                        isActive
                                            ? 'false'
                                            : 'true'
                                    );
                                }
                            );


                            /*
                             * Contador
                             */

                            if (counter) {

                                counter.textContent =
                                    `${activeIndex + 1} / ${slides.length}`;
                            }


                            /*
                             * En un carrusel circular no
                             * necesitamos deshabilitar.
                             */

                            positionCarousel(
                                animate
                            );
                        };


                    /*
                    |--------------------------------------------------------------------------
                    | Ir a un índice
                    |--------------------------------------------------------------------------
                    */

                    const goToSlide =
                        (
                            index,
                            animate = true
                        ) => {

                            if (
                                slides.length
                                <= 1
                            ) {
                                return;
                            }


                            /*
                             * Carrusel circular:
                             *
                             * anterior desde 0
                             * → último.
                             *
                             * siguiente desde último
                             * → primero.
                             */

                            if (index < 0) {

                                activeIndex =
                                    slides.length
                                    - 1;
                            }

                            else if (
                                index
                                >= slides.length
                            ) {

                                activeIndex =
                                    0;
                            }

                            else {

                                activeIndex =
                                    index;
                            }


                            updateCarousel(
                                animate
                            );
                        };


                    /*
                    |--------------------------------------------------------------------------
                    | Flecha izquierda
                    |--------------------------------------------------------------------------
                    */

                    prevButton
                        ?.addEventListener(
                            'click',
                            () => {

                                goToSlide(
                                    activeIndex
                                    - 1
                                );
                            }
                        );


                    /*
                    |--------------------------------------------------------------------------
                    | Flecha derecha
                    |--------------------------------------------------------------------------
                    */

                    nextButton
                        ?.addEventListener(
                            'click',
                            () => {

                                goToSlide(
                                    activeIndex
                                    + 1
                                );
                            }
                        );


                    /*
                    |--------------------------------------------------------------------------
                    | Pulsar sobre un clip lateral
                    |--------------------------------------------------------------------------
                    */

                    slides.forEach(
                        (
                            slide,
                            index
                        ) => {

                            slide.addEventListener(
                                'click',
                                () => {

                                    if (
                                        index
                                        === activeIndex
                                    ) {
                                        return;
                                    }


                                    goToSlide(
                                        index
                                    );
                                }
                            );
                        }
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Teclado
                    |--------------------------------------------------------------------------
                    */

                    carousel.addEventListener(
                        'keydown',
                        (event) => {

                            if (
                                event.key
                                === 'ArrowLeft'
                            ) {

                                event.preventDefault();

                                goToSlide(
                                    activeIndex
                                    - 1
                                );
                            }


                            if (
                                event.key
                                === 'ArrowRight'
                            ) {

                                event.preventDefault();

                                goToSlide(
                                    activeIndex
                                    + 1
                                );
                            }
                        }
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Swipe móvil
                    |--------------------------------------------------------------------------
                    */

                    let touchStartX =
                        null;


                    carousel.addEventListener(
                        'touchstart',
                        (event) => {

                            touchStartX =
                                event.touches[
                                    0
                                ]?.clientX
                                ?? null;
                        },
                        {
                            passive:
                                true,
                        }
                    );


                    carousel.addEventListener(
                        'touchend',
                        (event) => {

                            if (
                                touchStartX
                                === null
                            ) {
                                return;
                            }


                            const touchEndX =
                                event.changedTouches[
                                    0
                                ]?.clientX
                                ?? touchStartX;


                            const distance =
                                touchEndX
                                - touchStartX;


                            touchStartX =
                                null;


                            /*
                             * Evitar movimientos
                             * accidentales pequeños.
                             */

                            if (
                                Math.abs(
                                    distance
                                )
                                < 45
                            ) {
                                return;
                            }


                            if (
                                distance > 0
                            ) {

                                goToSlide(
                                    activeIndex
                                    - 1
                                );
                            }

                            else {

                                goToSlide(
                                    activeIndex
                                    + 1
                                );
                            }
                        },
                        {
                            passive:
                                true,
                        }
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Recalcular al cambiar tamaño
                    |--------------------------------------------------------------------------
                    */

                    let resizeTimeout =
                        null;


                    const handleResize =
                        () => {

                            window.clearTimeout(
                                resizeTimeout
                            );


                            resizeTimeout =
                                window.setTimeout(
                                    () => {

                                        positionCarousel(
                                            false
                                        );
                                    },
                                    100
                                );
                        };


                    if (
                        typeof ResizeObserver
                        !== 'undefined'
                    ) {

                        const observer =
                            new ResizeObserver(
                                handleResize
                            );


                        observer.observe(
                            carousel
                        );
                    }

                    else {

                        window.addEventListener(
                            'resize',
                            handleResize
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Primera posición
                    |--------------------------------------------------------------------------
                    */

                    updateCarousel(
                        false
                    );


                    /*
                     * Los iframes pueden alterar ligeramente
                     * las dimensiones cuando terminan
                     * de cargarse.
                     */

                    window.addEventListener(
                        'load',
                        () => {

                            positionCarousel(
                                false
                            );
                        },
                        {
                            once:
                                true,
                        }
                    );
                }
            );
    }
);
document.addEventListener('DOMContentLoaded', () => {
    const retutoringLock = document.querySelector('[data-event-retutoring-lock]');

    if (retutoringLock) {
        const closeRetutoringLock = () => {
            retutoringLock.classList.add('is-dismissed');
            window.setTimeout(() => retutoringLock.remove(), 180);
        };

        retutoringLock.querySelectorAll('[data-event-retutoring-lock-close]').forEach((button) => {
            button.addEventListener('click', closeRetutoringLock);
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && document.body.contains(retutoringLock)) {
                closeRetutoringLock();
            }
        });
    }

    const rouletteWatch = document.querySelector('[data-event-roulette-watch]');
    if (!rouletteWatch) return;
    const lockStateUrl = rouletteWatch.dataset.rouletteLockStateUrl;
    let checking = false;
    let timer = null;

    const closeRoulettePopup = () => {
        const popup = rouletteWatch.querySelector('[data-event-roulette-lock]');
        if (!popup) return;
        popup.classList.add('is-dismissed');
        window.setTimeout(() => popup.remove(), 180);
    };
    document.addEventListener('click', event => {
        if (event.target.closest('[data-event-roulette-lock-close]')) closeRoulettePopup();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeRoulettePopup();
    });

    const realtimeConnected = () => window.SqaOrbatRealtime?.connected === true;
    const stopFallback = () => { window.clearTimeout(timer); timer = null; };
    const scheduleFallback = (delay = 15000 + Math.random() * 5000) => {
        if (!lockStateUrl || timer !== null || realtimeConnected() || document.hidden) return;
        timer = window.setTimeout(async () => {
            timer = null;
            if (realtimeConnected() || document.hidden) return;
            if (!checking) {
                checking = true;
                try {
                    const response = await fetch(lockStateUrl, {
                        headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                        credentials: 'same-origin',
                        cache: 'no-store',
                    });
                    if (response.ok && !realtimeConnected()) {
                        const state = await response.json();
                        if (String(state.room_id ?? '') !== (rouletteWatch.dataset.rouletteRoomId || '')) {
                            await new Promise(resolve => document.dispatchEvent(new CustomEvent('sqa:orbat-remote-change', {
                                detail: {highlight: true, done: resolve},
                            })));
                        }
                    }
                } catch (_) {
                    // Backend still enforces the lock; retry only while disconnected.
                } finally {
                    checking = false;
                }
            }
            scheduleFallback();
        }, delay);
    };
    document.addEventListener('sqa:orbat-connection', event => {
        if (event.detail?.connected) stopFallback();
        else scheduleFallback();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) stopFallback();
        else scheduleFallback(1000 + Math.random() * 2000);
    });
    window.addEventListener('pagehide', stopFallback);
    window.addEventListener('pageshow', () => scheduleFallback());
    scheduleFallback();

});

/*
|--------------------------------------------------------------------------
| TIPO DE MULTIMEDIA: ENLACE O FOTO
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', () => {
    const typeSelect = document.querySelector('#event-media-type');
    const urlField = document.querySelector('[data-event-media-url-field]');
    const photoField = document.querySelector('[data-event-media-photo-field]');
    const urlInput = document.querySelector('#event-media-url');
    const photoInput = document.querySelector('#event-media-photo');

    if (!typeSelect || !urlField || !photoField) {
        return;
    }

    const syncMediaFields = () => {
        const isPhoto = typeSelect.value === 'photo';

        urlField.hidden = isPhoto;
        photoField.hidden = !isPhoto;

        if (urlInput) {
            urlInput.required = !isPhoto;
        }

        if (photoInput) {
            photoInput.required = isPhoto;
        }
    };

    typeSelect.addEventListener('change', syncMediaFields);
    syncMediaFields();
});

/*
|--------------------------------------------------------------------------
| DESAPUNTARSE DEL ORBAT CON MOTIVO OBLIGATORIO
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.querySelector('[data-event-unregister-dialog]');

    if (!(dialog instanceof HTMLDialogElement)) {
        return;
    }

    const textarea = dialog.querySelector('[data-event-unregister-text]');
    const slotLabel = dialog.querySelector('[data-event-unregister-slot]');
    const confirmButton = dialog.querySelector('[data-event-unregister-confirm]');
    const cancelButtons = dialog.querySelectorAll('[data-event-unregister-cancel]');
    const getMarkingDialog = () => document.querySelector('[data-event-unregister-markings-dialog]');
    let activeForm = null;

    const openReasonDialog = (form, clearMarkings = false) => {
        activeForm = form;
        if (textarea) textarea.value = '';
        if (slotLabel) slotLabel.textContent = form.dataset.slotName || '';
        const resetInput = form.querySelector('[data-event-unregister-reset]');
        if (resetInput) resetInput.value = clearMarkings ? '1' : '0';
        textarea?.setCustomValidity('');
        dialog.showModal();
        window.requestAnimationFrame(() => textarea?.focus());
    };

    document.addEventListener('click', event => {
        const markingDialog = getMarkingDialog();
        const action = event.target.closest('[data-marking-exit-clear], [data-marking-exit-keep], [data-marking-exit-cancel]');
        if (action && markingDialog?.contains(action)) {
            markingDialog.close();
            if (action.matches('[data-marking-exit-cancel]')) { activeForm = null; return; }
            if (activeForm) openReasonDialog(activeForm, action.matches('[data-marking-exit-clear]'));
            return;
        }
        const button = event.target.closest('[data-event-unregister-open]');
        if (!button) return;
        const form = button.closest('[data-event-unregister-form]');
        if (!form) return;
        let resetGroups = [];
        try { resetGroups = JSON.parse(markingDialog?.dataset.markingResetGroups || '[]'); } catch (_) {}
        if (markingDialog && resetGroups.length > 0) {
            activeForm = form;
            markingDialog.showModal();
            return;
        }
        openReasonDialog(form, false);
    });
    document.addEventListener('cancel', event => {
        if (event.target === getMarkingDialog()) activeForm = null;
    }, true);

    textarea?.addEventListener('input', () => textarea.setCustomValidity(''));

    cancelButtons.forEach((button) => {
        button.addEventListener('click', () => {
            activeForm = null;
            dialog.close();
        });
    });

    dialog.addEventListener('cancel', () => {
        activeForm = null;
    });

    confirmButton?.addEventListener('click', () => {
        if (!activeForm) {
            return;
        }

        const reason = textarea?.value?.trim() || '';
        if (!reason) {
            textarea?.setCustomValidity('Indica el motivo para desapuntarte.');
            textarea?.reportValidity();
            textarea?.focus();
            return;
        }

        const reasonInput = activeForm.querySelector('[data-event-unregister-reason]');

        if (reasonInput) {
            reasonInput.value = reason;
        }

        const form = activeForm;
        activeForm = null;
        dialog.close();
        form.requestSubmit();
    });
});

/*
|--------------------------------------------------------------------------
| VISOR DE IMÁGENES DEL EVENTO
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', () => {
    const imageElements = [
        ...document.querySelectorAll(
            '.event-detail__cover img, .briefing-section__image img, .briefing-gallery__image img, .event-rich-content img, .bbcode-rich img, [data-event-image-zoom] img'
        ),
    ];

    if (imageElements.length === 0) {
        return;
    }

    const overlay = document.createElement('div');
    overlay.className = 'event-image-viewer';
    overlay.hidden = true;
    overlay.innerHTML = `
        <div class="event-image-viewer__backdrop" data-image-viewer-close></div>
        <div class="event-image-viewer__dialog" role="dialog" aria-modal="true" aria-label="Visor de imagen">
            <div class="event-image-viewer__toolbar">
                <a
                    class="event-image-viewer__open-original"
                    data-image-viewer-open-original
                    href="#"
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Abrir imagen en una pestaña nueva"
                    title="Abrir imagen en una pestaña nueva"
                >Abrir imagen ↗</a>
                <button type="button" data-image-viewer-zoom-out aria-label="Alejar">−</button>
                <button type="button" data-image-viewer-reset>100%</button>
                <button type="button" data-image-viewer-zoom-in aria-label="Acercar">+</button>
                <button type="button" data-image-viewer-close aria-label="Cerrar">×</button>
            </div>
            <div class="event-image-viewer__stage" data-image-viewer-stage>
                <img data-image-viewer-image alt="">
            </div>
        </div>
    `;
    document.body.appendChild(overlay);

    const viewerImage = overlay.querySelector('[data-image-viewer-image]');
    const stage = overlay.querySelector('[data-image-viewer-stage]');
    const resetButton = overlay.querySelector('[data-image-viewer-reset]');
    const openOriginalLink = overlay.querySelector('[data-image-viewer-open-original]');
    let scale = 1;
    let offsetX = 0;
    let offsetY = 0;
    let dragging = false;
    let dragOriginX = 0;
    let dragOriginY = 0;

    const applyTransform = () => {
        viewerImage.style.transform = `translate(${offsetX}px, ${offsetY}px) scale(${scale})`;
        resetButton.textContent = `${Math.round(scale * 100)}%`;
        stage.classList.toggle('is-zoomed', scale > 1);
    };

    const reset = () => {
        scale = 1;
        offsetX = 0;
        offsetY = 0;
        applyTransform();
    };

    const setScale = (nextScale) => {
        scale = Math.min(5, Math.max(0.5, nextScale));

        if (scale <= 1) {
            offsetX = 0;
            offsetY = 0;
        }

        applyTransform();
    };

    const openViewer = (sourceImage) => {
        const wrapper = sourceImage.closest('[data-event-image-zoom]');
        const src = wrapper?.dataset.imageSrc || sourceImage.currentSrc || sourceImage.src;
        const alt = wrapper?.dataset.imageAlt || sourceImage.alt || '';

        if (!src) {
            return;
        }

        viewerImage.src = src;
        viewerImage.alt = alt;

        if (openOriginalLink) {
            openOriginalLink.href = src;
        }

        overlay.hidden = false;
        document.documentElement.classList.add('event-image-viewer-open');
        reset();
    };

    const closeViewer = () => {
        overlay.hidden = true;
        viewerImage.src = '';

        if (openOriginalLink) {
            openOriginalLink.href = '#';
        }

        document.documentElement.classList.remove('event-image-viewer-open');
        dragging = false;
    };

    imageElements.forEach((image) => {
        const trigger = image.closest('[data-event-image-zoom]') || image;
        trigger.classList.add('is-event-zoomable');

        trigger.addEventListener('click', (event) => {
            // Las imágenes BBCode se renderizan dentro de un <a target="_blank">.
            // Cancelamos siempre la navegación del clic que abre el visor para que
            // la pestaña independiente solo se abra mediante "Abrir imagen ↗".
            event.preventDefault();

            openViewer(image);
        });
    });

    overlay.querySelectorAll('[data-image-viewer-close]').forEach((button) => {
        button.addEventListener('click', closeViewer);
    });

    overlay.querySelector('[data-image-viewer-zoom-in]')?.addEventListener('click', () => {
        setScale(scale + 0.25);
    });

    overlay.querySelector('[data-image-viewer-zoom-out]')?.addEventListener('click', () => {
        setScale(scale - 0.25);
    });

    resetButton?.addEventListener('click', reset);

    stage?.addEventListener('wheel', (event) => {
        event.preventDefault();
        setScale(scale + (event.deltaY < 0 ? 0.2 : -0.2));
    }, { passive: false });

    stage?.addEventListener('pointerdown', (event) => {
        if (scale <= 1) {
            return;
        }

        dragging = true;
        dragOriginX = event.clientX - offsetX;
        dragOriginY = event.clientY - offsetY;
        stage.setPointerCapture?.(event.pointerId);
    });

    stage?.addEventListener('pointermove', (event) => {
        if (!dragging) {
            return;
        }

        offsetX = event.clientX - dragOriginX;
        offsetY = event.clientY - dragOriginY;
        applyTransform();
    });

    stage?.addEventListener('pointerup', () => {
        dragging = false;
    });

    document.addEventListener('keydown', (event) => {
        if (overlay.hidden) {
            return;
        }

        if (event.key === 'Escape') {
            closeViewer();
        }

        if (event.key === '+') {
            setScale(scale + 0.25);
        }

        if (event.key === '-') {
            setScale(scale - 0.25);
        }
    });
});
