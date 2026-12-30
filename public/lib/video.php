<?php
/**
 * I video di YouTube, caricati solo quando il lettore li avvia.
 *
 * Revisione del 16 ottobre 2026, M12. safe_html() lascia passare un iframe
 * solo se viene da youtube-nocookie.com. «Senza cookie» però non vuol dire
 * «senza Google»: l'iframe si caricava appena arrivava sullo schermo, e già
 * quella richiesta mandava a Google l'indirizzo IP del lettore, senza che
 * l'informativa lo dicesse. È lo stesso motivo per cui i caratteri del sito
 * sono stati portati in casa.
 *
 * Al posto dell'iframe c'è un riquadro, e l'iframe nasce solo al clic
 * (assets/js/video.js). Senza JavaScript resta il link a YouTube.
 *
 * Dal 30 dicembre 2026 il riquadro mostra la copertina vera del video, e sotto
 * una barra con il pulsante, il titolo e il link. Prima era un pannello vuoto,
 * perché l'immagine di copertina sta su un server di Google e chiederla da qui
 * avrebbe detto a Google chi legge. Adesso la chiede il nostro server, una
 * volta, e la tiene in casa: vedi «La copertina e il titolo», qui sotto. Il
 * browser del lettore continua a non parlare con Google prima del clic.
 */

declare(strict_types=1);

const VIDEO_EMBED = '#^https://www\.youtube-nocookie\.com/embed/([A-Za-z0-9_-]{11})#';

/** Il nome che l'editor e safe_html() danno a un video che non ne ha uno. */
const VIDEO_SENZA_NOME = 'Video YouTube';

/* ── La copertina e il titolo ─────────────────────────────────────────────
   Per ogni video si tengono due cose: l'immagine, in uploads/video/, e una
   scheda con il titolo e la scadenza, in cartella_privata('video').

   Si prendono la prima volta che la pagina serve, da qualunque strada sia
   arrivato l'articolo (pannello, script, copia di sicurezza): quella visita
   aspetta qualche decimo di secondo, le altre niente. Il tempo massimo è
   VIDEO_ATTESA_MS per tutti i video della pagina insieme. Se YouTube non
   risponde, o il video non è ancora pubblico, il riquadro esce senza
   copertina e si riprova più tardi, sempre più di rado.

   Dopo VIDEO_FRESCA si riguarda, perché su YouTube la copertina può cambiare.
   Per rifarne una subito basta cancellare la sua immagine. */

const VIDEO_CARTELLA  = __DIR__ . '/../uploads/video';
const VIDEO_FRESCA    = 7 * 86400;
const VIDEO_RIPROVA   = 600;      // dieci minuti dopo il primo fallimento, poi un'ora, sei ore, un giorno
const VIDEO_ATTESA_MS = 4000;

/**
 * Titolo e copertina di questi video, dalla scheda o, se manca o è scaduta, da YouTube.
 *
 * @param list<string> $ids
 * @param callable(array<string,string>): array<string,string>|null $prendi per le prove: al posto della rete
 * @return array<string, array{titolo: string, copertina: string}> la copertina è un nome in VIDEO_CARTELLA, o ''
 */
function video_schede(array $ids, ?callable $prendi = null): array {
    $schede = [];
    $indirizzi = [];
    foreach (array_unique($ids) as $id) {
        $schede[$id] = video_scheda_leggi($id);
        if ($schede[$id]['scade'] > time()) continue;

        // Chi arriva mentre si aspetta YouTube non aspetta anche lui.
        video_scheda_scrivi($id, ['scade' => time() + 30] + $schede[$id]);
        $indirizzi["$id grande"]  = "https://i.ytimg.com/vi/$id/maxresdefault.jpg";
        $indirizzi["$id piccola"] = "https://i.ytimg.com/vi/$id/hqdefault.jpg";
        $indirizzi["$id titolo"]  = 'https://www.youtube.com/oembed?format=json&url='
                                  . rawurlencode("https://www.youtube.com/watch?v=$id");
    }
    if (!$indirizzi) return $schede;

    $presi = ($prendi ?? 'video_prendi')($indirizzi);
    foreach ($schede as $id => $s) {
        if (!isset($indirizzi["$id titolo"])) continue;

        $dati = json_decode($presi["$id titolo"] ?? '', true);
        $titolo = video_titolo_pulito(is_array($dati) ? (string)($dati['title'] ?? '') : '');
        if ($titolo !== '') $s['titolo'] = $titolo;

        // La grande è 1280×720; un video che non ce l'ha risponde 404 e resta la piccola, che hanno tutti.
        $copertina = video_copertina_salva($id, $presi["$id grande"] ?? '')
                  ?: video_copertina_salva($id, $presi["$id piccola"] ?? '');
        if ($copertina !== '') {
            $s['copertina'] = $copertina;
            $s['falliti'] = 0;
            $s['scade'] = time() + ($s['titolo'] !== '' ? VIDEO_FRESCA : 86400);
        } else {
            // La copertina di prima, se c'era, resta buona.
            $s['scade'] = time() + (int)min(86400, VIDEO_RIPROVA * 6 ** $s['falliti']);
            $s['falliti'] = min(5, $s['falliti'] + 1);
        }
        video_scheda_scrivi($id, $s);
        $schede[$id] = $s;
    }
    return $schede;
}

/** Un titolo di YouTube scritto come si scrive qui: l'apostrofo giusto, e niente cancelletti davanti alle parole. */
function video_titolo_pulito(string $titolo): string {
    $titolo = (string)preg_replace(['/#(?=\p{L})/u', '/\s+/u'], ['', ' '], $titolo);
    return mb_substr(trim(str_replace("'", '’', $titolo)), 0, 150);
}

/** @return array{titolo: string, copertina: string, scade: int, falliti: int} */
function video_scheda_leggi(string $id): array {
    $file = cartella_privata('video') . '/' . $id . '.json';
    $letta = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    $s = [
        'titolo'    => (string)($letta['titolo'] ?? ''),
        'copertina' => basename((string)($letta['copertina'] ?? '')),
        'scade'     => (int)($letta['scade'] ?? 0),
        'falliti'   => (int)($letta['falliti'] ?? 0),
    ];
    // L'immagine non c'è più: si riprende.
    if ($s['copertina'] !== '' && !is_file(VIDEO_CARTELLA . '/' . $s['copertina'])) {
        $s['copertina'] = '';
        $s['scade'] = 0;
    }
    return $s;
}

function video_scheda_scrivi(string $id, array $s): void {
    video_file_scrivi(cartella_privata('video') . '/' . $id . '.json',
        (string)json_encode($s, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** Prima un file provvisorio, poi il cambio di nome: chi legge non trova mai un file a metà. */
function video_file_scrivi(string $file, string $dati): bool {
    $provvisorio = $file . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($provvisorio, $dati) !== strlen($dati)) { @unlink($provvisorio); return false; }
    return @rename($provvisorio, $file) || (@unlink($provvisorio) && false);
}

/**
 * Mette la copertina in uploads/video/, in WebP come le altre immagini del sito
 * (o com'è, dove manca GD). Torna il nome del file, o '' se non è un'immagine buona.
 */
function video_copertina_salva(string $id, string $jpeg): string {
    $info = $jpeg !== '' ? @getimagesizefromstring($jpeg) : false;
    if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 320 || max($info[0], $info[1]) > 4000) return '';
    if (!is_dir(VIDEO_CARTELLA) && !@mkdir(VIDEO_CARTELLA, 0755, true)) return '';

    $nome = $id . '.jpg';
    $dati = $jpeg;
    if (function_exists('imagewebp') && ($immagine = @imagecreatefromstring($jpeg))) {
        ob_start();
        $riuscita = @imagewebp($immagine, null, 82);
        $webp = (string)ob_get_clean();
        if ($riuscita && $webp !== '') { $nome = $id . '.webp'; $dati = $webp; }
    }

    // Uguale a quella che c'è già: non si riscrive, così il suo indirizzo non cambia (?v=).
    $file = VIDEO_CARTELLA . '/' . $nome;
    if (is_file($file) && (string)@file_get_contents($file) === $dati) return $nome;
    return video_file_scrivi($file, $dati) ? $nome : '';
}

/**
 * Chiede più indirizzi insieme e torna i corpi di quelli arrivati interi con un 200.
 * Tutti insieme non superano VIDEO_ATTESA_MS. A YouTube arriva l'indirizzo del
 * nostro server e l'id del video: del lettore, niente.
 *
 * @param array<string,string> $indirizzi
 * @return array<string,string>
 */
function video_prendi(array $indirizzi): array {
    if (!function_exists('curl_multi_init')) return [];

    $giro = curl_multi_init();
    $maniglie = [];
    foreach ($indirizzi as $nome => $url) {
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_FOLLOWLOCATION    => false,
            CURLOPT_CONNECTTIMEOUT_MS => intdiv(VIDEO_ATTESA_MS, 2),
            CURLOPT_TIMEOUT_MS        => VIDEO_ATTESA_MS,
        ]);
        // Il PHP di Windows, in sviluppo, non ha un elenco suo di autorità: usa quello del sistema.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($c, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        curl_multi_add_handle($giro, $c);
        $maniglie[$nome] = $c;
    }

    do {
        $stato = curl_multi_exec($giro, $attive);
        if ($attive) curl_multi_select($giro, 0.2);
    } while ($attive && $stato === CURLM_OK);

    // Un file interrotto a metà ha risposto 200 lo stesso: conta anche l'esito.
    $intere = [];
    while ($m = curl_multi_info_read($giro)) {
        if ($m['result'] === CURLE_OK) $intere[] = $m['handle'];
    }
    $presi = [];
    foreach ($maniglie as $nome => $c) {
        if (in_array($c, $intere, true) && curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200) {
            $presi[$nome] = (string)curl_multi_getcontent($c);
        }
        curl_multi_remove_handle($giro, $c);
    }
    curl_multi_close($giro);
    return $presi;
}

/* ── Il riquadro ──────────────────────────────────────────────────────────
   Lo stesso per i video e per i promo. La copertina si vede intera e i comandi
   le stanno sotto: molte hanno il titolo proprio in basso, e un pulsante sopra
   lo coprirebbe. Si avvia dal pulsante o cliccando la copertina, che per
   main.css è un pezzo del pulsante. */

/** Un elemento con i suoi attributi e, se serve, il suo testo. */
function video_nodo(DOMDocument $doc, string $tag, array $attributi, string $testo = ''): DOMElement {
    $el = $doc->createElement($tag);
    foreach ($attributi as $nome => $valore) $el->setAttribute($nome, $valore);
    if ($testo !== '') $el->appendChild($doc->createTextNode($testo));
    return $el;
}

/**
 * @param array{sorgente: array{0: string, 1: string}, titolo: string, copertina: string,
 *              avvia: array{0: string, 1: string}, fuori: array<string,string>, fuori_testo: string,
 *              nota: string, nota_link?: array{0: string, 1: string}} $r
 */
function riquadro_al_clic(DOMDocument $doc, array $r): DOMElement {
    static $quanti = 0;
    $n = 'video-' . ++$quanti;

    $riquadro = video_nodo($doc, 'div', [
        'class' => 'video-attesa', $r['sorgente'][0] => $r['sorgente'][1], 'data-titolo' => $r['titolo'],
    ]);

    $quadro = video_nodo($doc, 'div', ['class' => 'video-quadro']);
    if ($r['copertina'] !== '') {
        // Il testo alternativo è vuoto: che video è lo dice già il pulsante.
        $quadro->appendChild(video_nodo($doc, 'img', [
            'class' => 'video-copertina', 'src' => $r['copertina'], 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async',
        ]));
    }
    $riquadro->appendChild($quadro);

    $barra = video_nodo($doc, 'div', ['class' => 'video-barra']);
    $barra->appendChild(video_nodo($doc, 'span', ['class' => 'video-titolo', 'id' => "$n-titolo"], $r['titolo']));
    // Il nome del pulsante comprende il titolo: con due video nella pagina, «Avvia il video» da solo non basta.
    $barra->appendChild(video_nodo($doc, 'button', [
        'type' => 'button', 'class' => 'video-pulsante ' . $r['avvia'][0], 'id' => "$n-avvia",
        'aria-labelledby' => "$n-avvia $n-titolo", 'aria-describedby' => "$n-nota",
    ], $r['avvia'][1]));
    $barra->appendChild(video_nodo($doc, 'a', ['class' => 'video-fuori', 'target' => '_blank'] + $r['fuori'], $r['fuori_testo']));
    $riquadro->appendChild($barra);

    $nota = video_nodo($doc, 'p', ['class' => 'video-nota', 'id' => "$n-nota", 'aria-live' => 'polite'], $r['nota']);
    if (isset($r['nota_link'])) {
        $nota->appendChild(video_nodo($doc, 'a', ['href' => $r['nota_link'][0]], $r['nota_link'][1]));
    }
    $riquadro->appendChild($nota);
    return $riquadro;
}

/** Il corpo di un articolo (già passato da safe_html) con i video al clic. */
function video_al_clic(string $html, ?callable $prendi = null): string {
    if (stripos($html, '<iframe') === false) return $html;

    $doc = new DOMDocument();
    $prima = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML('<?xml encoding="UTF-8"?><div id="sp-video">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prima);
    $radice = $ok ? $doc->getElementById('sp-video') : null;
    if (!$radice) return $html;

    $video = [];
    foreach (iterator_to_array($doc->getElementsByTagName('iframe')) as $iframe) {
        /** @var DOMElement $iframe */
        if (preg_match(VIDEO_EMBED, $iframe->getAttribute('src'), $m)) $video[] = [$iframe, $m[1]];
    }
    $schede = video_schede(array_column($video, 1), $prendi);

    foreach ($video as [$iframe, $id]) {
        $scheda = $schede[$id];
        // Vince il titolo scritto da chi ha fatto l'articolo; se non c'è, quello che il video ha su YouTube.
        $titolo = trim($iframe->getAttribute('title'));
        if ($titolo === '' || $titolo === VIDEO_SENZA_NOME) $titolo = $scheda['titolo'] ?: VIDEO_SENZA_NOME;

        $riquadro = riquadro_al_clic($doc, [
            'sorgente'    => ['data-video', 'https://www.youtube-nocookie.com/embed/' . $id],
            'titolo'      => $titolo,
            'copertina'   => $scheda['copertina'] !== '' ? asset_v('/uploads/video/' . $scheda['copertina']) : '',
            'avvia'       => ['video-avvia', 'Avvia il video'],
            'fuori'       => ['href' => 'https://www.youtube.com/watch?v=' . $id, 'rel' => 'noopener noreferrer',
                              'aria-label' => 'Guardalo su YouTube, in un’altra scheda'],
            'fuori_testo' => 'Su YouTube ↗',
            'nota'        => 'Avviandolo si carica da YouTube (Google). ',
            'nota_link'   => ['/privacy#video', 'Dettagli sulla privacy'],
        ]);

        /* Il riquadro vive dentro una figure.video. Gli articoli più vecchi
           hanno l'iframe nudo nel testo, a volte da solo in un paragrafo: lì la
           figura si crea, e prende il posto del paragrafo, che non la può
           contenere. */
        $genitore = $iframe->parentNode;
        if ($genitore instanceof DOMElement && $genitore->nodeName === 'figure'
            && $genitore->getAttribute('class') === 'video') {
            $genitore->replaceChild($riquadro, $iframe);
            continue;
        }
        $figura = video_nodo($doc, 'figure', ['class' => 'video']);
        $solo = $genitore instanceof DOMElement && $genitore->nodeName === 'p'
             && trim($genitore->textContent) === '' && $genitore->getElementsByTagName('*')->length === 1;
        $posto = $solo ? $genitore : $iframe;
        $posto->parentNode?->replaceChild($figura, $posto);
        $figura->appendChild($riquadro);
    }

    $fuori = '';
    foreach ($radice->childNodes as $n) $fuori .= $doc->saveHTML($n);
    return $fuori;
}

/* ── I promo animati ──────────────────────────────────────────────────────
   Dal 10 novembre 2026. Un promo è una pagina HTML a sé, con dentro script,
   suoni e caratteri (il primo è quello di L'Albero dei Racconti, 9 MB). Sta
   in /promo/ sul server, fuori dal repo come relitto/, e l'.htaccess gli manda
   una CSP sua, in sandbox: lo script gira, ma in un'origine opaca, senza i
   cookie del sito e senza poter toccare la pagina che lo contiene.

   Nell'articolo c'è solo un paragrafo con un link, che passa da safe_html e
   dall'editor senza eccezioni: <p><a href="/promo/nome.html">Titolo</a></p>.
   Qui diventa un riquadro come quello dei video, e l'iframe nasce solo al clic
   (assets/js/video.js): i 9 MB li scarica chi li vuole. La copertina, se c'è,
   è /promo/nome.webp, accanto alla pagina. Senza JavaScript, e nel feed, resta
   il link. */

const PROMO_PERCORSO = '#^/promo/([a-z0-9-]+)\.html$#';

/** Il corpo di un articolo con i promo al clic. */
function promo_al_clic(string $html): string {
    if (stripos($html, '/promo/') === false) return $html;

    $doc = new DOMDocument();
    $prima = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML('<?xml encoding="UTF-8"?><div id="sp-promo">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prima);
    $radice = $ok ? $doc->getElementById('sp-promo') : null;
    if (!$radice) return $html;

    foreach (iterator_to_array($doc->getElementsByTagName('p')) as $p) {
        /** @var DOMElement $p */
        // Solo un paragrafo che contiene il link e nient'altro: un link al
        // promo dentro una frase resta un link.
        $link = null;
        foreach ($p->childNodes as $n) {
            if ($n instanceof DOMText && trim($n->textContent) === '') continue;
            if ($link === null && $n instanceof DOMElement && $n->nodeName === 'a') { $link = $n; continue; }
            $link = null;
            break;
        }
        if (!$link || !preg_match(PROMO_PERCORSO, $link->getAttribute('href'), $m)) continue;
        $percorso = '/promo/' . $m[1] . '.html';
        $file = __DIR__ . '/..' . $percorso;
        $peso = is_file($file) ? ', circa ' . max(1, (int)round(filesize($file) / 1048576)) . ' MB' : '';
        $copertina = '/promo/' . $m[1] . '.webp';

        $figura = video_nodo($doc, 'figure', ['class' => 'video']);
        $figura->appendChild(riquadro_al_clic($doc, [
            'sorgente'    => ['data-promo', $percorso],
            'titolo'      => trim($link->textContent) ?: 'Il promo animato',
            'copertina'   => is_file(__DIR__ . '/..' . $copertina) ? asset_v($copertina) : '',
            'avvia'       => ['promo-avvia', 'Carica il promo'],
            'fuori'       => ['href' => $percorso, 'rel' => 'noopener',
                              'aria-label' => 'Aprilo a tutto schermo, in un’altra scheda'],
            'fuori_testo' => 'A tutto schermo ↗',
            'nota'        => 'Un’animazione con voce e musica' . $peso . ': sta su questo sito.',
        ]));
        $p->parentNode->replaceChild($figura, $p);
    }

    $fuori = '';
    foreach ($radice->childNodes as $n) $fuori .= $doc->saveHTML($n);
    return $fuori;
}

/**
 * Per il feed RSS: al posto dell'iframe, un link al video. I lettori di feed
 * gli iframe li buttano via quasi tutti, e quelli che li tengono li caricano
 * senza chiedere niente a nessuno.
 */
function video_come_link(string $html): string {
    return (string)preg_replace_callback(
        '#<iframe\b[^>]*\bsrc="https://www\.youtube-nocookie\.com/embed/([A-Za-z0-9_-]{11})[^"]*"[^>]*>\s*</iframe>#i',
        static fn(array $m): string => '<p><a href="https://www.youtube.com/watch?v=' . $m[1] . '">Guarda il video su YouTube</a></p>',
        $html
    );
}
