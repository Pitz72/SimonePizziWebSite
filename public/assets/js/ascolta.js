/* «Ascolta l’articolo»: la pagina letta con la voce del browser (Web Speech API),
   come su runtimeradio.com. Niente file da preparare e niente costi; la qualità
   cambia da un dispositivo all’altro, e su Edge ci sono le voci italiane
   «naturali» di Microsoft.

   Il testo va a pezzi di una o due frasi, perché Chrome interrompe da solo una
   lettura lunga dopo una quindicina di secondi. Il pulsante è uno solo e cambia
   nome (Ascolta, Pausa, Riprendi): chi usa la tastiera o un lettore dello
   schermo non perde il punto in cui si trova. */

(function () {
  'use strict';

  var riquadro = document.getElementById('ascolta');
  var corpo = document.querySelector('article.corpo');
  if (!riquadro || !corpo) return;
  if (!('speechSynthesis' in window) || typeof SpeechSynthesisUtterance === 'undefined') return;

  var MASSIMO = 220;
  var voce = window.speechSynthesis;
  var avvia = riquadro.querySelector('[data-ascolta="avvia"]');
  var ferma = riquadro.querySelector('[data-ascolta="ferma"]');
  var scritta = riquadro.querySelector('.ascolta-stato');

  var stato = 'fermo';
  var pezzi = [];
  var indice = 0;
  /* Ogni lettura ha un numero: gli eventi di una lettura già fermata (alcuni
     browser, a «Ferma», dicono «frase finita») non fanno ripartire niente. */
  var turno = 0;

  function pulito(t) { return (t || '').replace(/\s+/g, ' ').trim(); }
  function chiuso(t) { return /[.!?…:;»"”’)]$/.test(t) ? t : t + '.'; }

  /* Titolo, sommario e poi il corpo nell’ordine in cui si vede: titoli,
     paragrafi, elenchi, citazioni, tabelle riga per riga, e le immagini col loro
     testo alternativo (al posto della didascalia, per non dire due volte). */
  function testoDellaPagina() {
    var out = [];
    var aggiungi = function (t) { t = pulito(t); if (t) out.push(chiuso(t)); };

    var titolo = document.querySelector('.articolo-testata h1');
    var sommario = document.querySelector('.articolo-sotto > p');
    if (titolo) aggiungi(titolo.textContent);
    if (sommario) aggiungi(sommario.textContent);

    var nodi = corpo.querySelectorAll('h1, h2, h3, h4, p, li, blockquote, pre, tr, img, figcaption');
    Array.prototype.forEach.call(nodi, function (el) {
      /* i riquadri di video e promo hanno scritte loro, che non sono l’articolo */
      if (el.closest('.video-attesa, figure.video')) return;
      var nome = el.tagName;
      if (nome === 'IMG') {
        var alt = pulito(el.getAttribute('alt'));
        /* un nome di file come testo alternativo non si legge */
        if (alt && !/\.(png|jpe?g|webp|gif)$/i.test(alt)) aggiungi('Immagine: ' + alt);
        return;
      }
      if (nome === 'FIGCAPTION') {
        var img = el.parentElement && el.parentElement.querySelector('img');
        if (img && pulito(img.getAttribute('alt'))) return;
        aggiungi(el.textContent);
        return;
      }
      /* quello che sta dentro una citazione, un elenco o una tabella si legge una volta sola */
      if (nome !== 'LI' && el.parentElement && el.parentElement.closest('li, blockquote, tr')) return;
      if (nome === 'TR') {
        aggiungi(Array.prototype.map.call(el.children, function (c) { return pulito(c.textContent); })
          .filter(Boolean).join(', '));
        return;
      }
      if (nome === 'LI') {
        var copia = el.cloneNode(true);
        Array.prototype.forEach.call(copia.querySelectorAll('ul, ol'), function (x) { x.remove(); });
        aggiungi(copia.textContent);
        return;
      }
      aggiungi(el.textContent);
    });
    return out;
  }

  /* I paragrafi divisi in pezzi di poche frasi, mai oltre MASSIMO se si può. */
  function aPezzi(paragrafi) {
    var out = [];
    paragrafi.forEach(function (p) {
      var frasi = p.match(/[^.!?…]+[.!?…]+["»”’)]*\s*|[^.!?…]+$/g) || [p];
      var attuale = '';
      frasi.forEach(function (f) {
        if (attuale && (attuale + f).length > MASSIMO) { out.push(attuale.trim()); attuale = ''; }
        attuale += f;
      });
      if (attuale.trim()) out.push(attuale.trim());
    });
    return out;
  }

  function vocePreferita() {
    var italiane = voce.getVoices().filter(function (v) { return /^it/i.test(v.lang); });
    var trova = function (re) {
      return italiane.filter(function (v) { return re.test(v.name); })[0];
    };
    return trova(/natural|online/i) || trova(/google/i) || italiane[0] || null;
  }

  function mostra() {
    avvia.textContent = stato === 'fermo' ? 'Ascolta l’articolo' : (stato === 'legge' ? 'Pausa' : 'Riprendi');
    ferma.hidden = stato === 'fermo';
    scritta.textContent = stato === 'fermo' ? ''
      : (stato === 'pausa' ? 'In pausa' : 'Lettura in corso') + ', ' +
        Math.min(indice + 1, pezzi.length) + ' di ' + pezzi.length;
  }

  function fine() {
    turno++;
    stato = 'fermo';
    indice = 0;
    mostra();
  }

  function leggiDa(i, questo) {
    if (questo !== turno) return;
    if (i >= pezzi.length) { fine(); return; }
    var u = new SpeechSynthesisUtterance(pezzi[i]);
    var v = vocePreferita();
    if (v) u.voice = v;
    u.lang = v ? v.lang : 'it-IT';
    u.onend = function () {
      if (questo !== turno) return;
      indice = i + 1;
      mostra();
      leggiDa(i + 1, questo);
    };
    u.onerror = function (e) {
      if (questo !== turno || e.error === 'interrupted' || e.error === 'canceled') return;
      fine();
    };
    voce.speak(u);
  }

  function comincia() {
    voce.cancel();
    var questo = ++turno;
    pezzi = aPezzi(testoDellaPagina());
    if (!pezzi.length) return;
    indice = 0;
    stato = 'legge';
    mostra();
    leggiDa(0, questo);
  }

  avvia.addEventListener('click', function () {
    if (stato === 'fermo') { comincia(); return; }
    if (stato === 'legge') { voce.pause(); stato = 'pausa'; }
    else { voce.resume(); stato = 'legge'; }
    mostra();
  });
  ferma.addEventListener('click', function () {
    voce.cancel();
    fine();
    avvia.focus();
  });
  /* uscendo dalla pagina la voce tace */
  window.addEventListener('pagehide', function () { turno++; voce.cancel(); });

  /* le voci arrivano con calma: chiederle adesso le fa trovare pronte al clic */
  voce.getVoices();
  riquadro.hidden = false;
}());
