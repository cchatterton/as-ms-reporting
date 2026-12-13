(function () {
    'use strict';

    const summaries = document.querySelector('.asms-monthly-summaries');
    if (summaries) {
        const tablist = summaries.querySelector('.asms-summary-tabs');
        const tabs = Array.from(tablist.querySelectorAll('button'));

        function selectTab(selected) {
            tabs.forEach(function (tab) {
                const active = tab === selected;
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
                document.getElementById(tab.getAttribute('aria-controls')).hidden = !active;
            });
        }

        tablist.setAttribute('role', 'tablist');
        tabs.forEach(function (tab, index) {
            tab.setAttribute('role', 'tab');
            document.getElementById(tab.getAttribute('aria-controls')).setAttribute('role', 'tabpanel');
            tab.addEventListener('click', function () { selectTab(tab); });
            tab.addEventListener('keydown', function (event) {
                const targets = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: tabs.length - 1 };
                if (!Object.prototype.hasOwnProperty.call(targets, event.key)) {
                    return;
                }
                event.preventDefault();
                const target = tabs[(targets[event.key] + tabs.length) % tabs.length];
                selectTab(target);
                target.focus();
            });
        });
        selectTab(document.getElementById('asms-tab-' + summaries.dataset.selected));
        tablist.hidden = false;
    }

    const roleMap = document.querySelector('.asms-role-map');
    if (roleMap) {
        const roleRows = roleMap.querySelector('.asms-role-rows');
        const rowTemplate = roleMap.querySelector('.asms-role-template');
        const addPerson = roleMap.querySelector('.asms-add-role');
        addPerson.addEventListener('click', function () {
            const row = rowTemplate.content.cloneNode(true);
            const name = row.querySelector('input');
            roleRows.appendChild(row);
            name.focus();
        });
        roleRows.addEventListener('click', function (event) {
            const button = event.target.closest('.asms-remove-role');
            if (button) {
                const row = button.closest('.asms-role-row');
                const next = row.nextElementSibling || row.previousElementSibling;
                row.remove();
                (next ? next.querySelector('input') : addPerson).focus();
            }
        });
    }

    const box = document.getElementById('ms_related_users');

    if (!box || box.dataset.repeaterReady) {
        return;
    }

    box.dataset.repeaterReady = '1';

    const rows = box.querySelector('.ms-related-users-rows');
    const template = box.querySelector('.ms-related-user-template');
    const addButton = box.querySelector('.ms-add-related-user');

    if (!rows || !template || !addButton) {
        return;
    }

    addButton.addEventListener('click', function () {
        rows.appendChild(template.content.cloneNode(true));
    });

    rows.addEventListener('click', function (event) {
        const removeButton = event.target.closest('.ms-remove-related-user');

        if (removeButton) {
            removeButton.closest('.ms-related-user-row').remove();
        }
    });
}());
