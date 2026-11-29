'use strict';

/* ============================================================
   Hermes (PHP) — Injection initiale du dictionnaire en/ru
   ------------------------------------------------------------
   Fichier externe (pas de script inline : CSP script-src 'self').
   Si la locale détectée par i18n.js n'est pas "fr" (et n'est pas
   déjà chargée), injecte le dictionnaire correspondant au chargement
   de la page. L'app (hermes.js) attend ce chargement avant de
   démarrer (boucle attendreDict) ; en cas d'échec de téléchargement,
   repli sur le français (déjà chargé).
   La bascule de langue à chaud (sans rechargement) est gérée par
   HermesI18n.setLocale() — même helper d'injection.
   ============================================================ */

(function () {
  var i18n = window.HermesI18n;
  if (!i18n) return;
  if (i18n.locale === 'fr' || window.HERMES_I18N[i18n.locale]) return;
  i18n.injecterDictionnaire(i18n.locale, null, function () {
    i18n.locale = 'fr'; // repli : fr (déjà chargé)
  });
})();
