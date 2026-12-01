(() => {
    const root = document.querySelector('[data-orbat-realtime]');
    if (!root || !window.WebSocket) return;
    const channel = 'sqa.orbat.' + root.dataset.orbatRealtime;
    const api = window.SqaOrbatRealtime = {socketId: '', connected: false};
    const setConnected = connected => {
        if (api.connected === connected) return;
        api.connected = connected;
        document.dispatchEvent(new CustomEvent('sqa:orbat-connection', {detail: {connected}}));
    };
    let socket, reconnectTimer, refreshTimer, heartbeatTimer;
    let pending = false, highlightPending = false, running = false, subscribed = false, stopped = false;
    let retry = 1000, lastRefresh = 0;
    const schedule = (delay = 1500 + Math.random() * 2000) => {
        if (!pending || running || refreshTimer || document.hidden || stopped) return;
        refreshTimer = setTimeout(() => {
            refreshTimer = null;
            if (document.hidden || stopped) return;
            const highlight = highlightPending;
            pending = false;
            highlightPending = false;
            running = true;
            document.dispatchEvent(new CustomEvent('sqa:orbat-remote-change', {
                detail: {highlight, done: success => {
                    running = false;
                    if (success) lastRefresh = Date.now();
                    else { pending = true; highlightPending ||= highlight; }
                    schedule(success ? undefined : 5000 + Math.random() * 2000);
                }}
            }));
        }, Math.max(delay, 5000 - (Date.now() - lastRefresh)));
    };
    const invalidate = (highlight = false) => { pending = true; highlightPending ||= highlight; schedule(); };
    const send = (event, data = {}) => {
        if (socket?.readyState === WebSocket.OPEN) socket.send(JSON.stringify({event, data}));
    };
    const heartbeat = () => {
        clearTimeout(heartbeatTimer);
        heartbeatTimer = setTimeout(() => { socket?.close(); }, 90000);
    };
    const connect = () => {
        if (stopped || document.hidden || socket) return;
        let endpoint;
        try {
            endpoint = new URL(root.dataset.reverbUrl);
            if (!['ws:', 'wss:'].includes(endpoint.protocol) || (location.protocol === 'https:' && endpoint.protocol !== 'wss:')) return;
            endpoint.pathname = endpoint.pathname.replace(/\/$/, '') + '/app/' + encodeURIComponent(root.dataset.reverbKey);
            endpoint.search = '?protocol=7&client=js&version=8.4.0&flash=false';
            socket = new WebSocket(endpoint);
        } catch (_) { return; }
        socket.onopen = heartbeat;
        socket.onmessage = event => {
            heartbeat();
            let message, data;
            try {
                message = JSON.parse(event.data);
                data = typeof message.data === 'string' ? JSON.parse(message.data) : message.data;
            } catch (_) { return; }
            if (message.event === 'pusher:connection_established') {
                api.socketId = String(data?.socket_id || '');
                send('pusher:subscribe', {channel});
            } else if (message.event === 'pusher_internal:subscription_succeeded' && message.channel === channel) {
                subscribed = true;
                setConnected(true);
                retry = 1000;
                invalidate(); // Recover changes missed while disconnected.
            } else if (message.event === 'pusher:ping') {
                send('pusher:pong');
            } else if (message.event === 'roulette.changed' && message.channel === channel && subscribed) {
                invalidate(true);
            } else if (message.event === 'orbat.changed' && message.channel === channel && subscribed) {
                if (data?.socket && data.socket === api.socketId) return;
                invalidate(true);
            }
        };
        socket.onerror = () => socket?.close();
        socket.onclose = () => {
            socket = null;
            api.socketId = '';
            subscribed = false;
            setConnected(false);
            clearTimeout(heartbeatTimer);
            if (!stopped && !document.hidden) {
                clearTimeout(reconnectTimer);
                reconnectTimer = setTimeout(connect, retry + Math.random() * 1000);
                retry = Math.min(retry * 2, 30000);
            }
        };
    };
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearTimeout(reconnectTimer);
            clearTimeout(refreshTimer);
            refreshTimer = null;
            socket?.close();
        } else {
            connect();
            schedule();
        }
    });
    window.addEventListener('pagehide', () => {
        stopped = true;
        clearTimeout(reconnectTimer);
        clearTimeout(refreshTimer);
        clearTimeout(heartbeatTimer);
        socket?.close();
    });
    window.addEventListener('pageshow', event => { if (event.persisted) { stopped = false; connect(); } });
    connect();
})();
