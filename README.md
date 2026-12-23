# LMSBrajanekPlugin

Natrętne powiadomienie o **przeterminowanych, niezamkniętych wydarzeniach z terminarza** na stronie startowej (`?m=welcome`).

## Co robi

- Na stronie startowej pokazuje na górze treści czerwony, migający baner oraz czerwoną ramkę z listą przeterminowanych wydarzeń.
- Przeterminowane = dzień zakończenia (`enddate`, a gdy go brak `date`) minął przed dzisiejszą północą, a `closed = 0`. LMS liczy jako zaległe także trwające wydarzenia wielodniowe, plugin ich nie liczy.
- Lista pokazuje tylko przeterminowane wydarzenia **przypisane do zalogowanego użytkownika** (`eventassignments`). Wydarzenie prywatne widzi tylko jego autor.
- Lista pokazuje do 100 najstarszych wydarzeń. Licznik podaje pełną liczbę.
- Przycisk „Ukryj” chowa wiersz tylko w bieżącej przeglądarce (`localStorage`), osobno dla każdego użytkownika LMS.
- Tytuł wydarzenia to link do `?m=eventinfo&id=...` — tam zamyka się wydarzenie.
- Adnotacja nad tabelą: zamykane zgłoszenie musi zawierać informację zwrotną; wydarzenia bez notatki (puste `note`) dostają plakietkę „brak informacji zwrotnej”.
- **Wymuszanie informacji zwrotnej przy zamykaniu** (bez zmian w core): nie można zamknąć wydarzenia bez notatki (`note`). Opis zadania nie wystarcza. Wyłączenie: `brajanek.require_feedback_on_close = false`.
  - Formularz edycji: hook `eventedit_validation_before_submit` blokuje zapis i pokazuje komunikat.
  - Przyciski „Zamknij” i „Zamknij wszystkie” w zgłoszeniu: hook `eventedit_on_load` kieruje do formularza pierwszego wydarzenia bez notatki.
- **Eskalacja**: wydarzenia zaległe o >= `brajanek.escalation_days` (domyślnie 7) dni — osobny czerwony wiersz i plakietka „BARDZO ZALEGŁE”, sortowane na górze listy.
- **Statystyki** nad tabelą: ile wydarzeń zamknął zalogowany użytkownik w tym tygodniu (od poniedziałku) i ile ma zaległych przypisanych.


## Struktura

```
LMSBrajanekPlugin/
├── LMSBrajanekPlugin.php          # klasa pluginu, rejestracja hooków
├── handlers/BrajanekHandler.php   # obsługa hooków
├── templates/welcome/welcome.html # panel na stronie startowej
├── templates/event/eventmodify.html # komunikat o braku notatki w formularzu
└── tests/                         # testy PHP i JS, uruchamia je scripts/check.sh
```

## Włączenie

Plugin w katalogu `plugins/` LMS i dopisanie nazwy do `phpui.plugins` (uiconfig/ini), np.:

```
phpui.plugins = LMSBrajanekPlugin
```
