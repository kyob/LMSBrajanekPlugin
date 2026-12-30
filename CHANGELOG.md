# CHANGELOG

## Nieopublikowane

- Klasy zastępcze z testów nie trafiają do autoloadera LMS. Wcześniej `composer dump-autoload` powodował HTTP 500.
- Po zapisie wydarzenia LMS nie wraca do pustego formularza edycji.
- Dzienna norma dla `brajanek.persistent_users`: LMS jest zablokowany do zamknięcia `brajanek.daily_close_quota` zaległych wydarzeń (domyślnie 5).
- Nowa opcja `brajanek.persistent_users`: stały pasek o zaległych na każdej stronie LMS dla wybranych użytkowników. Krawędź nad paskiem rośnie z liczbą zaległych.
- Usunięty przycisk „Ukryj”. Wydarzenia ukryte wcześniej wracają na listę.
- Plugin nie tworzy tabel w bazie. Usunięte: tabela `brajanek_reschedules`, powód, limit i historia przełożeń, blokada przeciągania, przekierowanie do najstarszego wydarzenia.
- Blokada zamykania bez notatki obejmuje przyciski „Zamknij” i „Zamknij wszystkie”. Wcześniej działała tylko w formularzu.
- Informacją zwrotną jest tylko pole `note`. Formularz pokazuje powód blokady.
- Edycja wydarzenia zamkniętego wcześniej nie wymaga notatki.
- Licznik jest poprawny przy ponad 100 zaległościach.
- Zaległość liczy się od północy po dniu zakończenia.
- Wydarzenie prywatne widzi tylko jego autor.
- Statystyka tygodnia liczy od poniedziałku.
- Dodane testy PHP.

## v1.0.0 (2026-12-16)

- Pierwsze wydanie: baner + lista przeterminowanych wydarzeń przypisanych do zalogowanego użytkownika na stronie startowej LMS.
- Wymuszanie informacji zwrotnej przy zamykaniu wydarzenia (hook `eventedit_validation_before_submit`).
- Eskalacja wizualna wydarzeń bardzo zaległych (`brajanek.escalation_days`, domyślnie 7).
- Statystyki: zamknięte w tym tygodniu vs zaległe przypisane.
- Adnotacja o informacji zwrotnej + plakietka „brak informacji zwrotnej”.
