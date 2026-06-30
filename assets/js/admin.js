/**
 * WP Global Rank Admin JavaScript
 */

(function ($) {
    'use strict';

    $(document).ready(function () {

        // AJAX Settings Save
        $('#wgrank-settings-form').on('submit', function (e) {
            var $form = $(this);
            var $button = $form.find('input[type="submit"]');

            // Show loading state
            $button.prop('disabled', true).val('Saving...');
        });

        // Cache Clear Confirmation
        $('.wgrank-clear-cache').on('click', function (e) {
            if (!confirm('Are you sure you want to clear all cache? This action cannot be undone.')) {
                e.preventDefault();
                return false;
            }
        });

        // Delete Cache Entry
        $('.wgrank-delete-cache').on('click', function (e) {
            if (!confirm('Are you sure you want to delete this cache entry?')) {
                e.preventDefault();
                return false;
            }
        });

        // License Activation
        $('#wgrank-license-form').on('submit', function (e) {
            var $form = $(this);
            var $button = $form.find('input[type="submit"]');
            var $licenseKey = $form.find('input[name="license_key"]');

            if ($licenseKey.val().trim() === '') {
                alert('Please enter a license key.');
                e.preventDefault();
                return false;
            }

            // Show loading state
            $button.prop('disabled', true).val('Activating...');
        });

        // Advanced Cleanup Confirmations
        $('form[onsubmit*="confirm"]').on('submit', function (e) {
            var confirmMessage = $(this).attr('onsubmit').match(/confirm\('(.+?)'\)/);
            if (confirmMessage && !confirm(confirmMessage[1])) {
                e.preventDefault();
                return false;
            }
        });

        // Sitemap Generation
        $('#wgrank-generate-sitemap').on('submit', function (e) {
            var $button = $(this).find('input[type="submit"]');
            $button.prop('disabled', true).val('Generating...');
        });

        // Language Selection Counter
        var updateLanguageCount = function (e) {
            var $checked = $('.wgrank-language-option input[type="checkbox"]:checked');
            var count = $checked.length;



            var $counter = $('#wgrank-language-count');

            if ($counter.length === 0) {
                $counter = $('<div id="wgrank-language-count" style="margin-top: 15px; font-weight: 600; color: #2271b1;"></div>');
                $('.wgrank-language-selector').after($counter);
            }

            $counter.text(count + ' language(s) selected');
        };

        $('.wgrank-language-option input[type="checkbox"]').on('change', updateLanguageCount);
        updateLanguageCount();

        // Smooth scroll to notices
        if ($('.notice').length > 0) {
            $('html, body').animate({
                scrollTop: $('.notice').first().offset().top - 100
            }, 500);
        }

        // --- NEW: Language Controls (Search, Select All, Deselect All) ---

        // Select All Button
        $('#wgrank-select-all').on('click', function () {
            // Only select checkboxes in visible options (respects search filter)
            $('.wgrank-language-option:visible input[type="checkbox"]').prop('checked', true).trigger('change');
            updateLanguageCount();
        });

        // Deselect All Button
        $('#wgrank-deselect-all').on('click', function () {
            // Only deselect checkboxes in visible options (respects search filter)
            $('.wgrank-language-option:visible input[type="checkbox"]').prop('checked', false).trigger('change');
            updateLanguageCount();
        });

        // Search Filter
        $('#wgrank-lang-search').on('keyup', function () {
            var value = $(this).val().toLowerCase();
            $('.wgrank-language-option').filter(function () {
                // Combine name and code for search (e.g. "French" or "fr")
                var text = $(this).data('name') + ' ' + $(this).data('code');
                $(this).toggle(text.toLowerCase().indexOf(value) > -1);
            });
        });

        // Prevent form submission on enter key in search box
        $('#wgrank-lang-search').on('keypress', function (e) {
            if (e.which == 13) {
                e.preventDefault();
            }
        });

    });

})(jQuery);
