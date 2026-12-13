import gsap from 'gsap';
import { Flip } from 'gsap/Flip';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { Observer } from 'gsap/Observer';
import { SplitText } from 'gsap/SplitText';

gsap.registerPlugin(Flip, ScrollTrigger, Observer, SplitText);

const MOTION = '(prefers-reduced-motion: no-preference)';
const REDUCE = '(prefers-reduced-motion: reduce)';
const DRAWER = '[data-gsap="drawer"], .fi-modal-slide-over .fi-modal-window';

let ctx = null;
let mm = null;
let cleanups = [];
let flipState = null;

const prefersMotion = () => window.matchMedia(MOTION).matches;

const formatKpi = (value, format) =>
    format === 'percent'
        ? `${value.toFixed(1).replace('.', ',')}%`
        : `${value < 0 ? '-' : ''}Rp ${Math.round(Math.abs(value)).toLocaleString('id-ID')}`;

function kpi(animate) {
    gsap.utils.toArray('[data-gsap="kpi"]').forEach((el) => {
        const target = el.querySelector('.fi-wi-stats-overview-stat-value') ?? el;
        const end = Number.parseFloat(el.dataset.value ?? '');
        const finalText = target.textContent;
        if (!animate || !Number.isFinite(end)) return;
        cleanups.push(() => (target.textContent = finalText));
        const proxy = { v: 0 };
        gsap.to(proxy, {
            v: end,
            duration: 0.8,
            ease: 'expo.out',
            onUpdate: () => (target.textContent = formatKpi(proxy.v, el.dataset.format)),
            onComplete: () => (target.textContent = finalText),
            onInterrupt: () => (target.textContent = finalText),
        });
    });
}

function stagger() {
    ScrollTrigger.batch('[data-gsap="stagger"] > *', {
        once: true,
        start: 'top 92%',
        onEnter: (batch) =>
            gsap.from(batch, { y: 8, opacity: 0, duration: 0.35, ease: 'power2.out', stagger: 0.04, clearProps: 'transform,opacity' }),
    });
}

function split() {
    gsap.utils.toArray('[data-gsap="split"]').forEach((el) => {
        if (el.dataset.gsapDone) return;
        el.dataset.gsapDone = '1';
        const words = SplitText.create(el, { type: 'words' });
        gsap.from(words.words, {
            y: 6,
            opacity: 0,
            duration: 0.5,
            ease: 'power2.out',
            stagger: 0.03,
            clearProps: 'transform,opacity',
            onComplete: () => words.revert(),
        });
    });
}

function drawer() {
    const nudge = (panel, dir) =>
        gsap.fromTo(panel, { y: 0 }, { y: dir * -6, duration: 0.12, ease: 'power2.out', yoyo: true, repeat: 1, clearProps: 'transform', overwrite: true });

    const atEdge = (panel, dir) => {
        const scroller = panel.querySelector('.fi-modal-content') ?? panel;
        return dir > 0
            ? scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 1
            : scroller.scrollTop <= 0;
    };

    const observer = Observer.create({
        target: window,
        type: 'wheel,touch',
        tolerance: 40,
        onChangeY: (self) => {
            const panel = self.event?.target?.closest?.(DRAWER);
            const dir = Math.sign(self.deltaY);
            if (panel && dir && atEdge(panel, dir)) nudge(panel, dir);
        },
    });

    const onKey = (event) => {
        const dir = { ArrowDown: 1, PageDown: 1, End: 1, ArrowUp: -1, PageUp: -1, Home: -1 }[event.key];
        const panel = event.target?.closest?.(DRAWER);
        if (!dir || !panel || event.target.matches('input, textarea, select, [contenteditable]')) return;
        if (atEdge(panel, dir)) nudge(panel, dir);
    };
    document.addEventListener('keydown', onKey);

    return () => {
        observer.kill();
        document.removeEventListener('keydown', onKey);
    };
}

function revert() {
    cleanups.forEach((fn) => fn());
    cleanups = [];
    mm?.revert();
    ctx?.revert();
    mm = ctx = null;
}

function init() {
    revert();
    ctx = gsap.context(() => {
        mm = gsap.matchMedia();
        mm.add(MOTION, () => {
            kpi(true);
            stagger();
            split();
            cleanups.push(drawer());
        });
        // Reduced motion: server-rendered final values stay as they are; nothing is hidden or moved.
        mm.add(REDUCE, () => kpi(false));
    });
}

function flipHooks(Livewire) {
    Livewire.hook('morph', ({ el }) => {
        const grid = el?.querySelector?.('[data-gsap="flip-grid"]');
        flipState = grid && prefersMotion() ? Flip.getState(grid.querySelectorAll('[data-flip-id]')) : null;
    });
    Livewire.hook('morphed', ({ el }) => {
        const grid = el?.querySelector?.('[data-gsap="flip-grid"]');
        if (!grid || !flipState) return;
        const state = flipState;
        flipState = null;
        Flip.from(state, {
            targets: grid.querySelectorAll('[data-flip-id]'),
            duration: 0.35,
            ease: 'power2.inOut',
            absolute: true,
            onEnter: (els) => gsap.fromTo(els, { opacity: 0 }, { opacity: 1, duration: 0.2, clearProps: 'opacity' }),
        });
    });
}

window.addEventListener('kairos:celebrate', () => {
    if (!prefersMotion()) return;
    setTimeout(() => {
        const toast = [...document.querySelectorAll('.fi-no-notification')].pop();
        if (toast) gsap.fromTo(toast, { scale: 0.96 }, { scale: 1, duration: 0.3, ease: 'back.out(1.6)', clearProps: 'transform' });
    }, 80);
});

if (window.Livewire) flipHooks(window.Livewire);
else document.addEventListener('livewire:init', () => flipHooks(window.Livewire), { once: true });

document.addEventListener('livewire:navigating', revert);
document.addEventListener('livewire:navigated', init);
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
else init();
