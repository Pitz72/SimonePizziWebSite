/* video.js — il video di YouTube nasce solo quando il lettore lo avvia.
   Il riquadro lo scrive lib/video.php al posto dell'iframe; qui, al clic su
   «Avvia il video» o sulla copertina, si mette l'iframe vero, già in
   riproduzione. Prima del clic nessuna richiesta parte verso YouTube
   (revisione del 16 ottobre, M12): la copertina sta su questo sito.
   L'iframe prende il posto della copertina, e la barra sotto resta, col titolo
   e il link: se ne va solo il pulsante, che ha finito il suo lavoro. Il fuoco
   passa all'iframe prima di toglierlo, così la tastiera non perde il punto.
   Senza JavaScript resta il link «Su YouTube». */

(function () {
  'use strict';

  document.addEventListener('click', function (ev) {
    var pulsante = ev.target.closest ? ev.target.closest('.video-avvia') : null;
    if (!pulsante) return;
    var riquadro = pulsante.closest('.video-attesa');
    var quadro = riquadro && riquadro.querySelector('.video-quadro');
    if (!quadro) return;

    var sorgente = riquadro.getAttribute('data-video') || '';
    // La stessa regola di safe_html(): solo il dominio senza cookie, solo un id.
    if (!/^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}$/.test(sorgente)) return;

    var iframe = document.createElement('iframe');
    iframe.src = sorgente + '?autoplay=1';
    iframe.title = riquadro.getAttribute('data-titolo') || 'Video YouTube';
    iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
    iframe.setAttribute('allowfullscreen', '');
    quadro.textContent = '';
    quadro.appendChild(iframe);
    iframe.focus();
    pulsante.remove();
  });

  /* I promo animati (lib/video.php, promo_al_clic): una pagina del sito in
     /promo/, che l'.htaccess serve in sandbox. Anche qui l'iframe nasce solo
     al clic, e in sandbox pure lui: niente stessa origine, quindi niente
     cookie del sito e niente accesso a questa pagina. Il promo pesa qualche
     megabyte: finché non è arrivato tutto, la copertina gli resta davanti e la
     nota dice che sta caricando; poi si toglie e il fuoco va al promo, che
     parte col suo pulsante o con la barra spaziatrice. */
  document.addEventListener('click', function (ev) {
    var pulsante = ev.target.closest ? ev.target.closest('.promo-avvia') : null;
    if (!pulsante) return;
    var riquadro = pulsante.closest('.video-attesa');
    var quadro = riquadro && riquadro.querySelector('.video-quadro');
    if (!quadro || pulsante.disabled) return;

    var sorgente = riquadro.getAttribute('data-promo') || '';
    // La stessa regola di lib/video.php: solo un file di /promo/.
    if (!/^\/promo\/[a-z0-9-]+\.html$/.test(sorgente)) return;

    pulsante.disabled = true;
    var nota = riquadro.querySelector('.video-nota');
    var notaDiPrima = nota ? nota.textContent : '';
    if (nota) nota.textContent = 'Sto caricando il promo: ci vuole qualche secondo.';

    var iframe = document.createElement('iframe');
    iframe.title = riquadro.getAttribute('data-titolo') || 'Promo animato';
    iframe.setAttribute('sandbox', 'allow-scripts allow-popups allow-popups-to-escape-sandbox');
    iframe.setAttribute('allow', 'autoplay');
    // L'indirizzo va messo prima di inserire l'iframe: un iframe vuoto appena
    // inserito carica about:blank e manda subito «load», e la copertina se ne
    // andrebbe prima del promo.
    iframe.src = sorgente;
    iframe.addEventListener('load', function () {
      var copertina = quadro.querySelector('.video-copertina');
      if (copertina) copertina.remove();
      if (nota) nota.textContent = notaDiPrima;
      iframe.focus();
      pulsante.remove();
    });
    quadro.insertBefore(iframe, quadro.firstChild);
  });
})();
