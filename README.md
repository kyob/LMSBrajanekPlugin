# LMSBrajanekPlugin

Natrętne powiadomienie o **przeterminowanych, niezamkniętych wydarzeniach z terminarza** na stronie startowej (`?m=welcome`).

## Co robi

- Na stronie startowej pokazuje czerwony, migający baner na stałe przyklejony do góry ekranu oraz czerwoną ramkę z listą przeterminowanych wydarzeń.
- Przeterminowane = czas zakończenia wydarzenia (`enddate`/`date` + `endtime`) już minął, a `closed = 0`.
- Lista pokazuje tylko przeterminowane wydarzenia **przypisane do zalogowanego użytkownika** (`eventassignments`), jak wskaźnik „overdue” w core LMS.
- Tytuł wydarzenia to link do `?m=eventinfo&id=...` — tam opisuje się wykonanie i zamyka wydarzenie (bez przycisku szybkiego zamykania, żeby zgłoszenie miało informację co zostało zrobione).
- Adnotacja nad tabelą: zamykane zgłoszenie musi zawierać informację zwrotną; wydarzenia bez opisu/notatki (`note` i `description` puste) dostają plakietkę „brak informacji zwrotnej”.
- **Wymuszanie informacji zwrotnej przy zamykaniu** (hook `eventedit_validation_before_submit`, bez zmian w core): zamknięcie wydarzenia bez opisu/notatki jest blokowane komunikatem. Wyłączenie: `brajanek.require_feedback_on_close = false`.
- **Eskalacja**: wydarzenia zaległe o >= `brajanek.escalation_days` (domyślnie 7) dni — osobny czerwony wiersz i plakietka „BARDZO ZALEGŁE”, sortowane na górze listy.
- **Statystyki** nad tabelą: ile wydarzeń zamknął zalogowany użytkownik w tym tygodniu i ile ma zaległych przypisanych.


## Struktura

```
LMSBrajanekPlugin/
├── LMSBrajanekPlugin.php          # klasa pluginu, rejestracja hooków
├── handlers/BrajanekHandler.php   # smarty_initialized, welcome_before_module_display
└── templates/welcome/welcome.html # blok extra-panel na stronie startowej
```

## Włączenie

Plugin w katalogu `plugins/` LMS i dopisanie nazwy do `phpui.plugins` (uiconfig/ini), np.:

```
phpui.plugins = LMSBrajanekPlugin
```
