<?php

/*
 * Copyright (C) 2026
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License Version 2
 * as published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */

class BrajanekHandler
{
    public function smartyInit(Smarty $hook_data)
    {
        $template_dirs = $hook_data->getTemplateDir();
        array_unshift(
            $template_dirs,
            PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSBrajanekPlugin::PLUGIN_DIRECTORY_NAME . DIRECTORY_SEPARATOR . 'templates'
        );
        $hook_data->setTemplateDir($template_dirs);
        return $hook_data;
    }

    /**
     * Hook: eventedit_validation_before_submit
     *
     * Wymusza informację zwrotną przy zamykaniu wydarzenia (checkbox „close”)
     * bez modyfikacji core LMS. Wyłączenie: brajanek.require_feedback_on_close = false
     */
    public function eventeditValidation(array $hook_data = array())
    {
        if (!ConfigHelper::checkConfig('brajanek.require_feedback_on_close', true)) {
            return $hook_data;
        }
        $event = isset($hook_data['event']) ? $hook_data['event'] : array();
        if (!empty($event['close'])) {
            $note = isset($event['note']) ? trim($event['note']) : '';
            $description = isset($event['description']) ? trim($event['description']) : '';
            if ($note === '' && $description === '') {
                $hook_data['error']['note'] = 'Przy zamykaniu wydarzenia wymagana jest informacja zwrotna — uzupełnij opis lub notatkę (co zostało zrobione).';
            }
        }
        return $hook_data;
    }

    /**
     * Hook: welcome_before_module_display
     *
     * Zbiera przeterminowane (niezamknięte) wydarzenia z terminarza
     * widoczne dla bieżącego użytkownika i podaje do Smarty.
     */
    public function welcomeBrajanek(array $hook_data = array())
    {
        $SMARTY = LMSSmarty::getInstance();
        $db = LMSDB::getInstance();

        $userid = Auth::GetCurrentUser();

        $now = time();
        $escalation_days = intval(ConfigHelper::getConfig('brajanek.escalation_days', 7));

        // tylko wydarzenia przypisane do zalogowanego użytkownika (jak wskaźnik overdue w core LMS)
        // przeterminowane = czas zakończenia wydarzenia minął, a wydarzenie nie jest zamknięte
        $privacy_condition = ' AND EXISTS (SELECT 1 FROM eventassignments ea WHERE ea.eventid = events.id AND ea.userid = ' . intval($userid) . ')';

        $events = $db->GetAll(
            'SELECT events.id,
                events.title,
                events.description,
                events.note,
                events.date,
                events.begintime,
                events.enddate,
                events.endtime,
                events.userid,
                events.customerid,
                events.type,
                vusers.name AS username,
                ' . $db->Concat('UPPER(c.lastname)', "' '", 'c.name') . ' AS customername,
                (CASE WHEN events.enddate <> 0 THEN events.enddate ELSE events.date END) + events.endtime AS endtimestamp
            FROM events
            LEFT JOIN vusers ON (events.userid = vusers.id)
            LEFT JOIN customerview c ON (events.customerid = c.id)
            WHERE events.closed = 0
                AND events.date < ?
                AND (CASE WHEN events.enddate <> 0 THEN events.enddate ELSE events.date END) + events.endtime < ?
                ' . $privacy_condition . '
            ORDER BY endtimestamp ASC
            LIMIT 100',
            array($now, $now)
        );

        if (!empty($events)) {
            $ids = array_map('intval', array_column($events, 'id'));
            $assignments = $db->GetAll(
                'SELECT ea.eventid, vusers.name
                FROM eventassignments ea
                JOIN vusers ON vusers.id = ea.userid
                WHERE ea.eventid IN (' . implode(',', $ids) . ')'
            );
            $by_event = array();
            foreach ($assignments as $a) {
                $by_event[$a['eventid']][] = $a['name'];
            }
            $event_types = array(
                EVENT_OTHER => 'Inny',
                EVENT_NETWORK => 'Sieć',
                EVENT_SERVICE => 'Usługa',
                EVENT_INSTALLATION => 'Instalacja',
                EVENT_MEETING => 'Spotkanie',
                EVENT_VACATION => 'Urlop',
                EVENT_DUTY => 'Dyżur',
                EVENT_PHONE => 'Telefon',
                EVENT_TV => 'TV',
                EVENT_TECHNICAL_VERIFICATION => 'Weryfikacja techniczna',
                EVENT_REMINDER => 'Przypomnienie',
                EVENT_SERVICE_IMPLEMENTATION => 'Realizacja usługi',
                EVENT_TECHNICAL_PROBLEM => 'Problem techniczny',
            );
            foreach ($events as &$event) {
                $event['assigned'] = isset($by_event[$event['id']]) ? $by_event[$event['id']] : array();
                $event['assignedstr'] = implode(', ', $event['assigned']);
                $event['begints'] = $event['date'] + $event['begintime'];
                $event['ends'] = $event['endtimestamp'];
                $event['overdue_days'] = max(1, (int) floor(($now - $event['endtimestamp']) / 86400));
                $d = $event['overdue_days'];
                $event['overdue_label'] = $d == 1 ? 'zaległy 1 dzień' : "zaległe $d dni";
                $event['escalated'] = $d >= $escalation_days;
                $event['overdue_badge'] = $event['escalated'] ? 'BARDZO ZALEGŁE — ' . $event['overdue_label'] : $event['overdue_label'];
                $event['feedback_missing'] = trim($event['note']) === '' && trim($event['description']) === '';
                $event['typename'] = isset($event_types[$event['type']]) ? $event_types[$event['type']] : '#' . $event['type'];
            }
            unset($event);
            // eskalowane (bardzo zaległe) na górze listy
            usort($events, function ($a, $b) {
                if ($a['escalated'] != $b['escalated']) {
                    return $b['escalated'] - $a['escalated'];
                }
                return $a['endtimestamp'] - $b['endtimestamp'];
            });
        }

        // statystyki dla zalogowanego użytkownika: zamknięte w tym tygodniu
        $closed_this_week = $db->GetOne(
            'SELECT COUNT(*) FROM events WHERE closed = 1 AND closeduserid = ? AND closeddate >= ?',
            array($userid, $now - 7 * 86400)
        );

        $SMARTY->assign('brajanek_stats', array(
            'closed_this_week' => intval($closed_this_week),
            'week_start' => $now - 7 * 86400,
        ));

        $total = $db->GetOne(
            'SELECT COUNT(*) FROM events
            WHERE events.closed = 0
                AND events.date < ?
                AND (CASE WHEN events.enddate <> 0 THEN events.enddate ELSE events.date END) + events.endtime < ?
                ' . $privacy_condition,
            array($now, $now)
        );

        $SMARTY->assign('brajanek_overdue', array(
            'count' => is_array($events) ? count($events) : 0,
            'total' => intval($total),
            'events' => $events,
            'now' => $now,
        ));

        return $hook_data;
    }
}
