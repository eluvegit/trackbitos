self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});

// Avisos de Tareas (los manda WebPushService). Cada botón trae su URL y sus datos.
self.addEventListener('push', e => {
    let d = {};
    try { d = e.data.json(); } catch (err) {}
    const pintada = self.registration.showNotification(d.titulo || 'Trackbitos', {
        body: d.texto || '',
        tag: d.tag || undefined,
        renotify: !!d.tag,
        icon: 'assets/images/app/icon-192.png',
        lang: 'es',
        data: { url: d.url || './tareas', botones: d.botones || [] },
        actions: (d.botones || []).map((b, i) => ({ action: String(i), title: b.texto }))
    });
    // La app abierta lo usa al pulsar «Probar», para saber si de verdad ha llegado
    const contar = async error => (await self.clients.matchAll({ type: 'window', includeUncontrolled: true }))
        .forEach(v => v.postMessage({ aviso: d.tag || '', error }));
    e.waitUntil(pintada.then(() => contar(null), err => contar(String(err))));
});

async function abrir(url) {
    const ventanas = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const v of ventanas) {
        if ('navigate' in v) {
            try { await v.navigate(url); return await v.focus(); } catch (err) {}
        }
    }
    return self.clients.openWindow(url);
}

self.addEventListener('notificationclick', e => {
    const { url, botones } = e.notification.data || {};
    const boton = e.action !== '' ? (botones || [])[+e.action] : null;
    e.notification.close();
    if (!boton) {
        e.waitUntil(abrir(url));
        return;
    }
    e.waitUntil(fetch(boton.url, { method: 'POST', body: new URLSearchParams(boton.datos), credentials: 'same-origin' })
        .then(r => { if (!r.ok || r.redirected) throw new Error(); })
        .catch(() => abrir(url))); // sin conexión o sin sesión: al menos se abre la tarea
});
