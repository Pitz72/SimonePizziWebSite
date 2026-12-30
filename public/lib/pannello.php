<?php
/**
 * Le letture e le scritture del pannello.
 *
 * Vale la stessa regola di query.php: solo SQL che MySQL e SQLite parlano
 * entrambi, così quello che funziona in sviluppo funziona in produzione.
 * Le scritture passano tutte da qui: nessuna pagina del pannello scrive SQL.
 */

declare(strict_types=1);

/* ═════════════════════════════════ Articoli ═════════════════════════════ */

/** Le colonne dell'elenco: senza il corpo, che negli elenchi non serve. */
const COLONNE_ADMIN = 'id, title, slug, excerpt, cover_image, category, status,
                       is_featured, is_category_pinned, published_at, created_at';

/**
 * L'elenco del pannello: tutti gli stati, anche bozze e programmati.
 *
 * @return array{righe: array, totale: int}
 */
function admin_articoli(array $filtri = [], int $pagina = 1, int $perPagina = 20): array {
    $dove = [];
    $val  = [];

    if (!empty($filtri['stato'])) {
        $dove[] = 'status = ?';
        $val[]  = $filtri['stato'];
    }
    if (!empty($filtri['categoria'])) {
        $dove[] = 'category = ?';
        $val[]  = $filtri['categoria'];
    }
    if (!empty($filtri['testo'])) {
        $come = '%' . $filtri['testo'] . '%';
        // Nell'elenco degli articoli si cerca anche nel testo, come nel React;
        // nella finestra del link interno no, o una parola comune trova tutto.
        if (!empty($filtri['nel_testo'])) {
            $dove[] = '(title LIKE ? OR excerpt LIKE ? OR slug LIKE ? OR content LIKE ?)';
            array_push($val, $come, $come, $come, $come);
        } else {
            $dove[] = '(title LIKE ? OR excerpt LIKE ? OR slug LIKE ?)';
            array_push($val, $come, $come, $come);
        }
    }
    /* Per tag e per date (22 ottobre 2026, c'erano nel React). Il tag si
       riconosce dallo slug, come nel salvataggio; la data è quella che ordina
       l'elenco: l'uscita, o la creazione per una bozza senza data. */
    if (!empty($filtri['tag'])) {
        $dove[] = 'EXISTS (SELECT 1 FROM article_tags x JOIN tags t ON t.id = x.tag_id
                           WHERE x.article_id = articles.id AND t.slug = ?)';
        $val[]  = slug((string)$filtri['tag']);
    }
    if (!empty($filtri['dal']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filtri['dal'])) {
        $dove[] = 'COALESCE(published_at, created_at) >= ?';
        $val[]  = $filtri['dal'] . ' 00:00:00';
    }
    if (!empty($filtri['al']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filtri['al'])) {
        $dove[] = 'COALESCE(published_at, created_at) <= ?';
        $val[]  = $filtri['al'] . ' 23:59:59';
    }
    $condizione = $dove ? 'WHERE ' . implode(' AND ', $dove) : '';

    $conta = db()->prepare("SELECT COUNT(*) FROM articles $condizione");
    $conta->execute($val);
    $totale = (int)$conta->fetchColumn();

    $perPagina = max(5, min(100, $perPagina));
    $salta = max(0, ($pagina - 1) * $perPagina);

    $q = db()->prepare("SELECT " . COLONNE_ADMIN . " FROM articles $condizione
                        ORDER BY COALESCE(published_at, created_at) DESC, id DESC
                        LIMIT $perPagina OFFSET $salta");
    $q->execute($val);

    return ['righe' => $q->fetchAll(), 'totale' => $totale];
}

/** Un articolo qualunque, anche non pubblicato: qui dentro si può vedere tutto. */
function admin_articolo(int $id): ?array {
    $q = db()->prepare("SELECT * FROM articles WHERE id = ? LIMIT 1");
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

/**
 * Uno slug che non esiste ancora.
 *
 * Lo slug è l'indirizzo pubblico dell'articolo: due articoli con lo stesso
 * slug sarebbero due pagine allo stesso indirizzo. Se è già preso si aggiunge
 * un numero, come fa già api/articles.php.
 */
function slug_libero(string $desiderato, ?int $esclusoId = null): string {
    $base = slug($desiderato) ?: 'articolo';
    $slug = $base;
    $n = 1;
    while (true) {
        $q = db()->prepare("SELECT id FROM articles WHERE slug = ?" .
                           ($esclusoId ? " AND id <> ?" : "") . " LIMIT 1");
        $q->execute($esclusoId ? [$slug, $esclusoId] : [$slug]);
        if (!$q->fetch()) return $slug;
        $slug = $base . '-' . (++$n);
    }
}

/**
 * Il link di un pulsante, ripulito; '' se vuoto; null se non è un link.
 *
 * Accetta quello che il sito sa mostrare (pulsante_articolo() in
 * partials/blocchi.php): un percorso del sito («/contatti»), un indirizzo
 * http o https, un mailto. Un dominio scritto senza schema («www.esempio.it»)
 * diventa https. Tutto il resto — «javascript:», «data:», un «//» che porta
 * fuori — si rifiuta: un pulsante è un link che chiunque può cliccare.
 */
function link_pulsante_pulito(string $link): ?string {
    $link = trim($link);
    if ($link === '' || $link === '#') return '';
    if (mb_strlen($link) > 255) return null;
    if (preg_match('#^(https?://[^\s]+|mailto:[^\s]+|/(?!/)[^\s]*)$#i', $link)) return $link;
    if (preg_match('#^[a-z0-9.-]+\.[a-z]{2,}(/[^\s]*)?$#i', $link)) return 'https://' . $link;
    return null;
}

/**
 * Annota lo slug vecchio di un articolo, perché il suo indirizzo continui a
 * portare all'articolo (vedi assicura_slug_storici in db_maintenance.php).
 * Se lo slug nuovo era a sua volta uno slug vecchio, si toglie dalla tabella:
 * adesso è di nuovo un indirizzo vero.
 */
function registra_slug_vecchio(string $vecchio, string $nuovo, int $id): void {
    if (!assicura_slug_storici(db())) return;
    db()->prepare("DELETE FROM slug_storici WHERE slug = ? OR slug = ?")->execute([$vecchio, $nuovo]);
    if ($vecchio !== '' && $vecchio !== $nuovo) {
        db()->prepare("INSERT INTO slug_storici (slug, article_id, creato_il) VALUES (?, ?, ?)")
            ->execute([$vecchio, $id, date('Y-m-d H:i:s')]);
    }
}

/** Gli slug vecchi che portano a un articolo, per mostrarli nella scheda. */
function slug_vecchi_di(int $id): array {
    try {
        $q = db()->prepare("SELECT slug FROM slug_storici WHERE article_id = ? ORDER BY creato_il DESC");
        $q->execute([$id]);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];   // la tabella non c'è ancora: si crea alla prima apertura del pannello
    }
}

/** Scrive un articolo, nuovo o esistente. Ritorna l'id. */
function salva_articolo(array $d, ?int $id = null): int {
    $campi = [
        'title'              => trim((string)$d['title']),
        'slug'               => slug_libero($d['slug'] ?: $d['title'], $id),
        'content'            => (string)($d['content'] ?? ''),
        'excerpt'            => trim((string)($d['excerpt'] ?? '')),
        'focus_keyword'      => trim((string)($d['focus_keyword'] ?? '')) ?: null,
        'seo_title'          => trim((string)($d['seo_title'] ?? '')) ?: null,
        'seo_description'    => trim((string)($d['seo_description'] ?? '')) ?: null,
        'cover_image'        => trim((string)($d['cover_image'] ?? '')),
        'category'           => trim((string)($d['category'] ?? '')),
        'status'             => in_array($d['status'] ?? '', ['published', 'draft'], true) ? $d['status'] : 'draft',
        'is_featured'        => !empty($d['is_featured']) ? 1 : 0,
        'is_category_pinned' => !empty($d['is_category_pinned']) ? 1 : 0,
        'published_at'       => trim((string)($d['published_at'] ?? '')) ?: null,
        /* Scritta da qui e non lasciata a MySQL: «ON UPDATE CURRENT_TIMESTAMP»
           usa l'ora del server, che sta a Los Angeles, nove ore indietro. La
           data di modifica serve ai dati strutturati e alla sitemap. */
        'updated_at'         => date('Y-m-d H:i:s'),
    ];

    /* I due pulsanti in fondo al testo (revisione del 16 ottobre, G5). Si
       scrivono solo se chi chiama li manda: un salvataggio che non li conosce
       non deve cancellarli. I link arrivano già controllati da
       link_pulsante_pulito(); qui si taglia soltanto alla misura delle colonne. */
    foreach (['button_a_label' => 100, 'button_a_link' => 255, 'button_b_label' => 100, 'button_b_link' => 255] as $colonna => $massimo) {
        if (array_key_exists($colonna, $d)) {
            $campi[$colonna] = mb_substr(trim((string)$d[$colonna]), 0, $massimo) ?: null;
        }
    }

    if ($id) {
        $prima = db()->prepare("SELECT slug, status FROM articles WHERE id = ? LIMIT 1");
        $prima->execute([$id]);
        $vecchio = $prima->fetch() ?: ['slug' => '', 'status' => ''];

        $pezzi = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($campi)));
        $q = db()->prepare("UPDATE articles SET $pezzi WHERE id = :id");
        $q->execute($campi + ['id' => $id]);

        /* Lo slug è cambiato su un articolo già uscito: il vecchio indirizzo
           può essere ovunque, e deve continuare a portare qui. Su una bozza no:
           il suo indirizzo non l'ha mai visto nessuno. */
        if ($vecchio['status'] === 'published' && $vecchio['slug'] !== $campi['slug']) {
            registra_slug_vecchio((string)$vecchio['slug'], $campi['slug'], $id);
        }
        return $id;
    }

    $campi['created_at'] = date('Y-m-d H:i:s');
    $nomi = implode(', ', array_keys($campi));
    $segni = implode(', ', array_map(fn($c) => ":$c", array_keys($campi)));
    db()->prepare("INSERT INTO articles ($nomi) VALUES ($segni)")->execute($campi);
    return (int)db()->lastInsertId();
}

function elimina_articolo(int $id): void {
    db()->prepare("DELETE FROM article_tags WHERE article_id = ?")->execute([$id]);
    /* Le reazioni, le letture e i clic di un articolo che non c'è più non
       servono a niente: restavano orfani (revisione del 16 ottobre, L4). Anche
       i suoi indirizzi vecchi, che porterebbero a un 404 dopo un rimando, e le
       sue versioni: la domanda prima di eliminare dice «non si torna indietro». */
    foreach (['article_reactions', 'article_views', 'cta_clicks', 'slug_storici', 'versioni_articoli'] as $tabella) {
        try {
            db()->prepare("DELETE FROM $tabella WHERE article_id = ?")->execute([$id]);
        } catch (PDOException $e) { /* tabella assente in questo database */ }
    }
    db()->prepare("DELETE FROM articles WHERE id = ?")->execute([$id]);
}

/**
 * Copia un articolo. La copia nasce bozza e con un titolo che si riconosce:
 * duplicare per sbaglio e pubblicare due volte la stessa cosa è successo a
 * tutti almeno una volta.
 */
function duplica_articolo(int $id): ?int {
    $a = admin_articolo($id);
    if (!$a) return null;

    $nuovo = salva_articolo([
        'title'   => $a['title'] . ' (copia)',
        'slug'    => $a['slug'] . '-copia',
        'content' => $a['content'],
        'excerpt' => $a['excerpt'],
        'focus_keyword'   => $a['focus_keyword'] ?? '',
        'seo_title'       => $a['seo_title'] ?? '',
        'seo_description' => $a['seo_description'] ?? '',
        'cover_image'     => $a['cover_image'],
        'category'        => $a['category'],
        'status'          => 'draft',
        'published_at'    => null,
        // I pulsanti si copiano: fino al 16 ottobre 2026 la copia li perdeva (G5).
        'button_a_label'  => $a['button_a_label'] ?? '',
        'button_a_link'   => $a['button_a_link'] ?? '',
        'button_b_label'  => $a['button_b_label'] ?? '',
        'button_b_link'   => $a['button_b_link'] ?? '',
    ]);

    foreach (tag_di_articolo($id) as $t) {
        $tag = tag_per_slug($t['slug']);
        if ($tag) lega_tag($nuovo, (int)$tag['id']);
    }
    return $nuovo;
}

/* ═════════════════════════════════ Tag ══════════════════════════════════ */

function lega_tag(int $idArticolo, int $idTag): void {
    $q = db()->prepare("SELECT 1 FROM article_tags WHERE article_id = ? AND tag_id = ?");
    $q->execute([$idArticolo, $idTag]);
    if ($q->fetch()) return;
    db()->prepare("INSERT INTO article_tags (article_id, tag_id) VALUES (?, ?)")
        ->execute([$idArticolo, $idTag]);
}

/**
 * Riscrive i tag di un articolo a partire da un elenco di nomi.
 * I tag che non esistono si creano; quelli tolti restano nella tabella (magari
 * li usa un altro articolo) e finiscono semmai fra gli orfani.
 */
function imposta_tag_articolo(int $idArticolo, array $nomi): void {
    db()->prepare("DELETE FROM article_tags WHERE article_id = ?")->execute([$idArticolo]);

    foreach ($nomi as $nome) {
        $nome = trim($nome);
        if ($nome === '') continue;

        $s = slug($nome);
        $q = db()->prepare("SELECT id FROM tags WHERE slug = ? LIMIT 1");
        $q->execute([$s]);
        $id = $q->fetchColumn();

        if (!$id) {
            db()->prepare("INSERT INTO tags (name, slug) VALUES (?, ?)")->execute([$nome, $s]);
            $id = (int)db()->lastInsertId();
        }
        lega_tag($idArticolo, (int)$id);
    }
}

/** Tutti i tag con quanti articoli li usano. */
function admin_tag(string $cerca = ''): array {
    $dove = $cerca !== '' ? "WHERE t.name LIKE ?" : '';
    $q = db()->prepare("SELECT t.id, t.name, t.slug,
                               (SELECT COUNT(*) FROM article_tags x WHERE x.tag_id = t.id) AS quanti
                        FROM tags t $dove
                        ORDER BY quanti DESC, t.name ASC");
    $q->execute($cerca !== '' ? ['%' . $cerca . '%'] : []);
    return $q->fetchAll();
}

/** Rinominare un tag ne cambia anche l'indirizzo: lo slug segue il nome. */
function rinomina_tag(int $id, string $nome): void {
    db()->prepare("UPDATE tags SET name = ?, slug = ? WHERE id = ?")
        ->execute([trim($nome), slug($nome), $id]);
}

/**
 * Unisce due tag: tutti gli articoli del primo passano al secondo, e il primo
 * sparisce. È l'operazione che ad agosto ha ridotto la coda dei doppioni.
 */
function unisci_tag(int $daId, int $aId): void {
    if ($daId === $aId) return;
    $articoli = db()->prepare("SELECT article_id FROM article_tags WHERE tag_id = ?");
    $articoli->execute([$daId]);
    foreach ($articoli->fetchAll(PDO::FETCH_COLUMN) as $idArticolo) {
        lega_tag((int)$idArticolo, $aId);
    }
    db()->prepare("DELETE FROM article_tags WHERE tag_id = ?")->execute([$daId]);
    db()->prepare("DELETE FROM tags WHERE id = ?")->execute([$daId]);
}

function elimina_tag(int $id): void {
    db()->prepare("DELETE FROM article_tags WHERE tag_id = ?")->execute([$id]);
    db()->prepare("DELETE FROM tags WHERE id = ?")->execute([$id]);
}

/* ═══════════════════════════════ Categorie ══════════════════════════════ */

function admin_categorie(): array {
    return db()->query("SELECT c.*,
        (SELECT COUNT(*) FROM articles a WHERE a.category = c.slug) AS quanti
        FROM categories c ORDER BY c.sort_order ASC")->fetchAll();
}

/**
 * Le stesse categorie, ma nell'ordine in cui una persona le cerca: ogni
 * sezione seguita dalle sue sottocategorie.
 *
 * Serve perché sort_order è una sequenza globale in ordine di nascita, non un
 * ordine dentro il ramo. Nell'elenco piatto le sei figlie di «Software»
 * finivano alle posizioni 11, 12, 15, 17, 22 e 28, e «Il Mistero della Santa
 * Maria» stava in fondo alla tendina invece che sotto «Videogiochi». Il
 * prefisso «— » diceva che una voce era figlia, non di chi.
 *
 * Ogni riga porta in più 'profondita': 0 per una sezione, 1 per una
 * sottocategoria. Così chi stampa una tendina non deve tornare a guardare
 * parent_id.
 */
function admin_categorie_ad_albero(): array {
    $tutte = admin_categorie();

    /* Le figlie raggruppate per genitore. Restano nel loro sort_order, che è
       l'ordine con cui il sito pubblico le mostra in sottocategorie(): la
       tendina e il sito non devono raccontare due storie diverse. */
    $figlie = [];
    foreach ($tutte as $c) {
        if (!empty($c['parent_id'])) $figlie[(int)$c['parent_id']][] = $c;
    }

    $albero = [];
    foreach ($tutte as $c) {
        if (!empty($c['parent_id'])) continue;   // le figlie arrivano dal genitore
        $albero[] = $c + ['profondita' => 0];
        foreach ($figlie[(int)$c['id']] ?? [] as $f) $albero[] = $f + ['profondita' => 1];
        unset($figlie[(int)$c['id']]);
    }

    /* Una figlia il cui genitore non c'è più non deve sparire dalla tendina:
       gli articoli che ha dentro esistono e vanno pur assegnati a qualcosa.
       Va in fondo, non persa. */
    foreach ($figlie as $orfane) {
        foreach ($orfane as $f) $albero[] = $f + ['profondita' => 1];
    }

    return $albero;
}

/**
 * Il nome di una categoria dentro una <option>, rientrato se è una figlia.
 *
 * Lo spazio è un NBSP vero e non un &nbsp;: dentro una <option> i browser
 * mangiano gli spazi normali in testa, e questo testo passa comunque da e().
 */
function etichetta_categoria(array $c): string {
    return ($c['profondita'] ?? 0) > 0
        ? "\u{00A0}\u{00A0}\u{00A0}\u{21B3}\u{00A0}" . $c['name']
        : (string)$c['name'];
}

function salva_categoria(array $d, ?int $id = null): int {
    $campi = [
        'name'       => trim((string)$d['name']),
        'slug'       => slug((string)($d['slug'] ?: $d['name'])),
        'parent_id'  => !empty($d['parent_id']) ? (int)$d['parent_id'] : null,
        'sort_order' => (int)($d['sort_order'] ?? 0),
    ];
    if ($id) {
        db()->prepare("UPDATE categories SET name=:name, slug=:slug, parent_id=:parent_id,
                       sort_order=:sort_order WHERE id=:id")->execute($campi + ['id' => $id]);
        return $id;
    }
    db()->prepare("INSERT INTO categories (name,slug,parent_id,sort_order)
                   VALUES (:name,:slug,:parent_id,:sort_order)")->execute($campi);
    return (int)db()->lastInsertId();
}

/**
 * Una categoria con articoli dentro non si cancella: sparirebbe l'indirizzo
 * pubblico di quegli articoli, e resterebbero irraggiungibili.
 * @return string  '' se fatto, altrimenti il motivo del rifiuto
 */
function elimina_categoria(int $id): string {
    $c = categoria_per_id($id);
    if (!$c) return 'Categoria non trovata.';

    $q = db()->prepare("SELECT COUNT(*) FROM articles WHERE category = ?");
    $q->execute([$c['slug']]);
    if ((int)$q->fetchColumn() > 0) {
        return 'Ci sono ancora articoli in questa categoria: spostali prima di cancellarla.';
    }
    if (sottocategorie($id)) {
        return 'Ci sono sottocategorie qui dentro: spostale o cancellale prima.';
    }
    db()->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
    return '';
}

/* ════════════════════════════════ Media ═════════════════════════════════ */

/* Le tre schede della libreria, come nel React (MediaGallery.tsx): immagini,
   documenti (i PDF) e file (gli archivi, e qualunque altra cosa). Il tipo lo
   dice mime_type, che scrive admin/carica.php. 'allegati' sono documenti e
   file insieme: è quello che chiede la finestra «Collega un file». */
const SCHEDE_MEDIA = ['immagini' => 'Immagini', 'documenti' => 'Documenti', 'file' => 'File'];

/* Il peso massimo di un PDF o di un archivio. Scelto da Simone il 22 ottobre
   2026: ogni file finisce anche in immagini.zip, il backup di uploads/, e un
   archivio enorme lo gonfierebbe. Le immagini hanno solo il limite del server. */
const PESO_MASSIMO_FILE = 100 * 1024 * 1024;

function condizione_media(string $tipo): string {
    return match ($tipo) {
        'immagini'  => "mime_type LIKE 'image/%'",
        'documenti' => "mime_type = 'application/pdf'",
        'file'      => "(mime_type IS NULL OR (mime_type NOT LIKE 'image/%' AND mime_type <> 'application/pdf'))",
        'allegati'  => "(mime_type IS NULL OR mime_type NOT LIKE 'image/%')",
        default     => '1 = 1',
    };
}

/** Il peso di un file come lo si dice: «77 KB», «1,4 MB». */
function peso_breve(int $byte): string {
    if ($byte < 1024 * 1024) return max(1, (int)round($byte / 1024)) . ' KB';
    return str_replace('.', ',', (string)round($byte / 1048576, 1)) . ' MB';
}

/** La scheda in cui sta un file della libreria. */
function scheda_media(array $m): string {
    $mime = (string)($m['mime_type'] ?? '');
    if (str_starts_with($mime, 'image/')) return 'immagini';
    return $mime === 'application/pdf' ? 'documenti' : 'file';
}

function admin_media(int $quanti = 60, int $salta = 0, string $tipo = ''): array {
    $quanti = max(1, min(200, $quanti)); $salta = max(0, $salta);
    return db()->query("SELECT * FROM media WHERE " . condizione_media($tipo) . "
                        ORDER BY created_at DESC LIMIT $quanti OFFSET $salta")->fetchAll();
}

function conta_media(string $tipo = ''): int {
    return (int)db()->query("SELECT COUNT(*) FROM media WHERE " . condizione_media($tipo))->fetchColumn();
}

/**
 * Dove è usata ogni immagine: id del file => elenco dei titoli che la usano.
 *
 * Un file è «in uso» se il suo nome compare nella copertina, nel testo o nei
 * pulsanti di un articolo (bozze comprese), oppure se un pulsante o un link nel
 * testo lo scarica con api/download.php?id=N (i PDF del React stanno così). I
 * nomi sono unici — hanno davanti un uniqid — quindi
 * cercare il nome del file basta, qualunque forma abbia l'indirizzo (relativo o
 * assoluto). Una lettura sola di tutti gli articoli, e il confronto in PHP: con
 * un centinaio di articoli costa meno di sessanta LIKE.
 *
 * @param list<array> $media
 * @return array<int, list<string>>
 */
function media_in_uso(array $media): array {
    $articoli = db()->query("SELECT title, cover_image, content, button_a_link, button_b_link FROM articles")->fetchAll();
    $uso = [];
    foreach ($media as $m) {
        $nome = basename((string)$m['file_path']);
        $scarica = 'download.php?id=' . (int)$m['id'];
        $uso[(int)$m['id']] = [];
        if ($nome === '') continue;
        foreach ($articoli as $a) {
            $pulsanti = (string)$a['button_a_link'] . ' ' . (string)$a['button_b_link'];
            if (str_contains((string)$a['cover_image'], $nome)
                || str_contains((string)$a['content'], $nome)
                || str_contains($pulsanti, $nome)
                || preg_match('/' . preg_quote($scarica, '/') . '(?!\d)/', $pulsanti . ' ' . (string)$a['content'])) {
                $uso[(int)$m['id']][] = (string)$a['title'];
            }
        }
    }
    return $uso;
}

/**
 * Cancella un'immagine della libreria: il file e la riga.
 *
 * Il React lo faceva, il pannello in PHP no (revisione del 16 ottobre, M9).
 * Due guardie: un'immagine in uso non si cancella, perché lascerebbe una
 * copertina o un'immagine rotta in un articolo; e il file deve stare davvero
 * dentro uploads/, controllato con realpath, perché il percorso arriva dal
 * database e non va mai preso per buono.
 *
 * @return string '' se fatto, altrimenti il motivo
 */
function elimina_media(int $id): string {
    $q = db()->prepare("SELECT * FROM media WHERE id = ? LIMIT 1");
    $q->execute([$id]);
    $m = $q->fetch();
    if (!$m) return 'Quell\'immagine non c\'è più.';

    $uso = media_in_uso([$m])[$id] ?? [];
    if ($uso) {
        return '«' . $m['filename'] . '» è usata in ' . count($uso) . ' articol' . (count($uso) === 1 ? 'o' : 'i')
             . ' (' . implode(', ', array_slice($uso, 0, 3)) . (count($uso) > 3 ? '…' : '') . '): toglila da lì, poi cancellala.';
    }

    $percorso = (string)$m['file_path'];
    if (str_starts_with($percorso, '/uploads/')) {
        $base   = realpath(__DIR__ . '/../uploads');
        $fisico = realpath(__DIR__ . '/..' . $percorso);
        if ($fisico !== false && $base !== false
            && str_starts_with($fisico, $base . DIRECTORY_SEPARATOR) && is_file($fisico)) {
            if (!@unlink($fisico)) return 'Non riesco a cancellare il file dal disco.';
        }
        // Un file che sul disco non c'è già più (in sviluppo è sempre così): si toglie la riga e basta.
    }
    db()->prepare("DELETE FROM media WHERE id = ?")->execute([$id]);
    return '';
}

/* ══════════════════════════════ Messaggi ════════════════════════════════ */

/** Gli stati di una conversazione, con l'etichetta che il pannello mostra. */
const STATI_MESSAGGIO = ['new' => 'Nuovi', 'read' => 'Letti', 'replied' => 'Risposti', 'archived' => 'Archiviati'];

/**
 * I messaggi, con quanti ne ho risposto. Prima i nuovi, poi per data.
 * «Risposte» conta solo quelle di Simone: nella stessa tabella stanno anche
 * quelle arrivate dalla pagina pubblica.
 */
function admin_messaggi(string $stato = ''): array {
    $sql = "SELECT m.*, (SELECT COUNT(*) FROM message_replies r
                          WHERE r.message_id = m.id AND r.direction = 'out') AS n_risposte
            FROM messages m";
    $val = [];
    if (isset(STATI_MESSAGGIO[$stato])) { $sql .= ' WHERE m.status = ?'; $val[] = $stato; }
    $sql .= " ORDER BY CASE WHEN m.status = 'new' THEN 0 ELSE 1 END, m.created_at DESC";
    $st = db()->prepare($sql);
    $st->execute($val);
    return $st->fetchAll();
}

function admin_messaggio(int $id): ?array {
    $st = db()->prepare("SELECT * FROM messages WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Quanti messaggi per stato, più il totale. */
function conteggi_messaggi(): array {
    $c = ['totale' => 0] + array_fill_keys(array_keys(STATI_MESSAGGIO), 0);
    foreach (db()->query("SELECT status, COUNT(*) n FROM messages GROUP BY status") as $r) {
        if (isset($c[$r['status']])) $c[$r['status']] = (int)$r['n'];
        $c['totale'] += (int)$r['n'];
    }
    return $c;
}

function segna_messaggio_letto(int $id): void {
    db()->prepare("UPDATE messages SET status = 'read', read_at = ? WHERE id = ? AND status = 'new'")
        ->execute([date('Y-m-d H:i:s'), $id]);
}

function imposta_stato_messaggio(int $id, string $stato): void {
    if (!isset(STATI_MESSAGGIO[$stato])) return;
    /* `read_at` segue lo stato: «nuovo» vuol dire non ancora letto. */
    db()->prepare("UPDATE messages SET status = ?, read_at = " . ($stato === 'new' ? 'NULL' : 'COALESCE(read_at, ?)') . " WHERE id = ?")
        ->execute($stato === 'new' ? [$stato, $id] : [$stato, date('Y-m-d H:i:s'), $id]);
}

/** Elimina la conversazione intera: il messaggio e tutte le risposte. */
function elimina_messaggio(int $id): void {
    db()->prepare("DELETE FROM message_replies WHERE message_id = ?")->execute([$id]);
    db()->prepare("DELETE FROM messages WHERE id = ?")->execute([$id]);
}

/** Numeri di messaggio validi, senza doppioni: quello che arriva da un modulo non si fida. */
function id_messaggi(array $ids): array {
    return array_values(array_unique(array_filter(array_map('intval', $ids), fn($n) => $n > 0)));
}

/** Elimina più conversazioni insieme, con le loro risposte. Dice quante. */
function elimina_messaggi(array $ids): int {
    $ids = id_messaggi($ids);
    foreach (array_chunk($ids, 100) as $gruppo) {
        $segni = implode(',', array_fill(0, count($gruppo), '?'));
        db()->prepare("DELETE FROM message_replies WHERE message_id IN ($segni)")->execute($gruppo);
        db()->prepare("DELETE FROM messages WHERE id IN ($segni)")->execute($gruppo);
    }
    return count($ids);
}

/** Cambia lo stato a più messaggi insieme. `read_at` segue lo stato, come in imposta_stato_messaggio(). */
function imposta_stato_messaggi(array $ids, string $stato): int {
    if (!isset(STATI_MESSAGGIO[$stato])) return 0;
    $ids = id_messaggi($ids);
    foreach (array_chunk($ids, 100) as $gruppo) {
        $segni = implode(',', array_fill(0, count($gruppo), '?'));
        $letto = $stato === 'new' ? 'NULL' : 'COALESCE(read_at, ?)';
        $val = $stato === 'new' ? [$stato] : [$stato, date('Y-m-d H:i:s')];
        db()->prepare("UPDATE messages SET status = ?, read_at = $letto WHERE id IN ($segni)")
            ->execute(array_merge($val, $gruppo));
    }
    return count($ids);
}

function messaggi_da_leggere(): int {
    return (int)db()->query("SELECT COUNT(*) FROM messages WHERE status = 'new'")->fetchColumn();
}

/* ═════════════════════════════ Newsletter ═══════════════════════════════ */

function admin_iscritti(string $stato = ''): array {
    if ($stato !== '') {
        $q = db()->prepare("SELECT * FROM subscribers WHERE status = ? ORDER BY created_at DESC");
        $q->execute([$stato]);
        return $q->fetchAll();
    }
    return db()->query("SELECT * FROM subscribers ORDER BY created_at DESC")->fetchAll();
}

/**
 * Gli iscritti in un CSV, da scaricare: c'era nel React (NewsletterAdmin.tsx),
 * tornato il 22 ottobre 2026. Esce l'elenco che si sta guardando (tutti, o
 * uno stato solo), con la prova del consenso: serve se la lista va spostata su
 * un altro servizio, o se qualcuno chiede come è arrivato il suo indirizzo.
 *
 * Per l'Excel italiano, come ha scelto Simone: punto e virgola e il segno UTF-8
 * in testa, senza il quale Excel legge gli accenti come Windows-1252.
 */
function esporta_iscritti_csv(string $stato): never {
    $nomi = ['confirmed' => 'confermato', 'pending' => 'in attesa', 'unsubscribed' => 'uscito'];
    if (!isset($nomi[$stato])) $stato = '';
    $file = 'iscritti-' . ($stato !== '' ? str_replace(' ', '-', $nomi[$stato]) . '-' : '') . date('Y-m-d') . '.csv';

    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    $uscita = fopen('php://output', 'w');
    fwrite($uscita, "\xEF\xBB\xBF");
    $scrivi = static fn(array $celle) => fputcsv($uscita, array_map('cella_csv', $celle), ';', '"', '', "\r\n");
    $scrivi(['Email', 'Nome', 'Stato', 'Iscritto il', 'Confermato il', 'Uscito il',
             'Consenso il', 'Consenso da', 'Versione del testo']);
    foreach (admin_iscritti($stato) as $i) {
        $scrivi([$i['email'], $i['name'], $nomi[$i['status']] ?? $i['status'], $i['created_at'],
                 $i['confirmed_at'], $i['unsubscribed_at'], $i['consent_at'], $i['consent_source'],
                 $i['consent_version']]);
    }
    fclose($uscita);
    exit;
}

/**
 * Una cella che Excel non può scambiare per una formula. Un nome che comincia
 * con =, +, - o @ verrebbe eseguito all'apertura (la «CSV injection»): un
 * apostrofo davanti lo fa restare testo. Il nome lo scrive chiunque si iscriva.
 */
function cella_csv(mixed $valore): string {
    $v = (string)($valore ?? '');
    return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
}

function conteggi_iscritti(): array {
    $c = ['confirmed' => 0, 'pending' => 0, 'unsubscribed' => 0];
    foreach (db()->query("SELECT status, COUNT(*) AS quanti FROM subscribers GROUP BY status") as $r) {
        $c[$r['status']] = (int)$r['quanti'];
    }
    $c['totale'] = array_sum($c);
    return $c;
}

function elimina_iscritto(int $id): void {
    db()->prepare("DELETE FROM subscribers WHERE id = ?")->execute([$id]);
}

/* ════════════════════════════ Statistiche ═══════════════════════════════ */

/** Le visite giorno per giorno, per il grafico del cruscotto. */
function visite_per_giorno(int $giorni = 30, int $articolo = 0): array {
    $da = date('Y-m-d', strtotime("-$giorni days"));
    // Con un articolo, solo le sue: è il grafico in fondo alla sua scheda (L14).
    $q = db()->prepare("SELECT view_date, COUNT(*) AS quante FROM article_views
                        WHERE view_date >= ?" . ($articolo > 0 ? " AND article_id = ?" : "") . "
                        GROUP BY view_date ORDER BY view_date ASC");
    $q->execute($articolo > 0 ? [$da, $articolo] : [$da]);

    // I giorni senza visite non tornano dal database: un grafico con i buchi
    // mentirebbe sull'andamento, quindi si riempiono di zeri.
    $trovate = [];
    foreach ($q->fetchAll() as $r) $trovate[$r['view_date']] = (int)$r['quante'];

    $serie = [];
    for ($i = $giorni; $i >= 0; $i--) {
        $g = date('Y-m-d', strtotime("-$i days"));
        $serie[$g] = $trovate[$g] ?? 0;
    }
    return $serie;
}

function articoli_piu_letti(int $quanti = 8): array {
    $quanti = max(1, min(50, $quanti));
    return db()->query("SELECT a.id, a.title, a.slug, a.category,
                               COUNT(v.id) AS visite
                        FROM articles a JOIN article_views v ON v.article_id = a.id
                        GROUP BY a.id, a.title, a.slug, a.category
                        ORDER BY visite DESC LIMIT $quanti")->fetchAll();
}

function numeri_cruscotto(): array {
    $pubblicati = db()->prepare("SELECT COUNT(*) FROM articles WHERE status = 'published'");
    $pubblicati->execute();

    return [
        'pubblicati' => (int)$pubblicati->fetchColumn(),
        'bozze'      => (int)db()->query("SELECT COUNT(*) FROM articles WHERE status <> 'published'")->fetchColumn(),
        'tag'        => (int)db()->query("SELECT COUNT(*) FROM tags")->fetchColumn(),
        'visite'     => (int)db()->query("SELECT COUNT(*) FROM article_views")->fetchColumn(),
        'reazioni'   => (int)db()->query("SELECT COUNT(*) FROM article_reactions")->fetchColumn(),
        'messaggi'   => messaggi_da_leggere(),
        'iscritti'   => (int)db()->query("SELECT COUNT(*) FROM subscribers WHERE status='confirmed'")->fetchColumn(),
    ];
}

/** Quanti tag sono usati una volta sola: la coda lunga di cui parla la roadmap. */
function tag_usati_una_volta(): int {
    return (int)db()->query("SELECT COUNT(*) FROM (
        SELECT t.id FROM tags t JOIN article_tags x ON x.tag_id = t.id
        GROUP BY t.id HAVING COUNT(x.article_id) = 1) AS coda")->fetchColumn();
}

/* ═══════════════════ In evidenza dentro la categoria ════════════════════
   Diverso dalla vetrina in home: quello è l'articolo che apre il sito, questo
   è quello che apre la SUA sezione. Ce n'è uno solo per categoria — fissarne
   un secondo toglie il primo, che è la regola che aveva anche il pannello di
   prima (api/articles.php, riga 546). Senza, due articoli si contenderebbero
   la stessa posizione e vincerebbe quello con la data più recente, a caso. */

function fissa_in_categoria(int $id, bool $fissa): void {
    $q = db()->prepare("SELECT category FROM articles WHERE id = ? LIMIT 1");
    $q->execute([$id]);
    $categoria = (string)$q->fetchColumn();

    if ($fissa && $categoria !== '') {
        db()->prepare("UPDATE articles SET is_category_pinned = 0 WHERE category = ? AND id <> ?")
            ->execute([$categoria, $id]);
    }
    db()->prepare("UPDATE articles SET is_category_pinned = ? WHERE id = ?")
        ->execute([$fissa ? 1 : 0, $id]);
}

/* ═══════════════════════════ Le analitiche ══════════════════════════════
   Le stesse che aveva il cruscotto di prima. Sono query separate e non una
   sola con dieci sottoselect: così, quando una diventa lenta, si vede quale. */

/** Visite di oggi, di ieri, degli ultimi sette giorni, e media per articolo. */
function ritmo_visite(): array {
    $oggi = date('Y-m-d');
    $ieri = date('Y-m-d', strtotime('-1 day'));
    $settimana = date('Y-m-d', strtotime('-7 days'));

    $conta = static function (string $sql, array $val): int {
        $q = db()->prepare($sql);
        $q->execute($val);
        return (int)$q->fetchColumn();
    };

    $totali = $conta("SELECT COUNT(*) FROM article_views", []);
    $articoli = max(1, $conta("SELECT COUNT(*) FROM articles WHERE status = 'published'", []));

    return [
        'oggi'      => $conta("SELECT COUNT(*) FROM article_views WHERE view_date = ?", [$oggi]),
        'ieri'      => $conta("SELECT COUNT(*) FROM article_views WHERE view_date = ?", [$ieri]),
        'settimana' => $conta("SELECT COUNT(*) FROM article_views WHERE view_date >= ?", [$settimana]),
        'totali'    => $totali,
        'media'     => (int)round($totali / $articoli),
    ];
}

/** Le reazioni divise per tipo, dalla più usata. */
function reazioni_per_tipo(): array {
    $fuori = [];
    foreach (db()->query("SELECT reaction, COUNT(*) AS quante FROM article_reactions
                          GROUP BY reaction ORDER BY quante DESC") as $r) {
        $fuori[(string)$r['reaction']] = (int)$r['quante'];
    }
    return $fuori;
}

/** I clic sui pulsanti dei progetti, per etichetta: dice quale invito funziona. */
function clic_per_etichetta(int $quanti = 6): array {
    $quanti = max(1, min(20, $quanti));
    return db()->query("SELECT button_label, COUNT(*) AS quanti FROM cta_clicks
                        GROUP BY button_label ORDER BY quanti DESC LIMIT $quanti")->fetchAll();
}

/** Gli articoli che hanno raccolto più reazioni. */
function articoli_piu_amati(int $quanti = 6): array {
    $quanti = max(1, min(20, $quanti));
    return db()->query("SELECT a.id, a.title, a.slug, a.category, COUNT(r.id) AS reazioni
                        FROM articles a JOIN article_reactions r ON r.article_id = a.id
                        GROUP BY a.id, a.title, a.slug, a.category
                        ORDER BY reazioni DESC LIMIT $quanti")->fetchAll();
}

/** Le categorie che raccolgono più visite. */
function categorie_piu_lette(int $quante = 8): array {
    $quante = max(1, min(30, $quante));
    return db()->query("SELECT a.category, COUNT(v.id) AS visite, COUNT(DISTINCT a.id) AS articoli
                        FROM articles a JOIN article_views v ON v.article_id = a.id
                        GROUP BY a.category ORDER BY visite DESC LIMIT $quante")->fetchAll();
}

/** Quanti si sono iscritti alla lettera negli ultimi trenta giorni. */
function iscritti_recenti(): int {
    $q = db()->prepare("SELECT COUNT(*) FROM subscribers WHERE created_at >= ?");
    $q->execute([date('Y-m-d H:i:s', strtotime('-30 days'))]);
    return (int)$q->fetchColumn();
}
