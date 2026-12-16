const singleReport = document.querySelector('.ms-single-report a');
if (singleReport && singleReport.origin === window.location.origin && singleReport.href !== window.location.href) {
    window.location.replace(singleReport.href);
}

document.querySelectorAll('.ms-related-accounts').forEach(function (portfolio) {
    'use strict';

    const usageMonth = portfolio.querySelector('.ms-usage-month');
    const usageRow = portfolio.querySelector('[data-ms-usage-rate]');
    const revenueRow = portfolio.querySelector('[data-ms-revenue-rate]');
    if (usageMonth && usageRow && revenueRow) {
        const cells = usageRow.querySelectorAll('td');
        const revenueCells = revenueRow.querySelectorAll('td');
        const usageStatus = portfolio.querySelector('.ms-usage-status');
        let selected = usageMonth.value;
        let pending = null;
        usageMonth.addEventListener('change', async function () {
            if (pending) {
                pending.abort();
            }
            const request = new AbortController();
            pending = request;
            const month = usageMonth.value;
            usageRow.setAttribute('aria-busy', 'true');
            revenueRow.setAttribute('aria-busy', 'true');
            usageStatus.textContent = 'Updating pace…';
            try {
                const response = await fetch(usageMonth.dataset.msAjaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    signal: request.signal,
                    body: new URLSearchParams({action: 'asms_usage_rate', nonce: usageMonth.dataset.msNonce, month: month})
                });
                const result = await response.json();
                if (pending !== request) {
                    return;
                }
                if (!response.ok || !result.success || !Array.isArray(result.data.values) || result.data.values.length !== cells.length
                    || !Array.isArray(result.data.revenue) || result.data.revenue.length !== revenueCells.length) {
                    throw new Error('Could not load that month. Try again.');
                }
                cells.forEach(function (cell, index) {
                    cell.textContent = result.data.values[index];
                });
                revenueCells.forEach(function (cell, index) {
                    cell.textContent = result.data.revenue[index];
                });
                selected = month;
                usageStatus.textContent = '';
                const url = new URL(window.location.href);
                url.searchParams.set('ms_usage_month', month);
                window.history.replaceState(window.history.state, '', url);
            } catch (error) {
                if (pending === request) {
                    usageMonth.value = selected;
                    usageStatus.textContent = 'Could not load that month. Try again.';
                }
            } finally {
                if (pending === request) {
                    pending = null;
                    usageRow.removeAttribute('aria-busy');
                    revenueRow.removeAttribute('aria-busy');
                }
            }
        });
    }

    const groups = portfolio.querySelectorAll('[data-ms-agreement-group]');
    const buttons = portfolio.querySelectorAll('.ms-agreement-filter-button');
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
                const filterMatches = !active || (active.field === 'msVariationMonths'
                    ? card.dataset.msVariationMonths.split(' ').includes(active.value)
                    : card.dataset[active.field] === active.value);
                card.hidden = !nameMatches || !filterMatches;
                if (!card.hidden) {
                    visible++;
                }
            });
            group.hidden = visible === 0;
            count += visible;
        });
        buttons.forEach(function (button) {
            const selected = active && button.dataset[active.buttonField] === active.value;
            button.setAttribute('aria-pressed', String(Boolean(selected)));
        });
        controls.hidden = !active && !query;
        const label = active ? active.label + ' · ' : '';
        status.textContent = controls.hidden ? '' : label + (count ? count + (count === 1 ? ' agreement' : ' agreements') : 'No matching clients.');
    }

    buttons.forEach(function (button) {
        button.disabled = false;
        button.closest('th, td').addEventListener('click', function (event) {
            if (!button.contains(event.target)) {
                button.click();
            }
        });
        button.addEventListener('click', function () {
            lastButton = button;
            const {msFilterAge: age, msFilterPace: pace, msFilterVariationMonth: month} = button.dataset;
            let selection;
            if (month !== undefined) {
                const label = button.closest('table').tHead.rows[0].cells[button.closest('td').cellIndex].textContent;
                selection = {field: 'msVariationMonths', buttonField: 'msFilterVariationMonth', value: month, label: 'Variations in ' + label};
            } else if (age !== undefined) {
                selection = {field: 'msAgreementAge', buttonField: 'msFilterAge', value: age, label: 'Month ' + age};
            } else {
                selection = {field: 'msPaceGuidance', buttonField: 'msFilterPace', value: pace, label: pace};
            }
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
