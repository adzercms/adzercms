const YEAR = 31536000;

const panel = document.getElementById('site-panel');
const hide = panel.querySelector('button');
const show = document.getElementById('site-panel-show');

const turn = hidden => {
    panel.hidden = hidden;
    show.hidden = !hidden;
    document.cookie = `${show.dataset.cookie}; path=/; max-age=${hidden ? YEAR : 0}; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
};

hide.addEventListener('click', () => {
    turn(true);
    show.focus();
});
show.addEventListener('click', () => {
    turn(false);
    scrollTo({top: 0});
    hide.focus({preventScroll: true});
});
