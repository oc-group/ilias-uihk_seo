/**
 * This file is part of Seo UI Plugin for ILIAS,
 * developed by OC Open Consulting to enable
 * SEO functionalities in ILIAS.
 *
 * @author Vincenzo Padula <vincenzo@oc-group.eu>
 * @copyright 2026 OC Open Consulting SB Srl
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Segment rules wait for blur, or "corso-" would lose its hyphen while typing. */

var il = il || {};

(function (il, document) {
    'use strict';

    var cfg = null;
    var disallowed = null;
    var pending = [];

    /** Per character matches PHP's strtr(): every table key is one UTF-16 code unit. */
    function transliterate(value) {
        var out = '';
        for (var i = 0; i < value.length; i++) {
            var ch = value.charAt(i);
            out += Object.prototype.hasOwnProperty.call(cfg.transliterations, ch)
                ? cfg.transliterations[ch]
                : ch;
        }
        return out;
    }

    function characterRules(value) {
        return transliterate(value).toLowerCase().replace(disallowed, cfg.separator);
    }

    function trimSeparator(segment) {
        while (segment.charAt(0) === cfg.separator) {
            segment = segment.substring(1);
        }
        while (segment.charAt(segment.length - 1) === cfg.separator) {
            segment = segment.substring(0, segment.length - 1);
        }
        return segment;
    }

    /** Trailing separator and empty segment survive: the user is still typing them. */
    function sanitizeTyping(value) {
        var parts = characterRules(value).split('/');
        var kept = [];
        for (var i = 0; i < parts.length; i++) {
            var part = parts[i];
            while (part.charAt(0) === cfg.separator) {
                part = part.substring(1);
            }
            if (part !== '' || i === parts.length - 1) {
                kept.push(part);
            }
        }
        return kept.join('/');
    }

    /** Mirror of ilSeoPermalink::normalize(). */
    function normalize(value) {
        var parts = characterRules(value).split('/');
        var segments = [];
        for (var i = 0; i < parts.length; i++) {
            var segment = trimSeparator(parts[i]);
            if (segment !== '') {
                segments.push(segment);
            }
        }
        return segments.length === 0 ? '' : segments.join('/') + '/';
    }

    function onInput(event) {
        if (event.isComposing) {
            // Rewriting mid IME composition would corrupt the input.
            return;
        }

        var input = event.target;
        var before = input.value;
        var after = sanitizeTyping(before);
        if (after === before) {
            return;
        }

        var caret = input.selectionStart;
        input.value = after;
        if (typeof caret === 'number' && input.setSelectionRange) {
            // Transforming only the text before the caret gives its new position.
            var moved = sanitizeTyping(before.substring(0, caret)).length;
            input.setSelectionRange(moved, moved);
        }
    }

    /** The closing "/" can exceed maxlength, and an over-long post is a 500 on save. */
    function fit(value, max) {
        if (max <= 0 || value.length <= max) {
            return value;
        }

        return normalize(value.substring(0, max - 1));
    }

    function onBlur(event) {
        var input = event.target;
        var full = fit(normalize(input.value), input.maxLength);
        if (full !== input.value) {
            input.value = full;
        }
    }

    /** Idempotent and safe before init(): the modal renders asynchronously. */
    function bind(id) {
        if (cfg === null) {
            pending.push(id);
            return;
        }

        var wrapper = document.getElementById(id);
        if (wrapper === null) {
            return;
        }
        var input = wrapper.matches('input, textarea') ? wrapper : wrapper.querySelector('input, textarea');
        if (input === null || input.dataset.seoPermalinkBound === '1') {
            return;
        }

        input.dataset.seoPermalinkBound = '1';
        input.addEventListener('input', onInput);
        input.addEventListener('blur', onBlur);
    }

    function init(config) {
        cfg = config;
        disallowed = new RegExp('[^' + cfg.allowed + ']+', 'g');

        (cfg.bind || []).forEach(bind);
        while (pending.length > 0) {
            bind(pending.shift());
        }
    }

    il.SeoPermalink = {
        init: init,
        bind: bind
    };
})(il, document);
