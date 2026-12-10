document.querySelectorAll('textarea[data-submit-shortcut]').forEach((box) => {
    box.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || !event.ctrlKey || event.repeat || event.isComposing) {
            return;
        }

        event.preventDefault();
        box.form.requestSubmit();
    });
});
