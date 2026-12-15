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
        const actions = summaries.querySelector('.asms-month-actions');
        const deleteMonth = actions.querySelector('.asms-delete-month');
        const status = actions.querySelector('.asms-delete-month-status');
        let selectedTab;

        function selectTab(selected) {
            selectedTab = selected;
            status.textContent = '';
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
        actions.hidden = false;

        deleteMonth.addEventListener('click', async function () {
            const tab = selectedTab;
            const label = tab.textContent.trim();
            if (!window.confirm('Delete ' + label + ' for ' + summaries.dataset.accountTitle + '? This permanently removes the timelogs, dated notes and saved summary for this month.')) {
                return;
            }
            deleteMonth.disabled = true;
            status.textContent = 'Deleting ' + label + '…';
            try {
                const response = await fetch(summaries.dataset.ajaxUrl, {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'asms_delete_report_month',
                        account: summaries.dataset.account,
                        nonce: summaries.dataset.deleteNonce,
                        month: tab.id.slice('asms-tab-'.length)
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    status.textContent = typeof result.data === 'string' ? result.data : 'The month could not be deleted. Try again.';
                    return;
                }
                const content = document.getElementById(tab.getAttribute('aria-controls')).querySelector('.asms-summary-content');
                const empty = document.createElement('p');
                empty.textContent = 'No summary for this month.';
                content.replaceChildren(empty);
                status.textContent = label + ' deleted. You can upload its timelogs again.';
            } catch {
                status.textContent = 'The month could not be deleted. Try again.';
            } finally {
                deleteMonth.disabled = false;
            }
        });
    }

    document.querySelectorAll('.asms-role-map').forEach(function (roleMap) {
        const roleRows = roleMap.querySelector('.asms-role-rows');
        const rowTemplate = roleMap.querySelector('.asms-role-template');
        const addPerson = roleMap.querySelector('.asms-add-role');
        if (roleMap.classList.contains('asms-people-repeater')) {
            const fileInput = roleMap.querySelector('.asms-people-file');
            const message = roleMap.querySelector('.asms-people-status');
            const nameKey = function (name) {
                return name.normalize('NFKD').toLowerCase().replace(/[^a-z0-9\s]/g, '').trim().replace(/\s+/g, ' ');
            };
            roleMap.querySelector('.asms-export-people').addEventListener('click', function () {
                const map = Object.create(null);
                Array.from(roleRows.children).forEach(function (row) {
                    const name = row.querySelector('input').value.trim();
                    if (name) {
                        map[name] = row.querySelector('select').value;
                    }
                });
                const url = URL.createObjectURL(new Blob([JSON.stringify(map, null, 2)], {type: 'application/json'}));
                const link = document.createElement('a');
                link.href = url;
                link.download = 'ms-people-and-roles.json';
                link.click();
                window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
                message.textContent = 'People and roles exported.';
            });
            roleMap.querySelector('.asms-import-people').addEventListener('click', function () {
                fileInput.click();
            });
            fileInput.addEventListener('change', async function () {
                const file = fileInput.files[0];
                fileInput.value = '';
                if (!file) {
                    return;
                }
                try {
                    if (file.size > 262144) {
                        throw new Error('Choose a JSON file under 256 KB.');
                    }
                    const input = JSON.parse((await file.text()).replace(/^\uFEFF/, ''));
                    if (!input || typeof input !== 'object' || Array.isArray(input)) {
                        throw new Error('Choose a JSON object with person names and role values.');
                    }
                    const entries = Object.entries(input);
                    const draft = rowTemplate.content.querySelector('select');
                    const active = new Map();
                    Array.from(draft.options).forEach(function (option) {
                        active.set(option.value, option.value);
                        active.set(option.text, option.value);
                    });
                    const current = new Map(Array.from(roleRows.children).map(function (row) {
                        return [nameKey(row.querySelector('input').value), row];
                    }));
                    const seen = new Set();
                    if (entries.length > 250 || entries.some(function ([name, role]) {
                        const key = nameKey(name);
                        if (!key || seen.has(key) || name.length > 160 || typeof role !== 'string' || !role.trim()) {
                            return true;
                        }
                        seen.add(key);
                        return false;
                    })) {
                        throw new Error('Use up to 250 people with distinct names and non-empty roles.');
                    }
                    let unknown = 0;
                    entries.forEach(function ([name, role]) {
                        let row = current.get(nameKey(name));
                        if (!row) {
                            const clone = rowTemplate.content.cloneNode(true);
                            row = clone.firstElementChild;
                            roleRows.appendChild(clone);
                            row.querySelector('input').value = name.trim();
                            current.set(nameKey(name), row);
                        }
                        const select = row.querySelector('select');
                        if (active.has(role)) {
                            select.value = active.get(role);
                        } else if (select.value !== role) {
                            unknown++;
                            if (select.value === '') {
                                select.value = 'Other';
                            }
                        }
                    });
                    message.textContent = 'Loaded ' + entries.length + ' assignments. Review the rows and save the account.'
                        + (unknown ? ' ' + unknown + ' unavailable roles kept their existing choice or defaulted to Other.' : '');
                } catch (error) {
                    message.textContent = error instanceof SyntaxError ? 'This file does not contain valid JSON.' : error.message;
                }
            });
        }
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
    const picker = box && box.querySelector('.ms-related-user-picker');
    if (!picker) {
        return;
    }

    const rows = box.querySelector('.ms-related-users-rows');
    const empty = box.querySelector('.ms-related-users-empty');
    const template = box.querySelector('.ms-related-user-template');
    const search = picker.querySelector('input[type="search"]');
    const results = picker.querySelector('.ms-related-user-results');
    const noResults = picker.querySelector('.ms-related-users-no-results');
    const addButton = picker.querySelector('.ms-add-related-user');
    const status = picker.querySelector('.ms-related-user-status');
    const options = Array.from(results.querySelectorAll('input')).map(function (input) {
        input.checked = false;
        const label = input.nextElementSibling.textContent;
        return {input: input, label: label, searchText: label.toLocaleLowerCase(), row: input.closest('li')};
    });
    const added = new Set(Array.from(rows.querySelectorAll('input'), function (input) { return input.value; }));
    const selected = new Set();

    function filterUsers() {
        const terms = search.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
        let matches = 0;
        options.forEach(function (option) {
            const visible = terms.length > 0 && !added.has(option.input.value)
                && terms.every(function (term) { return option.searchText.includes(term); });
            option.row.hidden = !visible;
            if (visible) {
                matches++;
            }
        });
        results.hidden = matches === 0;
        noResults.hidden = terms.length === 0 || matches > 0;
        empty.hidden = added.size > 0;
    }

    search.addEventListener('input', filterUsers);
    search.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });
    results.addEventListener('change', function (event) {
        const input = event.target;
        if (input.checked) {
            selected.add(input.value);
        } else {
            selected.delete(input.value);
        }
        addButton.disabled = selected.size === 0;
        status.textContent = selected.size ? selected.size + ' selected' : '';
    });
    addButton.addEventListener('click', function () {
        const count = selected.size;
        options.forEach(function (option) {
            const id = option.input.value;
            if (!selected.has(id) || added.has(id)) {
                return;
            }
            const clone = template.content.cloneNode(true);
            clone.querySelector('span').textContent = option.label;
            clone.querySelector('input').value = id;
            clone.querySelector('button').setAttribute('aria-label', 'Remove ' + option.label);
            rows.appendChild(clone);
            added.add(id);
            option.input.checked = false;
        });
        selected.clear();
        addButton.disabled = true;
        filterUsers();
        status.textContent = count + (count === 1 ? ' user added.' : ' users added.');
        search.focus();
    });

    rows.addEventListener('click', function (event) {
        const removeButton = event.target.closest('.ms-remove-related-user');
        if (removeButton) {
            const row = removeButton.closest('li');
            const next = row.nextElementSibling || row.previousElementSibling;
            added.delete(row.querySelector('input').value);
            row.remove();
            filterUsers();
            status.textContent = 'User removed.';
            (next ? next.querySelector('button') : search).focus();
        }
    });
    filterUsers();
    picker.hidden = false;
}());
