// Ctrl+K / Cmd+K command palette. No framework: the panel's markup is server-rendered, results are JSON.
const root = () => document.getElementById('kairos-palette');

let state = { open: false, items: [], active: 0, seq: 0, timer: null, lastFocus: null };

function el(tag, cls, text) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text != null) node.textContent = text;
    return node;
}

function render(palette) {
    const list = palette.querySelector('.kairos-palette-list');
    list.replaceChildren();
    if (state.items.length === 0) {
        const empty = el('li', 'kairos-palette-empty', palette.dataset.empty);
        empty.setAttribute('role', 'presentation');
        list.append(empty);
        palette.querySelector('.kairos-palette-input').removeAttribute('aria-activedescendant');
        return;
    }
    let group = null;
    state.items.forEach((item, i) => {
        if (item.group !== group) {
            group = item.group;
            const head = el('li', 'kairos-palette-group', group);
            head.setAttribute('role', 'presentation');
            list.append(head);
        }
        const li = el('li', 'kairos-palette-item');
        li.id = `kairos-palette-opt-${i}`;
        li.setAttribute('role', 'option');
        li.dataset.index = String(i);
        li.dataset.kind = item.kind;
        li.setAttribute('aria-selected', i === state.active ? 'true' : 'false');
        const icon = el('span', 'kairos-palette-icon');
        icon.setAttribute('aria-hidden', 'true');
        if (item.icon) icon.innerHTML = item.icon; // server-generated SVG from the icon set, never user text
        const text = el('span', 'kairos-palette-text');
        text.append(el('span', 'kairos-palette-title', item.title));
        if (item.subtitle) text.append(el('span', 'kairos-palette-sub', item.subtitle));
        li.append(icon, text);
        if (item.kind === 'create') li.append(el('span', 'kairos-palette-tag', '↵'));
        list.append(li);
    });
    const input = palette.querySelector('.kairos-palette-input');
    input.setAttribute('aria-activedescendant', `kairos-palette-opt-${state.active}`);
    list.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
}

async function search(palette, q) {
    const seq = ++state.seq;
    palette.classList.add('is-loading');
    try {
        const res = await fetch(`${palette.dataset.endpoint}?q=${encodeURIComponent(q)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        if (seq !== state.seq) return; // a newer query already answered
        state.items = data.results || [];
        state.active = 0;
        render(palette);
    } catch (e) {
        if (seq !== state.seq) return;
        state.items = [];
        palette.querySelector('.kairos-palette-list').replaceChildren(el('li', 'kairos-palette-empty', palette.dataset.error));
    } finally {
        if (seq === state.seq) palette.classList.remove('is-loading');
    }
}

function open() {
    const palette = root();
    if (!palette || state.open) return;
    state.open = true;
    state.lastFocus = document.activeElement;
    palette.hidden = false;
    document.documentElement.classList.add('kairos-palette-on');
    requestAnimationFrame(() => palette.classList.add('is-open'));
    const input = palette.querySelector('.kairos-palette-input');
    input.value = '';
    input.focus();
    search(palette, '');
}

function close() {
    const palette = root();
    if (!palette || !state.open) return;
    state.open = false;
    palette.classList.remove('is-open');
    document.documentElement.classList.remove('kairos-palette-on');
    palette.hidden = true;
    state.lastFocus?.focus?.();
}

function go(url, newTab) {
    if (newTab) {
        window.open(url, '_blank', 'noopener');
        return;
    }
    close();
    if (window.Livewire?.navigate) window.Livewire.navigate(url);
    else window.location.assign(url);
}

function run(item, newTab = false) {
    const palette = root();
    if (!item) return;
    if (item.query != null) {
        const input = palette.querySelector('.kairos-palette-input');
        input.value = item.query;
        search(palette, item.query);
        return;
    }
    if (item.js === 'dark' || item.js === 'light') {
        localStorage.setItem('theme', item.js);
        window.dispatchEvent(new CustomEvent('theme-changed', { detail: item.js }));
        document.documentElement.classList.toggle('dark', item.js === 'dark');
        close();
        return;
    }
    if (item.post) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = palette.dataset.prefs;
        const fields = { _token: palette.dataset.csrf, ...item.post };
        Object.entries(fields).forEach(([name, value]) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.append(input);
        });
        document.body.append(form);
        form.submit();
        return;
    }
    if (item.url) go(item.url, newTab);
}

function move(delta) {
    if (state.items.length === 0) return;
    state.active = (state.active + delta + state.items.length) % state.items.length;
    render(root());
}

function trapFocus(event, palette) {
    const focusables = [...palette.querySelectorAll('input, [data-palette-close].kairos-kbd')].filter((n) => n.offsetParent !== null);
    if (focusables.length < 2) {
        event.preventDefault();
        return;
    }
}

document.addEventListener('keydown', (event) => {
    const key = event.key.toLowerCase();
    if ((event.ctrlKey || event.metaKey) && key === 'k') {
        event.preventDefault();
        state.open ? close() : open();
        return;
    }
    if (!state.open) return;
    const palette = root();
    switch (event.key) {
        case 'Escape':
            event.preventDefault();
            close();
            break;
        case 'ArrowDown':
            event.preventDefault();
            move(1);
            break;
        case 'ArrowUp':
            event.preventDefault();
            move(-1);
            break;
        case 'Enter':
            event.preventDefault();
            run(state.items[state.active], event.ctrlKey || event.metaKey);
            break;
        case 'Tab':
            trapFocus(event, palette);
            break;
    }
});

document.addEventListener('input', (event) => {
    if (!event.target.classList?.contains('kairos-palette-input')) return;
    clearTimeout(state.timer);
    const q = event.target.value;
    state.timer = setTimeout(() => search(root(), q), 140);
});

document.addEventListener('click', (event) => {
    if (!state.open) return;
    if (event.target.closest('[data-palette-close]')) {
        close();
        return;
    }
    const option = event.target.closest('.kairos-palette-item');
    if (option) run(state.items[Number(option.dataset.index)], event.ctrlKey || event.metaKey);
});

document.addEventListener('mousemove', (event) => {
    const option = state.open && event.target.closest?.('.kairos-palette-item');
    if (option && Number(option.dataset.index) !== state.active) {
        state.active = Number(option.dataset.index);
        root().querySelectorAll('.kairos-palette-item').forEach((n) => n.setAttribute('aria-selected', n === option ? 'true' : 'false'));
    }
});

window.addEventListener('kairos-palette-open', open);
document.addEventListener('livewire:navigated', () => {
    state.open = false;
    document.documentElement.classList.remove('kairos-palette-on');
});
