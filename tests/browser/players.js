const PLAYERS = /^https:\/\/(vkvideo|rutube)\.ru\//;
const PLAYER = '<!doctype html><button onclick="this.textContent = \'playing\'">play</button>';

const players = (page) => page.route(PLAYERS, (route) => route.fulfill({ contentType: 'text/html', body: PLAYER }));

module.exports = { players };
