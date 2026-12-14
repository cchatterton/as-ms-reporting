document.querySelectorAll('.asms-terms-panel').forEach(function (panel) {
    'use strict';

    const list = panel.querySelector('.asms-term-list');
    const template = panel.querySelector('template');
    let dragged = null;
    let next = Number(panel.dataset.next);

    function renumber() {
        Array.from(list.children).forEach(function (row, index) {
            row.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(/\[(?:\d+|__index__)\](?=\[)/, '[' + index + ']');
            });
        });
        next = list.children.length;
    }

    panel.querySelector('.asms-term-add').addEventListener('click', function () {
        if (next >= 100) {
            return;
        }
        const fragment = template.content.cloneNode(true);
        const name = fragment.querySelector('input[type="text"]');
        list.appendChild(fragment);
        renumber();
        name.focus();
    });

    list.addEventListener('click', function (event) {
        const button = event.target.closest('button');
        if (!button) {
            return;
        }
        const row = button.closest('.asms-term-row');
        if (button.classList.contains('asms-term-up') && row.previousElementSibling) {
            list.insertBefore(row, row.previousElementSibling);
            button.focus();
        } else if (button.classList.contains('asms-term-down') && row.nextElementSibling) {
            list.insertBefore(row.nextElementSibling, row);
            button.focus();
        } else if (button.classList.contains('asms-term-remove')) {
            row.remove();
            panel.querySelector('.asms-term-add').focus();
        }
        renumber();
    });

    list.addEventListener('dragstart', function (event) {
        if (event.target.closest('.asms-term-handle')) {
            dragged = event.target.closest('.asms-term-row');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', 'term');
        }
    });
    list.addEventListener('dragover', function (event) {
        const row = event.target.closest('.asms-term-row');
        if (!dragged || !row || row === dragged) {
            return;
        }
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        const bounds = row.getBoundingClientRect();
        list.insertBefore(dragged, event.clientY < bounds.top + bounds.height / 2 ? row : row.nextElementSibling);
        renumber();
    });
    list.addEventListener('drop', function (event) {
        if (dragged) {
            event.preventDefault();
        }
    });
    list.addEventListener('dragend', function () { dragged = null; });
});
