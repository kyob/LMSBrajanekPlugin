<!-- workflow-kit:start v0.2.0 — blok zarządzany przez /workflow-update, nie edytuj ręcznie -->
## Workflow (workflow-kit)

Projekt: LMSBrajanekPlugin — plugin LMS+ pokazujący na stronie startowej przeterminowane wydarzenia przypisane do zalogowanego użytkownika, z wymuszaniem informacji zwrotnej przy zamykaniu.

### Komendy
- Weryfikacja całości: `./scripts/check.sh`. Uruchamiaj przed każdym commitem. Hook `Stop` uruchamia ją sam.
- Wdrożenie na SERWER_TESTOWY (SERWER_TESTOWY_LMS): ręcznie przez scp + sudo, tylko po zgodzie człowieka.

### Bramki człowieka
1. Plan: przed kodem przedstaw plan i kryteria akceptacji, czekaj na zgodę. 2. PR: człowiek przegląda i scala. Między bramkami pracuj sam, bez pytań.

### Zasady pracy agenta
- Pracuj od issue. Najpierw przeczytaj kryteria akceptacji. Gdy ich brak, zaproponuj je i czekaj na bramkę planu.
- Najpierw napisz test, który sprawdza kryterium i nie przechodzi. Potem kod.
- Pracuj na gałęzi `agent/<nr-issue>-<krótki-opis>` albo w worktree. Nigdy nie pushuj na `main`.
- Kończ pracę PR-em z opisem: co zmieniono, jak zweryfikowano, link do issue (`Closes #N`).
- Gdy szablon PR ma checklistę, przy każdym punkcie wpisz dowód (plik, test, komenda) albo „nie dotyczy” z powodem. Nie zaznaczaj punktu bez dowodu.
- Nie wyłączaj, nie pomijaj i nie osłabiaj testów, żeby przeszły.
- Pytania do człowieka zbieraj i zadawaj na bramce, nie w trakcie pracy.
- Gdy szablon workflow-kit czegoś nie obejmuje albo przeszkadza, załóż issue w `kyob/workflow-kit` (`gh issue create -R kyob/workflow-kit`). Nie poprawiaj bloku ręcznie.

### Zakazy
- Produkcyjny LMS i hosty HOST_PRODUKCYJNY_LMS / HOST_LMS są zakazane dla agenta — tylko odczyt ręczny, zmiany tylko po zgodzie człowieka. Push na chronione gałęzie i scalanie PR zablokowane.
<!-- workflow-kit:end -->
