<?php
/**
 * Le versioni degli articoli (lib/versioni.php), senza server: il confronto fra
 * due testi e le regole di che cosa si conserva, su un database in memoria.
 *
 *   php docs/collaudo/prova-versioni.php
 *
 * Il giro dal pannello (salvare, guardare, rimettere) sta in prova-pannello.sh.
 */

declare(strict_types=1);

date_default_timezone_set('Europe/Rome');
mb_internal_encoding('UTF-8');
define('IN_SVILUPPO', true);

function nuovo_db(): PDO {
    $db = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec("CREATE TABLE articles (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, content TEXT, excerpt TEXT, focus_keyword TEXT,
        seo_title TEXT, seo_description TEXT, cover_image TEXT, category TEXT, is_featured INTEGER, is_category_pinned INTEGER,
        status TEXT, published_at TEXT, created_at TEXT, updated_at TEXT,
        button_a_label TEXT, button_a_link TEXT, button_b_label TEXT, button_b_link TEXT)");
    $db->exec("CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)");
    $db->exec("CREATE TABLE article_tags (article_id INTEGER, tag_id INTEGER)");
    $db->exec("CREATE TABLE schema_version (migration TEXT, note TEXT, applied_at TEXT)");
    return $db;
}
function db(): PDO { static $db = null; return $db ??= nuovo_db(); }

$lib = __DIR__ . '/../../public/lib/';
require $lib . 'helpers.php';
require $lib . 'db_maintenance.php';
require $lib . 'pannello.php';
require $lib . 'versioni.php';

$passate = $fallite = 0;
function prova(string $nome, bool $vero, mixed $trovato = null): void {
    global $passate, $fallite;
    if ($vero) { $passate++; echo "  ok  $nome\n"; return; }
    $fallite++;
    echo "  NO  $nome\n        " . json_encode($trovato, JSON_UNESCAPED_UNICODE) . "\n";
}
/** «cambiato: allora → adesso», «manca: …», «dopo: …», uno per riga. */
function detto(string $allora, string $adesso): array {
    $c = versione_confronta_testo($allora, $adesso);
    $d = array_map(static fn($p) => $p['che'] . ': ' . $p['allora'] . ($p['che'] === 'cambiato' ? ' → ' : '') . $p['adesso'], $c['punti']);
    if ($c['forma']) $d[] = 'forma: ' . $c['forma'];
    return array_map('versione_piano', $d);
}

echo "\nIl confronto fra due testi\n";
$t = '<p>Primo paragrafo, che resta.</p><p>Ci stiamo lavorando proprio in questi giorni, bisogna portarlo dentro il motore, e quando ci sarà ve lo racconto.</p><p>Ultimo.</p>';
prova('due testi uguali non hanno differenze', detto($t, $t) === [], detto($t, $t));
$d = detto($t, str_replace('ve lo racconto', 've lo racconterò', $t));
prova('di una parola cambiata si dice la parola, con poco intorno',
    $d === ['cambiato: …motore, e quando ci sarà ve lo racconto. → …motore, e quando ci sarà ve lo racconterò.'] || (count($d) === 1 && str_contains($d[0], 've lo racconto. →') && str_contains($d[0], 've lo racconterò.') && !str_contains($d[0], 'Ci stiamo')), $d);
$c = versione_confronta_testo($t, str_replace('ve lo racconto', 've lo racconterò', $t))['punti'][0];
prova('e la parola diversa è segnata, da tutte e due le parti', str_contains($c['allora'], "ve lo \x02racconto.\x03") && str_contains($c['adesso'], "ve lo \x02racconterò.\x03"), $c);
prova('un paragrafo tolto adesso manca', detto($t, str_replace('<p>Ultimo.</p>', '', $t)) === ['manca: Ultimo.']);
prova('un paragrafo nuovo è stato aggiunto dopo', detto($t, $t . '<h2>Un titolo nuovo</h2>') === ['dopo: Un titolo nuovo']);
$d = detto('<p>Uno due tre quattro cinque.</p><p>Il gatto dorme sul divano rosso.</p>', '<p>Il gatto dorme sul tappeto rosso.</p><p>Tutta un’altra frase che non c’entra.</p>');
prova('tolto, cambiato e aggiunto restano nell’ordine in cui si legge',
    count($d) === 3 && str_starts_with($d[0], 'manca: Uno due') && str_starts_with($d[1], 'cambiato: Il gatto') && str_starts_with($d[2], 'dopo: Tutta'), $d);
prova('un link diverso con le stesse parole è un cambio di forma',
    detto('<p>Si <a href="/a">scarica qui</a>.</p>', '<p>Si <a href="/b">scarica qui</a>.</p>') === ['forma: 1']);
prova('un titolo che diventa sottotitolo è un cambio di forma', detto('<h2>Le luci</h2>', '<h3>Le luci</h3>') === ['forma: 1']);
prova('una citazione che perde il suo riquadro è un cambio di forma', detto('<p>x</p><blockquote><p>a</p></blockquote><p>b</p>', '<p>x</p><p>a</p><p>b</p>') === ['forma: 1']);
prova('un’immagine tolta si dice con la sua descrizione',
    detto('<figure><img src="/uploads/immagini/a.webp" alt="Il custode"><figcaption>Lui.</figcaption></figure>', '<p>Lui.</p>') === ['manca: Immagine: Il custode', 'forma: 1'],
    detto('<figure><img src="/uploads/immagini/a.webp" alt="Il custode"><figcaption>Lui.</figcaption></figure>', '<p>Lui.</p>'));
prova('un’immagine senza descrizione si dice col nome del file',
    detto('<p><img src="/uploads/immagini/a.webp" alt=""></p>', '') === ['manca: Immagine: a.webp']);
prova('un’immagine sostituita con la stessa descrizione si nota', detto('<img src="/a.webp" alt="X">', '<img src="/b.webp" alt="X">') === ['forma: 1']);
prova('un video tolto si dice col suo titolo',
    detto('<figure class="video"><iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa" title="Il trailer"></iframe></figure>', '') === ['manca: Video: Il trailer']);
prova('un video senza titolo e uno chiamato «Video YouTube» sono la stessa cosa',
    detto('<iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa"></iframe>', '<iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa" title="Video YouTube"></iframe>') === []);
prova('le voci di un elenco sono punti diversi', detto('<ul><li>Uno</li><li>Due</li><li>Tre</li></ul>', '<ul><li>Uno</li><li>Tre</li></ul>') === ['manca: Due']);
prova('le celle di una tabella non si attaccano', detto('<table><tr><td>Nome</td><td>Teatro</td></tr></table>', '') === ['manca: Nome · Teatro']);
prova('entità, accenti e spazi doppi non sono differenze', detto("<p>Perch&eacute;&nbsp;è\r\n  così</p>", '<p>Perché è così</p>') === []);
prova('da un testo vuoto non nascono errori', detto('', '') === [] && detto('', '<p>Ciao.</p>') === ['dopo: Ciao.'] && detto('testo sciolto', '') === ['manca: testo sciolto']);
$lungo = ''; $altro = '';
for ($i = 0; $i < 300; $i++) { $lungo .= "<p>Il paragrafo numero $i parla di cose diverse, con parole sue e un finale $i.</p>"; $altro .= '<p>' . strrev("Nessuna parola in comune qui dentro $i") . '</p>'; }
$da = microtime(true); versione_confronta_testo($lungo, $altro); versione_confronta_testo($lungo, str_replace('cose diverse', 'cose nuove', $lungo)); $s = microtime(true) - $da;
prova('trecento paragrafi tutti diversi si confrontano in meno di due secondi', $s < 2, round($s, 2) . ' s');

echo "\nQuando\n";
$oggi = date('Y-m-d');
prova('oggi', versione_quando("$oggi 10:42:00", true) === 'di oggi alle 10:42' && versione_quando("$oggi 00:05:00") === 'oggi alle 0:05');
prova('ieri, all’una', versione_quando(date('Y-m-d', strtotime('yesterday')) . ' 01:05:00', true) === 'di ieri all’1:05');
prova('l’otto e l’undici con l’apostrofo', versione_quando('2025-12-08 09:15:00', true) === 'dell’8 dicembre 2025 alle 9:15' && versione_quando('2025-12-11 21:00:00') === 'l’11 dicembre 2025 alle 21:00');
prova('gli altri giorni no', versione_quando('2025-12-28 09:15:00', true) === 'del 28 dicembre 2025 alle 9:15' && versione_quando('2025-12-01 09:15:00') === 'il 1 dicembre 2025 alle 9:15');

echo "\nChe cosa si conserva\n";
prova('senza la tabella un salvataggio non si ferma', versione_conserva(1, ['dati' => ['x' => 'y'], 'salvata_il' => '']) === false);
assicura_versioni(db());
db()->exec("INSERT INTO articles VALUES (7, 'Titolo', '-uno-slug-storto-', '<p>Testo buono.</p>', 'Riassunto', NULL, NULL, 'Per Google', '/uploads/immagini/a.webp',
    'web', 1, 1, 'published', '2026-10-01 09:00:00', '2026-09-30 08:00:00', '2026-10-02 10:00:00', 'Gioca', 'https://esempio.it', NULL, NULL)");
imposta_tag_articolo(7, ['uno', 'due']);
$fissi = static fn(): array => db()->query('SELECT slug, category, status, published_at, is_featured, is_category_pinned, created_at FROM articles WHERE id = 7')->fetch();
$fissiPrima = $fissi();

$p = versione_stato(7);
prova('un salvataggio che non cambia niente non lascia versioni', versione_conserva(7, $p) === false && conta_versioni(7) === 0);
db()->exec("UPDATE articles SET content = '<p>Testo buono.</p>\r\n' WHERE id = 7");
prova('nemmeno se cambiano solo gli a capo in fondo', versione_conserva(7, $p) === false);
$uguali = static fn(string $a, string $b): bool => versione_impronta(['content' => $a]) === versione_impronta(['content' => $b]);
prova('nemmeno se l’editor rimette gli a capo fra i paragrafi', $uguali("<h2>A</h2><p>b</p>\r\n<ul>\n<li>c</li></ul>", "<h2>A</h2>\n<p>b</p><ul><li>c</li>\n</ul>\n"));
prova('nemmeno se aggiunge da sé gli attributi di un video, di un’immagine o di un link', $uguali(
    '<figure class="video"><iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa?rel=1"></iframe></figure><p><a href="/a">x</a></p><p></p>',
    '<figure class="video"><iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa" title="Video YouTube" loading="lazy" allow="autoplay; web-share" allowfullscreen=""></iframe></figure><p><a href="/a" rel="noopener">x</a></p>'));
prova('un titolo nuovo a un video, un altro video o un altro link contano',
    !$uguali('<iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa"></iframe>', '<iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa" title="Il trailer"></iframe>')
    && !$uguali('<iframe src="https://www.youtube-nocookie.com/embed/aaaaaaaaaaa"></iframe>', '<iframe src="https://www.youtube-nocookie.com/embed/bbbbbbbbbbb"></iframe>')
    && !$uguali('<a href="/a">x</a>', '<a href="/b">x</a>'));
prova('gli attributi scritti dentro un esempio di codice contano', !$uguali('<pre>&lt;a rel="uno"&gt;</pre>', '<pre>&lt;a rel="due"&gt;</pre>'));
prova('le scorie dell’editor di primavera, che il sito non mostra, non contano', $uguali(
    '<p><span class="ng-star-inserted">Alle tre</span> <a class="underline" target="_blank" href="/a">di notte</a></p><img class="rounded-xl" src="/a.webp"><ul><li><p>uno</p></li></ul>',
    '<p>Alle tre <a target="_blank" href="/a" rel="noopener noreferrer">di notte</a></p><p><img src="/a.webp"></p><ul><li>uno</li></ul>'));
prova('uno spazio tolto fra due parole in grassetto invece conta', !$uguali('<p><b>a</b> <i>b</i></p>', '<p><b>a</b><i>b</i></p>'));
prova('una citazione che perde il suo riquadro conta', !$uguali('<blockquote><p>a</p></blockquote>', '<p>a</p>'));
db()->exec("UPDATE articles SET status = 'draft' WHERE id = 7");
prova('nemmeno se cambia solo lo stato', versione_conserva(7, $p) === false);
db()->exec("UPDATE articles SET status = 'published' WHERE id = 7");

$p = versione_stato(7);
db()->exec("UPDATE articles SET content = '<p>Rovinato.</p>', title = 'Altro', button_a_label = NULL, seo_description = NULL WHERE id = 7");
imposta_tag_articolo(7, ['tre']);
prova('un salvataggio che cambia conserva com’era prima', versione_conserva(7, $p) && conta_versioni(7) === 1);
$v = versioni_di(7)[0];
prova('con i suoi campi e i suoi tag', trim($v['dati']['content']) === '<p>Testo buono.</p>' && $v['dati']['tag'] === ['due', 'uno'] && $v['dati']['button_a_label'] === 'Gioca', $v);
prova('e la data in cui era stata scritta', $v['salvata_il'] === '2026-10-02 10:00:00', $v['salvata_il']);
$c = versione_confronta($v['dati'], versione_stato(7)['dati']);
prova('il riassunto dice testo, titolo, pulsante, Google e tag',
    versione_riassunto($c) === 'Nel testo: 1 che adesso manca, 1 aggiunto dopo. Allora 2 parole, adesso 1. Diverso anche: titolo, testo del primo pulsante, descrizione per Google e tag.', versione_riassunto($c));

echo "\nRimettere\n";
prova('una versione si trova solo dal suo articolo', versione((int)$v['id'], 8) === null && versione((int)$v['id'], 7) !== null);
rimetti_versione($v);
$a = admin_articolo(7);
prova('tornano titolo, testo, pulsante e Google', $a['title'] === 'Titolo' && trim($a['content']) === '<p>Testo buono.</p>' && $a['button_a_label'] === 'Gioca' && $a['seo_description'] === 'Per Google', $a);
prova('i campi vuoti tornano NULL, come li scrive il pannello', $a['seo_title'] === null && $a['button_b_link'] === null);
prova('tornano i tag', versione_stato(7)['dati']['tag'] === ['due', 'uno']);
prova('indirizzo, categoria, stato, data ed evidenza non si muovono', $fissi() === $fissiPrima, $fissi());
prova('quella che c’era è fra le versioni', conta_versioni(7) === 2 && versioni_di(7)[0]['dati']['title'] === 'Altro' && versioni_di(7)[0]['motivo'] === 'ripristino');
prova('e si chiama col suo nome', str_starts_with(versione_nome(versioni_di(7)[0]), 'prima del ripristino di oggi alle '), versione_nome(versioni_di(7)[0]));
prova('la versione rimessa risulta uguale ad adesso', versione_riassunto(versione_confronta(versioni_di(7)[1]['dati'], versione_stato(7)['dati'])) === 'È uguale a quella di adesso.');
rimetti_versione(versioni_di(7)[0]);
prova('si torna indietro anche da un ripristino', admin_articolo(7)['title'] === 'Altro' && versione_stato(7)['dati']['tag'] === ['tre']);

echo "\nQuante se ne tengono\n";
versioni_dimentica(7);
prova('«Cancella» le toglie tutte', conta_versioni(7) === 0);
foreach (['10:42:05', '10:42:01', '10:43:09'] as $ora) db()->prepare("INSERT INTO versioni_articoli (article_id, sostituita_il, motivo, dati) VALUES (7, ?, 'salvataggio', '{}')")->execute(["2025-12-28 $ora"]);
$nomi = array_map('versione_nome', versioni_di(7));
prova('due salvataggi nello stesso minuto si distinguono dai secondi, gli altri no', $nomi === [
    'prima del salvataggio del 28 dicembre 2025 alle 10:43',
    'prima del salvataggio del 28 dicembre 2025 alle 10:42 e 1 secondo',
    'prima del salvataggio del 28 dicembre 2025 alle 10:42 e 5 secondi'], $nomi);
versioni_dimentica(7);
$metti = db()->prepare("INSERT INTO versioni_articoli (article_id, sostituita_il, motivo, dati) VALUES (7, ?, 'salvataggio', ?)");
foreach (['2026-11-01', '2026-11-02'] as $g) foreach ([9, 10, 11] as $h) $metti->execute([sprintf('%s %02d:00:00', $g, $h), json_encode(['title' => "$g $h"])]);
for ($m = 0; $m < 45; $m++) $metti->execute([sprintf('2026-11-03 09:%02d:00', $m), json_encode(['title' => "2026-11-03 $m"])]);
versioni_sfoltisci(7);
$titoli = array_map(static fn($v) => $v['dati']['title'], versioni_di(7));
prova('le ultime trenta, più la prima di ogni giorno prima', count($titoli) === 33 && array_slice($titoli, 30) === ['2026-11-03 0', '2026-11-02 9', '2026-11-01 9'], [count($titoli), array_slice($titoli, 29)]);
prova('una versione scritta prima che un campo esistesse si legge lo stesso', versioni_di(7)[0]['dati']['seo_title'] === '' && versioni_di(7)[0]['dati']['tag'] === []);

echo "\nDa uno script, e quando l’articolo se ne va\n";
$altra = nuovo_db(); assicura_versioni(db());
$altra->exec('CREATE TABLE versioni_articoli (id INTEGER PRIMARY KEY, article_id INT, salvata_il TEXT, sostituita_il TEXT, motivo TEXT, dati TEXT)');
$altra->exec("INSERT INTO articles (id, title, content, created_at) VALUES (1, 'A', '<p>a</p>', '2026-01-01 00:00:00')");
$p = versione_stato(1, $altra);
$altra->exec("UPDATE articles SET content = '<p>b</p>' WHERE id = 1");
prova('uno script conserva la versione con la sua connessione', versione_conserva(1, $p, 'script', $altra)
    && $altra->query("SELECT motivo FROM versioni_articoli")->fetchColumn() === 'script' && conta_versioni(1) === 0);
elimina_articolo(7);
prova('eliminare un articolo porta via anche le sue versioni', conta_versioni(7) === 0);

echo "\n" . ($fallite === 0 ? "Tutte e $passate le prove passano.\n\n" : "$passate passate, $fallite FALLITE.\n\n");
exit($fallite === 0 ? 0 : 1);
