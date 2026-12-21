const decoded = value => new TextDecoder().decode(Uint8Array.from(atob(value), symbol => symbol.charCodeAt(0)));

document.addEventListener('click', event => {
    const button = event.target.closest('[data-phone]');
    if (button) {
        const link = document.createElement('a');
        link.href = decoded(button.dataset.dial);
        link.textContent = decoded(button.dataset.phone);
        button.parentElement.replaceChildren(link);
    }
});
