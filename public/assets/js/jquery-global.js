import jQuery from './jquery-4.0.0.module.min.js';

window.jQuery = jQuery;
window.$ = jQuery;
window.jQueryReady = function (callback) {
    jQuery(function () { callback(jQuery); });
};
(window.__jqueryReadyQueue || []).splice(0).forEach(function (callback) {
    window.jQueryReady(callback);
});
window.dispatchEvent(new Event('jquery:ready'));
