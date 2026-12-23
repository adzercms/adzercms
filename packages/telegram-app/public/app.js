const WEB = 'https://web.telegram.org';
const THEME_PARAMS = 'tgWebAppThemeParams';
const COLOR = /^#[0-9a-f]{6}$/i;
const LUMA = [0.299, 0.587, 0.114];
const ROLES = {
    bg_color: '--bg',
    section_bg_color: '--surface',
    text_color: '--text',
    hint_color: '--text-muted',
    button_color: '--primary',
    button_text_color: '--on-primary',
    link_color: '--primary-text',
    destructive_text_color: '--error',
};
const BORDER = 'color-mix(in oklab, var(--text-muted) 25%, var(--surface))';

const launched = new URLSearchParams(location.hash.slice(1));
const heard = new Map();

const post = (type, data = {}) => {
    if (window.TelegramWebviewProxy) {
        window.TelegramWebviewProxy.postEvent(type, JSON.stringify(data));
    } else if (window.parent !== window) {
        window.parent.postMessage(JSON.stringify({eventType: type, eventData: data}), WEB);
    }
};

const receive = (type, data) => heard.get(type)?.(data);

window.Telegram = {WebView: {receiveEvent: receive}};
window.TelegramGameProxy = {receiveEvent: receive};
window.addEventListener('message', event => {
    if (event.source === window.parent && event.origin === WEB && typeof event.data === 'string') {
        const {eventType, eventData} = JSON.parse(event.data);
        receive(eventType, eventData);
    }
});

const scheme = background => {
    const brightness = LUMA.reduce((sum, weight, at) => sum + weight * parseInt(background.slice(1 + 2 * at, 3 + 2 * at), 16), 0);

    return brightness < 128 ? 'dark' : 'light';
};

const paint = params => {
    const {style} = document.documentElement;
    style.colorScheme = scheme(params.bg_color);
    style.setProperty('--border', BORDER);
    for (const [param, role] of Object.entries(ROLES)) {
        style.setProperty(role, COLOR.test(params[param]) ? params[param] : '');
    }
};

const adopt = params => {
    if (!COLOR.test(params.bg_color)) {
        return;
    }
    const scope = window.parent === window ? 'SameSite=Lax' : 'SameSite=None; Secure; Partitioned';
    document.cookie = `theme=${scheme(params.bg_color)}; Path=/; ${scope}`;
    sessionStorage.setItem(THEME_PARAMS, JSON.stringify(params));
    paint(params);
};

const theme = () => {
    const given = launched.get(THEME_PARAMS);
    const kept = sessionStorage.getItem(THEME_PARAMS);
    if (given) {
        adopt(JSON.parse(given));
    } else if (kept) {
        paint(JSON.parse(kept));
    }
    heard.set('theme_changed', ({theme_params: params}) => adopt(params));
};

const launch = () => {
    const form = document.querySelector('form[data-telegram-launch]');
    if (!form) {
        return;
    }
    const data = launched.get('tgWebAppData');
    if (data) {
        form.elements.init_data.value = data;
        form.elements.theme_params.value = launched.get(THEME_PARAMS) ?? '';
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

theme();
launch();
back();
askToWrite();
post('web_app_ready');
post('web_app_expand');
