# LMSBrajanekPlugin

Natrętne powiadomienie o **przeterminowanych, niezamkniętych wydarzeniach z terminarza** na stronie startowej (`?m=welcome`).

## Co robi

- Na stronie startowej pokazuje na górze treści czerwony, migający baner oraz czerwoną ramkę z listą przeterminowanych wydarzeń.
- Przeterminowane = dzień zakończenia (`enddate`, a gdy go brak `date`) minął przed dzisiejszą północą, a `closed = 0`. LMS liczy jako zaległe także trwające wydarzenia wielodniowe, plugin ich nie liczy.
- Lista pokazuje tylko przeterminowane wydarzenia **przypisane do zalogowanego użytkownika** (`eventassignments`). Wydarzenie prywatne widzi tylko jego autor.
- Lista pokazuje do 100 najstarszych wydarzeń. Licznik podaje pełną liczbę.
- Listy nie da się ukryć. Wydarzenie znika z niej po zamknięciu albo przełożeniu.
- Tytuł wydarzenia to link do `?m=eventinfo&id=...` — tam zamyka się wydarzenie.
- Adnotacja nad tabelą: zamykane zgłoszenie musi zawierać informację zwrotną; wydarzenia bez notatki (puste `note`) dostają plakietkę „brak informacji zwrotnej”.
- **Wymuszanie informacji zwrotnej przy zamykaniu** (bez zmian w core): nie można zamknąć wydarzenia bez notatki (`note`). Opis zadania nie wystarcza. Wyłączenie: `brajanek.require_feedback_on_close = false`.
  - Formularz edycji: hook `eventedit_validation_before_submit` blokuje zapis i pokazuje komunikat.
  - Przyciski „Zamknij” i „Zamknij wszystkie” w zgłoszeniu: hook `eventedit_on_load` kieruje do formularza pierwszego wydarzenia bez notatki.
- **Obsługa najstarszego wydarzenia**: strona startowa otwiera formularz najstarszego wydarzenia, które jest zaległe ponad `brajanek.force_after_days` dni (domyślnie 3). Użytkownik zamyka je z notatką albo przekłada. Wystarczy zamknąć lub przełożyć jedno zaległe wydarzenie dziennie. Inne moduły LMS działają bez zmian. Reguła pomija użytkowników bez prawa do edycji wydarzeń. Wyłączenie: `brajanek.force_oldest = false`.
- **Przełożenie zaległego wydarzenia** wymaga powodu i terminu od dziś do `brajanek.max_reschedule_days` dni naprzód (domyślnie 30). Wyłączenie: `brajanek.require_reschedule_reason = false`.
  - Przeciąganie zaległego wydarzenia na liście i harmonogramie jest odrzucane, bo nie pozwala podać powodu.
  - Tabela `brajanek_reschedules` zapisuje, kto, kiedy, z jakiego na jaki termin i dlaczego przełożył wydarzenie. Formularz pokazuje tę historię.
- **Eskalacja**: wydarzenia zaległe o >= `brajanek.escalation_days` (domyślnie 7) dni — osobny czerwony wiersz i plakietka „BARDZO ZALEGŁE”, sortowane na górze listy.
- **Statystyki** nad tabelą: ile wydarzeń zamknął zalogowany użytkownik w tym tygodniu (od poniedziałku) i ile ma zaległych przypisanych.


## Struktura

```
LMSBrajanekPlugin/
├── LMSBrajanekPlugin.php          # klasa pluginu, rejestracja hooków
├── handlers/BrajanekHandler.php   # obsługa hooków
├── templates/welcome/welcome.html # panel na stronie startowej
├── templates/event/eventmodify.html # komunikaty, powód i historia przełożeń w formularzu
├── templates/event/eventlist.html, eventschedule.html # komunikat o odrzuconym przesunięciu
├── doc/lms.pgsql, lms.mysql       # tabela brajanek_reschedules
└── tests/                         # testy PHP, uruchamia je scripts/check.sh
```

## Włączenie

Plugin w katalogu `plugins/` LMS i dopisanie nazwy do `phpui.plugins` (uiconfig/ini), np.:

```
phpui.plugins = LMSBrajanekPlugin
```

Przy pierwszym uruchomieniu LMS sam tworzy tabelę `brajanek_reschedules`. Użytkownik bazy LMS musi mieć prawo do tworzenia tabel.
