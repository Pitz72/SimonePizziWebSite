<?php
/**
 * ONE-SHOT — pubblica adesso una bozza, come «Pubblicato» senza data nel pannello.
 *
 *     python scripts/server-tools/esegui.py pubblica_articolo.php
 *     python scripts/server-tools/esegui.py pubblica_articolo.php --applica
 *
 * Si cambia SLUG prima di lanciarlo. Tocca solo un articolo che è ancora in
 * bozza: se è già uscito si ferma. L'ora è quella di Roma (lib/avvio.php) e la
 * cache del sito si svuota, come dopo un salvataggio dal pannello.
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

const SLUG = 'dalla-grotta-del-drago-al-registro-della-santa-rita';

$pdo = db();
$q = $pdo->prepare('SELECT id, title, category, status, published_at FROM articles WHERE slug = ? LIMIT 1');
$q->execute([SLUG]);
$a = $q->fetch();
if (!$a) exit("Nessun articolo con lo slug " . SLUG . ".\nESITO: INTERROTTO\n");
if ($a['status'] !== 'draft') exit("L'articolo {$a['id']} non è una bozza (stato {$a['status']}).\nESITO: INTERROTTO\n");

$ora = date('Y-m-d H:i:s');
echo "Pubblico #{$a['id']} «{$a['title']}» in {$a['category']}, con data {$ora}\n";

$pdo->beginTransaction();
$u = $pdo->prepare("UPDATE articles SET status = 'published', published_at = ?, created_at = ?, updated_at = ?
                    WHERE id = ? AND status = 'draft'");
$u->execute([$ora, $ora, $ora, $a['id']]);
if ($APPLICA) {
    $pdo->commit();
    echo "SCRITTO davvero. Righe: {$u->rowCount()}. Cache svuotata: " . cache_svuota() . " file.\n";
} else {
    $pdo->rollBack();
    echo "ANTEPRIMA: rollback fatto, il database non è cambiato. Righe: {$u->rowCount()}.\n";
}
echo "\nESITO: OK\n";
