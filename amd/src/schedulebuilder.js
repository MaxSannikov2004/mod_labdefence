// This file is part of Moodle - http://moodle.org/.

/**
 * Guided Lab Defence schedule planner.
 *
 * The legacy Moodle form remains a complete non-JS fallback. With JavaScript the
 * period and weekly availability are edited through a large-hour planner, while
 * the proven preview/create backend contract remains unchanged.
 *
 * @module mod_labdefence/schedulebuilder
 */
define(['core/ajax', 'core/str', 'core/notification'],
    function(Ajax, Str, Notification) {
        'use strict';

        const COMPACT_HOUR_HEIGHT = 36;
        const DETAILED_HOUR_HEIGHT = 64;
        const GRID_START = 8 * 60;
        const GRID_END = 22 * 60;
        const MAX_EXISTING_RANGE_DAYS = 42;

        const field = (form, name) => form.querySelector('[name="' + name + '"]') ||
            (form.id ? document.querySelector('[form="' + form.id + '"][name="' + name + '"]') : null);
        const value = (form, name, fallback = '') => {
            const el = field(form, name);
            return el ? el.value : fallback;
        };
        const intValue = (form, name, fallback = 0) => {
            const parsed = parseInt(value(form, name, String(fallback)), 10);
            return Number.isFinite(parsed) ? parsed : fallback;
        };
        const selectedValues = (form, name) => {
            const el = field(form, name);
            if (!el || !el.options) {
                return [];
            }
            return Array.from(el.options).filter(option => option.selected)
                .map(option => parseInt(option.value, 10)).filter(number => Number.isFinite(number) && number > 0);
        };
        const trainerLabels = form => {
            const labels = {};
            const el = field(form, 'trainerids[]') || field(form, 'trainerids');
            if (el && el.options) {
                Array.from(el.options).forEach(option => { labels[parseInt(option.value, 10)] = option.textContent.trim(); });
            }
            return labels;
        };

        const localToIso = input => {
            const text = String(input || '').trim();
            if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
                return text;
            }
            const match = text.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
            return match ? match[3] + '-' + match[2] + '-' + match[1] : '';
        };
        const isoToLocal = input => {
            const match = String(input || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
            return match ? match[3] + '.' + match[2] + '.' + match[1] : String(input || '');
        };
        const isoAddDays = (iso, days) => {
            const match = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!match) {
                return '';
            }
            const date = new Date(Date.UTC(parseInt(match[1], 10), parseInt(match[2], 10) - 1, parseInt(match[3], 10)));
            date.setUTCDate(date.getUTCDate() + days);
            return String(date.getUTCFullYear()) + '-' + String(date.getUTCMonth() + 1).padStart(2, '0') + '-' +
                String(date.getUTCDate()).padStart(2, '0');
        };
        const weekdayFromIso = iso => {
            const match = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!match) {
                return 1;
            }
            const date = new Date(Date.UTC(parseInt(match[1], 10), parseInt(match[2], 10) - 1, parseInt(match[3], 10)));
            const day = date.getUTCDay();
            return day === 0 ? 7 : day;
        };
        const parseMinutes = text => {
            const match = String(text || '').match(/^(\d{1,2}):(\d{2})$/);
            if (!match) {
                return null;
            }
            const minutes = parseInt(match[1], 10) * 60 + parseInt(match[2], 10);
            return minutes >= 0 && minutes <= 1440 ? minutes : null;
        };
        const formatMinutes = minutes => {
            const safe = Math.max(0, Math.min(1440, minutes));
            return String(Math.floor(safe / 60)).padStart(2, '0') + ':' + String(safe % 60).padStart(2, '0');
        };
        const timestampForIso = (iso, timezone) => {
            const match = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!match) {
                return 0;
            }
            const wallClockUtc = Date.UTC(
                parseInt(match[1], 10), parseInt(match[2], 10) - 1, parseInt(match[3], 10), 0, 0, 0
            );
            try {
                const formatter = new Intl.DateTimeFormat('en-CA', {
                    timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit',
                    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
                });
                let candidate = wallClockUtc;
                // Resolve the IANA-zone offset at the target local midnight. Two passes
                // also cover dates around DST transitions without using browser-local time.
                for (let attempt = 0; attempt < 2; attempt += 1) {
                    const parts = {};
                    formatter.formatToParts(new Date(candidate)).forEach(part => { parts[part.type] = part.value; });
                    const represented = Date.UTC(
                        parseInt(parts.year, 10), parseInt(parts.month, 10) - 1, parseInt(parts.day, 10),
                        parseInt(parts.hour, 10), parseInt(parts.minute, 10), parseInt(parts.second, 10)
                    );
                    candidate = wallClockUtc - (represented - candidate);
                }
                return Math.floor(candidate / 1000);
            } catch (e) {
                const value = Date.parse(iso + 'T00:00:00');
                return Number.isFinite(value) ? Math.floor(value / 1000) : 0;
            }
        };
        const minutesForTimestamp = (timestamp, timezone) => {
            try {
                const parts = new Intl.DateTimeFormat('en-GB', {
                    timeZone: timezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
                }).formatToParts(new Date(timestamp * 1000));
                const map = {};
                parts.forEach(part => { map[part.type] = part.value; });
                return parseInt(map.hour || '0', 10) * 60 + parseInt(map.minute || '0', 10);
            } catch (e) {
                const date = new Date(timestamp * 1000);
                return date.getHours() * 60 + date.getMinutes();
            }
        };
        const weekdayForTimestamp = (timestamp, timezone) => {
            try {
                const label = new Intl.DateTimeFormat('en-US', {timeZone: timezone, weekday: 'short'})
                    .format(new Date(timestamp * 1000));
                return {Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7}[label] || 1;
            } catch (e) {
                const day = new Date(timestamp * 1000).getDay();
                return day === 0 ? 7 : day;
            }
        };
        const dateKeyForTimestamp = (timestamp, timezone) => {
            try {
                const parts = new Intl.DateTimeFormat('en-CA', {
                    timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit'
                }).formatToParts(new Date(timestamp * 1000));
                const map = {};
                parts.forEach(part => { map[part.type] = part.value; });
                return map.year + '-' + map.month + '-' + map.day;
            } catch (e) {
                return new Date(timestamp * 1000).toISOString().slice(0, 10);
            }
        };

        const normalizeRules = input => {
            const grouped = {};
            (input || []).forEach(rule => {
                const day = parseInt(rule.weekday, 10);
                const from = parseMinutes(rule.from);
                const to = parseMinutes(rule.to);
                if (day < 1 || day > 7 || from === null || to === null || from >= to) {
                    return;
                }
                (grouped[day] = grouped[day] || []).push({weekday: day, fromMinutes: from, toMinutes: to});
            });
            const result = [];
            Object.keys(grouped).forEach(daykey => {
                const rows = grouped[daykey].sort((a, b) => a.fromMinutes - b.fromMinutes || a.toMinutes - b.toMinutes);
                const merged = [];
                rows.forEach(row => {
                    const last = merged[merged.length - 1];
                    if (last && row.fromMinutes <= last.toMinutes) {
                        last.toMinutes = Math.max(last.toMinutes, row.toMinutes);
                    } else {
                        merged.push(Object.assign({}, row));
                    }
                });
                merged.forEach(row => result.push({
                    weekday: row.weekday,
                    from: formatMinutes(row.fromMinutes),
                    to: formatMinutes(row.toMinutes)
                }));
            });
            return result.sort((a, b) => a.weekday - b.weekday || parseMinutes(a.from) - parseMinutes(b.from));
        };

        const setSelectValues = (form, name, values) => {
            const el = field(form, name) || field(form, name.replace('[]', ''));
            if (!el || !el.options) {
                return;
            }
            const wanted = new Set(values.map(String));
            Array.from(el.options).forEach(option => { option.selected = wanted.has(String(option.value)); });
            el.dispatchEvent(new Event('change', {bubbles: true}));
        };

        const invalidatePreview = form => {
            ['previewid', 'previewhash'].forEach(name => {
                const el = field(form, name);
                if (el) {
                    el.value = '';
                }
            });
            delete form.dataset.previewPayload;
            delete form.dataset.previewHasConflicts;
            const create = form.querySelector('[name="createschedule"]');
            if (create) {
                create.disabled = true;
            }
        };

        const rotateRequestToken = form => {
            const token = field(form, 'requesttoken');
            if (!token) {
                return;
            }
            const bytes = new Uint8Array(16);
            if (window.crypto && window.crypto.getRandomValues) {
                window.crypto.getRandomValues(bytes);
                token.value = Array.from(bytes).map(value => value.toString(16).padStart(2, '0')).join('');
            } else {
                // Alphanumeric fallback for older embedded browsers. The server still enforces
                // idempotency; uniqueness only needs to be per subsequent create attempt.
                token.value = String(Date.now()) + Math.random().toString(36).slice(2, 18);
            }
        };

        const buildPayload = (form, timezone, visualRules, mode) => {
            const from = value(form, 'periodfrom');
            const to = mode === 'single' ? from : value(form, 'periodto');
            let rules = normalizeRules(visualRules || []);
            if (!rules.length) {
                const weekdays = mode === 'single'
                    ? [weekdayFromIso(localToIso(from))]
                    : selectedValues(form, 'weekdays[]');
                rules = weekdays.map(weekday => ({
                    weekday: weekday,
                    from: value(form, 'timefrom', '16:00'),
                    to: value(form, 'timeto', '19:00')
                }));
            }
            return {
                periodfrom: from,
                periodto: to,
                rules: rules,
                duration: Math.max(1, intValue(form, 'durationminutes', 15)) * 60,
                gap: Math.max(0, intValue(form, 'gapminutes', 0)) * 60,
                trainerids: selectedValues(form, 'trainerids[]'),
                parallelmode: 'pertrainer',
                maxparticipants: Math.max(1, intValue(form, 'maxparticipants', 1)),
                meetingresourceid: Math.max(0, intValue(form, 'meetingresourceid', 0)),
                location: value(form, 'location'),
                locationlink: value(form, 'locationlink'),
                availablefrom: Math.max(0, intValue(form, 'availablefromdays', 0)) * 86400,
                excludedates: value(form, 'excludedates').split(/[,;\s]+/).map(item => item.trim()).filter(Boolean),
                visible: field(form, 'visible') && field(form, 'visible').checked ? 1 : 0,
                visibility: intValue(form, 'visibility', 2),
                comments: value(form, 'comments'),
                batchname: value(form, 'batchname'),
                timezone: timezone
            };
        };

        const setBusy = (form, busy) => {
            form.querySelectorAll('[name="preview"], [name="createschedule"]').forEach(button => {
                if (busy) {
                    button.disabled = true;
                } else if (button.name === 'preview') {
                    button.disabled = false;
                } else {
                    button.disabled = !field(form, 'previewid') || !field(form, 'previewid').value ||
                        form.dataset.previewHasConflicts === '1';
                }
            });
        };

        const renderMessage = (target, text, type) => {
            target.hidden = false;
            target.className = 'alert alert-' + (type === 'error' ? 'danger' : type || 'info');
            target.textContent = text;
        };

        const renderPreview = (target, response, strings) => {
            target.hidden = false;
            target.className = 'labdefence-builder-preview labdefence-builder-preview--ready' +
                (response.conflicts > 0 ? ' has-conflicts' : '');
            target.innerHTML = '';
            const title = document.createElement('strong');
            title.className = 'labdefence-builder-preview-title';
            title.textContent = strings.previewReady;
            target.appendChild(title);
            const metrics = [
                [response.create, strings.willCreate],
                [response.exactduplicates, strings.duplicates],
                [response.conflicts, strings.conflicts],
                [response.past + response.deadline, strings.blocked]
            ];
            const grid = document.createElement('div');
            grid.className = 'labdefence-builder-preview-metrics';
            metrics.forEach(metric => {
                const card = document.createElement('span');
                card.className = 'labdefence-builder-preview-metric';
                const count = document.createElement('strong');
                count.textContent = String(metric[0]);
                const label = document.createElement('span');
                label.textContent = metric[1];
                card.appendChild(count);
                card.appendChild(label);
                grid.appendChild(card);
            });
            target.appendChild(grid);
        };

        const preview = async(cmid, form, target, timezone, rules, mode, strings) => {
            const payload = buildPayload(form, timezone, rules, mode);
            if (!payload.trainerids.length) {
                throw new Error(strings.chooseTeacher);
            }
            if (!payload.rules.length) {
                throw new Error(strings.chooseTime);
            }
            const response = await Ajax.call([{
                methodname: 'mod_labdefence_preview_slot_batch',
                args: {cmid: cmid, payloadjson: JSON.stringify(payload)}
            }])[0];
            field(form, 'previewid').value = response.previewid;
            field(form, 'previewhash').value = response.previewhash;
            form.dataset.previewPayload = JSON.stringify(payload);
            form.dataset.previewHasConflicts = response.conflicts > 0 ? '1' : '0';
            renderPreview(target, response, strings);
            setBusy(form, false);
            return response;
        };

        const create = async(cmid, form, target, timezone, rules, mode, strings) => {
            const payload = buildPayload(form, timezone, rules, mode);
            if (!field(form, 'previewid') || !field(form, 'previewid').value) {
                throw new Error(strings.previewFirst);
            }
            if (form.dataset.previewPayload !== JSON.stringify(payload)) {
                invalidatePreview(form);
                throw new Error(strings.previewChanged);
            }
            const response = await Ajax.call([{
                methodname: 'mod_labdefence_create_slot_batch',
                args: {
                    cmid: cmid,
                    requesttoken: value(form, 'requesttoken'),
                    previewid: value(form, 'previewid'),
                    previewhash: value(form, 'previewhash'),
                    payloadjson: JSON.stringify(payload)
                }
            }])[0];
            renderMessage(target, strings.created.replace('{$a}', String(response.created)), 'success');
            invalidatePreview(form);
            return response;
        };

        const dateControl = (source, calendarLabel) => {
            const wrap = document.createElement('div');
            wrap.className = 'labdefence-planner-date-control';
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'form-control';
            input.placeholder = 'ДД.ММ.ГГГГ';
            input.value = isoToLocal(source.value);
            const picker = document.createElement('input');
            picker.type = 'date';
            picker.className = 'labdefence-planner-native-date';
            picker.tabIndex = -1;
            picker.setAttribute('aria-hidden', 'true');
            picker.value = localToIso(input.value);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'labdefence-planner-calendar-button';
            button.title = calendarLabel;
            button.setAttribute('aria-label', calendarLabel);
            button.innerHTML = '<i class="icon fa fa-calendar" aria-hidden="true"></i>';
            wrap.appendChild(input);
            wrap.appendChild(picker);
            wrap.appendChild(button);
            const sync = () => {
                source.value = input.value;
                picker.value = localToIso(input.value);
                source.dispatchEvent(new Event('change', {bubbles: true}));
            };
            input.addEventListener('change', sync);
            picker.addEventListener('change', () => { input.value = isoToLocal(picker.value); sync(); });
            button.addEventListener('click', () => {
                picker.value = localToIso(input.value);
                if (typeof picker.showPicker === 'function') {
                    picker.showPicker();
                } else {
                    picker.focus();
                    picker.click();
                }
            });
            return {wrap: wrap, input: input, picker: picker, sync: sync};
        };

        const createPlanner = async(cmid, timezone, root, form, target, strings) => {
            const modeSource = field(form, 'schedulemode');
            const fromSource = field(form, 'periodfrom');
            const toSource = field(form, 'periodto');
            const weekdaySource = field(form, 'weekdays[]');
            const timeFromSource = field(form, 'timefrom');
            const timeToSource = field(form, 'timeto');
            if (!modeSource || !fromSource || !toSource || !weekdaySource || !timeFromSource || !timeToSource) {
                return null;
            }

            let mode = modeSource.value === 'single' ? 'single' : 'weekly';
            let rules = normalizeRules(selectedValues(form, 'weekdays[]').map(day => ({
                weekday: day,
                from: timeFromSource.value || '16:00',
                to: timeToSource.value || '19:00'
            })));
            // A weekly planner must start empty. Previously the fallback below used the
            // period start (normally Monday) and silently created a Monday rule. For a one-day
            // planner the date itself is authoritative, so deriving that one day is correct.
            if (!rules.length && mode === 'single') {
                rules = [{weekday: weekdayFromIso(localToIso(fromSource.value)), from: '16:00', to: '19:00'}];
            }
            let existing = [];
            let calendarBusy = [];
            let existingRequest = 0;
            let density = 'compact';
            let displayScope = selectedValues(form, 'trainerids[]').concat(selectedValues(form, 'trainerids')).length
                ? 'selected' : 'all';
            let hourHeight = COMPACT_HOUR_HEIGHT;

            const shell = document.createElement('div');
            shell.className = 'labdefence-planner-shell';
            root.insertBefore(shell, form);

            const period = document.createElement('section');
            period.className = 'labdefence-planner-step labdefence-planner-period';
            period.innerHTML = '<div class="labdefence-planner-step-head"><span>1</span><div><h3>' + strings.whenTitle +
                '</h3><p>' + strings.whenHint + '</p></div></div>';
            shell.appendChild(period);

            const modeRow = document.createElement('div');
            modeRow.className = 'labdefence-planner-mode';
            [['single', strings.single], ['weekly', strings.weekly]].forEach(item => {
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.mode = item[0];
                button.className = 'labdefence-planner-mode-button';
                button.textContent = item[1];
                modeRow.appendChild(button);
            });
            period.appendChild(modeRow);

            const dates = document.createElement('div');
            dates.className = 'labdefence-planner-dates';
            const fromControl = dateControl(fromSource, strings.calendar);
            const toControl = dateControl(toSource, strings.calendar);
            const fromGroup = document.createElement('label');
            fromGroup.appendChild(document.createTextNode(strings.startDate));
            fromGroup.appendChild(fromControl.wrap);
            const toGroup = document.createElement('label');
            toGroup.dataset.region = 'end-date';
            toGroup.appendChild(document.createTextNode(strings.endDate));
            toGroup.appendChild(toControl.wrap);
            dates.appendChild(fromGroup);
            dates.appendChild(toGroup);
            period.appendChild(dates);

            const presets = document.createElement('div');
            presets.className = 'labdefence-planner-presets';
            [
                ['day', strings.oneDay, 0], ['week1', strings.week1, 6], ['week4', strings.week4, 27],
                ['week8', strings.week8, 55], ['week16', strings.week16, 111]
            ].forEach(item => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'labdefence-planner-preset';
                button.dataset.days = String(item[2]);
                button.dataset.single = item[0] === 'day' ? '1' : '0';
                button.textContent = item[1];
                presets.appendChild(button);
            });
            period.appendChild(presets);
            const periodSummary = document.createElement('div');
            periodSummary.className = 'labdefence-planner-period-summary';
            period.appendChild(periodSummary);

            const workspace = document.createElement('div');
            workspace.className = 'labdefence-planner-workspace labdefence-planner-workspace--canvas-only';
            shell.appendChild(workspace);
            const canvas = document.createElement('section');
            canvas.className = 'labdefence-planner-step labdefence-planner-canvas';
            workspace.appendChild(canvas);
            form.classList.add('labdefence-builder-form--planner', 'labdefence-builder-form--bottom');
            if (!form.id) {
                form.id = 'labdefence-schedule-form';
            }

            const canvasHead = document.createElement('div');
            canvasHead.className = 'labdefence-planner-step-head';
            canvasHead.innerHTML = '<span>2</span><div><h3>' + strings.timeTitle + '</h3><p>' + strings.timeHint + '</p></div>';
            canvas.appendChild(canvasHead);
            const trainerBar = document.createElement('div');
            trainerBar.className = 'labdefence-planner-teacherbar';
            const trainerBarTitle = document.createElement('div');
            trainerBarTitle.className = 'labdefence-planner-teacherbar-title';
            trainerBarTitle.textContent = strings.trainersTitle;
            trainerBar.appendChild(trainerBarTitle);
            canvas.appendChild(trainerBar);

            const legend = document.createElement('div');
            legend.className = 'labdefence-planner-legend';
            legend.innerHTML = '<span><i class="is-new"></i>' + strings.newAvailability + '</span>' +
                '<span><i class="is-existing"></i>' + strings.existingAvailability + '</span>' +
                '<span><i class="is-calendar-busy"></i>' + strings.calendarBusy + '</span>';
            canvas.appendChild(legend);

            const viewToolbar = document.createElement('div');
            viewToolbar.className = 'labdefence-planner-view-toolbar';
            const scopeGroup = document.createElement('div');
            scopeGroup.className = 'labdefence-planner-view-group';
            const scopeLabel = document.createElement('span');
            scopeLabel.className = 'labdefence-planner-view-label';
            scopeLabel.textContent = strings.displayScope;
            scopeGroup.appendChild(scopeLabel);
            [['all', strings.displayAll], ['selected', strings.displaySelected]].forEach(item => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'labdefence-planner-view-button';
                button.dataset.displayScope = item[0];
                button.textContent = item[1];
                scopeGroup.appendChild(button);
            });
            const densityGroup = document.createElement('div');
            densityGroup.className = 'labdefence-planner-view-group';
            const densityLabel = document.createElement('span');
            densityLabel.className = 'labdefence-planner-view-label';
            densityLabel.textContent = strings.density;
            densityGroup.appendChild(densityLabel);
            [['compact', strings.compact], ['detailed', strings.detailed]].forEach(item => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'labdefence-planner-view-button';
                button.dataset.density = item[0];
                button.textContent = item[1];
                densityGroup.appendChild(button);
            });
            viewToolbar.appendChild(scopeGroup);
            viewToolbar.appendChild(densityGroup);
            canvas.appendChild(viewToolbar);

            const grid = document.createElement('div');
            grid.className = 'labdefence-planner-grid';
            canvas.appendChild(grid);
            const ruleSummary = document.createElement('div');
            ruleSummary.className = 'labdefence-planner-rule-summary';
            canvas.appendChild(ruleSummary);

            const sourcePeriod = document.getElementById('id_periodheader');
            if (sourcePeriod) {
                sourcePeriod.classList.add('labdefence-planner-source-hidden');
            }

            const trainerItem = document.getElementById('fitem_id_trainerids');
            const trainerHelp = document.getElementById('fitem_id_trainerhelp');
            const slotHeader = document.getElementById('id_slotheader');
            const slotContainer = document.getElementById('id_slotheadercontainer');
            const trainerSelectForToolbar = field(form, 'trainerids[]') || field(form, 'trainerids');
            if (trainerSelectForToolbar) {
                trainerSelectForToolbar.setAttribute('form', form.id);
            }
            if (trainerItem) {
                trainerItem.classList.add('labdefence-planner-teacher-control');
                trainerBar.appendChild(trainerItem);
                if (trainerHelp) {
                    trainerHelp.classList.add('labdefence-planner-teacher-help');
                    trainerBar.appendChild(trainerHelp);
                }
            }
            if (slotHeader) {
                slotHeader.classList.add('labdefence-planner-source-hidden');
            }
            if (slotContainer) {
                slotContainer.classList.add('labdefence-planner-source-hidden');
            }
            shell.appendChild(form);

            const modeButtons = () => Array.from(modeRow.querySelectorAll('[data-mode]'));
            const updateModeUi = () => {
                modeButtons().forEach(button => button.classList.toggle('is-active', button.dataset.mode === mode));
                const endGroup = dates.querySelector('[data-region="end-date"]');
                if (endGroup) {
                    endGroup.hidden = mode === 'single';
                }
                modeSource.value = mode;
                if (mode === 'single') {
                    toControl.input.value = fromControl.input.value;
                    toControl.sync();
                }
            };

            const syncSourceRules = () => {
                const normalized = normalizeRules(rules);
                rules = normalized;
                const days = Array.from(new Set(normalized.map(rule => rule.weekday)));
                setSelectValues(form, 'weekdays[]', days);
                if (normalized.length) {
                    const from = Math.min.apply(null, normalized.map(rule => parseMinutes(rule.from)));
                    const to = Math.max.apply(null, normalized.map(rule => parseMinutes(rule.to)));
                    timeFromSource.value = formatMinutes(from);
                    timeToSource.value = formatMinutes(to);
                }
            };

            const visibleDays = () => mode === 'single'
                ? [weekdayFromIso(localToIso(fromControl.input.value))]
                : [1, 2, 3, 4, 5, 6, 7];

            const dayLabels = {};
            Array.from(weekdaySource.options).forEach(option => { dayLabels[parseInt(option.value, 10)] = option.textContent.trim(); });

            const updatePeriodSummary = () => {
                const fromIso = localToIso(fromControl.input.value);
                const toIso = mode === 'single' ? fromIso : localToIso(toControl.input.value);
                if (!fromIso || !toIso || fromIso > toIso) {
                    periodSummary.classList.add('is-invalid');
                    periodSummary.textContent = strings.invalidPeriod;
                    return;
                }
                periodSummary.classList.remove('is-invalid');
                periodSummary.textContent = mode === 'single'
                    ? strings.singleSummary.replace('{$a}', isoToLocal(fromIso))
                    : strings.weeklySummary.replace('{$a->from}', isoToLocal(fromIso)).replace('{$a->to}', isoToLocal(toIso));
            };

            let activeRangePopover = null;

            const closeRangePopover = () => {
                if (!activeRangePopover) {
                    return;
                }
                const state = activeRangePopover;
                activeRangePopover = null;
                document.removeEventListener('pointerdown', state.outsideHandler, true);
                document.removeEventListener('keydown', state.keyHandler, true);
                window.removeEventListener('resize', state.positionHandler);
                window.removeEventListener('scroll', state.positionHandler, true);
                state.popover.remove();
            };

            const openRuleEditor = (day, suggestedMinute, index, anchor) => {
                closeRangePopover();
                const current = index >= 0 ? rules[index] : null;
                let startMinute = current ? parseMinutes(current.from) : Math.max(GRID_START, suggestedMinute);
                let endMinute = current ? parseMinutes(current.to)
                    : Math.min(GRID_END, Math.max(GRID_START, suggestedMinute) + 60);
                startMinute = startMinute === null ? GRID_START : startMinute;
                endMinute = endMinute === null ? Math.min(GRID_END, startMinute + 60) : endMinute;

                const durationSource = field(form, 'durationminutes');
                const gapSource = field(form, 'gapminutes');
                const capacitySource = field(form, 'maxparticipants');
                let durationDraft = Math.max(1, intValue(form, 'durationminutes', 15));
                let gapDraft = Math.max(0, intValue(form, 'gapminutes', 0));
                let capacityDraft = Math.max(1, intValue(form, 'maxparticipants', 1));

                const popover = document.createElement('div');
                popover.className = 'labdefence-planner-range-popover';
                popover.setAttribute('role', 'dialog');
                popover.setAttribute('aria-modal', 'false');
                popover.setAttribute('aria-label', current ? strings.editRange : strings.addRange);

                const head = document.createElement('div');
                head.className = 'labdefence-planner-range-popover-head';
                const title = document.createElement('div');
                title.className = 'labdefence-planner-range-popover-title';
                const strong = document.createElement('strong');
                strong.textContent = current ? strings.editRange : strings.addRange;
                const dayText = document.createElement('span');
                dayText.textContent = dayLabels[day] || String(day);
                title.appendChild(strong);
                title.appendChild(dayText);
                const close = document.createElement('button');
                close.type = 'button';
                close.className = 'labdefence-planner-range-popover-close';
                close.setAttribute('aria-label', strings.close);
                close.textContent = '×';
                head.appendChild(title);
                head.appendChild(close);
                popover.appendChild(head);

                const timeFields = document.createElement('div');
                timeFields.className = 'labdefence-planner-editor-time-fields';
                const makeTimeInput = (labelText, initial) => {
                    const label = document.createElement('label');
                    const caption = document.createElement('span');
                    caption.textContent = labelText;
                    const input = document.createElement('input');
                    input.type = 'time';
                    input.step = '300';
                    input.value = formatMinutes(initial);
                    input.className = 'form-control labdefence-planner-time-input';
                    label.appendChild(caption);
                    label.appendChild(input);
                    return {label: label, input: input};
                };
                const startInput = makeTimeInput(strings.fromTime, startMinute);
                const endInput = makeTimeInput(strings.toTime, endMinute);
                timeFields.appendChild(startInput.label);
                timeFields.appendChild(endInput.label);
                popover.appendChild(timeFields);

                const params = document.createElement('div');
                params.className = 'labdefence-planner-editor-params';
                const makeNumberInput = (labelText, initial, min) => {
                    const label = document.createElement('label');
                    const caption = document.createElement('span');
                    caption.textContent = labelText;
                    const input = document.createElement('input');
                    input.type = 'number';
                    input.min = String(min);
                    input.step = '1';
                    input.inputMode = 'numeric';
                    input.value = String(initial);
                    input.className = 'form-control labdefence-planner-number-input';
                    label.appendChild(caption);
                    label.appendChild(input);
                    return {label: label, input: input};
                };
                const durationInput = makeNumberInput(strings.durationMinutes, durationDraft, 1);
                const gapInput = makeNumberInput(strings.gapMinutes, gapDraft, 0);
                const capacityInput = makeNumberInput(strings.capacity, capacityDraft, 1);
                const initialSpan = Math.max(0, endMinute - startMinute);
                const initialCount = initialSpan >= durationDraft
                    ? Math.max(1, Math.floor((initialSpan + gapDraft) / (durationDraft + gapDraft))) : 1;
                const slotCountInput = makeNumberInput(strings.slotCountInput, initialCount, 1);
                params.appendChild(durationInput.label);
                params.appendChild(gapInput.label);
                params.appendChild(slotCountInput.label);
                params.appendChild(capacityInput.label);
                popover.appendChild(params);

                const countSummary = document.createElement('div');
                countSummary.className = 'labdefence-planner-slot-count';
                popover.appendChild(countSummary);

                const readDraft = () => {
                    const parsedStart = parseMinutes(startInput.input.value);
                    const parsedEnd = parseMinutes(endInput.input.value);
                    if (parsedStart !== null) {
                        startMinute = parsedStart;
                    }
                    if (parsedEnd !== null) {
                        endMinute = parsedEnd;
                    }
                    durationDraft = Math.max(1, parseInt(durationInput.input.value, 10) || 1);
                    gapDraft = Math.max(0, parseInt(gapInput.input.value, 10) || 0);
                    capacityDraft = Math.max(1, parseInt(capacityInput.input.value, 10) || 1);
                    const span = Math.max(0, endMinute - startMinute);
                    const perTeacher = span >= durationDraft
                        ? Math.floor((span + gapDraft) / (durationDraft + gapDraft)) : 0;
                    slotCountInput.input.value = String(Math.max(1, perTeacher || 1));
                    const teachers = Math.max(1, selectedValues(form, 'trainerids[]').length ||
                        selectedValues(form, 'trainerids').length || 1);
                    countSummary.textContent = strings.slotCount
                        .replace('{$a->slots}', String(perTeacher))
                        .replace('{$a->teachers}', String(teachers))
                        .replace('{$a->total}', String(perTeacher * teachers));
                    countSummary.classList.toggle('is-invalid', perTeacher < 1 || startMinute >= endMinute);
                };
                [startInput.input, endInput.input, durationInput.input, gapInput.input, capacityInput.input].forEach(input => {
                    input.addEventListener('input', readDraft);
                    input.addEventListener('change', readDraft);
                });
                const applyRequestedCount = () => {
                    const requested = Math.max(1, parseInt(slotCountInput.input.value, 10) || 1);
                    const parsedStart = parseMinutes(startInput.input.value);
                    if (parsedStart !== null) {
                        startMinute = parsedStart;
                    }
                    durationDraft = Math.max(1, parseInt(durationInput.input.value, 10) || 1);
                    gapDraft = Math.max(0, parseInt(gapInput.input.value, 10) || 0);
                    const requestedEnd = startMinute + requested * durationDraft + Math.max(0, requested - 1) * gapDraft;
                    endMinute = Math.min(GRID_END, requestedEnd);
                    endInput.input.value = formatMinutes(endMinute);
                    readDraft();
                };
                slotCountInput.input.addEventListener('input', applyRequestedCount);
                slotCountInput.input.addEventListener('change', applyRequestedCount);
                readDraft();

                const actions = document.createElement('div');
                actions.className = 'labdefence-planner-range-actions';
                if (current) {
                    const remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'labdefence-lab-button labdefence-lab-button--ghost-danger';
                    remove.textContent = strings.removeRange;
                    remove.addEventListener('click', () => {
                        rules.splice(index, 1);
                        rules = normalizeRules(rules);
                        syncSourceRules();
                        invalidatePreview(form);
                        closeRangePopover();
                        renderGrid();
                    });
                    actions.appendChild(remove);
                }
                const apply = document.createElement('button');
                apply.type = 'button';
                apply.className = 'labdefence-lab-button labdefence-lab-button--primary';
                apply.textContent = strings.applyRange;
                apply.addEventListener('click', () => {
                    readDraft();
                    if (startMinute >= endMinute || endMinute - startMinute < durationDraft) {
                        Notification.alert(strings.invalidRangeTitle, strings.invalidRange);
                        return;
                    }
                    const row = {weekday: day, from: formatMinutes(startMinute), to: formatMinutes(endMinute)};
                    if (current) {
                        rules[index] = row;
                    } else {
                        rules.push(row);
                    }
                    if (durationSource) {
                        durationSource.value = String(durationDraft);
                    }
                    if (gapSource) {
                        gapSource.value = String(gapDraft);
                    }
                    if (capacitySource) {
                        capacitySource.value = String(capacityDraft);
                    }
                    rules = normalizeRules(rules);
                    syncSourceRules();
                    invalidatePreview(form);
                    closeRangePopover();
                    renderGrid();
                });
                actions.appendChild(apply);
                popover.appendChild(actions);

                document.body.appendChild(popover);

                const positionPopover = () => {
                    if (!document.body.contains(popover)) {
                        return;
                    }
                    const rect = anchor && anchor.getBoundingClientRect ? anchor.getBoundingClientRect()
                        : grid.getBoundingClientRect();
                    const margin = 12;
                    const width = Math.min(430, window.innerWidth - margin * 2);
                    popover.style.width = width + 'px';
                    popover.classList.remove('is-before-anchor');
                    const measured = popover.getBoundingClientRect();
                    let left = rect.right + margin;
                    if (left + width > window.innerWidth - margin) {
                        left = rect.left - width - margin;
                        popover.classList.add('is-before-anchor');
                    }
                    left = Math.max(margin, Math.min(left, window.innerWidth - width - margin));
                    let top = rect.top;
                    if (top + measured.height > window.innerHeight - margin) {
                        top = window.innerHeight - measured.height - margin;
                    }
                    top = Math.max(margin, top);
                    popover.style.left = Math.round(left) + 'px';
                    popover.style.top = Math.round(top) + 'px';
                };
                positionPopover();

                const outsideHandler = event => {
                    if (!popover.contains(event.target) && (!anchor || !anchor.contains(event.target))) {
                        closeRangePopover();
                    }
                };
                const keyHandler = event => {
                    if (event.key === 'Escape') {
                        closeRangePopover();
                    }
                };
                activeRangePopover = {popover: popover, outsideHandler: outsideHandler,
                    keyHandler: keyHandler, positionHandler: positionPopover};
                window.addEventListener('resize', positionPopover);
                window.addEventListener('scroll', positionPopover, true);
                setTimeout(() => document.addEventListener('pointerdown', outsideHandler, true), 0);
                document.addEventListener('keydown', keyHandler, true);
                close.addEventListener('click', closeRangePopover);
                startInput.input.focus();
            };

            const existingGrouped = () => {
                const selectedTrainerIds = new Set(
                    selectedValues(form, 'trainerids[]').concat(selectedValues(form, 'trainerids'))
                );
                const segments = [];
                if (displayScope === 'selected' && !selectedTrainerIds.size) {
                    return segments;
                }

                existing.forEach(slot => {
                    const timestamp = parseInt(slot.starttime, 10);
                    const datekey = dateKeyForTimestamp(timestamp, timezone);
                    const singleDate = localToIso(fromControl.input.value);
                    if (mode === 'single' && datekey !== singleDate) {
                        return;
                    }

                    let slotTrainerIds = (slot.trainerids || []).map(id => parseInt(id, 10))
                        .filter(id => Number.isFinite(id) && id > 0);
                    if (displayScope === 'selected' && selectedTrainerIds.size) {
                        slotTrainerIds = slotTrainerIds.filter(id => selectedTrainerIds.has(id));
                        if (!slotTrainerIds.length) {
                            return;
                        }
                    }
                    slotTrainerIds.sort((a, b) => a - b);

                    const start = minutesForTimestamp(timestamp, timezone);
                    const duration = Math.max(300, parseInt(slot.duration, 10));
                    const end = start + Math.ceil(duration / 60);
                    segments.push({
                        datekey: datekey,
                        day: weekdayForTimestamp(timestamp, timezone),
                        start: start,
                        end: end,
                        count: 1,
                        trainerids: slotTrainerIds,
                        signature: slotTrainerIds.join(','),
                        location: String(slot.location || '').trim()
                    });
                });

                // First merge directly adjacent/overlapping slots on the same real date for
                // the same trainer set. A dense 15-minute series then becomes one readable
                // availability range instead of a stack of tiny grey bars.
                segments.sort((a, b) =>
                    a.datekey.localeCompare(b.datekey) ||
                    a.signature.localeCompare(b.signature) ||
                    a.location.localeCompare(b.location) ||
                    a.start - b.start || a.end - b.end
                );
                const merged = [];
                segments.forEach(segment => {
                    const previous = merged.length ? merged[merged.length - 1] : null;
                    if (previous &&
                            previous.datekey === segment.datekey &&
                            previous.signature === segment.signature &&
                            previous.location === segment.location &&
                            segment.start <= previous.end) {
                        previous.end = Math.max(previous.end, segment.end);
                        previous.count += segment.count;
                        return;
                    }
                    merged.push(Object.assign({}, segment));
                });

                // The weekly canvas may cover several calendar weeks. Identical ranges on
                // the same weekday are intentionally aggregated into one visual block, with
                // the number of underlying dates retained in the details.
                const groups = {};
                merged.forEach(segment => {
                    const key = [
                        segment.day, segment.start, segment.end, segment.signature, segment.location
                    ].join(':');
                    if (!groups[key]) {
                        groups[key] = {
                            day: segment.day,
                            start: segment.start,
                            end: segment.end,
                            duration: (segment.end - segment.start) * 60,
                            count: 0,
                            trainerids: new Set(segment.trainerids),
                            dates: new Set(),
                            locations: new Set()
                        };
                    }
                    groups[key].count += segment.count;
                    groups[key].dates.add(segment.datekey);
                    if (segment.location) {
                        groups[key].locations.add(segment.location);
                    }
                });
                return Object.values(groups);
            };

            const calendarBusyGrouped = () => {
                const groups = {};
                const singleDate = localToIso(fromControl.input.value);
                calendarBusy.forEach(item => {
                    const startTs = parseInt(item.starttime, 10);
                    const endTs = Math.max(startTs + 60, parseInt(item.endtime, 10));
                    const datekey = dateKeyForTimestamp(startTs, timezone);
                    if (mode === 'single' && datekey !== singleDate) {
                        return;
                    }
                    const day = weekdayForTimestamp(startTs, timezone);
                    const start = minutesForTimestamp(startTs, timezone);
                    const durationMinutes = Math.max(1, Math.ceil((endTs - startTs) / 60));
                    const end = start + durationMinutes;
                    const trainerid = parseInt(item.trainerid, 10);
                    const key = [day, start, end, trainerid].join(':');
                    if (!groups[key]) {
                        groups[key] = {
                            day: day,
                            start: start,
                            end: end,
                            trainerids: new Set([trainerid]),
                            dates: new Set(),
                            count: 0
                        };
                    }
                    groups[key].dates.add(datekey);
                    groups[key].count += 1;
                });
                return Object.values(groups);
            };

            const existingTitle = (row, labels) => {
                const names = Array.from(row.trainerids).map(id => labels[id] || ('#' + id));
                const timeText = formatMinutes(row.start) + '–' + formatMinutes(row.end);
                const pieces = [timeText];
                if (names.length) {
                    pieces.push(strings.existingTeachers.replace('{$a}', names.join(', ')));
                }
                pieces.push(strings.existingCount.replace('{$a}', String(row.count)));
                if (row.locations && row.locations.size) {
                    pieces.push(strings.existingLocation.replace('{$a}', Array.from(row.locations).join(', ')));
                }
                if (row.dates && row.dates.size) {
                    pieces.push(strings.existingDates.replace('{$a}',
                        Array.from(row.dates).sort().map(isoToLocal).join(', ')));
                }
                return pieces.join(' · ');
            };

            const openExistingDetails = (row, anchor, labels) => {
                closeRangePopover();

                const popover = document.createElement('div');
                popover.className = 'labdefence-planner-range-popover labdefence-planner-existing-popover';
                popover.setAttribute('role', 'dialog');
                popover.setAttribute('aria-modal', 'false');
                popover.setAttribute('aria-label', strings.existingDetails);

                const head = document.createElement('div');
                head.className = 'labdefence-planner-range-popover-head';
                const title = document.createElement('div');
                title.className = 'labdefence-planner-range-popover-title';
                const strong = document.createElement('strong');
                strong.textContent = strings.existingDetails;
                const time = document.createElement('span');
                time.textContent = formatMinutes(row.start) + '–' + formatMinutes(row.end);
                title.appendChild(strong);
                title.appendChild(time);
                const close = document.createElement('button');
                close.type = 'button';
                close.className = 'labdefence-planner-range-popover-close';
                close.setAttribute('aria-label', strings.close);
                close.textContent = '×';
                head.appendChild(title);
                head.appendChild(close);
                popover.appendChild(head);

                const details = document.createElement('div');
                details.className = 'labdefence-planner-existing-details';
                const names = Array.from(row.trainerids).map(id => labels[id] || ('#' + id));
                [
                    names.length ? strings.existingTeachers.replace('{$a}', names.join(', ')) : '',
                    strings.existingCount.replace('{$a}', String(row.count)),
                    row.locations && row.locations.size
                        ? strings.existingLocation.replace('{$a}', Array.from(row.locations).join(', ')) : '',
                    row.dates && row.dates.size
                        ? strings.existingDates.replace('{$a}', Array.from(row.dates).sort().map(isoToLocal).join(', ')) : ''
                ].filter(Boolean).forEach(text => {
                    const line = document.createElement('div');
                    line.textContent = text;
                    details.appendChild(line);
                });
                popover.appendChild(details);
                document.body.appendChild(popover);

                const positionPopover = () => {
                    if (!document.body.contains(popover)) {
                        return;
                    }
                    const rect = anchor.getBoundingClientRect();
                    const margin = 12;
                    const width = Math.min(390, window.innerWidth - margin * 2);
                    popover.style.width = width + 'px';
                    popover.classList.remove('is-before-anchor');
                    const measured = popover.getBoundingClientRect();
                    let left = rect.right + margin;
                    if (left + width > window.innerWidth - margin) {
                        left = rect.left - width - margin;
                        popover.classList.add('is-before-anchor');
                    }
                    left = Math.max(margin, Math.min(left, window.innerWidth - width - margin));
                    let top = rect.top;
                    if (top + measured.height > window.innerHeight - margin) {
                        top = window.innerHeight - measured.height - margin;
                    }
                    top = Math.max(margin, top);
                    popover.style.left = Math.round(left) + 'px';
                    popover.style.top = Math.round(top) + 'px';
                };
                positionPopover();

                const outsideHandler = event => {
                    if (!popover.contains(event.target) && !anchor.contains(event.target)) {
                        closeRangePopover();
                    }
                };
                const keyHandler = event => {
                    if (event.key === 'Escape') {
                        closeRangePopover();
                    }
                };
                activeRangePopover = {
                    popover: popover,
                    outsideHandler: outsideHandler,
                    keyHandler: keyHandler,
                    positionHandler: positionPopover
                };
                window.addEventListener('resize', positionPopover);
                window.addEventListener('scroll', positionPopover, true);
                setTimeout(() => document.addEventListener('pointerdown', outsideHandler, true), 0);
                document.addEventListener('keydown', keyHandler, true);
                close.addEventListener('click', closeRangePopover);
                close.focus();
            };

            const renderGrid = () => {
                grid.innerHTML = '';
                const days = visibleDays();
                const labels = trainerLabels(form);
                const axis = document.createElement('div');
                axis.className = 'labdefence-planner-time-axis';
                for (let minute = GRID_START; minute <= GRID_END; minute += 60) {
                    const label = document.createElement('span');
                    label.style.top = ((minute - GRID_START) / 60 * hourHeight) + 'px';
                    label.textContent = formatMinutes(minute);
                    axis.appendChild(label);
                }
                grid.appendChild(axis);
                const lanes = document.createElement('div');
                lanes.className = 'labdefence-planner-lanes';
                lanes.style.gridTemplateColumns = 'repeat(' + days.length + ', minmax(7.5rem, 1fr))';
                grid.appendChild(lanes);
                const existingRows = existingGrouped();
                const busyRows = calendarBusyGrouped();
                days.forEach(day => {
                    const lane = document.createElement('div');
                    lane.className = 'labdefence-planner-lane';
                    const header = document.createElement('div');
                    header.className = 'labdefence-planner-day';
                    header.textContent = mode === 'single'
                        ? (isoToLocal(localToIso(fromControl.input.value)) + ' · ' + (dayLabels[day] || ''))
                        : (dayLabels[day] || String(day));
                    lane.appendChild(header);
                    const track = document.createElement('div');
                    track.className = 'labdefence-planner-track';
                    track.style.setProperty('--labdefence-planner-hour-height', hourHeight + 'px');
                    track.style.height = (((GRID_END - GRID_START) / 60) * hourHeight) + 'px';
                    lane.appendChild(track);
                    for (let minute = GRID_START; minute < GRID_END; minute += 60) {
                        const hit = document.createElement('button');
                        hit.type = 'button';
                        hit.className = 'labdefence-planner-hour-hit';
                        hit.style.top = (((minute - GRID_START) / 60) * hourHeight) + 'px';
                        hit.style.height = hourHeight + 'px';
                        hit.setAttribute('aria-label', (dayLabels[day] || '') + ' ' + formatMinutes(minute));
                        hit.addEventListener('click', () => openRuleEditor(day, minute, -1, hit));
                        track.appendChild(hit);
                    }
                    busyRows.filter(row => row.day === day).forEach(row => {
                        const start = Math.max(GRID_START, row.start);
                        const end = Math.min(GRID_END, row.end);
                        if (end <= start) {
                            return;
                        }
                        const block = document.createElement('div');
                        block.className = 'labdefence-planner-block labdefence-planner-block--calendar-busy';
                        block.style.top = (((start - GRID_START) / 60) * hourHeight) + 'px';
                        block.style.height = Math.max(10, ((end - start) / 60) * hourHeight) + 'px';
                        const names = Array.from(row.trainerids).map(id => labels[id] || ('#' + id));
                        const timeText = formatMinutes(row.start) + '–' + formatMinutes(row.end);
                        block.title = timeText + (names.length ? ' · ' + names.join(', ') : '') +
                            ' · ' + strings.calendarBusyDetail;
                        block.setAttribute('tabindex', '0');
                        block.setAttribute('role', 'note');
                        block.setAttribute('aria-label', block.title);
                        if (((end - start) / 60) * hourHeight >= 28) {
                            block.textContent = timeText + ' · ' + strings.calendarBusy;
                        } else {
                            block.classList.add('is-compact');
                        }
                        track.appendChild(block);
                    });
                    existingRows.filter(row => row.day === day).forEach(row => {
                        const start = Math.max(GRID_START, row.start);
                        const end = Math.min(GRID_END, row.end);
                        if (end <= start) {
                            return;
                        }
                        const block = document.createElement('button');
                        block.type = 'button';
                        block.className = 'labdefence-planner-block labdefence-planner-block--existing';
                        block.style.top = (((start - GRID_START) / 60) * hourHeight) + 'px';
                        const existingHeight = Math.max(10, ((end - start) / 60) * hourHeight);
                        block.style.height = existingHeight + 'px';
                        const names = Array.from(row.trainerids).map(id => labels[id] || ('#' + id));
                        const timeText = formatMinutes(row.start) + '–' + formatMinutes(row.end);
                        block.title = existingTitle(row, labels);
                        block.setAttribute('aria-label', block.title);
                        if (existingHeight >= 28) {
                            const primary = document.createElement('span');
                            primary.className = 'labdefence-planner-existing-primary';
                            primary.textContent = timeText;
                            const secondary = document.createElement('span');
                            secondary.className = 'labdefence-planner-existing-secondary';
                            secondary.textContent = names.length ? names.join(', ') : strings.existingSlot;
                            if (row.count > 1) {
                                secondary.textContent += ' · ×' + row.count;
                            }
                            block.appendChild(primary);
                            block.appendChild(secondary);
                        } else {
                            block.classList.add('is-compact');
                        }
                        block.addEventListener('click', event => {
                            event.stopPropagation();
                            openExistingDetails(row, block, labels);
                        });
                        track.appendChild(block);
                    });
                    rules.forEach((rule, index) => {
                        if (rule.weekday !== day) {
                            return;
                        }
                        const from = parseMinutes(rule.from);
                        const to = parseMinutes(rule.to);
                        if (to <= GRID_START || from >= GRID_END) {
                            return;
                        }
                        const visibleFrom = Math.max(GRID_START, from);
                        const visibleTo = Math.min(GRID_END, to);
                        const block = document.createElement('button');
                        block.type = 'button';
                        block.className = 'labdefence-planner-block labdefence-planner-block--new';
                        const selectedTeacherIds = selectedValues(form, 'trainerids[]')
                            .concat(selectedValues(form, 'trainerids'));
                        const overlapsExisting = selectedTeacherIds.length > 0 && existingRows.some(row =>
                            row.day === day && from < row.end && to > row.start &&
                            Array.from(row.trainerids).some(id => selectedTeacherIds.includes(id))
                        );
                        const overlapsCalendar = selectedTeacherIds.length > 0 && busyRows.some(row =>
                            row.day === day && from < row.end && to > row.start &&
                            Array.from(row.trainerids).some(id => selectedTeacherIds.includes(id))
                        );
                        if (overlapsExisting || overlapsCalendar) {
                            block.classList.add('has-conflict');
                            block.title = overlapsCalendar ? strings.calendarBusyDetail : strings.overlapDetail;
                        }
                        block.style.top = (((visibleFrom - GRID_START) / 60) * hourHeight) + 'px';
                        block.style.height = Math.max(36, ((visibleTo - visibleFrom) / 60) * hourHeight) + 'px';
                        const blockLabel = document.createElement('span');
                        blockLabel.className = 'labdefence-planner-block-label';
                        blockLabel.textContent = rule.from + '–' + rule.to;
                        block.appendChild(blockLabel);
                        if (overlapsExisting || overlapsCalendar) {
                            const warning = document.createElement('span');
                            warning.className = 'labdefence-planner-overlap-badge';
                            warning.textContent = '⚠ ' + (overlapsCalendar ? strings.calendarBusy : strings.overlap);
                            block.appendChild(warning);
                        }
                        ['start', 'end'].forEach(edge => {
                            const handle = document.createElement('span');
                            handle.className = 'labdefence-planner-resize-handle labdefence-planner-resize-handle--' + edge;
                            handle.dataset.edge = edge;
                            handle.setAttribute('aria-hidden', 'true');
                            block.appendChild(handle);
                        });

                        let dragged = false;
                        block.addEventListener('pointerdown', event => {
                            const handle = event.target.closest('.labdefence-planner-resize-handle');
                            if (!handle) {
                                return;
                            }
                            event.preventDefault();
                            event.stopPropagation();
                            const edge = handle.dataset.edge;
                            let draftFrom = from;
                            let draftTo = to;
                            const trackRect = track.getBoundingClientRect();
                            const snapPointer = clientY => {
                                const raw = GRID_START + ((clientY - trackRect.top) / hourHeight * 60);
                                return Math.round(raw / 5) * 5;
                            };
                            const paint = () => {
                                const paintFrom = Math.max(GRID_START, draftFrom);
                                const paintTo = Math.min(GRID_END, draftTo);
                                block.style.top = (((paintFrom - GRID_START) / 60) * hourHeight) + 'px';
                                block.style.height = Math.max(36, ((paintTo - paintFrom) / 60) * hourHeight) + 'px';
                                blockLabel.textContent = formatMinutes(draftFrom) + '–' + formatMinutes(draftTo);
                            };
                            const move = moveEvent => {
                                if (moveEvent.pointerId !== event.pointerId) {
                                    return;
                                }
                                dragged = true;
                                const minute = Math.max(GRID_START, Math.min(GRID_END, snapPointer(moveEvent.clientY)));
                                if (edge === 'start') {
                                    draftFrom = Math.min(minute, draftTo - 5);
                                } else {
                                    draftTo = Math.max(minute, draftFrom + 5);
                                }
                                paint();
                            };
                            const finish = finishEvent => {
                                if (finishEvent.pointerId !== event.pointerId) {
                                    return;
                                }
                                handle.removeEventListener('pointermove', move);
                                handle.removeEventListener('pointerup', finish);
                                handle.removeEventListener('pointercancel', finish);
                                if (handle.hasPointerCapture && handle.hasPointerCapture(event.pointerId)) {
                                    handle.releasePointerCapture(event.pointerId);
                                }
                                if (!dragged) {
                                    return;
                                }
                                rules[index] = {
                                    weekday: day,
                                    from: formatMinutes(draftFrom),
                                    to: formatMinutes(draftTo)
                                };
                                rules = normalizeRules(rules);
                                syncSourceRules();
                                invalidatePreview(form);
                                renderGrid();
                            };
                            handle.setPointerCapture(event.pointerId);
                            handle.addEventListener('pointermove', move);
                            handle.addEventListener('pointerup', finish);
                            handle.addEventListener('pointercancel', finish);
                        });
                        block.addEventListener('click', event => {
                            event.stopPropagation();
                            if (dragged) {
                                dragged = false;
                                return;
                            }
                            openRuleEditor(day, from, index, block);
                        });
                        track.appendChild(block);
                    });
                    lanes.appendChild(lane);
                });
                const summaries = rules.map(rule => (dayLabels[rule.weekday] || rule.weekday) + ' ' + rule.from + '–' + rule.to);
                ruleSummary.textContent = summaries.length ? strings.selectedRanges + ': ' + summaries.join(' · ') : strings.noRanges;
            };

            const refreshExisting = async() => {
                const request = ++existingRequest;
                const fromIso = localToIso(fromControl.input.value);
                const requestedTo = mode === 'single' ? fromIso : localToIso(toControl.input.value);
                if (!fromIso || !requestedTo || fromIso > requestedTo) {
                    existing = [];
                    calendarBusy = [];
                    renderGrid();
                    return;
                }
                let toIso = isoAddDays(requestedTo, 1);
                const capped = isoAddDays(fromIso, MAX_EXISTING_RANGE_DAYS);
                if (toIso > capped) {
                    toIso = capped;
                }
                const fromTs = timestampForIso(fromIso, timezone);
                const toTs = timestampForIso(toIso, timezone);
                if (!fromTs || !toTs || toTs <= fromTs) {
                    return;
                }
                try {
                    const selectedTrainerids = selectedValues(form, 'trainerids[]').concat(selectedValues(form, 'trainerids'));
                    const allTrainerids = Object.keys(trainerLabels(form)).map(id => parseInt(id, 10))
                        .filter(id => Number.isFinite(id) && id > 0);
                    const trainerids = displayScope === 'all' ? allTrainerids : selectedTrainerids;
                    const calls = [{
                        methodname: 'mod_labdefence_get_schedule_range',
                        args: {cmid: cmid, from: fromTs, to: toTs, trainerid: 0}
                    }];
                    if (trainerids.length) {
                        calls.push({
                            methodname: 'mod_labdefence_get_trainer_busy_range',
                            args: {cmid: cmid, from: fromTs, to: toTs, trainerids: trainerids}
                        });
                    }
                    const promises = Ajax.call(calls);
                    const rows = await promises[0];
                    const busy = trainerids.length ? await promises[1] : [];
                    if (request === existingRequest) {
                        existing = rows || [];
                        calendarBusy = busy || [];
                        renderGrid();
                    }
                } catch (e) {
                    if (request === existingRequest) {
                        existing = [];
                        calendarBusy = [];
                        renderGrid();
                    }
                }
            };

            const onPeriodChanged = () => {
                if (mode === 'single') {
                    toControl.input.value = fromControl.input.value;
                    toControl.sync();
                    const day = weekdayFromIso(localToIso(fromControl.input.value));
                    if (!rules.some(rule => rule.weekday === day)) {
                        rules = [{weekday: day, from: timeFromSource.value || '16:00', to: timeToSource.value || '19:00'}];
                        syncSourceRules();
                    }
                }
                updatePeriodSummary();
                invalidatePreview(form);
                renderGrid();
                refreshExisting();
            };

            const updateViewToolbar = () => {
                viewToolbar.querySelectorAll('[data-display-scope]').forEach(button => {
                    button.classList.toggle('is-active', button.dataset.displayScope === displayScope);
                });
                viewToolbar.querySelectorAll('[data-density]').forEach(button => {
                    button.classList.toggle('is-active', button.dataset.density === density);
                });
            };
            viewToolbar.querySelectorAll('[data-display-scope]').forEach(button => {
                button.addEventListener('click', () => {
                    if (button.dataset.displayScope === displayScope) {
                        return;
                    }
                    displayScope = button.dataset.displayScope === 'all' ? 'all' : 'selected';
                    updateViewToolbar();
                    refreshExisting();
                });
            });
            viewToolbar.querySelectorAll('[data-density]').forEach(button => {
                button.addEventListener('click', () => {
                    density = button.dataset.density === 'detailed' ? 'detailed' : 'compact';
                    hourHeight = density === 'detailed' ? DETAILED_HOUR_HEIGHT : COMPACT_HOUR_HEIGHT;
                    updateViewToolbar();
                    renderGrid();
                });
            });
            updateViewToolbar();

            modeButtons().forEach(button => button.addEventListener('click', () => {
                const next = button.dataset.mode;
                if (next === mode) {
                    return;
                }
                mode = next;
                updateModeUi();
                onPeriodChanged();
            }));
            fromControl.input.addEventListener('change', onPeriodChanged);
            toControl.input.addEventListener('change', onPeriodChanged);
            presets.querySelectorAll('button').forEach(button => button.addEventListener('click', () => {
                if (button.dataset.single === '1') {
                    mode = 'single';
                    toControl.input.value = fromControl.input.value;
                } else {
                    mode = 'weekly';
                    const fromIso = localToIso(fromControl.input.value);
                    if (fromIso) {
                        toControl.input.value = isoToLocal(isoAddDays(fromIso, parseInt(button.dataset.days, 10)));
                    }
                }
                fromControl.sync();
                toControl.sync();
                updateModeUi();
                onPeriodChanged();
            }));

            const trainerSelect = field(form, 'trainerids[]') || field(form, 'trainerids');
            if (trainerSelect) {
                trainerSelect.addEventListener('change', () => { invalidatePreview(form); refreshExisting(); });
            }
            form.addEventListener('change', event => {
                if (!['previewid', 'previewhash', 'requesttoken'].includes(event.target.name || '')) {
                    invalidatePreview(form);
                }
            });
            form.addEventListener('input', event => {
                if (!['previewid', 'previewhash', 'requesttoken'].includes(event.target.name || '')) {
                    invalidatePreview(form);
                }
            });

            updateModeUi();
            syncSourceRules();
            updatePeriodSummary();
            renderGrid();
            refreshExisting();

            return {
                getRules: () => normalizeRules(rules),
                getMode: () => mode,
                refreshExisting: refreshExisting,
                clearRules: () => {
                    rules = [];
                    syncSourceRules();
                    invalidatePreview(form);
                    renderGrid();
                }
            };
        };

        const prepareProperties = (form, target, strings) => {
            const slotHeader = document.getElementById('id_slotheader');
            const meetingHeader = document.getElementById('id_meetingheader');
            const advancedHeader = document.getElementById('id_advancedheader');
            const reviewHeader = document.getElementById('id_reviewheader');
            const decorate = (header, title, hintText) => {
                if (!header) {
                    return;
                }
                header.classList.add('labdefence-planner-open-fieldset');
                const heading = header.querySelector('h3');
                if (heading) {
                    heading.textContent = title;
                }
                if (!header.querySelector('.labdefence-planner-fieldset-hint')) {
                    const hint = document.createElement('p');
                    hint.className = 'labdefence-planner-fieldset-hint';
                    hint.textContent = hintText;
                    header.appendChild(hint);
                }
                const container = document.getElementById(header.id + 'container');
                if (container) {
                    container.classList.add('show');
                    container.style.display = '';
                }
            };
            if (slotHeader) {
                slotHeader.classList.add('labdefence-planner-source-hidden');
                const slotContainer = document.getElementById('id_slotheadercontainer');
                if (slotContainer) {
                    slotContainer.classList.add('labdefence-planner-source-hidden');
                }
            }
            decorate(meetingHeader, strings.placeTitle, strings.placeHint);
            if (advancedHeader) {
                advancedHeader.classList.add('labdefence-planner-advanced-fieldset');
            }
            if (reviewHeader) {
                reviewHeader.classList.add('labdefence-planner-open-fieldset', 'labdefence-planner-review-fieldset');
                const heading = reviewHeader.querySelector('h3');
                if (heading) {
                    heading.textContent = meetingHeader ? strings.reviewTitle : strings.reviewTitleCompact;
                }
                const container = document.getElementById('id_reviewheadercontainer');
                if (container) {
                    container.classList.add('show');
                    container.style.display = '';
                }
            }
            const action = document.getElementById('fgroup_id_actions');
            if (action && !action.querySelector('.labdefence-planner-action-hint')) {
                const hint = document.createElement('p');
                hint.className = 'labdefence-planner-action-hint';
                hint.textContent = strings.reviewHint;
                action.insertBefore(hint, action.firstChild);
            }
            if (target && action) {
                action.parentNode.insertBefore(target, action);
            }
        };

        const init = async(cmid, timezone) => {
            const root = document.getElementById('labdefence-schedule-builder');
            if (!root) {
                return;
            }
            const form = root.querySelector('form');
            const target = document.getElementById('labdefence-schedule-ajax-result');
            if (!form || !target) {
                return;
            }
            try {
                const values = await Str.get_strings([
                    {key: 'plannerwhentitle', component: 'labdefence'},
                    {key: 'plannerwhenhint', component: 'labdefence'},
                    {key: 'plannermodesingle', component: 'labdefence'},
                    {key: 'plannermodeweekly', component: 'labdefence'},
                    {key: 'scheduleperiodfrom', component: 'labdefence'},
                    {key: 'scheduleperiodto', component: 'labdefence'},
                    {key: 'scheduledatepickeropen', component: 'labdefence'},
                    {key: 'planneronedaypreset', component: 'labdefence'},
                    {key: 'scheduleguidedweeks1', component: 'labdefence'},
                    {key: 'scheduleguidedweeks4', component: 'labdefence'},
                    {key: 'scheduleguidedweeks8', component: 'labdefence'},
                    {key: 'scheduleguidedweeks16', component: 'labdefence'},
                    {key: 'plannersinglesummary', component: 'labdefence'},
                    {key: 'plannerweeklysummary', component: 'labdefence'},
                    {key: 'scheduleguidedperiodinvalidclient', component: 'labdefence'},
                    {key: 'plannertimetitle', component: 'labdefence'},
                    {key: 'plannertimehint', component: 'labdefence'},
                    {key: 'plannernewavailability', component: 'labdefence'},
                    {key: 'plannerexistingavailability', component: 'labdefence'},
                    {key: 'plannerexisting', component: 'labdefence'},
                    {key: 'plannerselectedranges', component: 'labdefence'},
                    {key: 'plannernoranges', component: 'labdefence'},
                    {key: 'plannerrangeadd', component: 'labdefence'},
                    {key: 'plannerrangeedit', component: 'labdefence'},
                    {key: 'plannerrangeapply', component: 'labdefence'},
                    {key: 'plannerrangeremove', component: 'labdefence'},
                    {key: 'scheduletimefrom', component: 'labdefence'},
                    {key: 'scheduletimeto', component: 'labdefence'},
                    {key: 'plannerinvalidrangetitle', component: 'labdefence'},
                    {key: 'plannerinvalidrange', component: 'labdefence'},
                    {key: 'scheduleguidedpreviewready', component: 'labdefence'},
                    {key: 'scheduleguidedwillcreate', component: 'labdefence'},
                    {key: 'scheduleguidedduplicates', component: 'labdefence'},
                    {key: 'scheduleguidedconflicts', component: 'labdefence'},
                    {key: 'scheduleguidedblocked', component: 'labdefence'},
                    {key: 'plannerchooseteacher', component: 'labdefence'},
                    {key: 'plannerchoosetime', component: 'labdefence'},
                    {key: 'schedulepreviewrequired', component: 'labdefence'},
                    {key: 'schedulepreviewchanged', component: 'labdefence'},
                    {key: 'plannercreated', component: 'labdefence'},
                    {key: 'scheduleguidedreviewhint', component: 'labdefence'},
                    {key: 'plannerparameterstitle', component: 'labdefence'},
                    {key: 'plannerparametershint', component: 'labdefence'},
                    {key: 'plannerplacetitle', component: 'labdefence'},
                    {key: 'plannerplacehint', component: 'labdefence'},
                    {key: 'plannerreviewtitle', component: 'labdefence'},
                    {key: 'close', component: 'moodle'},
                    {key: 'plannerreviewtitlecompact', component: 'labdefence'},
                    {key: 'scheduledurationminutes', component: 'labdefence'},
                    {key: 'schedulegapminutes', component: 'labdefence'},
                    {key: 'schedulecapacity', component: 'labdefence'},
                    {key: 'plannerslotcount', component: 'labdefence'},
                    {key: 'scheduletrainers', component: 'labdefence'},
                    {key: 'plannerslotcountinput', component: 'labdefence'},
                    {key: 'plannerexistingdetails', component: 'labdefence'},
                    {key: 'plannerexistingteachers', component: 'labdefence'},
                    {key: 'plannerexistingcount', component: 'labdefence'},
                    {key: 'plannerexistinglocation', component: 'labdefence'},
                    {key: 'plannerexistingdates', component: 'labdefence'},
                    {key: 'planneroverlap', component: 'labdefence'},
                    {key: 'planneroverlapdetail', component: 'labdefence'},
                    {key: 'plannercalendarbusy', component: 'labdefence'},
                    {key: 'plannercalendarbusydetail', component: 'labdefence'},
                    {key: 'plannerdisplayscope', component: 'labdefence'},
                    {key: 'plannerdisplayall', component: 'labdefence'},
                    {key: 'plannerdisplayselected', component: 'labdefence'},
                    {key: 'plannerdensity', component: 'labdefence'},
                    {key: 'plannercompact', component: 'labdefence'},
                    {key: 'plannerdetailed', component: 'labdefence'}
                ]);
                const strings = {
                    whenTitle: values[0], whenHint: values[1], single: values[2], weekly: values[3],
                    startDate: values[4], endDate: values[5], calendar: values[6], oneDay: values[7],
                    week1: values[8], week4: values[9], week8: values[10], week16: values[11],
                    singleSummary: values[12], weeklySummary: values[13], invalidPeriod: values[14],
                    timeTitle: values[15], timeHint: values[16], newAvailability: values[17],
                    existingAvailability: values[18], existingSlot: values[19], selectedRanges: values[20],
                    noRanges: values[21], addRange: values[22], editRange: values[23], applyRange: values[24],
                    removeRange: values[25], fromTime: values[26], toTime: values[27], invalidRangeTitle: values[28],
                    invalidRange: values[29], previewReady: values[30], willCreate: values[31], duplicates: values[32],
                    conflicts: values[33], blocked: values[34], chooseTeacher: values[35], chooseTime: values[36],
                    previewFirst: values[37], previewChanged: values[38], created: values[39], reviewHint: values[40],
                    parametersTitle: values[41], parametersHint: values[42], placeTitle: values[43],
                    placeHint: values[44], reviewTitle: values[45], close: values[46], reviewTitleCompact: values[47],
                    durationMinutes: values[48], gapMinutes: values[49], capacity: values[50], slotCount: values[51],
                    trainersTitle: values[52], slotCountInput: values[53], existingDetails: values[54],
                    existingTeachers: values[55], existingCount: values[56], existingLocation: values[57],
                    existingDates: values[58], overlap: values[59], overlapDetail: values[60],
                    calendarBusy: values[61], calendarBusyDetail: values[62],
                    displayScope: values[63], displayAll: values[64], displaySelected: values[65],
                    density: values[66], compact: values[67], detailed: values[68]
                };
                const planner = await createPlanner(cmid, timezone, root, form, target, strings);
                if (!planner) {
                    return;
                }
                prepareProperties(form, target, strings);
                let action = '';
                form.addEventListener('click', event => {
                    const button = event.target.closest('[name="preview"], [name="createschedule"]');
                    if (button) {
                        action = button.name;
                    }
                });
                form.addEventListener('submit', event => {
                    if (action !== 'preview' && action !== 'createschedule') {
                        return;
                    }
                    event.preventDefault();
                    setBusy(form, true);
                    const work = action === 'preview'
                        ? preview(cmid, form, target, timezone, planner.getRules(), planner.getMode(), strings)
                        : create(cmid, form, target, timezone, planner.getRules(), planner.getMode(), strings);
                    work.then(() => {
                        if (action === 'createschedule') {
                            // A request token is intentionally single-use. Reusing it makes the
                            // backend replay the first batch, which looked like Builder refused to
                            // create any later intervals. Start a fresh batch and turn the just
                            // created rules into read-only existing availability.
                            rotateRequestToken(form);
                            planner.clearRules();
                            planner.refreshExisting();
                        }
                    }).catch(error => {
                        renderMessage(target, error && error.message ? error.message : String(error), 'error');
                    }).finally(() => {
                        setBusy(form, false);
                        action = '';
                    });
                });
            } catch (error) {
                // Non-JS / failed enhancement fallback remains the normal Moodle form.
                if (window.console && console.warn) {
                    console.warn('Lab Defence planner enhancement failed', error);
                }
            }
        };

        return {init: init};
    });
