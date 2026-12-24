import grapesjs from 'grapesjs';
import ru from 'grapesjs/locale/ru';
import htmx from 'htmx.org';
import {write, written} from 'adzercms/editor';

const PART = 'frame-part';
const BLOCKS = 'page-blocks';
const BLOCK = 'ready-block';
const FIELD = 'ready-text';
const PATH = 'data-field';
const FIELD_TYPE = 'data-field-type';
const PLAIN = 'plaintext-only';
const BODY = 'free-body';
const TEXT = 'free-text';
const PICTURE = 'free-picture';
const VIDEO = 'free-video';
const ICON = 'free-icon';
const BUTTON = 'free-button';
const LINE = 'free-line';
const RECTANGLE = 'free-rectangle';
const CIRCLE = 'free-circle';
const LEAD = 'free-lead';
const BOX = 'free-box';
const GALLERY = 'free-gallery';
const HINT = 'free-hint';
const FIGURES = new Set([RECTANGLE, CIRCLE]);
const COMPACT = new Set([BUTTON, ICON, HINT, ...FIGURES]);
const ELEMENTS = new Set([TEXT, PICTURE, GALLERY, VIDEO, LINE, ...COMPACT, LEAD, BOX]);
const HOLDERS = new Set([BODY, BOX]);
const SKIPPED = 'script, template, noscript';
const SHEETS = 'link[rel="stylesheet"]';
const HEAD = 'link[rel="preload"], style';
const LOCKED = {selectable: false, hoverable: false, highlightable: false, draggable: false, droppable: false, removable: false, copyable: false, layerable: false, editable: false, stylable: false, badgable: false};
const UNAVAILABLE = 'builder-unavailable';
const FREE_BODY = 'site-free-body';
const LIVE = `.${FREE_BODY}, [${PATH}]`;
const KEY = 'data-element';
const TOKEN = '_token';
const DELETE = 'core:component-delete';
const VALUES = 'builder-values';
const UP = 'builder-up';
const DOWN = 'builder-down';
const COPY = 'builder-copy';
const KEEP = 'builder-keep';
const ADD = 'builder-add';
const OWN = new Set([VALUES, UP, DOWN, COPY, KEEP, ADD]);
const SAVED = 'saved';
const ALL = 'all';
const FILLING = {display: 'grid', gridTemplateColumns: 'minmax(0, 1fr)', alignContent: 'safe center', minHeight: '100vh'};
const CLIPPED = {overflow: 'hidden', scrollbarGutter: 'auto'};
const ASKED = {headers: {'X-Requested-With': 'XMLHttpRequest'}};
const KEPT = new Set(['tlb-move', 'tlb-delete']);
const OPEN = 'background';
const JSON_TYPE = 'application/json';
const FRESH = 'block-new-';
const PICTURE_ASSET = 'image';
const FILES = 'files';
const PARAGRAPHS = new Set(['p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote']);
const ADDRESS = /^url\("([^"]*)"\)$/;
const IMAGE = 'background-image';
const PHOTO = 'picture';
const GRADIENT = 'gradient';
const SHAPE = 'shape';
const ANGLE = 'angle';
const STOPS = 'stops';
const FONT = 'font-family';
const FACE = 'face';
const SHADING = 'rgba(0,0,0,0), rgba(0,0,0,0.5)';
const CAST = {x: '0px', y: '4px', blur: '20px', spread: '0px', color: 'rgba(0,0,0,0.2)'};
const TURN = 'rotate';
const UNSET = {id: '', label: '—'};
const COVER = {'background-size': 'cover', 'background-position': 'center', 'background-repeat': 'no-repeat'};
const PLACE = 'place';
const FREE = 'absolute';
const DRAG = 'core:component-drag';
const HEIGHT = 'min-height';
const EDGES = {tc: 0, tr: 45, cr: 90, br: 135, bc: 180, bl: 225, cl: 270, tl: 315};
const CURSORS = ['ns-resize', 'nesw-resize', 'ew-resize', 'nwse-resize'];
const TOOLS = 'canvas:tools:update';
const STYLED = 'style:property:update';
const CROPPED = new Set([PICTURE, GALLERY, VIDEO, RECTANGLE, BOX]);
const EVEN = ['height', HEIGHT];
const SHAPED = {[CIRCLE]: [...EVEN, 'border-radius'], [ICON]: EVEN, [HINT]: EVEN};
const SPAN = 480;
const ARROWS = {left: [-1, 0], right: [1, 0], up: [0, -1], down: [0, 1]};
const LEAP = 10;
const FRAME = '.gjs-frame-wrapper';
const SELECTING = 'command:run:select-comp';
const LAYER = 'z-index';
const VEIL = '--visibility';
const HIDDEN = 'hidden';
const SHOWN = 'shown';
const LOOKS = {[HIDDEN]: 'linear-gradient(#0006,#0006)', [SHOWN]: 'none'};
const APPEAR = '--appear';
const DELAY = 'animation-delay';
const NEEDS = {[DELAY]: APPEAR, '--pin-after': '--pin'};
const APPEARING = 'data-appearing';
const DISPLAY = 'display';
const LAYERS = {raise: at => at + 1, lower: at => at - 1, front: (at, last) => last, back: () => 0};
const ACTION = 'data-action';
const STILL = '';
const HOVER = 'hover';
const LINK_HOVER = 'link-hover';
const STATES = {[STILL]: '', [HOVER]: 'hover', [LINK_HOVER]: 'is(*) a:hover'};
const PASSAGE = 'text-link';
const MARKS = ['bold', 'italic', 'link'];
const ADDRESSES = '/, https://, tel:, mailto:, #lead';
const LINK = 'href';
const TAB = 'target';
const NEW = '_blank';
const SAME = '_self';
const OUTSIDE = 'http';
const ZOOM = 'data-zoom';
const CLIP = 'address';
const EMBLEM = 'icon';
const TOPIC = 'topic';
const SLIDES = 'pictures';
const INTERVAL = 'interval';
const ENLARGED = 'zoom';
const WORDS = 'words';
const SAMPLE = 'e1';
const MARKED = 'circle-question-mark';
const FLAG = 'flag';
const LINES = 'lines';
const PICKED = 'picked';
const PROSE = 'prose';
const HEADING = 'site-heading';
const LEVEL = /^site-heading-(\d)$/;
const NAMED = `h1.${HEADING}, h2.${HEADING}:not([${KEY}]), .${HEADING}-1`;
const TITLE = 'site-title';
const AWAY = 'data-away';
const NAME = 'data-name';
const WINDOW = 'data-framed';
const FRAMED = 'window';
const PINNED = 'pin';
const ANCHORS = 'builder-anchors';
const HOVERED = {[TEXT]: LINK_HOVER, [PICTURE]: HOVER, [ICON]: HOVER, [HINT]: HOVER, [BUTTON]: HOVER, [RECTANGLE]: HOVER, [CIRCLE]: HOVER, [BOX]: HOVER};

const root = document.querySelector('[data-builder]');
const blocks = JSON.parse(root.dataset.blocks);
const screens = JSON.parse(root.dataset.screens);
const kinds = JSON.parse(root.dataset.types);
const sectors = JSON.parse(root.dataset.style);
const elements = JSON.parse(root.dataset.elements);
const traits = JSON.parse(root.dataset.traits);
const levels = JSON.parse(root.dataset.levels);
const intervals = JSON.parse(root.dataset.intervals);
const players = Object.entries(JSON.parse(root.dataset.players)).map(([pattern, player]) => [new RegExp(pattern), player]);
const pictures = JSON.parse(root.dataset.pictures);
const free = root.dataset.free;
const loose = kinds.find(kind => kind.type === free);
const actions = JSON.parse(root.dataset.actions);
const signs = kind => Object.fromEntries([...root.querySelectorAll(`template[data-${kind}]`)].map(one => [one.dataset[kind], one.innerHTML]));
const icons = signs('icon');
const glyphs = signs('glyph');
const canvas = root.querySelector('[data-canvas]');
const library = root.querySelector('[data-library]');
const tiles = library.querySelector('[data-tiles]');
const shelved = new Map();
const emblems = root.querySelector('[data-emblems]');
const hanging = root.querySelector('[data-hanging]');
const hung = hanging.querySelector('[data-photos]');
const galleries = new Map();
const keeping = root.querySelector('[data-keeping]');
const naming = keeping.querySelector('[data-keep-form]');
const unkept = keeping.querySelector('[data-keep-refusal]');
const listed = sectors.flatMap(({properties}) => properties);
const byProperty = Object.fromEntries(listed.map(one => [one.property, one]));
const byCarrier = Object.fromEntries(listed.map(one => [one.carrier, one]));
byProperty[VEIL].keywords.forEach(word => Object.assign(word, {css: LOOKS[word.id]}));
const painters = listed.filter(({kind}) => [PHOTO, GRADIENT].includes(kind)).map(({carrier}) => carrier);
const gradient = listed.find(({kind}) => kind === GRADIENT).carrier;
const grouped = group => sectors.find(({id}) => id === group).properties.map(({carrier}) => carrier);
const placement = grouped(PLACE);
const framing = grouped(FRAMED);
const pinning = grouped(PINNED);
const cast = JSON.parse(root.dataset.shadow);
const faces = JSON.parse(root.dataset.faces);
const anchors = new Set(blocks.map(block => block.anchor));
const record = document.getElementById('record');
const panel = root.querySelector('[data-pictures-panel]');
const refusal = panel.querySelector('[data-pictures-refusal]');
const settings = root.querySelector('[data-settings]');
const fields = settings.querySelector('form');
const states = root.querySelector('[data-states]');
const marks = root.querySelector('[data-marks]');
const target = marks.querySelector('[data-marks-link]');
const drawings = new Map();
const drawn = new WeakMap();
let writer = null;
let version = root.dataset.version;
let saved = '';
let agreed = null;
let leaving = false;
let editing = null;
let picking = null;
let gathering = false;
let fresh = 0;
let adding = null;
let kept = null;
let pointer = null;
let held = null;
let portrayed = false;

const page = new DOMParser().parseFromString(await (await fetch(root.dataset.frame, ASKED)).text(), 'text/html');
const end = page.querySelector('[data-builder-end]');
const holder = end.parentElement;

const attributes = element => Object.fromEntries([...element.attributes].map(({name, value}) => [name, value]));

const marked = ({name, window: framed}) => ({...(name ? {[NAME]: name} : {}), ...(framed ? {[WINDOW]: ''} : {})});

const nameOf = component => component.getAttributes()[NAME] ?? '';

const windowed = component => WINDOW in component.getAttributes();

const unnamed = () => {
    const taken = new Set(placed().map(nameOf));
    let number = 1;
    while (taken.has(`${FRAMED}-${number}`)) {
        number++;
    }

    return `${FRAMED}-${number}`;
};

const absent = block => {
    const note = document.createElement('p');
    note.textContent = `${block.label}: ${root.dataset.unavailable}`;

    return {type: BLOCK, tagName: 'section', attributes: {id: block.anchor, class: UNAVAILABLE, ...marked(block)}, content: note.outerHTML, name: block.label, block};
};

const outside = own => (own[LINK] ?? '').startsWith(OUTSIDE);

const apart = own => (own[TAB] ? own[TAB] === NEW : outside(own));

const linked = own => (own[LINK] ? {link: own[LINK], ...(apart(own) === outside(own) ? {} : {tab: apart(own)})} : {});

const linking = ({link, tab}) => ({...(link ? {[LINK]: link} : {}), ...(tab === undefined ? {} : {[TAB]: tab ? NEW : SAME})});

const address = {name: LINK, label: traits.link};

const tabbed = {
    type: FLAG,
    name: TAB,
    label: traits.tab,
    fits: own => Boolean(own[LINK]),
    getValue: ({component}) => apart(component.getAttributes()),
    setValue: ({component, value}) => component.addAttributes({[TAB]: value ? NEW : SAME}),
};

const zoomed = {
    type: FLAG,
    name: ZOOM,
    label: traits.zoom,
    fits: own => !own[LINK],
    getValue: ({component}) => ZOOM in component.getAttributes(),
    setValue: ({component, value}) => (value ? component.addAttributes({[ZOOM]: ''}) : component.removeAttributes(ZOOM)),
};

const role = level => (level ? `${HEADING} ${HEADING}-${level}` : PROSE);

const tagOf = level => (level ? `h${level}` : 'div');

const levelOf = component => component.getClasses().map(name => LEVEL.exec(name)?.[1]).find(Boolean) ?? '';

const levelled = {
    type: 'select',
    name: 'level',
    label: traits.level,
    options: levels,
    getValue: ({component}) => levelOf(component),
    setValue: ({component, value}) => {
        component.setClass(role(value));
        component.set('tagName', tagOf(value));
    },
};

const played = {
    name: CLIP,
    label: traits.video,
    changeProp: true,
    setValue: ({component, value}) => component.set({[CLIP]: new DOMParser().parseFromString(value, 'text/html').querySelector('iframe')?.src ?? value.trim()}),
};

const player = given => {
    const own = players.find(([pattern]) => pattern.test(given));

    return own ? [Object.assign(document.createElement('iframe'), {src: given.replace(...own), loading: 'lazy'})] : [];
};

const emblem = name => [...emblems.querySelector(`[data-emblem="${name}"]`).children].map(node => node.cloneNode(true));

const inert = nodes => nodes.filter(node => !node.matches(SKIPPED)).map(node => Object.assign(node.cloneNode(true), {inert: true}));

const lead = () => inert([...root.querySelector('[data-lead-drawing]').content.children]);

const nominal = {name: NAME, label: traits.name};

const standing = {
    type: FLAG,
    name: WINDOW,
    label: traits.window,
    fits: () => true,
    getValue: ({component}) => windowed(component),
    setValue: ({component, value}) => (value ? component.addAttributes(marked({name: nameOf(component) || unnamed(), window: true})) : component.removeAttributes(WINDOW)),
};

const picked = {type: 'button', name: EMBLEM, label: false, text: traits.icon, full: true, command: () => emblems.showModal()};

const exhibited = (nodes, holder) => nodes.forEach(node => {
    const own = node.kind === 'gallery' && holder.querySelector(`[${KEY}="${node.key}"]`);
    if (own) {
        galleries.set(JSON.stringify(node.pictures), [...own.children]);
    }
    exhibited(node.items ?? [], holder);
});

const exhibit = slides => inert(galleries.get(JSON.stringify(slides)) ?? []);

const unexhibited = async slides => {
    if (galleries.has(JSON.stringify(slides))) {
        return '';
    }
    const nodes = [{kind: 'gallery', key: SAMPLE, pictures: slides}];
    try {
        const response = await send(loose.draw, {stored: JSON.stringify({elements: JSON.stringify(nodes)})});
        const answer = await response.text();
        if (!response.ok) {
            return reason(answer);
        }
        exhibited(nodes, new DOMParser().parseFromString(JSON.parse(answer).html, 'text/html'));

        return '';
    } catch {
        return root.dataset.failed;
    }
};

const slide = ({name, caption = ''}) => {
    const row = root.querySelector('[data-slide]').content.firstElementChild.cloneNode(true);
    row.dataset.name = name;
    row.querySelector('img').src = source(name) ?? '';
    row.querySelector('input').value = caption;
    hung.append(row);
};

const gather = () => {
    gathering = true;
    editor.AssetManager.open({accept: root.dataset.accept, select: asset => {
        slide({name: asset.get('name')});
        editor.AssetManager.close();
    }});
};

const unhung = message => {
    const line = hanging.querySelector('[data-hang-refusal]');
    line.textContent = message;
    line.hidden = !message;
};

const hang = () => {
    unhung('');
    hung.replaceChildren();
    editor.getSelected().get(SLIDES).forEach(slide);
    hanging.showModal();
};

const arranged = {type: 'button', name: SLIDES, label: false, text: traits.pictures, full: true, command: hang};

const paced = {type: 'select', name: INTERVAL, label: traits.interval, options: intervals, changeProp: true};

const enlarged = {
    type: FLAG,
    name: ENLARGED,
    label: traits.zoom,
    changeProp: true,
    fits: () => true,
    setValue: ({component, value}) => component.set({[ENLARGED]: value}),
};

const worded = {type: LINES, name: WORDS, label: traits.text, changeProp: true};

const pictured = {type: PICKED, name: PHOTO, label: traits.picture, changeProp: true};

const previewed = (holder, name) => {
    const src = source(name);
    const preview = holder.querySelector('.picture-preview');
    const input = holder.querySelector(':scope > input[type="hidden"]');
    input.value = name;
    if (src) {
        preview.querySelector('img').src = src;
    }
    preview.hidden = !src;
    holder.querySelector('[data-picture-drop]').hidden = !src;

    return input;
};

const drawing = (property, draw) => ({
    init() {
        this.listenTo(this.model, `change:${property}`, this.onRender);
    },
    onRender() {
        this.el.replaceChildren(...draw(this.model.get(property)));
    },
});

const markup = paragraphs => paragraphs.map(runs => {
    const line = document.createElement('p');
    for (const run of runs) {
        let node = document.createTextNode(run.text);
        for (const [mark, tag] of [['italic', 'em'], ['bold', 'strong'], ['link', 'a']]) {
            if (run[mark]) {
                const wrap = document.createElement(tag);
                if (mark === 'link') {
                    Object.entries(linking(run)).forEach(([name, value]) => wrap.setAttribute(name, value));
                }
                wrap.append(node);
                node = wrap;
            }
        }
        line.append(node);
    }

    return line.outerHTML;
}).join('');

const source = name => pictures.find(one => one.name === name)?.src;

const located = src => `url("${src}")`;

const painted = own => ({...own, [IMAGE]: painters.some(carrier => own[carrier] ?? editor.StyleManager.getSelected()?.getStyle()[carrier]) ? root.dataset.paint : ''});

const faced = face => Object.fromEntries([FONT, ...faces].map(name => [name, face]));

const cleared = emptied => ({property, opts}) => opts.__clear && editor.StyleManager.addStyleTargets(emptied(property.getName()), opts);

const unpainted = cleared(name => painted({[name]: ''}));

const element = node => {
    const own = {[KEY]: node.key};
    const figure = type => ({type, attributes: {...own, ...linking(node), class: `site-free-figure site-${type}`}});

    return {
        text: () => ({type: TEXT, tagName: tagOf(node.level), attributes: {...own, class: role(node.level)}, components: markup(node.paragraphs)}),
        picture: () => ({type: PICTURE, attributes: {...own, ...linking(node), ...(node.zoom ? {[ZOOM]: ''} : {}), class: 'site-picture', alt: node.alt ?? ''}, ...(source(node.name) ? {src: source(node.name)} : {})}),
        video: () => ({type: VIDEO, attributes: {...own, class: 'site-free-video'}, [CLIP]: node.address}),
        gallery: () => ({type: GALLERY, attributes: {...own, class: 'site-free-gallery'}, [SLIDES]: node.pictures, [INTERVAL]: String(node.interval ?? ''), [ENLARGED]: Boolean(node.zoom)}),
        icon: () => ({type: ICON, attributes: {...own, ...linking(node), class: 'site-free-icon'}, [EMBLEM]: node.icon}),
        hint: () => ({type: HINT, attributes: {...own, class: 'site-free-icon site-free-hint'}, [EMBLEM]: node.icon, [WORDS]: node.text ?? '', [PHOTO]: node.picture ?? ''}),
        button: () => ({type: BUTTON, attributes: {...own, ...linking(node), class: 'button'}, components: [{type: 'textnode', content: node.label}]}),
        line: () => ({type: LINE, attributes: own}),
        rectangle: () => figure(RECTANGLE),
        circle: () => figure(CIRCLE),
        lead: () => ({type: LEAD, attributes: own, [TOPIC]: node.topic ?? ''}),
        box: () => ({type: BOX, attributes: {...own, ...linking(node)}, components: node.items.map(element)}),
    }[node.kind]();
};

const framed = (node, items) => {
    if (node.nodeType === Node.TEXT_NODE) {
        return {type: 'textnode', content: node.textContent};
    }
    if (node.nodeType !== Node.ELEMENT_NODE) {
        return null;
    }
    const own = {tagName: node.localName, attributes: {...attributes(node), ...(node.localName === 'details' ? {open: 'open'} : {})}};
    if (node.classList.contains(FREE_BODY)) {
        exhibited(items, node);

        return {...own, type: BODY, components: items.map(element)};
    }
    if (node.hasAttribute(PATH)) {
        return {...own, type: FIELD, content: node.innerHTML};
    }

    return node.querySelector(LIVE)
        ? {...own, type: PART, components: [...node.childNodes].map(child => framed(child, items)).filter(Boolean)}
        : {...own, type: PART, content: node.innerHTML};
};

const shape = (node, {values}) => ({attributes: attributes(node), components: [...node.childNodes].map(child => framed(child, JSON.parse(values.elements ?? '[]'))).filter(Boolean)});

const stateOf = ({type, values = {}}) => JSON.stringify([type, sorted(values)]);

const learned = (type, {values, anchor, html}, asked = values) => {
    const node = new DOMParser().parseFromString(html, 'text/html').getElementById(anchor);
    [asked, values].forEach(one => drawings.set(stateOf({type, values: one}), {values, node}));

    return node;
};

const place = (component, state) => {
    const {values, node} = drawings.get(state);
    const block = {...component.get('block'), values};
    const {attributes: own, components} = shape(node, block);
    drawn.set(component, stateOf(block));
    editor.UndoManager.skip(() => {
        component.components(components);
        component.setAttributes({...own, ...marked({name: nameOf(component), window: windowed(component)}), id: component.getId()});
        component.set({block});
    });
};

const redraw = async component => {
    const {type, values} = component.get('block');
    const kind = kinds.find(one => one.type === type);
    const state = stateOf({type, values});
    if (!kind || type === free || drawn.get(component) === state) {
        return;
    }
    if (!drawings.has(state)) {
        try {
            const response = await send(kind.draw, {stored: JSON.stringify(values), first: leading() === component ? '1' : ''});
            const answer = await response.text();
            if (!response.ok) {
                status(reason(answer), true);

                return;
            }
            learned(type, JSON.parse(answer), values);
            status('');
        } catch {
            status(root.dataset.failed, true);

            return;
        }
    }
    if (stateOf(component.get('block')) === state && editor.getEditing()?.closestType(BLOCK) !== component) {
        place(component, state);
    }
};

const ready = block => {
    const node = page.getElementById(block.anchor);
    if (!node) {
        return absent(block);
    }
    drawings.set(stateOf(block), {values: block.values, node});

    const {attributes: own, components} = shape(node, block);

    return {type: BLOCK, tagName: node.localName, attributes: {...own, ...marked(block)}, components, name: block.label, block};
};

const part = node => {
    if (node.nodeType === Node.TEXT_NODE) {
        return node.textContent.trim() === '' ? null : {type: 'textnode', content: node.textContent};
    }
    if (node.nodeType !== Node.ELEMENT_NODE || node.matches(SKIPPED) || anchors.has(node.id)) {
        return null;
    }

    const own = {tagName: node.localName, attributes: attributes(node)};
    if (node === holder) {
        const children = [...node.childNodes];
        const at = children.indexOf(end);

        return {...own, type: BLOCKS, name: root.dataset.title, components: [...children.slice(0, at).map(part), ...blocks.map(ready), ...children.slice(at + 1).map(part)].filter(Boolean)};
    }

    return node.contains(holder)
        ? {...own, type: PART, components: [...node.childNodes].map(part).filter(Boolean)}
        : {...own, type: PART, content: node.innerHTML};
};

const ask = (question, action) => {
    const form = root.querySelector('[data-ask]');
    agreed = action;
    form.dataset.confirm = question;
    form.requestSubmit();
};

const token = () => root.querySelector(`[name="${TOKEN}"]`).value;

const send = (address, fields = {}) => {
    const body = new FormData();
    Object.entries({[TOKEN]: token(), ...fields}).forEach(([name, value]) => body.set(name, value));

    return fetch(address, {method: 'POST', body});
};

const sorted = values => Object.fromEntries(Object.entries(values).sort(([one], [other]) => (one < other ? -1 : 1)));

const media = screen => (screen.media ? `(max-width: ${screen.media}px)` : '');

const reason = error => {
    try {
        return JSON.parse(error).message ?? root.dataset.failed;
    } catch {
        return root.dataset.failed;
    }
};

const turn = state => {
    editor.SelectorManager.setState(STATES[state]);
    for (const button of states.querySelectorAll('[data-state]')) {
        button.setAttribute('aria-pressed', String(button.dataset.state === state));
    }
};

const options = keywords => [UNSET, ...keywords.map(({css, label}) => ({id: css, label}))];

const field = ({carrier, label, kind, keywords, units, signed, still, hovers}) => ({
    property: carrier,
    label,
    full: true,
    fixedValues: keywords.map(({id}) => id),
    isVisible: ({component, sector}) => (editor.SelectorManager.getState() ? hovers : still && !component.get('unstylable')?.includes(carrier))
        && (![ANGLE, STOPS].includes(kind) || sector.getProperty(gradient).getProperty(SHAPE).getValue().includes(`var(${carrier})`))
        && (!framing.includes(carrier) || windowed(component))
        && (!pinning.includes(carrier) || (component.get('type') === BLOCK && !windowed(component)))
        && (!NEEDS[carrier] || !['', 'none'].includes(sector.getProperty(NEEDS[carrier]).getValue())),
    ...{
        color: {type: 'color', colorPicker: {showAlpha: true}},
        choice: {type: 'select', options: options(keywords)},
        picture: {
            type: 'composite',
            properties: [{type: 'file', id: 'src', property: `${carrier}-src`, full: true}],
            toStyle: ({src}, {name}) => painted(src ? {[name]: located(src), ...COVER} : {[name]: ''}),
            fromStyle: (style, {name}) => ({src: ADDRESS.exec(style[name] ?? '')?.[1] ?? ''}),
            onChange: unpainted,
        },
        gradient: {
            type: 'composite',
            properties: [{type: 'select', id: SHAPE, property: `${carrier}-${SHAPE}`, full: true, options: options(keywords)}],
            toStyle: ({[SHAPE]: shape}, {name, property}) => {
                const colors = property.collection.find(one => shape.includes(`var(${one.getName()})`) && one.getType() === 'stack');

                return painted({[name]: shape, ...(colors && !colors.hasLayers() ? {[colors.getName()]: SHADING} : {})});
            },
            fromStyle: (style, {name}) => ({[SHAPE]: style[name] ?? ''}),
            onChange: unpainted,
        },
        font: {
            type: 'composite',
            properties: [{type: 'select', id: FACE, property: `${carrier}-${FACE}`, full: true, options: options(keywords)}],
            toStyle: ({[FACE]: face}) => faced(face),
            fromStyle: (style, {name}) => ({[FACE]: style[name] ?? ''}),
            onChange: cleared(() => faced('')),
        },
        angle: {type: 'number', units, min: 0, max: 360},
        stops: {
            type: 'stack',
            emptyValue: '',
            preview: true,
            properties: [
                {type: 'color', id: 'color', property: `${carrier}-color`, full: true, default: '#000000', colorPicker: {showAlpha: true}},
                {type: 'number', id: 'at', property: `${carrier}-at`, label: root.dataset.place, full: true, units, fixedValues: [], min: 0, max: 100},
            ],
            toStyle: ({color, at}, {name}) => ({[name]: [color, at].filter(Boolean).join(' ')}),
        },
        shadow: {
            type: 'composite',
            properties: Object.keys(CAST).map(id => ({
                id,
                property: `${carrier}-${id}`,
                label: cast[id],
                ...(id === 'color' ? {type: 'color', full: true, colorPicker: {showAlpha: true}} : {type: 'number', units, fixedValues: [], ...(id === 'blur' ? {min: 0} : {})}),
            })),
            toStyle: (own, {name}) => ({[name]: Object.values(own).some(Boolean) ? Object.entries(CAST).map(([id, usual]) => own[id] || usual).join(' ') : ''}),
        },
        turn: {type: 'number', units, min: -360, max: 360},
        fraction: {type: 'slider', min: 0, max: 1, step: 0.01},
        order: {type: 'number', min: 0, max: 999},
        time: {type: 'number', units, min: 0, max: 9, step: 0.1},
        length: {type: 'number', units, ...(signed ? {} : {min: 0})},
    }[kind],
});

const fill = (component, entry = component.get('block'), at = null, carried = null) => {
    const first = component ? leading() === component : !entry.window && !container().components().some((one, index) => index < at && one.get('type') === BLOCK && !windowed(one));
    editing = {component, entry, at, carried};
    htmx.ajax('POST', component ? entry.dialog : entry.place ?? entry.dialog ?? entry.draw, {target: '#record', values: {[TOKEN]: token(), stored: JSON.stringify(component || entry.place ? entry.values : {}), first: first ? '1' : ''}});
};

const filled = answer => {
    const {component, entry, at, carried} = editing;
    const {values} = answer;
    const node = learned(entry.type, answer);
    editing = null;
    record.close();
    if (component) {
        component.set({block: {...entry, values}});
    } else {
        const block = {style: {}, ...entry, values: carried ? {...values, elements: JSON.stringify([carried])} : values, id: null, anchor: `${FRESH}${++fresh}`};
        const {attributes: own, components} = shape(node, block);
        const [added] = container().append({type: BLOCK, tagName: node.localName, name: block.label, attributes: {...own, ...(entry.window ? marked({name: unnamed(), window: true}) : {}), id: block.anchor}, components, block}, {at});
        dressed(added);
        editor.select(added);
        if (carried) {
            within(added).forEach(settle);
        }
    }
};

const lay = (own, pane, {label, icon}) => {
    const tile = root.querySelector('[data-tile]').content.firstElementChild.cloneNode(true);
    Object.assign(tile.dataset, own, {paneBody: `${ALL} ${pane}`});
    tile.querySelector('.builder-preview').innerHTML = glyphs[icon];
    tile.querySelector('button').textContent = label;
    tiles.append(tile);
};

const portrait = ({html, style}) => {
    const drawing = Object.assign(document.createElement('template'), {innerHTML: html}).content;
    drawing.querySelectorAll(SKIPPED).forEach(node => node.remove());
    const head = document.createElement('head');
    head.append(...[...page.head.querySelectorAll(`${SHEETS}, ${HEAD}`)].map(node => node.cloneNode(true)), Object.assign(document.createElement('style'), {textContent: style}));
    let shell = holder.cloneNode(false);
    Object.assign(shell.style, FILLING);
    shell.append(drawing);
    for (let outer = holder.parentElement; outer; outer = outer.parentElement) {
        const inner = shell;
        shell = outer.cloneNode(false);
        shell.append(...(outer === page.documentElement ? [head, inner] : [inner]));
    }
    Object.assign(shell.style, CLIPPED);

    return Object.assign(document.createElement('iframe'), {loading: 'lazy', srcdoc: `<!DOCTYPE html>${shell.outerHTML}`});
};

const portray = async () => {
    if (portrayed) {
        return;
    }
    portrayed = true;
    try {
        const {types, saved: own} = await (await fetch(root.dataset.previews, ASKED)).json();
        for (const tile of tiles.children) {
            const {libraryType, libraryOwn} = tile.dataset;
            const drawing = libraryOwn ? own[libraryOwn] : types[libraryType];
            if (drawing && !tile.querySelector('iframe')) {
                tile.querySelector('.builder-preview').replaceChildren(portrait(drawing));
            }
        }
    } catch {
        portrayed = false;
    }
};

const shelve = ({id, name, type, values, style, window: framed, question, drop}) => {
    const kind = kinds.find(one => one.type === type);
    const entry = {...kind, values, style, window: framed, place: kind.draw};
    const label = document.createElement('span');
    label.textContent = name;
    shelved.set(String(id), entry);
    editor.Blocks.add(`${SAVED}-${id}`, {
        label: label.outerHTML,
        media: glyphs[kind.icon],
        category: {id: SAVED, label: root.dataset.savedLabel},
        attributes: {'data-saved-block': id},
        content: {type: BLOCK, block: entry},
        render: ({el}) => {
            const button = Object.assign(document.createElement('button'), {type: 'button', className: 'builder-unkeep', title: actions.unkeep, innerHTML: icons.unkeep});
            button.addEventListener('mousedown', event => event.stopPropagation());
            button.addEventListener('click', () => ask(question, () => unshelve(id, drop)));
            el.append(button);
        },
    });
    lay({libraryOwn: id}, SAVED, {label: name, icon: kind.icon});
    portrayed = false;
};

const unshelve = async (id, drop) => {
    if (await send(drop).then(({ok}) => ok, () => false)) {
        editor.Blocks.remove(`${SAVED}-${id}`);
        tiles.querySelector(`[data-library-own="${id}"]`).remove();
        shelved.delete(String(id));
    } else {
        status(root.dataset.unkept, true);
    }
};

const refuse = message => {
    unkept.textContent = message;
    unkept.hidden = !message;
};

const settle = component => ({
    [PICTURE]: () => component.trigger('active'),
    [VIDEO]: () => {
        editor.select(component);
        component.getTrait(CLIP).view.getInputElem().focus();
    },
    [GALLERY]: () => {
        editor.select(component);
        hang();
        gather();
    },
    [ICON]: () => {
        editor.select(component);
        emblems.showModal();
    },
    [HINT]: () => {
        editor.select(component);
        component.getTrait(WORDS).view.getInputElem().focus();
    },
})[component.get('type')]?.();

const keyOf = component => component.getAttributes()[KEY];

const within = component => component.components().models.flatMap(child => [...(ELEMENTS.has(child.get('type')) ? [child] : []), ...within(child)]);

const keyed = component => {
    const block = component.closestType(BLOCK);
    const taken = new Set(block ? within(block).filter(other => other !== component).map(keyOf) : []);
    if (keyOf(component) && !taken.has(keyOf(component))) {
        return;
    }
    let number = 1;
    while (taken.has(`e${number}`)) {
        number++;
    }
    component.addAttributes({[KEY]: `e${number}`});
};

const runs = node => {
    const paragraphs = [];
    let line = [];
    const close = () => {
        if (line.length > 0) {
            paragraphs.push(line);
        }
        line = [];
    };
    const walk = (child, marks) => {
        if (child.nodeType === Node.TEXT_NODE) {
            const last = line.at(-1);
            if (child.textContent === '') {
                return;
            }
            if (last && last.bold === marks.bold && last.italic === marks.italic && last.link === marks.link && last.tab === marks.tab) {
                last.text += child.textContent;
            } else {
                line.push({text: child.textContent, ...marks});
            }

            return;
        }
        if (child.nodeType !== Node.ELEMENT_NODE) {
            return;
        }
        const name = child.localName;
        if (name === 'br') {
            close();

            return;
        }
        const own = {
            bold: marks.bold || name === 'b' || name === 'strong' || undefined,
            italic: marks.italic || name === 'i' || name === 'em' || undefined,
            link: marks.link,
            tab: marks.tab,
            ...(name === 'a' ? linked(attributes(child)) : {}),
        };
        if (PARAGRAPHS.has(name)) {
            close();
        }
        child.childNodes.forEach(next => walk(next, own));
        if (PARAGRAPHS.has(name)) {
            close();
        }
    };
    node.childNodes.forEach(child => walk(child, {}));
    close();

    return paragraphs.map(one => one.map(({text, bold, italic, link, tab}) => ({text, ...(bold ? {bold} : {}), ...(italic ? {italic} : {}), ...(link ? {link} : {}), ...(tab === undefined ? {} : {tab})})));
};

const words = (el, seam) => runs(el).map(line => line.map(({text}) => text).join('')).join(seam).trim();

const valueAt = (values, path) => {
    const [name, at, cell] = path.split('.');

    return cell === undefined ? values[name] : JSON.parse(values[name])[at][cell];
};

const valued = (values, path, value) => {
    const [name, at, cell] = path.split('.');
    if (cell === undefined) {
        const {[name]: before, ...rest} = values;

        return value ? {...values, [name]: value} : rest;
    }
    const rows = JSON.parse(values[name]);
    rows[at] = {...rows[at], [cell]: value};

    return {...values, [name]: JSON.stringify(rows)};
};

const linkShown = () => {
    const {href = ''} = writer.getAttributes('link');
    target.disabled = !href && writer.state.selection.empty;
    if (target.value !== href) {
        target.value = href;
    }
};

const compose = (el, text, {clientX: left, clientY: top}) => {
    writer = write(marks, {element: {mount: el}, content: text});
    writer.commands.setTextSelection(writer.view.posAtCoords({left, top})?.pos ?? 0);
    writer.view.focus();
    writer.on('transaction', linkShown);
    marks.hidden = false;
    linkShown();

    return () => written(writer);
};

const settled = el => {
    const {innerHTML} = el;
    writer.destroy();
    writer = null;
    marks.hidden = true;
    el.innerHTML = innerHTML;
};

const named = src => editor.AssetManager.getAll().find(asset => asset.getSrc() === src)?.get('name') ?? '';

const shown = properties => {
    const style = Object.fromEntries(Object.entries(properties)
        .filter(([property, value]) => byProperty[property].kind !== PHOTO || source(value))
        .map(([property, value]) => {
            const {carrier, kind, keywords} = byProperty[property];

            return [carrier, kind === PHOTO ? located(source(value)) : keywords.find(({id}) => id === value)?.css ?? value];
        }));

    return {...style, ...(painters.some(carrier => style[carrier]) ? {[IMAGE]: root.dataset.paint} : {}), ...(style[FONT] ? faced(style[FONT]) : {})};
};

const stored = properties => Object.fromEntries(properties.filter(([carrier]) => byCarrier[carrier]).map(([carrier, value]) => {
    const {property, kind, keywords} = byCarrier[carrier];

    return [property, kind === PHOTO ? named(ADDRESS.exec(value)?.[1] ?? '') : keywords.find(({css}) => css === value)?.id ?? value];
}));

const nodeOf = component => {
    const key = keyOf(component);
    const own = component.getAttributes();

    return {
        [TEXT]: () => ({kind: 'text', key, paragraphs: runs(component.getEl()), ...(levelOf(component) ? {level: Number(levelOf(component))} : {})}),
        [PICTURE]: () => ({kind: 'picture', key, name: named(component.get('src')), alt: own.alt ?? '', ...linked(own), ...(!own[LINK] && ZOOM in own ? {zoom: true} : {})}),
        [VIDEO]: () => ({kind: 'video', key, address: component.get(CLIP)}),
        [GALLERY]: () => ({kind: 'gallery', key, pictures: component.get(SLIDES), ...(component.get(INTERVAL) ? {interval: Number(component.get(INTERVAL))} : {}), ...(component.get(ENLARGED) ? {zoom: true} : {})}),
        [ICON]: () => ({kind: 'icon', key, icon: component.get(EMBLEM), ...linked(own)}),
        [HINT]: () => ({kind: 'hint', key, icon: component.get(EMBLEM), ...(component.get(WORDS) ? {text: component.get(WORDS)} : {}), ...(component.get(PHOTO) ? {picture: component.get(PHOTO)} : {})}),
        [BUTTON]: () => ({kind: 'button', key, label: component.getEl().textContent.trim(), link: '', ...linked(own)}),
        [LINE]: () => ({kind: 'line', key}),
        [RECTANGLE]: () => ({kind: 'rectangle', key, ...linked(own)}),
        [CIRCLE]: () => ({kind: 'circle', key, ...linked(own)}),
        [LEAD]: () => ({kind: 'lead', key, ...(component.get(TOPIC) ? {topic: component.get(TOPIC)} : {})}),
        [BOX]: () => ({kind: 'box', key, ...linked(own), items: component.components().map(nodeOf)}),
    }[component.get('type')]();
};

const box = component => component.getEl().getBoundingClientRect();

const computed = component => {
    const el = component.getEl();

    return el.ownerDocument.defaultView.getComputedStyle(el);
};

const turning = component => (component && ELEMENTS.has(component.get('type')) ? [component, ...turning(component.parent())] : []);

const tilt = component => turning(component).reduce((angle, one) => angle + (parseFloat(computed(one)[TURN]) || 0), 0);

const turned = ({x, y}, angle) => {
    const [cos, sin] = [Math.cos(angle * Math.PI / 180), Math.sin(angle * Math.PI / 180)];

    return {x: x * cos - y * sin, y: x * sin + y * cos};
};

const without = (components, property, measure) => {
    const styles = components.map(one => one.getEl().style);
    styles.forEach(style => style.setProperty(property, 'none'));
    const measured = measure();
    styles.forEach(style => style.removeProperty(property));

    return measured;
};

const upright = (component, measure) => without(turning(component), TURN, measure);

const sized = component => upright(component, () => {
    const {width, height} = box(component);

    return {width, height};
});

const share = (value, whole) => `${Number((value / whole * 100).toFixed(2))}%`;

const pixels = value => `${Math.round(value)}px`;

const rule = (component, screen, state = STILL) => editor.Css.getIdRule(component.getId(), {mediaText: media(screen), state: STATES[state]})?.getStyle() ?? {};

const current = () => screens.find(({id}) => id === editor.getDevice());

const cascaded = (component, name, last) => screens.slice(0, screens.indexOf(last) + 1).reduce((value, screen) => rule(component, screen)[name] || value, '');

const veiled = (component, screen = current()) => cascaded(component, VEIL, screen) === LOOKS[HIDDEN];

const dress = (component, style, {screen = current(), partial = false} = {}) =>
    component.setStyle({...rule(component, screen), ...style}, {mediaText: media(screen), state: STATES[STILL], avoidStore: partial});

const topmost = component => component.parent()?.get('type') === BODY;

const lifted = component => topmost(component) && computed(component).position === FREE;

const freed = (component, last) => cascaded(component, 'position', last) === FREE;

const spread = ({media: limit, width}) => (limit ? width : Math.max(width, canvas.clientWidth));

const on = (screen, measure) => {
    const {style} = editor.Canvas.getFrameEl().closest(FRAME);
    const {width, transition} = style;
    const view = editor.Canvas.getWindow();
    const {scrollY: top} = view;
    style.transition = 'none';
    style.width = pixels(spread(screen));
    const measured = measure();
    style.width = width;
    box(editor.getWrapper());
    view.scrollTo({top, behavior: 'instant'});
    style.transition = transition;

    return measured;
};

const spot = component => {
    const {left, top} = computed(component);

    return {left: parseFloat(left), top: parseFloat(top)};
};

const pulled = (component, size) => {
    const {style} = component.getEl();
    Object.assign(style, size);
    const {width, height} = sized(component);
    Object.keys(size).forEach(name => style.removeProperty(name));
    const [x, y] = [width - held.width, height - held.height];
    const moved = turned({x: held.edge.includes('l') ? -x : x, y: held.edge.includes('t') ? -y : y}, tilt(component));

    return {left: held.left + (moved.x - x) / 2, top: held.top + (moved.y - y) / 2};
};

const put = (component, {left, top, width}, options) => {
    const room = box(component.parent()).width;
    dress(component, {position: FREE, left: share(left, room), top: pixels(top), ...(width === undefined ? {} : {width: share(width, room)})}, options);
};

const loosen = (body, partial = false) => {
    const flowing = body.components().filter(one => !lifted(one));
    if (flowing.length === 0 && body.components().length > 0) {
        return [];
    }
    const block = body.closestType(BLOCK);
    const height = block.getEl().offsetHeight;
    const inside = one => upright(one, () => {
        const [own, whole] = [box(one), box(body)];

        return {left: own.left - whole.left, top: own.top - whole.top, width: own.width};
    });
    const places = flowing.map(inside);
    flowing.forEach((one, at) => {
        const {left, top, width} = places[at];
        put(one, {left: 0, top: 0, ...(one.get('type') === BUTTON ? {} : {width})}, {partial});
        const now = inside(one);
        put(one, {left: left - now.left, top: top - now.top}, {partial});
    });
    dress(block, {[HEIGHT]: pixels(height)}, {partial});

    return [...flowing, block];
};

const grow = body => {
    const block = body.closestType(BLOCK);
    for (const screen of screens) {
        const absent = within(body).filter(one => veiled(one, screen));
        const [height, lacking] = on(screen, () => without(absent, DISPLAY, () => [block.getEl().offsetHeight, Math.max(...body.components().filter(one => lifted(one) && !absent.includes(one)).map(one => box(one).bottom)) - box(body).bottom]));
        if (lacking >= 1) {
            dress(block, {[HEIGHT]: pixels(height + Math.ceil(lacking))}, {screen});
        }
    }
};

const layer = component => Number(computed(component).zIndex) || 0;

const restack = (component, move) => {
    const order = component.parent().components().filter(lifted).sort((one, other) => layer(one) - layer(other));
    const from = order.indexOf(component);
    order.splice(from, 1);
    order.splice(Math.max(0, Math.min(order.length, move(from, order.length))), 0, component);
    order.forEach((one, at) => layer(one) === at || dress(one, {[LAYER]: String(at)}));
};

const item = (action, command) => ({label: icons[action], attributes: {title: actions[action], [ACTION]: action}, command});

const tools = component => {
    const shown = component.get('toolbar');
    const own = shown.filter(({attributes: given}) => !Object.hasOwn(LAYERS, given?.[ACTION]));
    if (lifted(component) !== shown.length > own.length) {
        component.set({toolbar: lifted(component) ? [...Object.keys(LAYERS).map(action => item(action, `builder-${action}`)), ...own] : own}, {noUndo: true});
        component.emitUpdate('toolbar');
    }
};

const pointed = () => container().findType(BODY).find(body => {
    const {left, right, top, bottom} = box(body);

    return pointer.left >= left && pointer.left <= right && pointer.top >= top && pointer.top <= bottom;
});

const land = component => {
    const body = component.parent();
    const {left, top, width: room} = box(body);
    const natural = component.get('type') === BUTTON;
    const width = COMPACT.has(component.get('type')) ? box(component).width : Math.min(room, SPAN);
    const place = {left: Math.max(0, Math.min(pointer.left - left, room - width)), top: Math.max(0, pointer.top - top), ...(natural ? {} : {width})};
    const others = body.components().filter(one => one !== component);
    const widest = screens.find(screen => others.every(other => freed(other, screen)));
    put(component, place);
    if (widest.id !== editor.getDevice()) {
        const seen = others.filter(one => !veiled(one, widest));
        const under = seen.length > 0 ? on(widest, () => Math.max(...seen.map(one => box(one).bottom)) - box(body).top) : place.top;
        put(component, {...place, top: under}, {screen: widest});
    }
    for (const screen of screens) {
        const [own, front] = on(screen, () => [layer(component), Math.max(0, ...others.filter(lifted).map(layer))]);
        if (front > own) {
            dress(component, {[LAYER]: String(front)}, {screen});
        }
    }
    grow(body);
};

const edges = component => {
    const type = component.get('type');
    if (type === BLOCK && component.get('block').type === free) {
        return {keyHeight: HEIGHT, ...Object.fromEntries(Object.keys(EDGES).map(edge => [edge, edge === 'bc']))};
    }
    if (!ELEMENTS.has(type)) {
        return false;
    }
    const fixed = lifted(component) ? '' : 'tl';

    return {
        onStart: (event, {resizer}) => {
            turn(STILL);
            held = {edge: resizer.getSelectedHandler(), ...spot(component), ...sized(component)};
        },
        mousePosFetcher: event => turned(editor.Canvas.getMouseRelativePos(event), -tilt(component)),
        posFetcher: (el, options) => ({...editor.Canvas.getElementPos(el, options), ...(el === component.getEl() ? sized(component) : {})}),
        ...Object.fromEntries(Object.keys(EDGES).map(edge => [edge, ![...fixed].some(side => edge.includes(side)) && (CROPPED.has(type) || edge === 'cl' || edge === 'cr')])),
    };
};

const setup = editor => {
    const types = editor.DomComponents;
    const placing = {unstylable: placement, draggable: (source, target) => HOLDERS.has(target.get('type')) || (loose && target.get('type') === BLOCKS && !HOLDERS.has(source.parent()?.get('type'))), copyable: false};
    const holding = source => ELEMENTS.has(source.get('type'));
    const never = () => false;
    types.addType(PART, {model: {defaults: LOCKED}});
    types.addType(BLOCKS, {model: {defaults: {...LOCKED, layerable: true, droppable: source => source.get('type') === BLOCK || (loose && ELEMENTS.has(source.get('type')))}}});
    types.addType(BLOCK, {model: {
        defaults: {draggable: (source, target) => target.get('type') === BLOCKS, droppable: false, copyable: false, editable: false, unstylable: placement, traits: [nominal, standing]},
        init() {
            this.set('toolbar', [
                ...(this.get('block').dialog ? [item('edit', VALUES)] : []),
                item('up', UP),
                item('down', DOWN),
                item('copy', COPY),
                ...(kinds.some(({type}) => type === this.get('block').type) ? [item('keep', KEEP)] : []),
                item('add', ADD),
                ...this.get('toolbar').filter(one => KEPT.has(one.command) && !OWN.has(one.command)),
            ]);
            drawn.set(this, stateOf(this.get('block')));
            this.on('change:block', () => queueMicrotask(() => redraw(this)));
        },
    }});
    types.addType(FIELD, {extend: 'text', isComponent: never, model: {defaults: {...LOCKED, editable: true}}, view: {
        events: {dblclick: 'onActive', input: 'onInput', keydown: 'onKey'},
        onActive(event) {
            if (!this.canActivate().result) {
                return;
            }
            event.stopPropagation();
            const {el, model} = this;
            const {[PATH]: path, [FIELD_TYPE]: type} = model.getAttributes();
            if (type === 'markup') {
                this.reading = compose(el, valueAt(model.closestType(BLOCK).get('block').values, path), event);
            } else {
                this.reading = () => words(el, type === 'lines' ? '\n' : ' ');
                el.contentEditable = PLAIN;
                el.focus();
            }
            this.began = this.reading();
            this.toggleEvents(true);
        },
        onKey(event) {
            if (event.key === 'Enter' && !event.isComposing && this.model.getAttributes()[FIELD_TYPE] === 'text') {
                event.preventDefault();
                this.disableEditing();
            }
        },
        onDisable(event) {
            if (!event?.target?.closest?.('[data-marks]')) {
                this.disableEditing();
            }
        },
        disableEditing() {
            if (!this.rteEnabled) {
                return;
            }
            this.toggleEvents();
            const {el, model} = this;
            const value = this.reading();
            if (writer) {
                settled(el);
            } else {
                el.removeAttribute('contenteditable');
            }
            const component = model.closestType(BLOCK);
            const block = component.get('block');
            drawn.delete(component);
            if (value === this.began) {
                redraw(component);
            } else {
                component.set({block: {...block, values: valued(block.values, model.getAttributes()[PATH], value)}});
            }
        },
        syncContent: never,
    }});
    types.addType(BODY, {model: {defaults: {...LOCKED, highlightable: true, droppable: holding}}});
    types.addType(PASSAGE, {extend: 'link', isComponent: el => el.tagName === 'A', model: {defaults: {name: traits.link, locked: false, draggable: false, copyable: false, layerable: false, stylable: false, toolbar: [], traits: [address, tabbed]}}});
    const titled = type => ({name: elements.find(({kind}) => type === `free-${kind}`).label});
    types.addType(TEXT, {extend: 'text', isComponent: never, model: {defaults: {...placing, ...titled(TEXT), tagName: 'div', droppable: false, traits: [levelled]}}});
    types.addType(PICTURE, {extend: 'image', isComponent: never, model: {defaults: {...placing, ...titled(PICTURE), traits: [{name: 'alt', label: traits.alt}, address, tabbed, zoomed]}}});
    types.addType(VIDEO, {isComponent: never, model: {defaults: {...placing, ...titled(VIDEO), tagName: 'div', droppable: false, [CLIP]: '', traits: [played]}}, view: drawing(CLIP, player)});
    types.addType(ICON, {isComponent: never, model: {defaults: {...placing, ...titled(ICON), tagName: 'div', droppable: false, traits: [picked, address, tabbed]}}, view: drawing(EMBLEM, emblem)});
    types.addType(HINT, {isComponent: never, model: {defaults: {...placing, ...titled(HINT), tagName: 'div', droppable: false, [WORDS]: '', [PHOTO]: '', traits: [picked, worded, pictured]}}, view: drawing(EMBLEM, emblem)});
    types.addType(GALLERY, {isComponent: never, model: {defaults: {...placing, ...titled(GALLERY), tagName: 'div', droppable: false, [SLIDES]: [], [INTERVAL]: '', [ENLARGED]: false, traits: [arranged, paced, enlarged]}}, view: drawing(SLIDES, exhibit)});
    types.addType(BUTTON, {extend: 'link', isComponent: never, model: {defaults: {...placing, ...titled(BUTTON), droppable: false, traits: [address, tabbed]}}});
    types.addType(LINE, {isComponent: never, model: {defaults: {...placing, ...titled(LINE), tagName: 'hr', void: true, droppable: false, traits: []}}});
    for (const type of FIGURES) {
        types.addType(type, {isComponent: never, model: {defaults: {...placing, ...titled(type), tagName: 'div', droppable: false, traits: [address, tabbed]}}});
    }
    types.addType(LEAD, {isComponent: never, model: {defaults: {...placing, ...titled(LEAD), tagName: 'div', droppable: false, [TOPIC]: '', traits: [{name: TOPIC, label: traits.topic, changeProp: true}]}}, view: drawing(TOPIC, lead)});
    types.addType(BOX, {isComponent: never, model: {defaults: {...placing, ...titled(BOX), tagName: 'div', droppable: holding, traits: [address, tabbed]}}});

    Object.assign(editor.LayerManager, {
        isVisible: component => !veiled(component),
        setVisible(component, visible) {
            dress(component, {[VEIL]: ''});
            if (veiled(component) === visible) {
                dress(component, {[VEIL]: LOOKS[visible ? SHOWN : HIDDEN]});
            }
        },
    });

    editor.TraitManager.addType(FLAG, {
        noLabel: true,
        templateInput: '',
        createInput({trait}) {
            const label = document.createElement('label');
            label.className = 'builder-flag';
            label.append(Object.assign(document.createElement('input'), {type: 'checkbox'}), trait.getLabel());

            return label;
        },
        onChange() {
            this.model.setValue(this.getInputElem().control.checked);
        },
        onUpdate({elInput, trait, component}) {
            elInput.control.checked = trait.getValue();
            this.el.hidden = !trait.get('fits')(component.getAttributes());
        },
    });
    editor.TraitManager.addType(LINES, {
        createInput: () => Object.assign(document.createElement('textarea'), {rows: 4}),
        onUpdate({elInput, trait}) {
            elInput.value = trait.getValue();
        },
    });
    editor.TraitManager.addType(PICKED, {
        templateInput: '',
        createInput: () => root.querySelector('[data-picture-field]').content.firstElementChild.cloneNode(true),
        onChange() {
            this.model.setValue(this.getInputElem().querySelector(':scope > input[type="hidden"]').value);
        },
        onUpdate({elInput, trait}) {
            previewed(elInput, trait.getValue());
        },
    });
    editor.I18n.addMessages({[editor.I18n.getLocale()]: {styleManager: {fileButton: root.dataset.pick}, traitManager: {traits: {attributes: {[LINK]: {placeholder: ADDRESSES, list: ANCHORS}}}}}});
    editor.on('component:update:attributes component:update:classes', component => component.getTraits().forEach(trait => trait.view?.postUpdate()));
    editor.on(`component:update:attributes:${WINDOW}`, () => editor.StyleManager.upAll());

    editor.Commands.add('tlb-delete', {run: ed => {
        const component = ed.getSelected();
        if (component.get('type') === BLOCK) {
            ask(component.get('block').question, () => component.remove());
        } else {
            component.remove();
        }
    }});
    editor.Commands.add(VALUES, {run: ed => fill(ed.getSelected())});
    editor.Commands.add(UP, {run: ed => {
        const component = ed.getSelected();
        const before = placed()[placed().indexOf(component) - 1];
        if (before) {
            component.move(container(), {at: before.index()});
        }
    }});
    editor.Commands.add(DOWN, {run: ed => {
        const component = ed.getSelected();
        const after = placed()[placed().indexOf(component) + 1];
        if (after) {
            component.move(container(), {at: after.index() + 1});
        }
    }});
    editor.Commands.add(COPY, {run: ed => {
        const component = ed.getSelected();
        const copy = component.clone();
        copy.set('block', {...component.get('block'), id: null, anchor: copy.getId()});
        copy.removeAttributes(NAME);
        if (windowed(copy)) {
            copy.addAttributes({[NAME]: unnamed()});
        }
        ed.select(container().append(copy, {at: component.index() + 1})[0]);
    }});
    editor.Commands.add(KEEP, {run: ed => {
        kept = ed.getSelected();
        refuse('');
        naming.elements.name.value = kept.get('block').label;
        keeping.showModal();
        naming.elements.name.select();
    }});
    editor.Commands.add(ADD, {run: ed => {
        adding = ed.getSelected().index() + 1;
        library.showModal();
        library.querySelector('[data-pane]').click();
        portray();
    }});

    for (const [action, move] of Object.entries(LAYERS)) {
        editor.Commands.add(`builder-${action}`, {run: ed => restack(ed.getSelected(), move)});
    }
    const layered = component => component && ELEMENTS.has(component.get('type')) && tools(component);
    editor.on('component:select:before', layered);
    editor.on('frame:updated undo redo', () => layered(editor.getSelected()));
    editor.on(SELECTING, () => editor.getSelected()?.emitUpdate('toolbar'));

    editor.AssetManager.addType(PICTURE_ASSET, {view: {
        template() {
            return `<div class="${this.pfx}preview-cont">${this.getPreview()}</div>`;
        },
        onClick() {
            this.onDblClick();
        },
    }});
    editor.on('modal', ({open, content}) => {
        if (!open) {
            gathering = false;
            panel.close();
        } else if (!panel.open) {
            panel.querySelector('[data-pictures-body]').replaceChildren(content);
            refusal.hidden = true;
            panel.showModal();
        }
    });
    editor.on('asset:upload:start', () => {
        refusal.hidden = true;
    });
    editor.on('asset:upload:response', ({data}) => {
        pictures.push(...data);
        if (gathering) {
            data.forEach(slide);
            editor.AssetManager.close();
        }
    });
    editor.on('asset:upload:error', error => {
        refusal.textContent = reason(error);
        refusal.hidden = false;
    });

    editor.Commands.add(DRAG, class extends editor.Commands.get(DRAG).constructor {
        onStart() {
            this.opts.onStart?.(this._getDragData());
            this.loosened = loosen(this.target.parent(), true);
            this.from = spot(this.target);
        }

        getPosition() {
            return {x: this.from.left, y: this.from.top};
        }

        setPosition({x, y, end}) {
            put(this.target, {left: x, top: y}, {partial: !end});
            if (end) {
                this.loosened.forEach(one => dress(one, {}));
                grow(this.target.parent());
                setTimeout(() => this.em.set('_cmpDrag', 0));
            }
        }
    });
    for (const [arrow, [x, y]] of Object.entries(ARROWS)) {
        editor.Keymaps.add(`builder-${arrow}`, `${arrow}, shift+${arrow}`, (ed, sender, {event}) => {
            const component = ed.getSelected();
            if (component && lifted(component)) {
                event.preventDefault();
                const {left, top} = spot(component);
                const step = event.shiftKey ? LEAP : 1;
                put(component, {left: left + x * step, top: top + y * step});
                grow(component.parent());
            }
        });
    }
    editor.on('component:resize:init', options => {
        options.resizable = edges(options.component);
    });
    editor.on('component:resize:update', ({component, rect, style, updateStyle}) => {
        if (component.get('type') === BLOCK) {
            updateStyle({[HEIGHT]: pixels(rect.h)});

            return;
        }
        const room = sized(component.parent()).width;
        const size = {...('width' in style ? {width: share(rect.w, room)} : {}), ...('height' in style ? {height: pixels(rect.h)} : {})};
        if (lifted(component)) {
            const {left, top} = spot(component);
            const place = pulled(component, size);
            Object.assign(size, Math.abs(place.left - left) < 1 ? {} : {left: share(place.left, room)}, Math.abs(place.top - top) < 1 ? {} : {top: pixels(place.top)});
        }
        updateStyle(size);
    });
    editor.on(TOOLS, ({type, component}) => {
        if (type !== 'global') {
            return;
        }
        const frame = editor.Canvas.getResizerEl();
        const angle = tilt(component);
        const zoom = editor.Canvas.getZoomDecimal();
        const {width, height} = angle === 0 ? {} : sized(component);
        Object.assign(frame.style, angle === 0 ? {width: '', height: '', [TURN]: ''} : {width: `${width * zoom}px`, height: `${height * zoom}px`, [TURN]: `${angle}deg`});
        for (const [edge, bearing] of Object.entries(EDGES)) {
            frame.querySelector(`.gjs-resizer-h-${edge}`)?.style.setProperty('cursor', CURSORS[(Math.round((bearing + angle) / 45) % 4 + 4) % 4]);
        }
    });
    const outgrown = component => {
        const body = component?.closestType(BODY);
        if (body) {
            grow(body);
        }
    };
    const edited = ({to, opts}) => !Object.hasOwn(to, 'visible') && !opts.__up && !opts.avoidStore;
    editor.on(STYLED, change => edited(change) && queueMicrotask(() => {
        const component = editor.getSelected();
        outgrown(component);
        component?.getEl().ownerDocument.fonts.ready.then(() => outgrown(component));
    }));
    editor.on(STYLED, change => edited(change) && [APPEAR, DELAY].includes(change.property.getName()) && requestAnimationFrame(() => {
        const component = editor.getSelected();
        const el = component?.getEl();
        if (!el) {
            return;
        }
        el.removeAttribute(APPEARING);
        el.getBoundingClientRect();
        el.setAttribute(APPEARING, '');
        if (computed(component).animationName === 'none') {
            el.removeAttribute(APPEARING);
        } else {
            el.addEventListener('animationend', () => el.removeAttribute(APPEARING), {once: true});
        }
    }));
    editor.on('component:resize:end', ({component}) => outgrown(component));
    editor.on('rte:disable', ({model}) => outgrown(model));
    editor.on('component:update:classes', outgrown);
    editor.on('component:update:src', component => component.getEl()?.addEventListener('load', () => outgrown(component), {once: true}));

    editor.on('component:add', component => {
        if (ELEMENTS.has(component.get('type'))) {
            keyed(component);
            const own = SHAPED[component.get('type')] ?? [];
            component.set(topmost(component) ? {dmode: FREE, unstylable: own} : {dmode: '', unstylable: [...placement.filter(one => one !== TURN), ...own]}, {noUndo: true});
        }
    });
    editor.on('canvas:dragover', ({clientX, clientY}) => {
        pointer = {left: clientX, top: clientY};
    });

    const properties = root.querySelector('[data-properties]');
    const design = root.querySelector('[data-design]');
    editor.on('component:toggled', () => {
        const selected = editor.getSelected();
        properties.hidden = !selected?.getTraits().length;
        design.hidden = !selected?.get('stylable');
        settings.hidden = Boolean(selected);
        document.getElementById(ANCHORS).replaceChildren(...places().map(([value, label]) => Object.assign(document.createElement('option'), {value: `#${value}`, label})));
        const own = HOVERED[selected?.get('type')];
        states.hidden = !own;
        for (const button of states.querySelectorAll('[data-state]')) {
            button.hidden = ![STILL, own].includes(button.dataset.state);
        }
        turn(STILL);
    });

    editor.on('block:drag:start', () => editor.UndoManager.stop());
    editor.on('block:drag:stop', component => {
        const parent = component?.parent();
        const at = component?.index();
        if (component?.get('type') === BLOCK) {
            const entry = component.get('block');
            component.remove();
            editor.UndoManager.start();
            fill(null, entry, at);
        } else if (component && ELEMENTS.has(component.get('type'))) {
            const node = nodeOf(component);
            component.remove();
            editor.UndoManager.start();
            const body = parent.get('type') === BLOCKS ? pointed() : parent;
            if (!body) {
                fill(null, loose, at, node);
            } else if (body.get('type') === BODY) {
                loosen(body);
                const [added] = body.append(element(node));
                land(added);
                settle(added);
            } else {
                settle(parent.append(element(node), {at})[0]);
            }
        } else {
            editor.UndoManager.start();
        }
    });

    editor.on('canvas:frame:load:body', ({window: frame}) => {
        for (const {name, value} of page.documentElement.attributes) {
            frame.document.documentElement.setAttribute(name, value);
        }
        frame.document.head.append(...[...page.head.querySelectorAll(HEAD)].map(node => frame.document.importNode(node, true)));
    });

    editor.onReady(() => {
        const wrapper = editor.getWrapper();
        wrapper.set({selectable: false, hoverable: false, droppable: false});
        wrapper.addClass([...page.body.classList]);
        editor.Keymaps.remove(DELETE);
        editor.UndoManager.skip(() => placed().forEach(dressed));
        const eyes = () => placed().forEach(component => component.viewLayer?.updateVisibility());
        editor.on(`styleable:change:${VEIL} undo redo device:select`, eyes);
        eyes();
        editor.on('component:add component:remove component:update:classes component:update:attributes undo redo', () => queueMicrotask(entitle));
        entitle();
        kinds.forEach(kind => lay({libraryType: kind.type}, kind.category.id, kind));
        JSON.parse(root.dataset.saved).forEach(shelve);
        saved = JSON.stringify(documentOf());
    });
};

const pieces = elements.filter(({offered}) => offered).map(({kind, label}) => ({
    id: `free-${kind}`,
    label,
    media: glyphs[kind],
    attributes: {'data-element-kind': kind},
    category: root.dataset.elementsLabel,
    content: element({kind, key: '', paragraphs: [[{text: label}]], name: '', pictures: [], address: '', icon: kind === 'hint' ? MARKED : emblems.querySelector('[data-emblem]').dataset.emblem, label, link: kind === 'button' ? '/' : '', items: []}),
}));

const editor = grapesjs.init({
    container: canvas,
    height: '100%',
    width: 'auto',
    storageManager: false,
    undoManager: {trackSelection: false},
    telemetry: false,
    cssIcons: '',
    panels: {defaults: []},
    protectedCss: '',
    canvas: {frameStyle: 'html{scrollbar-gutter:auto}', styles: [...page.head.querySelectorAll(SHEETS)].map(link => link.href), notTextable: ['a:not([contenteditable="true"])', 'button', 'input:is([type="checkbox"], [type="radio"])']},
    canvasCss: `${root.dataset.base}@property ${VEIL}{syntax:"*";inherits:false;initial-value:none}[data-gjs-type="${BLOCK}"],[${KEY}]{mask-image:var(${VEIL})}[${KEY}].${HEADING}>p{margin:0}[${AWAY}] .${HEADING}{display:none}[${AWAY}]:not(.${TITLE}){padding-block:0}.${UNAVAILABLE}{padding:1rem;border:1px dashed;opacity:.6}.${FREE_BODY}:empty,[data-gjs-type="${BOX}"]:empty,[data-gjs-type="${VIDEO}"]:empty,[data-gjs-type="${GALLERY}"]:empty,[data-gjs-type="${LEAD}"]:empty{min-height:3rem;outline:1px dashed}[data-gjs-type="${VIDEO}"]>iframe{pointer-events:none}.${FREE_BODY}:empty{min-height:20rem}[${PATH}]{cursor:text}[${PATH}]:hover{outline:1px dashed;outline-offset:4px}[${PATH}][contenteditable]{outline:1px solid;outline-offset:4px;white-space:pre-wrap}[data-gjs-type="${BLOCK}"][${WINDOW}]{width:calc(100% - 2rem);margin-block:4rem;box-shadow:0 0 0 2rem var(--backdrop)}`,
    deviceManager: {default: screens[0].id, devices: screens.map(({id, media, width}) => ({id, name: id, width: `${width}px`, widthMedia: media ? `${media}px` : ''}))},
    mediaCondition: 'max-width',
    domComponents: {disableTextInnerChilds: child => !child.is(PASSAGE)},
    layerManager: {appendTo: root.querySelector('[data-layers]'), root: `[data-gjs-type="${BLOCKS}"]`, onRender: ({component, el}) => {
        el.querySelector('[data-toggle-visible]').hidden = component.get('type') !== BLOCK;
    }},
    styleManager: {appendTo: root.querySelector('[data-style-panel]'), sectors: sectors.map(({id, name, properties}) => ({id, name, open: id === OPEN, properties: properties.map(field)}))},
    traitManager: {appendTo: root.querySelector('[data-traits-panel]')},
    blockManager: {appendTo: root.querySelector('[data-palette]'), blocks: [...kinds.map(kind => ({id: kind.type, label: kind.label, media: glyphs[kind.icon], category: kind.category, attributes: {'data-type': kind.type}, content: {type: BLOCK, block: kind}})), ...pieces]},
    assetManager: {assets: pictures, upload: root.dataset.upload, uploadName: FILES, params: {[TOKEN]: token()}, showUrlInput: false},
    richTextEditor: {actions: MARKS.map(name => ({name, attributes: {title: actions[name]}}))},
    modal: {custom: true},
    selectorManager: {componentFirst: true, states: [{name: STATES[HOVER]}]},
    i18n: {locale: document.documentElement.lang, detectLocale: false, localeFallback: 'en', messages: {ru}},
    plugins: [setup],
    components: [...page.body.childNodes].map(part).filter(Boolean),
});

const container = () => editor.getWrapper().findType(BLOCKS)[0];
const placed = () => container().components().filter(component => component.get('type') === BLOCK);
const leading = () => placed().find(component => !windowed(component));
const places = () => [...elements.filter(({kind, offered}) => kind === 'lead' && offered).map(({kind, label}) => [kind, label]), ...placed().filter(nameOf).map(component => [nameOf(component), component.get('block').label])];
const entitle = () => {
    const title = container().components().find(one => one.getClasses().includes(TITLE))?.getEl();
    const main = placed().find(one => !windowed(one) && kinds.some(({type}) => type === one.get('block').type))?.getEl()?.querySelector(NAMED) ?? null;
    if (title) {
        title.classList.toggle(TITLE, !main || Boolean(title.querySelector('nav')));
        title.toggleAttribute(AWAY, Boolean(main));
    }
    for (const heading of placed().flatMap(within).filter(one => levelOf(one) === '1')) {
        heading.set('tagName', tagOf(heading.getEl() === main ? 1 : 2), {avoidStore: true});
    }
};
const targets = component => within(component).flatMap(one => [STILL, HOVERED[one.get('type')] ?? []].flat().map(state => [one, state, state ? `${keyOf(one)}:${state}` : keyOf(one)]));
const dressed = component => {
    const {style} = component.get('block');
    for (const [target, state, key] of [[component, STILL, ''], ...targets(component)]) {
        const own = style[key] ?? {};
        for (const screen of screens.filter(one => own[one.id])) {
            editor.Css.setIdRule(target.getId(), shown(own[screen.id]), {mediaText: media(screen), state: STATES[state]});
        }
    }
};
const rulesOf = (component, state = STILL) => Object.fromEntries(screens
    .map(screen => [screen.id, Object.entries(rule(component, screen, state)).filter(([, value]) => value !== '')])
    .filter(([, properties]) => properties.length > 0)
    .map(([screen, properties]) => [screen, sorted(stored(properties))]));
const styleOf = component => {
    const own = rulesOf(component);
    const {type, style} = component.get('block');
    const rest = type === free
        ? targets(component).map(([one, state, key]) => [key, sorted(rulesOf(one, state))]).filter(([, rules]) => Object.keys(rules).length > 0)
        : Object.entries(style).filter(([target]) => target !== '');

    return sorted(Object.fromEntries(Object.keys(own).length > 0 ? [...rest, ['', sorted(own)]] : rest));
};
const valuesOf = component => {
    const {type, values} = component.get('block');
    if (type !== free) {
        return sorted(values);
    }
    const body = component.findType(BODY)[0];
    const tree = body ? body.components().map(nodeOf) : [];

    return tree.length > 0 ? {elements: JSON.stringify(tree)} : {};
};
const documentOf = () => ({version, settings: Object.fromEntries(new FormData(fields)), blocks: placed().map(component => {
    const {id, type} = component.get('block');

    return {id, type, values: valuesOf(component), style: styleOf(component), name: nameOf(component), window: windowed(component)};
})});
const dirty = () => Boolean(editor.getEditing()) || JSON.stringify(documentOf()) !== saved;

const status = (message, failed) => {
    const line = root.querySelector('[data-status]');
    line.textContent = message;
    line.className = `builder-status flash ${failed ? 'flash-error' : 'flash-success'}`;
};

const save = async button => {
    const sent = placed();
    button.disabled = true;
    try {
        const response = await send(root.dataset.save, {document: JSON.stringify(documentOf())});
        const answer = await response.json();
        if (answer.reopen) {
            leaving = true;
            location.reload();

            return;
        }
        status(answer.message, !response.ok);
        if (answer.settings) {
            fields.innerHTML = answer.settings;
            editor.select();
        }
        if (response.ok) {
            version = answer.version;
            answer.blocks.forEach(({id, anchor}, at) => {
                const block = sent[at].get('block');
                if (block.id === null) {
                    sent[at].set('block', {...block, id, anchor});
                    sent[at].addAttributes({id: anchor});
                }
            });
            editor.UndoManager.clear();
            saved = JSON.stringify(documentOf());
        }
    } catch {
        status(root.dataset.failed, true);
    } finally {
        button.disabled = false;
    }
};

const fit = id => {
    const {clientWidth: room, clientHeight: height} = canvas;
    const width = spread(screens.find(screen => screen.id === id));
    const zoom = Math.min(1, room / width);
    editor.Devices.get(id).set({width: `${width}px`, height: zoom < 1 ? `${height / zoom}px` : ''});
    editor.setDevice(id);
    editor.Canvas.setZoom(zoom * 100);
    editor.Canvas.setCoords(room * (zoom - 1) / 2, height * (zoom - 1) / 2);
};

new ResizeObserver(() => fit(editor.getDevice())).observe(canvas);

const chosen = asset => {
    previewed(picking, asset.get('name')).dispatchEvent(new Event('change', {bubbles: true}));
    editor.AssetManager.close();
};

document.addEventListener('click', event => {
    const pick = event.target.closest('[data-picture-pick]');
    if (pick) {
        picking = pick.closest('[data-picture]');
        editor.AssetManager.open({accept: root.dataset.accept, select: chosen});
    }
});

target.placeholder = ADDRESSES;
target.addEventListener('input', () => {
    const passage = writer.chain().extendMarkRange('link');
    (target.value ? passage.setLink({href: target.value}) : passage.unsetLink()).run();
});
target.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
        writer.view.focus();
    }
});

panel.addEventListener('close', () => editor.Modal.isOpen() && editor.Modal.close());

library.addEventListener('click', event => {
    const picked = event.target.closest('[data-library-type], [data-library-own]');
    if (picked) {
        library.close();
        fill(null, shelved.get(picked.dataset.libraryOwn) ?? kinds.find(kind => kind.type === picked.dataset.libraryType), adding);
    }
});

emblems.addEventListener('click', event => {
    const own = event.target.closest('[data-emblem]');
    if (own) {
        editor.getSelected().set({[EMBLEM]: own.dataset.emblem});
        emblems.close();
    }
});

hanging.querySelector('[data-gather]').addEventListener('click', gather);
hanging.querySelector('[data-hang]').addEventListener('submit', async event => {
    event.preventDefault();
    const component = editor.getSelected();
    const slides = [...hung.children].map(row => {
        const caption = row.querySelector('input').value.trim();

        return {name: row.dataset.name, ...(caption ? {caption} : {})};
    });
    const button = event.submitter;
    button.disabled = true;
    unhung(await unexhibited(slides));
    button.disabled = false;
    if (galleries.has(JSON.stringify(slides))) {
        component.set({[SLIDES]: slides});
        grow(component.closestType(BODY));
        hanging.close();
    }
});

naming.addEventListener('submit', async event => {
    event.preventDefault();
    const button = event.submitter;
    button.disabled = true;
    try {
        const response = await send(root.dataset.keep, {name: naming.elements.name.value, type: kept.get('block').type, values: JSON.stringify(valuesOf(kept)), style: JSON.stringify(styleOf(kept)), window: windowed(kept) ? '1' : ''});
        const answer = await response.json();
        if (response.ok) {
            shelve(answer);
            keeping.close();
        } else {
            refuse(answer.message);
        }
    } catch {
        refuse(root.dataset.unkept);
    } finally {
        button.disabled = false;
    }
});

document.addEventListener('htmx:afterRequest', ({detail: {xhr, successful}}) => {
    if (editing && successful && xhr.getResponseHeader('Content-Type')?.startsWith(JSON_TYPE)) {
        filled(JSON.parse(xhr.responseText));
    }
});

window.addEventListener('submit', event => {
    if (!event.defaultPrevented && event.target.matches('[data-ask]')) {
        agreed?.();
        agreed = null;
    }
});

window.addEventListener('beforeunload', event => {
    if (!leaving && dirty()) {
        event.preventDefault();
    }
});

root.addEventListener('click', event => {
    const exit = event.target.closest('[data-exit]');
    if (exit && dirty()) {
        event.preventDefault();
        ask(root.dataset.leave, () => {
            leaving = true;
            location.assign(exit.href);
        });
    } else if (exit) {
        leaving = true;
    }
    const saving = event.target.closest('[data-save-document]');
    if (saving) {
        save(saving);
    }
    const screen = event.target.closest('[data-screen]');
    if (screen) {
        fit(screen.dataset.screen);
        for (const button of root.querySelectorAll('[data-screen]')) {
            button.setAttribute('aria-pressed', String(button === screen));
        }
    }
    const state = event.target.closest('[data-state]');
    if (state) {
        turn(state.dataset.state);
    }
    if (event.target.closest('[data-settings-open]')) {
        editor.select();
    }
    if (event.target.closest('[data-undo]')) {
        editor.UndoManager.undo();
    }
    if (event.target.closest('[data-redo]')) {
        editor.UndoManager.redo();
    }
});
