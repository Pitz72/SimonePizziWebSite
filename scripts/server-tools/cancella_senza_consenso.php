<?php
/**
 * ONE-SHOT — cancella gli iscritti confermati che non hanno mai dato il
 * consenso, dopo tre richieste rimaste senza risposta (16 dicembre 2026,
 * decisione di Simone).
 *
 *     python scripts/server-tools/esegui.py cancella_senza_consenso.php
 *     python scripts/server-tools/esegui.py cancella_senza_consenso.php --applica
 *
 * La pulizia automatica (newsletter_pulisci_pendenti) tocca solo le iscrizioni
 * «pending» dopo 30 giorni: questi risultavano confermati, quindi restavano.
 * Il loro indirizzo si toglie anche dal registro degli invii e dalla coda della
 * posta; le righe del registro restano, per i conteggi.
 *
 * Nessun indirizzo nella risposta, nemmeno nel backup: la risposta finisce in
 * scratch/. Per tornare indietro ci sono le copie settimanali del database.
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

const ATTESI = 6;   // quanti erano alla lettura del 16/12: se non tornano, non si tocca niente

$pdo = db();
$chi = $pdo->query("SELECT id, email FROM subscribers WHERE status = 'confirmed' AND consent_at IS NULL")->fetchAll();
echo 'confermati senza consenso: ' . count($chi) . "\n";
if (count($chi) !== ATTESI) exit('Ne aspettavo ' . ATTESI . ": non tocco niente.\nESITO: INTERROTTO\n");

$ids = array_map(fn($r) => (int)$r['id'], $chi);
$segni = implode(',', array_fill(0, count($ids), '?'));
echo 'id: ' . implode(', ', $ids) . "\n";

$pdo->beginTransaction();
try {
    $u = $pdo->prepare("UPDATE newsletter_destinatari SET email = '(cancellato)' WHERE subscriber_id IN ($segni)");
    $u->execute($ids);
    $registro = $u->rowCount();

    $c = $pdo->prepare('DELETE FROM mail_coda WHERE a = ?');
    $coda = 0;
    foreach ($chi as $r) { $c->execute([$r['email']]); $coda += $c->rowCount(); }

    $d = $pdo->prepare("DELETE FROM subscribers WHERE id IN ($segni) AND status = 'confirmed' AND consent_at IS NULL");
    $d->execute($ids);
    $tolti = $d->rowCount();
    echo "iscritti cancellati: {$tolti} · righe del registro invii senza più indirizzo: {$registro} · messaggi tolti dalla coda: {$coda}\n";
    if ($tolti !== ATTESI) throw new RuntimeException('il numero dei cancellati non torna');

    echo 'iscritti che restano: ' . (int)$pdo->query('SELECT COUNT(*) FROM subscribers')->fetchColumn()
       . ' · con il consenso: ' . (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE status = 'confirmed' AND consent_at IS NOT NULL")->fetchColumn() . "\n";

    if ($APPLICA) {
        $pdo->commit();
        echo "SCRITTO davvero.\n";
    } else {
        $pdo->rollBack();
        echo "ANTEPRIMA: rollback fatto, il database non è cambiato.\n";
    }
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    exit('500 — ' . $e->getMessage() . "\nESITO: INTERROTTO\n");
}

echo "\nESITO: OK\n";
