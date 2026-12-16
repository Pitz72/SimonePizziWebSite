<?php
/**
 * ONE-SHOT, SOLA LETTURA — come stanno gli iscritti alla newsletter e gli
 * ultimi invii.
 *
 *     python scripts/server-tools/esegui.py stato_iscritti.php
 *
 * Solo numeri e date: nessun indirizzo, nessun nome. La risposta finisce anche
 * in scratch/, e non deve portarsi dietro dati di chi si è iscritto.
 */

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$atteso = '__TOKEN__';
if (!isset($_GET['token']) || !hash_equals($atteso, (string)$_GET['token'])) {
    http_response_code(403);
    exit("403 — token mancante o sbagliato.\n");
}

require __DIR__ . '/../lib/avvio.php';
require_once __DIR__ . '/../lib/newsletter.php';

$pdo = db();
$uno = function (string $sql, array $p = []) use ($pdo): int {
    $q = $pdo->prepare($sql);
    $q->execute($p);
    return (int)$q->fetchColumn();
};
$tutte = function (string $sql, array $p = []) use ($pdo): array {
    $q = $pdo->prepare($sql);
    $q->execute($p);
    return $q->fetchAll();
};
$giorniFa = fn(int $g) => date('Y-m-d H:i:s', time() - $g * 86400);

echo "Letto il " . date('d/m/Y H:i') . " (ora di Roma)\n\n";

echo "ISCRITTI\n  in tutto: " . $uno('SELECT COUNT(*) FROM subscribers') . "\n";
foreach ($tutte('SELECT status, COUNT(*) AS n FROM subscribers GROUP BY status ORDER BY n DESC') as $r) {
    echo "  stato {$r['status']}: {$r['n']}\n";
}
$c = newsletter_conteggi();
echo "  ricevono i numeri (confermati con consenso registrato): {$c['pronti']}\n";
echo "  confermati senza consenso registrato (solo richiesta di riconferma): {$c['senza_consenso']}\n";
echo "  di questi, con la richiesta di riconferma già spedita: " . $uno(
    "SELECT COUNT(DISTINCT s.id) FROM subscribers s
       JOIN newsletter_destinatari d ON d.subscriber_id = s.id AND d.esito = 'inviata'
       JOIN newsletter_sends n ON n.id = d.send_id AND n.tipo = 'riconferma'
      WHERE s.status = 'confirmed' AND s.consent_at IS NULL") . "\n";

echo "  quante richieste di riconferma ha ricevuto ciascuno di loro:\n";
foreach ($tutte("SELECT quante, COUNT(*) AS persone FROM (
                    SELECT s.id, COUNT(d.id) AS quante FROM subscribers s
                      LEFT JOIN newsletter_destinatari d ON d.subscriber_id = s.id AND d.esito = 'inviata'
                            AND d.send_id IN (SELECT id FROM newsletter_sends WHERE tipo = 'riconferma')
                     WHERE s.status = 'confirmed' AND s.consent_at IS NULL
                     GROUP BY s.id) t
                 GROUP BY quante ORDER BY quante") as $r) {
    echo "    {$r['quante']} richieste: {$r['persone']} persone\n";
}

echo "\nDA DOVE VIENE IL CONSENSO\n";
foreach ($tutte("SELECT COALESCE(consent_source, '(nessuno)') AS fonte, COUNT(*) AS n FROM subscribers
                 WHERE status = 'confirmed' GROUP BY COALESCE(consent_source, '(nessuno)') ORDER BY n DESC") as $r) {
    echo "  {$r['fonte']}: {$r['n']}\n";
}

echo "\nMOVIMENTI\n";
foreach ([7, 30, 90] as $g) {
    echo "  nuovi indirizzi negli ultimi {$g} giorni: " . $uno('SELECT COUNT(*) FROM subscribers WHERE created_at >= ?', [$giorniFa($g)])
       . " · disiscritti: " . $uno('SELECT COUNT(*) FROM subscribers WHERE unsubscribed_at >= ?', [$giorniFa($g)]) . "\n";
}
$q = $tutte('SELECT MAX(created_at) AS ultimo FROM subscribers');
echo "  ultimo indirizzo arrivato: " . ($q[0]['ultimo'] ?? '-') . "\n";
foreach ($tutte("SELECT created_at, confirm_sent_at FROM subscribers WHERE status = 'pending' ORDER BY created_at") as $r) {
    echo "  in attesa di conferma: iscritto il {$r['created_at']}, mail di conferma "
       . ($r['confirm_sent_at'] ? "spedita il {$r['confirm_sent_at']}" : 'mai spedita') . "\n";
}
echo "  (le iscrizioni non confermate si cancellano dopo " . NEWSLETTER_PENDENTI_GIORNI . " giorni)\n";

echo "\nULTIMI INVII\n";
foreach ($tutte('SELECT id, subject, sent_at, tipo, stato, totale, inviate, fallite, recipient_count
                 FROM newsletter_sends ORDER BY id DESC LIMIT 6') as $r) {
    echo "  n. {$r['id']} · {$r['sent_at']} · {$r['tipo']} · {$r['stato']} · destinatari {$r['recipient_count']}"
       . " (in lista {$r['totale']}), partite {$r['inviate']}, fallite {$r['fallite']}\n     «{$r['subject']}»\n";
}
echo "\nERRORI DI CONSEGNA (negli ultimi 90 giorni, senza indirizzi)\n";
$errori = $tutte("SELECT send_id, errore FROM newsletter_destinatari WHERE esito = 'fallita' AND at >= ?", [$giorniFa(90)]);
if (!$errori) echo "  nessuno\n";
foreach ($errori as $r) {
    echo "  invio {$r['send_id']}: " . preg_replace('/[^\s<>]+@[^\s<>]+/', '(indirizzo)', (string)$r['errore']) . "\n";
}

echo "\nPOSTA\n  in coda, non ancora partita: " . $uno('SELECT COUNT(*) FROM mail_coda') . "\n";
echo "  email partite nelle ultime 24 ore: " . $uno('SELECT COUNT(*) FROM mail_invii WHERE at >= ?', [$giorniFa(1)]) . "\n";

echo "\nESITO: OK\n";
