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
        $this->assignPersistentBar($hook_data);
        return $hook_data;
    }

    /**
     * Dane paska na każdej stronie LMS (templates/footer.html).
     * Pasek widzą użytkownicy z brajanek.persistent_users (ID po przecinku), którzy mają zaległe wydarzenia.
     */
    private function assignPersistentBar(Smarty $smarty)
    {
        $userid = intval(Auth::GetCurrentUser());
        $users = preg_split('/[\s,;]+/', (string) ConfigHelper::getConfig('brajanek.persistent_users', ''));
        if (!$userid || !in_array((string) $userid, $users, true)) {
            return;
        }

        $db = LMSDB::getInstance();
        $today = strtotime('today');
        $condition = $this->overdueCondition($userid);
        $total = intval($db->GetOne('SELECT COUNT(*) FROM events WHERE ' . $condition, array($today, $today)));
        if (!$total) {
            return;
        }
        $oldest = $db->GetOne(
            'SELECT events.id FROM events
            WHERE ' . $condition . '
            ORDER BY (CASE WHEN events.enddate <> 0 THEN events.enddate ELSE events.date END), events.id
            LIMIT 1',
            array($today, $today)
        );
        $smarty->assign('brajanek_persistent', array('total' => $total, 'oldest_id' => intval($oldest)));
    }

    private function feedbackRequired()
    {
        return ConfigHelper::checkConfig('brajanek.require_feedback_on_close', true);
    }

    private function isBlank($text)
    {
        return trim((string) $text) === '';
    }

    /**
     * Zaległe wydarzenia użytkownika. Parametry zapytania: dzisiejsza północ, granica dnia zakończenia.
     * Prywatne widzi tylko autor.
     */
    private function overdueCondition($userid)
    {
        return 'events.closed = 0
                AND events.date < ?
                AND (CASE WHEN events.enddate <> 0 THEN events.enddate ELSE events.date END) < ?
                AND (events.private = 0 OR events.userid = ' . intval($userid) . ')
                AND EXISTS (SELECT 1 FROM eventassignments ea WHERE ea.eventid = events.id AND ea.userid = ' . intval($userid) . ')';
    }

    /**
     * Hook: eventedit_validation_before_submit
     *
     * Wymusza informację zwrotną (pole „note”) przy zamykaniu wydarzenia przez formularz.
     * Opis zadania nie wystarcza, bo powstaje przed wykonaniem pracy.
     * Wyłączenie: brajanek.require_feedback_on_close = false
     */
    public function eventeditValidation(array $hook_data = array())
    {
        $event = isset($hook_data['event']) ? $hook_data['event'] : array();
        if (empty($event['close']) || !$this->isBlank(isset($event['note']) ? $event['note'] : '') || !$this->feedbackRequired()) {
            return $hook_data;
        }

        // edycja wydarzenia zamkniętego wcześniej to nie zamykanie
        $closed = LMSDB::getInstance()->GetOne(
            'SELECT closed FROM events WHERE id = ?',
            array(isset($event['id']) ? intval($event['id']) : 0)
        );
        if (!empty($closed)) {
            return $hook_data;
        }

        $message = 'Nie zamknięto wydarzenia. Wpisz w polu „Notatka”, co zostało zrobione, i zapisz ponownie.';
        // formularz LMS nie wyświetla błędu pola „note”, dlatego komunikat pokazuje szablon pluginu
        $hook_data['error']['note'] = $message;
        LMSSmarty::getInstance()->assign('brajanek_feedback_error', $message);

        return $hook_data;
    }

    /**
     * Hook: eventedit_on_load
     *
     * LMS obsługuje „eventedit&action=close” przed walidacją formularza.
     * Gdy brakuje notatki, kierujemy użytkownika do formularza zamiast zamykać wydarzenie.
     */
    public function eventeditOnLoad($hook_data = null)
    {
        global $SESSION;

        if (!empty($_GET['brajanek_feedback'])) {
            $missing = intval($_GET['brajanek_feedback']);
            LMSSmarty::getInstance()->assign(
                'brajanek_feedback_error',
                'Nie zamknięto wydarzenia. Wpisz w polu „Notatka”, co zostało zrobione, i zapisz.'
                . ($missing > 1 ? ' Liczba wydarzeń bez notatki w tym zgłoszeniu: ' . $missing . '.' : '')
            );
        }

        if (!isset($_GET['action']) || $_GET['action'] !== 'close' || !$this->feedbackRequired()) {
            return $hook_data;
        }

        // ta sama kolejność co w module eventedit: ticketid przed id
        if (!empty($_GET['ticketid'])) {
            $column = 'ticketid';
        } elseif (!empty($_GET['id'])) {
            $column = 'id';
        } else {
            return $hook_data;
        }
        $events = LMSDB::getInstance()->GetAll(
            'SELECT id, note FROM events WHERE closed = 0 AND ' . $column . ' = ? ORDER BY id',
            array(intval($_GET[$column]))
        );

        $missing = array();
        foreach ($events ?: array() as $event) {
            if ($this->isBlank($event['note'])) {
                $missing[] = intval($event['id']);
            }
        }
        if (!empty($missing)) {
            $SESSION->redirect('?m=eventedit&id=' . $missing[0] . '&brajanek_feedback=' . count($missing));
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

        // dzień zaległości zaczyna się o północy, jak we wskaźniku zaległych wydarzeń w LMS
        $today = strtotime('today');
        $week_start = strtotime('monday this week');
        $escalation_days = intval(ConfigHelper::getConfig('brajanek.escalation_days', 7));

        // zaległe = dzień zakończenia minął, a wydarzenie nie jest zamknięte
        $overdue_condition = $this->overdueCondition($userid);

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
            WHERE ' . $overdue_condition . '
            ORDER BY endtimestamp ASC
            LIMIT 100',
            array($today, $today)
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
            foreach ($assignments ?: array() as $a) {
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
                // round, bo doba przy zmianie czasu ma 23 lub 25 godzin
                $event['overdue_days'] = (int) round(($today - ($event['enddate'] ?: $event['date'])) / 86400);
                $d = $event['overdue_days'];
                $event['overdue_label'] = $d == 1 ? 'zaległy 1 dzień' : "zaległe $d dni";
                $event['escalated'] = $d >= $escalation_days;
                $event['overdue_badge'] = $event['escalated'] ? 'BARDZO ZALEGŁE — ' . $event['overdue_label'] : $event['overdue_label'];
                $event['feedback_missing'] = $this->isBlank($event['note']);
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

        // statystyki dla zalogowanego użytkownika: zamknięte od poniedziałku
        $closed_this_week = $db->GetOne(
            'SELECT COUNT(*) FROM events WHERE closed = 1 AND closeduserid = ? AND closeddate >= ?',
            array($userid, $week_start)
        );

        $SMARTY->assign('brajanek_stats', array(
            'closed_this_week' => intval($closed_this_week),
            'week_start' => $week_start,
        ));

        $total = $db->GetOne(
            'SELECT COUNT(*) FROM events
            WHERE ' . $overdue_condition,
            array($today, $today)
        );

        $SMARTY->assign('brajanek_overdue', array(
            'count' => is_array($events) ? count($events) : 0,
            'total' => intval($total),
            'events' => $events,
        ));

        return $hook_data;
    }
}
