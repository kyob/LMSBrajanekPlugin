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
    public $oldest = null;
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
        if (strpos($sql, 'SELECT events.id') === 0) {
            return $this->oldest;
        }
        return $this->total;
    }
}

class Smarty
{
    private $template_dirs = array('lms');
    public function getTemplateDir()
    {
        return $this->template_dirs;
    }
    public function setTemplateDir($dirs)
    {
        $this->template_dirs = $dirs;
    }
}

class LMSSmarty extends Smarty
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

define('PLUGINS_DIR', '/plugins');
class LMSBrajanekPlugin
{
    const PLUGIN_DIRECTORY_NAME = 'LMSBrajanekPlugin';
}

require __DIR__ . '/../handlers/BrajanekHandler.php';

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
    $GLOBALS['SESSION'] = new FakeSession;
    $_GET = array();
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

// --- przełożenie zaległego wydarzenia: plugin nie ingeruje
setUpFakes(array(array('closed' => 0)));
check('przełożenie: przechodzi bez powodu', false, blocked(array('id' => 1, 'begin' => '2030/01/01 10:00', 'end' => '2030/01/01 11:00', 'note' => '')));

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

// --- stałe powiadomienie dla wybranych użytkowników (zalogowany ma ID 7)
function persistentBar($users, $total = 5)
{
    setUpFakes();
    LMSDB::$instance->total = $total;
    LMSDB::$instance->oldest = 11;
    if ($users !== null) {
        ConfigHelper::$values['brajanek.persistent_users'] = $users;
    }
    (new BrajanekHandler)->smartyInit(LMSSmarty::$instance);
    return isset(LMSSmarty::$instance->vars['brajanek_persistent']) ? LMSSmarty::$instance->vars['brajanek_persistent'] : null;
}
$bar = array('total' => 5, 'oldest_id' => 11);
check('pasek: użytkownik z listy', $bar, persistentBar('2,7,15'));
check('pasek: ten sam warunek co w panelu', array(array($today, $today), true),
    array(LMSDB::$instance->queries[0][1], strpos(LMSDB::$instance->queries[0][0], 'events.private = 0 OR events.userid = 7') !== false));
check('pasek: katalog szablonów pluginu', '/plugins/LMSBrajanekPlugin/templates', LMSSmarty::$instance->getTemplateDir()[0]);
check('pasek: spacje i błędne wpisy', $bar, persistentBar(' abc, ,7 ; -3'));
foreach (array('brak zmiennej' => null, 'pusta' => '', 'inny użytkownik' => '2,15', 'podobne ID' => '77,17,7a,-7') as $case => $users) {
    check("pasek: $case", array(null, 0), array(persistentBar($users), count(LMSDB::$instance->queries)));
}
check('pasek: brak zaległych', null, persistentBar('7', 0));
$footer = file_get_contents(__DIR__ . '/../templates/footer.html');
check('pasek: krawędź 1 px na wydarzenie, najwyżej 1/3 ekranu', true,
    strpos($footer, '--brajanek-edge: min({$brajanek_persistent.total}px, 33vh)') !== false);

// --- szablon
$panel = file_get_contents(__DIR__ . '/../templates/welcome/welcome.html');
check('panel: brak ukrywania', false, strpos($panel, 'localStorage') !== false || strpos($panel, 'hide-btn') !== false);

// --- plugin nie zmienia bazy
$root = __DIR__ . '/..';
check('baza: brak plików schematu', array(), glob($root . '/doc/lms.*'));
$sources = array_merge(array($root . '/LMSBrajanekPlugin.php'), glob($root . '/handlers/*.php'), glob($root . '/templates/*.html'), glob($root . '/templates/*/*.html'));
$code = implode("\n", array_map('file_get_contents', $sources));
check('baza: brak wersji schematu i tabeli', 0, preg_match('/PLUGIN_DB_?VERSION|brajanek_reschedule/', $code));
check('baza: brak zapisu', 0, preg_match('/->Execute\(|INSERT INTO|DELETE FROM|UPDATE \w+ SET/i', $code));
preg_match_all("/'method' => '(\w+)'/", $code, $methods);
check('hooki: metody istnieją', array(), array_values(array_diff($methods[1], get_class_methods('BrajanekHandler'))));

exit($failed ? 1 : 0);
