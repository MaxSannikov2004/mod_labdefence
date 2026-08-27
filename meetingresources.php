<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/constants.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/meetingresource_form.php');

use mod_labdefence\local\schedule\meeting_resource_service;

$cmid = required_param('id', PARAM_INT);
$resourceid = optional_param('resourceid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$cm = get_coursemodule_from_id('labdefence', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$labdefence = $DB->get_record('labdefence', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cmid);
require_login($course, true, $cm);
require_capability('mod/labdefence:managemeetingresources', $context);

$PAGE->set_url(new moodle_url('/mod/labdefence/meetingresources.php', ['id' => $cmid]));
$PAGE->set_context($context);
$PAGE->set_title(format_string($labdefence->name) . ': ' . get_string('meetingresources', 'labdefence'));
$PAGE->set_heading(format_string($course->fullname));
$canmanageshared = has_capability('mod/labdefence:viewalltrainerlanes', $context);

if ($action === 'disable' && $resourceid) {
    if (!data_submitted()) {
        throw new moodle_exception('invalidrequest');
    }
    require_sesskey();
    meeting_resource_service::disable($labdefence, $context, (int)$USER->id, $resourceid);
    redirect(new moodle_url('/mod/labdefence/meetingresources.php', ['id' => $cmid]));
}

$form = new labdefence_meetingresource_form(null, ['cmid' => $cmid, 'resourceid' => $resourceid,
    'canmanageshared' => $canmanageshared]);
if ($resourceid) {
    $resource = meeting_resource_service::get_for_labdefence($resourceid, $labdefence, (int)$USER->id, false);
    $resource->resourceid = $resource->id;
    $resource->resourcekind = meeting_resource_service::kind_for_resource($resource) ?? '';
    $resource->id = $cmid;
    $form->set_data($resource);
}
if ($form->is_cancelled()) {
    redirect(new moodle_url('/mod/labdefence/meetingresources.php', ['id' => $cmid]));
}
if ($data = $form->get_data()) {
    $payload = [
        'id' => (int)$data->resourceid,
        'name' => (string)$data->name,
        'scope' => (string)$data->scope,
        'resourcekind' => (string)$data->resourcekind,
        'locationtext' => (string)$data->locationtext,
        'url' => (string)$data->url,
        'isdefault' => !empty($data->isdefault),
        'enabled' => !empty($data->enabled),
    ];
    meeting_resource_service::save($labdefence, $context, (int)$USER->id, $payload);
    redirect(new moodle_url('/mod/labdefence/meetingresources.php', ['id' => $cmid]),
        get_string('meetingresourcesaved', 'labdefence'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo html_writer::start_div('labdefence-labdefence labdefence-labdefence--coordinator labdefence-meetingresources-page');
echo labdefence_labdefence_primary_nav((int)$cm->id, 'resources', $context);
echo html_writer::start_div('labdefence-admin-page-head');
echo html_writer::start_div('labdefence-admin-page-head-copy');
echo html_writer::tag('h2',
    $OUTPUT->pix_icon('i/settings', '') . html_writer::span(get_string('meetingresources', 'labdefence')),
    ['class' => 'labdefence-admin-page-title']);
echo html_writer::div(get_string('meetingresourcespageintro', 'labdefence'), 'labdefence-admin-page-intro');
echo html_writer::end_div();
echo html_writer::link(
    new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'builder']),
    $OUTPUT->pix_icon('i/calendar', '') . s(get_string('schedulebuilder', 'labdefence')),
    ['class' => 'labdefence-lab-button labdefence-lab-button--secondary labdefence-admin-page-action']
);
echo html_writer::end_div();

$resources = meeting_resource_service::get_available($labdefence, (int)$USER->id, false);
if ($resources) {
    echo html_writer::start_div('labdefence-resource-grid');
    foreach ($resources as $resource) {
        $kind = meeting_resource_service::kind_for_resource($resource);
        $kindlabel = $kind === 'room'
            ? get_string('meetingresourcekindroom', 'labdefence')
            : get_string('meetingresourcekindonline', 'labdefence');
        $canedit = ($resource->scope === 'user' && (int)$resource->owneruserid === (int)$USER->id)
            || ($resource->scope !== 'user' && $canmanageshared);
        $badges = html_writer::span(s($kindlabel), 'labdefence-lab-badge labdefence-lab-badge--info');
        if (!empty($resource->isdefault)) {
            $badges .= html_writer::span(get_string('meetingresourcedefaultshort', 'labdefence'),
                'labdefence-lab-badge labdefence-lab-badge--success');
        }
        if (empty($resource->enabled)) {
            $badges .= html_writer::span(get_string('meetingresourcedisabledshort', 'labdefence'),
                'labdefence-lab-badge labdefence-lab-badge--neutral');
        }
        $meta = html_writer::div(s(get_string('meetingresourcescope' . $resource->scope, 'labdefence')),
            'labdefence-resource-card-meta');
        if ($kind === 'room') {
            $meta .= html_writer::div(s($resource->locationtext), 'labdefence-resource-card-location');
        } else if ($resource->url) {
            $meta .= html_writer::div(html_writer::link($resource->url, s($resource->url), [
                'target' => '_blank', 'rel' => 'noopener', 'class' => 'labdefence-resource-card-link',
            ]), 'labdefence-resource-card-location');
        }
        $actions = '';
        if ($canedit) {
            $actions .= html_writer::link(new moodle_url('/mod/labdefence/meetingresources.php', [
                'id' => $cmid, 'resourceid' => (int)$resource->id,
            ]), $OUTPUT->pix_icon('t/edit', '') . s(get_string('meetingresourceedit', 'labdefence')),
                ['class' => 'labdefence-admin-action']);
            if (!empty($resource->enabled)) {
                $disable = html_writer::start_tag('form', [
                    'method' => 'post', 'action' => (new moodle_url('/mod/labdefence/meetingresources.php'))->out(false),
                    'class' => 'd-inline',
                ]);
                foreach ([
                    'id' => $cmid,
                    'resourceid' => (int)$resource->id,
                    'action' => 'disable',
                    'sesskey' => sesskey(),
                ] as $fieldname => $fieldvalue) {
                    $disable .= html_writer::empty_tag('input', [
                        'type' => 'hidden', 'name' => $fieldname, 'value' => $fieldvalue,
                    ]);
                }
                $disable .= html_writer::tag('button',
                    $OUTPUT->pix_icon('t/hide', '') . s(get_string('meetingresourcedisable', 'labdefence')), [
                    'type' => 'submit', 'class' => 'labdefence-admin-action is-danger',
                ]);
                $disable .= html_writer::end_tag('form');
                $actions .= $disable;
            }
        }
        $body = html_writer::div(
            html_writer::tag('h3', s($resource->name), ['class' => 'labdefence-resource-card-title']) . $badges,
            'labdefence-resource-card-head'
        ) . $meta;
        if ($actions !== '') {
            $body .= html_writer::div($actions, 'labdefence-resource-card-actions');
        }
        echo html_writer::div($body, 'labdefence-resource-card');
    }
    echo html_writer::end_div();
} else {
    echo html_writer::div(get_string('meetingresourcesempty', 'labdefence'), 'labdefence-lab-empty mb-4');
}

$legacy = meeting_resource_service::get_legacy_unsupported($labdefence, (int)$USER->id);
if ($legacy) {
    echo html_writer::start_div('labdefence-legacy-resource-notice');
    echo html_writer::tag('h3', get_string('meetingresourcelegacytitle', 'labdefence'), [
        'class' => 'labdefence-lab-section-title',
    ]);
    echo html_writer::div(get_string('meetingresourcelegacyhelp', 'labdefence'), 'labdefence-lab-help');
    echo html_writer::start_tag('ul', ['class' => 'labdefence-legacy-resource-list']);
    foreach ($legacy as $resource) {
        $label = format_string($resource->name) . ' · ' . s($resource->type . '/' . $resource->provider);
        echo html_writer::tag('li', $label);
    }
    echo html_writer::end_tag('ul');
    echo html_writer::end_div();
}

echo html_writer::start_div('labdefence-resource-editor labdefence-admin-form-card');
echo html_writer::tag('h3',
    $OUTPUT->pix_icon($resourceid ? 't/edit' : 't/add', '')
        . html_writer::span($resourceid ? get_string('meetingresourceedit', 'labdefence')
            : get_string('meetingresourceadd', 'labdefence')),
    ['class' => 'labdefence-admin-section-title']);
$form->display();
echo html_writer::end_div();
echo html_writer::end_div();
echo $OUTPUT->footer();
