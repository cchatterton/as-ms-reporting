document.querySelectorAll('.ms-related-accounts').forEach(function (portfolio) {
    'use strict';

    const usageMonth = portfolio.querySelector('.ms-usage-month');
    if (usageMonth) {
        usageMonth.addEventListener('change', function () {
            window.location.assign(usageMonth.value);
        });
    }

    const groups = portfolio.querySelectorAll('[data-ms-agreement-group]');
    const buttons = portfolio.querySelectorAll('[data-ms-filter-age], [data-ms-filter-pace]');
    const controls = portfolio.querySelector('.ms-agreement-filter-status');
    const search = portfolio.querySelector('.ms-client-search');
    if (!controls || !search) {
        return;
    }
    const input = search.querySelector('input');
    search.hidden = false;
    const status = controls.querySelector('[role="status"]');
    const clear = controls.querySelector('button');
    let active = null;
    let lastButton = null;

    function filter(selection) {
        active = selection;
        const query = input.value.trim().toLocaleLowerCase();
        let count = 0;
        groups.forEach(function (group) {
            let visible = 0;
            group.querySelectorAll('[data-ms-agreement-age]').forEach(function (card) {
                const nameMatches = card.dataset.msClientName.toLocaleLowerCase().includes(query);
                card.hidden = !nameMatches || Boolean(active && card.dataset[active.field] !== active.value);
                if (!card.hidden) {
                    visible++;
                }
            });
            group.hidden = visible === 0;
            count += visible;
        });
        buttons.forEach(function (button) {
            const selected = active && (active.field === 'msAgreementAge'
                ? button.dataset.msFilterAge === active.value
                : button.dataset.msFilterPace === active.value);
            button.setAttribute('aria-pressed', String(Boolean(selected)));
        });
        controls.hidden = !active && !query;
        const label = active ? active.label + ' · ' : '';
        status.textContent = controls.hidden ? '' : label + (count ? count + (count === 1 ? ' agreement' : ' agreements') : 'No matching clients.');
    }

    buttons.forEach(function (button) {
        button.disabled = false;
        button.addEventListener('click', function () {
            lastButton = button;
            const age = button.dataset.msFilterAge;
            const selection = age === undefined
                ? {field: 'msPaceGuidance', value: button.dataset.msFilterPace, label: button.dataset.msFilterPace}
                : {field: 'msAgreementAge', value: age, label: 'Month ' + age};
            filter(active && active.field === selection.field && active.value === selection.value ? null : selection);
            if (active) {
                clear.focus();
            }
        });
    });
    input.addEventListener('input', function () {
        filter(active);
    });
    clear.addEventListener('click', function () {
        const hadSearch = input.value !== '';
        input.value = '';
        filter(null);
        if (hadSearch || !lastButton) {
            input.focus();
        } else {
            lastButton.focus();
        }
    });
});
