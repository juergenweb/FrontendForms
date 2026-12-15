/**
 * Initialization of the charts created with FrontendForms\Chart
 *
 * Every chart is a canvas with the attribute data-ff-chart, which contains the complete
 * Chart.js configuration as JSON - no inline JavaScript is needed.
 * Runs once on DOMContentLoaded for the whole document. Markup that is added later (fe via Ajax)
 * only needs a call of FrontendFormsCharts.init(container) after it was inserted.
 *
 * Needs Chart.js (assets/js/chart.umd.min.js), no jQuery - so it works on the frontend too.
 */
(function () {
    "use strict";

    /**
     * Destroy charts whose canvas is no longer part of the document (fe replaced via Ajax)
     */
    function destroyDetached() {
        var instances = window.Chart.instances || {};
        Object.keys(instances).forEach(function (key) {
            var chart = instances[key];
            if (chart && chart.canvas && !document.documentElement.contains(chart.canvas)) {
                chart.destroy();
            }
        });
    }

    /**
     * Create the charts for all canvases inside root, which are not initialized yet
     * @param {Document|Element} [root] - default: the whole document
     */
    function init(root) {
        if (typeof window.Chart === "undefined") {
            console.error("FrontendForms charts: Chart.js is not loaded.");
            return;
        }
        root = root || document;
        destroyDetached();

        var canvases = Array.prototype.slice.call(
            root.querySelectorAll("canvas[data-ff-chart]:not([data-ff-chart-ready])")
        );
        if (root.matches && root.matches("canvas[data-ff-chart]:not([data-ff-chart-ready])")) {
            canvases.unshift(root);
        }

        canvases.forEach(function (canvas) {
            var config;
            try {
                config = JSON.parse(canvas.getAttribute("data-ff-chart"));
            } catch (e) {
                console.error("FrontendForms charts: invalid configuration on #" + canvas.id, e);
                return;
            }
            var existing = window.Chart.getChart(canvas);
            if (existing) {
                existing.destroy();
            }
            new window.Chart(canvas, config);
            canvas.setAttribute("data-ff-chart-ready", "1");
        });
    }

    window.FrontendFormsCharts = {init: init};

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", function () {
            init(document);
        });
    } else {
        init(document);
    }
})();
