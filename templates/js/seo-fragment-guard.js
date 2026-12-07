/**
 * This file is part of Seo UI Plugin for ILIAS,
 * developed by OC Open Consulting to enable
 * SEO functionalities in ILIAS.
 *
 * @author Vincenzo Padula <vincenzo@oc-group.eu>
 * @copyright 2026 OC Open Consulting SB Srl
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** A <base href> sends "#" links to the site root; only preventDefault() here. */
(function (document) {
    'use strict';

    function closestAnchor(node) {
        if (node && typeof node.closest === 'function') {
            try {
                return node.closest('a');
            } catch (e) {
                // Fall through to the manual walk below.
            }
        }

        while (node && node !== document) {
            if (node.tagName === 'A') {
                return node;
            }
            node = node.parentNode;
        }
        return null;
    }

    function isComponentDriven(anchor) {
        return anchor.hasAttribute('data-toggle')
            || anchor.hasAttribute('data-bs-toggle')
            || anchor.hasAttribute('aria-controls')
            || anchor.getAttribute('role') === 'tab';
    }

    function findFragmentTarget(fragment) {
        var target = document.getElementById(fragment);
        if (target !== null) {
            return target;
        }

        if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
            try {
                return document.querySelector('a[name="' + CSS.escape(fragment) + '"]');
            } catch (e) {
                return null;
            }
        }

        var candidates = document.getElementsByName(fragment);
        for (var i = 0; i < candidates.length; i++) {
            if (candidates[i].tagName === 'A') {
                return candidates[i];
            }
        }
        return null;
    }

    document.addEventListener('click', function (event) {
        var anchor = closestAnchor(event.target);
        if (anchor === null) {
            return;
        }

        var href = anchor.getAttribute('href');
        if (href === null || href.charAt(0) !== '#') {
            return;
        }

        if (isComponentDriven(anchor)) {
            // A component target (tab, collapse, dropdown): only block navigation.
            event.preventDefault();
            return;
        }

        if (href === '#') {
            event.preventDefault();
            return;
        }

        event.preventDefault();

        var fragment = href.substring(1);
        var target = findFragmentTarget(fragment);
        if (target === null) {
            // No in-page target, and the site root would be wrong.
            return;
        }

        target.scrollIntoView();
        // Never resolves against <base>; pushState keeps Back working like native navigation.
        history.pushState(null, '', window.location.pathname + window.location.search + '#' + fragment);
    }, true);
}(document));
