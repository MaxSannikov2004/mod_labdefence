// This file is part of Moodle - http://moodle.org/.
/**
 * Shared Lab Defence grading modal for operational Defences and compatible teacher views.
 *
 * @module mod_labdefence/labgrading
 */
define(['jquery', 'core/ajax', 'core/modal_save_cancel', 'core/modal_events', 'core/notification', 'core/str'],
    function($, Ajax, ModalSaveCancel, ModalEvents, Notification, Str) {
        'use strict';

        let initialized = false;
        let cmid = 0;
        let stringsPromise = null;

        const getStrings = () => {
            if (!stringsPromise) {
                stringsPromise = Str.get_strings([
                    {key: 'labgradetitle', component: 'labdefence'},
                    {key: 'labgradefield', component: 'labdefence'},
                    {key: 'labgradeother', component: 'labdefence'},
                    {key: 'labfeedbacktoggle', component: 'labdefence'},
                    {key: 'labnoshow', component: 'labdefence'},
                    {key: 'labnoshowconfirmtitle', component: 'labdefence'},
                    {key: 'labnoshowconfirm', component: 'labdefence'},
                    {key: 'labgraderequired', component: 'labdefence'},
                    {key: 'labgradesaved', component: 'labdefence'},
                    {key: 'saveandnext', component: 'labdefence'},
                    {key: 'laballgradedtoday', component: 'labdefence'},
                    {key: 'labgradeedit', component: 'labdefence'},
                    {key: 'save', component: 'moodle'},
                    {key: 'yes', component: 'moodle'},
                    {key: 'no', component: 'moodle'},
                    {key: 'labdefencestatusnoshow', component: 'labdefence'},
                    {key: 'labdefencestatuscompleted', component: 'labdefence'},
                    {key: 'labgrademaxlabel', component: 'labdefence', param: '__MAX__'},
                    {key: 'labgradedcompact', component: 'labdefence', param: {grade: '__GRADE__', max: '__MAX__'}},
                    {key: 'labgradeinvalid', component: 'labdefence', param: '__MAX__'},
                    {key: 'lablevel', component: 'labdefence'},
                    {key: 'labopenreport', component: 'labdefence'},
                    {key: 'labcurrentreportlevel', component: 'labdefence', param: '__LEVEL__'},
                ]).then(values => ({
                    title: values[0],
                    gradeField: values[1],
                    other: values[2],
                    feedbackToggle: values[3],
                    noShow: values[4],
                    noShowTitle: values[5],
                    noShowConfirm: values[6],
                    gradeRequired: values[7],
                    gradeSaved: values[8],
                    saveNext: values[9],
                    allDone: values[10],
                    editGrade: values[11],
                    save: values[12],
                    yes: values[13],
                    no: values[14],
                    noShowStatus: values[15],
                    completedStatus: values[16],
                    maxTemplate: values[17],
                    gradedTemplate: values[18],
                    invalidTemplate: values[19],
                    level: values[20],
                    openReport: values[21],
                    currentReportLevelTemplate: values[22],
                }));
            }
            return stringsPromise;
        };

        const replaceToken = (template, token, value) => String(template || '').split(token).join(String(value));

        const maxLabel = (strings, max) => replaceToken(strings.maxTemplate, '__MAX__', max);
        const invalidLabel = (strings, max) => replaceToken(strings.invalidTemplate, '__MAX__', max);
        const gradedLabel = (strings, grade, max) => replaceToken(
            replaceToken(strings.gradedTemplate, '__GRADE__', grade), '__MAX__', max);

        const announce = message => {
            let status = document.querySelector('[data-region="grading-status"]');
            if (!status) {
                status = document.createElement('div');
                status.className = 'sr-only';
                status.dataset.region = 'grading-status';
                status.setAttribute('aria-live', 'polite');
                document.body.appendChild(status);
            }
            status.textContent = '';
            window.setTimeout(() => {
                status.textContent = message;
            }, 20);
        };

        const normaliseNumber = value => {
            const parsed = parseFloat(String(value || '').replace(',', '.'));
            if (!Number.isFinite(parsed)) {
                return '';
            }
            return String(Math.round(parsed * 100000) / 100000);
        };

        const buildQuickGrades = max => {
            const value = parseFloat(max);
            if (!Number.isFinite(value) || value < 0 || value > 10) {
                return [];
            }
            const out = [];
            for (let grade = 0; grade <= Math.floor(value); grade++) {
                out.push(String(grade));
            }
            if (Math.abs(value - Math.floor(value)) > 0.00001) {
                out.push(normaliseNumber(value));
            }
            return out;
        };

        const readContext = trigger => {
            const owner = trigger.closest('.labdefence-schedule-participant-item, .labdefence-defence-card, .labdefence-defences-row');
            const feedbackStore = owner ? owner.querySelector('[data-grading-feedback]') : null;
            return {
                appointmentid: parseInt(trigger.dataset.appointmentid || '0', 10),
                participant: String(trigger.dataset.participant || ''),
                labshortname: String(trigger.dataset.labshortname || ''),
                labname: String(trigger.dataset.labname || ''),
                max: normaliseNumber(trigger.dataset.grademax || ''),
                grade: normaliseNumber(trigger.dataset.grade || ''),
                feedback: feedbackStore ? String(feedbackStore.value || '') : '',
                date: String(trigger.dataset.date || ''),
                time: String(trigger.dataset.time || ''),
                reportstatus: String(trigger.dataset.reportstatus || ''),
                reportgrade: String(trigger.dataset.reportgrade || ''),
                labvariantlabel: String(trigger.dataset.labvariantlabel || ''),
                labvariantname: String(trigger.dataset.labvariantname || ''),
                currentvariantlabel: String(trigger.dataset.currentvariantlabel || ''),
                reporturl: String(trigger.dataset.reporturl || ''),
            };
        };

        const buildBody = (context, strings) => {
            const body = $('<div>', {class: 'labdefence-grading-modal-body'});
            $('<div>', {class: 'labdefence-grading-meta'}).text(
                [context.date, context.time].filter(Boolean).join(' · ')
            ).appendTo(body);

            const subject = $('<div>', {class: 'labdefence-grading-subject'}).appendTo(body);
            $('<strong>', {class: 'labdefence-grading-participant'}).text(context.participant).appendTo(subject);
            $('<div>', {class: 'labdefence-lab-meta'}).text(
                [context.labshortname, context.labname].filter(Boolean).join(' · ')
            ).appendTo(subject);

            if (context.labvariantlabel) {
                const variant = $('<div>', {class: 'labdefence-grading-variant'}).appendTo(body);
                $('<span>', {class: 'labdefence-grading-variant-label'}).text(strings.level + ': ').appendTo(variant);
                $('<strong>').text(context.labvariantlabel).appendTo(variant);
                if (context.labvariantname && context.labvariantname !== context.labvariantlabel) {
                    $('<span>', {class: 'labdefence-lab-meta'}).text(' · ' + context.labvariantname).appendTo(variant);
                }
            }

            if (context.reportstatus || context.reportgrade || context.reporturl) {
                const report = $('<div>', {class: 'labdefence-defence-report labdefence-grading-report'}).appendTo(body);
                if (context.reportstatus) {
                    $('<span>').text(context.reportstatus).appendTo(report);
                }
                if (context.reportgrade) {
                    $('<strong>').text(context.reportgrade).appendTo(report);
                }
                if (context.reporturl) {
                    $('<a>', {
                        href: context.reporturl,
                        target: '_blank',
                        rel: 'noopener',
                        class: 'labdefence-lab-meeting-link labdefence-grading-report-link'
                    }).text(strings.openReport + ' ↗').appendTo(report);
                }
            }

            if (context.currentvariantlabel && context.currentvariantlabel !== context.labvariantlabel) {
                $('<div>', {class: 'labdefence-lab-meta labdefence-grading-current-variant'}).text(
                    replaceToken(strings.currentReportLevelTemplate, '__LEVEL__', context.currentvariantlabel)
                ).appendTo(body);
            }

            const gradeSection = $('<fieldset>', {class: 'labdefence-grading-fieldset'}).appendTo(body);
            $('<legend>', {class: 'labdefence-grading-label'}).text(strings.gradeField).appendTo(gradeSection);
            $('<div>', {class: 'labdefence-grading-max'}).text(maxLabel(strings, context.max)).appendTo(gradeSection);

            const quick = $('<div>', {class: 'labdefence-grading-quick', role: 'group'}).appendTo(gradeSection);
            buildQuickGrades(context.max).forEach(value => {
                $('<button>', {
                    type: 'button',
                    class: 'labdefence-lab-button labdefence-lab-button--secondary labdefence-grading-quick-button',
                    'data-grade': value
                }).text(value).appendTo(quick);
            });

            const inputId = 'labdefenceLabGrade' + context.appointmentid;
            const manual = $('<label>', {class: 'labdefence-grading-manual', for: inputId}).appendTo(gradeSection);
            $('<span>').text(strings.other).appendTo(manual);
            $('<input>', {
                id: inputId,
                type: 'number',
                class: 'form-control',
                min: 0,
                max: context.max,
                step: 0.1,
                value: context.grade,
                'data-region': 'grade-input'
            }).appendTo(manual);

            const feedbackToggle = $('<button>', {
                type: 'button',
                class: 'labdefence-lab-link-button labdefence-grading-feedback-toggle',
                'aria-expanded': context.feedback ? 'true' : 'false'
            }).text(strings.feedbackToggle).appendTo(body);
            const feedbackWrap = $('<div>', {
                class: 'labdefence-grading-feedback',
                hidden: context.feedback ? null : true
            }).appendTo(body);
            $('<textarea>', {
                class: 'form-control',
                rows: 3,
                maxlength: 4000,
                'data-region': 'feedback'
            }).val(context.feedback).appendTo(feedbackWrap);

            feedbackToggle.on('click', () => {
                const open = feedbackWrap.prop('hidden');
                feedbackWrap.prop('hidden', !open);
                feedbackToggle.attr('aria-expanded', open ? 'true' : 'false');
                if (open) {
                    feedbackWrap.find('textarea').trigger('focus');
                }
            });

            $('<div>', {class: 'labdefence-grading-secondary-actions'}).append(
                $('<button>', {
                    type: 'button',
                    class: 'labdefence-lab-button labdefence-lab-button--danger-quiet',
                    'data-action': 'grading-no-show'
                }).text(strings.noShow)
            ).appendTo(body);

            return body;
        };

        const updateSource = (appointmentid, attended, grade, max, feedback, strings) => {
            document.querySelectorAll('[data-appointmentid="' + appointmentid + '"]').forEach(node => {
                const state = node.querySelector('.labdefence-schedule-participant-state');
                if (state) {
                    state.textContent = attended ? gradedLabel(strings, grade, max) : strings.noShowStatus;
                }
                const tableStatus = node.querySelector ? node.querySelector('.labdefence-defences-status') : null;
                if (tableStatus) {
                    tableStatus.textContent = attended ? strings.completedStatus : strings.noShowStatus;
                    tableStatus.classList.remove('labdefence-lab-badge--info', 'labdefence-lab-badge--caution');
                    tableStatus.classList.add(attended ? 'labdefence-lab-badge--success' : 'labdefence-lab-badge--caution');
                }
                const trigger = node.matches('[data-action="grade-appointment"]') ? node
                    : node.querySelector('[data-action="grade-appointment"]');
                if (trigger) {
                    trigger.dataset.grade = attended ? grade : '';
                    trigger.textContent = attended ? (String(grade) + ' / ' + String(max)) : strings.editGrade;
                } else {
                    const tableGrade = node.querySelector ? node.querySelector('.labdefence-defences-grade') : null;
                    if (tableGrade) {
                        tableGrade.textContent = attended ? grade : '—';
                    }
                }
                const feedbackStore = node.querySelector ? node.querySelector('[data-grading-feedback]') : null;
                if (feedbackStore) {
                    feedbackStore.value = feedback;
                }
                if (node.classList.contains('labdefence-defence-card')) {
                    node.classList.add('is-saved');
                    node.setAttribute('hidden', 'hidden');
                }
            });
        };

        const nextTrigger = (preferredId, currentId) => {
            if (preferredId) {
                const byId = document.querySelector('[data-action="grade-appointment"][data-appointmentid="' + preferredId + '"]');
                if (byId) {
                    return byId;
                }
            }
            const all = Array.from(document.querySelectorAll('[data-action="grade-appointment"]'));
            const currentIndex = all.findIndex(item => parseInt(item.dataset.appointmentid || '0', 10) === currentId);
            if (currentIndex >= 0) {
                for (let i = currentIndex + 1; i < all.length; i++) {
                    const owner = all[i].closest('[hidden]');
                    if (!owner) {
                        return all[i];
                    }
                }
            }
            return null;
        };

        const openModal = async trigger => {
            const strings = await getStrings();
            const context = readContext(trigger);
            if (!context.appointmentid || !context.max) {
                return;
            }
            const body = buildBody(context, strings);
            const modal = await ModalSaveCancel.create({
                title: strings.title,
                body: body,
                large: false
            });
            modal.setSaveButtonText(strings.save);
            const root = modal.getRoot();
            root.addClass('labdefence-labdefence labdefence-lab-modal labdefence-grading-modal');

            const saveButton = root.find('[data-action="save"]');
            saveButton.removeClass('btn-primary').addClass('labdefence-lab-button labdefence-lab-button--secondary');
            const cancelButton = root.find('[data-action="cancel"]');
            cancelButton.removeClass('btn-secondary').addClass('labdefence-lab-button labdefence-lab-button--secondary');
            const saveNextButton = $('<button>', {
                type: 'button',
                class: 'labdefence-lab-button labdefence-lab-button--primary',
                'data-action': 'grading-save-next'
            }).text(strings.saveNext);
            saveButton.after(saveNextButton);

            const input = root.find('[data-region="grade-input"]');
            root.on('click', '.labdefence-grading-quick-button', event => {
                const button = $(event.currentTarget);
                input.val(button.data('grade'));
                root.find('.labdefence-grading-quick-button').removeClass('is-selected');
                button.addClass('is-selected');
                input.trigger('focus');
            });

            let submitted = false;
            const setBusy = busy => {
                root.find('[data-action="save"], [data-action="grading-save-next"], [data-action="grading-no-show"]')
                    .prop('disabled', busy);
            };

            const submit = async(attended, moveNext) => {
                if (submitted) {
                    return;
                }
                const grade = attended ? normaliseNumber(input.val()) : '';
                const max = parseFloat(context.max);
                const gradeNumber = parseFloat(grade);
                if (attended && grade === '') {
                    Notification.alert(strings.title, strings.gradeRequired);
                    input.trigger('focus');
                    return;
                }
                if (attended && (!Number.isFinite(gradeNumber) || gradeNumber < 0 || gradeNumber > max)) {
                    Notification.alert(strings.title, invalidLabel(strings, context.max));
                    input.trigger('focus');
                    return;
                }
                submitted = true;
                setBusy(true);
                try {
                    const feedback = String(root.find('[data-region="feedback"]').val() || '');
                    const result = await Ajax.call([{
                        methodname: 'mod_labdefence_grade_appointment',
                        args: {
                            cmid: cmid,
                            appointmentid: context.appointmentid,
                            attended: attended ? 1 : 0,
                            grade: grade,
                            feedback: feedback
                        }
                    }])[0];
                    updateSource(context.appointmentid, attended, grade, context.max, feedback, strings);
                    announce(strings.gradeSaved);
                    modal.hide();
                    if (moveNext) {
                        window.setTimeout(() => {
                            const next = nextTrigger(parseInt(result.nextappointmentid || '0', 10), context.appointmentid);
                            if (next) {
                                next.focus();
                                openModal(next).catch(Notification.exception);
                            } else {
                                announce(strings.allDone);
                            }
                        }, 120);
                    } else {
                        window.setTimeout(() => {
                            if (trigger.offsetParent !== null) {
                                trigger.focus();
                                return;
                            }
                            const next = nextTrigger(0, context.appointmentid);
                            if (next) {
                                next.focus();
                            }
                        }, 120);
                    }
                } catch (error) {
                    submitted = false;
                    setBusy(false);
                    Notification.exception(error);
                }
            };

            root.on('click', '[data-action="save"]', event => {
                event.preventDefault();
                submit(true, false);
            });
            root.on('click', '[data-action="grading-save-next"]', event => {
                event.preventDefault();
                submit(true, true);
            });
            root.on('click', '[data-action="grading-no-show"]', event => {
                event.preventDefault();
                Notification.confirm(strings.noShowTitle, strings.noShowConfirm, strings.yes, strings.no, () => {
                    submit(false, false);
                });
            });
            root.on(ModalEvents.hidden, () => {
                modal.destroy();
            });
            modal.show();
            window.setTimeout(() => input.trigger('focus'), 100);
        };

        const init = courseModuleId => {
            cmid = parseInt(courseModuleId || '0', 10);
            if (!cmid || initialized) {
                return;
            }
            initialized = true;
            document.addEventListener('click', event => {
                const trigger = event.target.closest('[data-action="grade-appointment"]');
                if (!trigger) {
                    return;
                }
                event.preventDefault();
                openModal(trigger).catch(Notification.exception);
            });
        };

        return {init: init};
    });
