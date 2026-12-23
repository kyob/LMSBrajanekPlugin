# CHANGELOG

## Nieopublikowane

- Usunięty przycisk „Ukryj”. Wydarzenia ukryte wcześniej wracają na listę.
- Strona startowa otwiera najstarsze wydarzenie zaległe ponad 3 dni, dopóki użytkownik nie obsłuży jednego danego dnia.
- Przełożenie zaległego wydarzenia wymaga powodu i terminu do 30 dni naprzód.
- Nowa tabela `brajanek_reschedules` z historią przełożeń.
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
