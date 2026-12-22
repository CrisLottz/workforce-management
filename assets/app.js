// Shared behaviour for every page. Loaded with <script defer>, never inline.

// Ask before an action marked with data-confirm="question" (a link, or a form's submit button).
// The question arrives already escaped as an HTML attribute, so any quote in a translation is safe.
document.addEventListener('click', function (event) {
    var target = event.target.closest('[data-confirm]');
    if (target && !window.confirm(target.getAttribute('data-confirm'))) {
        event.preventDefault();
    }
});
