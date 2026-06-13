/**
 * ReplyMind — Settings tab
 * Filters the model dropdown to show only options for the selected provider.
 */
(function ($) {
    'use strict';

    function updateModelOptions() {
        var $provider = $('#replymind_provider');
        var $model    = $('#replymind_model');

        if (!$provider.length || !$model.length) {
            return;
        }

        var provider     = $provider.val();
        var currentModel = $model.val();

        $model.find('option').each(function () {
            var forProvider = $(this).data('provider') === provider;
            $(this).toggle(forProvider).prop('disabled', !forProvider);
        });

        var $saved = $model.find('option[value="' + currentModel + '"]');
        if ($saved.length && $saved.data('provider') === provider) {
            $model.val(currentModel);
        } else {
            $model.val(
                $model.find('option[data-provider="' + provider + '"]').first().val()
            );
        }
    }

    $(function () {
        updateModelOptions();
        $('#replymind_provider').on('change', updateModelOptions);
    });
})(jQuery);
