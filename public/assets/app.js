// Shared behaviour for every page. Loaded with <script defer>, never inline.

// Ask before an action marked with data-confirm="question" (a link, or a form's submit button).
// The question arrives already escaped as an HTML attribute, so any quote in a translation is safe.
document.addEventListener('click', function (event) {
    var target = event.target.closest('[data-confirm]');
    if (target && !window.confirm(target.getAttribute('data-confirm'))) {
        event.preventDefault();
    }
});

// A form marked data-submit-once is sent once: its submit buttons are disabled as it goes, so a double
// click doesn't send it twice (the server refuses a repeated punch anyway, issue #16).
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.hasAttribute('data-submit-once')) {
        return;
    }
    if (form.getAttribute('data-sent') === '1') {
        event.preventDefault();
        return;
    }
    form.setAttribute('data-sent', '1');
    form.querySelectorAll('button[type="submit"]').forEach(function (button) {
        button.disabled = true;
    });
});

// Coming back with the browser's Back button can restore the page with its buttons still disabled.
window.addEventListener('pageshow', function () {
    // Only forms this script disabled: a button a page keeps disabled for its own reason stays so.
    document.querySelectorAll('form[data-submit-once][data-sent]').forEach(function (form) {
        form.removeAttribute('data-sent');
        form.querySelectorAll('button[type="submit"]').forEach(function (button) {
            button.disabled = false;
        });
    });
});

// A file input with data-max-bytes refuses a larger file before it is sent, with the message in
// data-too-large, so a phone doesn't upload a photo the server would turn away (issue #29).
document.addEventListener('change', function (event) {
    var input = event.target;
    if (!input.matches || !input.matches('input[type="file"][data-max-bytes]')) {
        return;
    }
    var tooLarge = Array.prototype.some.call(input.files || [], function (file) {
        return file.size > Number(input.getAttribute('data-max-bytes'));
    });
    input.setCustomValidity(tooLarge ? input.getAttribute('data-too-large') : '');
    if (tooLarge) {
        input.reportValidity();
    }
});

// A button marked data-fill-location="field id" puts the browser's location in that field, and says in the
// element named by data-status how accurate it is: a computer without GPS can be kilometers off (issue #42).
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-fill-location]');
    if (!button) {
        return;
    }
    var status = document.getElementById(button.getAttribute('data-status'));
    if (!navigator.geolocation) {
        status.textContent = button.getAttribute('data-geo-unsupported');
        return;
    }
    status.textContent = button.getAttribute('data-geo-waiting');
    button.disabled = true;
    navigator.geolocation.getCurrentPosition(function (position) {
        document.getElementById(button.getAttribute('data-fill-location')).value =
            position.coords.latitude.toFixed(6) + ', ' + position.coords.longitude.toFixed(6);
        status.textContent = button.getAttribute('data-geo-captured').replace('%d', Math.round(position.coords.accuracy));
        button.disabled = false;
    }, function (error) {
        status.textContent = button.getAttribute('data-geo-error') + error.message;
        button.disabled = false;
    }, {enableHighAccuracy: true, timeout: 20000, maximumAge: 0});
});

// A field marked data-autosubmit sends its form as soon as it changes, like the scheduler's employee
// and week pickers. It replaces onchange="this.form.submit()", which the Content Security Policy blocks.
document.addEventListener('change', function (event) {
    var field = event.target;
    if (field.hasAttribute && field.hasAttribute('data-autosubmit') && field.form) {
        field.form.submit();
    }
});
