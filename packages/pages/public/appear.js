const watcher = new IntersectionObserver(entries => {
    for (const {target, isIntersecting} of entries) {
        if (isIntersecting) {
            watcher.unobserve(target);
            target.dataset.appearing = '';
        }
    }
});

const watch = () => document.getAnimations()
    .filter(({animationName, playState}) => animationName?.startsWith('appear-') && playState === 'paused')
    .forEach(({effect}) => watcher.observe(effect.target));

document.documentElement.dataset.appears = '';
watch();
addEventListener('resize', watch);
