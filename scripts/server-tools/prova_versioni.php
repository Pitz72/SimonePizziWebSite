<?php
/**
 * Prova le versioni degli articoli sul MySQL vero, dentro una transazione che si
 * annulla sempre.
 *
 *     python scripts/server-tools/esegui.py prova_versioni.php
 *
 * In sviluppo c'è SQLite: questa è l'unica prova che dice se la tabella, gli
 * accenti e il ripristino vanno anche in produzione. Rovina apposta l'articolo
 * più lungo con dei pulsanti, lo rimette, e poi annulla tutto: non ha un
 * «--applica», e alla fine controlla che il database sia com'era. Da rifare
 * quando si tocca lib/versioni.php. Nato il 30/12/2026 con la v1.39.0.
 */
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$atteso = '__TOKEN__';
if (!isset($_GET['token']) || !hash_equals($atteso, (string)$_GET['token'])) { http_response_code(403); exit("403\n"); }

require __DIR__ . '/../lib/avvio.php';
require __DIR__ . '/../lib/db_maintenance.php';
require __DIR__ . '/../lib/pannello.php';
require __DIR__ . '/../lib/versioni.php';
ini_set('display_errors', '1');

$male = 0;
function dico(string $che, bool $vero, string $altro = ''): void {
    global $male;
    if (!$vero) $male++;
    echo ($vero ? '  ok  ' : '  NO  ') . $che . ($altro !== '' ? " — $altro" : '') . "\n";
}

$db = db();
dico('la tabella c’è', assicura_versioni($db));
$forma = (string)$db->query('SHOW CREATE TABLE versioni_articoli')->fetch(PDO::FETCH_NUM)[1];
dico('InnoDB, utf8mb4, con la chiave per articolo', str_contains($forma, 'InnoDB') && str_contains($forma, 'utf8mb4') && str_contains($forma, 'ix_versioni_articolo'));
dico('la migrazione è registrata', migrazione_fatta($db, '2026-12-30_versioni_articoli'));
$righePrima = (int)$db->query('SELECT COUNT(*) FROM versioni_articoli')->fetchColumn();
echo "  versioni già conservate: $righePrima\n";

// Un articolo uscito da tempo, con pulsanti, tag e accenti: il più lungo fra quelli che ne hanno.
$id = (int)$db->query("SELECT id FROM articles WHERE button_a_link IS NOT NULL AND status = 'published' ORDER BY CHAR_LENGTH(content) DESC LIMIT 1")->fetchColumn();
$intero = static fn(): array => $db->query('SELECT * FROM articles WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
$prima = $intero();
$stato = versione_stato($id);
echo "  articolo di prova: $id, " . mb_strlen($prima['content']) . " caratteri, tag: " . implode(', ', $stato['dati']['tag']) . "\n";

$db->beginTransaction();
try {
    $db->prepare("UPDATE articles SET title = 'PROVA', content = '<p>Rovinato apposta: perché è così.</p>', button_a_label = NULL WHERE id = ?")->execute([$id]);
    $db->prepare('DELETE FROM article_tags WHERE article_id = ?')->execute([$id]);
    dico('un salvataggio che cambia conserva la versione', versione_conserva($id, $stato));
    dico('uno che non cambia no', versione_conserva($id, versione_stato($id)) === false);
    $v = versioni_di($id)[0] ?? null;
    dico('il testo conservato è identico, accenti compresi', $v !== null && $v['dati'] === $stato['dati']);
    dico('ha il suo nome', $v !== null && str_starts_with(versione_nome($v), 'prima del salvataggio di oggi alle '), $v ? versione_nome($v) : '');
    $da = microtime(true);
    $detto = versione_riassunto(versione_confronta($v['dati'], versione_stato($id)['dati']));
    dico('il confronto parla', str_contains($detto, 'Diverso anche: titolo'), $detto . ' (' . round((microtime(true) - $da) * 1000) . ' ms)');
    dico('le immagini di quella versione ci sono tutte', versione_immagini_perse($v['dati']) === [], implode(', ', versione_immagini_perse($v['dati'])));

    rimetti_versione($v);
    $dopo = $intero();
    unset($dopo['updated_at']); $senza = $prima; unset($senza['updated_at']);
    // Un pulsante vuoto è '' negli articoli di primavera e NULL in quelli salvati da allora: per il sito è lo stesso.
    $dopo = array_map(static fn($x) => (string)$x, $dopo); $senza = array_map(static fn($x) => (string)$x, $senza);
    dico('rimessa: ogni colonna dell’articolo è tornata com’era', $dopo === $senza,
        implode(', ', array_keys(array_filter($dopo, static fn($x, $k) => $x !== $senza[$k], ARRAY_FILTER_USE_BOTH))));
    dico('e i tag pure', versione_stato($id)['dati']['tag'] === $stato['dati']['tag']);
    dico('il ripristino ha lasciato la sua versione', versioni_di($id)[0]['motivo'] === 'ripristino');
} catch (Throwable $e) {
    dico('nessun errore', false, get_class($e) . ': ' . $e->getMessage() . ' a riga ' . $e->getLine());
}
$db->rollBack();

dico('annullato: l’articolo è identico, data di modifica compresa', $intero() === $prima);
dico('annullato: le versioni sono quante prima', (int)$db->query('SELECT COUNT(*) FROM versioni_articoli')->fetchColumn() === $righePrima);
dico('annullato: i tag sono quelli', versione_stato($id)['dati'] === $stato['dati']);
echo $male === 0 ? "ESITO: OK\n" : "ESITO: $male PROVE FALLITE\n";
