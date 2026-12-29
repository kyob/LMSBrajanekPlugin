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
- **Stałe powiadomienie dla wybranych użytkowników**: `brajanek.persistent_users` zawiera ID użytkowników po przecinku, np. `2,7,15`. Na dole każdej strony LMS widzą oni czerwony pasek z liczbą zaległych i linkiem do najstarszego wydarzenia. Krawędź nad paskiem ma 1 px na każde zaległe wydarzenie, najwyżej 1/3 wysokości ekranu. Paska nie da się zamknąć. Znika, gdy użytkownik nie ma zaległych. Domyślnie lista jest pusta.
- **Dzienna norma** dla użytkowników z `brajanek.persistent_users`: codziennie muszą zamknąć `brajanek.daily_close_quota` zaległych wydarzeń (domyślnie 5). Do tego czasu każda strona LMS otwiera ich najstarsze zaległe wydarzenie. Wartość `0` wyłącza normę i poniższe reguły.
  - Dostępne zostają: wydarzenie, klient, zgłoszenie, zmiana hasła i wylogowanie. Zapis formularzy i wyskakujące okna działają.
  - Przełożenie nie liczy się do normy. Zamkniętego wydarzenia nie można zmienić ani otworzyć przed wykonaniem normy.
  - Notatka przy zamykaniu musi mieć co najmniej 15 znaków. Użytkownik nie może wypisać się z zaległego wydarzenia.
- **Eskalacja**: wydarzenia zaległe o >= `brajanek.escalation_days` (domyślnie 7) dni — osobny czerwony wiersz i plakietka „BARDZO ZALEGŁE”, sortowane na górze listy.
- **Statystyki** nad tabelą: ile wydarzeń zamknął zalogowany użytkownik w tym tygodniu (od poniedziałku) i ile ma zaległych przypisanych.


## Struktura

```
LMSBrajanekPlugin/
├── LMSBrajanekPlugin.php          # klasa pluginu, rejestracja hooków
├── handlers/BrajanekHandler.php   # obsługa hooków
├── templates/welcome/welcome.html # panel na stronie startowej
├── templates/footer.html          # pasek na każdej stronie dla wybranych użytkowników
├── templates/event/eventmodify.html # komunikat o braku notatki w formularzu
└── tests/                         # testy PHP, uruchamia je scripts/check.sh
```

## Włączenie

Plugin w katalogu `plugins/` LMS i dopisanie nazwy do `phpui.plugins` (uiconfig/ini), np.:

```
phpui.plugins = LMSBrajanekPlugin
```

Plugin nie tworzy tabel i nic nie zapisuje do bazy. Wersja rozwojowa z grudnia 2026 tworzyła tabelę `brajanek_reschedules`. Plugin już jej nie używa i jej nie usuwa.

Po wgraniu lub aktualizacji pluginu usuń skompilowane szablony LMS (`templates_c/*.php`). Bez tego pasek na dole stron się nie pojawi, bo LMS nie wykrywa nowego szablonu `footer.html`.
