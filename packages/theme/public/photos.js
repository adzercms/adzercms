document.addEventListener('click', event => {
    const photo = event.target.closest('a[data-zoom]');
    if (photo && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        event.preventDefault();
        import('adzercms/gallery').then(({enlarge}) => enlarge(photo));
    }
});

if (document.querySelector('[data-gallery] [data-dot]')) {
    import('adzercms/gallery');
}
