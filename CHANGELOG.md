# CHANGELOG

## v1.0.0 (2026-12-16)

- Pierwsze wydanie: baner + lista przeterminowanych wydarzeń przypisanych do zalogowanego użytkownika na stronie startowej LMS.
- Wymuszanie informacji zwrotnej przy zamykaniu wydarzenia (hook `eventedit_validation_before_submit`).
- Eskalacja wizualna wydarzeń bardzo zaległych (`brajanek.escalation_days`, domyślnie 7).
- Statystyki: zamknięte w tym tygodniu vs zaległe przypisane.
- Adnotacja o informacji zwrotnej + plakietka „brak informacji zwrotnej”.
