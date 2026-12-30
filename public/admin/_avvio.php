<?php
/**
 * L'avvio del pannello. Ogni pagina di admin/ comincia da qui.
 *
 * Fa tre cose in più rispetto all'avvio del sito pubblico: carica
 * l'autenticazione e le query del pannello, applica le migrazioni pigre — è il
 * primo momento utile, e capita una volta per richiesta — e dice ai motori di
 * ricerca di stare alla larga.
 *
 * NON richiede l'accesso: lo fa ogni pagina con richiedi_accesso(), perché la
 * pagina di ingresso deve poter essere vista da chi ancora non è entrato.
 */

declare(strict_types=1);

require_once __DIR__ . '/../lib/avvio.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db_maintenance.php';
require_once __DIR__ . '/../lib/pannello.php';
require_once __DIR__ . '/../lib/versioni.php';
require_once __DIR__ . '/_layout.php';

header('X-Robots-Tag: noindex, nofollow');
// La stessa CSP del sito: fino al 16 ottobre 2026 il pannello non ne mandava una sua.
manda_csp();
// Una pagina del pannello non deve restare nella cache del browser: chi esce e
// preme «indietro» non deve rivedere l'elenco degli articoli.
header('Cache-Control: no-store, no-cache, must-revalidate');

assicura_schema(db());

/* Ogni POST del pannello cambia qualcosa che il sito mostra: alla fine della
   richiesta, dopo il salvataggio, la cache delle letture pubbliche si svuota
   (lib/cache.php, revisione del 16 ottobre, M3). Alla fine e non all'inizio:
   così niente di letto durante il salvataggio resta in cache vecchio. */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    register_shutdown_function('cache_svuota');
}

// La promessa della privacy: i messaggi si cancellano sei mesi dopo l'ultimo scambio.
require_once __DIR__ . '/../lib/messaggi_pulizia.php';
messaggi_pulizia(db());

// Il giro di manutenzione: dal pannello lo fa chi aspetta, quindi anche senza fastcgi.
require_once __DIR__ . '/../lib/manutenzione.php';
manutenzione_di_passaggio();
