/*
 * Pull to refresh for the installed app (home screen, standalone), on iPhone, iPad and Android.
 *
 * Ported from Friends of Flarum's PWA extension, "feat: add pull-to-refresh for iOS standalone apps"
 * (FriendsOfFlarum/pwa#27, by Rafał Całka). The gesture rules, thresholds and ring are kept as they are there;
 * only the Flarum hooks are swapped for ours (marked "Forumwright:"). From Flarum core's later version
 * (flarum/framework#5338) it also takes running on Android and listening to touch moves only at the top of the page.
 *
 * MIT License. Copyright (c) Friends of Flarum and contributors; Copyright (c) 2019-2024 Stichting Flarum
 * (Flarum Foundation), Copyright (c) 2014-2019 Toby Zerner.
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated
 * documentation files (the "Software"), to deal in the Software without restriction, including without limitation
 * the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and
 * to permit persons to whom the Software is furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all copies or substantial portions
 * of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO
 * THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF
 * CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS
 * IN THE SOFTWARE.
 *
 * See THIRD-PARTY-NOTICES.md.
 */

const DIRECTION_THRESHOLD = 10;
const REFRESH_THRESHOLD = 150;

export default function pullToRefresh(reload = () => window.location.reload()) {
    if (document.querySelector('.fw-ptr')) return;

    const host = document.createElement('div');
    host.className = 'fw-ptr';
    host.dataset.state = 'idle';
    host.style.setProperty('--pull-threshold', String(REFRESH_THRESHOLD));
    // Forumwright: plain DOM instead of m.render(host, m(PullToRefreshIndicator)); the same markup.
    host.innerHTML = '<div class="fw-ptr-visual" aria-hidden="true"><svg class="fw-ptr-ring" viewBox="0 0 24 24" focusable="false">'
        + '<circle class="fw-ptr-ring-bg" cx="12" cy="12" r="9" pathLength="100"/><circle class="fw-ptr-ring-line" cx="12" cy="12" r="9" pathLength="100"/></svg></div>';
    document.body.appendChild(host);

    let gesture = null;
    let refreshing = false;
    let frame = null;
    let distance = 0;
    let listeningToMoves = false;

    document.addEventListener('touchstart', onTouchStart, { passive: true });
    document.addEventListener('touchend', onTouchEnd, { passive: true });
    document.addEventListener('touchcancel', reset, { passive: true });
    window.addEventListener('scroll', listenToMovesAtTop, { passive: true });
    listenToMovesAtTop();

    // From Flarum core: a non-passive touchmove only while the page is at the top, so scrolling stays smooth.
    function listenToMovesAtTop() {
        const atTop = window.scrollY <= 0;

        if (atTop === listeningToMoves) return;

        listeningToMoves = atTop;

        if (atTop) {
            document.addEventListener('touchmove', onTouchMove, { passive: false });
        } else {
            document.removeEventListener('touchmove', onTouchMove);
        }
    }

    function cancelFrame() {
        if (frame !== null) cancelAnimationFrame(frame);
        frame = null;
    }

    function reset() {
        gesture = null;
        if (refreshing) return;

        cancelFrame();
        host.dataset.state = 'idle';
        host.style.setProperty('--pull-distance', '0');
    }

    function show(nextDistance) {
        distance = nextDistance;
        if (frame !== null) return;

        frame = requestAnimationFrame(() => {
            frame = null;
            host.dataset.state = 'pulling';
            host.style.setProperty('--pull-distance', String(distance));
        });
    }

    // Forumwright: busy when a dialog (the picture viewer, a sheet) is open; Flarum checked its composer and modals.
    function isBusy() {
        return Boolean(document.querySelector('dialog[open]'));
    }

    function isInsideScroller(target) {
        for (let element = target; element && element !== document.body; element = element.parentElement) {
            const { overflowY } = getComputedStyle(element);

            if (/^(auto|scroll)$/.test(overflowY) && element.scrollHeight > element.clientHeight) {
                return true;
            }
        }

        return false;
    }

    function onTouchStart(event) {
        if (refreshing) return;
        reset();

        if (event.defaultPrevented || event.touches.length !== 1 || window.scrollY > 0 || isBusy()) {
            return;
        }

        const target = event.target;

        if (
            !(target instanceof Element)
            // Forumwright: the page's <main> (Flarum's #content).
            || !target.closest('main')
            || target.closest('input, textarea, select, [contenteditable], [draggable="true"]')
            || isInsideScroller(target)
        ) {
            return;
        }

        const touch = event.touches[0];

        gesture = {
            id: touch.identifier,
            startX: touch.clientX,
            startY: touch.clientY,
            phase: 'tracking',
        };
    }

    function onTouchMove(event) {
        if (!gesture) return;

        if (event.defaultPrevented || event.touches.length !== 1 || window.scrollY > 0 || isBusy()) {
            reset();
            return;
        }

        const touch = event.touches[0];

        if (touch.identifier !== gesture.id) {
            reset();
            return;
        }

        const deltaX = touch.clientX - gesture.startX;
        const deltaY = touch.clientY - gesture.startY;

        if (gesture.phase === 'tracking') {
            // Ignore small movement before deciding which gesture this is.
            if (Math.max(Math.abs(deltaX), Math.abs(deltaY)) < DIRECTION_THRESHOLD) {
                return;
            }

            // Reject clear horizontal/upward movement, but give an ambiguous diagonal start time to turn into a downward pull.
            if (deltaY <= -DIRECTION_THRESHOLD || Math.abs(deltaX) > Math.max(Math.abs(deltaY), DIRECTION_THRESHOLD) * 1.5) {
                reset();
                return;
            }

            if (deltaY < DIRECTION_THRESHOLD || Math.abs(deltaX) > deltaY) {
                return;
            }

            gesture.phase = 'pulling';
        }

        if (deltaY <= 0 || !event.cancelable) {
            reset();
            return;
        }

        event.preventDefault();

        show(deltaY);
    }

    function onTouchEnd(event) {
        if (!gesture) return;

        const currentGesture = gesture;
        gesture = null;

        const touch = Array.from(event.changedTouches).find((changed) => changed.identifier === currentGesture.id);

        if (!touch || event.defaultPrevented || event.touches.length !== 0 || currentGesture.phase !== 'pulling' || window.scrollY > 0 || isBusy()) {
            reset();
            return;
        }

        const pulled = touch.clientY - currentGesture.startY;

        if (pulled >= REFRESH_THRESHOLD) {
            refreshing = true;
            cancelFrame();
            host.style.setProperty('--pull-distance', String(REFRESH_THRESHOLD));
            host.dataset.state = 'refreshing';
            // Let the refreshing indicator appear before navigating away.
            window.setTimeout(reload, 200);
        } else {
            reset();
        }
    }
}
