<!-- workflow-kit-template: github/pull_request_template.md v0.2.0 -->
## Co zmieniono

## Jak zweryfikowano

Closes #

## Bezpieczeństwo

Przy każdym punkcie wpisz dowód (plik, test, komenda) albo „nie dotyczy” z powodem. Samo zaznaczenie nie wystarcza.

- [ ] Uwierzytelnianie: nowe ścieżki wymagają logowania.
- [ ] Autoryzacja: użytkownik widzi i zmienia tylko swoje dane, role sprawdza serwer.
- [ ] Walidacja wejścia: serwer sprawdza typ, zakres i długość danych.
- [ ] SQL injection: zapytania z parametrami, bez sklejania tekstu.
- [ ] XSS: dane w szablonach są escapowane.
- [ ] CSRF: formularze i żądania zmieniające stan mają token.
- [ ] Sekrety: brak haseł i kluczy w kodzie, konfiguracja ze zmiennych środowiskowych.
- [ ] Obsługa błędów: użytkownik nie widzi stack trace ani danych wewnętrznych.
- [ ] Migracje: zmiana bazy ma migrację i działa na kopii danych.
- [ ] Plan wycofania: jak cofnąć tę zmianę.
