'use strict';

/* ============================================================
   Hermes (PHP) — Page de partage (lecture seule)
   ------------------------------------------------------------
   Rend une conversation partagée SANS aucune interaction :
   pas de saisie, pas d'envoi, pas de TTS, pas de dictée.
   Le token est lu dans l'URL (/share/{token}) ; le transcript
   est chargé depuis /api/share/{token}. Les liens de
   téléchargement (/api/fichiers/…) sont rendus en chips
   « non accessibles » (l'API fichiers reste protégée par
   session + propriétaire). Fichier externe : CSP
   script-src 'self'.
   ============================================================ */

const LOCALES_APP = { fr: 'fr-FR', en: 'en-GB', ru: 'ru-RU' };

/** Token du partage : dernier segment de l'URL. */
function shareToken() {
  const segments = location.pathname.split('/');
  return decodeURIComponent(segments[segments.length - 1]);
}

/** Date lisible dans la langue de l'app (timestamps UNIX en secondes). */
function fmtDatePartage(ts) {
  try {
    return new Date(ts * 1000).toLocaleDateString(LOCALES_APP[HermesI18n.locale] || 'fr-FR', {
      year: 'numeric', month: 'long', day: 'numeric',
    });
  } catch (e) {
    return '';
  }
}

/**
 * Extraite les liens [texte](/api/fichiers/…) du texte et les rend
 * comme des chips non téléchargeables (le visiteur n'a pas de
 * session : l'API fichiers lui est fermée).
 */
function rendreLiensNonAccessibles(texte, zone) {
  const lienRegex = /\[([^\]]+)\]\((\/api\/fichiers\/[^)]+)\)/g;
  let match;
  while ((match = lienRegex.exec(texte)) !== null) {
    const chip = document.createElement('span');
    chip.className = 'attachment-chip attachment-unavailable';
    chip.textContent = '📎 ' + match[1];
    chip.title = t('share.attachment_unavailable');
    zone.appendChild(chip);
  }
}

/** Reconstitue une bulle de message (même structure que l'app). */
function rendreMessagePartage(role, texte, pieces) {
  const msg = document.createElement('div');
  msg.className = 'msg ' + role;
  const icone = role === 'user' ? '👤' : '📜';
  const nom = role === 'user' ? t('chat.you') : 'Hermes';
  msg.innerHTML =
    '<div class="msg-icon">' + icone + '</div>'
    + '<div class="msg-body">'
    + '<div class="msg-meta">' + esc(nom) + '</div>'
    + '<div class="msg-content"></div>'
    + '<div class="msg-attachments"></div>'
    + '</div>';
  const contenu = msg.querySelector('.msg-content');
  if (role === 'user') {
    contenu.textContent = texte;
  } else {
    contenu.innerHTML = renderMarkdown(texte);
    rendreLiensNonAccessibles(texte, msg.querySelector('.msg-attachments'));
  }
  for (const p of (pieces || [])) {
    if (p && p.nom) {
      const chip = document.createElement('span');
      chip.className = 'attachment-chip attachment-unavailable';
      chip.textContent = '📎 ' + p.nom;
      chip.title = t('share.attachment_unavailable');
      msg.querySelector('.msg-attachments').appendChild(chip);
    }
  }
  return msg;
}

async function chargerPartage() {
  let donnees;
  try {
    const reponse = await fetch('api/share/' + encodeURIComponent(shareToken()), {
      headers: { 'Accept': 'application/json' },
    });
    if (!reponse.ok) throw new Error(String(reponse.status));
    donnees = await reponse.json();
  } catch (e) {
    // Re-requête après l'await : la fonction est asynchrone, le DOM est
    // garanti prêt ici (le script est chargé en fin de body).
    document.getElementById('share-messages').innerHTML =
      '<div class="share-error">' + esc(t('share.page_not_found')) + '</div>';
    return;
  }
  const zone = document.getElementById('share-messages');
  document.getElementById('share-conv-title').textContent = donnees.title || '';
  document.getElementById('share-conv-date').textContent =
    t('share.shared_on', { date: fmtDatePartage(donnees.updated_at || donnees.created_at) });
  zone.innerHTML = '';
  for (const m of (donnees.messages || [])) {
    if (m.role !== 'user' && m.role !== 'assistant') continue;
    zone.appendChild(rendreMessagePartage(m.role, m.content, m.attachments));
  }
  if (!zone.children.length) {
    zone.innerHTML = '<div class="share-empty">' + esc(t('share.empty')) + '</div>';
  }
}

// ============================ Démarrage ============================
// Même schéma que l'app : on attend le dictionnaire de la locale
// courante (fr statique, en/ru injectés par loader.js), on traduit
// le statique (data-i18n) puis on charge le transcript.
function demarrerPartage() {
  chargerPartage();
}
HermesI18n.ready(demarrerPartage);
(function attendreDict() {
  if (HermesI18n.dictionnaireCharge()) {
    HermesI18n.marquerPret();
    return;
  }
  setTimeout(attendreDict, 10);
})();
