<?php
/**
 * ONE-SHOT — The Safe Place in una categoria sola, e i download del Relitto
 * alla 1.5.3 (16 dicembre 2026). Decisioni di Simone.
 *
 *     python scripts/server-tools/esegui.py riunisci_tsp.php
 *     python scripts/server-tools/esegui.py riunisci_tsp.php --applica
 *
 *   · la categoria sotto Videogiochi si chiama «The Safe Place Chronicles»,
 *     senza il sottotitolo di un gioco solo (lo slug non cambia);
 *   · l'articolo 5 era in una categoria che non esiste più: va con gli altri
 *     (il vecchio indirizzo lo porta index.php a quello nuovo, con un 301);
 *   · la categoria non ha più una scheda fissata in cima (era il 49), perché
 *     non si parla più di un solo gioco;
 *   · negli articoli 20 e 43 «Scarica il gioco» dà la 1.5.3 da GitHub.
 *     L'articolo 67, che parla della 1.5.1, e la pagina /relitto/ non cambiano.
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
require_once __DIR__ . '/../lib/newsletter.php';   // impostazione()

const ID_CATEGORIA = 10;
const SLUG_TSP     = 'the-safe-place-chronicles-1';
const NOME_PRIMA   = 'The Safe Place Chronicles: The Echo of the Journey';
const NOME_DOPO    = 'The Safe Place Chronicles';
const SLUG_ORFANO  = 'the-safe-place-chronicles-saga';
const VECCHIO_ZIP  = 'https://simonepizzi.runtimeradio.it/relitto/downloads/IlRelittoSilente-1.5.1-';
const NUOVO_ZIP    = 'https://github.com/Pitz72/il-relitto-silente-opensource/releases/download/v1.5.3/IlRelittoSilente-1.5.3-';

$pdo = db();
$problemi = [];
$backup = [];
$scritture = [];   // [sql, parametri, che cosa]

/* ── La categoria ────────────────────────────────────────────────────────── */
$q = $pdo->prepare('SELECT id, name, slug, parent_id, sort_order FROM categories WHERE id = ?');
$q->execute([ID_CATEGORIA]);
$c = $q->fetch();
if (!$c || $c['slug'] !== SLUG_TSP || $c['name'] !== NOME_PRIMA) {
    $problemi[] = 'la categoria 10 non è quella attesa: ' . json_encode($c, JSON_UNESCAPED_UNICODE);
} else {
    $backup['categoria'] = $c;
    $scritture[] = ['UPDATE categories SET name = ? WHERE id = ?', [NOME_DOPO, ID_CATEGORIA],
                    'categoria: «' . NOME_PRIMA . '» → «' . NOME_DOPO . '»'];
}

/* ── Gli articoli ────────────────────────────────────────────────────────── */
$leggi = $pdo->prepare('SELECT id, slug, title, category, is_category_pinned, content, updated_at FROM articles WHERE id = ?');
$adesso = date('Y-m-d H:i:s');

$leggi->execute([5]);
$a = $leggi->fetch();
if (!$a || $a['category'] !== SLUG_ORFANO) {
    $problemi[] = "#5 non è nella categoria orfana";
} else {
    unset($a['content']);
    $backup[5] = $a;
    $scritture[] = ['UPDATE articles SET category = ?, updated_at = ? WHERE id = ?', [SLUG_TSP, $adesso, 5],
                    "#5 «{$a['title']}»: categoria " . SLUG_ORFANO . ' → ' . SLUG_TSP];
}

$leggi->execute([49]);
$a = $leggi->fetch();
if (!$a || $a['category'] !== SLUG_TSP || (int)$a['is_category_pinned'] !== 1) {
    $problemi[] = "#49 non è la scheda fissata di The Safe Place";
} else {
    unset($a['content']);
    $backup[49] = $a;
    $scritture[] = ['UPDATE articles SET is_category_pinned = 0, updated_at = ? WHERE id = ?', [$adesso, 49],
                    "#49 «{$a['title']}»: non è più fissato in cima alla categoria"];
}

foreach ([20, 43] as $id) {
    $leggi->execute([$id]);
    $a = $leggi->fetch();
    if (!$a) { $problemi[] = "#{$id}: non c'è"; continue; }
    $testo = (string)$a['content'];
    foreach (['win', 'mac', 'linux'] as $sistema) {
        $cerca = 'href="' . VECCHIO_ZIP . $sistema . '.zip"';
        $quante = substr_count($testo, $cerca);
        if ($quante !== 1) { $problemi[] = "#{$id}: il download {$sistema} trovato {$quante} volte invece di 1"; continue; }
        $testo = str_replace($cerca, 'href="' . NUOVO_ZIP . $sistema . '.zip"', $testo);
    }
    $backup[$id] = $a;
    $scritture[] = ['UPDATE articles SET content = ?, updated_at = ? WHERE id = ?', [$testo, $adesso, $id],
                    "#{$id} «{$a['title']}»: tre download alla 1.5.3"];
}

echo 'Versione dell’informativa nelle impostazioni: «' . (string)impostazione('privacy_version', '(non impostata)') . "»\n\n";

if ($problemi) {
    http_response_code(409);
    echo "FERMO: non scrivo niente.\n\n";
    foreach ($problemi as $p) echo "  {$p}\n";
    exit("\nESITO: INTERROTTO\n");
}

foreach ($scritture as [, , $che]) echo "  {$che}\n";
echo "\n" . str_repeat('═', 72) . "\nBACKUP — i campi PRIMA\n" . str_repeat('═', 72) . "\n";
echo json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n\n";

$pdo->beginTransaction();
try {
    $toccate = 0;
    foreach ($scritture as [$sql, $parametri]) {
        $u = $pdo->prepare($sql);
        $u->execute($parametri);
        $toccate += $u->rowCount();
    }
    if ($APPLICA) {
        $pdo->commit();
        echo "SCRITTO davvero. Righe toccate: {$toccate}. Cache svuotata: " . cache_svuota() . " file.\n";
    } else {
        $pdo->rollBack();
        echo "ANTEPRIMA: rollback fatto, il database non è cambiato. Righe che toccherei: {$toccate}.\n";
    }
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    exit('500 — ' . $e->getMessage() . "\nESITO: INTERROTTO\n");
}

echo "\nESITO: OK\n";
