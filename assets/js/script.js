// assets/js/script.js
// Small, dependency-free interactions. Everything degrades gracefully.

document.addEventListener('DOMContentLoaded', function () {

    // ---- 1. Highlight the current page in the navigation ---------------
    var here = window.location.pathname.replace(/\/+$/, '');

    document.querySelectorAll('.navbar .nav-link[href]').forEach(function (link) {
        var target = link.getAttribute('href').replace(/\/+$/, '');

        if (target && (here === target || (target !== '' && here.indexOf(target) === 0 && target.indexOf('index.php') === -1))) {
            link.classList.add('active');
            link.setAttribute('aria-current', 'page');
        }
    });

    // ---- 2. Gentle rise-in on cards ------------------------------------
    document.querySelectorAll('.card').forEach(function (card, i) {
        card.classList.add('rise');
        card.style.animationDelay = Math.min(i * 25, 200) + 'ms';
    });

    // ---- 3. Ask before submitting forms marked with data-confirm -------
    document.addEventListener('submit', function (event) {
        var message = event.target.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });

    // ---- 4. Password show/hide toggle ----------------------------------
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!input) return;

            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            btn.textContent = showing ? 'Show' : 'Hide';
            btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
        });
    });

    // ---- 5. Live filter for any table marked with data-filter-table ----
    var filter = document.querySelector('[data-filter-input]');

    if (filter) {
        var table = document.querySelector(filter.getAttribute('data-filter-input'));
        var empty = document.querySelector('[data-filter-empty]');

        if (table) {
            var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'));

            filter.addEventListener('input', function () {
                var needle = filter.value.trim().toLowerCase();
                var visible = 0;

                rows.forEach(function (row) {
                    var match = row.textContent.toLowerCase().indexOf(needle) !== -1;
                    row.style.display = match ? '' : 'none';
                    if (match) visible++;
                });

                if (empty) {
                    empty.style.display = visible === 0 ? '' : 'none';
                }
            });
        }
    }

});
