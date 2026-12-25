'use strict';

/* ============================================================
   Hermes (PHP) — Rendu markdown (vanilla, zéro dépendance)
   ------------------------------------------------------------
   Partagé par l'application (hermes.js) et la page de partage
   en lecture seule (share.js). Fichier externe : CSP
   script-src 'self'.
   - esc(s)           : échappement HTML.
   - mdInline(s)      : markdown en ligne (code, gras, italique,
     liens).
   - renderMarkdown(t): rendu complet (paragraphes, listes,
     blocs de code, titres, tableaux). L'entrée est TOUJOURS
     échappée avant traitement (pas d'injection HTML).
   ============================================================ */

const esc = (s) => String(s == null ? '' : s)
  .replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function mdInline(s) {
  s = s.replace(/`([^`]+)`/g, '<code class="code-inline">$1</code>');
  s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
  s = s.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
  s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]+)\)/g,
    (m, label, url) =>
      url.startsWith('/')
        ? '<a href="' + url.replace(/^\//, '') + '" download>' + label + '</a>'
        : '<a href="' + url + '" target="_blank" rel="noopener">' + label + '</a>');
  return s;
}

function renderMarkdown(text) {
  if (text == null) return '';
  const lignes = esc(String(text)).split('\n');
  const out = [];
  let enCode = false, codeBuf = [], enListe = false, enPara = false, enTable = false;
  let tableBuf = [];

  const fermerPara = () => { if (enPara) { out.push('</p>'); enPara = false; } };
  const fermerListe = () => { if (enListe) { out.push('</ul>'); enListe = false; } };
  const fermerTable = () => {
    if (enTable && tableBuf.length >= 3) {
      // Découpe sur '|', en retirant uniquement les éléments vides créés
      // par les pipes de début/fin. Les cellules vides internes sont
      // CONSERVÉES (sinon les colonnes se décalent).
      const decouper = (ligne) => {
        const parties = ligne.split('|');
        if (parties.length > 0 && parties[0].trim() === '') parties.shift();
        if (parties.length > 0 && parties[parties.length - 1].trim() === '') parties.pop();
        return parties;
      };
      // Premier ligne = en-tête, deuxième = séparateur, restantes = données.
      // Le contenu des cellules passe par mdInline() : le markdown en ligne
      // (gras, italique, code, liens) est rendu comme dans le reste du texte.
      const enTete = decouper(tableBuf[0]).map(c => '<th>' + mdInline(c.trim()) + '</th>').join('');
      const lignesData = tableBuf.slice(2).map(ligne => {
        const cellules = decouper(ligne).map(c => '<td>' + mdInline(c.trim()) + '</td>');
        return '<tr>' + cellules.join('') + '</tr>';
      });
      out.push('<table><thead><tr>' + enTete + '</tr></thead><tbody>' + lignesData.join('') + '</tbody></table>');
    }
    enTable = false;
    tableBuf = [];
  };

  for (const brut of lignes) {
    if (brut.trim().startsWith('```')) {
      fermerPara(); fermerListe(); fermerTable();
      if (!enCode) { enCode = true; codeBuf = []; }
      else { out.push('<pre class="code-block"><code>' + codeBuf.join('\n') + '</code></pre>'); enCode = false; }
      continue;
    }
    if (enCode) { codeBuf.push(brut); continue; }

    // Détection de tableau : ligne commençant par |
    if (brut.trim().startsWith('|') && brut.trim().endsWith('|')) {
      fermerPara(); fermerListe();
      enTable = true;
      tableBuf.push(brut.trim());
      continue;
    }
    // Si on était dans un tableau et que la ligne ne commence pas par |, on ferme le tableau
    if (enTable) {
      fermerTable();
    }

    const ligne = brut;
    let m;
    if ((m = ligne.match(/^(#{1,6})\s+(.*)$/))) {
      fermerPara(); fermerListe();
      const n = m[1].length;
      out.push('<h' + n + '>' + mdInline(m[2]) + '</h' + n + '>');
    } else if ((m = ligne.match(/^\s*[-*]\s+(.*)$/))) {
      fermerPara();
      if (!enListe) { out.push('<ul>'); enListe = true; }
      // La regex n'a qu'UN groupe de capture (le contenu de l'item).
      out.push('<li>' + mdInline(m[1]) + '</li>');
    } else if (ligne.trim() === '') {
      fermerPara(); fermerListe();
    } else {
      fermerListe();
      if (!enPara) { out.push('<p>'); enPara = true; } else { out.push('<br>'); }
      out.push(mdInline(ligne));
    }
  }
  if (enCode) out.push('<pre class="code-block"><code>' + codeBuf.join('\n') + '</code></pre>');
  fermerTable(); fermerPara(); fermerListe();
  return out.join('');
}
