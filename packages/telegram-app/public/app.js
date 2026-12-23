const WEB = 'https://web.telegram.org';

const heard = new Map();

const post = (type, data = {}) => {
    if (window.TelegramWebviewProxy) {
        window.TelegramWebviewProxy.postEvent(type, JSON.stringify(data));
    } else if (window.parent !== window) {
        window.parent.postMessage(JSON.stringify({eventType: type, eventData: data}), WEB);
    }
};

const receive = type => heard.get(type)?.();

window.Telegram = {WebView: {receiveEvent: receive}};
window.TelegramGameProxy = {receiveEvent: receive};
window.addEventListener('message', event => {
    if (event.source === window.parent && event.origin === WEB && typeof event.data === 'string') {
        receive(JSON.parse(event.data).eventType);
    }
});

const launch = () => {
    const form = document.querySelector('form[data-telegram-launch]');
    if (!form) {
        return;
    }
    const data = new URLSearchParams(location.hash.slice(1)).get('tgWebAppData');
    if (data) {
        form.querySelector('input').value = data;
        form.submit();
    } else {
        document.querySelector('[data-telegram-outside]').hidden = false;
    }
};

const back = () => {
    const home = document.querySelector('script[data-telegram-home]')?.dataset.telegramHome;
    if (!home) {
        return;
    }
    const inside = new URL(home, location.href).pathname !== location.pathname;
    post('web_app_setup_back_button', {is_visible: inside && (window.navigation?.canGoBack ?? history.length > 1)});
    heard.set('back_button_pressed', () => history.back());
};

const askToWrite = () => {
    const place = document.querySelector('[data-telegram-write]');
    const ask = event => {
        const link = event.target.closest('a[data-telegram-link]');
        if (event.type === 'click' && !link) {
            return;
        }
        event.preventDefault();
        place.removeEventListener('submit', ask);
        place.removeEventListener('click', ask);
        heard.set('write_access_requested', () => link ? location.assign(link.href) : event.target.submit());
        post('web_app_request_write_access');
    };
    place?.addEventListener('submit', ask);
    place?.addEventListener('click', ask);
};

document.querySelector('[data-telegram-leave]')?.addEventListener('click', event => {
    event.preventDefault();
    post('web_app_open_link', {url: event.currentTarget.href});
});

launch();
back();
askToWrite();
post('web_app_ready');
post('web_app_expand');
