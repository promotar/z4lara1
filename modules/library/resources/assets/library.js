(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-library-print]');
        if (!button) {
            return;
        }
        event.preventDefault();
        window.print();
    });
})();
