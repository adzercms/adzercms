export const reveal = item => {
    const row = item.parentElement;
    const [place, box] = [row.getBoundingClientRect(), item.getBoundingClientRect()];
    row.scrollBy(box.left - place.left - (row.clientWidth - box.width) / 2, box.top - place.top - (row.clientHeight - box.height) / 2);
};
