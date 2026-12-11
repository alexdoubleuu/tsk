document.querySelectorAll('textarea[data-submit-shortcut]').forEach((box) => {
    box.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || !event.ctrlKey || event.repeat || event.isComposing) {
            return;
        }

        event.preventDefault();
        box.form.requestSubmit();
    });
});

const capture = document.getElementById('capture-form');

if (capture) {
    const box = document.getElementById('context');
    const status = document.getElementById('capture-status');
    const button = capture.querySelector('button[type="submit"]');
    let pending = false;

    capture.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (pending) {
            return;
        }

        pending = true;
        const submitted = box.value;
        const body = new FormData(capture);
        const action = new URL(capture.action);
        const current = new URL(window.location.href);
        for (const name of ['pending_page', 'history_page']) {
            const page = current.searchParams.get(name);
            if (page) {
                action.searchParams.set(name, page);
            }
        }
        button.disabled = true;
        capture.setAttribute('aria-busy', 'true');
        status.className = 'capture-status small';
        status.textContent = 'Adding task...';

        try {
            const response = await fetch(action, {
                method: 'POST',
                body,
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            let result;
            try {
                result = await response.json();
            } catch {
                throw new Error('The server response could not be read. Check the task list before retrying; the task may have been saved.');
            }
            if (!response.ok) {
                if (response.status >= 500) {
                    throw new Error('The server could not confirm the result. Check the task list before retrying; the task may have been saved.');
                }
                throw new Error(result.errors?.context?.[0] || result.message || 'Could not add the task. Please try again.');
            }
            if (typeof result.html !== 'string' || typeof result.message !== 'string') {
                throw new Error('The server response was incomplete. Check the task list before retrying; the task may have been saved.');
            }

            if (box.value === submitted) {
                box.value = '';
            }
            const list = document.getElementById('pending-list');
            if (list.querySelector('details[open]')) {
                status.textContent = 'Task added. Refresh the page to update the list after finishing your open edit.';
            } else {
                const template = document.createElement('template');
                template.innerHTML = result.html;
                const updated = template.content.querySelector('#pending-list');
                if (!updated) {
                    throw new Error('Task added, but the list could not be updated. Refresh the page to see it.');
                }
                list.replaceWith(updated);
                status.textContent = result.message;
            }
            status.classList.add('capture-success');
        } catch (error) {
            status.classList.add('capture-error');
            status.textContent = error instanceof TypeError
                ? 'Connection lost. Check the task list before retrying; the task may have been saved.'
                : error.message;
        } finally {
            pending = false;
            button.disabled = false;
            capture.removeAttribute('aria-busy');
        }
    });
}
