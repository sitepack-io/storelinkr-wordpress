/**
 * Fills the StoreLinkr battery select of a variable product with the batteries of the chosen variation.
 */
jQuery(function ($) {
    $('form.variations_form').each(function () {
        var $form = $(this);
        var $wrapper = $form.find('.storelinkr-battery-choice');
        var $select = $wrapper.find('select');

        if ($select.length === 0) {
            return;
        }

        function reset() {
            $select.empty();
            $select.prop('disabled', true);
            $wrapper.hide();
        }

        $form.on('found_variation', function (event, variation) {
            var batteries = (variation && variation.storelinkr_batteries) || [];

            if (batteries.length < 2) {
                reset();
                return;
            }

            $select.empty();
            batteries.forEach(function (battery) {
                $('<option>')
                    .val(battery.key)
                    .text(battery.text)
                    .prop('selected', battery.selected === true)
                    .appendTo($select);
            });
            $select.prop('disabled', false);
            $wrapper.show();
        });

        $form.on('reset_data hide_variation', reset);

        reset();
    });
});
