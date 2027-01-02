const PICK = '[data-pick]';
const TOOLED = '[data-tools]';

const picks = list => [...list.querySelectorAll(`tbody ${PICK}`)];
const checked = list => picks(list).filter(box => box.checked).map(box => box.closest('tr'));
const rowAct = (row, act) => row.querySelector(`[data-act="${CSS.escape(act)}"]`);

// ACMS-UI-0309
export const offers = (row, act) => row.dataset.acts?.split(' ').includes(act) ?? rowAct(row, act) !== null;

// ACMS-UI-0310
export const pickedRows = list => {
    const rows = checked(list);

    return rows.length ? rows : [...list.querySelectorAll('tbody tr[aria-current]')];
};

// ACMS-UI-0311
export const namesOf = source => {
    const act = source.dataset.tool;
    const rows = act === undefined ? [source.closest('tr')] : pickedRows(source.closest(TOOLED)).filter(row => offers(row, act));

    return rows.map(row => row?.querySelector(PICK)?.dataset.name).filter(Boolean);
};

// ACMS-UI-0277
export const arm = list => {
    const rows = pickedRows(list);
    const all = list.querySelector(`thead ${PICK}`);
    if (all) {
        const count = checked(list).length;
        all.checked = count > 0 && count === picks(list).length;
        all.indeterminate = count > 0 && !all.checked;
    }
    list.querySelectorAll('[data-tool]').forEach(tool => {
        const isSole = tool.dataset.many === undefined;
        tool.disabled = !rows.some(row => offers(row, tool.dataset.tool)) || (isSole && rows.length > 1);
    });
    // ACMS-UI-0285
    list.querySelectorAll('.table-tools .menu').forEach(menu => {
        list.querySelector(`[popovertarget="${menu.id}"]`).disabled = !menu.querySelector('[data-tool]:enabled');
    });
};

export const tooled = scope => [scope, ...scope.querySelectorAll(TOOLED)].filter(node => node.matches?.(TOOLED)).forEach(arm);

document.addEventListener('change', event => {
    const pick = event.target.closest?.(PICK);
    if (!pick) {
        return;
    }
    const list = pick.closest(TOOLED);
    if (pick.closest('thead')) {
        picks(list).forEach(box => {
            box.checked = pick.checked;
        });
    }
    arm(list);
});

document.addEventListener('click', event => {
    const tool = event.target.closest?.('[data-tool]:not([data-many])');
    if (tool) {
        rowAct(pickedRows(tool.closest(TOOLED))[0], tool.dataset.tool)?.click();
    }
});
