const run = process.env.ADZERCMS_RUN;
if (!run) {
    throw new Error('ADZERCMS_RUN is not set: the runner gives the run its directory');
}

module.exports = { results: `${run}/results`, session: `${run}/operator.json` };
