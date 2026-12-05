// assets/js/script.js
// Small shared JavaScript helpers. Kept minimal for now.

// Ask before submitting anything marked with data-confirm.
document.addEventListener('submit', function (event) {
    var form = event.target;
    var message = form.getAttribute('data-confirm');

    if (message && !confirm(message)) {
        event.preventDefault();
    }
});
