// The tracking code of the fake website. Open a page with ?site=<ID> once to say which website
// in Matomo it is; the pages remember it.
var site = new URLSearchParams(location.search).get('site') || sessionStorage.getItem('rebelMediaDemoSite') || '1';
sessionStorage.setItem('rebelMediaDemoSite', site);

var _paq = window._paq = window._paq || [];
_paq.push(['trackPageView']);
_paq.push(['setTrackerUrl', '/matomo.php']);
_paq.push(['setSiteId', site]);

// The plugin's tracker is loaded by itself too, so the pages work when matomo.js is not rebuilt.
['/matomo.js', '/plugins/RebelMedia/tracker.js'].forEach(function (src) {
    var script = document.createElement('script');
    script.src = src;
    document.head.appendChild(script);
});

document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('site').textContent = site;
});
