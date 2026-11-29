'use strict';

/* ============================================================
   Hermes (PHP) — Runtime i18n (vanilla JS, zéro dépendance)
   ------------------------------------------------------------
   - window.HERMES_I18N[locale] : dictionnaires (clés plates,
     namespaces en anglais : "chat.send", "erreur.message_vide"…).
   - window.t(clé, {vars})      : traduction + interpolation {var}.
   - Détection de la langue :
       1. localStorage "hermes_lang" (choix de l'utilisateur) ;
       2. sinon navigator.languages par préfixe (fr/en/ru) ;
       3. sinon repli sur "fr".
   - Le dictionnaire "fr" est chargé statiquement ; en/ru sont
     injectés dynamiquement si la locale détectée n'est pas "fr".
   - Les éléments statiques portent data-i18n / data-i18n-ph /
     data-i18n-title et sont (re)traduits par traduireStatic().
   ============================================================ */

window.HERMES_I18N = window.HERMES_I18N || {};

(function () {
  const SUPPORTED = ['fr', 'en', 'ru'];
  const STORAGE_KEY = 'hermes_lang';

  function detectLocale() {
    // 1. Choix utilisateur mémorisé.
    try {
      const sauve = localStorage.getItem(STORAGE_KEY);
      if (sauve && SUPPORTED.indexOf(sauve) !== -1) return sauve;
    } catch (e) { /* stockage indisponible (private mode) */ }
    // 2. Langues du navigateur, par préfixe.
    const nav = navigator.languages || (navigator.language ? [navigator.language] : []);
    for (const l of nav) {
      const prefix = String(l).toLowerCase().split('-')[0];
      if (SUPPORTED.indexOf(prefix) !== -1) return prefix;
    }
    // 3. Repli.
    return 'fr';
  }

  function traduireStatic() {
    const doc = document;
    doc.querySelectorAll('[data-i18n]').forEach((el) => {
      el.textContent = t(el.getAttribute('data-i18n'));
    });
    doc.querySelectorAll('[data-i18n-ph]').forEach((el) => {
      el.setAttribute('placeholder', t(el.getAttribute('data-i18n-ph')));
    });
    doc.querySelectorAll('[data-i18n-title]').forEach((el) => {
      el.setAttribute('title', t(el.getAttribute('data-i18n-title')));
    });
    doc.querySelectorAll('[data-i18n-aria]').forEach((el) => {
      el.setAttribute('aria-label', t(el.getAttribute('data-i18n-aria')));
    });
    const html = doc.documentElement;
    if (html) html.setAttribute('lang', api.locale);
  }

  const api = {
    locale: detectLocale(),
    supported: SUPPORTED.slice(),
    _pret: false,
    _callbacks: [],

    /** Appelle cb dès que le dictionnaire courant est chargé. */
    ready(cb) {
      if (this._pret) { cb(); return; }
      this._callbacks.push(cb);
    },

    /** Vrai si le dictionnaire de la locale courante est chargé
        (fr : statique, toujours ; en/ru : après injection). */
    dictionnaireCharge() {
      return Object.prototype.hasOwnProperty.call(window.HERMES_I18N, this.locale)
        && Object.keys(window.HERMES_I18N[this.locale]).length > 0;
    },

    /** À appeler une fois le dictionnaire courant chargé (fr statique,
        en/ru dynamiques). Traduit le statique puis lance le démarrage. */
    marquerPret() {
      if (this._pret) return;
      this._pret = true;
      traduireStatic();
      const cbs = this._callbacks;
      this._callbacks = [];
      for (const cb of cbs) { try { cb(); } catch (e) { /* ignore */ } }
    },

    /** Traduit une clé, avec interpolation {var}. Repli : fr, puis la clé. */
    t(cle, vars) {
      const d = window.HERMES_I18N[this.locale] || {};
      let s = Object.prototype.hasOwnProperty.call(d, cle) ? d[cle] : null;
      if (s === null) {
        const dfr = window.HERMES_I18N.fr || {};
        s = Object.prototype.hasOwnProperty.call(dfr, cle) ? dfr[cle] : cle;
      }
      if (vars) {
        for (const k of Object.keys(vars)) {
          s = s.split('{' + k + '}').join(String(vars[k]));
        }
      }
      return s;
    },

    /** Injecte le dictionnaire d'une locale non chargée (script externe,
        CSP script-src 'self'). Appelle cb() une fois chargé, errCb() en
        cas d'échec. Les dictionnaires déjà chargés sont conservés en
        mémoire (bascule fr↔en↔ru sans re-téléchargement). */
    injecterDictionnaire(locale, cb, errCb) {
      const s = document.createElement('script');
      s.src = 'assets/i18n/' + locale + '.js';
      s.onload = function () { cb(); };
      s.onerror = function () { if (errCb) errCb(); };
      document.head.appendChild(s);
    },

    /** Change la langue : charge le dictionnaire si besoin, mémorise,
        re-traduit le statique, notifie (hermes:langchange). Le changement
        est appliqué dès que le dictionnaire est prêt — pas de rechargement
        de la page. Un changement plus récent annule le chargement en cours. */
    setLocale(locale) {
      if (SUPPORTED.indexOf(locale) === -1) locale = 'fr';
      if (locale === this.locale) return;
      this._seq = (this._seq || 0) + 1;
      const seq = this._seq;
      const appliquer = (loc) => {
        if (seq !== this._seq) return; // un changement plus récent a pris le relais
        this.locale = loc;
        try { localStorage.setItem(STORAGE_KEY, loc); } catch (e) { /* ignore */ }
        traduireStatic();
        document.dispatchEvent(new CustomEvent('hermes:langchange', { detail: { locale: loc } }));
      };
      // Le dictionnaire de la locale CIBLE est-il déjà en mémoire ?
      const dictpret = Object.prototype.hasOwnProperty.call(window.HERMES_I18N, locale)
        && Object.keys(window.HERMES_I18N[locale]).length > 0;
      if (dictpret) {
        appliquer(locale);
        return;
      }
      this.injecterDictionnaire(
        locale,
        () => appliquer(locale),
        () => appliquer('fr') // repli : fr (déjà chargé)
      );
    },
  };

  window.HermesI18n = api;
  window.t = function (cle, vars) { return api.t(cle, vars); };
})();
