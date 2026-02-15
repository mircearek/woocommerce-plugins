/**
 * Product Image Swatches – sync swatch clicks with variation select.
 */
(function ($) {
    'use strict';

    function init() {
        $(document.body).on('click', '.product-swatch-button', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var value = $btn.data('value');
            var $wrap = $btn.closest('.product-swatch-wrapper');
            var $select = $wrap.find('.product-swatch-select');

            if (!$select.length || value === undefined) return;

            $select.val(value).trigger('change');

            $wrap.find('.product-swatch-item').removeClass('selected');
            $wrap.find('.product-swatch-button').attr('aria-pressed', 'false');
            $btn.closest('.product-swatch-item').addClass('selected');
            $btn.attr('aria-pressed', 'true');
        });
    }

    $(function () {
        init();
    });
})(jQuery);
