// This file is part of Moodle - http://moodle.org/.

/**
 * Lab Defence student booking interaction.
 *
 * R23.8.2 is direct-booking only: the student always chooses a concrete
 * visible teacher. Availability remains authoritative server data; JavaScript
 * only selects one offered lane and submits the server-validated intent.
 *
 * @module mod_labdefence/studentbooking
 */
define(['jquery', 'core/modal_save_cancel', 'core/str', 'core/notification'],
    function($, ModalSaveCancel, Str, Notification) {
        'use strict';

        const findIntervals = (config, rawkeys) => {
            const keys = new Set(String(rawkeys || '').split(',').map(key => key.trim()).filter(Boolean));
            if (!keys.size) {
                return [];
            }
            const result = [];
            for (const day of (config.agenda || [])) {
                for (const slot of (day.slots || [])) {
                    const key = String(slot.intervalkey || (String(slot.starttime) + ':' + String(slot.duration)));
                    if (keys.has(key)) {
                        result.push(slot);
                    }
                }
            }
            result.sort((a, b) => parseInt(a.starttime, 10) - parseInt(b.starttime, 10) ||
                parseInt(a.duration, 10) - parseInt(b.duration, 10));
            return result;
        };

        const availableChoices = (intervals, selectedTeachers) => {
            const seen = new Set();
            const result = [];
            (intervals || []).forEach(interval => {
                (interval.options || []).forEach(option => {
                    const teacherid = parseInt(option.teacherid || 0, 10);
                    if (!option.free || teacherid <= 0 || (selectedTeachers && !selectedTeachers.has(teacherid))) {
                        return;
                    }
                    const key = String(option.slotid) + ':' + String(teacherid);
                    if (seen.has(key)) {
                        return;
                    }
                    seen.add(key);
                    result.push({interval: interval, option: option});
                });
            });
            return result;
        };

        const choiceTeacherSummary = choices => {
            const names = [];
            (choices || []).forEach(choice => {
                const name = String(choice.option.teacher || '').trim();
                if (name && !names.includes(name)) {
                    names.push(name);
                }
            });
            if (!names.length) {
                return '';
            }
            return names.slice(0, 2).join(', ') + (names.length > 2 ? ' +' + (names.length - 2) : '');
        };

        const postAction = (config, fields) => {
            const form = document.createElement('form');
            form.method = 'post';
            form.action = config.actionurl;
            Object.keys(fields).forEach(name => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = fields[name] === null || fields[name] === undefined ? '' : String(fields[name]);
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        };

        const initMobileDayNavigation = root => {
            const nav = root.querySelector('[data-region="mobile-day-nav"]');
            const days = Array.from(root.querySelectorAll('[data-region="mobile-agenda-day"]'));
            if (!nav || !days.length) {
                return;
            }
            const date = nav.querySelector('[data-region="mobile-day-date"]');
            const weekday = nav.querySelector('[data-region="mobile-day-weekday"]');
            const previous = nav.querySelector('[data-action="previous-mobile-day"]');
            const next = nav.querySelector('[data-action="next-mobile-day"]');
            let index = Math.max(0, days.findIndex(day => day.dataset.isToday === '1'));
            if (index < 0) {
                index = 0;
            }
            const mobile = () => window.matchMedia && window.matchMedia('(max-width: 767px)').matches;
            const render = () => {
                days.forEach((day, dayindex) => {
                    day.hidden = mobile() && dayindex !== index;
                });
                if (date) {
                    date.textContent = days[index].dataset.daylabel || '';
                }
                if (weekday) {
                    weekday.textContent = days[index].dataset.weekdaylabel || '';
                }
                if (previous) {
                    previous.disabled = index <= 0 && nav.dataset.hasPrevWeek !== '1';
                }
                if (next) {
                    next.disabled = index >= days.length - 1 && nav.dataset.hasNextWeek !== '1';
                }
            };
            previous?.addEventListener('click', () => {
                if (index > 0) {
                    index -= 1;
                    render();
                    return;
                }
                if (nav.dataset.hasPrevWeek === '1' && nav.dataset.prevWeekUrl) {
                    window.location.assign(nav.dataset.prevWeekUrl);
                }
            });
            next?.addEventListener('click', () => {
                if (index < days.length - 1) {
                    index += 1;
                    render();
                    return;
                }
                if (nav.dataset.hasNextWeek === '1' && nav.dataset.nextWeekUrl) {
                    window.location.assign(nav.dataset.nextWeekUrl);
                }
            });
            days.forEach((day, dayindex) => {
                const jump = day.querySelector('[data-action="next-available-mobile-day"]');
                if (!jump) {
                    return;
                }
                jump.addEventListener('click', () => {
                    let target = -1;
                    for (let offset = 1; offset < days.length; offset += 1) {
                        const forward = dayindex + offset;
                        if (forward < days.length && days[forward].dataset.hasSlots === '1') {
                            target = forward;
                            break;
                        }
                    }
                    if (target < 0) {
                        for (let fallback = 0; fallback < dayindex; fallback += 1) {
                            if (days[fallback].dataset.hasSlots === '1') {
                                target = fallback;
                                break;
                            }
                        }
                    }
                    if (target >= 0) {
                        index = target;
                        render();
                        return;
                    }
                    if (nav.dataset.hasNearestAvailable === '1' && nav.dataset.nearestAvailableUrl) {
                        window.location.assign(nav.dataset.nearestAvailableUrl);
                    }
                });
            });
            if (window.matchMedia) {
                window.matchMedia('(max-width: 767px)').addEventListener?.('change', render);
            }
            render();
        };

        const initViewSwitch = root => {
            const table = root.querySelector('[data-region="availability-table"]');
            const list = root.querySelector('[data-region="availability-list"]');
            const tableButton = root.querySelector('[data-action="show-table"]');
            const listButton = root.querySelector('[data-action="show-list"]');
            if (!table || !list || !tableButton || !listButton) {
                return;
            }
            const setMode = mode => {
                const listMode = mode === 'list';
                table.hidden = listMode;
                list.hidden = !listMode;
                tableButton.classList.toggle('is-active', !listMode);
                listButton.classList.toggle('is-active', listMode);
            };
            tableButton.addEventListener('click', () => setMode('table'));
            listButton.addEventListener('click', () => setMode('list'));
            if (window.matchMedia && window.matchMedia('(max-width: 767px)').matches) {
                setMode('list');
            }
        };

        const initDensity = (root, cmid) => {
            const compact = root.querySelector('[data-region="availability-matrix-compact"]');
            const detailed = root.querySelector('[data-region="availability-matrix-detailed"]');
            const compactButton = root.querySelector('[data-action="density-compact"]');
            const detailedButton = root.querySelector('[data-action="density-detailed"]');
            if (!compact || !detailed || !compactButton || !detailedButton) {
                return;
            }
            const storageKey = 'mod_labdefence_student_density_' + cmid;
            const setDensity = density => {
                const isDetailed = density === 'detailed';
                compact.hidden = isDetailed;
                detailed.hidden = !isDetailed;
                compactButton.classList.toggle('is-active', !isDetailed);
                detailedButton.classList.toggle('is-active', isDetailed);
                try {
                    window.sessionStorage.setItem(storageKey, isDetailed ? 'detailed' : 'compact');
                } catch (e) {
                    // Storage is an enhancement only.
                }
            };
            compactButton.addEventListener('click', () => setDensity('compact'));
            detailedButton.addEventListener('click', () => setDensity('detailed'));
            let initial = 'compact';
            try {
                initial = window.sessionStorage.getItem(storageKey) || 'compact';
            } catch (e) {
                initial = 'compact';
            }
            setDensity(initial === 'detailed' ? 'detailed' : 'compact');
        };

        const initTeacherFilter = (root, cmid, config, strings) => {
            const wrapper = root.querySelector('[data-region="teacher-filter"]');
            const all = wrapper && wrapper.querySelector('[data-action="teacher-filter-all"]');
            const options = wrapper ? Array.from(wrapper.querySelectorAll('[data-action="teacher-filter-option"]')) : [];
            const label = wrapper && wrapper.querySelector('[data-region="teacher-filter-label"]');
            const storageKey = 'mod_labdefence_student_teachers_' + cmid;
            let selected = null;

            const allIds = options.map(option => parseInt(option.value, 10)).filter(id => id > 0);
            const readSelected = () => new Set(options.filter(option => option.checked)
                .map(option => parseInt(option.value, 10)).filter(id => id > 0));

            const updateButtons = () => {
                selected = readSelected();
                if (all) {
                    all.checked = selected.size === allIds.length;
                    all.indeterminate = selected.size > 0 && selected.size < allIds.length;
                }
                if (label) {
                    label.textContent = selected.size === allIds.length
                        ? strings.filterAll
                        : strings.filterSelected.replace('{$a}', String(selected.size));
                }
                root.querySelectorAll('[data-action="choose-time"]').forEach(button => {
                    if (button.dataset.bookable !== '1') {
                        return;
                    }
                    const intervals = findIntervals(config, button.dataset.intervalKeys);
                    const choices = availableChoices(intervals, selected);
                    const visible = choices.length > 0;
                    button.disabled = !visible;
                    button.classList.toggle('is-filtered-out', !visible);
                    const optionLabel = button.querySelector('[data-region="slot-option-label"]');
                    if (optionLabel && visible) {
                        if (choices.length === 1 && intervals.length === 1) {
                            optionLabel.textContent = intervals[0].availablelabel ||
                                strings.optionsCount.replace('{$a}', '1');
                        } else {
                            optionLabel.textContent = strings.optionsCount.replace('{$a}', String(choices.length));
                        }
                    }
                    const teacherSummary = button.querySelector('[data-region="slot-teacher-summary"]');
                    if (teacherSummary) {
                        teacherSummary.textContent = visible ? choiceTeacherSummary(choices) : '';
                    }
                });
                try {
                    window.sessionStorage.setItem(storageKey, JSON.stringify(Array.from(selected)));
                } catch (e) {
                    // Storage is optional.
                }
            };

            if (!wrapper || !options.length) {
                return {getSelected: () => null};
            }

            try {
                const stored = JSON.parse(window.sessionStorage.getItem(storageKey) || 'null');
                if (Array.isArray(stored)) {
                    const wanted = new Set(stored.map(id => parseInt(id, 10)));
                    options.forEach(option => { option.checked = wanted.has(parseInt(option.value, 10)); });
                }
            } catch (e) {
                // Default is all teachers.
            }
            all.addEventListener('change', () => {
                options.forEach(option => { option.checked = all.checked; });
                updateButtons();
            });
            options.forEach(option => option.addEventListener('change', updateButtons));
            updateButtons();
            return {getSelected: () => selected};
        };

        const init = async(cmid, config) => {
            const root = document.querySelector('[data-region="lab-student-page"]');
            if (!root) {
                return;
            }
            initViewSwitch(root);
            initMobileDayNavigation(root);

            const values = await Str.get_strings([
                {key: 'labbookingtitle', component: 'labdefence'},
                {key: 'labreregistertitle', component: 'labdefence'},
                {key: 'labchooseteacher', component: 'labdefence'},
                {key: 'grid_modal_comment_label', component: 'labdefence'},
                {key: 'grid_modal_comment_placeholder', component: 'labdefence'},
                {key: 'register', component: 'labdefence'},
                {key: 'reregister', component: 'labdefence'},
                {key: 'labtimeunavailable', component: 'labdefence'},
                {key: 'labactiveforthislab', component: 'labdefence'},
                {key: 'labtimeconflict', component: 'labdefence'},
                {key: 'labcommenttoggle', component: 'labdefence'},
                {key: 'confirm', component: 'moodle'},
                {key: 'laboptionscount', component: 'labdefence'},
                {key: 'labteacherfilterall', component: 'labdefence'},
                {key: 'labteacherfilterselected', component: 'labdefence'},
            ]);
            const strings = {
                bookingtitle: values[0], reregistertitle: values[1], chooseTeacher: values[2],
                comment: values[3], commentPlaceholder: values[4], register: values[5],
                reregister: values[6], unavailable: values[7], activeLab: values[8], conflict: values[9],
                commenttoggle: values[10], confirm: values[11], optionsCount: values[12],
                filterAll: values[13], filterSelected: values[14],
            };

            initDensity(root, cmid);
            const teacherFilter = initTeacherFilter(root, cmid, config, strings);

            root.querySelectorAll('form[data-confirm-action="cancel"]').forEach(form => {
                form.addEventListener('submit', event => {
                    if (!window.confirm(strings.confirm + '?')) {
                        event.preventDefault();
                    }
                });
            });

            const openBooking = async intervals => {
                intervals = (intervals || []).filter(interval => interval && interval.canbook);
                if (!intervals.length) {
                    return;
                }
                const selectedLabId = parseInt(config.selectedlabid || 0, 10);
                const isReregister = parseInt(config.reregisterappointmentid || 0, 10) > 0;
                const body = $('<div>', {class: 'labdefence-lab-booking-modal'});
                const firstInterval = intervals[0];
                const summaryText = intervals.length === 1
                    ? firstInterval.datelabel + ' · ' + firstInterval.timelabel
                    : firstInterval.datelabel + ' · ' + strings.optionsCount.replace('{$a}', String(
                        availableChoices(intervals, teacherFilter.getSelected()).length));
                $('<div>', {class: 'labdefence-lab-booking-summary'})
                    .append($('<strong>').text(config.selectedlabname || ''))
                    .append($('<span>', {class: 'labdefence-lab-meta'}).text(summaryText))
                    .appendTo(body);

                const concrete = availableChoices(intervals, teacherFilter.getSelected());
                if (!concrete.length) {
                    Notification.alert(isReregister ? strings.reregistertitle : strings.bookingtitle, strings.unavailable);
                    return;
                }

                $('<div>', {class: 'labdefence-lab-choice-heading'}).text(strings.chooseTeacher).appendTo(body);
                const options = $('<div>', {class: 'labdefence-lab-choice-list', role: 'radiogroup'}).appendTo(body);
                let chosen = null;
                const chooseCard = ($card, value) => {
                    options.find('.labdefence-lab-choice').removeClass('is-selected').attr('aria-checked', 'false');
                    $card.addClass('is-selected').attr('aria-checked', 'true');
                    chosen = value;
                };

                concrete.forEach((choice, index) => {
                    const option = choice.option;
                    const interval = choice.interval;
                    const card = $('<button>', {
                        type: 'button', class: 'labdefence-lab-choice', role: 'radio', 'aria-checked': 'false'
                    });
                    $('<span>', {class: 'labdefence-lab-choice-title'}).text(option.teacher).appendTo(card);
                    const subtitle = [interval.timelabel, option.location].filter(Boolean).join(' · ');
                    if (subtitle) {
                        $('<span>', {class: 'labdefence-lab-choice-subtitle'}).text(subtitle).appendTo(card);
                    }
                    const value = {
                        slotid: parseInt(option.slotid, 10),
                        teacherid: parseInt(option.teacherid, 10)
                    };
                    card.on('click', () => chooseCard(card, value));
                    options.append(card);
                    // A single possible teacher is already an explicit unambiguous choice.
                    if (concrete.length === 1 && index === 0) {
                        chooseCard(card, value);
                    }
                });

                const commentToggle = $('<button>', {
                    type: 'button', class: 'labdefence-lab-link-button', 'aria-expanded': 'false'
                }).text(strings.commenttoggle).appendTo(body);
                const commentWrap = $('<div>', {class: 'labdefence-lab-comment-wrap', hidden: true}).appendTo(body);
                $('<label>', {for: 'labdefenceLabComment'}).text(strings.comment).appendTo(commentWrap);
                const comment = $('<textarea>', {
                    id: 'labdefenceLabComment', class: 'form-control', rows: 3,
                    placeholder: strings.commentPlaceholder, maxlength: 2000
                }).appendTo(commentWrap);
                commentToggle.on('click', () => {
                    const open = commentWrap.prop('hidden');
                    commentWrap.prop('hidden', !open);
                    commentToggle.attr('aria-expanded', open ? 'true' : 'false');
                    if (open) {
                        comment.trigger('focus');
                    }
                });

                const title = isReregister ? strings.reregistertitle : strings.bookingtitle;
                const modal = await ModalSaveCancel.create({title: title, body: body});
                modal.setSaveButtonText(isReregister ? strings.reregister : strings.register);
                const modalRoot = modal.getRoot();
                modalRoot.addClass('labdefence-labdefence labdefence-lab-modal');
                modalRoot.find('[data-action="save"]')
                    .removeClass('btn-primary').addClass('labdefence-lab-button labdefence-lab-button--primary');
                modalRoot.find('[data-action="cancel"]')
                    .removeClass('btn-secondary').addClass('labdefence-lab-button labdefence-lab-button--secondary');
                modalRoot.on('click', '[data-action="save"]', event => {
                    event.preventDefault();
                    if (!chosen) {
                        Notification.alert(title, strings.unavailable);
                        return;
                    }
                    modalRoot.find('[data-action="save"]').prop('disabled', true);
                    postAction(config, {
                        id: cmid,
                        slot: chosen.slotid,
                        action: isReregister ? 'reregister' : 'register',
                        sesskey: config.sesskey,
                        teacherapplicantid: chosen.teacherid,
                        labitemid: isReregister ? 0 : selectedLabId,
                        sourceappointmentid: isReregister ? parseInt(config.reregisterappointmentid || 0, 10) : 0,
                        comment: String(comment.val() || '')
                    });
                });
                modal.show();
            };

            root.querySelectorAll('[data-action="choose-time"]').forEach(button => {
                button.addEventListener('click', () => {
                    openBooking(findIntervals(config, button.dataset.intervalKeys));
                });
            });
        };

        return {init: init};
    });
