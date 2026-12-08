// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Coassemble iframe host: origin-checked postMessage handling.
 *
 * @module     mod_coassemble/embed
 * @copyright  2026 Coassemble
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/notification', 'core/str'], function(Ajax, Notification, Str) {
    /**
     * Parse a postMessage payload into an object, tolerating JSON strings.
     *
     * @param {*} data
     * @return {Object|null}
     */
    const parsePayload = (data) => {
        if (!data) {
            return null;
        }
        if (typeof data === 'string') {
            try {
                const parsed = JSON.parse(data);
                return typeof parsed === 'object' && parsed !== null ? parsed : null;
            } catch (e) {
                return null;
            }
        }
        if (typeof data === 'object') {
            return data;
        }
        return null;
    };

    /**
     * Extract the raw progress value from a course event payload.
     *
     * @param {Object} payload
     * @return {number|null}
     */
    const extractProgress = (payload) => {
        let raw = null;
        if (payload.data && typeof payload.data.progress !== 'undefined') {
            raw = Number(payload.data.progress);
        } else if (typeof payload.progress !== 'undefined') {
            raw = Number(payload.progress);
        }
        return Number.isFinite(raw) ? raw : null;
    };

    /**
     * Classify a course event payload.
     *
     * @param {Object} payload
     * @return {{isProgress: boolean, isCompleted: boolean, isCommenced: boolean, progress: number|null}}
     */
    const classifyCourseEvent = (payload) => {
        const eventName = (payload.event || payload.status || '').toString().toLowerCase();

        return {
            isProgress: eventName === 'progress',
            isCompleted: eventName === 'completed' || eventName === 'complete',
            isCommenced: eventName === 'commenced' || eventName === 'start',
            progress: extractProgress(payload),
        };
    };

    /**
     * Show a session status message.
     *
     * @param {HTMLElement|null} el
     * @param {string} message
     * @param {string} kind
     */
    const setStatus = (el, message, kind) => {
        if (!el || !message) {
            return;
        }
        el.textContent = message;
        el.className = 'coassemble-session-status coassemble-session-status--' + kind;
        el.hidden = false;
    };

    /**
     * Handle a session lifecycle event.
     *
     * @param {Object} payload
     * @param {HTMLElement|null} statusEl
     * @param {Object} strings
     */
    const handleSessionEvent = (payload, statusEl, strings) => {
        const status = (payload.event || payload.status || '').toString().toLowerCase();
        if (status === 'expired') {
            setStatus(statusEl, strings.expired, 'expired');
        } else if (status === 'error') {
            setStatus(statusEl, strings.error, 'error');
        }
    };

    /**
     * Persist the linked course when the builder reports one.
     *
     * @param {Object} payload
     * @param {Object} config
     */
    const handleCourseEditEvent = (payload, config) => {
        const eventName = (payload.event || '').toString().toLowerCase();
        const isLinkEvent = eventName === 'created' || eventName === 'updated' || eventName === 'generated';
        if (!isLinkEvent || !payload.data || !payload.data.id) {
            return;
        }
        Ajax.call([{
            methodname: 'mod_coassemble_update_course',
            args: {
                cmid: config.cmid,
                courseid: Number(payload.data.id),
                title: payload.data.title ? String(payload.data.title) : '',
            },
        }])[0].catch(() => {
            // Non-fatal: the server-side resolve fallback recovers the link.
        });
    };

    /**
     * Trigger a server-side progress sync when the player reports activity.
     *
     * The server ignores client-reported values and pulls authoritative
     * trackings from Coassemble, so the event is only a sync trigger.
     *
     * @param {Object} payload
     * @param {Object} config
     */
    const handleCourseViewEvent = (payload, config) => {
        const info = classifyCourseEvent(payload);
        if (!info.isProgress && !info.isCompleted && !info.isCommenced) {
            return;
        }
        Ajax.call([{
            methodname: 'mod_coassemble_update_progress',
            args: {cmid: config.cmid},
        }])[0].catch(Notification.exception);
    };

    /**
     * Find the fixed or sticky ancestor of an element, if any.
     *
     * @param {Element|null} el
     * @return {Element|null}
     */
    const pinnedAncestor = (el) => {
        for (; el && el !== document.body; el = el.parentElement) {
            const position = window.getComputedStyle(el).position;
            if (position === 'fixed' || position === 'sticky') {
                return el;
            }
        }
        return null;
    };

    /**
     * Keep the iframe sized to the viewport left by the Moodle page chrome.
     *
     * Publishes the chrome above the iframe plus the larger of the in-flow space
     * down to the page footer and any fixed or sticky bar covering the bottom of
     * the viewport as --coassemble-embed-offset, which styles.css subtracts from
     * the viewport height.
     *
     * @param {HTMLIFrameElement} iframe
     */
    const fitToViewport = (iframe) => {
        const fit = () => {
            let scrolled = 0;
            for (let el = iframe.parentElement; el; el = el.parentElement) {
                scrolled += el.scrollTop;
            }
            // Measure with the shell around the frame taller than any block column
            // beside it, so the gap to the footer is only the chrome below the frame,
            // and anything hit over the shell at the bottom of the viewport is an
            // overlay. The iframe keeps its own height, so its content keeps its
            // scroll position. Nothing paints between these synchronous changes.
            const shell = iframe.parentElement;
            shell.style.minHeight = '100000px';
            const top = iframe.getBoundingClientRect().top;
            const box = shell.getBoundingClientRect();
            const footer = document.getElementById('page-footer');
            const below = footer ? Math.max(0, footer.getBoundingClientRect().top - box.bottom) : 0;
            // Walk up through stacked bars such as the activity navigation footer.
            // Overlays taller than half the viewport, such as an open drawer, are
            // not bars and do not count.
            const x = box.left + box.width / 2;
            let usableBottom = window.innerHeight;
            for (let i = 0; i < 5; i++) {
                const hit = document.elementFromPoint(x, usableBottom - 1);
                const bar = shell.contains(hit) ? null : pinnedAncestor(hit);
                const barBox = bar ? bar.getBoundingClientRect() : null;
                if (!barBox || barBox.top >= usableBottom || barBox.height > window.innerHeight / 2) {
                    break;
                }
                usableBottom = barBox.top;
            }
            shell.style.minHeight = '';
            const reserve = Math.max(below, window.innerHeight - usableBottom);
            iframe.style.setProperty('--coassemble-embed-offset', Math.ceil(top + scrolled + reserve) + 'px');
        };
        // Refit on the next frame so the observer never resizes what it observes mid-callback.
        const observer = new ResizeObserver(() => window.requestAnimationFrame(fit));
        observer.observe(iframe.closest('.coassemble-player-layout') || iframe.parentElement);
        window.addEventListener('resize', fit);
        // Bars such as Moodle's sticky footer slide in after the first fit.
        document.addEventListener('transitionend', (e) => {
            if (pinnedAncestor(e.target)) {
                fit();
            }
        });
        document.fonts.ready.then(fit).catch(() => null);
    };

    /**
     * Initialise origin-checked message handling for the embed iframe.
     *
     * @param {Object} config
     */
    const init = (config) => {
        const iframe = document.getElementById(config.iframeId);
        if (!iframe) {
            return;
        }
        fitToViewport(iframe);
        const statusEl = config.statusElId ? document.getElementById(config.statusElId) : null;
        const requests = [
            {key: 'session_error', component: 'mod_coassemble'},
            {key: 'session_expired', component: 'mod_coassemble'},
        ];
        let mode = config.mode;
        let linking = false;
        if (mode === 'agent') {
            requests.push(
                {key: 'agent_error', component: 'mod_coassemble'},
                {key: 'builder_iframe_title', component: 'mod_coassemble'}
            );
        }
        const strings = Str.get_strings(requests).then(([error, expired, agentError, builderTitle]) => ({
            error, expired, agentError, builderTitle,
        }));
        strings.catch(Notification.exception);

        const showAgentError = () => {
            strings.then(messages => setStatus(statusEl, messages.agentError, 'error')).catch(Notification.exception);
        };

        const handoff = async(payload) => {
            linking = true;
            try {
                const {courseId, builderEmbedUrl} = payload;
                const url = new URL(builderEmbedUrl);
                if (!Number.isSafeInteger(courseId) || courseId <= 0 || url.origin !== config.expectedOrigin
                    || !['https:', 'http:'].includes(url.protocol) || url.username || url.password) {
                    showAgentError();
                    return;
                }
                await Ajax.call([{
                    methodname: 'mod_coassemble_update_course',
                    args: {cmid: config.cmid, courseid: courseId, builderurl: url.href, agentlaunch: config.agentLaunch},
                }])[0];
                mode = 'edit';
                iframe.src = url.href;
                if (statusEl) {
                    statusEl.textContent = '';
                }
                strings.then(messages => iframe.setAttribute('title', messages.builderTitle)).catch(Notification.exception);
            } catch (e) {
                showAgentError();
            } finally {
                linking = false;
            }
        };

        const handleAgentEvent = (payload) => {
            if (linking) {
                return;
            }
            if (payload.event === 'close') {
                window.location.href = config.backUrl;
            } else if (payload.event === 'error') {
                showAgentError();
            } else if (payload.mode === 'handoff' && ['course-created', 'handoff-timeout'].includes(payload.event)) {
                handoff(payload);
            }
        };

        const onMessage = (event) => {
            if (config.expectedOrigin && event.origin !== config.expectedOrigin) {
                return;
            }
            if (event.source !== iframe.contentWindow) {
                return;
            }

            const payload = parsePayload(event.data);
            if (!payload || typeof payload.type === 'undefined') {
                return;
            }

            if (mode === 'agent' && payload.type === 'agent') {
                handleAgentEvent(payload);
            } else if (payload.type === 'back' && !linking) {
                const resolveForm = config.resolveFormId ? document.getElementById(config.resolveFormId) : null;
                if (resolveForm) {
                    resolveForm.requestSubmit();
                } else if (config.backUrl) {
                    window.location.href = config.backUrl;
                }
            } else if (payload.type === 'session') {
                strings.then(messages => handleSessionEvent(payload, statusEl, messages)).catch(Notification.exception);
            } else if (payload.type === 'course' && mode === 'edit' && config.persistCourse) {
                handleCourseEditEvent(payload, config);
            } else if (payload.type === 'course' && mode === 'view' && config.syncProgress) {
                handleCourseViewEvent(payload, config);
            }
        };

        window.addEventListener('message', onMessage);
        if (mode === 'agent') {
            iframe.src = iframe.dataset.src;
        }
    };

    return {init};
});
