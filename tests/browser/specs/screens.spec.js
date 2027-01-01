const { test, expect } = require('@playwright/test');
const { arrived, listen } = require('../arrival');
const { WALK, guest, tour, unnamed, walk } = require('../crawl');

const MIDDLE = 1024;

const measure = () => {
    const width = document.documentElement.clientWidth;
    const seen = (el) => el.checkVisibility();
    const named = (el) => `${el.tagName.toLowerCase()}.${(el.className || '').toString().split(' ')[0]}`;
    const scrolled = (el) => {
        for (let node = el.parentElement; node; node = node.parentElement) {
            if (getComputedStyle(node).overflowX !== 'visible') {
                return true;
            }
        }
        return false;
    };
    const pinned = (el) => {
        const cell = el.querySelector('tbody :is(th, td)');

        return cell !== null && getComputedStyle(cell).position === 'sticky';
    };
    const outside = [...document.querySelectorAll('body *')]
        .filter(seen)
        .filter((el) => Math.round(el.getBoundingClientRect().right) > width + 1)
        .filter((el) => !scrolled(el))
        .map(named);

    const stretched = [...document.querySelectorAll('input[type="radio"], input[type="checkbox"]')]
        .filter(seen)
        .filter((el) => {
            const box = el.getBoundingClientRect();

            return box.width > 32 || box.height > 32;
        })
        .map((el) => `${el.type}[${el.name || '—'}]`);

    const bare = [...document.querySelectorAll('fieldset')]
        .filter(seen)
        .filter((el) => getComputedStyle(el).borderTopStyle === 'groove')
        .map((el) => `${el.closest('[id]')?.id ?? 'fieldset'} «${el.innerText.trim().split('\n')[0]}»`);

    const native = [...document.querySelectorAll('input[type="file"]')]
        .filter(seen)
        .filter((el) => el.closest('.file-field') === null)
        .map((el) => el.name || '—');

    const spilled = [...document.querySelectorAll('.fields label')]
        .filter(seen)
        .filter((el) => el.clientWidth > 0 && el.scrollWidth > el.clientWidth + 1)
        .map((el) => `«${el.innerText.trim().split('\n')[0]}» +${el.scrollWidth - el.clientWidth}px`);

    const short = [...document.querySelectorAll('.fields')]
        .filter(seen)
        .map((el) => ({ el, places: [...el.querySelectorAll(':scope > :not(.field-group), :scope > .field-group > *')].filter((place) => seen(place) && !place.matches('.field-wide, .text-values')).map((place) => place.getBoundingClientRect()) }))
        .filter(({ places }) => places.length > 0 && places.length < 4 && places.every(({ top }) => top === places[0].top))
        .map(({ el, places }) => ({ el, gap: Math.round(el.getBoundingClientRect().right - parseFloat(getComputedStyle(el).paddingRight) - Math.max(...places.map(({ right }) => right))) }))
        .filter(({ gap }) => gap > 4)
        .map(({ el, gap }) => `«${el.innerText.trim().split('\n')[0]}» ${gap}px`);

    const title = (el) => [...el.childNodes].filter((node) => !node.classList?.contains('count')).map((node) => node.textContent).join('').trim().toLowerCase();
    const titles = [...document.querySelectorAll('.card-head h1, .tabs .tab.active')].filter(seen).map(title);
    const echoed = [...document.querySelectorAll('.section-head h3')]
        .filter((el) => seen(el) && titles.includes(title(el)))
        .map((el) => `«${el.innerText.trim()}»`);

    const listed = '.panel-content [id$="-data"], .panel-content .table-responsive';
    const crowded = [...new Set([...document.querySelectorAll(listed)]
        .filter((el) => seen(el) && el.closest('details, dialog') === null && el.parentElement.closest(listed) === null)
        .map((el) => el.closest('[role="group"]') ?? el))]
        .map((el) => el.closest('[id]')?.id ?? 'table');

    const stacked = [...document.querySelectorAll('.panel-content .tabs')]
        .filter((el) => seen(el) && el.closest('details, dialog') === null)
        .map((el) => `«${el.querySelector('.tab.active')?.innerText.trim() ?? '—'}»`);

    const followed = [...document.querySelectorAll('.table-responsive thead tr')]
        .filter(seen)
        .map((row) => [...row.children].filter((head) => head.textContent.trim() !== ''))
        .filter((heads) => heads.slice(0, -1).some((head) => /[?&](\w+_)?sort=(state|status)(&|$)/.test(head.querySelector('a')?.getAttribute('href') ?? '')))
        .map((heads) => `«${heads.at(-1).textContent.trim()}»`);

    const cells = [...document.querySelectorAll('td, th')]
        .filter(seen)
        .filter((el) => getComputedStyle(el).display !== 'table-cell')
        .map(named);

    const lists = [...document.querySelectorAll('.table-responsive')]
        .filter((el) => seen(el) && el.scrollWidth > el.clientWidth + 1 && !pinned(el))
        .map((el) => {
            const rows = [...el.querySelectorAll('tbody tr')];
            const columns = [...el.querySelectorAll('thead th')]
                .map((th, index) => ({ th, index }))
                .filter(({ th }) => seen(th))
                .map(({ th, index }) => {
                    const word = rows.flatMap((tr) => (tr.children[index]?.innerText ?? '').split(/\s+/))
                        .reduce((longest, token) => (token.length > longest.length ? token : longest), '');

                    return `${th.textContent.trim() || th.className.split(' ')[0] || '—'} ${Math.round(th.getBoundingClientRect().width)}${word ? ` «${word.slice(0, 32)}»` : ''}`;
                });

            return `${el.closest('[id]')?.id ?? 'table'} +${el.scrollWidth - el.clientWidth}px [${columns.join(', ')}]`;
        });

    const cropped = [...document.querySelectorAll('iframe[data-fit]')]
        .filter(seen)
        .map((el) => ({ el, sheet: el.contentDocument.documentElement }))
        .filter(({ sheet }) => sheet.scrollWidth > sheet.clientWidth)
        .map(({ el, sheet }) => `${el.id} +${sheet.scrollWidth - sheet.clientWidth}px`);

    const floor = innerHeight - ([...document.querySelectorAll('.bottom-nav')].find(seen)?.offsetHeight ?? 0);
    const afloat = [...document.querySelectorAll('body :last-child')]
        .filter((el) => seen(el) && getComputedStyle(el).position === 'sticky' && getComputedStyle(el).bottom !== 'auto' && !scrolled(el))
        .filter((el) => {
            const { top, bottom } = el.parentElement.getBoundingClientRect();

            return top + el.offsetHeight <= floor && bottom > floor + 1;
        })
        .map((el) => ({ el, gap: Math.round(floor - el.getBoundingClientRect().bottom) }))
        .filter(({ gap }) => Math.abs(gap) > 1)
        .map(({ el, gap }) => `${named(el)} ${gap}px`);

    const counted = new Map();
    document.querySelectorAll('[id]').forEach((el) => counted.set(el.id, (counted.get(el.id) ?? 0) + 1));

    const logo = document.querySelector('.header-logo');
    const column = [...document.querySelectorAll('.panel-sidebar .nav-item, .panel-content > *')].find(seen);
    const left = column?.getBoundingClientRect().left ?? 0;

    return {
        edge: logo && left > 0 ? Math.round(left - logo.getBoundingClientRect().left) : 0,
        repeated: [...counted].filter(([, count]) => count > 1).map(([id]) => id).slice(0, 4),
        overflow: document.documentElement.scrollWidth - width,
        outside: [...new Set(outside)].slice(0, 4),
        stretched: [...new Set(stretched)].slice(0, 4),
        bare: [...new Set(bare)].slice(0, 4),
        native: [...new Set(native)].slice(0, 4),
        spilled: [...new Set(spilled)].slice(0, 4),
        short: [...new Set(short)].slice(0, 4),
        echoed: [...new Set(echoed)].slice(0, 4),
        cells: [...new Set(cells)].slice(0, 4),
        crowded: crowded.length > 1 ? crowded : [],
        stacked: stacked.length > 1 ? stacked : [],
        followed: [...new Set(followed)].slice(0, 4),
        lists,
        cropped,
        afloat,
    };
};

const unfold = () => {
    const closed = document.querySelectorAll('details:not([open])');
    closed.forEach((el) => { el.open = true; });

    return closed.length > 0;
};

const drawn = (page) => page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))));

const defects = ({ edge, repeated, overflow, outside, stretched, bare, native, spilled, short, echoed, cells, crowded, stacked, followed, lists, cropped, afloat }) => [
    overflow > 0 || outside.length > 0 ? `+${overflow}px ${outside.join(', ')}` : null,
    edge !== 0 ? `column ${edge}px off the logo` : null,
    stretched.length > 0 ? `stretched switch — ${stretched.join(', ')}` : null,
    bare.length > 0 ? `fieldset in the frame of the browser — ${bare.join(', ')}` : null,
    native.length > 0 ? `file input of the browser — ${native.join(', ')}` : null,
    spilled.length > 0 ? `label wider than its field — ${spilled.join(', ')}` : null,
    short.length > 0 ? `row of fields short of the edge — ${short.join(', ')}` : null,
    echoed.length > 0 ? `heading repeats the title or the open tab — ${echoed.join(', ')}` : null,
    cells.length > 0 ? `table cell out of the cell role — ${cells.join(', ')}` : null,
    crowded.length > 0 ? `several lists on one page — ${crowded.join(', ')}` : null,
    stacked.length > 0 ? `several rows of tabs on one page — ${stacked.join(', ')}` : null,
    followed.length > 0 ? `column after the status — ${followed.join(', ')}` : null,
    lists.length > 0 ? `list scrolls sideways — ${lists.join(', ')}` : null,
    cropped.length > 0 ? `document wider than its frame — ${cropped.join(', ')}` : null,
    afloat.length > 0 ? `bar off the bottom of the window — ${afloat.join(', ')}` : null,
    repeated.length > 0 ? `repeated id — ${repeated.join(', ')}` : null,
].filter((defect) => defect !== null);

const laidOut = (faults) => async (page, path) => {
    const found = new Set([...await arrived(page), ...defects(await page.evaluate(measure))]);

    if (await page.evaluate(unfold)) {
        await drawn(page);
        defects(await page.evaluate(measure)).forEach((defect) => found.add(defect));
    }

    const wide = page.viewportSize();
    if (wide.width > MIDDLE) {
        await page.setViewportSize({ ...wide, width: MIDDLE });
        await drawn(page);
        const { lists } = await page.evaluate(measure);
        await page.setViewportSize(wide);

        if (lists.length > 0) {
            found.add(`list scrolls sideways at ${MIDDLE}px — ${lists.join(', ')}`);
        }
    }

    faults.push(...[...found].map((defect) => `${path}: ${defect}`));

    return false;
};

test('[ACMS-TEST-0016][ACMS-TEST-0017][ACMS-TEST-0071][ACMS-TEST-0114][ACMS-TEST-0160][ACMS-TEST-0169][ACMS-TEST-0196][ACMS-TEST-0198][ACMS-TEST-0199][ACMS-TEST-0200][ACMS-TEST-0201][ACMS-TEST-0210][ACMS-TEST-0217][ACMS-UI-0045][ACMS-UI-0261][ACMS-UI-0282] screens come whole and fit the window width with a clean console', async ({ page }) => {
    test.setTimeout(900000);
    await page.addInitScript(listen);

    const faults = [];
    await walk(page, faults, laidOut(faults));

    expect(faults, 'screen defects').toEqual([]);
});

test.describe('site', () => {
    test.use(guest);

    test('[ACMS-TEST-0218][ACMS-TEST-0217][ACMS-UI-0282] pages of the site come whole with a clean console', async ({ page }) => {
        test.skip(unnamed, 'ADZERCMS_PATHS names no page of the site');
        test.setTimeout(900000);
        await page.addInitScript(listen);

        const faults = [];
        const seen = await tour(page, faults, async (_, path) => {
            faults.push(...(await arrived(page)).map((defect) => `${path}: ${defect}`));

            return false;
        });

        expect.soft(seen.length, 'the walk hits its limit — part of the site stays unseen').toBeLessThan(WALK.limit);
        expect(faults, 'page defects').toEqual([]);
    });
});
