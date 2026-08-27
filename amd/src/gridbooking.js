// This file is part of Moodle - http://moodle.org/.
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle. If not, see <http://www.gnu.org/licenses/>.

/**
 * Student grid layout booking modal + week switching.
 *
 * @module mod_labdefence/gridbooking
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery', 'core/modal_cancel', 'core/modal_save_cancel', 'core/modal_events', 'core/str'],
    function($, ModalCancel, ModalSaveCancel, ModalEvents, Str) {

    /**
     * Create and submit a POST form to view_action.php.
     * @param {Object} cfg
     * @param {Object} selection
     */
    const submitAction = (cfg, selection) => {
        const form = document.createElement('form');
        form.method = 'post';
        form.action = cfg.viewaction;

        const add = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = String(value);
            form.appendChild(input);
        };

        add('id', cfg.cmid);
        add('mode', cfg.mode);
        add('layout', cfg.layout || 'grid');
        if (cfg.weekstart) {
            add('weekstart', cfg.weekstart);
        }
        add('action', selection.action);
        add('slot', selection.slotid);
        if (selection.teacherapplicantid !== undefined && selection.teacherapplicantid !== null) {
            add('teacherapplicantid', selection.teacherapplicantid);
        }
        if (selection.labitemid !== undefined && selection.labitemid !== null && selection.labitemid) {
            add('labitemid', selection.labitemid);
        }
        if (selection.comment !== undefined) {
            add('comment', selection.comment);
        }
        add('sesskey', cfg.sesskey);

        document.body.appendChild(form);
        form.submit();
    };

    const decodeHtml = (s) => {
        const t = document.createElement('textarea');
        t.innerHTML = String(s || '');
        return t.value;
    };

    const getSlotDataFromEl = (el) => {
        const $el = $(el);
        let mentors = [];
        try {
            // Moodle will HTML-escape attribute values. Normally the browser decodes entities,
            // but some setups end up double-escaped (&amp;quot;). Decode defensively.
            let raw = el.getAttribute('data-mentorjson') || '';
            raw = decodeHtml(decodeHtml(raw));
            if (raw) {
                mentors = JSON.parse(raw);
            }
        } catch (e) {
            mentors = [];
        }
        return {
            slotid: parseInt($el.data('slotid'), 10),
            action: $el.data('action') || '',
            actionlabel: $el.data('actionlabel') || '',
            disabled: String($el.data('disabled')) === '1',
            teacher: $el.data('teacher') || '-',
            mentors: mentors,
            selectedmentor: parseInt($el.data('selectedmentor') || 0, 10),
            labitemid: parseInt($el.data('labitemid') || 0, 10),
            labname: $el.data('labname') || '',
            location: $el.data('location') || '-',
            locationlink: $el.data('locationlink') || '',
            timerange: $el.data('timerange') || '',
            capacity: $el.data('capacity') || '',
            statustext: $el.data('statustext') || '',
            comment: $el.data('comment') || '',
            slotcomment: $el.data('slotcomment') || '',
            ismine: String($el.data('ismine')) === '1',
            participants: $el.data('participants') || '',
            participantcomments: $el.data('participantcomments') || '',
            transferurl: $el.data('transferurl') || ''
        };
    };

    const collectSlotsForCell = ($cell) => {
        const slots = [];
        $cell.find('.labdefence-grid-slot[data-slotid]').each(function() {
            slots.push(getSlotDataFromEl(this));
        });
        return slots;
    };

    const buildOptionsHtml = (slots, preselectId, strings, showComment) => {
        let html = '<div class="labdefence-grid-modal">';
        html += '<div class="mb-2 labdefence-grid-modal-hint"></div>';
        html += '<div class="labdefence-grid-modal-list">';

        slots.forEach((s, idx) => {
            const id = 'labdefence-grid-slotopt-' + s.slotid;
            const checked = (preselectId && s.slotid === preselectId) ? ' checked' : (!preselectId && idx === 0 ? ' checked' : '');
            const disabled = s.disabled || !s.action ? ' disabled' : '';
            const status = s.statustext ? ('<span class="badge badge-secondary ml-2">' + $('<div>').text(s.statustext).html() + '</span>') : '';
            const teacher = $('<div>').text(s.teacher).html();
            const location = $('<div>').text(s.location).html();
            const time = $('<div>').text(s.timerange).html();
            const capacity = $('<div>').text(s.capacity).html();

            // Label: teacher · location · time · capacity.
            const parts = [];
            if (teacher && teacher !== '-') {
                parts.push(teacher);
            }
            if (location && location !== '-') {
                parts.push(location);
            }
            parts.push(time);
            parts.push(capacity);
            const label = parts.join(' · ') + status;

            html += '<div class="form-check mb-2">';
            html += '<input class="form-check-input" type="radio" name="labdefenceGridSlot" id="' + id + '" value="' + s.slotid + '"' + checked + disabled + '>';
            html += '<label class="form-check-label" for="' + id + '">' + label + '</label>';
            html += '</div>';
        });

        html += '</div>';

        // Laboratory and mentor selection containers (filled dynamically).
        html += '<div class="labdefence-grid-modal-lab mt-2" style="display:none;"></div>';
        html += '<div class="labdefence-grid-modal-mentor mt-2" style="display:none;"></div>';

        // Details block (meeting link + participants etc).
        html += '<div class="labdefence-grid-modal-details mt-3"></div>';

        // Comment block (student comment).
        if (showComment) {
            const label = strings && strings.commentlabel ? strings.commentlabel : '';
            const placeholder = strings && strings.commentplaceholder ? strings.commentplaceholder : '';
            const savecomment = strings && strings.savecomment ? strings.savecomment : '';
            html += '<div class="labdefence-grid-modal-comment mt-3">';
            html += '<label for="labdefenceGridComment" class="font-weight-bold mb-1">' + $('<div>').text(label).html() + '</label>';
            html += '<textarea id="labdefenceGridComment" class="form-control" rows="3" placeholder="' + $('<div>').text(placeholder).html() + '"></textarea>';
            html += '<button type="button" class="btn btn-secondary mt-2 labdefence-grid-savecomment" style="display:none;">' + $('<div>').text(savecomment).html() + '</button>';
            html += '</div>';
        }

        html += '</div>';
        return html;
    };

    const getMentorValue = (root) => {
        const v = parseInt($(root).find('#labdefenceGridMentorSelect').val() || 0, 10);
        return v || 0;
    };

    const getLabValue = (root) => {
        const v = parseInt($(root).find('#labdefenceGridLabSelect').val() || 0, 10);
        return v || 0;
    };

    const selectionNeedsLab = (cfg, selection) => {
        return !!(cfg && cfg.labdefencemode && selection &&
            (selection.action === 'register' || selection.action === 'queue'));
    };

    const updateLabUi = (modal, cfg, selection, strings) => {
        const root = modal.getRoot();
        const $c = root.find('.labdefence-grid-modal-lab');
        if (!$c.length || !cfg || !cfg.labdefencemode || !selection) {
            $c.hide().html('');
            return;
        }
        const label = strings.lablabel || '';
        if (selection.action === 'reregister' && cfg.activelabitem && cfg.activelabitem.id) {
            const name = cfg.activelabitem.name || ('#' + cfg.activelabitem.id);
            $c.empty();
            $('<div>', {class: 'font-weight-bold mb-1'}).text(label).appendTo($c);
            $('<div>', {class: 'labdefence-grid-active-lab'}).text(name).appendTo($c);
            $('<div>', {class: 'text-muted small mt-1'}).text(strings.labpreserved || '').appendTo($c);
            $c.show();
        } else if (selectionNeedsLab(cfg, selection)) {
            const items = Array.isArray(cfg.labitems) ? cfg.labitems : [];
            let html = '<label for="labdefenceGridLabSelect" class="font-weight-bold mb-1">' +
                $('<div>').text(label).html() + '</label>';
            html += '<select id="labdefenceGridLabSelect" class="custom-select">';
            html += '<option value="0">' + $('<div>').text(strings.labplaceholder || '').html() + '</option>';
            items.forEach((item) => {
                const id = parseInt(item.id, 10) || 0;
                const name = $('<div>').text(item.name || item.shortname || ('#' + id)).html();
                const max = item.grademax !== undefined ? ' · ' + $('<div>').text(strings.maxlabel + ': ' + item.grademax).html() : '';
                html += '<option value="' + id + '">' + name + max + '</option>';
            });
            html += '</select>';
            if (!items.length && strings.labconfigurefirst) {
                html += '<div class="text-danger small mt-1">' +
                    $('<div>').text(strings.labconfigurefirst).html() + '</div>';
            }
            $c.html(html).show();
        } else if (selection.labitemid && selection.labname) {
            $c.html('<div class="font-weight-bold">' + $('<div>').text(label).html() + '</div>' +
                '<div>' + $('<div>').text(selection.labname).html() + '</div>').show();
        } else {
            $c.hide().html('');
        }
    };

    const selectionNeedsMentor = (selection) => {
        if (!selection || !selection.mentors || selection.mentors.length <= 1) {
            return false;
        }
        // Only require mentor selection when registering.
        return (selection.action === 'register' || selection.action === 'reregister' || selection.action === 'queue');
    };

    const getSelectedSlot = (slots, root) => {
        const selectedId = parseInt($(root).find('input[name="labdefenceGridSlot"]:checked').val(), 10);
        return slots.find(s => s.slotid === selectedId) || slots[0];
    };

    const getCommentValue = (root) => {
        return String($(root).find('#labdefenceGridComment').val() || '');
    };

    const updateSaveButton = (modal, cfg, selection) => {
        const root = modal.getRoot();
        const saveBtn = root.find('[data-action="save"]');
        if (!selection || !selection.action || selection.disabled) {
            saveBtn.prop('disabled', true);
            return;
        }
        if (selectionNeedsMentor(selection) && !getMentorValue(root)) {
            saveBtn.prop('disabled', true);
            return;
        }
        if (selectionNeedsLab(cfg, selection) && !getLabValue(root)) {
            saveBtn.prop('disabled', true);
            return;
        }
        saveBtn.prop('disabled', false);
        if (selection.actionlabel) {
            saveBtn.text(selection.actionlabel);
        }
    };

    const updateMentorUi = (modal, selection, strings) => {
        const root = modal.getRoot();
        const $c = root.find('.labdefence-grid-modal-mentor');
        if (!$c.length || !selection) {
            return;
        }

        const mentors = selection.mentors || [];
        if (mentors.length <= 1) {
            $c.hide().empty();
            return;
        }

        $c.empty();
        $('<label>', {
            for: 'labdefenceGridMentorSelect',
            class: 'font-weight-bold mb-1'
        }).text(strings.mentorlabel || '').appendTo($c);
        const $select = $('<select>', {
            id: 'labdefenceGridMentorSelect',
            class: 'custom-select'
        }).appendTo($c);
        $('<option>', {value: 0}).text(strings.mentorplaceholder || '').appendTo($select);

        // Auto-preselect if only one mentor is free.
        let autoselect = 0;
        if (!selection.ismine && !selection.selectedmentor) {
            const free = mentors.filter(m => !(String(m.busy) === '1' || m.busy === 1 || m.busy === true));
            if (free.length === 1) {
                autoselect = parseInt(free[0].id, 10) || 0;
            }
        }

        mentors.forEach((m) => {
            const mid = parseInt(m.id, 10);
            const busy = String(m.busy) === '1' || m.busy === 1 || m.busy === true;
            const text = (m.name || ('#' + mid)) + (busy ? ' (' + (strings.busy || '') + ')' : '');
            $('<option>', {
                value: mid,
                selected: (selection.selectedmentor && mid === selection.selectedmentor) ||
                    (autoselect && mid === autoselect),
                disabled: !selection.ismine && busy
            }).text(text).appendTo($select);
        });

        $c.show();
        if (selection.ismine) {
            // Keep the persisted mentor visible but immutable during unregister/reregister flow.
            $select.prop('disabled', true);
        }
    };

    const updateCommentUi = (modal, selection) => {
        const root = modal.getRoot();
        const $ta = root.find('#labdefenceGridComment');
        const $btn = root.find('.labdefence-grid-savecomment');
        if (!$ta.length) {
            return;
        }
        $ta.val(selection && selection.comment ? selection.comment : '');

        // Only show explicit "Save comment" button for already booked slots.
        if (selection && selection.ismine) {
            $btn.show();
        } else {
            $btn.hide();
        }
    };

    const updateDetailsUi = (modal, selection, strings) => {
        const root = modal.getRoot();
        const $d = root.find('.labdefence-grid-modal-details');
        if (!$d.length || !selection) {
            return;
        }
        $d.empty();

        // Use DOM APIs rather than HTML string interpolation for user/configuration values.
        if (selection.slotcomment) {
            const $wrap = $('<div>', {class: 'mb-2 labdefence-grid-slotcomment'}).appendTo($d);
            $('<div>', {class: 'font-weight-bold mb-1'}).text(strings.slotcommentlabel || '').appendTo($wrap);
            $('<div>', {class: 'text-muted'}).css('white-space', 'pre-line').text(selection.slotcomment).appendTo($wrap);
        }

        if (selection.locationlink) {
            const $wrap = $('<div>', {class: 'mb-2'}).appendTo($d);
            $('<a>', {target: '_blank', rel: 'noopener noreferrer'})
                .attr('href', selection.locationlink)
                .text(selection.location || selection.locationlink)
                .appendTo($wrap);
        } else if (selection.location) {
            $('<div>', {class: 'mb-2'}).text(selection.location).appendTo($d);
        }

        if (selection.participants) {
            $('<div>', {class: 'font-weight-bold mb-1'}).text(selection.participants).appendTo($d);
        }
        if (selection.participantcomments) {
            $('<div>', {class: 'text-muted'}).text(selection.participantcomments).appendTo($d);
        }
        if (selection.transferurl) {
            const $wrap = $('<div>', {class: 'mt-3'}).appendTo($d);
            $('<a>', {class: 'btn btn-primary'})
                .attr('href', selection.transferurl)
                .text(strings.transfer || '')
                .appendTo($wrap);
        }
    };

    const initWeekSelect = () => {
        $(document).on('change', 'select.labdefence-grid-weekselect', function() {
            const base = $(this).data('baseurl');
            const weekstart = $(this).val();
            if (!base || !weekstart) {
                return;
            }
            const joiner = base.indexOf('?') === -1 ? '?' : '&';
            window.location.href = base + joiner + 'weekstart=' + encodeURIComponent(weekstart);
        });
    };

    const initMentorSelect = () => {
        $(document).on('change', 'select.labdefence-grid-mentorselect', function() {
            const base = $(this).data('baseurl');
            const mentor = $(this).val();
            if (!base) {
                return;
            }
            const joiner = base.indexOf('?') === -1 ? '?' : '&';
            window.location.href = base + joiner + 'mentor=' + encodeURIComponent(mentor || 0);
        });
    };

    const initBookingModal = (cfg) => {
        // Click on a compact slot card (preselect that slot).
        $(document).on('click', '.labdefence-grid-slot[data-slotid]', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $slot = $(this);
            const $cell = $slot.closest('td.labdefence-grid-cell');
            const slots = collectSlotsForCell($cell);
            if (!slots.length) {
                return;
            }
            openModal(cfg, slots, parseInt($slot.data('slotid'), 10));
        });

        // Click on a cell background (no preselect).
        $(document).on('click', 'td.labdefence-grid-cell.labdefence-grid-cell-clickable', function(e) {
            if ($(e.target).closest('.labdefence-grid-slot[data-slotid]').length) {
                return;
            }
            const $cell = $(this);
            const slots = collectSlotsForCell($cell);
            if (!slots.length) {
                return;
            }
            openModal(cfg, slots, null);
        });
    };

    const openModal = (cfg, slots, preselectId) => {
        // Fetch strings (async) and then open the modal.
        Str.get_strings([
            {key: 'grid_modal_title', component: 'labdefence'},
            {key: 'grid_modal_choose', component: 'labdefence'},
            {key: 'grid_modal_slotcomment_label', component: 'labdefence'},
            {key: 'grid_modal_comment_label', component: 'labdefence'},
            {key: 'grid_modal_comment_placeholder', component: 'labdefence'},
            {key: 'grid_modal_savecomment', component: 'labdefence'},
            {key: 'labitem', component: 'labdefence'},
            {key: 'labselectplaceholder', component: 'labdefence'},
            {key: 'labitemgrademax', component: 'labdefence'},
            {key: 'labconfigurefirst', component: 'labdefence'},
            {key: 'grid_mentor', component: 'labdefence'},
            {key: 'grid_mentor_choose', component: 'labdefence'},
            {key: 'layout_status_busy', component: 'labdefence'},
            {key: 'btn_transfer', component: 'labdefence'},
            {key: 'labreschedulepreserves', component: 'labdefence'}
        ]).then(function(strings) {
            const title = strings[0];
            const choose = strings[1];
            const slotCommentLabel = strings[2];
            const stringsObj = {
                slotcommentlabel: slotCommentLabel,
                commentlabel: strings[3],
                commentplaceholder: strings[4],
                savecomment: strings[5],
                lablabel: strings[6],
                labplaceholder: strings[7],
                maxlabel: strings[8],
                labconfigurefirst: strings[9],
                mentorlabel: strings[10],
                mentorplaceholder: strings[11],
                busy: strings[12],
                transfer: strings[13],
                labpreserved: strings[14]
            };

            const hasAction = slots.some(s => !!s.action && !s.disabled);
            const showComment = slots.some(s => !!s.action) || slots.some(s => !!s.ismine);

            const bodyHtml = buildOptionsHtml(slots, preselectId, stringsObj, showComment);

            const ModalClass = hasAction ? ModalSaveCancel : ModalCancel;
            return ModalClass.create({
                title: title,
                body: bodyHtml,
                large: true
            }).then(function(modal) {
                const root = modal.getRoot();
                root.find('.labdefence-grid-modal-hint').text(choose);

                // Initial button state.
                const selection0 = getSelectedSlot(slots, root);
                selection0.slotcommentlabel = stringsObj.slotcommentlabel;
                updateLabUi(modal, cfg, selection0, stringsObj);
                updateSaveButton(modal, cfg, selection0);
                updateMentorUi(modal, selection0, stringsObj);
                updateCommentUi(modal, selection0);
                updateDetailsUi(modal, selection0, stringsObj);

                // Save comment button.
                root.on('click', '.labdefence-grid-savecomment', function(e) {
                    e.preventDefault();
                    const selection = getSelectedSlot(slots, root);
                    if (!selection || !selection.ismine) {
                        return;
                    }
                    submitAction(cfg, {
                        slotid: selection.slotid,
                        action: 'comment',
                        comment: getCommentValue(root)
                    });
                });

                // Update on radio change.
                root.on('change', 'input[name="labdefenceGridSlot"]', function() {
                    const sel = getSelectedSlot(slots, root);
                    sel.slotcommentlabel = stringsObj.slotcommentlabel;
                    updateLabUi(modal, cfg, sel, stringsObj);
                    updateSaveButton(modal, cfg, sel);
                    updateMentorUi(modal, sel, stringsObj);
                    updateCommentUi(modal, sel);
                    updateDetailsUi(modal, sel, stringsObj);
                });

                // Update on mentor change.
                root.on('change', '#labdefenceGridMentorSelect', function() {
                    const sel = getSelectedSlot(slots, root);
                    updateSaveButton(modal, cfg, sel);
                });

                root.on('change', '#labdefenceGridLabSelect', function() {
                    const sel = getSelectedSlot(slots, root);
                    updateSaveButton(modal, cfg, sel);
                });

                root.on(ModalEvents.save, function() {
                    const selection = getSelectedSlot(slots, root);
                    if (!selection || !selection.action || selection.disabled) {
                        return;
                    }
                    submitAction(cfg, {
                        slotid: selection.slotid,
                        action: selection.action,
                        teacherapplicantid: selectionNeedsMentor(selection) ? getMentorValue(root) : null,
                        labitemid: selectionNeedsLab(cfg, selection) ? getLabValue(root) : null,
                        comment: getCommentValue(root)
                    });
                });

                modal.show();
                return modal;
            });
        }).catch(function() {
            // If something goes wrong, do nothing (fallback buttons still work without the modal).
        });
    };

    return {
        init: function(cfg) {
            cfg = cfg || {};
            initWeekSelect();
            initMentorSelect();
            initBookingModal(cfg);
        }
    };
});
