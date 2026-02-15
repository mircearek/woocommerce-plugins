(function ($) {
    'use strict';

    function clamp(val, min, max) {
        if (min !== null && val < min) return min;
        if (max !== null && val > max) return max;
        return val;
    }

    function getStep($input) {
        var step = $input.attr('step');
        if (step === 'any' || step === undefined || step === '') return 1;
        return parseFloat(step, 10) || 1;
    }

    function init() {
        $(document).on('click', '.archive-qty-minus', function () {
            var $form = $(this).closest('.archive-qty-cart-form');
            var $input = $form.find('.qty');
            if (!$input.length) return;
            var min = parseInt($input.attr('min'), 10);
            if (isNaN(min)) min = 1;
            var step = getStep($input);
            var val = parseInt($input.val(), 10);
            if (isNaN(val)) val = min;
            val = Math.max(min, val - step);
            $input.val(val);
        });

        $(document).on('click', '.archive-qty-plus', function () {
            var $form = $(this).closest('.archive-qty-cart-form');
            var $input = $form.find('.qty');
            if (!$input.length) return;
            var maxAttr = $input.attr('max');
            var max = (maxAttr === '' || maxAttr === undefined) ? null : parseInt(maxAttr, 10);
            if (max !== null && isNaN(max)) max = null;
            var step = getStep($input);
            var val = parseInt($input.val(), 10);
            if (isNaN(val)) val = 1;
            val = val + step;
            if (max !== null && val > max) val = max;
            $input.val(val);
        });

        // Clamp manually entered values to min/max on change/blur
        $(document).on('change blur', '.archive-qty-cart-form .qty', function () {
            var $input = $(this);
            var minAttr = $input.attr('min');
            var maxAttr = $input.attr('max');
            var min = (minAttr === undefined || minAttr === '') ? null : parseInt(minAttr, 10);
            var max = (maxAttr === undefined || maxAttr === '') ? null : parseInt(maxAttr, 10);
            if (isNaN(min)) min = 1;
            if (isNaN(max)) max = null;
            var val = parseInt($input.val(), 10);
            if (isNaN(val)) {
                $input.val(min !== null ? min : 1);
                return;
            }
            var step = getStep($input);
            val = clamp(val, min, max);
            $input.val(val);
        });

        // Prevent double submit: disable button on first submit
        $(document).on('submit', '.archive-qty-cart-form', function () {
            var $form = $(this);
            var $btn = $form.find('button[type="submit"]');
            if ($btn.length && !$btn.prop('disabled')) {
                $btn.prop('disabled', true);
            }
        });
    }

    $(function () {
        init();
    });
})(jQuery);
