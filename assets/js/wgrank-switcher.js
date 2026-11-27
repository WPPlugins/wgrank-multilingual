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

        // 1. LINK SHIELD: Sanitizes language switcher links to ensure correct URLs & hreflang
        function sanitizeSwitcherLinks() {
            var origin = window.location.origin;
            var currentPath = window.location.pathname;
            // Clean path by stripping any language prefix
            var cleanPath = currentPath.replace(/^\/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(\/|$)/i, '/');
            if (!cleanPath || cleanPath === '') cleanPath = '/';
            var search = window.location.search;

            var links = document.querySelectorAll('.wgrank-switcher a, .wgrank-floating a, .wgrank-menu-item a, .wgrank-switcher__item a');
            for (var i = 0; i < links.length; i++) {
                var link = links[i];
                var lang = link.getAttribute('data-wgr-lang') || link.getAttribute('hreflang');
                if (!lang) continue;

                // Ensure hreflang matches its intended language
                if (link.getAttribute('hreflang') !== lang) {
                    link.setAttribute('hreflang', lang);
                }

                if (lang === sourceLang) {
                    var cleanUrl = origin + cleanPath + search;
                    if (link.getAttribute('href') !== cleanUrl) {
                        link.setAttribute('href', cleanUrl);
                    }
                } else {
                    var langPath = ('/' + lang + cleanPath).replace(/\/+/g, '/');
                    var targetUrl = origin + langPath + search;
                    if (link.getAttribute('href') !== targetUrl) {
                        link.setAttribute('href', targetUrl);
                    }
                }
            }
        }

        // Run multiple times to beat Google Translate & async renders
        sanitizeSwitcherLinks();
        setTimeout(sanitizeSwitcherLinks, 400);
        setTimeout(sanitizeSwitcherLinks, 1200);
        setTimeout(sanitizeSwitcherLinks, 2500);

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
            var allLinks = document.querySelectorAll('.wgrank-switcher__item a[data-wgr-lang="' + activeLang + '"], .wgrank-switcher__item a[hreflang="' + activeLang + '"]');
            if (allLinks.length === 0 && activeLang.indexOf('-') !== -1) {
                var shortLang = activeLang.split('-')[0];
                allLinks = document.querySelectorAll('.wgrank-switcher__item a[data-wgr-lang="' + shortLang + '"], .wgrank-switcher__item a[hreflang="' + shortLang + '"]');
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
                    sanitizeSwitcherLinks();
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

        // 4. AJAX & DYNAMIC CONTENT HANDLER (Load More Products / Infinite Scroll)
        if (activeLang && activeLang !== sourceLang) {
            var origin = window.location.origin;

            // Helper to rewrite internal URLs with active language prefix
            function rewriteDynamicLink(link) {
                if (!link || !link.getAttribute) return;

                // Never rewrite language switcher links or buttons
                if (link.closest('.wgrank-switcher, .wgrank-floating, .wgrank-menu-item, [class*="wgrank-switcher"]') ||
                    link.hasAttribute('data-wgr-lang') ||
                    link.classList.contains('wgrank-switcher__trigger') ||
                    link.hasAttribute('hreflang')) {
                    return;
                }

                var href = link.getAttribute('href');
                if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0 || href.indexOf('mailto:') === 0 || href.indexOf('tel:') === 0) {
                    return;
                }
                // Skip if already has language prefix or already rewritten
                if (link.getAttribute('data-wgr-rewritten') === activeLang) {
                    return;
                }
                
                try {
                    var linkUrl = new URL(href, window.location.href);
                    if (linkUrl.origin === origin) {
                        var p = linkUrl.pathname;
                        // Skip wp-admin, wp-content, wp-includes, wp-json
                        if (p.indexOf('/wp-admin') === 0 || p.indexOf('/wp-content') === 0 || p.indexOf('/wp-includes') === 0 || p.indexOf('/wp-json') === 0) {
                            return;
                        }
                        // Check if already prefixed
                        var match = p.match(/^\/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(\/|$)/i);
                        if (!match) {
                            var newPath = '/' + activeLang + (p.indexOf('/') === 0 ? p : '/' + p);
                            newPath = newPath.replace(/\/+/g, '/');
                            link.setAttribute('href', origin + newPath + linkUrl.search + linkUrl.hash);
                            link.setAttribute('data-wgr-rewritten', activeLang);
                        }
                    }
                } catch(e) {}
            }

            // Scan a container for links to rewrite
            function scanAndRewriteLinks(container) {
                if (!container || !container.querySelectorAll) return;
                if (container.closest && (container.closest('.wgrank-switcher, .wgrank-floating, .wgrank-menu-item') || (container.matches && container.matches('.wgrank-switcher, .wgrank-floating, .wgrank-menu-item')))) {
                    return;
                }
                var links = container.querySelectorAll('a[href]');
                for (var i = 0; i < links.length; i++) {
                    rewriteDynamicLink(links[i]);
                }
                if (container.tagName === 'A' && container.hasAttribute('href')) {
                    rewriteDynamicLink(container);
                }
            }

            // Initial pass on existing DOM
            scanAndRewriteLinks(document.body);

            // MutationObserver to watch for dynamically added products / elements
            if (window.MutationObserver) {
                var observer = new MutationObserver(function(mutations) {
                    for (var m = 0; m < mutations.length; m++) {
                        var mutation = mutations[m];
                        if (mutation.type === 'childList') {
                            for (var n = 0; n < mutation.addedNodes.length; n++) {
                                var node = mutation.addedNodes[n];
                                if (node.nodeType === 1) { // ELEMENT_NODE
                                    scanAndRewriteLinks(node);
                                }
                            }
                        }
                    }
                });
                observer.observe(document.body, { childList: true, subtree: true });
            }

            // Helper to prefix internal URLs with active language
            function prefixInternalUrl(urlStr) {
                if (!urlStr || typeof urlStr !== 'string') return urlStr;
                if (urlStr.indexOf('/wp-admin') !== -1 || urlStr.indexOf('/wp-json') !== -1 || urlStr.indexOf('/wp-content') !== -1 || urlStr.indexOf('/wp-includes') !== -1) {
                    return urlStr;
                }
                try {
                    var u = new URL(urlStr, window.location.href);
                    if (u.origin === origin) {
                        var p = u.pathname;
                        var m = p.match(/^\/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(\/|$)/i);
                        if (!m) {
                            var newPath = '/' + activeLang + (p.indexOf('/') === 0 ? p : '/' + p);
                            return origin + newPath.replace(/\/+/g, '/') + u.search + u.hash;
                        }
                    }
                } catch(e) {}
                return urlStr;
            }

            // Intercept jQuery AJAX requests (WooCommerce load more, BeRocket, infinite scroll, filters)
            if (window.jQuery) {
                window.jQuery(document).ajaxSend(function(event, jqXHR, ajaxSettings) {
                    try {
                        jqXHR.setRequestHeader('X-WGR-Lang', activeLang);
                        
                        // Rewrite relative/absolute pagination URLs (e.g. /page/2/ -> /ar/page/2/)
                        if (ajaxSettings.url) {
                            ajaxSettings.url = prefixInternalUrl(ajaxSettings.url);
                            if (ajaxSettings.url.indexOf('wgrank_lang=') === -1) {
                                var sep = ajaxSettings.url.indexOf('?') === -1 ? '?' : '&';
                                ajaxSettings.url += sep + 'wgrank_lang=' + encodeURIComponent(activeLang);
                            }
                        }
                    } catch(e) {}
                });

                // Listen for WooCommerce & BeRocket custom load events
                var loadEvents = 'berocket_ajax_products_loaded berocket_lmp_end berocket_lmp_after_add_products post-load wc_fragments_refreshed';
                window.jQuery(document).on(loadEvents, function() {
                    setTimeout(function() {
                        scanAndRewriteLinks(document.body);
                    }, 50);
                });

                window.jQuery(document).ajaxComplete(function(event, jqXHR, ajaxSettings) {
                    setTimeout(function() {
                        scanAndRewriteLinks(document.body);
                    }, 50);
                });
            }

            // Intercept standard fetch API
            if (window.fetch) {
                var originalFetch = window.fetch;
                window.fetch = function(input, init) {
                    init = init || {};
                    init.headers = init.headers || {};
                    if (init.headers instanceof Headers) {
                        init.headers.append('X-WGR-Lang', activeLang);
                    } else if (typeof init.headers === 'object') {
                        init.headers['X-WGR-Lang'] = activeLang;
                    }
                    if (typeof input === 'string') {
                        input = prefixInternalUrl(input);
                    }
                    return originalFetch.apply(this, [input, init]);
                };
            }

            // Intercept XMLHttpRequest
            if (window.XMLHttpRequest) {
                var originalOpen = XMLHttpRequest.prototype.open;
                var originalSend = XMLHttpRequest.prototype.send;
                XMLHttpRequest.prototype.open = function(method, url) {
                    url = prefixInternalUrl(url);
                    this._wgrUrl = url;
                    return originalOpen.apply(this, arguments);
                };
                XMLHttpRequest.prototype.send = function() {
                    try {
                        this.setRequestHeader('X-WGR-Lang', activeLang);
                    } catch(e) {}
                    this.addEventListener('load', function() {
                        setTimeout(function() {
                            scanAndRewriteLinks(document.body);
                        }, 50);
                    });
                    return originalSend.apply(this, arguments);
                };
            }
        }
    }

    // Run regardless of DOMContentLoaded state
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSwitcher);
    } else {
        initSwitcher();
    }
})();
