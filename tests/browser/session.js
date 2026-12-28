const run = process.env.ADZERCMS_RUN;
if (!run) {
    throw new Error('ADZERCMS_RUN is not set: the runner gives the run its directory');
}

const nodes = (process.env.ADZERCMS_HOSTS ?? '').split(/\s+/).filter(Boolean);

module.exports = { nodes, results: `${run}/results`, session: `${run}/operator.json` };
