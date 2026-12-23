# CHANGELOG

## Nieopublikowane

- Blokada zamykania bez notatki obejmuje przyciski „Zamknij” i „Zamknij wszystkie”. Wcześniej działała tylko w formularzu.
- Informacją zwrotną jest tylko pole `note`. Formularz pokazuje powód blokady.
- Edycja wydarzenia zamkniętego wcześniej nie wymaga notatki.
- Nieaktualne ukryte wydarzenia nie zaniżają licznika i nie chowają panelu.
- Licznik jest poprawny przy ponad 100 zaległościach.
- Zaległość liczy się od północy po dniu zakończenia.
- Wydarzenie prywatne widzi tylko jego autor.
- Statystyka tygodnia liczy od poniedziałku.
- Ukryte wydarzenia są osobne dla każdego użytkownika LMS.
- Dodane testy PHP i JS.

## v1.0.0 (2026-12-16)

- Pierwsze wydanie: baner + lista przeterminowanych wydarzeń przypisanych do zalogowanego użytkownika na stronie startowej LMS.
- Wymuszanie informacji zwrotnej przy zamykaniu wydarzenia (hook `eventedit_validation_before_submit`).
- Eskalacja wizualna wydarzeń bardzo zaległych (`brajanek.escalation_days`, domyślnie 7).
- Statystyki: zamknięte w tym tygodniu vs zaległe przypisane.
- Adnotacja o informacji zwrotnej + plakietka „brak informacji zwrotnej”.
