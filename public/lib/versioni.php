<?php
/**
 * Le versioni di un articolo.
 *
 * Fino al 30 dicembre 2026 un salvataggio cancellava il testo di prima: chi
 * toglieva un paragrafo per sbaglio poteva solo cercarlo, a mano, dentro una
 * copia settimanale del database. Adesso ogni salvataggio che cambia qualcosa
 * mette da parte la versione che sostituisce, e il pannello la rimette con un
 * pulsante (admin/versioni.php).
 *
 * Come funziona:
 *  - si legge l'articolo prima di scrivere (versione_stato), e dopo aver
 *    scritto lo si confronta con quello che c'è adesso (versione_conserva):
 *    se non è cambiato niente, non si conserva niente;
 *  - la versione di adesso sta in `articles`, come sempre; in
 *    `versioni_articoli` ci sono solo quelle passate;
 *  - rimettere una versione è un salvataggio come gli altri: quella che c'era
 *    finisce fra le versioni, quindi si torna sempre indietro;
 *  - conservare una versione non deve MAI impedire un salvataggio: se qualcosa
 *    va storto si scrive nel log e si va avanti.
 *
 * Il file ha bisogno solo di safe_html.php e non dipende dal pannello: lo usano
 * anche gli script di scripts/server-tools/, passando la loro connessione.
 */

declare(strict_types=1);

require_once __DIR__ . '/safe_html.php';

/**
 * Quello che una versione conserva e rimette, oltre ai tag. Indirizzo, sezione,
 * stato, data ed evidenza no: rimettere un testo di ieri non deve spostare
 * l'articolo, né farlo sparire dal sito.
 */
const VERSIONE_CAMPI = [
    'title'           => 'Titolo',
    'excerpt'         => 'Riassunto',
    'content'         => 'Testo',
    'cover_image'     => 'Copertina',
    'button_a_label'  => 'Testo del primo pulsante',
    'button_a_link'   => 'Link del primo pulsante',
    'button_b_label'  => 'Testo del secondo pulsante',
    'button_b_link'   => 'Link del secondo pulsante',
    'seo_title'       => 'Titolo per Google',
    'seo_description' => 'Descrizione per Google',
    'focus_keyword'   => 'Parola chiave',
];

/** Le colonne che in `articles` valgono NULL quando sono vuote, come le scrive salva_articolo(). */
const VERSIONE_CAMPI_NULLI = ['button_a_label', 'button_a_link', 'button_b_label', 'button_b_link',
                              'seo_title', 'seo_description', 'focus_keyword'];

/* Quante se ne tengono: le ultime trenta. Più indietro resta, per ogni giorno,
   quella che c'era prima di cominciare a toccare l'articolo: un pomeriggio di
   ritocchi non deve cancellare la versione della settimana scorsa. */
const VERSIONI_RECENTI = 30;
const VERSIONI_MASSIMO = 100;

/* ── Conservare e rimettere ──────────────────────────────────────────────── */

/**
 * Com'è adesso un articolo, per quello che riguarda le versioni.
 *
 * @return array{dati: array<string, mixed>, salvata_il: string}|null
 */
function versione_stato(int $id, ?PDO $db = null): ?array {
    $db ??= db();
    $q = $db->prepare('SELECT * FROM articles WHERE id = ?');
    $q->execute([$id]);
    $a = $q->fetch(PDO::FETCH_ASSOC);
    if (!$a) return null;

    $dati = [];
    foreach (array_keys(VERSIONE_CAMPI) as $campo) $dati[$campo] = (string)($a[$campo] ?? '');
    $q = $db->prepare('SELECT t.name FROM article_tags x JOIN tags t ON t.id = x.tag_id
                       WHERE x.article_id = ? ORDER BY t.name');
    $q->execute([$id]);
    $dati['tag'] = $q->fetchAll(PDO::FETCH_COLUMN);

    return ['dati' => $dati, 'salvata_il' => (string)($a['updated_at'] ?: $a['created_at'])];
}

/**
 * Due stati con la stessa impronta sono lo stesso articolo: aprirlo e premere
 * Salva senza toccare niente non deve lasciare una versione.
 */
function versione_impronta(array $dati): string {
    $piano = array_map(static fn($v) => is_array($v) ? $v : versione_codice_piano((string)$v), $dati);
    ksort($piano);
    return sha1((string)json_encode($piano, JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * Il corpo come lo vede chi legge. Conta quello che il sito mostra, quindi il
 * testo passa dalla stessa ripulitura (safe_html): le classi e gli <span> che
 * l'editor di primavera ha lasciato in mezzo agli articoli vecchi non si sono
 * mai visti, e quando l'editor di oggi li toglie non è una modifica.
 *
 * Si toglie poi quello che l'editor cambia da sé a ogni salvataggio: gli spazi
 * e gli a capo nel codice, i paragrafi vuoti, il paragrafo intorno a
 * un'immagine sola o dentro una voce d'elenco, gli attributi tecnici.
 */
function versione_codice_piano(string $html): string {
    if (!str_contains($html, '<')) return trim(preg_replace('/\s+/u', ' ', $html) ?? $html);

    $blocchi = 'p|h[1-6]|ul|ol|li|table|thead|tbody|tr|td|th|figure|figcaption|blockquote|hr|pre|div|iframe';
    $h = (string)preg_replace_callback('/<(?:a|img|iframe)\b[^>]*>/i', static fn(array $m): string => (string)preg_replace(
        ['/\s+(?:allowfullscreen|allow|loading|rel)(?:="[^"]*")?(?=[\s>\/])/i', '/\s+title="Video YouTube"/', '#(/embed/[\w-]{11})\?[^"]*#'],
        ['', '', '$1'], $m[0]), safe_html($html));
    $h = preg_replace([
        '/<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>/iu',
        '/<p>\s*((?:<img\b[^>]*>|<iframe\b[^>]*><\/iframe>|\s)+)<\/p>/i',
        '/<li>\s*<p>((?:(?!<\/?p\b).)*)<\/p>\s*<\/li>/is',
        '/\s+/u',
        "/ (?=<\\/?(?:$blocchi)\\b)/i",
        "/(<\\/?(?:$blocchi)\\b[^>]*>) /i",
    ], ['', '$1', '<li>$1</li>', ' ', '', '$1'], $h);
    return trim($h ?? $html);
}

/**
 * Mette da parte $prima, se l'articolo adesso è diverso. Si chiama dopo aver
 * scritto tutto, tag compresi.
 *
 * @param array|null $prima  quello che versione_stato() aveva dato prima di scrivere
 * @param string     $motivo salvataggio, ripristino o script
 */
function versione_conserva(int $id, ?array $prima, string $motivo = 'salvataggio', ?PDO $db = null): bool {
    if (!$prima) return false;
    try {
        $db ??= db();
        $adesso = versione_stato($id, $db);
        if (!$adesso || versione_impronta($adesso['dati']) === versione_impronta($prima['dati'])) return false;

        /* `updated_at` a volte la scrive MySQL, con l'ora di Los Angeles: se è
           più vecchia dell'ultima sostituzione, la data vera è quella. */
        $q = $db->prepare('SELECT MAX(sostituita_il) FROM versioni_articoli WHERE article_id = ?');
        $q->execute([$id]);
        $salvata = max((string)$q->fetchColumn(), $prima['salvata_il']);

        $db->prepare('INSERT INTO versioni_articoli (article_id, salvata_il, sostituita_il, motivo, dati)
                      VALUES (?, ?, ?, ?, ?)')
           ->execute([$id, $salvata ?: null, date('Y-m-d H:i:s'), $motivo,
                      json_encode($prima['dati'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]);
        versioni_sfoltisci($id, $db);
        return true;
    } catch (Throwable $e) {
        error_log('versioni: non conservata per l\'articolo ' . $id . ' — ' . $e->getMessage());
        return false;
    }
}

/** Toglie quelle di troppo: vedi VERSIONI_RECENTI. */
function versioni_sfoltisci(int $id, ?PDO $db = null): void {
    $db ??= db();
    $q = $db->prepare('SELECT id, sostituita_il FROM versioni_articoli WHERE article_id = ? ORDER BY id DESC');
    $q->execute([$id]);
    $tutte = $q->fetchAll(PDO::FETCH_ASSOC);
    if (count($tutte) <= VERSIONI_RECENTI) return;

    $primaDelGiorno = [];   // dalla più nuova alla più vecchia: di ogni giorno resta l'ultima incontrata
    foreach ($tutte as $v) $primaDelGiorno[substr((string)$v['sostituita_il'], 0, 10)] = (int)$v['id'];

    $tenute = 0;
    $via = $db->prepare('DELETE FROM versioni_articoli WHERE id = ?');
    foreach ($tutte as $n => $v) {
        $tieni = $n < VERSIONI_RECENTI
              || (in_array((int)$v['id'], $primaDelGiorno, true) && $tenute < VERSIONI_MASSIMO);
        if ($tieni) $tenute++;
        else $via->execute([(int)$v['id']]);
    }
}

function conta_versioni(int $id): int {
    try {
        $q = db()->prepare('SELECT COUNT(*) FROM versioni_articoli WHERE article_id = ?');
        $q->execute([$id]);
        return (int)$q->fetchColumn();
    } catch (PDOException $e) {
        return 0;   // la tabella non c'è ancora: si crea alla prima apertura del pannello
    }
}

/** Le versioni passate di un articolo, dalla più recente. Due che si chiamerebbero uguale dicono anche i secondi. */
function versioni_di(int $id): array {
    $q = db()->prepare('SELECT * FROM versioni_articoli WHERE article_id = ? ORDER BY id DESC');
    $q->execute([$id]);
    $versioni = array_map('versione_letta', $q->fetchAll(PDO::FETCH_ASSOC));
    $quante = array_count_values(array_map('versione_nome', $versioni));
    return array_map(static fn(array $v): array => $v + ['secondi' => $quante[versione_nome($v)] > 1], $versioni);
}

/** Una versione, se è di quell'articolo. */
function versione(int $idVersione, int $idArticolo): ?array {
    $q = db()->prepare('SELECT * FROM versioni_articoli WHERE id = ? AND article_id = ?');
    $q->execute([$idVersione, $idArticolo]);
    $v = $q->fetch(PDO::FETCH_ASSOC);
    return $v ? versione_letta($v) : null;
}

/** I dati di una versione tornano un array completo, anche se è stata scritta prima che un campo esistesse. */
function versione_letta(array $riga): array {
    $letti = json_decode((string)$riga['dati'], true);
    $letti = is_array($letti) ? $letti : [];
    $dati = [];
    foreach (array_keys(VERSIONE_CAMPI) as $campo) $dati[$campo] = (string)($letti[$campo] ?? '');
    $dati['tag'] = array_values(array_map('strval', (array)($letti['tag'] ?? [])));
    return ['dati' => $dati] + $riga;
}

/**
 * Rimette una versione. Scrive solo i suoi campi, e non passa da
 * salva_articolo(): quella ricalcola anche l'indirizzo, che qui non si tocca.
 */
function rimetti_versione(array $v): void {
    $id = (int)$v['article_id'];
    $prima = versione_stato($id);
    if (!$prima) return;

    $campi = [];
    foreach (array_keys(VERSIONE_CAMPI) as $campo) {
        $valore = $v['dati'][$campo];
        $campi[$campo] = $valore === '' && in_array($campo, VERSIONE_CAMPI_NULLI, true) ? null : $valore;
    }
    $pezzi = implode(', ', array_map(static fn($c) => "$c = :$c", array_keys($campi)));
    db()->prepare("UPDATE articles SET $pezzi, updated_at = :adesso WHERE id = :id")
        ->execute($campi + ['adesso' => date('Y-m-d H:i:s'), 'id' => $id]);
    imposta_tag_articolo($id, $v['dati']['tag']);

    versione_conserva($id, $prima, 'ripristino');
}

/** Le cancella tutte: serve quando da un articolo si toglie un dato che non deve restare da nessuna parte. */
function versioni_dimentica(int $id): void {
    db()->prepare('DELETE FROM versioni_articoli WHERE article_id = ?')->execute([$id]);
}

/** Le immagini di una versione che sul server non ci sono più: rimetterla le lascerebbe rotte. */
function versione_immagini_perse(array $dati): array {
    if (IN_SVILUPPO) return [];   // in sviluppo le immagini stanno sul sito vero
    preg_match_all('#/uploads/[^"\'\s<>?]+\.(?:webp|png|jpe?g|gif)#i', $dati['content'] . ' ' . $dati['cover_image'], $m);
    return array_values(array_filter(array_unique($m[0]),
        static fn(string $p): bool => !is_file(__DIR__ . '/..' . rawurldecode($p))));
}

/* ── Dire quando ─────────────────────────────────────────────────────────── */

/**
 * «oggi alle 10:42», «ieri alle 18:03», «l’8 dicembre 2026 alle 9:15»; con $di,
 * «di oggi alle 10:42», «di ieri alle 18:03», «dell’8 dicembre 2026 alle 9:15».
 */
function versione_quando(string $quando, bool $di = false): string {
    $t = strtotime($quando);
    if ($t === false) return '';
    $ora = (int)date('G', $t);
    $alle = ($ora === 1 ? 'all’1' : 'alle ' . $ora) . date(':i', $t);
    $giorno = date('Y-m-d', $t);
    if ($giorno === date('Y-m-d')) return ($di ? 'di ' : '') . 'oggi ' . $alle;
    if ($giorno === date('Y-m-d', strtotime('yesterday'))) return ($di ? 'di ' : '') . 'ieri ' . $alle;
    // L'otto e l'undici vogliono l'apostrofo.
    $vocale = in_array((int)date('j', $t), [8, 11], true);
    return ($di ? ($vocale ? 'dell’' : 'del ') : ($vocale ? 'l’' : 'il ')) . data_lunga($quando) . ' ' . $alle;
}

/**
 * Il nome di una versione: «prima del salvataggio di oggi alle 10:42». Si dice
 * quando è stata sostituita, non quando era stata scritta: chi ha appena
 * sbagliato sa quando ha premuto Salva, e cerca com'era un attimo prima.
 */
function versione_nome(array $v): string {
    $che = ['ripristino' => 'del ripristino', 'script' => 'della correzione automatica'][$v['motivo']] ?? 'del salvataggio';
    $secondi = (int)date('s', (int)strtotime((string)$v['sostituita_il']));
    return 'prima ' . $che . ' ' . versione_quando((string)$v['sostituita_il'], true)
         . (empty($v['secondi']) ? '' : ' e ' . $secondi . ($secondi === 1 ? ' secondo' : ' secondi'));
}

/* ── Dire che cosa cambia ────────────────────────────────────────────────── */

/**
 * Il corpo come si legge, un punto alla volta: un paragrafo, un titolo, una
 * voce d'elenco, un'immagine, un video. Di ogni punto c'è il testo, che si
 * confronta e si mostra, e la forma (tag, link, grassetti), che si confronta
 * soltanto.
 *
 * @return list<array{testo: string, forma: string}>
 */
function versione_punti(string $html): array {
    $html = versione_codice_piano($html);
    $attributo = static fn(string $tag, string $nome): string =>
        preg_match('/\b' . $nome . '\s*=\s*"([^"]*)"/i', $tag, $m) ? $m[1] : '';
    // Un'immagine e un video sono punti anche loro, detti a parole; l'indirizzo va nella forma.
    $html = (string)preg_replace_callback('#<img\b[^>]*>#i', static function (array $m) use ($attributo): string {
        $src = $attributo($m[0], 'src');
        return '<p><a href="' . $src . '">Immagine: ' . (trim($attributo($m[0], 'alt')) ?: basename($src)) . '</a></p>';
    }, $html);
    $html = (string)preg_replace_callback('#<iframe\b[^>]*>(?:\s*</iframe>)?#i', static function (array $m) use ($attributo): string {
        $titolo = trim($attributo($m[0], 'title'));
        // «Video YouTube» è quello che l'editor scrive a un video senza nome: vale come nessuno.
        return '<p><a href="' . $attributo($m[0], 'src') . '">'
             . ($titolo === '' || $titolo === 'Video YouTube' ? 'Video senza titolo' : 'Video: ' . $titolo) . '</a></p>';
    }, $html);

    $spazi = static fn(string $t): string => trim(preg_replace('/\s+/u', ' ', $t) ?? $t);
    $pezzi = preg_split('#<(/?)(p|h[1-6]|li|tr|pre|figcaption|figure|hr|br|blockquote|table|thead|tbody|tfoot|ul|ol|div)\b[^>]*>#i',
                        $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    // [testo, «/» o niente, nome del tag, testo, …]: ogni testo segue il suo tag.
    $punti = [];
    $citazione = 0;
    for ($i = 0; $i < count($pezzi); $i += 3) {
        $apre = $i > 0 && $pezzi[$i - 2] === '';
        $tag = $i > 0 ? strtolower($pezzi[$i - 1]) : '';
        if ($tag === 'blockquote') $citazione += $apre ? 1 : -1;
        if (!$apre) $tag = '';
        $nudo = strip_tags(str_ireplace(['</td>', '</th>'], ' · ', $pezzi[$i]));
        $testo = trim($spazi(html_entity_decode($nudo, ENT_QUOTES | ENT_HTML5, 'UTF-8')), ' ·');
        if ($testo !== '') $punti[] = ['testo' => $testo, 'forma' => ($citazione > 0 ? 'citazione ' : '') . $tag . '|' . $spazi($pezzi[$i])];
    }
    return $punti;
}

/**
 * I tratti in cui due elenchi differiscono, nell'ordine: [da dove in A, quanti,
 * da dove in B, quanti]. Tutto il resto è uguale.
 *
 * @param list<string> $a
 * @param list<string> $b
 * @return list<array{0: int, 1: int, 2: int, 3: int}>
 */
function versione_tratti(array $a, array $b): array {
    $na = count($a); $nb = count($b);
    // Quasi sempre cambia un punto solo: l'inizio e la fine uguali si saltano.
    $testa = 0;
    while ($testa < $na && $testa < $nb && $a[$testa] === $b[$testa]) $testa++;
    $coda = 0;
    while ($coda < $na - $testa && $coda < $nb - $testa && $a[$na - 1 - $coda] === $b[$nb - 1 - $coda]) $coda++;
    $ma = $na - $testa - $coda; $mb = $nb - $testa - $coda;
    if ($ma === 0 && $mb === 0) return [];
    // Un tratto troppo grande da confrontare pezzo per pezzo si dà per diverso tutto intero.
    if ($ma === 0 || $mb === 0 || $ma * $mb > 400000) return [[$testa, $ma, $testa, $mb]];

    // La sottosequenza comune più lunga, dal fondo.
    $l = array_fill(0, $ma + 1, array_fill(0, $mb + 1, 0));
    for ($i = $ma - 1; $i >= 0; $i--) {
        for ($j = $mb - 1; $j >= 0; $j--) {
            $l[$i][$j] = $a[$testa + $i] === $b[$testa + $j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
        }
    }
    $uguali = static fn(int $i, int $j): bool => $i < $ma && $j < $mb && $a[$testa + $i] === $b[$testa + $j];
    $tratti = [];
    $i = $j = 0;
    while ($i < $ma || $j < $mb) {
        if ($uguali($i, $j)) { $i++; $j++; continue; }
        [$i0, $j0] = [$i, $j];
        while (($i < $ma || $j < $mb) && !$uguali($i, $j)) {
            if ($j >= $mb || ($i < $ma && $l[$i + 1][$j] >= $l[$i][$j + 1])) $i++; else $j++;
        }
        $tratti[] = [$testa + $i0, $i - $i0, $testa + $j0, $j - $j0];
    }
    return $tratti;
}

/** Quanto si somigliano due frasi, da 0 a 1: le parole in comune, nello stesso ordine. */
function versione_somiglianza(string $a, string $b): float {
    $pa = explode(' ', $a); $pb = explode(' ', $b);
    $diverse = array_sum(array_column(versione_tratti($pa, $pb), 1));
    return 2 * (count($pa) - $diverse) / (count($pa) + count($pb));
}

/**
 * Dentro un punto cambiato, solo il pezzo che cambia, con qualche parola
 * intorno: chi ascolta non deve sentire due volte un paragrafo intero per
 * trovare una parola. Le parole diverse stanno fra \x02 e \x03, per chi le
 * vuole mettere in risalto: versione_piano() li toglie.
 *
 * @return list<array{0: string, 1: string}>  [allora, adesso]
 */
function versione_ritagli(string $allora, string $adesso, int $intorno = 5): array {
    $a = explode(' ', $allora); $b = explode(' ', $adesso);
    // Due cambi vicini si leggono insieme.
    $uniti = [];
    foreach (versione_tratti($a, $b) as $t) {
        $u = count($uniti) - 1;
        if ($u >= 0 && $t[0] - ($uniti[$u][0] + $uniti[$u][1]) <= 2 * $intorno) {
            $uniti[$u][1] = $t[0] + $t[1] - $uniti[$u][0];
            $uniti[$u][3] = $t[2] + $t[3] - $uniti[$u][2];
        } else $uniti[] = $t;
    }
    if (count($uniti) > 4) return [[$allora, $adesso]];

    $ritaglio = static function (array $parole, int $da, int $quante) use ($intorno): string {
        $inizio = max(0, $da - $intorno);
        $fine = min(count($parole), $da + $quante + $intorno);
        if ($quante > 0) {
            $parole[$da] = "\x02" . $parole[$da];
            $parole[$da + $quante - 1] .= "\x03";
        }
        return ($inizio > 0 ? '…' : '') . implode(' ', array_slice($parole, $inizio, $fine - $inizio))
             . ($fine < count($parole) ? '…' : '');
    };
    return array_map(static fn(array $t) => [$ritaglio($a, $t[0], $t[1]), $ritaglio($b, $t[2], $t[3])], $uniti);
}

function versione_piano(string $t): string {
    return str_replace(["\x02", "\x03"], '', $t);
}

/**
 * Il confronto fra due corpi, punto per punto.
 *
 * @return array{punti: list<array{che: string, allora: string, adesso: string}>, forma: int}
 *         «che» è cambiato, manca (c'era allora) o dopo (c'è solo adesso);
 *         «forma» conta i punti con lo stesso testo e link o formattazione diversi.
 */
function versione_confronta_testo(string $allora, string $adesso): array {
    $a = versione_punti($allora); $b = versione_punti($adesso);
    $ta = array_column($a, 'testo'); $tb = array_column($b, 'testo');
    $punti = [];
    $forma = 0;
    $pa = $pb = 0;
    $stessaForma = static function (int $finoA) use (&$pa, &$pb, &$forma, $a, $b): void {
        for (; $pa < $finoA; $pa++, $pb++) if ($a[$pa]['forma'] !== $b[$pb]['forma']) $forma++;
    };
    foreach (versione_tratti($ta, $tb) as [$ia, $na, $ib, $nb]) {
        $stessaForma($ia);
        // Dentro il tratto, ogni punto di allora cerca il suo di adesso: il primo, in ordine, che gli somiglia.
        $j = $ib;
        for ($i = $ia; $i < $ia + $na; $i++) {
            $compagno = null;
            for ($k = $j; $k < $ib + $nb; $k++) {
                if (versione_somiglianza($ta[$i], $tb[$k]) >= 0.5) { $compagno = $k; break; }
            }
            if ($compagno === null) { $punti[] = ['che' => 'manca', 'allora' => $ta[$i], 'adesso' => '']; continue; }
            for (; $j < $compagno; $j++) $punti[] = ['che' => 'dopo', 'allora' => '', 'adesso' => $tb[$j]];
            foreach (versione_ritagli($ta[$i], $tb[$compagno]) as [$x, $y]) {
                $punti[] = ['che' => 'cambiato', 'allora' => $x, 'adesso' => $y];
            }
            $j = $compagno + 1;
        }
        for (; $j < $ib + $nb; $j++) $punti[] = ['che' => 'dopo', 'allora' => '', 'adesso' => $tb[$j]];
        [$pa, $pb] = [$ia + $na, $ib + $nb];
    }
    $stessaForma(count($a));
    return ['punti' => $punti, 'forma' => $forma];
}

/**
 * Tutto quello che distingue una versione da come l'articolo è adesso.
 *
 * @return array{uguale: bool, campi: list<array{nome: string, allora: string, adesso: string}>,
 *               punti: list<array>, forma: int, parole: array{0: int, 1: int}}
 */
function versione_confronta(array $allora, array $adesso): array {
    $campi = [];
    foreach (VERSIONE_CAMPI as $campo => $nome) {
        if ($campo === 'content') continue;
        [$x, $y] = [trim($allora[$campo]), trim($adesso[$campo])];
        if ($campo === 'cover_image') [$x, $y] = [basename($x), basename($y)];
        if ($x !== $y) $campi[] = ['nome' => $nome, 'allora' => $x, 'adesso' => $y];
    }
    if ($allora['tag'] !== $adesso['tag']) {
        $campi[] = ['nome' => 'Tag', 'allora' => implode(', ', $allora['tag']), 'adesso' => implode(', ', $adesso['tag'])];
    }
    $parole = static fn(string $html): int => count(array_filter(explode(' ', implode(' ', array_column(versione_punti($html), 'testo')))));
    return ['uguale' => versione_impronta($allora) === versione_impronta($adesso), 'campi' => $campi,
            'parole' => [$parole($allora['content']), $parole($adesso['content'])]]
         + versione_confronta_testo($allora['content'], $adesso['content']);
}

/** Il confronto in una frase, per l'elenco: si capisce che versione è senza aprirla. */
function versione_riassunto(array $c): string {
    if ($c['uguale']) return 'È uguale a quella di adesso.';

    $n = array_count_values(array_column($c['punti'], 'che'));
    $testo = [];
    if ($k = $n['cambiato'] ?? 0) $testo[] = $k === 1 ? '1 punto cambiato' : "$k punti cambiati";
    if ($k = $n['manca'] ?? 0)    $testo[] = $k === 1 ? '1 che adesso manca' : "$k che adesso mancano";
    if ($k = $n['dopo'] ?? 0)     $testo[] = $k === 1 ? '1 aggiunto dopo' : "$k aggiunti dopo";

    $frasi = [];
    if ($testo) {
        $frasi[] = 'Nel testo: ' . implode(', ', $testo) . '.';
        $frasi[] = 'Allora ' . number_format($c['parole'][0], 0, ',', '.') . ' parole, adesso '
                 . number_format($c['parole'][1], 0, ',', '.') . '.';
    } elseif ($c['forma']) {
        $frasi[] = 'Le parole del testo sono le stesse: cambiano solo link o formattazione.';
    }
    if ($c['campi']) {
        $nomi = array_map(static fn($f) => mb_strtolower(mb_substr($f['nome'], 0, 1)) . mb_substr($f['nome'], 1), $c['campi']);
        $ultimo = array_pop($nomi);
        $frasi[] = ($testo ? 'Diverso anche: ' : 'Diverso: ') . ($nomi ? implode(', ', $nomi) . ' e ' : '') . $ultimo . '.';
    }
    return $frasi ? implode(' ', $frasi) : 'Cambia solo il codice della pagina: si legge uguale.';
}
