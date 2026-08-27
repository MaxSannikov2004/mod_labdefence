<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/
//
// It is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// It is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Russian language strings for mod_labdefence.
 *
 * Only strings added/needed for the grid layout are provided here.
 * Moodle will fall back to the English pack for any missing strings.
 *
 * @package   mod_labdefence
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// --- Student grid layout (weekdays x time slots). ---


// Public product name. The internal Moodle component intentionally remains mod_labdefence
// so existing installations, data, backups and capabilities keep their upgrade path.
$string['pluginname'] = 'Защиты лабораторных';
$string['modulename'] = 'Защиты лабораторных';
$string['modulenameplural'] = 'Защиты лабораторных';
$string['modulename_summary'] = 'Расписание, запись и оценивание защит с поддержкой лабораторных, уровней отчётов и отдельных элементов журнала оценок.';
$string['modulename_help'] = '<strong>Основные возможности</strong><br>Создание расписания преподавателей, запись студентов или групп Moodle на слоты, места проведения и ссылки, посещаемость и оценки. Режим защит добавляет выбор лабораторной, проверку готовности отчёта, отдельные элементы журнала оценок, дорожки преподавателей и специализированные экраны защит.<br><br><strong>Как использовать</strong><br>Включите режим защит, если одна активность обслуживает несколько лабораторных работ. Для обычной записи на консультации оставьте режим защит выключенным.';
$string['modulename_tip'] = 'Для лабораторных защит включайте «Режим защит лабораторных»; для обычных встреч используйте классический режим.';
$string['labdefence'] = 'Защиты лабораторных';
$string['labdefencecommon'] = 'Настройки защит лабораторных';
$string['labdefencename'] = 'Название активности';
$string['pluginadministration'] = 'Настройки модуля «Защиты лабораторных»';
$string['layout_list'] = 'Список';
$string['layout_grid'] = 'Таблица';
$string['layout_time'] = 'Время';
$string['layout_week'] = 'Неделя {$a->from} – {$a->to}';
$string['grid_modal_slotcomment_label'] = 'Комментарий к встрече';
$string['grid_modal_comment_label'] = 'Комментарий';
$string['grid_modal_comment_placeholder'] = 'Комментарий для преподавателя (необязательно)';
$string['grid_modal_savecomment'] = 'Сохранить комментарий';

$string['message_info_comment_saved'] = 'Комментарий сохранён.';
$string['message_error_comment_save'] = 'Не удалось сохранить комментарий.';
$string['layout_status_free'] = 'Свободно';
$string['layout_status_busy'] = 'Занято';
$string['layout_status_mine'] = 'Моя запись';
$string['grid_prev_week'] = '← Предыдущая неделя';
$string['grid_next_week'] = 'Следующая неделя →';
$string['grid_week'] = 'Неделя:';
$string['grid_mentor'] = 'Ментор:';
$string['grid_mentor_all'] = 'Все менторы';
$string['grid_nextmeeting'] = 'Ближайшая встреча:';
$string['grid_nomentslots'] = 'Нет слотов для выбранного ментора.';
$string['grid_modal_title'] = 'Запись на слот';
$string['grid_modal_choose'] = 'Выберите преподавателя/слот и подтвердите действие.';
$string['layout_legend_free'] = 'Свободно';
$string['layout_legend_busy'] = 'Занято';
$string['layout_legend_mine'] = 'Моя запись';
$string['layout_legend_empty'] = 'Слота нет';

// Добавлено для index.php.
$string['nolabdefences'] = 'Активности «Защиты лабораторных» не найдены.';

// --- Уведомления / сообщения (подсказка в настройках сайта). ---
// --- Дополнения для менторинга / grid (2026) ---

$string['cfg_restrictmentorsbygroup'] = 'Ограничить менторов по группам';
$string['cfg_restrictmentorsbygroup_desc'] = 'Если включено — студент видит и может записаться только к тем менторам, которые состоят с ним в одной группе Moodle (в рамках группировки активности, если задана).';

$string['cfg_forcedeadline'] = 'Фиксированный дедлайн записи';
$string['cfg_forcedeadline_desc'] = 'Если задано — запись закрывается за указанное время до начала слота (глобально). «Выключено» — использовать настройку в самой активности.';
$string['cfg_forcedeadline_off'] = 'Выключено (использовать настройку активности)';

$string['grid_nomentors_assigned'] = 'Вам пока не назначен ментор для этой активности. Обратитесь к администратору курса.';
$string['message_error_mentor_not_allowed'] = 'Вы не можете записаться к этому ментору.';
$string['message_error_mentor_required'] = 'Выберите ментора для этого временного интервала.';
$string['invalidslot'] = 'Выбранный временной интервал не принадлежит этой активности.';
$string['invalidappointment'] = 'Выбранная запись не принадлежит этой активности.';
$string['invalidassignmenttarget'] = 'Выбранный участник или группа недоступны в этой активности.';

$string['ambiguousgroupmembership'] = 'Для записи или изменения групповой записи необходимо состоять ровно в одной группе выбранного grouping.';
$string['grouprepresentativeonly'] = 'Изменять эту запись или очередь может любой активный участник этой Moodle-группы.';
$string['groupbookingfailed'] = 'Групповую запись не удалось завершить. Изменения не сохранены.';

// r13 write-boundary registration diagnostics.
$string['message_error_group_members_missing'] = 'В группе нет активных участников курса с правом записи в эту активность.';
$string['message_error_already_booked'] = 'Эта группа уже записана на данный временной интервал.';
$string['message_error_slot_taken_by_other_group'] = 'Этот временной интервал уже занят другой группой курса.';
$string['message_error_booking_limit_reached'] = 'Достигнуто максимальное количество записей для участника или группы.';
$string['message_error_daily_limit_reached'] = 'Достигнут дневной лимит записей для участника или группы.';
$string['message_error_mentor_full'] = 'У выбранного ментора больше нет свободных мест в этом интервале.';

$string['btn_transfer'] = 'Перенести';
$string['btn_reschedule_slot'] = 'Сдвинуть время';
$string['reschedule_slot'] = 'Сдвинуть время слота';
$string['reschedule_starttime'] = 'Новое время начала';
$string['reschedule_submit'] = 'Сохранить новое время';
$string['reschedule_success'] = 'Время слота обновлено.';
$string['reschedule_note'] = 'Существующие записи, групповые бронирования, выбранные менторы и комментарии сохранятся. Связанные события календаря будут пересобраны на новое время.';

$string['slotimport'] = 'Импорт слотов из CSV';
$string['slotimport_btn'] = 'Импорт CSV';
$string['slotimport_file'] = 'CSV-файл';
$string['slotimport_help'] = 'Загрузите CSV/TXT, где одна строка — один слот. Обязательные колонки: mentor_email, date, start, end. Дополнительные: mentor_name, title, meeting_url, location, maxparticipants, visible, comments. Также принимаются русские заголовки: «почта мудл», «дата», «начало», «конец», «линк».';
$string['slotimport_previewonly'] = 'Только проверить; не создавать слоты';
$string['slotimport_defaulttitle'] = 'Название по умолчанию';
$string['slotimport_defaulttitle_value'] = 'Онлайн-консультация';
$string['slotimport_defaultmaxparticipants'] = 'Максимум участников по умолчанию';
$string['slotimport_skipexisting'] = 'Пропускать уже существующие слоты с тем же куратором, датой и временем';
$string['slotimport_submit'] = 'Проверить / импортировать';
$string['slotimport_error_empty'] = 'Загруженный файл пустой.';
$string['slotimport_error_noemail'] = 'Не указан email куратора.';
$string['slotimport_error_baddate'] = 'Некорректная дата: {$a}';
$string['slotimport_error_badtime'] = 'Некорректный временной интервал.';
$string['slotimport_error_usernotfound'] = 'Пользователь Moodle не найден по email: {$a}';
$string['slotimport_error_noleadslots'] = 'У пользователя {$a} нет права вести слоты активности.';
$string['slotimport_line'] = 'Строка {$a}';
$string['slotimport_warning_duplicate_file'] = 'Строка {$a}: дубликат слота в загруженном файле, строка пропущена при проверке/импорте.';
$string['slotimport_warning_duration'] = 'Строка {$a}: нестандартная длительность слота, проверьте строку.';
$string['slotimport_skipped_existing'] = 'Строка {$a}: такой слот уже существует, пропущено.';
$string['slotimport_created'] = 'Создано слотов: {$a->count}.';
$string['slotimport_preview_notice'] = 'Это только проверка: слоты не созданы. Снимите галочку проверки и загрузите тот же файл ещё раз, чтобы создать валидные строки.';
$string['slotimport_back'] = 'Импортировать другой файл';
$string['slotimport_col_line'] = 'Строка';
$string['slotimport_col_mentor'] = 'Куратор';
$string['slotimport_col_time'] = 'Время';
$string['slotimport_col_url'] = 'Ссылка';
$string['slotimport_col_status'] = 'Статус';
$string['slotimport_status_exists'] = 'Уже существует';
$string['slotimport_status_ready'] = 'Готово к созданию';

$string['slotimport'] = 'Импорт слотов из CSV';
$string['slotimport_btn'] = 'Импорт CSV';
$string['slotimport_file'] = 'CSV-файл';
$string['slotimport_help'] = 'Загрузите CSV/TXT, где одна строка — один слот. Обязательные колонки: mentor_email, date, start, end. Дополнительные: mentor_name, title, meeting_url, location, maxparticipants, visible, comments. Также принимаются русские заголовки: «почта мудл», «дата», «начало», «конец», «линк».';
$string['slotimport_previewonly'] = 'Только проверить; не создавать слоты';
$string['slotimport_defaulttitle'] = 'Название по умолчанию';
$string['slotimport_defaulttitle_value'] = 'Онлайн-консультация';
$string['slotimport_defaultmaxparticipants'] = 'Максимум участников по умолчанию';
$string['slotimport_skipexisting'] = 'Пропускать уже существующие слоты с тем же куратором, датой и временем';
$string['slotimport_submit'] = 'Проверить / импортировать';
$string['slotimport_error_empty'] = 'Загруженный файл пустой.';
$string['slotimport_error_noemail'] = 'Не указан email куратора.';
$string['slotimport_error_baddate'] = 'Некорректная дата: {$a}';
$string['slotimport_error_badtime'] = 'Некорректный временной интервал.';
$string['slotimport_error_usernotfound'] = 'Пользователь Moodle не найден по email: {$a}';
$string['slotimport_error_noleadslots'] = 'У пользователя {$a} нет права вести слоты активности.';
$string['slotimport_line'] = 'Строка {$a}';
$string['slotimport_warning_duplicate_file'] = 'Строка {$a}: дубликат слота в загруженном файле, строка пропущена при проверке/импорте.';
$string['slotimport_warning_duration'] = 'Строка {$a}: нестандартная длительность слота, проверьте строку.';
$string['slotimport_skipped_existing'] = 'Строка {$a}: такой слот уже существует, пропущено.';
$string['slotimport_created'] = 'Создано слотов: {$a->count}.';
$string['slotimport_preview_notice'] = 'Это только проверка: слоты не созданы. Снимите галочку проверки и загрузите тот же файл ещё раз, чтобы создать валидные строки.';
$string['slotimport_back'] = 'Импортировать другой файл';
$string['slotimport_col_line'] = 'Строка';
$string['slotimport_col_mentor'] = 'Куратор';
$string['slotimport_col_time'] = 'Время';
$string['slotimport_col_url'] = 'Ссылка';
$string['slotimport_col_status'] = 'Статус';
$string['slotimport_status_exists'] = 'Уже существует';
$string['slotimport_status_ready'] = 'Готово к созданию';

// Режим защит лабораторных (R23).
$string['labdefencemode'] = 'Режим защит лабораторных';
$string['labdefencemode_help'] = 'Одна активность обслуживает защиты всех лабораторных. При записи студент выбирает лабораторную, а оценка автоматически попадает в отдельный элемент журнала оценок этой лабораторной.';
$string['labdefencemaxactive'] = 'Максимум активных записей на защиту';
$string['labdefencemaxactive_help'] = 'Поле оставлено только для совместимости. В Lab Defence действует правило: одна активная запись или очередь на каждую лабораторную; глобального настраиваемого лимита нет.';
$string['labdefencemaxactiveinvalid'] = 'Поле совместимости фиксировано в 1 и не является настройкой Lab Defence.';
$string['labdefenceteacherpolicy'] = 'К каким преподавателям можно записываться';
$string['labdefenceteacherpolicy_help'] = 'Определяет, каких преподавателей студент видит при записи на защиту. В режиме группы доступны только преподаватели, состоящие со студентом в общей группе Moodle в рамках grouping активности. Правило дополнительно проверяется на сервере.';
$string['labdefenceteacherpolicyall'] = 'К любому преподавателю с доступным временем';
$string['labdefenceteacherpolicygroup'] = 'Только к преподавателям своей группы';
$string['labteacherpolicydenied'] = 'Этот преподаватель недоступен для вашей учебной группы.';
$string['labteacherpolicyempty'] = 'Для вашей группы пока не назначен преподаватель с доступным временем.';
$string['labdefencemodegradedhistory'] = 'Нельзя автоматически включить режим защит: в этой активности уже есть оценённые записи. Сначала явно мигрируйте исторические оценки.';
$string['labitems'] = 'Лабораторные работы';
$string['managelabitems'] = 'Управлять лабораторными';
$string['labitemsmanage'] = 'Настроить лабораторные';
$string['labitem'] = 'Лабораторная работа';
$string['labitemshortname'] = 'Короткое имя';
$string['labitemname'] = 'Название';
$string['labitemgrademax'] = 'Максимальный балл';
$string['labitemsortorder'] = 'Порядок';
$string['labitemenabled'] = 'Активна';
$string['labitemitemnumber'] = 'Номер элемента оценки';
$string['labitemcreated'] = 'Лабораторная создана.';
$string['labitemupdated'] = 'Лабораторная обновлена.';
$string['labitemdisabled'] = 'Эта лабораторная отключена.';
$string['labitemdeleted'] = 'Неиспользованная лабораторная удалена.';
$string['labitemdisabledinstead'] = 'Лабораторная уже использовалась, поэтому вместо удаления она отключена.';
$string['labitemnamerequired'] = 'Укажите короткое имя и название лабораторной.';
$string['labgrademaxinvalid'] = 'Максимальный балл должен быть положительным числом.';
$string['labgrademaxbelowexisting'] = 'Максимальный балл нельзя сделать ниже уже выставленной оценки ({$a}).';
$string['labgradeoutofrange'] = 'Оценка за защиту находится вне допустимого диапазона.';
$string['labitemrequired'] = 'Выберите лабораторную работу.';
$string['labiteminvalid'] = 'Выбранная лабораторная не относится к этой активности или недоступна.';
$string['labalreadygraded'] = 'Эта лабораторная уже оценена. Для повторной защиты преподаватель должен явно открыть её снова.';
$string['labactivebookinglimit'] = 'У вас уже достигнут максимум активных записей или очередей на защиту.';
$string['labgroupintegrityerror'] = 'В логической групповой записи обнаружены разные идентификаторы лабораторной. Автоматическое исправление не выполнялось.';
$string['labgradebookerror'] = 'Не удалось обновить журнал оценок. Локальная оценка защиты не была сохранена.';
$string['labgradebooklocked'] = 'Элемент оценки этой лабораторной заблокирован в журнале. Разблокируйте его перед оцениванием.';
$string['labmaxlabel'] = 'макс. {$a}';
$string['labselectplaceholder'] = 'Выберите лабораторную…';
$string['labconfigurefirst'] = 'Режим защит включён, но активные лабораторные ещё не настроены.';
$string['labmanagementintro'] = 'Номер элемента оценки — стабильный внутренний идентификатор. Переименование и перестановка лабораторной его не меняют.';
$string['labadd'] = 'Добавить лабораторную';
$string['labedit'] = 'Изменить лабораторную';
$string['labdisable'] = 'Отключить лабораторную';
$string['labenable'] = 'Включить лабораторную';
$string['labdelete'] = 'Удалить лабораторную';
$string['labbookingscount'] = 'Записей';
$string['labgradescount'] = 'Оценок';
$string['labsaveandnext'] = 'Сохранить и далее';
$string['labreopen'] = 'Разрешить повторную защиту';
$string['labreopened'] = 'Повторная защита этой лабораторной разрешена.';
$string['labreopenfailed'] = 'Не удалось разрешить повторную защиту для выбранного участника.';
$string['privacy:metadata:labdefence_slot_appointments:labitemid'] = 'Лабораторная, выбранная для этой записи.';
$string['privacy:metadata:labdefence_slot_queues:labitemid'] = 'Лабораторная, выбранная для этой записи в очереди.';
$string['privacy:metadata:labdefence_meeting_resources'] = 'Переиспользуемые места и ссылки встреч модуля.';
$string['privacy:metadata:labdefence_meeting_resources:owneruserid'] = 'Владелец личного ресурса встречи.';
$string['privacy:metadata:labdefence_meeting_resources:name'] = 'Отображаемое имя ресурса.';
$string['privacy:metadata:labdefence_meeting_resources:locationtext'] = 'Текст места встречи.';
$string['privacy:metadata:labdefence_meeting_resources:url'] = 'URL встречи.';
$string['privacy:metadata:labdefence_slot_batches'] = 'Аудит-метаданные массового создания слотов модуля.';
$string['privacy:metadata:labdefence_slot_batches:createdby'] = 'Пользователь, создавший пакет слотов.';
$string['manageschedule'] = 'Управлять визуальным расписанием';
$string['managemeetingresources'] = 'Управлять местами проведения';
$string['grid_mentor_choose'] = 'Выберите ментора…';
$string['schedulemanage'] = 'Расписание';
$string['scheduleweek'] = 'Неделя';
$string['scheduleday'] = 'День × преподаватели';
$string['scheduleagenda'] = 'Список';
$string['scheduleperiodfrom'] = 'Дата начала';
$string['scheduleperiodto'] = 'Дата окончания';
$string['scheduleweekdays'] = 'Дни недели';
$string['scheduletimefrom'] = 'Время с';
$string['scheduletimeto'] = 'Время по';
$string['scheduledurationminutes'] = 'Длительность (минуты)';
$string['schedulegapminutes'] = 'Перерыв (минуты)';
$string['scheduletrainers'] = 'Преподаватели';
$string['scheduleparallelmode'] = 'Как использовать выбранных преподавателей?';
$string['scheduleparallelfixedhelp'] = 'Для каждого выбранного преподавателя будет создана отдельная линия доступного времени.';
$string['schedulemeetingsettings'] = '4. Место проведения';
$string['scheduleparallelpertrainer'] = 'Отдельный параллельный слот на каждого преподавателя';
$string['scheduleparallelpooled'] = 'Один общий слот; студент выбирает преподавателя';
$string['schedulecapacity'] = 'Вместимость одного слота';
$string['schedulemeetingresource'] = 'Место проведения';
$string['schedulemeetingresourceauto'] = 'Автоматически по преподавателю';
$string['schedulebatchname'] = 'Название пакета';
$string['scheduleavailablefromdays'] = 'Открыть запись (дней до слота)';
$string['scheduleavailablefromdays_help'] = '0 — запись доступна сразу. Положительное значение открывает запись за указанное число 24-часовых суток до слота, в соответствии с существующей относительной семантикой активности.';
$string['scheduleexcludedates'] = 'Исключить даты';
$string['scheduleexcludedates_help'] = 'Необязательные даты ISO (YYYY-MM-DD), разделённые запятыми, пробелами или точками с запятой.';
$string['schedulepreview'] = 'Предпросмотр';
$string['schedulecreate'] = 'Создать расписание';
$string['schedulecreatedresult'] = 'Пакет создан: {$a->created} слотов; пропущено {$a->skipped}; предупреждений {$a->warnings}.';
$string['schedulereplayedresult'] = 'Этот request token уже был применён. В существующем пакете {$a->batchid} находится {$a->created} слотов.';
$string['schedulepreviewsummary'] = 'Кандидатов: {$a->total}; создать: {$a->create}; точных дублей: {$a->duplicates}; конфликтов: {$a->conflicts}; предупреждений календаря: {$a->warnings}; прошлое/deadline: {$a->blocked}.';
$string['schedulepreviewproblems'] = 'Проблемы предпросмотра';
$string['schedulepreviewstatuscreate'] = 'Будет создан';
$string['schedulepreviewstatusexactduplicates'] = 'Точный дубль';
$string['schedulepreviewstatusconflicts'] = 'Пересечение у преподавателя';
$string['schedulepreviewstatuspast'] = 'В прошлом';
$string['schedulepreviewstatusdeadline'] = 'Внутри срока запрета записи';
$string['schedulecalendarwarning'] = 'предупреждение внешнего календаря';
$string['scheduleempty'] = 'В этом диапазоне слотов нет.';
$string['scheduletrainer'] = 'Преподаватель';
$string['schedulestatus'] = 'Статус';
$string['scheduleparticipants'] = 'Студент / лабораторная';
$string['scheduleactions'] = 'Действия';
$string['scheduleevaluate'] = 'Оценить';
$string['schedulefree'] = 'Свободно';
$string['schedulebooked'] = 'Занято';
$string['schedulecompleted_graded'] = 'Завершено · оценено';
$string['schedulecompleted_ungraded'] = 'Завершено · без оценки';
$string['scheduleno_show'] = 'Не явился';
$string['scheduleclosed'] = 'Закрыто';
$string['schedulepast_unbooked'] = 'Прошедший · пустой';
$string['schedulequeued'] = 'Очередь';
$string['scheduleweekday1'] = 'Понедельник';
$string['scheduleweekday2'] = 'Вторник';
$string['scheduleweekday3'] = 'Среда';
$string['scheduleweekday4'] = 'Четверг';
$string['scheduleweekday5'] = 'Пятница';
$string['scheduleweekday6'] = 'Суббота';
$string['scheduleweekday7'] = 'Воскресенье';
$string['scheduleperiodinvalid'] = 'Некорректный диапазон дат расписания.';
$string['scheduledurationinvalid'] = 'Некорректная длительность или перерыв.';
$string['schedulenonnegative'] = 'Введите ноль или положительное целое число.';
$string['schedulecapacityinvalid'] = 'Вместимость должна быть не меньше 1.';
$string['scheduletimezoneinvalid'] = 'Некорректная временная зона.';
$string['scheduleruleinvalid'] = 'Некорректно задан день недели или интервал времени.';
$string['schedulerulesrequired'] = 'Нужно задать хотя бы один день/интервал.';
$string['scheduletrainersrequired'] = 'Выберите хотя бы одного преподавателя.';
$string['scheduletrainerinvalid'] = 'Преподаватель {$a} не может вести слоты в этой activity.';
$string['scheduletraineroutsideownership'] = 'Обычный преподаватель может создавать расписание только для себя.';
$string['scheduleparallelmodeinvalid'] = 'Неизвестный режим параллельных слотов.';
$string['scheduleexcludedateinvalid'] = 'Некорректная дата-исключение.';
$string['schedulepooledresourcerequired'] = 'Для общего слота с несколькими преподавателями нужно одно общее место/ссылка.';
$string['schedulebatchtoolarge'] = 'Пакет превысит лимит {$a} материализованных слотов. Уменьшите период или число преподавателей.';
$string['schedulerequesttokeninvalid'] = 'Некорректный request token расписания.';
$string['schedulelockfailed'] = 'Не удалось получить блокировку расписания. Повторите операцию.';
$string['schedulehasconflicts'] = 'В расписании {$a} блокирующих конфликтов преподавателей. Сначала устраните их.';
$string['scheduleconcurrentconflict'] = 'Создание остановлено: конкурентно появился слот {$a}.';
$string['schedulebulknochanges'] = 'Не передано поддерживаемых массовых изменений.';
$string['scheduleprevious'] = 'Назад';
$string['schedulenext'] = 'Вперёд';
$string['scheduletoday'] = 'Сегодня';
$string['meetingresourceadd'] = 'Добавить место проведения';
$string['meetingresourceedit'] = 'Изменить';
$string['meetingresourcedisable'] = 'Отключить';
$string['meetingresourcename'] = 'Название';
$string['meetingresourcescope'] = 'Кому доступно';
$string['meetingresourcescopeuser'] = 'Только мне';
$string['meetingresourcescopecourse'] = 'Всем преподавателям курса';
$string['meetingresourcescopelabdefence'] = 'Только в этой защите';
$string['meetingresourcetype'] = 'Тип';
$string['meetingresourcekind'] = 'Тип места';
$string['meetingresourcekindroom'] = 'Аудитория';
$string['meetingresourcekindkonturtalk'] = 'Онлайн-встреча (устар.)';
$string['meetingresourcekindonline'] = 'Онлайн-встреча';
$string['meetingresourceroomlabel'] = 'Аудитория';
$string['meetingresourcekonturtalkurl'] = 'Ссылка на онлайн-встречу (устар.)';
$string['meetingresourceonlineurl'] = 'Ссылка на онлайн-встречу';
$string['meetingresourcekonturtalkurlrequired'] = 'Для онлайн-ресурса нужна HTTPS-ссылка.';
$string['meetingresourceonlineurlrequired'] = 'Для онлайн-встречи нужна HTTPS-ссылка.';
$string['meetingresourceroomrequired'] = 'Для аудитории нужно указать номер или название аудитории.';
$string['meetingresourceunsupported'] = 'Этот старый тип места больше не поддерживается. Используйте «Аудитория» или «КонтурТолк».';

$string['meetingresourcetypeonline'] = 'КонтурТолк';
$string['meetingresourcetypephysical'] = 'Аудитория';
$string['meetingresourcetypehybrid'] = 'Гибрид';
$string['meetingresourceprovider'] = 'Провайдер';
$string['meetingresourceprovidercustom'] = 'Другая HTTPS-ссылка';
$string['meetingresourceproviderroom'] = 'Аудитория';
$string['meetingresourcedefault'] = 'Использовать по умолчанию для моих слотов';
$string['meetingresourceenabled'] = 'Активно';
$string['meetingresourcesaved'] = 'Место проведения сохранено.';
$string['meetingresourcedisabled'] = 'Это место проведения отключено.';
$string['meetingresourceinvalidscope'] = 'Этот ресурс встречи не относится к текущей области activity.';
$string['meetingresourceinvalid'] = 'Некорректный ресурс. Поддерживаются только «Аудитория» и «КонтурТолк».';
$string['meetingresourcenamerequired'] = 'Укажите название места/ссылки.';
$string['meetingresourcehttpsrequired'] = 'Новые ссылки встреч должны использовать HTTPS.';
$string['meetingresourceurlrequired'] = 'Для онлайн-ресурса нужна ссылка.';
$string['meetingresourcelocationrequired'] = 'Для физического ресурса нужно указать место.';
$string['meetingresourcesharedforbidden'] = 'Общие course/activity ресурсы может создавать только координатор.';
$string['labdefence:managelabitems'] = 'Управлять лабораторными работами';
$string['labdefence:manageschedule'] = 'Управлять визуальным расписанием';
$string['labdefence:managemeetingresources'] = 'Управлять местами проведения';
$string['labdefence:bulkeditslots'] = 'Массово изменять слоты активности';
$string['labdefence:viewalltrainerlanes'] = 'Видеть и управлять дорожками всех преподавателей';
$string['labdefencemodedisabled'] = 'Режим защит лабораторных не включён для этой активности.';
$string['schedulebuilder'] = 'Визуальный конструктор расписания';
$string['scheduleguidedtitle'] = 'Создать расписание защит';
$string['scheduleguidedintro'] = 'Четыре шага: выберите период, отметьте время одной недели, назначьте преподавателей и проверьте результат перед созданием.';
$string['scheduleguidedperiodtitle'] = '1. Когда действует расписание?';
$string['scheduleguidedperiodhint'] = 'Недельный шаблон будет повторяться только внутри выбранного диапазона дат. Обе даты включаются в период.';
$string['scheduleguidedperiodsummary'] = 'Слоты будут создаваться с {$a->from} по {$a->to} включительно.';
$string['scheduleguidedquickperiod'] = 'Быстрый период';
$string['scheduleguidedweeks1'] = '1 неделя';
$string['scheduleguidedweeks4'] = '4 недели';
$string['scheduleguidedweeks8'] = '8 недель';
$string['scheduleguidedweeks16'] = '16 недель';
$string['scheduleguidedtrainerhint'] = 'Для каждого выбранного преподавателя создаётся собственная линия доступного времени.';
$string['scheduleguidedreviewtitle'] = '5. Проверьте и создайте';
$string['scheduleguidedreviewhint'] = 'Сначала выполните предпросмотр. Он покажет точное число новых слотов, дубли и конфликты; только после этого станет доступно создание.';
$string['scheduleguidedpreviewready'] = 'Предпросмотр готов';
$string['scheduleguidedwillcreate'] = 'Будет создано';
$string['scheduleguidedduplicates'] = 'Дубли';
$string['scheduleguidedconflicts'] = 'Конфликты';
$string['scheduleguidedblocked'] = 'Не будут созданы';
$string['scheduleguidedperiodcontext'] = 'Шаблон ниже повторится в периоде {$a->from} – {$a->to}.';
$string['scheduleguidedselectedteachers'] = 'Выбрано преподавателей: {$a}';
$string['scheduleguidedperiodinvalidclient'] = 'Проверьте даты начала и окончания периода.';
$string['vshckitmo'] = 'Программа';
$string['meetingresources'] = 'Места проведения';
$string['scheduleparallelsummary'] = '{$a->total} параллельных · {$a->free} свободно · {$a->busy} занято';

$string['scheduleunassignedlane'] = 'Общие / без преподавателя';
$string['scheduleoverlapwarning'] = 'Пересекающихся слотов в этой дорожке: {$a}';

$string['eventslotbatchcreated'] = 'Создан пакет расписания';
$string['eventslotsbulkupdated'] = 'Массово изменены слоты';
$string['eventmeetingresourcecreated'] = 'Создан ресурс встречи';
$string['eventmeetingresourceupdated'] = 'Обновлён ресурс встречи';
$string['eventmeetingresourcedisabled'] = 'Ресурс встречи отключён';

$string['schedulebulkselectrequired'] = 'Выберите хотя бы один слот.';
$string['schedulebulkresourcerequired'] = 'Выберите ресурс встречи для применения.';
$string['schedulebulkresult'] = 'Массовая операция завершена: изменено {$a->affected}, занятых/прошедших пропущено {$a->skipped}, отсутствующих {$a->missing}.';
$string['schedulebulkpreview'] = 'Предпросмотр безопасной операции: можно изменить {$a->free} будущих свободных слотов; {$a->occupied} занятых/прошедших и {$a->missing} отсутствующих будут пропущены.';
$string['schedulebulkconfirm'] = 'Подтвердить безопасную операцию';
$string['schedulebulkselect'] = 'Выбор';
$string['schedulebulkselectslot'] = 'Выбрать слот {$a}';
$string['schedulebulkaction'] = 'Массовое действие';
$string['schedulebulkdelete'] = 'Удалить будущие свободные слоты';
$string['schedulebulkhide'] = 'Скрыть будущие свободные слоты';
$string['schedulebulkshow'] = 'Показать будущие свободные слоты';
$string['schedulebulkapplyresource'] = 'Применить ресурс встречи';
$string['schedulebulkpreviewbutton'] = 'Предпросмотр безопасной операции';
$string['evaluationlaneaccessdenied'] = 'Можно оценивать только записи, относящиеся к вашей дорожке преподавателя.';
$string['labdefencemodeexistingbookings'] = 'Нельзя включить режим защит для активности, в которой уже есть записи или очередь. Создайте новую активность либо сначала явно мигрируйте/очистите эти записи.';
$string['labdefencemodedisableblocked'] = 'Нельзя выключить режим защит после создания лабораторных работ. Для возврата к старой агрегированной оценке нужна отдельная миграция.';
$string['labgradeitemlocked'] = 'Элемент журнала оценок заблокирован и не может быть обновлён.';
$string['labgradebookupdatefailed'] = 'Журнал оценок отклонил обновление элемента Lab Defence (код {$a}). Настройки активности не были сохранены.';
$string['scheduleperiodtoolong'] = 'Диапазон генерации расписания не может превышать {$a} дней.';
$string['comments'] = 'Комментарий';
$string['schedulesourcebatchinvalid'] = 'Исходный пакет расписания не относится к этой активности.';
$string['restorelabmappingmissing'] = 'При восстановлении не удалось сопоставить лабораторную работу {$a}; восстановление остановлено, чтобы не создать запись без лаборатории.';
$string['labitemlockfailed'] = 'Не удалось получить блокировку изменения лабораторных работ. Повторите операцию.';
$string['labitemnametoolong'] = 'Короткое или отображаемое название лабораторной работы слишком длинное.';
$string['labitemshortnameduplicate'] = 'В этой активности уже есть лабораторная работа с таким коротким названием.';
$string['labgradedeletefailed'] = 'Активность нельзя удалить: не удалось удалить один или несколько элементов журнала оценок (код {$a}).';
$string['privacy:metadata:labdefence_lab_reopens'] = 'Явные разрешения на повторную защиту и связанные с ними audit-данные.';
$string['privacy:metadata:labdefence_lab_reopens:subjectid'] = 'Пользователь, для которого разрешена повторная защита, если тип субъекта — user.';
$string['privacy:metadata:labdefence_lab_reopens:allowedby'] = 'Пользователь, разрешивший повторную защиту; его audit-идентификатор можно удалить, сохранив само разрешение.';
$string['scheduletoomanytrainers'] = 'Один пакет расписания может содержать не более {$a} преподавателей.';
$string['scheduletoomanyrules'] = 'Один пакет расписания может содержать не более {$a} правил повторения.';
$string['scheduletoomanyexcludedates'] = 'Один пакет расписания может содержать не более {$a} исключённых дат.';
$string['meetingresourcenametoolong'] = 'Название ресурса встречи не может быть длиннее 255 символов.';
$string['meetingresourcelockfailed'] = 'Не удалось получить блокировку изменения ресурса встречи. Повторите операцию.';
$string['scheduledstinvalidtime'] = 'Локальное время {$a} не существует в выбранном часовом поясе из-за перехода на летнее/зимнее время.';
$string['schedulebatchnametoolong'] = 'Название пакета расписания не может быть длиннее 255 символов.';
$string['schedulebulktoolarge'] = 'Одна массовая операция может содержать не более {$a} слотов.';

$string['schedulevisibilityinvalid'] = 'Указано недопустимое значение видимости слота.';
$string['scheduleparticipantvisibility'] = 'Видимость участников';
$string['scheduleparticipantvisibility_help'] = 'Определяет, какие данные об участниках видят студенты в этих слотах. По умолчанию используется настройка текущей активности.';
$string['schedulebulkvisibility'] = 'Изменить видимость участников';
$string['privacy:metadata:labdefence_slot_batches:name'] = 'Необязательное имя пакета, введённое создавшим его пользователем.';
$string['labdefencemodeexistinglegacygrades'] = 'Режим защит лабораторных нельзя включить, пока в legacy-колонке Gradebook остаются строки оценок пользователей. Сначала явно перенесите или очистите эти оценки.';
$string['labreopenconfirm'] = 'Это явно разрешит ещё одну оцениваемую попытку по этой лабораторной. История записей и текущая оценка Gradebook не удаляются. Продолжить?';

$string['labrescheduleaction'] = 'Перенести запись';
$string['labreschedulepreserves'] = 'При переносе записи лабораторная работа сохраняется.';
$string['gridparallelsummary'] = 'Вариантов: {$a->total} · свободно: {$a->free} · занято: {$a->busy} · моя: {$a->mine}';
$string['gridstaffparallelsummary'] = 'Параллельно: {$a->total} · свободно: {$a->free} · занято: {$a->busy}';
$string['slotimportadvanced'] = 'Импорт CSV (доп.)';
$string['schedulevisualtitle'] = '2. В какие дни и часы проходят защиты?';
$string['schedulevisualhint'] = 'Это шаблон одной недели. Отметьте интервалы, которые должны повторяться каждую неделю внутри выбранного периода.';
$string['schedulevisualclear'] = 'Очистить';
$string['schedulevisualpreset'] = 'Пн–Пт 16:00–19:00';
$string['schedulevisuallegacy'] = 'Показать обычные поля дней/времени';
$string['schedulevisualselected'] = 'Выбранные интервалы';

$string['scheduleslotsettings'] = '3. Преподаватели и параметры слота';
$string['scheduleadvancedsettings'] = 'Дополнительные настройки';

$string['labtabappointments'] = 'Защиты';
$string['labtabstatus'] = 'Статус записи';
$string['labtabstudent'] = 'Как видит студент';

$string['scheduleperiodsettings'] = '1. Период расписания';

$string['cfg_konturtalkhosts'] = 'Разрешённые домены КонтурТолк';
$string['cfg_konturtalkhosts_desc'] = 'Домены КонтурТолк через запятую. Допускаются маски вида *.ktalk.ru. Для ссылок всегда требуется HTTPS.';
$string['meetingresourcekonturtalkhostinvalid'] = 'Ссылка должна вести на разрешённый домен КонтурТолк.';

$string['schedulemanualroom'] = 'Аудитория (если задаётся вручную)';
$string['schedulelablocationpolicy'] = 'Выберите сохранённую аудиторию или онлайн-встречу. Для онлайн-встреч используется HTTPS-ссылка.';
$string['schedulelabdirecturlforbidden'] = 'Для онлайн-защиты нужно использовать сохранённый ресурс онлайн-встречи.';

$string['labtimeunavailable'] = 'На это время свободных мест больше нет. Выберите другой интервал.';
$string['labanytrainer'] = 'Любой свободный преподаватель';
$string['labanytrainerhint'] = 'При подтверждении система выберет доступного преподавателя.';

$string['labmydefence'] = 'Моя защита';
$string['labmydefencenone'] = 'У вас пока нет активной записи на защиту.';
$string['labwhatdefend'] = 'Что вы хотите защитить?';
$string['labselectbeforetime'] = 'Сначала выберите лабораторную работу, затем удобное время.';
$string['labavailabletime'] = 'Доступное время';
$string['labweekadditional'] = 'Неделя';
$string['labstudentstateactive'] = 'Есть запись';
$string['labstudentstatecompleted'] = 'Защищена';
$string['labstudentstateavailable'] = 'Доступна';
$string['labstudentstatedisabled'] = 'Недоступна';
$string['labstudentbooked'] = 'Записан';
$string['labstudentqueued'] = 'В очереди';
$string['labplacesavailable'] = 'Мест: {$a}';
$string['labqueueavailable'] = 'Можно в очередь';
$string['labplacesfull'] = 'Мест нет';
$string['labnoavailability'] = 'В ближайшие шесть недель свободных защит нет.';
$string['labbookingtitle'] = 'Запись на защиту';
$string['labreregistertitle'] = 'Перенос защиты';
$string['labselectrequired'] = 'Сначала выберите лабораторную работу.';
$string['labstudentactiveintent'] = 'У вас уже есть активная запись или очередь. Сначала перенесите или отмените её.';
$string['labcommenttoggle'] = 'Добавить комментарий преподавателю';
$string['openmeeting'] = 'Открыть встречу';

$string['labteachernav'] = 'Навигация преподавателя по защитам';
$string['labmydefences'] = 'Мои защиты';
$string['labmyschedule'] = 'Моё расписание';
$string['labdefencemaxshort'] = 'Макс.';
$string['labgradeother'] = 'Другое';
$string['labfeedbacktoggle'] = 'Добавить комментарий';
$string['labnoshow'] = 'Неявка';
$string['labnodefencestoday'] = 'Сегодня защит нет.';
$string['labgraderequired'] = 'Перед сохранением посещённой защиты укажите оценку.';
$string['labgradesaved'] = 'Оценка сохранена.';
$string['scheduleutilization'] = '{$a->occupied} / {$a->capacity} занято';
$string['schedulefreelanes'] = 'Свободная ёмкость у преподавателей: {$a}';
$string['meetingresourcepolicytwo'] = 'Здесь настраиваются места проведения защит: аудитории и ссылки КонтурТолк. Они используются при создании расписания и показываются студентам и преподавателям в записи на защиту.';
$string['meetingresourcedefaultshort'] = 'По умолчанию';
$string['meetingresourcedisabledshort'] = 'Отключено';
$string['meetingresourcelegacytitle'] = 'Старые ресурсы';
$string['meetingresourcelegacyhelp'] = 'Эти ресурсы сохранены для истории и provenance уже созданных слотов, но больше не используются при создании новых защит.';
$string['meetingresourcesempty'] = 'Пока не настроено ни одной аудитории или ссылки КонтурТолк.';
$string['labcoordinatornav'] = 'Навигация координатора защит';
$string['labdefencesnav'] = 'Защиты';
$string['schedulecreateaction'] = '+ Создать расписание';
$string['schedulebackoverview'] = 'Вернуться к расписанию';
$string['cfg_legacymeetingresources'] = 'Сохранены старые ресурсы встреч';
$string['cfg_legacymeetingresources_desc'] = 'Старых ресурсов, отключённых при переходе на Аудиторию/КонтурТолк: {$a}. Они не удалены и сохраняются для истории и уже созданных snapshot слотов.';
$string['reregister'] = 'Перенести запись';
$string['unregister'] = 'Отменить запись';
$string['unqueue'] = 'Выйти из очереди';
$string['saveandnext'] = 'Сохранить и далее';
$string['register'] = 'Записаться';
$string['location'] = 'Место';
$string['locationlink'] = 'Ссылка на место / встречу';
$string['visibility_all'] = 'Видно всем';
$string['visibility_anonymous'] = 'Анонимно';
$string['visibility_slot'] = 'Только участникам слота';
$string['visible'] = 'Слот виден';

// R23.8 production-hardening: Lab Defence domain/readiness/student workspace.
$string['labassignment'] = 'Связанный отчёт (Assignment)';
$string['labassignment_help'] = 'Необязательная связь с заданием Moodle того же курса. Модуль читает статус и оценку отчёта из Assignment и не хранит их как второй источник истины.';
$string['labassignmentnone'] = 'Не связано';
$string['labassignmentrequired'] = 'Для проверки готовности отчёта выберите Assignment.';
$string['labreportreadiness'] = 'Готовность отчёта';
$string['labreportreadiness_help'] = 'Нет проверки — запись доступна независимо от отчёта. «Отчёт сдан» требует отправленную попытку Assignment. «Отчёт оценён» требует выставленную оценку Assignment.';
$string['labreportreadinessnone'] = 'Не проверять';
$string['labreportreadinesssubmitted'] = 'Отчёт сдан';
$string['labreportreadinessgraded'] = 'Отчёт оценён';
$string['labreportreadinessinvalid'] = 'Некорректное правило готовности отчёта.';
$string['labactiveforthislab'] = 'На эту лабораторную уже есть активная запись или очередь.';
$string['labtimeconflict'] = 'В это время у вас уже назначена другая защита.';
$string['labreportnotsubmitted'] = 'Сначала сдайте отчёт в связанном Assignment.';
$string['labreportnotgraded'] = 'Запись откроется после оценки отчёта в связанном Assignment.';
$string['labslotnotopen'] = 'Запись на это время ещё не открыта.';
$string['labslotdeadline'] = 'Срок записи на это время уже истёк.';
$string['labregistrationnotopen'] = 'Запись на защиты ещё не открыта.';
$string['labregistrationclosed'] = 'Период записи на защиты завершён.';
$string['labgroupaccessdenied'] = 'Для записи требуется доступная группа этой активности.';
$string['labstudentstatequeued'] = 'В очереди';
$string['labstudentstateblockeddisabled'] = 'Отключена';
$string['labstudentstateblockedreportnotsubmitted'] = 'Отчёт не сдан';
$string['labstudentstateblockedreportnotgraded'] = 'Отчёт не оценён';
$string['labstudentgroup'] = 'Ваша группа: {$a}';
$string['labmydefencesnone'] = 'У вас пока нет активных записей на защиту.';
$string['labslotconflict'] = 'Конфликт';
$string['labslotnone'] = 'Нет слота';
$string['labavailabilityview'] = 'Представление доступного времени';
$string['labavailabilitytable'] = 'Таблица';
$string['labavailabilitylist'] = 'Список';
$string['labdatenavigation'] = 'Навигация по неделям';
$string['labpreviousweek'] = 'Предыдущая неделя';
$string['labnextweek'] = 'Следующая неделя';
$string['labreregisterhint'] = 'Вы переносите выбранную защиту. Лабораторная работа сохранится, остальные ваши записи не изменятся.';
$string['labnoavailabilityweek'] = 'На этой неделе подходящего времени нет. Перейдите к следующей неделе.';
$string['labchooseteacher'] = 'Выберите преподавателя';
$string['labqueueconcretehint'] = 'Очередь привязана к этому преподавателю.';
$string['restoreassignmentmappingmissing'] = 'Связанный Assignment для лабораторной «{$a}» не восстановлен; связь и правило готовности отчёта сброшены.';
$string['labcoordinatordefenceshint'] = 'Операционный список записей, очередей и результатов защит. Календарь расписания находится во вкладке «Расписание».';
$string['labdefencestatusbooked'] = 'Записан';
$string['labdefencestatusqueue'] = 'В очереди';
$string['labdefencestatuscompleted'] = 'Завершено';
$string['labdefencestatusnoshow'] = 'Неявка';
$string['labrowsperpage'] = 'Строк на странице';
$string['labparticipant'] = 'Студент / группа';
$string['labdefencesempty'] = 'По выбранным фильтрам защит нет.';
$string['labdefencestotal'] = 'Всего: {$a}';
$string['labreportstatussubmitted'] = 'Отчёт: сдан';
$string['labreportstatusmissing'] = 'Отчёт: не сдан';
$string['labreportgradelabel'] = 'Оценка отчёта: {$a}';
$string['labteacherdatenav'] = 'Навигация по дням защит';
$string['labpreviousday'] = 'Предыдущий день';
$string['labnextday'] = 'Следующий день';
$string['labnodefencesdate'] = 'На выбранную дату защит нет.';
$string['labnextdefence'] = 'Следующая защита: {$a}';
$string['schedulepreviewrequired'] = 'Сначала выполните предпросмотр расписания.';
$string['schedulepreviewexpired'] = 'Предпросмотр устарел. Выполните его ещё раз.';
$string['schedulepreviewchanged'] = 'Параметры расписания изменились после предпросмотра. Выполните предпросмотр ещё раз.';
$string['labassignmentmissing'] = 'Связанный Assignment больше недоступен. Попросите координатора обновить настройки лабораторной.';
$string['labstudentstateblockedassignmentmissing'] = 'Связь с отчётом недоступна';

// R23.8.1 UI/UX polish: compact schedule and shared grading modal.
$string['schedulefreeslots'] = 'Свободных слотов: {$a}';
$string['labgradetitle'] = 'Оценить защиту';
$string['labgradefield'] = 'Оценка защиты';
$string['labgrademaxlabel'] = 'Максимум: {$a}';
$string['labgradedcompact'] = 'Оценено · {$a->grade} / {$a->max}';
$string['laballgradedtoday'] = 'Все доступные защиты на сегодня обработаны.';
$string['labnoshowconfirmtitle'] = 'Неявка';
$string['labnoshowconfirm'] = 'Отметить студента как не явившегося?';
$string['labgradeedit'] = 'Изменить оценку';
$string['labgradeinvalid'] = 'Оценка должна быть числом от 0 до {$a}.';

// R23.8.2 direct-booking / compact Lab Defence UI.
$string['labqueuedisabled'] = 'Очередь ожидания для защит отключена. Выберите другое доступное время.';
$string['labconcreteteacherrequired'] = 'Для записи выберите конкретного преподавателя.';
$string['labslotbusywithlab'] = 'Вы записаны: {$a}';
$string['labslotbusyother'] = 'В это время у вас уже есть защита';
$string['labplacesone'] = '1 место';
$string['labplacestwofour'] = '{$a} места';
$string['labplacesmany'] = '{$a} мест';
$string['labchoosecompact'] = 'Лабораторная работа';
$string['labtabletime'] = 'Время';
$string['labtableteacher'] = 'Преподаватель';
$string['labtableparticipant'] = 'Студент / группа';
$string['labtablelab'] = 'ЛР';
$string['labtablestatus'] = 'Статус';
$string['labtablegrade'] = 'Оценка';
$string['labtablemeeting'] = 'Место / встреча';
$string['labmeetinglink'] = 'Онлайн';
$string['labmyteacherfilter'] = 'Мои';
$string['laballteacherfilter'] = 'Все';
$string['labstatusbookedshort'] = 'Записан';
$string['labstatusgradedshort'] = 'Оценено';
$string['labstatusnoshowshort'] = 'Неявка';
$string['labstatuscancelledshort'] = 'Отменено';

// R23.8.3 Defences hub and mini calendar.
$string['labdefenceshubhint'] = 'Рабочий список защит: оценивание, статусы и ссылки на встречу находятся здесь.';
$string['labdefencesquickfilters'] = 'Быстрые фильтры защит';
$string['labungraded'] = 'Не оценены';
$string['labminicalendar'] = 'Календарь';
$string['labcalendarhasbooking'] = 'есть ваша защита';
$string['labcalendarhasavailable'] = 'есть доступное время';
$string['labcalendarbookinglegend'] = 'моя защита';
$string['labcalendaravailablelegend'] = 'есть места';
$string['labfilters'] = 'Фильтры';
$string['labslotcurrentbooking'] = 'Вы записаны';
$string['labnoavailabilityweekcompact'] = 'На этой неделе подходящего времени нет.';
$string['labnearestavailableweek'] = 'Ближайшая доступная неделя';
$string['labtomorrow'] = 'Завтра';
$string['labthisweek'] = 'Неделя';
$string['labgradedfilter'] = 'Оценены';
$string['scheduleperiodstartdate'] = 'Дата начала';
$string['scheduleperiodenddate'] = 'Дата окончания';
$string['scheduledatepickeropen'] = 'Выбрать дату';

// R23.8.8 Planner refactor.
$string['schedulemode'] = 'Режим расписания';
$string['schedulemodesingle'] = 'Один день';
$string['schedulemodeweekly'] = 'Повторять каждую неделю';
$string['plannerwhentitle'] = '1. Когда проходят защиты?';
$string['plannerwhenhint'] = 'Для разовой защиты выберите один день. Для регулярных защит задайте период, внутри которого повторяется недельный шаблон.';
$string['plannermodesingle'] = 'Один день';
$string['plannermodeweekly'] = 'Повтор каждую неделю';
$string['planneronedaypreset'] = 'Только этот день';
$string['plannersinglesummary'] = 'Слоты будут созданы только {$a}.';
$string['plannerweeklysummary'] = 'Недельный шаблон повторяется с {$a->from} по {$a->to} включительно.';
$string['plannertimetitle'] = '2. Выберите доступные часы';
$string['plannertimehint'] = 'Сетка показывает крупный часовой шаг. Нажмите на час, затем укажите точное начало и окончание в модальном окне.';
$string['plannernewavailability'] = 'Новая доступность';
$string['plannerexistingavailability'] = 'Уже создано';
$string['plannerexisting'] = 'Уже созданный слот';
$string['plannerselectedranges'] = 'Выбрано';
$string['plannernoranges'] = 'Пока не выбрано ни одного интервала.';
$string['plannerrangeadd'] = 'Добавить доступное время';
$string['plannerrangeedit'] = 'Изменить доступное время';
$string['plannerrangeapply'] = 'Применить';
$string['plannerrangeremove'] = 'Удалить интервал';
$string['plannerinvalidrangetitle'] = 'Проверьте время';
$string['plannerinvalidrange'] = 'Время окончания должно быть позже времени начала.';
$string['plannerchooseteacher'] = 'Выберите хотя бы одного преподавателя.';
$string['plannerchoosetime'] = 'Добавьте хотя бы один интервал доступности.';
$string['plannercreated'] = 'Создано слотов: {$a}.';
$string['labnextavailableday'] = 'Следующий доступный день';
$string['labmobileemptyday'] = 'На этот день свободного времени нет.';
$string['labdefencestodaycount'] = 'Сегодня';
$string['labdefencesungradedcount'] = 'Без оценки';
$string['labdefencesgradedcount'] = 'Оценено';
$string['plannerparameterstitle'] = '3. Кто и как принимает?';
$string['plannerparametershint'] = 'Выберите преподавателей. Для каждого будет создана отдельная линия слотов; ниже задаются длительность, перерыв и вместимость.';
$string['plannerplacetitle'] = '4. Где проходит защита?';
$string['plannerplacehint'] = 'Выберите сохранённую аудиторию или онлайн-встречу. Если у преподавателя настроено место по умолчанию, можно оставить автоматический выбор.';
$string['plannerreviewtitle'] = '5. Проверьте и создайте';
$string['meetingresourceformhint'] = 'Сохраните аудиторию или постоянную ссылку на онлайн-встречу один раз — затем её можно выбирать при создании расписания.';
$string['meetingresourcenameplaceholder'] = 'Например: Аудитория 312 или онлайн-встреча Иванова';
$string['meetingresourceroomplaceholder'] = 'Например: ауд. 312, Кронверкский пр., 49';


// R23.8.9 — Compact planner.
$string['plannerreviewtitlecompact'] = '4. Проверьте и создайте';
$string['plannerslotcount'] = 'Будет создано: {$a->slots} слотов на преподавателя · преподавателей: {$a->teachers} · всего: {$a->total}';
$string['plannerslotcountinput'] = 'Количество слотов';


$string['labassignments'] = 'Отчёты / уровни';
$string['labassignments_help'] = 'Выберите все Assignment, которые относятся к одной логической лабораторной. Например, для ЛР 4 можно выбрать отчёты 4.1, 4.2 и 4.3. Студент не выбирает уровень вручную: Модуль автоматически определяет самый высокий доступный уровень по отправленному или оценённому отчёту.';
$string['labvariantsreadinessrequired'] = 'Для лабораторной с несколькими отчётами выберите правило «Отчёт сдан» или «Отчёт оценён», иначе уровень нельзя определить автоматически.';
$string['labvariantinvalid'] = 'Не удалось определить вариант отчёта для этой лабораторной.';
$string['labvariantrequired'] = 'Для записи не удалось определить уровень лабораторной по отчёту.';
$string['labvariantdisabled'] = 'Этот уровень лабораторной отключён.';
$string['labvariantfallback'] = 'Отчёт';
$string['labvariantdisabledsuffix'] = '(архив)';
$string['lablevel'] = 'Уровень';
$string['labopenreport'] = 'Открыть отчёт';
$string['labcurrentreportlevel'] = 'Сейчас по отчётам определяется уровень: {$a}';
$string['privacy:metadata:labdefence_slot_appointments:labvariantid'] = 'Автоматически определённый уровень отчёта, зафиксированный для этой защиты.';
$string['privacy:metadata:labdefence_slot_queues:labvariantid'] = 'Автоматически определённый уровень отчёта, сохранённый для записи в очереди.';
$string['restorelabvariantmappingmissing'] = 'Не удалось восстановить связанный уровень лабораторной ({$a}).';
