const { createServer } = require('net');

const GREETING = '220 mailbox\r\n';
const TAKEN = '250 OK\r\n';
const BODY = '354 go\r\n';
const BYE = '221 bye\r\n';

const server = createServer((socket) => {
    let line = '';
    let body = false;
    socket.setEncoding('utf8');
    socket.on('error', () => socket.destroy());
    socket.write(GREETING);
    socket.on('data', (chunk) => {
        line += chunk;
        for (let end = line.indexOf('\r\n'); end !== -1; end = line.indexOf('\r\n')) {
            const said = line.slice(0, end);
            line = line.slice(end + 2);
            if (body) {
                if (said === '.') {
                    body = false;
                    socket.write(TAKEN);
                }
            } else if (/^DATA/i.test(said)) {
                body = true;
                socket.write(BODY);
            } else if (/^QUIT/i.test(said)) {
                socket.end(BYE);
            } else {
                socket.write(TAKEN);
            }
        }
    });
});

server.listen(0, process.argv[2], () => process.stdout.write(`${server.address().port}\n`));
