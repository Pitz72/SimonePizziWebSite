<?php
/**
 * ONE-SHOT — link, immagini, pulsanti e due refusi negli articoli pubblicati
 * (16 dicembre 2026).
 *
 *     python scripts/server-tools/esegui.py correggi_link_dicembre.php
 *     python scripts/server-tools/esegui.py correggi_link_dicembre.php --applica
 *
 * La regola di Simone: il testo degli articoli non si riscrive, perché racconta
 * come stavano le cose quando uscì. Si aggiustano link, immagini e pulsanti, e
 * dove la cosa citata non esiste più si mette in testa una riga datata.
 *
 * Trovati il 16/12 controllando ogni indirizzo degli articoli pubblicati.
 * Anteprima per default (transazione, poi ROLLBACK). Ogni ricerca ha il numero
 * di volte in cui deve comparire: se uno solo non torna, non si scrive niente.
 * I campi di prima tornano nella risposta HTTP. Lo slug nuovo dell'articolo 59
 * si annota in slug_storici come fa il pannello, così il vecchio indirizzo
 * continua a funzionare (e quello usato dall'articolo 79 comincia a farlo).
 */

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$atteso = '__TOKEN__';
if (!isset($_GET['token']) || !hash_equals($atteso, (string)$_GET['token'])) {
    http_response_code(403);
    exit("403 — token mancante o sbagliato.\n");
}
$APPLICA = (($_GET['applica'] ?? '') === '1');

require __DIR__ . '/../lib/avvio.php';
require_once __DIR__ . '/../lib/db_maintenance.php';
require_once __DIR__ . '/../lib/pannello.php';

/* ── Gli indirizzi ───────────────────────────────────────────────────────── */
const BASE       = 'https://simonepizzi.runtimeradio.it';
const DL         = BASE . '/api/download.php?id=';
const IMG        = BASE . '/uploads/immagini/';
const ZIP        = BASE . '/relitto/downloads/IlRelittoSilente-1.5.1-';
const ECO        = 'https://ecosystem.runtimeradio.com';
const TITAN      = ECO . '/it/utilities/telegram-titan/';
const TITAN_APP  = ECO . '/app/telegram-titan';
const FDP        = ECO . '/it/utilities/feeddownloader-pro/';
const FDP_APP    = ECO . '/app/feeddownloader-pro';
const LIVE       = ECO . '/it/utilities/live-machine-pro/';
const VOLUME     = ECO . '/it/publishing/dal-registro-della-santa-maria/';
const GUMROAD    = 'https://pizzisimone.gumroad.com/l/telegrambot';
const EARLYBIRD  = GUMROAD . '/EARLYBIRD';
const VIBE_NO    = 'https://runtimeradio.com/podcast/good-vibration';
const VIBE       = 'https://runtimeradio.com/podcast/good-vibrations';

/* ── Le etichette dei pulsanti (al massimo 100 caratteri) ────────────────── */
const P_TITAN  = 'Titan Edition su Ecosystem (oggi gratuito)';
const P_FDP    = 'FeedDownloader Pro su Ecosystem (oggi gratuito)';
const P_VOLUME = 'Dal registro della Santa Maria (in arrivo)';
const P_LIVE   = 'Live Machine Pro su Ecosystem';

/* ── Gli avvisi ──────────────────────────────────────────────────────────── */
const DATA_AVVISO = 'Aggiornamento del 16 dicembre 2026';
const A_VOLUME = 'Uscirà in <a href="' . VOLUME . '">Dal registro della Santa Maria</a>, un libro di tre racconti in arrivo.';
const AVVISO_RACCONTO = '<p><em>' . DATA_AVVISO . ': il racconto «Frequenza di Servizio» non si scarica più. ' . A_VOLUME . '</em></p>';
const AVVISO_AMAZON   = '<p><em>' . DATA_AVVISO . ': «Frequenza di Servizio» non è più in vendita da solo su Amazon. ' . A_VOLUME . '</em></p>';
const AVVISO_TITAN    = '<p><em>' . DATA_AVVISO . ': Titan Edition non è più in vendita. Dal 13 agosto è gratuito e open source, '
                      . 'come racconta <a href="' . BASE . '/runtime-telegrambot-titan-edition/telegrambot-cambia-tutto-ora-e-open-source">questo articolo</a>.</em></p>';
const AVVISO_SBARGOLD  = '<p><em>' . DATA_AVVISO . ': il repository di SBARGOLD su GitHub non è più pubblico.</em></p>';
const AVVISO_TSP       = '<p><em>' . DATA_AVVISO . ': il repository di The Safe Place Chronicles su GitHub non è più pubblico.</em></p>';
const AVVISO_MATERIALE = '<p><em>' . DATA_AVVISO . ': il pacchetto «Materiale extra» non si scarica più.</em></p>';

/* ── Che cosa si tocca ───────────────────────────────────────────────────────
   href / src : [vecchio, nuovo, quante volte deve esserci]
   togli      : [indirizzo, quante]  — via il link, resta il testo
   a / b      : [indirizzo atteso, etichetta nuova (null = resta), indirizzo nuovo ('' = via il pulsante)]
   titolo     : [parola sbagliata, giusta]
   slug_nuovo : il vecchio si annota in slug_storici
   ──────────────────────────────────────────────────────────────────────── */
$giochi = [
    [DL . '15', VOLUME, 1],
    [DL . '17', ZIP . 'win.zip', 1],
    [DL . '23', ZIP . 'linux.zip', 1],
    [DL . '24', ZIP . 'mac.zip', 1],
];
$pulsanteRacconto = [DL . '15', P_VOLUME, VOLUME];
$pulsanteTitan    = [TITAN_APP, P_TITAN, TITAN];
$pulsanteFdp      = [FDP_APP, P_FDP, FDP];
$pulsanteVibe     = [VIBE_NO, null, VIBE];

$LAVORI = [
    2  => ['slug' => 'il-relitto-silente', 'avviso' => AVVISO_MATERIALE,
           'b' => ['/downloads/MATERIALE-EXTRA.zip', '', '']],
    6  => ['slug' => 'runtime-live-machine',
           'a' => [BASE . '/sw/rlm/', P_LIVE, LIVE]],
    14 => ['slug' => 'l-evoluzione-di-un-titano-come-ho-trasformato-un-idea-nella-mia-prima-piattaforma-definitiva',
           'avviso' => AVVISO_TITAN,
           'href' => [[EARLYBIRD, TITAN, 1]],
           'src'  => [
               [IMG . '69a4ba9262885-Gemini_Generated_Image_ygfc0cygfc0cygfc.jpg', IMG . '69a4ba9262885-Gemini_Generated_Image_ygfc0cygfc0cygfc.webp', 1],
               [IMG . '69a4bae1d9338-interfaccia-titan.png', IMG . '69a4bae1d9338-interfaccia-titan.webp', 1],
               [IMG . '69aaaea9db39c-photo_2026-03-06_11-38-15.jpg', IMG . '69aaaea9db39c-photo_2026-03-06_11-38-15.webp', 1],
           ],
           'a' => [EARLYBIRD, P_TITAN, TITAN],
           'b' => ['www.ecosystem.runtimeradio.com/media/Whitepaper-Runtime-TelegramBot-English.pdf', null, DL . '8']],
    16 => ['slug' => 'pensieri-in-codice-e-la-filosofia-della-cooperazione',
           'href' => [[VIBE_NO, VIBE, 1]],
           'src'  => [[IMG . '69ae94498add0-photo_2025-09-24_13-27-11.jpg', IMG . '69ae94498add0-photo_2025-09-24_13-27-11.webp', 1]]],
    17 => ['slug' => 'sbargold-il-lingotto-d-oro-dei-linguaggi-esoterici', 'avviso' => AVVISO_SBARGOLD,
           'togli' => [['https://github.com/Pitz72/SBARGOLD', 1]],
           'a' => ['https://github.com/Pitz72/SBARGOLD', '', '']],
    19 => ['slug' => 'ritorno-tra-le-stelle-frequenza-di-servizio-e-l-inizio-di-un-nuovo-viaggio',
           'src' => [[IMG . '69c15d0eb745b-Gemini_Generated_Image_s69ckas69ckas69c.png', IMG . '69c15d0eb745b-Gemini_Generated_Image_s69ckas69ckas69c.webp', 1]],
           'titolo' => ['Frequenza di Chiamata', 'Frequenza di Servizio']],
    20 => ['slug' => 'il-relitto-silente-come-ho-costruito-un-avventura-testuale-nel-2026-e-cosa-ho-imparato-nel-vuoto-',
           'avviso' => AVVISO_RACCONTO, 'href' => $giochi],
    23 => ['slug' => 'anatomia-di-una-evoluzione-perche-abbiamo-rilasciato-la-v1-7-7-di-titan-edition-e-abbassato-il-prezzo-a-9-99-',
           'avviso' => AVVISO_TITAN, 'a' => $pulsanteTitan],
    24 => ['slug' => 'fine-dell-esilio-titan-edition-sbarca-finalmente-su-mac-e-linux', 'avviso' => AVVISO_TITAN,
           'href' => [[EARLYBIRD, TITAN, 1]],
           'a' => $pulsanteTitan,
           'b' => [BASE . '/uploads/69aab17746742-WhitepaperRuntimeTelegramBotTitanEditionEnglish.pdf', null, DL . '8']],
    25 => ['slug' => 'il-segnale-si-espande-il-relitto-silente-sbarca-su-macos-e-linux',
           'avviso' => AVVISO_RACCONTO, 'b' => $pulsanteRacconto],
    29 => ['slug' => 'rilascio-ufficiale-runtime-feeddownloader-pro-la-soluzione-definitiva-per-l-archiviazione-dei-podcast',
           'a' => $pulsanteFdp],
    35 => ['slug' => 'good-vibrations-il-podcast-che-codevibra-di-brutto-', 'a' => $pulsanteVibe],
    37 => ['slug' => 'runtime-telegrambot-ovvero-il-bot-che-visse-due-volte-cronaca-di-una-caccia-al-bug-tra-youtube-e-ironshield-',
           'a' => $pulsanteTitan],
    40 => ['slug' => 'runtime-telegrambot-titan-edition-il-promo-video-', 'a' => $pulsanteTitan],
    42 => ['slug' => 'da-ironshield-a-titan-blue-otto-versioni-in-otto-giorni', 'avviso' => AVVISO_TITAN,
           'href' => [[GUMROAD, TITAN, 1]], 'a' => $pulsanteTitan],
    43 => ['slug' => 'il-relitto-silente-1777523222', 'avviso' => AVVISO_RACCONTO,
           'href' => $giochi, 'b' => $pulsanteRacconto],
    44 => ['slug' => 'il-ritorno-di-william-il-mistero-della-santa-maria', 'avviso' => AVVISO_RACCONTO,
           'href' => [[DL . '15', VOLUME, 1]], 'b' => $pulsanteRacconto],
    45 => ['slug' => 'la-fine-dell-open-source-romantico-come-gli-llm-stanno-distruggendo-l-ecosistema-e-le-eresie-per-salvarlo-',
           'a' => $pulsanteVibe],
    47 => ['slug' => 'frequenza-di-servizio', 'avviso' => AVVISO_RACCONTO,
           'href' => [[DL . '15', VOLUME, 1]], 'a' => $pulsanteRacconto],
    48 => ['slug' => 'google-jules-un-fantasma-tecnico-nel-cuore-di-mountain-view',
           'href' => [
               ['https://jules.google/docs/api', 'https://jules.google/docs/api/reference/', 1],
               ['https://jules.google/docs/cli', 'https://jules.google/docs/cli/reference', 2],
           ]],
    50 => ['slug' => 'una-nave-che-smette-di-esistere', 'avviso' => AVVISO_RACCONTO,
           'b' => ['https://downloads/frequenza-di-servizio.epub', P_VOLUME, VOLUME]],
    53 => ['slug' => 'il-mistero-della-santa-maria-il-cast', 'avviso' => AVVISO_RACCONTO, 'b' => $pulsanteRacconto],
    55 => ['slug' => 'il-sito-di-runtime-radio-era-rimasto-indietro-ho-rimediato',
           'togli' => [['http://youtube-nocookie.com', 1]]],
    56 => ['slug' => 'titan-blue-v2-0-1-e-v2-0-2-due-hotfix-dopo-il-silenzio', 'avviso' => AVVISO_TITAN,
           'a' => $pulsanteTitan],
    57 => ['slug' => 'da-v1-0-3-a-v1-3-0-tre-giorni-trentasette-versioni-un-app-diversa-runtime-feeddownloader-pro-maggio-2026-c-e-un-tipo-di-sviluppo-software-che-somiglia-alla-febbre-non-hai-un-piano-preciso-hai-una-direzione-e-poi-ti-trovi-seduto-alle-due-di-notte-a-fixare-',
           'a' => $pulsanteFdp],
    59 => ['slug' => 'alirio-bruini-e-la-nostalgia-dell-infinito', 'avviso' => AVVISO_RACCONTO,
           'b' => $pulsanteRacconto,
           'titolo' => ['Bruini', 'Bruni'],
           'slug_nuovo' => 'alirio-bruni-e-la-nostalgia-dell-infinito'],
    63 => ['slug' => 'telegrambot-il-silenzio-di-youtube-e-l-audit-che-ne-e-uscito', 'avviso' => AVVISO_TITAN,
           'href' => [[GUMROAD, TITAN, 1]], 'a' => $pulsanteTitan],
    64 => ['slug' => 'feeddownloader-fare-una-cassaforte-e-poi-l-ho-scassinata', 'a' => $pulsanteFdp],
    67 => ['slug' => 'il-relitto-silente-l-ultima-trasmissione', 'avviso' => AVVISO_AMAZON,
           'href' => [
               ['http://IlRelittoSilente-1.5.1-win.zip', ZIP . 'win.zip', 1],
               ['http://IlRelittoSilente-1.5.1-mac.zip', ZIP . 'mac.zip', 1],
               ['http://IlRelittoSilente-1.5.1-linux.zip', ZIP . 'linux.zip', 1],
           ],
           'togli' => [['https://www.amazon.it/dp/B0H3469QGM', 1]],
           'b' => ['https://www.amazon.it/dp/B0H33JWJ3C', P_VOLUME, VOLUME]],
    74 => ['slug' => 'l-ultima-versione-di-titan-e-questa-volta-e-davvero-l-ultima-', 'avviso' => AVVISO_TITAN,
           'href' => [[GUMROAD, TITAN, 1]], 'a' => $pulsanteTitan],
    76 => ['slug' => '-safe-place-chronicles-buon-viaggio-ultimo', 'avviso' => AVVISO_TSP,
           'b' => ['https://github.com/Pitz72/TheSafePlace-React', '', '']],
];

/* ── Il database ─────────────────────────────────────────────────────────── */
$pdo = db();
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
    $q = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('articles', 'slug_storici')");
    foreach ($q->fetchAll() as $t) {
        // Senza transazioni l'anteprima scriverebbe davvero.
        if (strcasecmp((string)$t['ENGINE'], 'InnoDB') !== 0) exit("La tabella {$t['TABLE_NAME']} non è InnoDB.\nESITO: INTERROTTO\n");
    }
}
// Fuori dalla transazione: in MySQL un CREATE TABLE la chiuderebbe di nascosto.
if (!assicura_slug_storici($pdo)) exit("slug_storici non c'è e non si crea.\nESITO: INTERROTTO\n");

/* ── I controlli, prima di toccare qualunque cosa ────────────────────────── */
$problemi = [];
$nuovi = [];
$backup = [];
$slugCambiati = [];

foreach ($LAVORI as $id => $lavoro) {
    $q = $pdo->prepare('SELECT id, slug, title, status, content, button_a_label, button_a_link, button_b_label,
                               button_b_link, updated_at FROM articles WHERE id = ? LIMIT 1');
    $q->execute([$id]);
    $a = $q->fetch();
    if (!$a)                            { $problemi[] = "#{$id}: l'articolo non c'è"; continue; }
    if ($a['slug'] !== $lavoro['slug']) { $problemi[] = "#{$id}: lo slug è «{$a['slug']}», non quello atteso"; continue; }

    echo "ARTICOLO {$id} — {$a['title']}\n";
    $testo = (string)$a['content'];
    $campi = [];

    foreach (['href', 'src'] as $attributo) {
        foreach ($lavoro[$attributo] ?? [] as [$vecchio, $nuovo, $volte]) {
            $cerca = $attributo . '="' . $vecchio . '"';
            $quante = substr_count($testo, $cerca);
            if ($quante !== $volte) { $problemi[] = "#{$id}: {$cerca} trovato {$quante} volte invece di {$volte}"; continue; }
            $testo = str_replace($cerca, $attributo . '="' . $nuovo . '"', $testo);
            echo "  {$attributo}  {$vecchio}\n     → {$nuovo}\n";
        }
    }
    foreach ($lavoro['togli'] ?? [] as [$indirizzo, $volte]) {
        $modello = '#<a\b[^>]*?\bhref="' . preg_quote($indirizzo, '#') . '"[^>]*>(.*?)</a>#su';
        $quante = preg_match_all($modello, $testo);
        if ($quante !== $volte) { $problemi[] = "#{$id}: link a {$indirizzo} trovato {$quante} volte invece di {$volte}"; continue; }
        $testo = preg_replace($modello, '$1', $testo);
        echo "  via il link (il testo resta): {$indirizzo}\n";
    }
    if (isset($lavoro['avviso'])) {
        if (str_contains($testo, DATA_AVVISO)) {
            $problemi[] = "#{$id}: l'avviso c'è già";
        } else {
            $testo = $lavoro['avviso'] . "\n" . $testo;
            echo "  in testa: " . strip_tags($lavoro['avviso']) . "\n";
        }
    }
    if ($testo !== (string)$a['content']) $campi['content'] = $testo;

    foreach (['a', 'b'] as $p) {
        if (!isset($lavoro[$p])) continue;
        [$atteso_link, $etichetta, $link] = $lavoro[$p];
        $ora = (string)$a["button_{$p}_link"];
        if ($ora !== $atteso_link) { $problemi[] = "#{$id}: il pulsante {$p} porta a «{$ora}», non a «{$atteso_link}»"; continue; }
        if ($link === '') {
            $campi["button_{$p}_label"] = null;
            $campi["button_{$p}_link"] = null;
            echo "  pulsante {$p}: via «{$a["button_{$p}_label"]}»\n";
            continue;
        }
        $campi["button_{$p}_link"] = $link;
        if ($etichetta !== null) $campi["button_{$p}_label"] = $etichetta;
        echo "  pulsante {$p}: «{$a["button_{$p}_label"]}» → «" . ($etichetta ?? $a["button_{$p}_label"]) . "»  {$link}\n";
    }

    if (isset($lavoro['titolo'])) {
        [$sbagliata, $giusta] = $lavoro['titolo'];
        if (substr_count((string)$a['title'], $sbagliata) !== 1) {
            $problemi[] = "#{$id}: nel titolo non c'è «{$sbagliata}» una volta sola";
        } else {
            $campi['title'] = str_replace($sbagliata, $giusta, (string)$a['title']);
            echo "  titolo: {$campi['title']}\n";
        }
    }
    if (isset($lavoro['slug_nuovo'])) {
        $q = $pdo->prepare('SELECT id FROM articles WHERE slug = ? AND id <> ?');
        $q->execute([$lavoro['slug_nuovo'], $id]);
        if ($q->fetch()) {
            $problemi[] = "#{$id}: lo slug {$lavoro['slug_nuovo']} è già di un altro articolo";
        } else {
            $campi['slug'] = $lavoro['slug_nuovo'];
            if ($a['status'] === 'published') $slugCambiati[$id] = [$a['slug'], $campi['slug']];
            echo "  indirizzo: {$a['slug']} → {$campi['slug']} (il vecchio resta valido)\n";
        }
    }
    echo "\n";

    $nuovi[$id] = $campi;
    $backup[$id] = $a;
}

if ($problemi) {
    http_response_code(409);
    echo "FERMO: non scrivo niente.\n\n";
    foreach ($problemi as $p) echo "  {$p}\n";
    exit("\nESITO: INTERROTTO\n");
}

/* ── Il backup, dentro la risposta: sul server non resta niente ──────────── */
echo str_repeat('═', 72) . "\nBACKUP — i campi PRIMA (per rimettere tutto com'era, se serve)\n"
   . str_repeat('═', 72) . "\n";
echo json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n\n";

/* ── La scrittura ────────────────────────────────────────────────────────── */
$pdo->beginTransaction();
try {
    $toccate = 0;
    foreach ($nuovi as $id => $campi) {
        if (!$campi) continue;
        $campi['updated_at'] = date('Y-m-d H:i:s');
        $set = implode(', ', array_map(fn($c) => "{$c} = ?", array_keys($campi)));
        $u = $pdo->prepare("UPDATE articles SET {$set} WHERE id = ?");
        $u->execute([...array_values($campi), $id]);
        $toccate += $u->rowCount();
    }
    foreach ($slugCambiati as $id => [$vecchio, $nuovo]) registra_slug_vecchio($vecchio, $nuovo, $id);

    if ($APPLICA) {
        $pdo->commit();
        echo "SCRITTO davvero. Articoli toccati: {$toccate}. Cache svuotata: " . cache_svuota() . " file.\n";
    } else {
        $pdo->rollBack();
        echo "ANTEPRIMA: rollback fatto, il database non è cambiato. Articoli che toccherei: {$toccate}.\n";
    }
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    exit('500 — ' . $e->getMessage() . "\nESITO: INTERROTTO\n");
}

echo "\nESITO: OK\n";
