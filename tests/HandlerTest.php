<?php

/*
 * Testy BrajanekHandler bez LMS: klasy LMS są zastąpione atrapami.
 * Uruchomienie: php tests/HandlerTest.php
 */

date_default_timezone_set('Europe/Warsaw');

foreach (array('OTHER', 'NETWORK', 'SERVICE', 'INSTALLATION', 'MEETING', 'VACATION', 'DUTY', 'PHONE', 'TV',
    'TECHNICAL_VERIFICATION', 'REMINDER', 'SERVICE_IMPLEMENTATION', 'TECHNICAL_PROBLEM') as $i => $name) {
    define('EVENT_' . $name, $i + 1);
}

class ConfigHelper
{
    public static $require = true;
    public static $values = array();
    public static function checkConfig($name, $default = false)
    {
        return isset(self::$values[$name]) ? self::$values[$name] : self::$require;
    }
    public static function getConfig($name, $default = null)
    {
        return isset(self::$values[$name]) ? self::$values[$name] : $default;
    }
}

class Auth
{
    public static function GetCurrentUser()
    {
        return 7;
    }
}

class LMSDB
{
    public static $instance;
    public $queries = array();
    public $events = array();
    public $total = 0;
    public $row = null;
    public $handled = 0;
    public $oldest = null;
    public $inserts = array();
    public function GetRow($sql, $args = array())
    {
        $this->queries[] = array($sql, $args);
        return $this->row;
    }
    public function Execute($sql, $args = array())
    {
        $this->inserts[] = array($sql, $args);
        return 1;
    }
    public static function getInstance()
    {
        return self::$instance;
    }
    public function Concat()
    {
        return implode(' || ', func_get_args());
    }
    public function GetAll($sql, $args = array())
    {
        $this->queries[] = array($sql, $args);
        if (strpos($sql, 'FROM eventassignments ea') !== false && strpos($sql, 'JOIN vusers') !== false
            && strpos($sql, 'customerview') === false) {
            return null;
        }
        return $this->events ?: null;
    }
    public function GetOne($sql, $args = array())
    {
        $this->queries[] = array($sql, $args);
        if (strpos($sql, 'SELECT closed') === 0) {
            return isset($this->events[0]['closed']) ? $this->events[0]['closed'] : null;
        }
        if (strpos($sql, 'brajanek_reschedules') !== false) {
            return $this->handled;
        }
        if (strpos($sql, 'SELECT events.id') === 0) {
            return $this->oldest;
        }
        return $this->total;
    }
}

class LMSSmarty
{
    public static $instance;
    public $vars = array();
    public static function getInstance()
    {
        return self::$instance;
    }
    public function assign($name, $value)
    {
        $this->vars[$name] = $value;
    }
}

class RedirectException extends Exception
{
}

class FakeSession
{
    public function redirect($url)
    {
        throw new RedirectException($url);
    }
}

// jak w lib/common.php LMS
function date_to_timestamp($date)
{
    if (!preg_match('/^([0-9]{4})\/([0-9]{2})\/([0-9]{2})$/', $date, $m) || !checkdate($m[2], $m[3], $m[1])) {
        return null;
    }
    return mktime(0, 0, 0, $m[2], $m[3], $m[1]);
}

class AccessRights
{
    public static $allowed = true;
    public static function getInstance()
    {
        return new self;
    }
    public function checkRights($module, $rights, $global_allow = false)
    {
        return self::$allowed && $module === 'eventedit' && $rights === array('timetable_management');
    }
}

class FakeLMS
{
    public function GetUserRights($id)
    {
        return array('timetable_management');
    }
}

require __DIR__ . '/../handlers/BrajanekHandler.php';

class RejectException extends Exception
{
}

class TestHandler extends BrajanekHandler
{
    protected function reject($message)
    {
        throw new RejectException($message);
    }
}

$failed = 0;
function check($name, $expected, $actual)
{
    global $failed;
    if ($expected === $actual) {
        echo "ok   $name\n";
        return;
    }
    $failed++;
    echo "FAIL $name: oczekiwano " . var_export($expected, true) . ', jest ' . var_export($actual, true) . "\n";
}

function setUpFakes(array $events = array())
{
    LMSDB::$instance = new LMSDB;
    LMSDB::$instance->events = $events;
    LMSSmarty::$instance = new LMSSmarty;
    ConfigHelper::$require = true;
    ConfigHelper::$values = array();
    AccessRights::$allowed = true;
    $GLOBALS['SESSION'] = new FakeSession;
    $GLOBALS['LMS'] = new FakeLMS;
    $_GET = array();
    $_POST = array();
}

function blocked(array $event)
{
    $handler = new BrajanekHandler;
    $result = $handler->eventeditValidation(array('event' => $event, 'error' => null));
    return !empty($result['error']);
}

function quickClose(array $get)
{
    $_GET = $get;
    try {
        (new BrajanekHandler)->eventeditOnLoad();
    } catch (RedirectException $e) {
        return $e->getMessage();
    }
    return null;
}

// --- formularz
setUpFakes(array(array('closed' => 0)));
check('formularz: brak notatki blokuje', true, blocked(array('id' => 1, 'close' => 1, 'note' => " \n", 'description' => '')));
check('formularz: komunikat trafia do szablonu', true, !empty(LMSSmarty::$instance->vars['brajanek_feedback_error']));
check('formularz: sam opis nie wystarcza', true, blocked(array('id' => 1, 'close' => 1, 'note' => '', 'description' => 'Wymienić router')));
check('formularz: notatka przepuszcza', false, blocked(array('id' => 1, 'close' => 1, 'note' => 'Router wymieniony')));
check('formularz: edycja bez zamykania przepuszcza', false, blocked(array('id' => 1, 'note' => '')));
setUpFakes(array(array('closed' => 1)));
check('formularz: wydarzenie zamknięte wcześniej przepuszcza', false, blocked(array('id' => 1, 'close' => 1, 'note' => '')));
setUpFakes(array(array('closed' => 0)));
ConfigHelper::$require = false;
check('formularz: wyłączona opcja przepuszcza', false, blocked(array('id' => 1, 'close' => 1, 'note' => '')));

// --- szybkie zamknięcie
setUpFakes(array(array('id' => 5, 'note' => '')));
check('szybkie: brak notatki przekierowuje', '?m=eventedit&id=5&brajanek_feedback=1', quickClose(array('action' => 'close', 'id' => '5')));
setUpFakes(array(array('id' => 5, 'note' => 'Zrobione')));
check('szybkie: notatka przepuszcza', null, quickClose(array('action' => 'close', 'id' => '5')));
setUpFakes(array(array('id' => 5, 'note' => 'ok'), array('id' => 6, 'note' => ''), array('id' => 8, 'note' => ' ')));
check('szybkie: zgłoszenie kieruje do pierwszego bez notatki', '?m=eventedit&id=6&brajanek_feedback=2', quickClose(array('action' => 'close', 'ticketid' => '9')));
check('szybkie: zapytanie po ticketid', array(9), LMSDB::$instance->queries[0][1]);
setUpFakes(array(array('id' => 5, 'note' => '')));
check('szybkie: ticketid ma pierwszeństwo jak w LMS', true, quickClose(array('action' => 'close', 'id' => '5', 'ticketid' => '9')) !== null
    && strpos(LMSDB::$instance->queries[0][0], 'ticketid') !== false);
setUpFakes(array(array('id' => 5, 'note' => '')));
check('szybkie: inna akcja przepuszcza', null, quickClose(array('action' => 'open', 'id' => '5')));
ConfigHelper::$require = false;
check('szybkie: wyłączona opcja przepuszcza', null, quickClose(array('action' => 'close', 'id' => '5')));
setUpFakes();
quickClose(array('id' => '5', 'brajanek_feedback' => '2'));
check('szybkie: formularz dostaje komunikat', true, strpos(LMSSmarty::$instance->vars['brajanek_feedback_error'], '2') !== false);

// --- strona startowa
$today = strtotime('today');
$event = function ($id, $days, array $extra = array()) use ($today) {
    $date = strtotime("-$days days", $today);
    return $extra + array('id' => $id, 'title' => 't', 'description' => 'opis', 'note' => '', 'date' => $date,
        'begintime' => 36000, 'enddate' => $date, 'endtime' => 39600, 'userid' => 7, 'customerid' => null,
        'type' => 1, 'username' => 'u', 'customername' => null, 'endtimestamp' => $date + 39600);
};
setUpFakes(array($event(1, 1), $event(2, 6), $event(3, 7), $event(4, 200, array('note' => 'jest'))));
LMSDB::$instance->total = 150;
(new BrajanekHandler)->welcomeBrajanek(array());
$overdue = LMSSmarty::$instance->vars['brajanek_overdue'];
$by_id = array_column($overdue['events'], null, 'id');
check('start: wczorajsze ma 1 dzień', 1, $by_id[1]['overdue_days']);
check('start: 200 dni mimo zmiany czasu', 200, $by_id[4]['overdue_days']);
check('start: eskalacja od 7 dni', array(false, true), array($by_id[2]['escalated'], $by_id[3]['escalated']));
check('start: eskalowane na górze', array(4, 3, 2, 1), array_column($overdue['events'], 'id'));
check('start: sam opis to brak informacji zwrotnej', array(true, false), array($by_id[1]['feedback_missing'], $by_id[4]['feedback_missing']));
check('start: pełna liczba zaległych', 150, $overdue['total']);
$list_query = LMSDB::$instance->queries[0];
check('start: granicą jest dzisiejsza północ', array($today, $today), $list_query[1]);
check('start: filtr prywatnych', true, strpos($list_query[0], 'events.private = 0 OR events.userid = 7') !== false);
$week_start = LMSSmarty::$instance->vars['brajanek_stats']['week_start'];
check('start: tydzień od poniedziałku 00:00', '1 00:00:00', date('N H:i:s', $week_start));
check('start: poniedziałek z bieżącego tygodnia', date('o-W'), date('o-W', $week_start));

// --- przekierowanie ze strony startowej
function openWelcome()
{
    try {
        (new BrajanekHandler)->welcomeOnLoad();
    } catch (RedirectException $e) {
        return $e->getMessage();
    }
    return null;
}
$prepare = function () {
    setUpFakes();
    LMSDB::$instance->oldest = 11;
};
$prepare();
check('wymuszanie: otwiera najstarsze', '?m=eventedit&id=11&brajanek_force=1', openWelcome());
$query = end(LMSDB::$instance->queries);
check('wymuszanie: próg ponad 3 dni', strtotime('-3 days', $today), $query[1][1]);
check('wymuszanie: od najstarszego', true, strpos($query[0], 'ORDER BY') !== false && strpos($query[0], 'eventassignments') !== false);
$prepare();
LMSDB::$instance->oldest = null;
check('wymuszanie: brak zaległych', null, openWelcome());
$prepare();
LMSDB::$instance->handled = 1;
check('wymuszanie: przełożone dziś wystarcza', null, openWelcome());
$prepare();
LMSDB::$instance->total = 1;
check('wymuszanie: zamknięte dziś wystarcza', null, openWelcome());
$prepare();
AccessRights::$allowed = false;
check('wymuszanie: brak prawa do edycji', null, openWelcome());
$prepare();
ConfigHelper::$values['brajanek.force_oldest'] = false;
check('wymuszanie: wyłącznik', null, openWelcome());
$prepare();
ConfigHelper::$values['brajanek.force_after_days'] = 5;
openWelcome();
$query = end(LMSDB::$instance->queries);
check('wymuszanie: próg z konfiguracji', strtotime('-5 days', $today), $query[1][1]);

// --- przełożenie
$day = function ($shift) use ($today) {
    return date('Y/m/d', strtotime($shift, $today));
};
function reschedule(array $event, $row)
{
    setUpFakes();
    LMSDB::$instance->row = $row;
    $result = (new BrajanekHandler)->eventeditValidation(array('event' => $event + array('id' => 9), 'error' => null));
    return isset($result['error']['end']);
}
$old = array('closed' => 0, 'date' => strtotime('-5 days', $today), 'enddate' => strtotime('-5 days', $today));
$move = function ($shift, $reason = '') use ($day) {
    return array('begin' => $day($shift) . ' 10:00', 'end' => $day($shift) . ' 11:00', 'brajanek_reason' => $reason);
};
check('przełożenie: bez powodu odrzucone', true, reschedule($move('+2 days', ' '), $old));
check('przełożenie: komunikat trafia do szablonu', true, !empty(LMSSmarty::$instance->vars['brajanek_reschedule_error']));
check('przełożenie: z powodem przechodzi', false, reschedule($move('+2 days', 'Czeka na część'), $old));
check('przełożenie: na dziś przechodzi', false, reschedule($move('today', 'Dziś'), $old));
check('przełożenie: w przeszłość odrzucone', true, reschedule($move('-1 day', 'x'), $old));
check('przełożenie: 30 dni przechodzi', false, reschedule($move('+30 days', 'x'), $old));
check('przełożenie: 31 dni odrzucone', true, reschedule($move('+31 days', 'x'), $old));
check('przełożenie: bez zmiany terminu przechodzi', false, reschedule($move('-5 days'), $old));
check('przełożenie: pusty koniec to dzień początku', true, reschedule(array('end' => '') + $move('+2 days'), $old));
check('przełożenie: cały dzień', true, reschedule(array('begin' => $day('+2 days'), 'end' => $day('+2 days')), $old));
check('przełożenie: zamykanie nie wymaga powodu', false, reschedule($move('+2 days') + array('close' => 1, 'note' => 'ok'), $old));
$current = array('closed' => 0, 'date' => $today, 'enddate' => $today);
check('przełożenie: niezaległe bez powodu', false, reschedule($move('+60 days'), $current));
check('przełożenie: trwające wielodniowe bez powodu', false, reschedule($move('+2 days'), array('enddate' => $today) + $old));
check('przełożenie: enddate = 0 liczy date', true, reschedule($move('+2 days'), array('enddate' => 0) + $old));
setUpFakes();
LMSDB::$instance->row = $old;
ConfigHelper::$values['brajanek.require_reschedule_reason'] = false;
$result = (new BrajanekHandler)->eventeditValidation(array('event' => $move('+2 days') + array('id' => 9), 'error' => null));
check('przełożenie: wyłącznik', null, $result['error']);
(new BrajanekHandler)->eventeditAfterSubmit(array('event' => array('id' => 9)));
check('przełożenie: bez wymogu powodu też liczy się jako obsłużone', 1, count(LMSDB::$instance->inserts));

// --- historia
reschedule($move('+2 days', ' Czeka na część '), $old);
$saved = array('event' => array('id' => 9));
(new BrajanekHandler)->eventeditAfterSubmit($saved);
$insert = LMSDB::$instance->inserts[0];
check('historia: zapis', true, strpos($insert[0], 'INSERT INTO brajanek_reschedules') === 0);
check('historia: kto, terminy, powód', array(9, 7, strtotime('-5 days', $today), strtotime('+2 days', $today), 'Czeka na część'),
    array($insert[1][0], $insert[1][1], $insert[1][3], $insert[1][4], $insert[1][5]));
(new BrajanekHandler)->eventeditAfterSubmit($saved);
check('historia: jeden zapis na przełożenie', 1, count(LMSDB::$instance->inserts));
reschedule($move('-5 days'), $old);
(new BrajanekHandler)->eventeditAfterSubmit($saved);
check('historia: zwykła edycja bez wpisu', 0, count(LMSDB::$instance->inserts));

$GLOBALS['backurl'] = '?m=eventlist';
(new BrajanekHandler)->eventeditAfterSubmit($saved);
check('powrót: zwykła edycja bez zmian', '?m=eventlist', $GLOBALS['backurl']);
(new BrajanekHandler)->eventeditAfterSubmit(array('event' => array('id' => 9, 'brajanek_force' => '1')));
check('powrót: po wymuszonej obsłudze strona startowa', '?m=welcome', $GLOBALS['backurl']);

// --- formularz zaległego wydarzenia
setUpFakes();
LMSDB::$instance->row = $old;
quickClose(array('id' => '9', 'brajanek_force' => '1'));
$form = LMSSmarty::$instance->vars['brajanek_reschedule'];
check('formularz: pole powodu przy zaległym', array(true, true, 5), array($form['overdue'], $form['forced'], $form['days']));
setUpFakes();
LMSDB::$instance->row = $current;
quickClose(array('id' => '9', 'brajanek_force' => '1'));
$form = LMSSmarty::$instance->vars['brajanek_reschedule'];
check('formularz: po przełożeniu bez komunikatu', array(false, false), array($form['overdue'], $form['forced']));
setUpFakes();
LMSDB::$instance->row = $old;
$_POST = array('event' => array('id' => '9'));
(new BrajanekHandler)->eventeditOnLoad();
check('formularz: identyfikator z zapisu', true, LMSSmarty::$instance->vars['brajanek_reschedule']['overdue']);

// --- przesuwanie na liście i harmonogramie
function moveEvent(array $get, $row, $reason_required = true)
{
    setUpFakes();
    LMSDB::$instance->row = $row;
    ConfigHelper::$values['brajanek.require_reschedule_reason'] = $reason_required;
    $_GET = $get;
    try {
        (new TestHandler)->eventMoveOnLoad();
    } catch (RejectException $e) {
        return true;
    }
    return false;
}
$get = array('action' => 'eventmove', 'id' => '9', 'delta' => '86400');
check('przesuwanie: zaległe odrzucone', true, moveEvent($get, $old));
check('przesuwanie: niezaległe przechodzi', false, moveEvent($get, $current));
check('przesuwanie: zamknięte przechodzi', false, moveEvent($get, array('closed' => 1) + $old));
check('przesuwanie: zwykłe otwarcie listy', false, moveEvent(array(), $old));
check('przesuwanie: wyłącznik', false, moveEvent($get, $old, false));

// --- szablon i schemat
$panel = file_get_contents(__DIR__ . '/../templates/welcome/welcome.html');
check('panel: brak ukrywania', false, strpos($panel, 'localStorage') !== false || strpos($panel, 'hide-btn') !== false);
$plugin = file_get_contents(__DIR__ . '/../LMSBrajanekPlugin.php');
preg_match("/PLUGIN_DB_VERSION = '([0-9]{10})'/", $plugin, $version);
foreach (array('pgsql', 'mysql') as $type) {
    $schema = (string) @file_get_contents(__DIR__ . '/../doc/lms.' . $type);
    check("schemat $type: tabela i wersja", true, !empty($version) && strpos($schema, 'CREATE TABLE brajanek_reschedules') !== false
        && strpos($schema, "('dbversion_LMSBrajanekPlugin', '" . $version[1] . "')") !== false);
}

exit($failed ? 1 : 0);
