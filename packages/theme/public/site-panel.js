import {remember} from 'adzercms/cookies';

const panel = document.getElementById('site-panel');
const hide = panel.querySelector('button');
const show = document.getElementById('site-panel-show');

const turn = hidden => {
    panel.hidden = hidden;
    show.hidden = !hidden;
    remember(show.dataset.cookie, hidden);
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
