// Polls the rr-telemetry REST route and fills the [rr_telemetry] table. Values are set as text, never HTML.
(function () {
    "use strict";
    function format(v) {
        if (v === null || v === undefined) return "\u2014";
        if (typeof v === "number") return Number.isInteger(v) ? String(v) : v.toPrecision(6);
        if (typeof v === "string") return v;
        return JSON.stringify(v);
    }
    function start(el) {
        var url = el.getAttribute("data-url");
        var interval = Math.max(250, parseInt(el.getAttribute("data-interval"), 10) || 1000);
        var status = el.querySelector(".rr-telemetry-status");
        function poll() {
            fetch(url, { credentials: "same-origin", headers: { "Accept": "application/json" } })
                .then(function (r) { if (!r.ok) throw new Error("HTTP " + r.status); return r.json(); })
                .then(function (d) {
                    el.querySelectorAll("td[data-member]").forEach(function (td) {
                        td.textContent = format(d.values[td.getAttribute("data-member")]);
                    });
                    status.textContent = "";
                })
                .catch(function (e) { status.textContent = "Telemetry unavailable (" + e.message + ")"; })
                .finally(function () { setTimeout(poll, document.hidden ? interval * 5 : interval); });
        }
        poll();
    }
    function init() { document.querySelectorAll(".rr-telemetry[data-url]").forEach(start); }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init); else init();
})();
