const faults = (page) => {
    const caught = [];
    page.on('console', (message) => message.type() === 'error' && caught.push(message.text()));
    page.on('pageerror', (error) => caught.push(error.message));

    return caught;
};

module.exports = { faults };
