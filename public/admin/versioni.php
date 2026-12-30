<?php
/**
 * Le versioni precedenti di un articolo: che cosa cambia rispetto ad adesso, e
 * un pulsante per rimetterle.
 *
 * Il confronto è scritto a parole («Allora… Adesso…») e non affidato ai colori:
 * questa pagina si deve poter usare ascoltandola. Per la stessa ragione ogni
 * versione è un titolo, e il suo pulsante ripete quale versione rimette.
 */
require __DIR__ . '/_avvio.php';
richiedi_accesso();

$idArticolo = (int)($_POST['articolo'] ?? $_GET['articolo'] ?? 0);
$articolo   = $idArticolo ? admin_articolo($idArticolo) : null;
if (!$articolo) torna('/admin/articoli.php', 'Quell’articolo non c’è più.', true);
$qui = '/admin/versioni.php?articolo=' . $idArticolo;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifica_gettone();

    if (($_POST['azione'] ?? '') === 'dimentica') {
        versioni_dimentica($idArticolo);
        torna($qui, 'Versioni precedenti cancellate.');
    }

    $v = versione((int)($_POST['versione'] ?? 0), $idArticolo);
    if (!$v) torna($qui, 'Quella versione non c’è più.', true);
    rimetti_versione($v);
    torna('/admin/articolo.php?id=' . $idArticolo,
          'Rimessa la versione di ' . versione_nome($v) . '. Quella che c’era resta fra le versioni: si può sempre tornare indietro.');
}

$adesso   = versione_stato($idArticolo)['dati'];
$versioni = versioni_di($idArticolo);
$leggi    = isset($_GET['leggi']) ? versione((int)$_GET['leggi'], $idArticolo) : null;

/** Il modulo con il pulsante che rimette una versione. */
function pulsante_rimetti(array $v, string $etichettaDi): void {
    ?>
    <form method="post" action="/admin/versioni.php"
          data-conferma="Rimetto la versione di <?= e(versione_nome($v)) ?>? Quella di adesso resta fra le versioni.">
      <?= campo_gettone() ?>
      <input type="hidden" name="articolo" value="<?= (int)$v['article_id'] ?>">
      <input type="hidden" name="versione" value="<?= (int)$v['id'] ?>">
      <button class="btn" type="submit" id="rimetti-<?= (int)$v['id'] ?>"
              aria-labelledby="rimetti-<?= (int)$v['id'] ?> <?= e($etichettaDi) ?>">Rimetti questa</button>
    </form>
    <?php
}

/** Un pezzo di testo fra virgolette, con in risalto le parole che cambiano. Se finisce già con un punto, non ne prende un altro. */
function fra_virgolette(string $t): string {
    if ($t === '') return 'niente.';
    $t = tronca_lungo($t);
    return '«' . strtr(e($t), ["\x02" => '<mark>', "\x03" => '</mark>']) . '»'
         . (preg_match('/[.!?…]$/u', versione_piano($t)) ? '' : '.');
}

/** «Allora: «…». Adesso: «…».» */
function allora_adesso(string $allora, string $adesso): string {
    return '<span class="differenza-allora"><b>Allora:</b> ' . fra_virgolette($allora) . '</span> '
         . '<span class="differenza-adesso"><b>Adesso:</b> ' . fra_virgolette($adesso) . '</span>';
}

/** Un punto molto lungo si accorcia: per leggerlo tutto c'è «Leggila intera». */
function tronca_lungo(string $t): string {
    if (mb_strlen($t) <= 600) return $t;
    $t = rtrim(mb_substr($t, 0, 600)) . '…';
    // Se il taglio cade dentro le parole in risalto, il risalto si chiude lì.
    return substr_count($t, "\x02") > substr_count($t, "\x03") ? $t . "\x03" : $t;
}

/* ── Una versione, da leggere intera ─────────────────────────────────────── */
if ($leggi) {
    testa_pannello('Una versione di ' . $articolo['title'], 'articoli');
    titolo_pannello($leggi['dati']['title'], 'Com’era ' . versione_nome($leggi) . '.',
        '<a class="btn btn-muto" href="' . e($qui) . '">Torna alle versioni</a>');
    ?>
    <div class="scheda">
      <span class="solo-lettori-schermo" id="nome-versione">, <?= e(versione_nome($leggi)) ?></span>
      <?php pulsante_rimetti($leggi, 'nome-versione'); ?>
      <?php if ($leggi['dati']['excerpt'] !== ''): ?><p class="versione-riassunto"><?= e($leggi['dati']['excerpt']) ?></p><?php endif; ?>
      <article class="versione-testo"><?= video_come_link(safe_html($leggi['dati']['content'])) ?></article>
    </div>
    <?php
    piede_pannello();
    exit;
}

/* ── L'elenco ────────────────────────────────────────────────────────────── */
testa_pannello('Versioni di ' . $articolo['title'], 'articoli');
titolo_pannello('Versioni', '«' . $articolo['title'] . '»',
    '<a class="btn btn-muto" href="/admin/articolo.php?id=' . $idArticolo . '">Torna all’articolo</a>');
avviso_pannello();
?>

<div class="scheda">
  <p class="aiuto versioni-spiegazione">
    <?php if (!$versioni): ?>
      Ancora nessuna. La prima nasce al prossimo salvataggio che cambia qualcosa: il testo di prima finirà qui.
    <?php else: ?>
      Ogni salvataggio che cambia qualcosa mette qui la versione di prima. Rimetterne una riporta titolo, riassunto,
      testo, copertina, pulsanti, tag e campi per Google; <b>indirizzo, categoria, stato e data restano quelli di adesso</b>.
    <?php endif; ?>
  </p>

  <?php foreach ($versioni as $v):
    $c = versione_confronta($v['dati'], $adesso);
    $nome = 'versione-' . (int)$v['id'];
    $perse = $c['uguale'] ? [] : versione_immagini_perse($v['dati']);
    $mostrati = array_slice($c['punti'], 0, 40); ?>
    <section class="versione">
      <h2 id="<?= $nome ?>"><?= e(ucfirst(versione_nome($v))) ?></h2>
      <?php if ($v['salvata_il']): ?><p class="aiuto">Era stata scritta <?= e(versione_quando((string)$v['salvata_il'])) ?>.</p><?php endif; ?>
      <p><?= e(versione_riassunto($c)) ?></p>
      <?php if ($perse): ?>
        <p class="avviso avviso-no">Attenzione: <?= count($perse) === 1 ? 'un’immagine di questa versione non è più sul server' : count($perse) . ' immagini di questa versione non sono più sul server' ?>
          (<?= e(implode(', ', array_map('basename', $perse))) ?>). Rimettendola, lì resterebbe un buco.</p>
      <?php endif; ?>

      <?php if ($c['campi'] || $c['punti']): ?>
        <details>
          <summary>Che cosa cambia<span class="solo-lettori-schermo">, <?= e(versione_nome($v)) ?></span></summary>
          <ul class="differenze">
            <?php foreach ($c['campi'] as $f): ?>
              <li><em><?= e($f['nome']) ?>.</em> <?= allora_adesso($f['allora'], $f['adesso']) ?></li>
            <?php endforeach; ?>
            <?php foreach ($mostrati as $p): ?>
              <?php if ($p['che'] === 'cambiato'): ?>
                <li><em>Cambiato.</em> <?= allora_adesso($p['allora'], $p['adesso']) ?></li>
              <?php elseif ($p['che'] === 'manca'): ?>
                <li><em>Adesso manca.</em> <span class="differenza-allora"><?= fra_virgolette($p['allora']) ?></span></li>
              <?php else: ?>
                <li><em>Aggiunto dopo.</em> <span class="differenza-adesso"><?= fra_virgolette($p['adesso']) ?></span></li>
              <?php endif; ?>
            <?php endforeach; ?>
            <?php if (count($c['punti']) > count($mostrati)): ?>
              <li>E altri <?= count($c['punti']) - count($mostrati) ?> punti: per sentirli tutti, leggila intera.</li>
            <?php endif; ?>
            <?php if ($c['forma']): ?>
              <li><?= $c['forma'] === 1 ? 'In un punto con le stesse parole' : 'In ' . $c['forma'] . ' punti con le stesse parole' ?> cambiano solo link o formattazione.</li>
            <?php endif; ?>
          </ul>
        </details>
      <?php endif; ?>

      <div class="btn-fila">
        <?php if (!$c['uguale']) pulsante_rimetti($v, $nome); ?>
        <a class="btn btn-muto" id="leggi-<?= (int)$v['id'] ?>" aria-labelledby="leggi-<?= (int)$v['id'] ?> <?= $nome ?>"
           href="<?= e($qui . '&leggi=' . (int)$v['id']) ?>">Leggila intera</a>
      </div>
    </section>
  <?php endforeach; ?>

  <?php if ($versioni): ?>
    <section class="versione">
      <h2>Cancellare le versioni</h2>
      <p class="aiuto">Restano le ultime <?= VERSIONI_RECENTI ?> e, più indietro, una per ogni giorno di lavoro. Se dall’articolo hai tolto
        qualcosa che non deve restare da nessuna parte (un indirizzo, un nome), cancella anche le versioni:
        le conserva solo il pannello, nessuno le vede dal sito.</p>
      <form method="post" action="/admin/versioni.php"
            data-conferma="Cancello <?= count($versioni) === 1 ? 'la versione precedente' : 'tutte e ' . count($versioni) . ' le versioni precedenti' ?>? Non si torna indietro. L’articolo di adesso non cambia.">
        <?= campo_gettone() ?>
        <input type="hidden" name="articolo" value="<?= $idArticolo ?>">
        <button class="mini mini-pericolo" type="submit" name="azione" value="dimentica">Cancella le versioni precedenti</button>
      </form>
    </section>
  <?php endif; ?>
</div>

<?php piede_pannello(); ?>
