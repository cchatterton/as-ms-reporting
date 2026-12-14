document.querySelectorAll('.ms-related-accounts').forEach(function (portfolio) {
    'use strict';

    const groups = portfolio.querySelectorAll('[data-ms-agreement-group]');
    const buttons = portfolio.querySelectorAll('[data-ms-filter-age]');
    const controls = portfolio.querySelector('.ms-agreement-filter-status');
    if (!controls || !buttons.length) {
        return;
    }
    const status = controls.querySelector('[role="status"]');
    const clear = controls.querySelector('button');
    let active = '';
    let lastButton = null;

    function filter(month) {
        active = month;
        let count = 0;
        groups.forEach(function (group) {
            let visible = 0;
            group.querySelectorAll('[data-ms-agreement-age]').forEach(function (card) {
                card.hidden = month !== '' && card.dataset.msAgreementAge !== month;
                if (!card.hidden) {
                    visible++;
                }
            });
            group.hidden = visible === 0;
            count += visible;
        });
        buttons.forEach(function (button) {
            button.setAttribute('aria-pressed', String(button.dataset.msFilterAge === month));
        });
        controls.hidden = month === '';
        status.textContent = month === '' ? '' : 'Month ' + month + ' · ' + count + (count === 1 ? ' agreement' : ' agreements');
    }

    buttons.forEach(function (button) {
        button.disabled = false;
        button.addEventListener('click', function () {
            lastButton = button;
            filter(active === button.dataset.msFilterAge ? '' : button.dataset.msFilterAge);
            if (active !== '') {
                clear.focus();
            }
        });
    });
    clear.addEventListener('click', function () {
        filter('');
        if (lastButton) {
            lastButton.focus();
        }
    });
});
