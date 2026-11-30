(function ($) {
    'use strict';

    $(document).on('change', '.marketco-select-all', function () {
        $('.marketco-bulk-form input[type="checkbox"][name="location_ids[]"]').prop('checked', this.checked);
    });
})(window.jQuery);
