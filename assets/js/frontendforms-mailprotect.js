/**
 * FrontendForms: protected email addresses (FrontendForms::linkifyText())
 *
 * A protected link contains the mailto target reversed and base64 encoded in the attribute
 * data-ff-mail. This script builds the mailto link and replaces the placeholders
 * ("name [at] domain.at", class ff-mail-at) by the address.
 *
 * - runs once per page (it is added automatically before </body>, no changes to the template)
 * - also works for content that is added later (dialogs, Ajax) via MutationObserver
 * - only touches [data-ff-mail] - so it does not interfere with other scripts like the one
 *   of TextformatterMkEmail (data-mk)
 */
(function () {
    "use strict";

    if (window.FrontendFormsMailProtect) {
        return; // already loaded
    }

    /**
     * Decode the target: base64 -> bytes -> reverse -> UTF-8
     * @param {string} encoded
     * @returns {string|null}
     */
    function decode(encoded) {
        try {
            var binary = window.atob(encoded);
            var bytes = new Uint8Array(binary.length);
            for (var i = 0; i < binary.length; i++) {
                bytes[binary.length - 1 - i] = binary.charCodeAt(i);
            }
            return new TextDecoder("utf-8").decode(bytes);
        } catch (e) {
            return null;
        }
    }

    /**
     * Build the protected links inside root
     * @param {Document|Element} [root]
     */
    function init(root) {
        root = root || document;
        if (!root.querySelectorAll) {
            return;
        }
        var links = Array.prototype.slice.call(root.querySelectorAll("a[data-ff-mail]:not([data-ff-mail-ready])"));
        if (root.matches && root.matches("a[data-ff-mail]:not([data-ff-mail-ready])")) {
            links.unshift(root);
        }
        links.forEach(function (link) {
            var target = decode(link.getAttribute("data-ff-mail") || "");
            if (!target || target.indexOf("@") < 1) {
                return;
            }
            var address = target.split("?")[0];
            link.setAttribute("href", "mailto:" + target);
            Array.prototype.forEach.call(link.querySelectorAll(".ff-mail-at"), function (placeholder) {
                placeholder.textContent = address;
            });
            link.setAttribute("data-ff-mail-ready", "1");
        });
    }

    window.FrontendFormsMailProtect = {init: init};

    function start() {
        init(document);
        if (window.MutationObserver) {
            new MutationObserver(function (mutations) {
                mutations.forEach(function (mutation) {
                    Array.prototype.forEach.call(mutation.addedNodes, function (node) {
                        if (node.nodeType === 1) {
                            init(node);
                        }
                    });
                });
            }).observe(document.documentElement, {childList: true, subtree: true});
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }
})();
