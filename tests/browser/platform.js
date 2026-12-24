const { execFileSync, spawn } = require('child_process');
const { once } = require('events');
const { chownSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } = require('fs');
const { createServer: createProxy } = require('http');
const { createServer: createPlatform } = require('https');
const { connect } = require('net');
const { tmpdir } = require('os');
const { join } = require('path');

const CONNECTED = 'HTTP/1.1 200 Connection Established\r\n\r\n';

const options = (proxy) => `framework:
    http_client:
        default_options:
            proxy: '${proxy}'
            verify_peer: false
            verify_host: false
`;

const platform = async (answers) => {
    const proxy = spawn(process.execPath, [__filename, answers], { stdio: ['ignore', 'pipe', 'inherit'] });
    const [address] = await once(proxy.stdout, 'data');
    const packages = join(process.env.ADZERCMS_TREE, 'config/packages');
    const config = join(packages, 'platform.yaml');
    const { uid, gid } = statSync(packages);
    writeFileSync(config, options(String(address).trim()));
    chownSync(config, uid, gid);

    return proxy;
};

const certified = () => {
    const place = mkdtempSync(join(tmpdir(), 'platform-'));
    const [key, cert] = [join(place, 'key.pem'), join(place, 'cert.pem')];
    try {
        execFileSync('openssl', ['req', '-x509', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:prime256v1', '-nodes', '-subj', '/CN=platform', '-keyout', key, '-out', cert], { stdio: 'ignore' });

        return { key: readFileSync(key), cert: readFileSync(cert) };
    } finally {
        rmSync(place, { recursive: true });
    }
};

const serve = (hosts) => {
    const service = createPlatform(certified(), async (request, response) => {
        const parts = [];
        for await (const part of request) {
            parts.push(part);
        }
        const { status = 200, headers = {}, body } = hosts[request.headers.host]({
            method: request.method, path: request.url, headers: request.headers, body: Buffer.concat(parts).toString(),
        });
        const text = typeof body === 'string' ? body : JSON.stringify(body);
        response.writeHead(status, { 'content-type': typeof body === 'string' ? 'text/plain; charset=utf-8' : 'application/json', ...headers }).end(text);
    });
    const proxy = createProxy();
    proxy.on('connect', ({ url }, socket, head) => {
        const [host, port] = url.split(':');
        socket.on('error', () => socket.destroy());
        if (Object.hasOwn(hosts, host)) {
            socket.write(CONNECTED);
            socket.unshift(head);
            service.emit('connection', socket);

            return;
        }
        const outside = connect(Number(port), host, () => {
            socket.write(CONNECTED);
            outside.write(head);
            outside.pipe(socket).pipe(outside);
        });
        outside.on('error', () => socket.destroy());
    });
    const { hostname } = new URL(process.env.ADZERCMS_URL);
    proxy.listen(0, hostname, () => process.stdout.write(`http://${hostname}:${proxy.address().port}\n`));
};

if (require.main === module) {
    serve(require(process.argv[2]));
}

module.exports = { platform };
