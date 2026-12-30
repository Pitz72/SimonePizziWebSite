<?php
/**
 * Prove su safe_html(): quello che deve passare, e quello che non deve.
 *
 *   php docs/collaudo/prova-safe-html.php
 *
 * Niente framework: si esegue e dice quante ne ha passate. Le prove che
 * contano sono le prime, quelle che riproducono i buchi di strip_tags —
 * gli attributi che passavano interi perché strip_tags non li guarda.
 */

declare(strict_types=1);

define('IN_SVILUPPO', true);
require __DIR__ . '/../../public/lib/helpers.php';
require __DIR__ . '/../../public/lib/safe_html.php';

$passate = 0;
$fallite = 0;

/** L'HTML ripulito deve contenere (o non contenere) certe cose. */
function prova(string $nome, string $ingresso, array $deve_contenere, array $non_deve_contenere): void {
    global $passate, $fallite;
    $uscita = safe_html($ingresso);
    $errori = [];

    foreach ($deve_contenere as $pezzo) {
        if (!str_contains($uscita, $pezzo)) $errori[] = "manca «$pezzo»";
    }
    foreach ($non_deve_contenere as $pezzo) {
        if (str_contains($uscita, $pezzo)) $errori[] = "è passato «$pezzo»";
    }

    if ($errori) {
        $fallite++;
        echo "  NO  $nome\n";
        foreach ($errori as $e) echo "        $e\n";
        echo "        uscita: " . mb_substr($uscita, 0, 160) . "\n";
    } else {
        $passate++;
        echo "  ok  $nome\n";
    }
}

echo "\nGli attributi, che strip_tags non guardava\n";

prova('un gestore di evento sparisce, il testo resta',
    '<p onmouseover="rubaTutto()">Testo buono</p>',
    ['Testo buono', '<p>'], ['onmouseover', 'rubaTutto']);

prova('href javascript: viene tolto, il link resta come testo',
    '<a href="javascript:alert(1)">clicca</a>',
    ['clicca'], ['javascript:', 'alert']);

prova('javascript: scritto con le entità non passa',
    '<a href="&#106;avascript:alert(1)">clicca</a>',
    ['clicca'], ['javascript:', 'alert(1)']);

prova('javascript: spezzato da un a capo non passa',
    "<a href=\"java\nscript:alert(1)\">clicca</a>",
    ['clicca'], ['script:alert']);

prova('data:text/html non passa, data:image sì',
    '<img src="data:text/html;base64,PHN2Zz4="><img src="data:image/png;base64,iVBORw0KGgo=">',
    ['data:image/png'], ['data:text/html']);

prova('uno stile in linea non sopravvive',
    '<p style="position:fixed;inset:0;background:red">coprimi tutto</p>',
    ['coprimi tutto'], ['style=', 'position:fixed']);

echo "\nI tag\n";

prova('script sparisce con tutto il suo contenuto',
    '<p>prima</p><script>rubaTutto()</script><p>dopo</p>',
    ['prima', 'dopo'], ['script', 'rubaTutto']);

prova('un form non si può infilare in un articolo',
    '<form action="https://cattivi.example/raccogli"><input name="password"></form><p>vero</p>',
    ['vero'], ['<form', '<input', 'cattivi.example']);

prova('span e div si sciolgono ma il testo resta',
    '<div><span>parola</span> importante</div>',
    ['parola importante'], ['<div', '<span']);

prova('un h1 nel corpo diventa h2',
    '<h1>Titolo incollato</h1>',
    ['<h2>Titolo incollato</h2>'], ['<h1']);

prova('la formattazione normale passa intera',
    '<p><strong>grassetto</strong>, <em>corsivo</em>, <code>codice</code></p><ul><li>uno</li></ul><hr>',
    ['<strong>grassetto</strong>', '<em>corsivo</em>', '<code>codice</code>', '<li>uno</li>', '<hr>'], []);

prova('un link normale resta intero',
    '<p>vedi <a href="/web/qualcosa" title="Il titolo">questo</a></p>',
    ['href="/web/qualcosa"', 'title="Il titolo"', 'questo'], []);

prova('un link che si apre altrove prende rel=noopener',
    '<a href="https://esempio.it" target="_blank">fuori</a>',
    ['rel="noopener noreferrer"'], []);

echo "\nI video\n";

prova('un iframe YouTube senza cookie passa',
    '<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"></iframe>',
    ['youtube-nocookie.com/embed/dQw4w9WgXcQ', 'allowfullscreen'], []);

prova('un iframe verso qualunque altro posto sparisce',
    '<iframe src="https://cattivi.example/pagina"></iframe><p>resta</p>',
    ['resta'], ['<iframe', 'cattivi.example']);

echo "\nLe tabelle (dieci articoli ne hanno)\n";

prova('una tabella passa e viene avvolta perché possa scorrere',
    '<table><thead><tr><th scope="col">Voce</th></tr></thead><tbody><tr><td colspan="2">Dato</td></tr></tbody></table>',
    ['<div class="tabella">', '<table>', 'scope="col"', 'colspan="2"', 'Dato'], []);

echo "\nGli accenti\n";

prova('le lettere accentate non si rovinano',
    '<p>perché è così, però.</p>',
    ['perché è così, però.'], ['Ã']);

echo "\nIl riquadro dei video (lib/video.php, video_al_clic)\n";

require __DIR__ . '/../../public/lib/freno.php';   // cartella_privata()
require __DIR__ . '/../../public/lib/video.php';

/* Al posto della rete c'è una finta YouTube: risponde quello che dice la prova
   e conta quante volte la si chiama. Gli id cominciano con PROVA_ e alla fine
   le loro schede e le loro copertine si cancellano. */
$chiamate = 0;
function youtube_finta(array $risposte): callable {
    return static function (array $indirizzi) use ($risposte): array {
        global $chiamate;
        $chiamate++;
        $fuori = [];
        foreach (array_keys($indirizzi) as $nome) {
            [, $cosa] = explode(' ', $nome);
            if (isset($risposte[$cosa])) $fuori[$nome] = $risposte[$cosa];
        }
        return $fuori;
    };
}
/** Un JPEG vero, tinta unita. */
function jpeg_di_prova(int $larghezza, int $altezza, int $rosso): string {
    $im = imagecreatetruecolor($larghezza, $altezza);
    imagefill($im, 0, 0, imagecolorallocate($im, $rosso, 80, 40));
    ob_start();
    imagejpeg($im);
    return (string)ob_get_clean();
}
function pulisci_prove_video(): void {
    foreach ([VIDEO_CARTELLA, cartella_privata('video')] as $dove) {
        foreach (glob($dove . '/PROVA_*') ?: [] as $f) unlink($f);
    }
}
/** Come se fosse passato il tempo: la scheda di questo video è scaduta. */
function scheda_scaduta(string $id): void {
    video_scheda_scrivi($id, ['scade' => time() - 1] + video_scheda_leggi($id));
}
function prova_video(string $nome, bool $vero, string $altrimenti = ''): void {
    global $passate, $fallite;
    if ($vero) { $passate++; echo "  ok  $nome\n"; }
    else { $fallite++; echo "  NO  $nome" . ($altrimenti !== '' ? " — $altrimenti" : '') . "\n"; }
}
/** Il corpo di un articolo con un video solo, passato da safe_html e poi da video_al_clic. */
$con_video = static fn(string $id, string $titolo, callable $rete): string => video_al_clic(safe_html(
    '<figure class="video"><iframe src="https://www.youtube-nocookie.com/embed/' . $id . '" title="' . $titolo . '"></iframe></figure>'), $rete);

if (!function_exists('imagejpeg')) {
    echo "  --  saltate: a questo PHP manca GD\n";
} else {
    pulisci_prove_video();
    $buona = ['grande' => jpeg_di_prova(1280, 720, 200), 'titolo' => '{"title":"L\'intro  del   #gioco"}'];

    $chiamate = 0;
    $u = $con_video('PROVA_00001', 'Il mio titolo', youtube_finta($buona));
    $u2 = $con_video('PROVA_00001', 'Il mio titolo', youtube_finta($buona));
    prova_video('a YouTube si chiede la prima volta, e la seconda più niente', $chiamate === 1 && str_contains($u2, 'PROVA_00001.webp'), "$chiamate richieste");
    prova_video('la copertina arriva da questo sito, il titolo è quello dell\'articolo',
        str_contains($u, 'src="/uploads/video/PROVA_00001.webp?v=') && str_contains($u, '>Il mio titolo<') && is_file(VIDEO_CARTELLA . '/PROVA_00001.webp'), $u);
    prova_video('prima del clic nessun iframe e nessuna immagine di Google',
        !str_contains($u, '<iframe') && !str_contains($u, 'ytimg') && str_contains($u, 'data-video="https://www.youtube-nocookie.com/embed/PROVA_00001"'), $u);
    prova_video('ci sono il pulsante, il link e la riga sulla privacy',
        str_contains($u, '>Avvia il video</button>') && str_contains($u, 'https://www.youtube.com/watch?v=PROVA_00001') && str_contains($u, 'href="/privacy#video"'), $u);

    $u = $con_video('PROVA_00002', 'Video YouTube', youtube_finta($buona));
    prova_video('senza un titolo nell\'articolo si usa quello del video, con l\'apostrofo giusto e senza cancelletti', str_contains($u, '>L’intro del gioco<'), $u);

    $chiamate = 0;
    $u = $con_video('PROVA_00003', '', youtube_finta([]));
    $u2 = $con_video('PROVA_00003', '', youtube_finta([]));
    prova_video('se YouTube non risponde il riquadro esce lo stesso, senza immagine',
        !str_contains($u, '<img') && str_contains($u, '>Avvia il video</button>') && str_contains($u, '>Video YouTube<'), $u);
    prova_video('e non si riprova a ogni visita', $chiamate === 1 && $u2 !== '', "$chiamate richieste");
    scheda_scaduta('PROVA_00003');
    prova_video('più tardi si riprova, e la copertina arriva', str_contains($con_video('PROVA_00003', '', youtube_finta($buona)), 'PROVA_00003.webp'));

    prova_video('una risposta che non è un\'immagine non finisce in pagina',
        !str_contains($con_video('PROVA_00004', '', youtube_finta(['grande' => '<html>errore</html>', 'piccola' => jpeg_di_prova(120, 90, 90)])), '<img'));
    prova_video('senza la copertina grande si usa la piccola',
        str_contains($con_video('PROVA_00005', '', youtube_finta(['piccola' => jpeg_di_prova(480, 360, 90)])), 'PROVA_00005.webp'));

    scheda_scaduta('PROVA_00001');
    $prima = md5_file(VIDEO_CARTELLA . '/PROVA_00001.webp');
    $u = $con_video('PROVA_00001', '', youtube_finta([]));
    prova_video('se al rinnovo YouTube non risponde resta la copertina di prima',
        str_contains($u, 'PROVA_00001.webp') && md5_file(VIDEO_CARTELLA . '/PROVA_00001.webp') === $prima, $u);
    scheda_scaduta('PROVA_00001');
    $con_video('PROVA_00001', '', youtube_finta(['grande' => jpeg_di_prova(1280, 720, 20)] + $buona));
    prova_video('se su YouTube è cambiata, cambia anche qui', md5_file(VIDEO_CARTELLA . '/PROVA_00001.webp') !== $prima);
    unlink(VIDEO_CARTELLA . '/PROVA_00001.webp');
    prova_video('se l\'immagine sparisce si riprende', str_contains($con_video('PROVA_00001', '', youtube_finta($buona)), 'PROVA_00001.webp'));

    $u = video_al_clic(safe_html('<p>Prima.</p><p><iframe src="https://www.youtube-nocookie.com/embed/PROVA_00001?rel=1"></iframe></p><p>Dopo.</p>'), youtube_finta($buona));
    prova_video('un video da solo in un paragrafo ne prende il posto, senza paragrafi vuoti',
        str_contains($u, '<p>Prima.</p><figure class="video">') && str_contains($u, '</figure><p>Dopo.</p>'), $u);
    $u = video_al_clic(safe_html('<p>Guarda <iframe src="https://www.youtube-nocookie.com/embed/PROVA_00001"></iframe> qui.</p>'), youtube_finta($buona));
    prova_video('un video in mezzo a una frase non porta via la frase', str_contains($u, 'Guarda ') && str_contains($u, ' qui.'), $u);
    $u = $con_video('PROVA_00001', '', youtube_finta($buona)) . $con_video('PROVA_00002', '', youtube_finta($buona));
    preg_match_all('/ id="([^"]+)"/', $u, $m);
    prova_video('due video nella stessa pagina non hanno id uguali', count($m[1]) === 6 && count(array_unique($m[1])) === 6, implode(' ', $m[1]));
    prova_video('nel feed resta un link', str_contains(video_come_link('<iframe src="https://www.youtube-nocookie.com/embed/PROVA_00001"></iframe>'), 'watch?v=PROVA_00001'));
    pulisci_prove_video();
}

echo "\nI promo animati (lib/video.php, promo_al_clic)\n";

/** Il corpo, passato da safe_html e poi da promo_al_clic, deve contenere (o no) certe cose. */
function prova_promo(string $nome, string $ingresso, array $deve, array $non_deve): void {
    global $passate, $fallite;
    $uscita = promo_al_clic(safe_html($ingresso));
    $errori = [];
    foreach ($deve as $pezzo) if (!str_contains($uscita, $pezzo)) $errori[] = "manca «$pezzo»";
    foreach ($non_deve as $pezzo) if (str_contains($uscita, $pezzo)) $errori[] = "c'è ancora «$pezzo»";
    if ($errori) { $fallite++; echo "  NO  $nome — " . implode('; ', $errori) . "\n     uscita: $uscita\n"; }
    else { $passate++; echo "  ok  $nome\n"; }
}

prova_promo('il link al promo, da solo nel paragrafo, passa safe_html e diventa un riquadro',
    '<p><a href="/promo/l-albero-dei-racconti.html">Il promo di L’Albero dei Racconti</a></p>',
    ['<figure class="video">', 'data-promo="/promo/l-albero-dei-racconti.html"', 'promo-avvia',
     'Il promo di L’Albero dei Racconti', 'href="/promo/l-albero-dei-racconti.html"'],
    ['<iframe']);
prova_promo('un link al promo dentro una frase resta un link',
    '<p>Guarda <a href="/promo/l-albero-dei-racconti.html">il promo</a> prima di comprarlo.</p>',
    ['Guarda <a href="/promo/l-albero-dei-racconti.html">il promo</a> prima'], ['data-promo']);
prova_promo('un link fuori da /promo/ resta un link',
    '<p><a href="/l-albero-dei-racconti">La categoria</a></p>',
    ['<a href="/l-albero-dei-racconti">La categoria</a>'], ['data-promo']);
prova_promo('un percorso furbo non diventa un promo',
    '<p><a href="/promo/../admin/index.html">Furbo</a></p>',
    ['Furbo'], ['data-promo']);
prova_promo('i paragrafi intorno restano dove sono',
    '<p>Prima.</p><p><a href="/promo/l-albero-dei-racconti.html">Promo</a></p><p>Dopo.</p>',
    ['<p>Prima.</p><figure class="video">', '</figure><p>Dopo.</p>'], []);

echo "\n" . ($fallite === 0
    ? "Tutte e $passate le prove passano.\n\n"
    : "$passate passate, $fallite FALLITE.\n\n");

exit($fallite === 0 ? 0 : 1);
