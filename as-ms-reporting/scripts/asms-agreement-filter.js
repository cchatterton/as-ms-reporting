const singleReport = document.querySelector('.ms-single-report a');
if (singleReport && singleReport.origin === window.location.origin && singleReport.href !== window.location.href) {
    window.location.replace(singleReport.href);
}

document.querySelectorAll('.ms-related-accounts').forEach(function (portfolio) {
    'use strict';

    const usageMonth = portfolio.querySelector('.ms-usage-month');
    const committedOnly = portfolio.querySelector('.ms-committed-only');
    const usageRow = portfolio.querySelector('[data-ms-usage-rate]');
    const revenueRow = portfolio.querySelector('[data-ms-revenue-rate]');
    if (usageMonth && committedOnly && usageRow && revenueRow) {
        const cells = usageRow.querySelectorAll('td');
        const revenueCells = revenueRow.querySelectorAll('td');
        const usageStatus = portfolio.querySelector('.ms-usage-status');
        const commitment = committedOnly.closest('.ms-pace-commitment');
        const loading = commitment.querySelector('.ms-pace-loading');
        let selectedMonth = usageMonth.value;
        let selectedCommittedOnly = committedOnly.checked;
        let pending = null;
        async function updatePace() {
            if (pending) {
                pending.abort();
            }
            const request = new AbortController();
            pending = request;
            const month = usageMonth.value;
            const committed = committedOnly.checked;
            usageRow.setAttribute('aria-busy', 'true');
            revenueRow.setAttribute('aria-busy', 'true');
            usageStatus.textContent = '';
            commitment.classList.add('is-updating');
            loading.textContent = 'Updating pace…';
            try {
                const response = await fetch(usageMonth.dataset.msAjaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    signal: request.signal,
                    body: new URLSearchParams({
                        action: 'asms_usage_rate',
                        nonce: usageMonth.dataset.msNonce,
                        month: month,
                        committed_only: committed ? '1' : '0'
                    })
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
                selectedMonth = month;
                selectedCommittedOnly = committed;
                usageStatus.textContent = '';
                const url = new URL(window.location.href);
                url.searchParams.set('ms_usage_month', month);
                if (committed) {
                    url.searchParams.set('ms_committed_only', '1');
                } else {
                    url.searchParams.delete('ms_committed_only');
                }
                window.history.replaceState(window.history.state, '', url);
            } catch (error) {
                if (pending === request) {
                    usageMonth.value = selectedMonth;
                    committedOnly.checked = selectedCommittedOnly;
                    usageStatus.textContent = 'Could not update pace. Try again.';
                }
            } finally {
                if (pending === request) {
                    pending = null;
                    commitment.classList.remove('is-updating');
                    loading.textContent = '';
                    usageRow.removeAttribute('aria-busy');
                    revenueRow.removeAttribute('aria-busy');
                }
            }
        }
        usageMonth.addEventListener('change', updatePace);
        committedOnly.addEventListener('change', updatePace);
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
