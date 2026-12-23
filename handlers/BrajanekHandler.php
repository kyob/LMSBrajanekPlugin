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
    /** Przełożenie zatwierdzone przez walidację, które czeka na zapis wydarzenia */
    private static $pending_reschedule = null;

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

    private function feedbackRequired()
    {
        return ConfigHelper::checkConfig('brajanek.require_feedback_on_close', true);
    }

    private function isBlank($text)
    {
        return trim((string) $text) === '';
    }

    private function reasonRequired()
    {
        return ConfigHelper::checkConfig('brajanek.require_reschedule_reason', true);
    }

    private function maxRescheduleDays()
    {
        return intval(ConfigHelper::getConfig('brajanek.max_reschedule_days', 30));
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
     * Zwraca dzień zakończenia zaległego wydarzenia albo null, gdy wydarzenie nie jest zaległe.
     */
    private function overdueEnd($eventid)
    {
        $event = LMSDB::getInstance()->GetRow(
            'SELECT closed, date, enddate FROM events WHERE id = ?',
            array(intval($eventid))
        );
        if (empty($event) || !empty($event['closed'])) {
            return null;
        }
        $end = intval($event['enddate'] ?: $event['date']);
        return $end < strtotime('today') ? $end : null;
    }

    /**
     * Hook: welcome_on_load
     *
     * Otwiera najstarsze wydarzenie, które jest zaległe dłużej niż brajanek.force_after_days dni.
     * Wystarczy obsłużyć (zamknąć albo przełożyć) jedno zaległe wydarzenie dziennie.
     * Wyłączenie: brajanek.force_oldest = false
     */
    public function welcomeOnLoad($hook_data = null)
    {
        global $SESSION, $LMS;

        $userid = intval(Auth::GetCurrentUser());
        if (!$userid || !empty($_GET['api']) || !ConfigHelper::checkConfig('brajanek.force_oldest', true)) {
            return $hook_data;
        }
        // bez prawa do edycji użytkownik utknąłby na komunikacie o braku dostępu
        if (!AccessRights::getInstance()->checkRights('eventedit', $LMS->GetUserRights($userid) ?: array())) {
            return $hook_data;
        }

        $db = LMSDB::getInstance();
        $today = strtotime('today');
        $handled = $db->GetOne(
            'SELECT COUNT(*) FROM events
            WHERE closed = 1 AND closeduserid = ? AND closeddate >= ?
                AND (CASE WHEN enddate <> 0 THEN enddate ELSE date END) < ?',
            array($userid, $today, $today)
        ) ?: $db->GetOne(
            'SELECT COUNT(*) FROM brajanek_reschedules WHERE userid = ? AND cdate >= ?',
            array($userid, $today)
        );
        if (!empty($handled)) {
            return $hook_data;
        }

        $days = intval(ConfigHelper::getConfig('brajanek.force_after_days', 3));
        $oldest = $db->GetOne(
            'SELECT events.id FROM events
            WHERE ' . $this->overdueCondition($userid) . '
            ORDER BY (CASE WHEN events.enddate <> 0 THEN events.enddate ELSE events.date END), events.id
            LIMIT 1',
            array($today, strtotime('-' . $days . ' days', $today))
        );
        if (!empty($oldest)) {
            $SESSION->redirect('?m=eventedit&id=' . intval($oldest) . '&brajanek_force=1');
        }

        return $hook_data;
    }

    /**
     * Hook: eventlist_on_load, eventschedule_on_load
     *
     * Przeciąganie na liście i harmonogramie nie pozwala podać powodu,
     * dlatego zaległe wydarzenie można przełożyć tylko w formularzu.
     */
    public function eventMoveOnLoad($hook_data = null)
    {
        if (isset($_GET['action'], $_GET['id']) && $_GET['action'] === 'eventmove'
            && $this->reasonRequired() && $this->overdueEnd($_GET['id']) !== null) {
            $this->reject('Zaległe wydarzenie można przełożyć tylko w formularzu edycji, z podaniem powodu.');
        }
        return $hook_data;
    }

    protected function reject($message)
    {
        global $SESSION;

        $SESSION->close();
        http_response_code(409);
        header('Content-Type: text/plain; charset=UTF-8');
        die($message);
    }

    /**
     * Przełożenie zaległego wydarzenia wymaga powodu i terminu z dozwolonego zakresu.
     */
    private function validateReschedule(array $hook_data)
    {
        self::$pending_reschedule = null;
        $event = isset($hook_data['event']) ? $hook_data['event'] : array();
        if (!empty($event['close']) || empty($event['id'])) {
            return $hook_data;
        }

        $old_end = $this->overdueEnd($event['id']);
        // pusty koniec oznacza dzień początku, jak w module eventedit
        $new_end = date_to_timestamp(substr(!empty($event['end']) ? $event['end'] : (isset($event['begin']) ? $event['begin'] : ''), 0, 10));
        // błędny format daty zgłasza LMS
        if ($old_end === null || empty($new_end) || $new_end == $old_end) {
            return $hook_data;
        }

        $today = strtotime('today');
        $max_days = $this->maxRescheduleDays();
        $required = $this->reasonRequired();
        $reason = isset($event['brajanek_reason']) ? trim((string) $event['brajanek_reason']) : '';
        if ($required && ($new_end < $today || $new_end > strtotime('+' . $max_days . ' days', $today))) {
            $message = 'Nie przełożono wydarzenia. Nowy termin musi być od dziś do ' . $max_days . ' dni naprzód.';
        } elseif ($required && $reason === '') {
            $message = 'Nie przełożono wydarzenia. Wpisz powód w polu „Powód przełożenia”.';
        } else {
            self::$pending_reschedule = array(
                'eventid' => intval($event['id']),
                'old_end' => $old_end,
                'new_end' => $new_end,
                'reason' => $reason,
            );
            return $hook_data;
        }

        $hook_data['error']['end'] = $message;
        LMSSmarty::getInstance()->assign('brajanek_reschedule_error', $message);

        return $hook_data;
    }

    /**
     * Hook: eventedit_after_submit
     *
     * Zapisuje historię przełożenia. Po wymuszonej obsłudze wraca na stronę startową.
     */
    public function eventeditAfterSubmit(array $hook_data = array())
    {
        $event = isset($hook_data['event']) ? $hook_data['event'] : array();
        $pending = self::$pending_reschedule;
        self::$pending_reschedule = null;

        if ($pending !== null && isset($event['id']) && intval($event['id']) === $pending['eventid']) {
            LMSDB::getInstance()->Execute(
                'INSERT INTO brajanek_reschedules (eventid, userid, cdate, old_end, new_end, reason)
                VALUES (?, ?, ?, ?, ?, ?)',
                array($pending['eventid'], Auth::GetCurrentUser(), time(), $pending['old_end'], $pending['new_end'], $pending['reason'])
            );
        }

        if (!empty($event['brajanek_force'])) {
            // moduł eventedit przekierowuje na $backurl; bez zmiany wróciłby do tego samego formularza
            $GLOBALS['backurl'] = '?m=welcome';
        }

        return $hook_data;
    }

    /**
     * Dane pola „Powód przełożenia” i historii w formularzu wydarzenia.
     */
    private function assignReschedule($eventid)
    {
        $end = $this->overdueEnd($eventid);
        $history = LMSDB::getInstance()->GetAll(
            'SELECT r.cdate, r.old_end, r.new_end, r.reason, vusers.name AS username
            FROM brajanek_reschedules r
            LEFT JOIN vusers ON vusers.id = r.userid
            WHERE r.eventid = ?
            ORDER BY r.cdate DESC, r.id DESC',
            array(intval($eventid))
        );
        LMSSmarty::getInstance()->assign('brajanek_reschedule', array(
            'overdue' => $end !== null,
            'forced' => $end !== null && (!empty($_GET['brajanek_force']) || !empty($_POST['event']['brajanek_force'])),
            // round, bo doba przy zmianie czasu ma 23 lub 25 godzin
            'days' => $end !== null ? (int) round((strtotime('today') - $end) / 86400) : 0,
            'required' => $this->reasonRequired(),
            'max_days' => $this->maxRescheduleDays(),
            'history' => $history ?: array(),
        ));
    }

    /**
     * Hook: eventedit_validation_before_submit
     */
    public function eventeditValidation(array $hook_data = array())
    {
        return $this->validateReschedule($this->validateFeedback($hook_data));
    }

    /**
     * Wymusza informację zwrotną (pole „note”) przy zamykaniu wydarzenia przez formularz.
     * Opis zadania nie wystarcza, bo powstaje przed wykonaniem pracy.
     * Wyłączenie: brajanek.require_feedback_on_close = false
     */
    private function validateFeedback(array $hook_data)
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

        if (empty($_GET['action'])) {
            // przy zapisie identyfikator jest tylko w formularzu
            $eventid = !empty($_GET['id']) ? $_GET['id'] : (isset($_POST['event']['id']) ? $_POST['event']['id'] : 0);
            if (intval($eventid)) {
                $this->assignReschedule($eventid);
            }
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

        $SMARTY->assign('brajanek_reschedule', array(
            'required' => $this->reasonRequired(),
            'max_days' => $this->maxRescheduleDays(),
        ));

        $SMARTY->assign('brajanek_overdue', array(
            'count' => is_array($events) ? count($events) : 0,
            'total' => intval($total),
            'events' => $events,
        ));

        return $hook_data;
    }
}
