/**
 * WGR Language Switcher - 100% Vanilla JS (Zero jQuery)
 * Works on both live and cached pages
 */
(function() {
    'use strict';

    function initSwitcher() {
        // Fetch source lang from wgrank_vars or default to 'en'
        var sourceLang = 'en';
        if (typeof wgrank_vars !== 'undefined' && wgrank_vars.source_lang) {
            sourceLang = wgrank_vars.source_lang;
        }

        // 1. LINK SHIELD: Specifically cleans the source language (English) link
        function sanitizeSourceLinks() {
            var links = document.querySelectorAll('.wgrank-switcher a, .wgrank-floating a');
            for (var i = 0; i < links.length; i++) {
                var link = links[i];
                if (link.getAttribute('hreflang') === sourceLang) {
                    var href = link.getAttribute('href');
                    if (href && href.indexOf('://') !== -1) {
                        try {
                            var urlObj = new URL(href);
                            var origin = window.location.origin;
                            if (urlObj.origin === origin) {
                                var p = urlObj.pathname;
                                var cleanP = p.replace(/^\/([a-z]{2,3}(-[a-z]{2,4})?)(\/|$)/i, '/');
                                if (p !== cleanP) {
                                    link.setAttribute('href', origin + cleanP + urlObj.search);
                                }
                            }
                        } catch(e) {}
                    }
                }
            }
        }

        // Run multiple times to beat Google Translate
        sanitizeSourceLinks();
        setTimeout(sanitizeSourceLinks, 800);
        setTimeout(sanitizeSourceLinks, 2500);

        // TDN PROXY FIX: Ensure language switcher reflects the actual active lang from URL or HTML lang
        var activeLang = document.documentElement.lang || '';
        var pathMatch = window.location.pathname.match(/^\/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(\/|$)/i);
        if (pathMatch && pathMatch[1]) {
            activeLang = pathMatch[1].toLowerCase();
        } else {
            // If not in URL path, fallback to sourceLang (meaning we are on original page)
            activeLang = sourceLang;
        }

        if (activeLang && activeLang !== sourceLang) {
            // Try exact match first, then prefix match (e.g., 'ar' for 'ar-sa')
            var allLinks = document.querySelectorAll('.wgrank-switcher__item a[hreflang="' + activeLang + '"]');
            if (allLinks.length === 0 && activeLang.indexOf('-') !== -1) {
                var shortLang = activeLang.split('-')[0];
                allLinks = document.querySelectorAll('.wgrank-switcher__item a[hreflang="' + shortLang + '"]');
            }
            if (allLinks.length > 0) {
                var flagHtml = allLinks[0].querySelector('img, .wgrank-flag-placeholder');
                var nameSpan = allLinks[0].querySelector('span:not(.wgrank-switcher__check)');
                
                var triggers = document.querySelectorAll('.wgrank-switcher__trigger');
                for (var ti = 0; ti < triggers.length; ti++) {
                    var trigger = triggers[ti];
                    var tFlag = trigger.querySelector('img, .wgrank-flag-placeholder');
                    var tName = trigger.querySelector('.wgrank-switcher__label');
                    if (tFlag && flagHtml) {
                        tFlag.parentNode.replaceChild(flagHtml.cloneNode(true), tFlag);
                    }
                    if (tName && nameSpan) tName.textContent = nameSpan.textContent;
                }
                
                var oldActives = document.querySelectorAll('.wgrank-switcher__item--active');
                for (var oi = 0; oi < oldActives.length; oi++) {
                    oldActives[oi].classList.remove('wgrank-switcher__item--active');
                }
                
                for (var ni = 0; ni < allLinks.length; ni++) {
                    var li = allLinks[ni].closest('.wgrank-switcher__item');
                    if (li) li.classList.add('wgrank-switcher__item--active');
                }
            }
        }

        // 2. TOGGLE DROPDOWN
        document.addEventListener('click', function(e) {
            var trigger = e.target.closest('.wgrank-switcher__trigger');
            
            if (trigger) {
                e.preventDefault();
                e.stopPropagation();
                var switcher = trigger.closest('.wgrank-switcher');
                var isOpen = switcher.classList.contains('wgrank-switcher--open');
                
                // Close all other switchers
                var allSwitchers = document.querySelectorAll('.wgrank-switcher');
                for (var j = 0; j < allSwitchers.length; j++) {
                    allSwitchers[j].classList.remove('wgrank-switcher--open');
                    var t = allSwitchers[j].querySelector('.wgrank-switcher__trigger');
                    if (t) t.setAttribute('aria-expanded', 'false');
                }
                
                // Toggle this one
                if (!isOpen) {
                    switcher.classList.add('wgrank-switcher--open');
                    trigger.setAttribute('aria-expanded', 'true');
                    sanitizeSourceLinks();
                }
            } else if (!e.target.closest('.wgrank-switcher')) {
                // Close on click outside
                var opened = document.querySelectorAll('.wgrank-switcher--open');
                for (var k = 0; k < opened.length; k++) {
                    opened[k].classList.remove('wgrank-switcher--open');
                    var tr = opened[k].querySelector('.wgrank-switcher__trigger');
                    if (tr) tr.setAttribute('aria-expanded', 'false');
                }
            }
        });

        // 3. CLEAR GOOGLE COOKIES
        document.addEventListener('click', function(e) {
            var link = e.target.closest('.wgrank-switcher__item a');
            if (link && link.getAttribute('hreflang') === sourceLang) {
                document.cookie = 'googtrans=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;';
                document.cookie = 'googtrans=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/; domain=' + window.location.hostname;
                document.cookie = 'googtrans=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/; domain=.' + window.location.hostname;
            }
        });
    }

    // Run regardless of DOMContentLoaded state
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSwitcher);
    } else {
        initSwitcher();
    }
})();
