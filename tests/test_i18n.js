#!/usr/bin/env node
'use strict';

/* ============================================================
   Hermes (PHP) — Test de cohérence i18n (node, zéro dépendance)
   ------------------------------------------------------------
   Vérifie :
   1. Les 3 dictionnaires JS (fr/en/ru) ont EXACTEMENT les mêmes clés.
   2. Toutes les clés appelées dans hermes.js via t('...') existent.
   3. Toutes les clés des attributs data-i18n* dans index.html et
      index.php (page de partage générée) existent.
   4. Les placeholders {var} des valeurs utilisées avec des variables
      sont couverts par les variables passées.
   Usage : node tests/test_i18n.js
   ============================================================ */

const fs = require('fs');
const path = require('path');

const RACINE = path.join(__dirname, '..');
const LOCALES = ['fr', 'en', 'ru'];

let echecs = 0;
function ok(cond, msg) {
  if (cond) { console.log('  OK   ' + msg); }
  else { echecs++; console.error('  FAIL ' + msg); }
}
function section(titre) { console.log('\n== ' + titre + ' =='); }

// ---------- 1. Chargement des dictionnaires (fausse fenêtre) ----------
section('Chargement des dictionnaires');
const dicts = {};
for (const loc of LOCALES) {
  const code = fs.readFileSync(path.join(RACINE, 'public', 'assets', 'i18n', loc + '.js'), 'utf8');
  const window = { HERMES_I18N: {} }; // i18n.js initialise cet objet en navigateur
  const fn = new Function('window', code);
  fn(window);
  const d = window.HERMES_I18N[loc];
  ok(!!d && Object.keys(d).length > 0, 'dictionnaire ' + loc + ' chargé (' + (d ? Object.keys(d).length : 0) + ' clés)');
  dicts[loc] = d;
}

// ---------- 2. Parité des clés entre locales ----------
section('Parité des clés (fr = référence)');
const ref = Object.keys(dicts.fr).sort();
for (const loc of ['en', 'ru']) {
  const autres = Object.keys(dicts[loc]).sort();
  const manquantes = ref.filter((k) => !autres.includes(k));
  const enTrop = autres.filter((k) => !ref.includes(k));
  ok(manquantes.length === 0, loc + ' : aucune clé manquante' + (manquantes.length ? ' → ' + manquantes.join(', ') : ''));
  ok(enTrop.length === 0, loc + ' : aucune clé en trop' + (enTrop.length ? ' → ' + enTrop.join(', ') : ''));
}

// Valeurs non vides
section('Valeurs non vides');
for (const loc of LOCALES) {
  const vides = Object.keys(dicts[loc]).filter((k) => String(dicts[loc][k]).trim() === '');
  ok(vides.length === 0, loc + ' : aucune valeur vide' + (vides.length ? ' → ' + vides.join(', ') : ''));
}

// ---------- 3. Clés appelées dans hermes.js et share.js ----------
section('Clés t() de hermes.js et share.js');
const appels = new Map(); // clé → Set de variables passées
const reAppel = /[^A-Za-z0-9_$]t\(\s*'([^']+)'\s*(,\s*\{([^}]*)\})?\s*\)/g;
let m;
for (const fichier of ['hermes.js', 'share.js']) {
  const js = fs.readFileSync(path.join(RACINE, 'public', 'assets', fichier), 'utf8');
  reAppel.lastIndex = 0; // la regex est réutilisée entre fichiers
  while ((m = reAppel.exec(js)) !== null) {
    const cle = m[1];
    const vars = {};
    if (m[3]) {
      for (const vm of m[3].matchAll(/([A-Za-z_$][A-Za-z0-9_$]*)\s*:/g)) vars[vm[1]] = true;
    }
    if (!appels.has(cle)) appels.set(cle, new Set());
    for (const v of Object.keys(vars)) appels.get(cle).add(v);
  }
}
const toutesOk = LOCALES.every((loc) => [...appels.keys()].every((k) => k in dicts[loc]));
ok(appels.size > 0, appels.size + ' clés distinctes appelées dans hermes.js et share.js');
ok(toutesOk, 'toutes les clés appelées existent dans les 3 dictionnaires'
  + (toutesOk ? '' : ' → ' + [...appels.keys()].filter((k) => !LOCALES.every((loc) => k in dicts[loc])).join(', ')));

// Placeholders {var} couverts par les variables passées
section('Placeholders {var}');
let phOk = true;
const phDetails = [];
for (const [cle, passed] of appels) {
  const valeur = dicts.fr[cle];
  if (typeof valeur !== 'string') continue;
  const placeholders = new Set([...valeur.matchAll(/\{([A-Za-z0-9_]+)\}/g)].map((x) => x[1]));
  for (const ph of placeholders) {
    if (passed.size > 0 && !passed.has(ph)) { phOk = false; phDetails.push(cle + ' : {' + ph + '} non fourni'); }
  }
}
ok(phOk, 'tous les placeholders sont couverts' + (phOk ? '' : ' → ' + phDetails.join('; ')));

// ---------- 4. Attributs data-i18n* de index.html et index.php ----------
// index.php est scanné aussi : la page de partage publique
// (/share/{token}) y est générée dynamiquement (sharePageHtml)
// avec ses propres attributs data-i18n, absents de index.html.
section('Attributs data-i18n* de index.html et index.php');
const reAttr = /data-i18n(?:-ph|-title|-aria)?="([^"]+)"/g;
const clesHtml = new Set();
for (const fichier of [
  path.join(RACINE, 'public', 'index.html'),
  path.join(RACINE, 'index.php'),
]) {
  const contenu = fs.readFileSync(fichier, 'utf8');
  reAttr.lastIndex = 0; // la regex est réutilisée entre fichiers
  while ((m = reAttr.exec(contenu)) !== null) clesHtml.add(m[1]);
}
ok(clesHtml.size > 0, clesHtml.size + ' attributs data-i18n* trouvés');
const htmlOk = LOCALES.every((loc) => [...clesHtml].every((k) => k in dicts[loc]));
ok(htmlOk, 'toutes les clés HTML existent dans les 3 dictionnaires'
  + (htmlOk ? '' : ' → ' + [...clesHtml].filter((k) => !LOCALES.every((loc) => k in dicts[loc])).join(', ')));

// ---------- Résumé ----------
console.log('');
if (echecs === 0) {
  console.log('✅ i18n : tous les tests passent.');
  process.exit(0);
} else {
  console.error('❌ i18n : ' + echecs + ' échec(s).');
  process.exit(1);
}
