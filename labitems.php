<?php
// This file is part of Moodle - http://moodle.org/.

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/constants.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/labitem_form.php');

use mod_labdefence\local\labitem_manager;
use mod_labdefence\local\labvariant_manager;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$labitemid = optional_param('labitemid', 0, PARAM_INT);

[$cm, $course, $labdefence, $context] = labdefence_get_course_module_data($id, null);
require_login($course, false, $cm);
require_capability('mod/labdefence:managelabitems', $context);
require_capability('mod/labdefence:viewalltrainerlanes', $context);

$url = new moodle_url('/mod/labdefence/labitems.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(format_string($labdefence->name) . ': ' . get_string('labitems', 'labdefence'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('labitems', 'labdefence'), $url);

if (in_array($action, ['enable', 'disable', 'delete'], true)) {
    if (!data_submitted()) {
        throw new moodle_exception('invalidrequest');
    }
    require_sesskey();
    if (!$labitemid) {
        throw new moodle_exception('invalidparameter');
    }
    if ($action === 'enable') {
        labitem_manager::enable((int)$labdefence->id, $labitemid);
        redirect($url, get_string('labitemupdated', 'labdefence'));
    } else if ($action === 'disable') {
        labitem_manager::disable((int)$labdefence->id, $labitemid);
        redirect($url, get_string('labitemupdated', 'labdefence'));
    } else {
        $deleted = labitem_manager::delete_if_unused((int)$labdefence->id, $labitemid);
        redirect($url, get_string($deleted ? 'labitemdeleted' : 'labitemdisabledinstead', 'labdefence'));
    }
}

$editing = null;
if ($action === 'edit' && $labitemid) {
    $editing = labitem_manager::get((int)$labdefence->id, $labitemid);
}
$assignmentoptions = [];
$modinfo = get_fast_modinfo($course);
foreach ($modinfo->get_instances_of('assign') as $assigncm) {
    if (!$assigncm->deletioninprogress) {
        $assignmentoptions[(int)$assigncm->id] = format_string($assigncm->name);
    }
}
$selectedassignments = [];
if ($editing) {
    $selectedassignments = labvariant_manager::get_assignment_ids((int)$editing->id, true);
    if (!$selectedassignments && !empty($editing->assignmentcmid)) {
        $selectedassignments = [(int)$editing->assignmentcmid];
    }
}
$form = new labdefence_labitem_form(null, [
    'cmid' => (int)$cm->id,
    'labitemid' => $editing ? (int)$editing->id : 0,
    'sortorder' => $editing ? (int)$editing->sortorder : count(labitem_manager::get_all((int)$labdefence->id, false)),
    'assignments' => $assignmentoptions,
]);
if ($editing) {
    $editing->assignmentcmids = $selectedassignments;
    $form->set_data($editing);
}
if ($form->is_cancelled()) {
    redirect($url);
} else if ($data = $form->get_data()) {
    try {
        if (!empty($data->labitemid)) {
            labitem_manager::update((int)$labdefence->id, (int)$data->labitemid, (string)$data->shortname,
                (string)$data->name, (float)$data->grademax, (int)$data->sortorder, !empty($data->enabled),
                null, (int)$data->reportreadiness, (array)($data->assignmentcmids ?? []));
            $message = get_string('labitemupdated', 'labdefence');
        } else {
            labitem_manager::create((int)$labdefence->id, (string)$data->shortname, (string)$data->name,
                (float)$data->grademax, (int)$data->sortorder,
                null, (int)$data->reportreadiness, (array)($data->assignmentcmids ?? []));
            $message = get_string('labitemcreated', 'labdefence');
        }
        redirect($url, $message);
    } catch (dml_write_exception $e) {
        throw new moodle_exception('error', 'core', '', null, $e->getMessage());
    }
}

$items = labitem_manager::get_all((int)$labdefence->id, false);
$counts = [];
if ($items) {
    $ids = array_map(static fn($x) => (int)$x->id, $items);
    [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
    $sql = "SELECT li.id,
                   (SELECT COUNT(1) FROM {labdefence_slot_appointments} a WHERE a.labitemid = li.id) AS bookings,
                   (SELECT COUNT(1) FROM {labdefence_slot_appointments} a2
                     WHERE a2.labitemid = li.id AND a2.grade IS NOT NULL) AS grades
              FROM {labdefence_labitems} li
             WHERE li.id $insql";
    foreach ($DB->get_records_sql($sql, $params) as $row) {
        $counts[(int)$row->id] = $row;
    }
}

echo $OUTPUT->header();
echo html_writer::start_div('labdefence-labdefence labdefence-labdefence--coordinator labdefence-labitems-page');
echo labdefence_labdefence_primary_nav((int)$cm->id, 'labs', $context);
echo html_writer::start_div('labdefence-admin-page-head');
echo html_writer::start_div('labdefence-admin-page-head-copy');
echo html_writer::tag('h2',
    $OUTPUT->pix_icon('i/grades', '') . html_writer::span(get_string('labitems', 'labdefence')),
    ['class' => 'labdefence-admin-page-title']);
echo html_writer::div(get_string('labitemspageintro', 'labdefence'), 'labdefence-admin-page-intro');
echo html_writer::end_div();
echo html_writer::end_div();

if ($items) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable labdefence-labitems-table';
    $table->head = [
        get_string('labitemshortname', 'labdefence'),
        get_string('labitemname', 'labdefence'),
        get_string('labitemgrademax', 'labdefence'),
        get_string('labassignment', 'labdefence'),
        get_string('labreportreadiness', 'labdefence'),
        get_string('labitemitemnumber', 'labdefence'),
        get_string('labitemsortorder', 'labdefence'),
        get_string('labbookingscount', 'labdefence'),
        get_string('labgradescount', 'labdefence'),
        get_string('actions'),
    ];
    foreach ($items as $item) {
        $actions = [];
        $actions[] = html_writer::link(
            new moodle_url($url, ['action' => 'edit', 'labitemid' => $item->id]),
            $OUTPUT->pix_icon('t/edit', '') . s(get_string('edit')),
            ['class' => 'labdefence-admin-action']
        );
        $toggleaction = $item->enabled ? 'disable' : 'enable';
        foreach ([
            [$toggleaction, get_string($item->enabled ? 'labdisable' : 'labenable', 'labdefence')],
            ['delete', get_string('labdelete', 'labdefence')],
        ] as [$postaction, $postlabel]) {
            $posticon = $postaction === 'delete' ? 't/delete' : ($postaction === 'disable' ? 't/hide' : 't/show');
            $post = html_writer::start_tag('form', [
                'method' => 'post',
                'action' => $url->out(false),
                'class' => 'd-inline',
            ]);
            foreach ([
                'id' => (int)$cm->id,
                'action' => $postaction,
                'labitemid' => (int)$item->id,
                'sesskey' => sesskey(),
            ] as $fieldname => $fieldvalue) {
                $post .= html_writer::empty_tag('input', [
                    'type' => 'hidden', 'name' => $fieldname, 'value' => $fieldvalue,
                ]);
            }
            $post .= html_writer::tag('button', $OUTPUT->pix_icon($posticon, '') . s($postlabel), [
                'type' => 'submit',
                'class' => 'labdefence-admin-action' . ($postaction === 'delete' ? ' is-danger' : ''),
            ]);
            $post .= html_writer::end_tag('form');
            $actions[] = $post;
        }
        $c = $counts[(int)$item->id] ?? (object)['bookings' => 0, 'grades' => 0];
        $name = format_string($item->name);
        if (!$item->enabled) {
            $name = html_writer::tag('span', $name, ['class' => 'text-muted']);
        }
        $variantlabels = [];
        $archivedvariantlabels = [];
        foreach (labvariant_manager::get_all((int)$item->id, false) as $variant) {
            $label = format_string((string)$variant->shortname);
            if (empty($variant->enabled)) {
                $archivedvariantlabels[] = $label . ' ' . get_string('labvariantdisabledsuffix', 'labdefence');
            } else {
                $variantlabels[] = $label;
            }
        }
        if (!empty($item->assignmentcmid)) {
            // A current legacy single Assignment takes precedence over archived
            // multi-level history after a coordinator collapses the lab back to
            // one report.
            $assignmentlabel = isset($assignmentoptions[(int)$item->assignmentcmid])
                ? $assignmentoptions[(int)$item->assignmentcmid] : get_string('labassignmentnone', 'labdefence');
            if ($archivedvariantlabels) {
                $assignmentlabel .= ' · ' . implode(' · ', $archivedvariantlabels);
            }
        } else if ($variantlabels || $archivedvariantlabels) {
            $assignmentlabel = implode(' · ', array_merge($variantlabels, $archivedvariantlabels));
        } else {
            $assignmentlabel = get_string('labassignmentnone', 'labdefence');
        }
        $readinesslabel = get_string('labreportreadiness' . ((int)($item->reportreadiness ?? 0) === 2
            ? 'graded' : ((int)($item->reportreadiness ?? 0) === 1 ? 'submitted' : 'none')), 'labdefence');
        $table->data[] = [
            s($item->shortname), $name, format_float($item->grademax, 5, true, true),
            s($assignmentlabel), $readinesslabel,
            (int)$item->itemnumber, (int)$item->sortorder, (int)$c->bookings, (int)$c->grades,
            implode(' · ', $actions),
        ];
    }
    echo html_writer::div(html_writer::table($table), 'labdefence-admin-card labdefence-admin-table-card');
}

echo html_writer::start_div('labdefence-admin-card labdefence-admin-form-card');
echo html_writer::tag('h3',
    $OUTPUT->pix_icon($editing ? 't/edit' : 't/add', '')
        . html_writer::span($editing ? get_string('labedit', 'labdefence') : get_string('labadd', 'labdefence')),
    ['class' => 'labdefence-admin-section-title']);
$form->display();
echo html_writer::end_div();
echo html_writer::end_div();
echo $OUTPUT->footer();
