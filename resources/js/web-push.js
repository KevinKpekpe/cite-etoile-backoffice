const controls = document.querySelector('[data-push-controls]');

if (controls) {
    const copy = JSON.parse(controls.dataset.copy);
    const enable = controls.querySelector('[data-push-enable]');
    const disable = controls.querySelector('[data-push-disable]');
    const status = controls.querySelector('[data-push-status]');
    let registration;

    const request = async (url, method, payload) => {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': controls.dataset.csrf,
            },
            body: JSON.stringify(payload),
        });
        if (!response.ok) throw new Error(copy.error);
        return response.status === 204 ? null : response.json();
    };

    const display = (active, message) => {
        enable.hidden = active;
        disable.hidden = !active;
        enable.disabled = false;
        disable.disabled = false;
        status.textContent = message;
    };

    const initialize = async () => {
        if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            status.textContent = copy.unsupported;
            return;
        }
        if (!controls.dataset.publicKey) {
            status.textContent = copy.unconfigured;
            return;
        }
        registration = await navigator.serviceWorker.register('/sw.js');
        registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();
        const result = subscription
            ? await request(controls.dataset.statusUrl, 'POST', { endpoint: subscription.endpoint })
            : { enabled: false };
        display(result.enabled, result.enabled ? copy.enabled : copy.disabled);
    };

    enable.addEventListener('click', async () => {
        enable.disabled = true;
        let subscription;
        try {
            const permission = await Notification.requestPermission();
            if (permission !== 'granted') {
                display(false, copy.denied);
                return;
            }
            const previous = await registration.pushManager.getSubscription();
            if (previous) await previous.unsubscribe();
            const key = controls.dataset.publicKey;
            const padding = '='.repeat((4 - key.length % 4) % 4);
            const bytes = atob((key + padding).replace(/-/g, '+').replace(/_/g, '/'));
            subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: Uint8Array.from(bytes, character => character.charCodeAt(0)),
            });
            await request(controls.dataset.storeUrl, 'POST', subscription.toJSON());
            display(true, copy.enabled);
        } catch {
            if (subscription) await subscription.unsubscribe().catch(() => {});
            display(false, copy.error);
        }
    });

    disable.addEventListener('click', async () => {
        disable.disabled = true;
        try {
            const subscription = await registration.pushManager.getSubscription();
            if (subscription) {
                await request(controls.dataset.deleteUrl, 'DELETE', { endpoint: subscription.endpoint });
                await subscription.unsubscribe();
            }
            display(false, copy.disabled);
        } catch {
            display(true, copy.error);
        }
    });

    initialize().catch(() => {
        status.textContent = copy.error;
    });
}
