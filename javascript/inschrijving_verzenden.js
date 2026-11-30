(() => {
    const form = document.getElementById('aanmelding');
    if (!form) return;

    let submitting = false;
    let timer;
    const button = form.querySelector('input[type="submit"][name="submit"]');

    function reset() {
        submitting = false;
        clearTimeout(timer);
        if (button) button.disabled = false;
    }

    form.addEventListener('submit', (event) => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        submitting = true;
        setTimeout(() => {
            if (button && submitting) button.disabled = true;
        }, 0);
        timer = setTimeout(reset, 120000);
    });

    window.addEventListener('pageshow', reset);
})();
