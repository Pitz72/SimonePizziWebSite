# Roadmap Evolutiva — Simone Pizzi Website

> **Archiviata il 30 dicembre 2026.** Era ferma alla v1.28.0: molte voci segnate aperte erano già fatte. Quella viva è
> [`docs/25-04-2026-roadmap.md`](../25-04-2026-roadmap.md). Qui restano la storia e i ragionamenti.

**Creata:** 25 Aprile 2026 · **Ultimo aggiornamento:** 3 Ottobre 2026
**Versione corrente:** 1.28.0

> Questo è il documento vivo del backlog. `docs/archive/MASTER_PLAN.md` è chiuso
> alla v1.11.1 e va letto solo come storia del progetto.

---

## ✉️ Dalla sessione del 30/09/2026 — messaggistica, da fare nelle prossime

Il sistema di messaggistica è **in produzione e provato** (vedi
[2026-09-30-messaggistica.md](2026-09-30-messaggistica.md)). Questo è quello che è rimasto fuori, in
ordine di priorità.

### Da fare

1. **Pagina «Scrivi e invia» per la newsletter** 🔴 — `admin/newsletter.php` elenca gli iscritti ma
   non ha nessun modo di scrivere e spedire: l'invio esiste solo come `api/newsletter_send.php`, nato
   per il pannello React, e dal taglio del 7 settembre nessuna schermata lo chiama. L'ultima
   newsletter è di agosto. Serve: oggetto e corpo, **anteprima**, invio di prova a una sola casella,
   invio a tutti i confermati con conferma esplicita, archivio degli invii (`newsletter_send`). Deve
   usare `manda_posta()` (`lib/mailer.php`) e non `mail()`. Il piè di pagina dell'email rimanda già
   al modulo dei contatti. Attenzione al tetto giornaliero di Gmail (nell'ordine del mezzo migliaio)
   e al tempo massimo di esecuzione di PHP: con molti iscritti l'invio va spezzato a lotti.
2. **Provare dal pannello di produzione le azioni in blocco** 🟠 — caselle, «Seleziona tutti»,
   «Segna come letti», «Archivia», «Elimina selezionati». Sono provate in locale (34 prove in
   `docs/collaudo/prova-messaggi.sh`) ma Claude non ha la password del pannello vero.
   *Azione di Simone.* Nell'elenco c'è ancora il messaggio «PROVA - puoi eliminarmi»: si
   cancella con la nuova casella, ed è la prova stessa.
3. **Cancellare i vecchi backup del deploy** 🟡 — `carica.py` ora li mette in `~/backup-sito/DATA/`,
   fuori dal sito, ma non li toglie mai: a ogni caricamento se ne aggiunge una cartella. Regola da
   scrivere nello stesso script: tenere gli ultimi N, o quelli degli ultimi 30 giorni.
4. **La CSP sovrascritta dal server e gli iframe YouTube bloccati** ✅ — *Risolto il 03/10/2026 (v1.28.0)*.
   Ripristinata la sovrascrittura esplicita in `.htaccess` con `Header always unset Content-Security-Policy`
   e reinserimento della policy con `frame-src https://www.youtube-nocookie.com https://www.youtube.com`,
   sbloccando i video incorporati in tutto il sito.
5. **Decidere il Reply-To delle email** 🟡 — oggi le risposte del modulo e la newsletter portano come
   Reply-To l'indirizzo Proton di Simone (`MAIL_INFO`), come rete di sicurezza per chi preme
   «Rispondi» invece del pulsante. Non compare in nessuna pagina, ma un programma di posta lo vede.
   Se si vuole che non compaia nemmeno lì: togliere `reply_to` in `contatti_rispondi_da_pannello()` e
   in `newsletter_send.php`; chi risponde scrive alla Gmail del mittente.
6. **Un mittente del dominio, non Gmail** 🟡 — le email partono da `pizzisimone1972@gmail.com` (password
   per app «sito simonepizzi», in `.secrets/smtp.txt` e nel `api/config.php` del server). Funziona e
   arriva, ma il mittente visibile è Gmail. Se un giorno si vuole una casella DreamHost su
   `runtimeradio.it` (per esempio `sito@runtimeradio.it`, creata dal pannello DreamHost; quella del
   Festival, `sender@`, è del Festival): si cambiano le quattro costanti `SMTP_*` nel `config.php`
   del server. **`configura_posta.py` aggiunge solo le costanti che mancano, non sostituisce quelle
   presenti:** per un cambio va esteso o fatto a mano. Se la password per app di Gmail si revoca, la
   posta si ferma senza un errore visibile: il primo sintomo è «Risposta salvata, ma l'invio è
   fallito» nel pannello.

### Da valutare

7. **Coda e tetto orario del Festival** (`mail_queue`, contatore dell'ora) — non portati di
   proposito, la posta qui è poca. Da riconsiderare solo se la newsletter cresce o se Gmail comincia a
   rifiutare. Il pezzo è in `FDCA-PHP/public/lib/mailer.php`.
8. **Rileggere con Simone il tono dell'articolo 15** (Ecosystem.runtime) — parla con la voce di
   Runtime («scrivici», «le nostre porte sono aperte») e adesso rimanda al modulo di questo sito.
   La frase è quella di prima, con il link al posto dei due indirizzi: se il tono non torna, si
   riscrive a mano.
9. **Un collaudo di produzione del modulo** — `prova-produzione.sh` non prova il giro dei messaggi,
   perché scriverebbe nel database vero. Un messaggio etichettato e cancellato subito dal pannello
   potrebbe entrare nelle prove periodiche.

### Fatto nella stessa sessione (per memoria)

Modulo `/contatti` (prima senza nessun gestore), risposte dal pannello, pagina `/messaggio` con gettone
(60 giorni), SMTP autenticato, conservazione a **6 mesi** con pulizia automatica, azioni in blocco
nell'elenco, indirizzi tolti da pagine, privacy, quattro testi e tre pulsanti di articoli, backup del
deploy fuori dalla cartella pubblica, `/privacy` e `/cookie-policy` di nuovo raggiungibili.

---

## 🔧 Minori aperti (non urgenti)

- **Coda lunga dei tag** 🟡 — dopo l'unione restano **219 tag usati una volta
  sola** e 3 orfani a zero articoli (`Pizzi`, `multibot`, `servizi`). La v1.27.0 ha
  tolto la *causa* (il pannello SEO che premiava gli hashtag), non gli effetti già
  in archivio. Stesso strumento: `scripts/server-tools/unisci_tag_doppioni.php`.
- **Inviare la sitemap da Google Search Console** — `sitemap.xml` risponde `200`,
  `text/xml; charset=utf-8`, 160 URL. Contenuto corretto. Dominio già verificato.
  *Azione di Simone, serve il suo account Google.* **Prima di inviarla, leggere i
  due difetti qui sotto:** il primo la rende stantia proprio agli occhi di Google.
- **`sitemap.xml` esce con `Cache-Control: max-age=172800`** 🟠 — *trovato il
  20/08/2026.* È la stessa sporcizia iniettata dalla config a monte della docroot
  che nella v1.26.0 è stata ripulita su `/api/` con un `.htaccess` figlio. Qui non
  è stata ripulita: la sitemap dichiara ai crawler di essere valida per **48 ore**.
  Il commento in `public/.htaccess` dice che la sitemap è dinamica «senza bisogno
  di prerendering manuale» — e questo header rema contro. Fix presumibilmente
  identico a quello di `/api/`: `ExpiresActive Off` + `Header always unset`.
- **Due anomalie nella sitemap, causa non ancora trovata** 🟡 — *trovate il
  20/08/2026, entrambe preesistenti.*
  (a) `/esposizione-narrative-rpg-engine` esce con `<lastmod>2026-08-21</lastmod>`,
  cioè **una data futura**: `public/sitemap.php:105` usa `updated_at`, e su
  quell'articolo `updated_at` è avanti. Google tratta con sospetto un lastmod nel
  futuro. Da capire se è un dato sporco o come ci è finito.
  (b) il tag `feeddownloader` ha 3 articoli pubblicati secondo `tags.php`, cioè
  esattamente la soglia `TAG_INDEX_MIN_ARTICLES`, **ma non compare in sitemap**.
  Le due query sembrano equivalenti: non ho trovato la differenza.
- **`sitemap.php` e `search.php` non impostano `Europe/Rome`** 🟡 — sono gli unici
  due punti d'ingresso PHP che non lo fanno (`tags.php`, `index.php`,
  `articles.php`, `rss.php` sì). Se il default del server è UTC, `$now` resta
  indietro di due ore e un articolo appena uscito è invisibile alla sitemap finché
  non passa quel tempo. Da verificare: potrebbe essere la causa di (b).
- **`/robots.txt` scavalcato da DreamHost** — riconfermato il 20/08/2026: quello
  servito è la versione edge, con le disallow stale (`/wp-admin/`, `/backup/`) e
  **senza la riga `Sitemap:`**. Non risolvibile da codice: serve il pannello
  DreamHost o un ticket. Impatto basso. **Rinviato per scelta.**
- **Anteprime Facebook** — il Sharing Debugger riceve HTTP 418 da DreamShield.
  Decisione presa: ignorare.
- **`sharp` è una dipendenza fantasma** 🟡 — sta in `devDependencies` ma non è
  importata da nessun file del progetto (verificato il 20/08/2026). La pipeline
  immagini vera è GD dentro `public/api/upload.php`. Da rimuovere, o da usare
  davvero: oggi è solo peso in `node_modules` e una premessa sbagliata in questa
  stessa roadmap (vedi *Crop copertina*).

---

## ✅ Completato

- **Automazione Prerendering** (v1.12.0) — Dynamic Rendering on-demand elimina i file statici
- **Bug Robots.txt** (v1.12.0) — `robots.php` servito sempre incondizionatamente da `.htaccess`
- **Sitemap Dinamica** (v1.12.0) — `sitemap.php` real-time con `<lastmod>` e sottocategorie
- **Conformità GDPR** (v1.12.1) — `privacy.php`, `cookie-policy.php`, banner JS, link Footer e form contatti
- **Reazioni agli Articoli** (v1.13.0) — 5 tipi con SVG cross-platform, toggle, optimistic update, rate limiting, GDPR-compliant
- **SEO Score & Analytics Articolo** (v1.14.0) — Pannello SEO real-time e grafici visualizzazioni per-articolo nell'editor admin
- **Statistiche Reazioni in Dashboard** (v1.14.0) — Riepilogo globale engagement (totali e per articolo) nell'area admin
- **Full Content Exporter** (v1.14.1) — Esportazione selettiva in ZIP di Database, Immagini e Documenti dall'area admin.
- **Riorganizzazione Media & UX Export** (v1.14.2) — Suddivisione `/uploads/` in sottocartelle, fix "pagina nera" con overlay di caricamento e download via Blob.
- **Pin articolo per categoria, YouTube embed, fix cache** (v1.18.0)
- **Security hardening completo** (v1.19.0) — 11 punti, vedi changelog dedicato
- **Editor Tiptap migliorato + dashboard analytics estesa** (v1.20.0)
- **Sezione Messaggi nel pannello admin** (v1.21.0)
- **Tempo di lettura stimato** (v1.22.0)
- **Soft-404 SEO reali + redirect vecchie categorie** (v1.23.0)
- **Articoli correlati in fondo all'articolo** (v1.24.0)
- **Correttezza contenuti** (v1.25.0) — `no-store` sugli endpoint pubblici, badge "Nascosto", fix SEO `cover_url`
- **Pagina Tag, Anteprima bozze, Duplica articolo, Slug editabile, Bulk actions, Table of Contents** (v1.26.0)
- **Riforma dei tag** (v1.27.0) — il pannello SEO non premia più gli hashtag; conteggi onesti, slug allineato alla rinomina, punteggio parola chiave in tre controlli separati
- **Unione dei tag doppioni** ✅ *20 Agosto 2026* — non erano due coppie ma **22 gruppi**: 316 tag → 294, 35 righe di `article_tags` spostate. Eseguita in produzione con `scripts/server-tools/unisci_tag_doppioni.php` + il runner `esegui_unione_tag.py` (carica, esegue, cancella, verifica il 404). Verificato dopo: zero gruppi di doppioni rimasti, ricerca testuale funzionante sui nomi uniti, pagine `/tag/` sopravvissute a 200 e assorbite a 404. Effetto collaterale utile: 5 tag hanno superato la soglia di indicizzazione grazie al consolidamento.
- **Verifiche post-deploy dei due minori** ✅ *20 Agosto 2026* — `/api/navigation.php` restituisce un solo `Cache-Control: no-store` e nessun `Expires` (l'`.htaccess` figlio ha avuto la meglio sulla config a monte); `/?utm_source=test` risponde `200`. Entrambi i fix reggono in produzione.

---

## 🏗 Infrastruttura & Architettura

1. **Framework Backend** ⏸️ *SOSPESO* — Valutare migrazione API verso Laravel o Slim per routing strutturato, middleware e test. Costo sproporzionato per traffico attuale; da rivalutare se il progetto evolve verso un CMS multi-utente o API pubbliche.
2. **PWA & Offline Support** — Trasformare il sito in una Progressive Web App per consultazione offline (modalità fiera/presentazione).
3. **WebSocket** — Notifiche push istantanee lato admin per nuovi messaggi e iscrizioni newsletter.

---

## 📈 SEO & Analytics

1. **Integrazione Google Search Console** — Collegare la dashboard admin alle API GSC per monitorare query e posizionamento senza uscire dal CMS.
2. ~~**SEO Score per Articolo**~~ ✅ **COMPLETATO in v1.14.0** — Indicatore visivo real-time: lunghezza title/desc, keyword, immagini.
3. ~~**Grafico visualizzazioni per articolo**~~ ✅ **COMPLETATO in v1.14.0** — Grafico storico 30gg integrato nell'editor (Line Chart).
4. ~~**Statistiche Reazioni in Dashboard**~~ ✅ **COMPLETATO in v1.14.0** — Card totali, grafico distribuzione per tipo e classifica articoli più votati.

---

## 🔐 Sicurezza & Gestione

1. **Autenticazione a Due Fattori (2FA)** — Aggiungere TOTP (es. Google Authenticator) per l'accesso admin.
2. **Multi-utente con Ruoli** — Ruoli Autore (bozze), Editor (pubblica), Admin (tutto). Include log accessi con IP e timestamp.
3. **Test Automatizzati** — Unit test (PHPUnit/Jest) e test d'integrazione (Cypress/Playwright) per prevenire regressioni.

---

## 🎨 UX Visitatore

1. ~~**Tempo di lettura stimato**~~ ✅ **COMPLETATO in v1.22.0** — Badge "X min di lettura" nell'header articolo, calcolato sul conteggio parole del contenuto (media 200 parole/minuto).
2. ~~**Articoli Correlati**~~ ✅ **COMPLETATO in v1.24.0** — 3 card "Continua a leggere" in fondo all'articolo, stessa categoria, escludendo l'articolo corrente.
3. ~~**Pagina Tag** (`/tag/slug`)~~ ✅ **COMPLETATO in v1.26.0** — Rotta React, loader con 404 reale su tag inesistente o vuoto, endpoint `tags.php?slug=`, JSON-LD `CollectionPage`, corpo per crawler e voci in sitemap.
4. ~~**Reazioni agli Articoli**~~ ✅ **COMPLETATO in v1.13.0** — 5 reazioni con SVG cross-platform (thumb/heart/fire/think/game), toggle con optimistic update, rate limiting PHP, hash SHA256 anonimo GDPR-compliant.
5. **Commenti** 🟠 — Sistema commenti moderato. Opzione consigliata: Giscus (GitHub Discussions, zero tracking, gratis). Alternativa: sistema custom PHP leggero. *Prerequisito: sistema reazioni già rodato.*
6. ~~**Table of Contents**~~ ✅ **COMPLETATO in v1.26.0** — Sidebar sticky con scroll-spy da 1280px in su, pannello collassabile sotto; scroll animato al click.
7. **Archivio Cronologico** (`/archivio`) 🟡 — Articoli raggruppati per anno e mese, stile "journal".
8. **Modalità Lettura "Focus"** 🟡 — Toggle che nasconde Header/Footer, aumenta font, sfondo neutro.
9. **Localizzazione (i18n)** 🟡 — Supporto multi-lingua, priorità versione inglese.
10. **Light Mode** 🟡 — Tema chiaro alternativo per accessibilità.
11. **Ottimizzazione Media Dinamica** 🟡 — Servizio immagini con `srcset` dinamico per dimensioni schermo.

---

## 🔧 UX Amministratore

1. ~~**Anteprima Articolo**~~ ✅ **COMPLETATO in v1.26.0** — `?preview=1` gated sulla sessione admin, sempre `noindex`, visita non conteggiata, banner in pagina.
2. ~~**Duplica Articolo**~~ ✅ **COMPLETATO in v1.26.0** — Copia come bozza con i tag, apre l'editor della copia. Vetrina e pin non vengono duplicati.
3. ~~**Slug Editor Manuale**~~ ✅ **COMPLETATO in v1.26.0** — Campo slug con normalizzazione e unicità lato server; se cambia su un articolo pubblicato l'editor fornisce la riga di redirect 301 da incollare in `.htaccess`.
4. ~~**Bulk Actions**~~ ✅ **COMPLETATO in v1.26.0** — Selezione multipla con pubblica / metti in bozza / elimina.
5. **Crop/Resize Immagine di Copertina** 🟠 — Crop diretto nell'admin. *Attenzione:* Sharp **non** è utilizzabile come si era annotato — è una devDependency mai importata, e girerebbe comunque a build time, non sull'upload. La strada giusta è il crop lato client (canvas → `toBlob`), che carica un'immagine già tagliata: `upload.php` non va toccato, perché ridimensiona sopra i 1920px e converte in WebP a prescindere.
6. **Revisioni Articolo** 🟡 — Storico ultime N versioni per articolo con ripristino.
7. **SEO Score nell'Editor** 🟠 — *Vedi punto 5 SEO & Analytics.*

---

## ⚖️ Newsletter

1. **Compositore Visuale Newsletter** — Editor visuale per comporre email selezionando articoli esistenti e generando HTML email responsive.
2. **Statistiche Email** — Tasso apertura e click per ogni invio (pixel tracking + redirect link).

---

## 🗳️ Piano Dettagliato — Reazioni agli Articoli (Punto 14)

### Analisi di Fattibilità (6 righe)

Il sistema di reazioni è fattibile in una singola sessione di lavoro: richiede una nuova colonna JSON `reactions` nella tabella `articles` (o una tabella separata `article_reactions` per evitare lock), un endpoint PHP `POST /api/reactions.php` senza autenticazione, e un componente React `ReactionBar.tsx` client-side. Per prevenire voti multipli senza richiedere un account si usa una chiave composita `ip + article_id` su una tabella dedicata oppure un cookie/localStorage lato client (approccio più leggero e privacy-friendly). Le emoji candidate sono 5: 👍 Utile · ❤️ Bello · 🔥 Interessante · 🤔 Fa pensare · 🎮 Game-related (coerente col brand). Il componente si aggancia al SEO Engine senza modifiche: non richiede SSR perché le reazioni sono interazione pura client-side, visibili solo dopo l'idratazione React.

### Architettura Tecnica

**Database — nuova tabella:**

```sql
CREATE TABLE article_reactions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    article_id  INT NOT NULL,
    emoji       ENUM('👍','❤️','🔥','🤔','🎮') NOT NULL,
    voter_hash  VARCHAR(64) NOT NULL,   -- SHA256(ip + user_agent) anonimo
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_vote (article_id, voter_hash, emoji),
    INDEX idx_article (article_id)
);
```

**Endpoint PHP** — `public/api/reactions.php`:
- `GET ?article_id=X` → restituisce conteggi per ogni emoji
- `POST {article_id, emoji}` → aggiunge/rimuove reazione (toggle), protetto da rate limiting IP

**Componente React** — `src/components/ReactionBar.tsx`:
- Mostra 5 bottoni emoji con contatore
- Stato locale con `useState` per risposta immediata (optimistic update)
- Chiamate a `api.getReactions(id)` nel loader di `SingleArticle` (già presente)
- Cookie `reacted_${articleId}` per persistenza locale senza account
- Animazione micro `scale(1.3)` al click con Framer Motion

**Posizione nel layout:**

```text
[Contenuto articolo]
────────────────────
[ReactionBar]         ← tra contenuto e CTA
[CTA PayPal/Condividi]
[NewsletterSignup]
```

### Punti di Attenzione

- **Privacy:** `voter_hash` è SHA256 anonimo, non identifica l'utente, conforme GDPR
- **Spam:** Rate limiting a livello PHP (max 10 reazioni/minuto per IP) + `UNIQUE KEY` su DB previene duplicati
- **Mobile:** Bottoni min 44px touch target, layout flex-wrap per schermi piccoli

---

## 🚀 Legenda Priorità

| Simbolo | Significato |
| :--- | :--- |
| 🔴 Alta priorità | Alto impatto, bassa/media complessità |
| 🟠 Media priorità | Migliora significativamente la piattaforma |
| 🟡 Bassa priorità | Nice-to-have o alta complessità |
| ✅ Completato | In produzione |
| ⏸️ Sospeso | Da rivalutare in futuro |

---

### Piano di lavoro — aggiornato il 20 Agosto 2026 (dopo la v1.27.0)

Dopo la v1.27.0 non restano voci 🔴, e questo è un risultato, non un vuoto: le
cose rotte sono state chiuse. Il criterio per il breve periodo cambia di
conseguenza — non più "cosa fa più male", ma **cosa costa poco e si vede**.

Due fatti tecnici nuovi hanno spostato le stime rispetto all'ordine del 12 agosto:

- le **migrazioni pigre** della v1.27.0 (`ensure*` in `db_maintenance.php` +
  registro `schema_version`) hanno reso *economica* una tabella nuova, che prima
  significava uno script one-shot da caricare e cancellare a mano. Questo
  **abbassa** il costo delle Revisioni articolo;
- **Sharp non è utilizzabile** come si era annotato (devDependency mai importata,
  e comunque build-time). Questo non alza il costo del Crop: lo sposta soltanto
  lato client, dove è persino più semplice, perché `upload.php` resta com'è.

#### Ordine consigliato

| # | Voce | Costo | Perché adesso |
| :-- | :--- | :--- | :--- |
| 1 | **Archivio Cronologico** (`/archivio`) | basso | `ArticleArchive` è già usato in due modalità (categoria e tag): la terza è un'estensione, non un componente nuovo. Dà una porta d'ingresso ai 219 tag da una volta sola, che oggi non hanno vetrina. |
| 2 | **Crop copertina** | basso-medio | Tutto lato client. Migliora ogni articolo futuro, non solo quelli nuovi. |
| 3 | **Revisioni articolo** | medio | Ora che le migrazioni pigre esistono, `article_revisions` costa una funzione `ensure*`. È anche l'unica rete di sicurezza contro una modifica sbagliata. |
| 4 | **Commenti** | alto | Decisione di prodotto presa (sotto), ma resta la voce più costosa: moderazione, antispam, GDPR. Non prima delle altre tre. |

#### Commenti: Giscus o sistema custom?

**Raccomandazione: sistema custom PHP.** Non per gusto di scrivere codice, ma
perché Giscus costa più di quanto sembri, in due punti concreti:

1. **La CSP.** Oggi `public/.htaccess` dichiara `script-src 'self'` e un
   `frame-src` che nomina solo YouTube. Giscus richiede di aggiungere
   `https://giscus.app` a *entrambi*. Significa riaprire una delle 11 voci
   dell'hardening della v1.19.0 per un componente di terze parti — il contrario
   della direzione presa finora.
2. **Il lettore.** Giscus chiede un account GitHub per commentare. Il pubblico di
   questo sito è fatto di persone interessate a narrativa interattiva, radio e
   racconti: chiedere loro un account GitHub non è un attrito, è un muro.

Il custom, al contrario, riusa roba già rodata in casa: `reactions.php` ha già il
rate limiting e l'hash SHA256 anonimo GDPR-compliant, e la sezione **Messaggi**
del pannello admin (v1.21.0) è già l'interfaccia di moderazione di cui i commenti
avrebbero bisogno. Il lavoro vero non è il form: è la moderazione e l'antispam.

*Se un giorno la moderazione diventasse un peso insostenibile, Giscus resta il
piano B — ma allora sarebbe una scelta consapevole, non una scorciatoia.*

#### Fuori dal breve periodo

Infrastruttura (PWA, WebSocket), Sicurezza (2FA, multi-utente, test
automatizzati), i18n: sono progetti a sé, non incrementi. Fra questi, i **test
automatizzati** meritano una nota: sono l'unica voce che *ripaga* invece di
costare, e ogni release passata avrebbe potuto usarli. Da riconsiderare come
primo progetto "grande", prima di PWA e 2FA.

La **Light Mode** era stata esclusa nel Master Plan per scelta di identità visiva
(solo dark): riaprirla è una decisione di design, non una feature da schedulare.
