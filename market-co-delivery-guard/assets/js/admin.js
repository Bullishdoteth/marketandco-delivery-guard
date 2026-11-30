(function ($) {
    'use strict';

    var colorVars = {
        banner_bg_color: '--marketco-preview-bg',
        banner_text_color: '--marketco-preview-text',
        banner_border_color: '--marketco-preview-border',
        banner_accent_color: '--marketco-preview-accent',
        banner_button_bg_color: '--marketco-preview-button-bg',
        banner_button_text_color: '--marketco-preview-button-text',
        banner_secondary_button_bg_color: '--marketco-preview-secondary-bg',
        banner_secondary_button_text_color: '--marketco-preview-secondary-text',
        banner_toast_bg_color: '--marketco-preview-toast-bg',
        banner_toast_text_color: '--marketco-preview-toast-text',
        banner_error_color: '--marketco-preview-error'
    };

    var sizeVars = {
        banner_font_size: '--marketco-preview-font-size',
        banner_heading_font_size: '--marketco-preview-heading-size',
        banner_font_weight: '--marketco-preview-weight',
        banner_line_height: '--marketco-preview-line-height',
        banner_border_radius: '--marketco-preview-radius',
        banner_padding: '--marketco-preview-padding',
        banner_width: '--marketco-preview-width'
    };

    var pxKeys = ['banner_font_size', 'banner_heading_font_size', 'banner_border_radius', 'banner_padding', 'banner_width'];

    var fonts = {
        system: '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif',
        georgia: 'Georgia,"Times New Roman",serif',
        arial: 'Arial,Helvetica,sans-serif',
        verdana: 'Verdana,Geneva,sans-serif',
        trebuchet: '"Trebuchet MS",Helvetica,sans-serif',
        mono: '"Courier New",Courier,monospace'
    };

    function preview() {
        return document.querySelector('[data-marketco-banner-preview]');
    }

    function setVar(name, value) {
        var target = preview();
        if (target) {
            target.style.setProperty(name, value);
        }
    }

    function updatePreview(input) {
        var key = input.getAttribute('data-style-key');
        if (!key) {
            return;
        }

        var value = input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value;
        var textTarget = document.querySelector('[data-marketco-preview="' + key + '"]');

        if (textTarget) {
            textTarget.textContent = input.value;
        }

        if (colorVars[key]) {
            setVar(colorVars[key], value);
        }

        if (sizeVars[key]) {
            setVar(sizeVars[key], value + (pxKeys.indexOf(key) !== -1 ? 'px' : ''));
        }

        if (key === 'banner_font_family') {
            setVar('--marketco-preview-font', fonts[value] || fonts.system);
        }

        if (key === 'banner_alignment') {
            setVar('--marketco-preview-align', value);
            var actions = document.querySelector('.marketco-preview-actions');
            if (actions) {
                actions.style.justifyContent = value === 'center' ? 'center' : (value === 'right' ? 'flex-end' : 'flex-start');
            }
        }

        if (key === 'banner_shadow') {
            setVar('--marketco-preview-shadow', value === '1' ? '0 8px 28px rgba(0, 58, 37, 0.16)' : 'none');
        }
    }

    $(document).on('change input', '[data-style-key]', function () {
        updatePreview(this);
    });

    $(document).on('change', '.marketco-select-all', function () {
        $('.marketco-bulk-form input[type="checkbox"][name="location_ids[]"]').prop('checked', this.checked);
    });

    $(function () {
        if ($('.marketco-color-picker').length && $.fn.wpColorPicker) {
            $('.marketco-color-picker').wpColorPicker({
                change: function (event, ui) {
                    $(event.target).val(ui.color.toString()).trigger('input');
                },
                clear: function (event) {
                    $(event.target).trigger('input');
                }
            });
        }

        $('[data-style-key]').each(function () {
            updatePreview(this);
        });
    });
})(window.jQuery);
