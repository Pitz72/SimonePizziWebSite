# Documentazione Progetto — Simone Pizzi Website

Benvenuto nel repository della documentazione. In linea con la filosofia di semplificazione del progetto, abbiamo consolidato tutta la conoscenza operativa in un unico punto di riferimento.

## ⚠️ Prossima sessione: leggere prima questo
- **[Revisione generale del 16/10/2026](AUDIT-2026-10-16.md)** — il sito in PHP letto per intero
  sei settimane dopo il taglio: 0 gravissime, 6 gravi, 16 medie, 16 lievi. **Tutte corrette lo
  stesso giorno** (v1.30.0, [changelog](changelogs/v1.30.0.md)); in fondo alla revisione, che
  cosa resta a Simone.
- [Consegna del 07/09/2026 — migrazione a PHP puro](2026-09-07-consegna-migrazione-php-puro.md) —
  il piano della migrazione, oggi conclusa. Il racconto di ogni scelta sta in
  `design/2026-09-proposte/DECISIONI.md`.

## ✉️ Messaggistica (30/09/2026)
- **[Messaggistica: niente email in pagina](2026-09-30-messaggistica.md)** — il modulo contatti,
  le risposte dal pannello e la pagina `/messaggio`, portati dal Festival. Cosa mettere in
  `api/config.php` prima del caricamento, e come si prova (`docs/collaudo/prova-messaggi.sh`).

## 📌 Backlog e pianificazione
Il documento vivo su che cosa manca è la **roadmap**:
- **[Roadmap](25-04-2026-roadmap.md)** — difetti noti, da sviluppare, da valutare, chiuse per scelta. Riscritta e
  verificata voce per voce il 30/12/2026.

> Nota storica: `archive/MASTER_PLAN.md` è stato il documento di riferimento fino
> alla v1.11.1 ed è oggi **chiuso e archiviato**. Racconta com'è nato il progetto,
> non cosa resta da fare: non aggiornarlo, aggiornare la roadmap.

## 🔐 Dati personali
- **[Registro dei trattamenti](GDPR-REGISTRO-TRATTAMENTI.md)** — che cosa fa il sito dei dati, i fornitori, che cosa resta da verificare (art. 30 GDPR). Il repository è pubblico: niente dati anagrafici.

## 📂 Struttura Documentale
- **[Changelogs (changelogs/)](changelogs/)**: Lo storico dettagliato di tutte le versioni rilasciate.
- **[Nota di Miglioramento SEO](Nota_Miglioramento_SEO.md)**: Analisi dei problemi SEO risolti e delle sfide future.
- **[Archive (archive/)](archive/)**: Documenti di analisi passate, vecchie roadmap e studi tecnici archiviati.

---
*Ultimo aggiornamento: 30 dicembre 2026 — v1.39.0 ([changelog](changelogs/v1.39.0.md))*
