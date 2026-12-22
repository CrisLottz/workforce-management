// The scheduler's week grid. Loaded as a file: the Content Security Policy runs no inline script (issue #22).

// A day marked off has no times: its time inputs are cleared and disabled, and the card dims (.is-off).
function syncDayOff(checkbox) {
    var card = checkbox.closest('.day-card');
    card.querySelectorAll('input[type="time"]').forEach(function (input) {
        input.disabled = checkbox.checked;
        if (checkbox.checked) {
            input.value = '';
        }
    });
    card.classList.toggle('is-off', checkbox.checked);
}

document.querySelectorAll('.off-toggle').forEach(function (checkbox) {
    checkbox.addEventListener('change', function () {
        syncDayOff(checkbox);
    });
    if (checkbox.checked) {
        syncDayOff(checkbox);
    }
});
