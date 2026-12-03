const sessionExpirationSelector = '[data-session-expiration]';

document.addEventListener('livewire:init', () => {
    let expirationTimeout;
    let sessionHasExpired = false;

    const configuration = () => document.querySelector(sessionExpirationSelector);

    const showSessionExpiredModal = () => {
        sessionHasExpired = true;
        clearTimeout(expirationTimeout);
        window.Flux?.modal('session-expired').show();
    };

    const scheduleSessionExpiration = () => {
        const element = configuration();
        const lifetimeInMinutes = Number(element?.dataset.sessionLifetimeMinutes);

        clearTimeout(expirationTimeout);

        if (!element || !Number.isFinite(lifetimeInMinutes) || lifetimeInMinutes <= 0 || sessionHasExpired) {
            return;
        }

        expirationTimeout = window.setTimeout(showSessionExpiredModal, lifetimeInMinutes * 60 * 1000);
    };

    const redirectsToLogin = (url) => {
        const loginUrl = configuration()?.dataset.loginUrl;

        if (!loginUrl) {
            return false;
        }

        return new URL(url, window.location.origin).pathname === new URL(loginUrl, window.location.origin).pathname;
    };

    window.Livewire.interceptRequest(({ onError, onRedirect, onSuccess }) => {
        onSuccess(() => scheduleSessionExpiration());

        onError(({ response, preventDefault }) => {
            if (![401, 419].includes(response.status)) {
                return;
            }

            preventDefault();
            showSessionExpiredModal();
        });

        onRedirect(({ url, preventDefault }) => {
            if (!redirectsToLogin(url)) {
                return;
            }

            preventDefault();
            showSessionExpiredModal();
        });
    });

    scheduleSessionExpiration();
});
