// The employee panel: the clock, and the browser's location for the punch form (issue #17).
// Settings and messages come from data attributes, so the page needs no inline script.

(function () {
    var display = document.querySelector('.clock-display[data-timezone]');
    if (!display) {
        return;
    }
    var options = {timeZone: display.getAttribute('data-timezone')};
    var locale = display.getAttribute('data-locale');
    var time = new Intl.DateTimeFormat(locale, Object.assign({hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false}, options));
    var date = new Intl.DateTimeFormat(locale, Object.assign({weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'}, options));
    function tick() {
        var now = new Date();
        document.getElementById('clock').textContent = time.format(now);
        document.getElementById('date').textContent = date.format(now);
    }
    tick();
    setInterval(tick, 1000);
})();

(function () {
    var form = document.getElementById('punch-form');
    if (!form) {
        return;
    }
    var required = form.getAttribute('data-require-location') === '1';
    var status = document.getElementById('location_status');
    var buttons = form.querySelectorAll('button[type="submit"]');
    function say(text) {
        status.textContent = text;
    }
    function failed(text) {
        // Without a location the punch is saved and flagged, unless the setting requires one.
        var sentence = /[.!?]$/.test(text) ? text : text + '.';
        say(required ? sentence + ' ' + form.getAttribute('data-geo-needed') : sentence);
    }
    if (!navigator.geolocation) {
        failed(form.getAttribute('data-geo-unsupported'));
        return;
    }
    navigator.geolocation.getCurrentPosition(function (position) {
        document.getElementById('latitude').value = position.coords.latitude;
        document.getElementById('longitude').value = position.coords.longitude;
        document.getElementById('accuracy').value = position.coords.accuracy;
        say(form.getAttribute('data-geo-captured'));
        buttons.forEach(function (button) {
            button.disabled = false;
        });
    }, function (error) {
        failed(form.getAttribute('data-geo-error') + error.message);
    }, {enableHighAccuracy: true, timeout: 20000, maximumAge: 60000});
})();
