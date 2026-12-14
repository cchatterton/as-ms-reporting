(function () {
    'use strict';

    const editorUrl = new URL(window.location.href);
    if (editorUrl.searchParams.has('asms_roles_updated')) {
        const heading = document.querySelector('#poststuff');
        if (heading) {
            const notice = document.createElement('p');
            notice.className = 'notice notice-success';
            notice.setAttribute('role', 'status');
            notice.textContent = 'Report updated.';
            heading.prepend(notice);
        }
        editorUrl.searchParams.delete('asms_roles_updated');
        window.history.replaceState(null, '', editorUrl);
    }

    const progress = document.getElementById('asms-role-progress');
    if (progress) {
        const job = JSON.parse(progress.dataset.job);
        const bar = progress.querySelector('.asms-week-progress');
        const status = progress.querySelector('.asms-week-status');
        const actions = progress.querySelector('.asms-week-actions');
        const [retry, later] = actions.querySelectorAll('button');
        const resume = document.getElementById('asms-resume-role-job');
        let done = job.done;
        let running = false;
        job.weeks.forEach(function () {
            bar.appendChild(document.createElement('span'));
        });

        function drawProgress() {
            Array.from(bar.children).forEach(function (segment, index) {
                segment.classList.toggle('asms-week-complete', index < done);
            });
        }

        async function processWeeks() {
            if (running) {
                return;
            }
            running = true;
            actions.hidden = true;
            try {
                while (done < job.weeks.length) {
                    status.textContent = 'Week ' + (done + 1) + ' of ' + job.weeks.length + ' · ' + job.weeks[done];
                    const response = await fetch(job.url, {
                        method: 'POST',
                        body: new URLSearchParams({
                            action: 'asms_process_role_week',
                            account: job.account,
                            job: job.job,
                            week: done,
                            nonce: job.nonce
                        })
                    });
                    const result = await response.json();
                    if (!result.success) {
                        throw new Error(result.data && result.data.message ? result.data.message : 'The week could not be processed.');
                    }
                    if (!Number.isInteger(result.data.done) || result.data.done <= done || result.data.done > job.weeks.length) {
                        throw new Error('Progress could not be confirmed. Reload the account to continue.');
                    }
                    done = result.data.done;
                    drawProgress();
                }
                status.textContent = 'Report updated.';
                window.setTimeout(function () {
                    progress.close();
                    editorUrl.searchParams.set('asms_roles_updated', '1');
                    window.location.replace(editorUrl);
                }, 500);
            } catch (error) {
                status.textContent = 'Week ' + (done + 1) + ' of ' + job.weeks.length + ' paused. ' + error.message;
                actions.hidden = false;
                retry.focus();
            } finally {
                running = false;
            }
        }

        function openProgress() {
            resume.hidden = true;
            progress.showModal();
            drawProgress();
            processWeeks();
        }

        retry.addEventListener('click', processWeeks);
        later.addEventListener('click', function () {
            progress.close();
            resume.hidden = false;
            resume.focus();
        });
        resume.addEventListener('click', openProgress);
        progress.addEventListener('cancel', function (event) { event.preventDefault(); });
        openProgress();
    }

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

    document.querySelectorAll('.asms-role-map').forEach(function (roleMap) {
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
    });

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
