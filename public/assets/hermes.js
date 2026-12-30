'use strict';

/* ============================================================
   Hermes (PHP) — Logique de la SPA (vanilla JS)
   Reprend le comportement de l'application Streamlit Python :
   connexion, conversations, amphores, raisonnement, chat SSE,
   fichiers joints, TTS et administration.
   ============================================================ */

// ============================ État global ============================
const CONFIG = {
  seuil_upload_chunk: 5 * 1024 * 1024,  // 5 Mo : seuil au-delà duquel on utilise le chunking
  taille_chunk: 1 * 1024 * 1024,         // 1 Mo par chunk
};
// Choix intégrés des enums connues (repli si le config n'a pas les
// métadonnées `*_options` : prod, installation fraîche).
// llm.raisonnement et web.secure_cookie admettent la valeur vide
// ('' = désactivé / auto).
const ENUMS_CONFIG = {
  'llm.raisonnement': ['', 'none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'user'],
  'whisper.audio_format': ['wav', 'ogg'],
  'amphores.mode': ['all', 'user', 'disabled'],
  'auth.authentification': ['none', 'userpass'],
  'web.secure_cookie': ['', 'true', 'false'],
  'ssh.strict_host_key_checking': ['accept-new', 'yes', 'no'],
};
// Champs numériques connus : le config stocke les nombres en chaînes,
// donc cette liste pilote le rendu en <input type="number"> (step/min/max).
// Champ vide à la sauvegarde → '' (défauts gérés côté PHP).
const NUMERIC_CONFIG = {
  'llm.max_tokens': { step: 1, min: 1 },
  'llm.temperature': { step: 0.1, min: 0, max: 2 },
  'image.steps': { step: 1, min: 1 },
  'web.limite_contexte_fichier': { step: 1, min: 1 },
  'web.images_max_contexte': { step: 1, min: 0 },
  'web.seuil_upload_chunk': { step: 1, min: 1 },
  'web.taille_chunk': { step: 1, min: 1 },
};
let USER = null;            // {id, username, is_admin, ...} ou null (mode none)
let CONVERSATIONS = [];     // liste des conversations (mode userpass)
let AMPHORES = [];          // liste des amphores accessibles
let conversationId = null;  // id de la conversation courante (null = éphémère)
let modeEphemere = false;   // true = conversation non sauvegardée
let amphoreId = '';         // id de l'amphore sélectionnée
let reasoningNiveau = '';   // niveau de raisonnement à envoyer
let reasoningNiveaux = [];  // liste des niveaux disponibles
let reasoningIndex = 0;     // index courant dans la liste
let fichierJoint = null;    // {file:File, nom, mime}
let enCours = false;        // une réponse est en cours de streaming
let controleurArret = null; // AbortController de la requête en cours (bouton stop)
let idDemandeCourante = ''; // identifiant aléatoire envoyé à /api/stop
const MARQUEUR_ARRET = '> ⏹ *Génération arrêtée.*'; // identique au serveur (persistance)
let modalAmphoreId = null;     // amphore en cours d'édition (null = création)
let modalAmphoreGlobal = false; // création d'une amphore globale (admin)
let theme = 'light';            // thème actuel
let sshMode = 'read';           // mode SSH de la conversation courante ('read' / 'write')
let sshStatus = null;           // statut de la clé SSH de l'utilisateur (modale profil)
let sshUnlockTimer = null;      // décompte de la modale d'attente de passphrase
// Endpoint distant de la modale en attente (hôte + port de l'événement
// SSE ssh_password_required) : renvoyé au dépôt pour que la mémoire
// optionnelle ne soit réutilisée que pour CET endpoint.
let sshUnlockHost = '';
let sshUnlockPort = 0;

// ============================ Utilitaires ============================
const $ = (id) => document.getElementById(id);
// esc() / mdInline() / renderMarkdown() vivent dans assets/md.js
// (partagés avec la page de partage en lecture seule).

/** Libellés localisés des niveaux de raisonnement (clés → t()). */
function labelsRaisonnement() {
  return {
    none: t('reasoning.none'),
    minimal: t('raisonnement.minimal'),
    low: t('reasoning.low'),
    medium: t('reasoning.medium'),
    high: t('reasoning.high'),
    xhigh: t('reasoning.very_high'),
    user: t('reasoning.user'),
    '': t('reasoning.default'),
  };
}

async function api(path, options = {}) {
  const opts = { credentials: 'include', ...options };
  if (opts.body && typeof opts.body === 'object' && !(opts.body instanceof FormData)) {
    opts.headers = { 'Content-Type': 'application/json', ...(opts.headers || {}) };
    opts.body = JSON.stringify(opts.body);
  }
  const res = await fetch(path, opts);
  const ct = res.headers.get('content-type') || '';
  if (ct.includes('application/json')) {
    const data = await res.json();
    if (!res.ok) throw new Error(data.erreur || t('toast.http_error', { code: res.status }));
    return data;
  }
  if (!res.ok) throw new Error(t('toast.http_error', { code: res.status }));
  return res;
}

/**
 * Upload d'un fichier par chunks de 1 Mo.
 * Retourne l'upload_id à utiliser dans la requête de chat.
 */
async function uploaderChunks(fichier, onProgress, signal) {
  const uploadId = 'h_' + Math.random().toString(36).substring(2, 18) + Date.now().toString(36);
  const totalChunks = Math.max(1, Math.ceil(fichier.size / CONFIG.taille_chunk));
  let chunksEnvoyes = 0;

  try {
    for (let index = 0; index < totalChunks; index++) {
      const debut = index * CONFIG.taille_chunk;
      const fin = Math.min(debut + CONFIG.taille_chunk, fichier.size);
      const blobChunk = fichier.slice(debut, fin);

      const fd = new FormData();
      fd.append('upload_id', uploadId);
      fd.append('index', String(index));
      fd.append('nom', fichier.name);
      fd.append('mime', fichier.type || 'application/octet-stream');
      fd.append('taille', String(fichier.size));
      fd.append('chunk', blobChunk, 'chunk');

      await api('api/upload/chunk', { method: 'POST', body: fd, signal });
      chunksEnvoyes++;

      if (onProgress) {
        onProgress(chunksEnvoyes, totalChunks);
      }
    }
  } catch (e) {
    // Interruption (bouton stop / onglet fermé) ou erreur après l'envoi de
    // quelques chunks : la requête /api/chat ne partira pas, donc les chunks
    // stockés sur le serveur seraient orphelins. On les supprime (sans
    // signaler l'erreur : le nettoyage est du meilleur effort).
    if (chunksEnvoyes > 0) {
      api('api/upload/clean', { method: 'POST', body: { upload_id: uploadId } }).catch(() => {});
    }
    throw e;
  }

  return uploadId;
}

let toastTimer = null;
function toast(msg, ms = 3500) {
  const t = $('toast');
  t.textContent = msg;
  t.classList.remove('hidden');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.add('hidden'), ms);
}

// ============================ Thème ============================
function appliquerTheme(t) {
  theme = t;
  document.documentElement.setAttribute('data-theme', t === 'dark' ? 'dark' : '');
  const optClair = $('opt-light');
  const optSombre = $('opt-dark');
  if (optClair) optClair.classList.toggle('selected', t === 'light');
  if (optSombre) optSombre.classList.toggle('selected', t === 'dark');
  const radio = document.querySelector(`input[name="theme"][value="${t}"]`);
  if (radio) radio.checked = true;
}

async function changerTheme(t) {
  if (!USER) { appliquerTheme(t); return; }
  try {
    await api('api/profile', { method: 'PUT', body: { theme: t } });
    appliquerTheme(t);
  } catch (e) { toast(t('toast.theme_error')); }
}

// ============================ Initialisation ============================
async function init() {
  let erreurUrl = null;
  try {
    erreurUrl = new URLSearchParams(location.search).get('erreur');
  } catch (e) { /* ignore */ }

  try {
    Object.assign(CONFIG, await api('api/config'));
  } catch (e) {
    document.body.innerHTML = '<div style="padding:40px;font-family:sans-serif">'
      + esc(t('login.config_error', { msg: e.message })) + '</div>';
    return;
  }
  appliquerConfig();
  // LLM status indicator: initial state from CONFIG, then polled every 30 s.
  updateLlmStatus(CONFIG.llm_up);
  setInterval(pollLlmStatus, 30000);

  let authentifie = false;
  try {
    const me = await api('api/me');
    USER = me.user;
    authentifie = me.authentifie;
  } catch (e) { /* non authentifié */ }

  if (authentifie) {
    montrerApp();
  } else if (CONFIG.auth_mode === 'userpass') {
    montrerLogin(erreurUrl);
  } else {
    // Mode éphémère (none) : pas d'écran de connexion.
    montrerApp();
  }
}

function appliquerConfig() {
  $('login-title').textContent = CONFIG.page_title || 'Hermes';
  const titre = CONFIG.header || CONFIG.page_title || 'Hermes';
  const icone = CONFIG.page_icon || '📜';
  $('header-title').textContent = titre;
  $('header-logo').textContent = icone;
  document.title = CONFIG.page_title || 'Hermes';

  // Badge de version 
  $('badge-version').textContent = CONFIG.version ? 'v' + CONFIG.version : '';

  // Onglet "créer un compte"
  if (CONFIG.register_enabled) {
    $('login-tabs').querySelector('[data-tab="register"]').classList.remove('hidden');
  }
  // Bouton SSO
  if (CONFIG.oidc_enabled) {
    $('login-divider').classList.remove('hidden');
    $('btn-login-oidc').classList.remove('hidden');
  }

  // Sélecteur de raisonnement
  const rm = CONFIG.reasoning_mode || '';
  const btnRais = $('btn-reasoning');
  const menuRais = $('reasoning-menu');
  if (rm === 'user') {
    reasoningNiveaux = CONFIG.reasoning_levels || ['none', 'minimal', 'low', 'medium', 'high', 'xhigh'];
    // Default selection: 'medium' when the server reports the model's
    // levels, 'none' when the list is the fallback (LLM down / no caps).
    // When the default is missing, take the closest level below 'medium'
    // (canonical order none < minimal < low < medium < high < xhigh).
    const canonicalLevels = ['none', 'minimal', 'low', 'medium', 'high', 'xhigh'];
    let defaultLevel = CONFIG.reasoning_levels_detected ? 'medium' : 'none';
    if (!reasoningNiveaux.includes(defaultLevel)) {
      for (let i = canonicalLevels.indexOf('medium') - 1; i >= 0; i--) {
        if (reasoningNiveaux.includes(canonicalLevels[i])) {
          defaultLevel = canonicalLevels[i];
          break;
        }
      }
    }
    reasoningIndex = Math.max(0, reasoningNiveaux.indexOf(defaultLevel));
    reasoningNiveau = reasoningNiveaux[reasoningIndex];
    btnRais.classList.remove('hidden');
    for (const niv of reasoningNiveaux) {
      const div = document.createElement('div');
      div.className = 'menu-item';
      div.dataset.level = niv;
      const labels = labelsRaisonnement();
      div.textContent = labels[niv] || niv;
      menuRais.appendChild(div);
    }
    majMenuRais();
    const labels = labelsRaisonnement();
    $('reasoning-label').textContent = labels[reasoningNiveau] || reasoningNiveau;
  } else if (rm) {
    reasoningNiveau = rm; // niveau imposé
    btnRais.classList.add('hidden');
  } else {
    reasoningNiveau = '';
    btnRais.classList.add('hidden');
  }

  // Thème
  if (CONFIG.theme) appliquerTheme(CONFIG.theme);

  // Dictée vocale : masquée si désactivée côté serveur (whisper.dictation)
  // ou si le navigateur ne propose pas MediaRecorder / getUserMedia
  // (contexte non sécurisé).
  const dicteeOk = CONFIG.dictation_enabled
    && typeof MediaRecorder !== 'undefined'
    && navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function';
  $('btn-dictation').classList.toggle('hidden', !dicteeOk);
}

function majMenuRais() {
  const menuRais = $('reasoning-menu');
  const items = menuRais.querySelectorAll('.menu-item');
  items.forEach((item) => {
    item.classList.toggle('selected', item.dataset.level === reasoningNiveau);
  });
}

// ============================ LLM status ============================
// Header indicator ("Statut : ●" next to the language selector): green
// dot when the LLM server answers, pulsing red when it does not.
// Polled continuously (every 30 s) so a LLM that dies while the page
// is open is noticed too; the initial state comes from CONFIG.llm_up.

let llmStatusUp = true;

function updateLlmStatus(up) {
  llmStatusUp = up !== false;
  const dot = $('llm-dot');
  dot.classList.toggle('llm-dot-up', llmStatusUp);
  dot.classList.toggle('llm-dot-down', !llmStatusUp);
  // Tooltip : le nom du modèle quand le serveur répond (le texte brut
  // fait office d'infobulle), l'avertissement « ne répond pas » sinon.
  // Réappliqué sur hermes:langchange.
  $('llm-status').title = llmStatusUp
    ? (CONFIG.llm_model_name || t('header.llm_up'))
    : t('header.llm_down');
  // Texte du statut : toujours le simple « Statut : » — le nom du
  // modèle vit désormais dans l'infobulle.
  $('llm-status').querySelector('span:first-child').textContent = t('header.status');
}

async function pollLlmStatus() {
  try {
    const data = await api('api/llm_status');
    updateLlmStatus(data.up);
  } catch (e) {
    // Hermes itself unreachable: keep the last known state.
  }
}

// ============================ Écrans ============================
function montrerLogin(erreur) {
  $('login-screen').classList.remove('hidden');
  $('app').classList.add('hidden');
  const sous = (CONFIG.auth_mode === 'userpass' && CONFIG.register_enabled)
    ? t('login.register_subtitle')
    : t('login.login_subtitle');
  $('login-subtitle').textContent = sous;
  if (erreur) {
    $('login-error').textContent = erreur;
    $('login-error').classList.remove('hidden');
  }
}

function montrerApp() {
  $('login-screen').classList.add('hidden');
  $('app').classList.remove('hidden');
  rendreUser();
  updateSshVisibility();
  if (CONFIG.amphores_mode === 'user' || CONFIG.amphores_mode === 'all') {
    chargerAmphores();
  }
  if (USER) {
    chargerConversations();
  }
}

function rendreUser() {
  const menu = $('user-menu');
  menu.innerHTML = '';
  if (USER) {
    $('user-name').textContent = USER.username;
    $('user-avatar').textContent = (USER.username || '?').charAt(0).toUpperCase();

    const itemProfil = document.createElement('div');
    itemProfil.className = 'menu-item';
    itemProfil.textContent = t('menu.profile');
    itemProfil.addEventListener('click', () => {
      menu.classList.add('hidden');
      ouvrirModale('profil');
      loadSshStatus(); // statut de la clé SSH (section visible si outils activés)
    });
    menu.appendChild(itemProfil);

    if (USER.is_admin) {
      const itemConfig = document.createElement('div');
      itemConfig.className = 'menu-item';
      itemConfig.textContent = t('menu.config');
      itemConfig.addEventListener('click', () => { menu.classList.add('hidden'); ouvrirModaleConfig(); });
      menu.appendChild(itemConfig);

      const itemAdmin = document.createElement('div');
      itemAdmin.className = 'menu-item';
      itemAdmin.textContent = t('menu.admin');
      itemAdmin.addEventListener('click', () => { menu.classList.add('hidden'); ouvrirAdmin(); });
      menu.appendChild(itemAdmin);
    }

    const itemDeconnexion = document.createElement('div');
    itemDeconnexion.className = 'menu-item';
    itemDeconnexion.textContent = t('menu.logout');
    itemDeconnexion.addEventListener('click', () => { menu.classList.add('hidden'); faireLogout(); });
    menu.appendChild(itemDeconnexion);
  } else {
    $('user-name').textContent = t('menu.anonymous');
    $('user-avatar').textContent = '?';
  }
}

// ============================ Login / Register / Logout ============================
async function faireLogin(ev) {
  ev.preventDefault();
  const btn = $('btn-login');
  btn.disabled = true;
  $('login-error').classList.add('hidden');
  try {
    const r = await api('api/login', {
      method: 'POST',
      body: { username: $('login-username').value, password: $('login-password').value },
    });
    USER = r.user;
    if (r.user && r.user.theme) {
      appliquerTheme(r.user.theme);
      if (USER) {
        await api('api/profile', { method: 'PUT', body: { theme: r.user.theme } }).catch(() => {});
      }
    }
    montrerApp();
  } catch (e) {
    $('login-error').textContent = e.message;
    $('login-error').classList.remove('hidden');
  } finally {
    btn.disabled = false;
  }
}

async function faireRegister(ev) {
  ev.preventDefault();
  const btn = $('btn-register');
  btn.disabled = true;
  $('login-error').classList.add('hidden');
  try {
    await api('api/register', {
      method: 'POST',
      body: { username: $('reg-username').value, password: $('reg-password').value },
    });
    toast(t('toast.account_created'));
    basculerOngletLogin('login');
  } catch (e) {
    $('login-error').textContent = e.message;
    $('login-error').classList.remove('hidden');
  } finally {
    btn.disabled = false;
  }
}

async function faireLogout() {
  try { await api('api/logout', { method: 'POST' }); } catch (e) { /* ignore */ }
  USER = null;
  conversationId = null;
  location.href = './';
}

function basculerOngletLogin(onglet) {
  // Scope à #login-tabs : la modale SSH a ses propres .login-tab.
  const onglets = document.querySelectorAll('#login-tabs .login-tab');
  onglets.forEach((o) => o.classList.toggle('active', o.dataset.tab === onglet));
  $('form-login').classList.toggle('hidden', onglet !== 'login');
  $('form-register').classList.toggle('hidden', onglet !== 'register');
}

// ============================ Conversations ============================
async function chargerConversations() {
  if (!USER) return;
  try {
    CONVERSATIONS = await api('api/conversations');
  } catch (e) { CONVERSATIONS = []; }
  rendreConvListe();
}

function rendreConvListe() {
  const liste = $('conv-list');
  liste.innerHTML = '';
  if (!CONVERSATIONS.length) {
    liste.innerHTML = '<div class="conv-empty-mini" style="color:var(--texte-doux);font-size:.82rem;padding:8px">' + t('toast.no_conversation') + '</div>';
    return;
  }
  for (const c of CONVERSATIONS) {
    const item = document.createElement('div');
    item.className = 'conv-item' + (c.id === conversationId ? ' active' : '');
    item.innerHTML =
      '<span class="conv-item-title">' + esc(c.titre || t('conv.new')) + '</span>'
      + '<span class="conv-item-actions">'
      + '<button data-action="rename" title="' + t('conv.rename') + '">✏️</button>'
      + '<button data-action="share" title="' + t('share.btn') + '">🔗</button>'
      + '<button data-action="delete" title="' + t('conv.delete') + '">🗑</button>'
      + '</span>';
    item.addEventListener('click', (e) => {
      if (e.target.dataset.action === 'delete') { supprimerConversation(c.id); return; }
      if (e.target.dataset.action === 'rename') { renommerConversation(c.id, c.titre || t('conv.new')); return; }
      if (e.target.dataset.action === 'share') { ouvrirModalePartage(c.id); return; }
      ouvrirConversation(c.id);
    });
    liste.appendChild(item);
  }
}

function nouvelleConversation() {
  conversationId = null;
  modeEphemere = false;
  amphoreId = '';
  viderChat();
  rendreConvListe();
  if (USER) {
    const sel = $('select-amphore');
    if (sel) sel.value = '';
  }
  $('composer-input').focus();
  mettreAJourIndicateurEphemere();
}

function basculerModeEphemere() {
  modeEphemere = !modeEphemere;
  if (modeEphemere) {
    conversationId = null;
    amphoreId = '';
    viderChat();
    rendreConvListe();
    if (USER) {
      const sel = $('select-amphore');
      if (sel) sel.value = '';
    }
  }
  mettreAJourIndicateurEphemere();
  $('composer-input').focus();
}

function mettreAJourIndicateurEphemere() {
  const btn = $('btn-ephemeral');
  if (!btn) return;
  btn.classList.toggle('active', modeEphemere);
  btn.title = modeEphemere ? t('sidebar.leave_ephemeral') : t('sidebar.ephemeral');
  const banniere = $('ephemeral-banner');
  if (banniere) banniere.classList.toggle('hidden', !modeEphemere);
}

// ============================ SSH ============================
// Outils SSH (ssh_exec / ssh_read_file / ssh_write_file) : la clé privée
// est personnelle (modale profil), le mode de la conversation est basculé
// par le bouton 🔒👁️/🔒🛠️ du header (près du statut LLM). La passphrase est
// redemandée à chaque invocation via l'événement SSE ssh_passphrase_required
// (modale unlock) ; la case « mémoriser 5 minutes » de la modale la stocke
// chiffrée en base pour la durée ssh.passphrase_duration.
// Alternatif : authentification par mot de passe distant (config
// ssh.password_allowed) — second onglet de la même modale
// (événement SSE ssh_password_required), demandé aussi automatiquement
// quand le serveur refuse la clé (« Permission denied »).

/** Affiche/masque la bascule de mode selon la config et l'authentification. */
function updateSshVisibility() {
  const btn = $('btn-ssh-mode');
  if (!btn) return;
  const visible = !!USER && !!CONFIG.ssh_enabled && !CONFIG.ssh_block_write;
  btn.classList.toggle('hidden', !visible);
  updateSshModeButton();
}

/** Met à jour l'apparence du bouton de bascule de mode SSH. */
function updateSshModeButton() {
  const btn = $('btn-ssh-mode');
  if (!btn) return;
  const isWrite = sshMode === 'write';
  btn.textContent = isWrite ? '🔒🛠️' : '🔒👁️';
  btn.classList.toggle('active', isWrite);
  btn.title = isWrite ? t('ssh.mode_write') : t('ssh.mode_read');
}

/** Bascule le mode SSH de la conversation courante (read ↔ write). */
async function toggleSshMode() {
  sshMode = sshMode === 'write' ? 'read' : 'write';
  updateSshModeButton();
  if (!conversationId) return; // nouvelle conversation : le mode suit à la création
  try {
    await api('api/conversations/' + conversationId, { method: 'PUT', body: { mode: sshMode } });
  } catch (e) {
    sshMode = sshMode === 'write' ? 'read' : 'write'; // rollback
    updateSshModeButton();
    toast(e.message);
  }
}

/** Charge le statut de la clé SSH de l'utilisateur (modale profil). */
async function loadSshStatus() {
  const section = $('ssh-section');
  if (!section) return;
  const visible = !!USER && !!CONFIG.ssh_enabled;
  section.classList.toggle('hidden', !visible);
  if (!visible) return;
  try {
    sshStatus = await api('api/ssh/status');
  } catch (e) {
    sshStatus = null;
  }
  renderSshStatus();
}

/** Rend le statut de la clé (empreinte, passphrase) dans le profil. */
function renderSshStatus() {
  const statusEl = $('ssh-status');
  const btnDelete = $('btn-ssh-delete');
  if (!statusEl) return;
  if (!sshStatus || !sshStatus.registered) {
    statusEl.textContent = t('ssh.not_registered');
    if (btnDelete) btnDelete.classList.add('hidden');
    return;
  }
  const parts = [t('ssh.registered')];
  if (sshStatus.fingerprint) {
    parts.push(t('ssh.fingerprint', { fp: sshStatus.fingerprint }));
  }
  if (sshStatus.passphrase_required) {
    parts.push(t('ssh.passphrase_each_use'));
  }
  statusEl.textContent = parts.join(' · ');
  if (btnDelete) btnDelete.classList.remove('hidden');
}

/** Enregistre (ou remplace) la clé SSH personnelle. */
async function registerSshKey(ev) {
  ev.preventDefault();
  const errorBox = $('ssh-error');
  errorBox.classList.add('hidden');
  const keyContent = $('ssh-key-input').value;
  if (!keyContent.trim()) {
    errorBox.textContent = t('ssh.key_required');
    errorBox.classList.remove('hidden');
    return;
  }
  try {
    const res = await api('api/ssh/register', {
      method: 'POST',
      body: {
        key: keyContent,
        // Passphrase : sert uniquement à valider la clé (empreinte).
        // Jamais stockée — redemandée à chaque invocation d'outil SSH.
        passphrase: $('ssh-passphrase-input').value,
      },
    });
    $('form-ssh').reset();
    await loadSshStatus();
    toast(res.message || t('ssh.key_registered'));
  } catch (e) {
    errorBox.textContent = e.message;
    errorBox.classList.remove('hidden');
  }
}

/** Supprime la clé SSH personnelle (plus aucune commande SSH possible). */
async function deleteSshKey() {
  if (!confirm(t('ssh.delete_confirm'))) return;
  try {
    await api('api/ssh/delete', { method: 'POST' });
    await loadSshStatus();
    toast(t('ssh.key_deleted'));
  } catch (e) { toast(e.message); }
}

// --- Déverrouillage SSH (pause du chat) : passphrase OU mot de passe ---

/** Bascule d'onglet de la modale SSH : « passphrase de la clé » ↔
 *  « utilisateur + mot de passe ». Le « required » des champs suit
 *  l'onglet actif (un input requis masqué bloquerait la soumission).
 *  Le label « mémoriser » suit aussi le flux (passphrase vs mot de
 *  passe) : data-i18n mis à jour pour survivre aux changements de
 *  langue à chaud (traduireStatic relit data-i18n). */
function basculerOngletSshUnlock(onglet) {
  const onglets = document.querySelectorAll('#ssh-unlock-tabs .login-tab');
  onglets.forEach((o) => o.classList.toggle('active', o.dataset.tab === onglet));
  $('ssh-tab-passphrase').classList.toggle('hidden', onglet !== 'passphrase');
  $('ssh-tab-password').classList.toggle('hidden', onglet !== 'password');
  $('ssh-unlock-passphrase').required = onglet !== 'password';
  $('ssh-unlock-username').required = onglet === 'password';
  $('ssh-unlock-password').required = onglet === 'password';
  const span = $('ssh-unlock-memoriser-label');
  const cle = onglet === 'password' ? 'ssh.password_memoriser' : 'ssh.unlock_memoriser';
  span.setAttribute('data-i18n', cle);
  span.textContent = t(cle);
}

/** Ouvre la modale de déverrouillage (événements SSE
 *  ssh_passphrase_required / ssh_password_required). `onglet`
 *  pré-sélectionne l'onglet ('passphrase' par défaut) ; pour le mot de
 *  passe, `p.username` pré-remplit le nom d'utilisateur distant. */
function openSshUnlockModal(p, onglet) {
  $('ssh-unlock-message').textContent = p.message || t('ssh.passphrase_required');
  $('ssh-unlock-passphrase').value = '';
  $('ssh-unlock-username').value = p.username || '';
  $('ssh-unlock-password').value = '';
  $('ssh-unlock-remember').checked = false; // opt-in : non coché par défaut
  $('ssh-unlock-error').classList.add('hidden');
  // Endpoint de l'appel en attente : le dépôt mot de passe le renvoie au
  // serveur pour lier la mémoire optionnelle à cet endpoint uniquement.
  sshUnlockHost = p.host || '';
  sshUnlockPort = Number(p.port) || 0;
  // Onglet mot de passe disponible seulement si la config l'autorise
  // (sinon le serveur ne l'a déjà jamais demandé).
  const btnPassword = document.querySelector('#ssh-unlock-tabs .login-tab[data-tab="password"]');
  if (btnPassword) btnPassword.classList.toggle('hidden', !CONFIG.ssh_password_allowed);
  if (onglet === 'password' && !CONFIG.ssh_password_allowed) onglet = 'passphrase';
  basculerOngletSshUnlock(onglet === 'password' ? 'password' : 'passphrase');
  startUnlockCountdown(Number(p.timeout) || 0);
  ouvrirModale('ssh-unlock');
  setTimeout(() => {
    if (onglet === 'password') {
      // Nom d'utilisateur pré-rempli : focus sur le mot de passe ;
      // sinon : focus sur le nom d'utilisateur.
      ($('ssh-unlock-username').value ? $('ssh-unlock-password') : $('ssh-unlock-username')).focus();
    } else {
      $('ssh-unlock-passphrase').focus();
    }
  }, 50);
}

/** Décompte visuel de l'attente (délai serveur ssh.passphrase_wait_timeout). */
function startUnlockCountdown(timeoutSec) {
  stopUnlockCountdown();
  const el = $('ssh-unlock-countdown');
  if (!timeoutSec || timeoutSec <= 0) {
    el.classList.add('hidden');
    return;
  }
  let remaining = timeoutSec;
  const refresh = () => {
    el.textContent = t('ssh.unlock_countdown', { s: String(remaining) });
    el.classList.remove('hidden');
  };
  refresh();
  sshUnlockTimer = setInterval(() => {
    remaining -= 1;
    if (remaining <= 0) {
      stopUnlockCountdown();
      return;
    }
    refresh();
  }, 1000);
}

function stopUnlockCountdown() {
  if (sshUnlockTimer) {
    clearInterval(sshUnlockTimer);
    sshUnlockTimer = null;
  }
  const el = $('ssh-unlock-countdown');
  if (el) el.classList.add('hidden');
}

/** Soumission du déverrouillage : transmet le credential de l'onglet
 *  actif (chiffré) à l'appel d'outil en attente — passphrase de la clé
 *  (vérifiée côté serveur) ou utilisateur + mot de passe distants
 *  (impossible à pré-valider : seul le serveur distant les juge).
 *  Si « mémoriser » est coché, la ligne reste valide 5 minutes ; sinon
 *  elle est consommée une fois. */
async function submitSshUnlock(ev) {
  ev.preventDefault();
  const errorBox = $('ssh-unlock-error');
  errorBox.classList.add('hidden');
  const actif = document.querySelector('#ssh-unlock-tabs .login-tab.active');
  const onglet = actif ? actif.dataset.tab : 'passphrase';
  const memoriser = $('ssh-unlock-remember').checked;
  try {
    if (onglet === 'password') {
      const username = $('ssh-unlock-username').value.trim();
      const password = $('ssh-unlock-password').value;
      if (!username || !password) {
        errorBox.textContent = t('ssh.password_required');
        errorBox.classList.remove('hidden');
        return;
      }
      await api('api/ssh/unlock', {
        method: 'POST',
        // host/port : endpoint de l'appel en attente — la mémoire
        // optionnelle ne sera réutilisée que pour celui-ci.
        body: { kind: 'password', username: username, password: password, remember: memoriser, host: sshUnlockHost, port: sshUnlockPort },
      });
      $('ssh-unlock-password').value = '';
    } else {
      const pass = $('ssh-unlock-passphrase').value;
      if (!pass) {
        errorBox.textContent = t('ssh.passphrase_required');
        errorBox.classList.remove('hidden');
        return;
      }
      await api('api/ssh/unlock', {
        method: 'POST',
        body: { kind: 'passphrase', passphrase: pass, remember: memoriser },
      });
      $('ssh-unlock-passphrase').value = '';
    }
    stopUnlockCountdown();
    fermerModale('ssh-unlock');
  } catch (e) {
    errorBox.textContent = e.message;
    errorBox.classList.remove('hidden');
  }
}

async function ouvrirConversation(id) {
  if (modeEphemere) {
    modeEphemere = false;
    mettreAJourIndicateurEphemere();
  }
  if (!USER) return;
  conversationId = id;
  try {
    const conv = await api('api/conversations/' + id);
    amphoreId = conv.amphore_id || '';
    sshMode = conv.mode === 'write' ? 'write' : 'read';
    updateSshModeButton();
    viderChat();
    const sel = $('select-amphore');
    if (sel) sel.value = amphoreId;
    for (const m of conv.messages) {
      ajouterMessage(m.role, m.content, m.pieces_jointes || [], m.audio_b64 || null, m.id || null, m.meta || null);
    }
  } catch (e) {
    toast(t('toast.conv_error', { msg: e.message }));
  }
  rendreConvListe();
  defilerBas();
}

async function supprimerConversation(id) {
  if (!confirm(t('conv.delete_confirm'))) return;
  try {
    await api('api/conversations/' + id, { method: 'DELETE' });
  } catch (e) { toast(e.message); return; }
  if (conversationId === id) {
    conversationId = null;
    viderChat();
  }
  chargerConversations();
}

async function renommerConversation(id, ancienTitre) {
  const nouveauTitre = prompt(t('conv.rename_prompt'), ancienTitre);
  if (nouveauTitre === null || nouveauTitre.trim() === '') return;
  try {
    await api('api/conversations/' + id, { method: 'PUT', body: { titre: nouveauTitre.trim() } });
    chargerConversations();
  } catch (e) { toast(e.message); }
}

function viderChat() {
  const zone = $('chat-messages');
  zone.innerHTML = '<div class="conv-empty" id="conv-empty"><div class="conv-empty-icon">📜</div><p>' + t('chat.empty') + '</p></div>';
}

// ============================ Partage (lecture seule) ============================
// 1 lien opaque par conversation, révocable. La page publique
// /share/{token} est rendue par le serveur (share.js, sans session).
let partageConvId = null;

/** Ouvre la modale de partage et récupère l'état (lien actif ou non). */
async function ouvrirModalePartage(convId) {
  partageConvId = convId;
  $('share-link').value = '';
  $('share-state-loading').classList.remove('hidden');
  $('share-state-none').classList.add('hidden');
  $('share-state-active').classList.add('hidden');
  ouvrirModale('partage');
  try {
    const part = await api('api/conversations/' + convId + '/share');
    montrerPartageActif(part.url);
  } catch (e) {
    montrerPartageInactif();
  }
}

function montrerPartageActif(url) {
  $('share-state-loading').classList.add('hidden');
  $('share-state-none').classList.add('hidden');
  $('share-state-active').classList.remove('hidden');
  $('share-link').value = location.origin + url;
}

function montrerPartageInactif() {
  $('share-state-loading').classList.add('hidden');
  $('share-state-active').classList.add('hidden');
  $('share-state-none').classList.remove('hidden');
}

/** Crée le lien de partage (POST) et l'affiche. */
async function partagerConversation() {
  const btn = $('btn-share-generate');
  btn.disabled = true;
  try {
    const part = await api('api/conversations/' + partageConvId + '/share', { method: 'POST' });
    montrerPartageActif(part.url);
    toast(part.message || t('share.created'));
  } catch (e) {
    toast(e.message);
  } finally {
    btn.disabled = false;
  }
}

/** Copie le lien dans le presse-papiers (repli : sélection du champ). */
async function copierLienPartage() {
  const champ = $('share-link');
  if (!champ.value) return;
  try {
    await navigator.clipboard.writeText(champ.value);
    toast(t('share.copied'));
  } catch (e) {
    champ.select();
    toast(t('share.copy'));
  }
}

/** Révoque le lien (DELETE) : le token devient immédiatement inactif. */
async function revoquerPartage() {
  if (!confirm(t('share.revoke_confirm'))) return;
  const btn = $('btn-share-revoke');
  btn.disabled = true;
  try {
    const res = await api('api/conversations/' + partageConvId + '/share', { method: 'DELETE' });
    toast(res.message || t('share.revoked'));
    montrerPartageInactif();
  } catch (e) {
    toast(e.message);
  } finally {
    btn.disabled = false;
  }
}

// ============================ Amphores ============================
async function chargerAmphores() {
  try {
    AMPHORES = await api('api/amphores');
  } catch (e) { AMPHORES = []; }
  rendreSelectAmphore();
}

function rendreSelectAmphore() {
  const zone = $('amphore-zone');
  if (CONFIG.amphores_mode !== 'user' && CONFIG.amphores_mode !== 'all') { zone.classList.add('hidden'); return; }
  zone.classList.remove('hidden');
  const sel = $('select-amphore');
  sel.innerHTML = '';
  const aucun = document.createElement('option');
  aucun.value = '';
  aucun.textContent = t('amphore.none');
  sel.appendChild(aucun);
  for (const a of AMPHORES) {
    const o = document.createElement('option');
    o.value = a.id;
    o.textContent = a.nom + (a.niveau === 'global' ? ' ' + t('amphore.global') : '');
    sel.appendChild(o);
  }
  sel.value = amphoreId || '';
  majBoutonSupprAmphore();
}

function majBoutonSupprAmphore() {
  const a = AMPHORES.find((x) => x.id === amphoreId);
  const peutSupprimer = USER && a && a.niveau === 'perso';
  $('btn-amphore-delete').classList.toggle('hidden', !peutSupprimer);
  const peutEditer = USER && a && a.niveau === 'perso';
  $('btn-amphore-edit').classList.toggle('hidden', !peutEditer);
}

function titreModaleAmphore() {
  return modalAmphoreId
    ? t('sidebar.amphore_edit')
    : (modalAmphoreGlobal ? t('admin.new_global_amphore') : t('amphore.new'));
}

function ouvrirModaleAmphore(amphore, global) {
  modalAmphoreId = amphore ? amphore.id : null;
  modalAmphoreGlobal = amphore ? amphore.niveau === 'global' : !!global;
  $('modal-amphore-title').textContent = titreModaleAmphore();
  $('amphore-name').value = amphore ? amphore.nom : '';
  $('amphore-description').value = amphore ? (amphore.description || '') : '';
  $('amphore-prompt').value = amphore ? (amphore.system_prompt || '') : '';
  $('amphore-error').classList.add('hidden');
  ouvrirModale('amphore');
}

async function creerAmphore(ev) {
  ev.preventDefault();
  const corps = {
    nom: $('amphore-name').value,
    description: $('amphore-description').value,
    system_prompt: $('amphore-prompt').value,
  };
  try {
    if (modalAmphoreId) {
      await api('api/amphores/' + modalAmphoreId, { method: 'PUT', body: corps });
    } else {
      corps.global = modalAmphoreGlobal;
      await api('api/amphores', { method: 'POST', body: corps });
    }
    fermerModale('amphore');
    chargerAmphores();
    if (USER && USER.is_admin && $('admin-panel') && $('admin-panel').classList.contains('open')) {
      chargerAmphoresAdmin();
    }
    toast(t('toast.amphore_saved'));
  } catch (e) {
    $('amphore-error').textContent = e.message;
    $('amphore-error').classList.remove('hidden');
  }
}

async function supprimerAmphore() {
  if (!amphoreId) return;
  if (!confirm(t('amphore.delete_confirm'))) return;
  try {
    await api('api/amphores/' + amphoreId, { method: 'DELETE' });
    amphoreId = '';
    chargerAmphores();
    toast(t('toast.amphore_deleted'));
  } catch (e) { toast(e.message); }
}

// ============================ Chat ============================
function viderSaisie() {
  $('composer-input').value = '';
  autoResize();
}

function defilerBas() {
  const z = $('chat-area');
  z.scrollTop = z.scrollHeight;
}

function retirerConvVide() {
  const v = $('conv-empty');
  if (v) v.remove();
}

function ajouterMessage(role, texte, pieces, audioB64 = null, messageId = null, meta = null) {
  retirerConvVide();
  const cont = $('chat-messages');
  const msg = document.createElement('div');
  msg.className = 'msg ' + role;
  const icone = role === 'user' ? '👤' : '📜';
  const nomMeta = role === 'user' ? (USER ? USER.username : t('chat.you')) : 'Hermes';
  const ttsHtml = (role === 'assistant' && CONFIG.tts_enabled) ? '<div class="msg-tts-left"></div>' : '';
  // Zone d'info (boutons 🧠/ℹ️) : rendue pour tout message assistant,
  // même sans TTS (le bouton thinking n'en dépend pas).
  const infoHtml = (role === 'assistant') ? '<div class="msg-info-right"></div>' : '';
  msg.innerHTML =
    '<div class="msg-icon">' + icone + '</div>'
    + '<div class="msg-body">'
    + '<div class="msg-meta">' + esc(nomMeta) + '</div>'
    + (role === 'assistant' ? '<div class="msg-tools"></div>' : '')
    + '<div class="msg-content"></div>'
    + '<div class="msg-attachments"></div>'
    + '<div class="msg-footer">' + ttsHtml + infoHtml + '</div>'
    + '</div>';
  const contenu = msg.querySelector('.msg-content');
  if (role === 'user') {
    contenu.textContent = texte;
  } else {
    contenu.innerHTML = renderMarkdown(texte);
    // Extraire les liens de téléchargement du texte brut (avant rendu markdown)
    const pjZone = msg.querySelector('.msg-attachments');
    if (pjZone) {
      rendreLiensTelechargement(texte, pjZone);
    }
  }
  if (pieces && pieces.length) {
    rendrePieces(msg.querySelector('.msg-attachments'), pieces);
  }
  // Persisted thinking (reasoning models): collapsed panel + 🧠 button.
  if (role === 'assistant' && meta && meta.thinking) {
    const panel = createThinkingPanel(msg, false);
    fillThinkingPanel(panel, meta.thinking, false);
    addThinkingButton(msg);
  }
  if (messageId) msg.dataset.messageId = messageId;
  if (role === 'assistant' && CONFIG.tts_enabled && texte) {
    ajouterTts(msg, texte, audioB64, meta);
  }
  cont.appendChild(msg);
  defilerBas();
  return msg;
}

function ajouterTts(msg, texte, audioB64 = null, meta = null) {
  const zoneInfo = msg.querySelector('.msg-info-right');
  const zoneTts = msg.querySelector('.msg-tts-left');
  if (!zoneInfo && !zoneTts) return;
  const dureeMs = (meta && meta.duree_ms) || msg.dataset.durationMs || null;
  if (zoneInfo && dureeMs) {
    const btnInfo = document.createElement('button');
    btnInfo.textContent = 'ℹ️';
    btnInfo.className = 'msg-info-btn';
    btnInfo.title = parseFloat((dureeMs / 1000).toFixed(1)) + 's';
    zoneInfo.appendChild(btnInfo);
  }
  if (!zoneTts) return;
  const btnGen = document.createElement('button');
  btnGen.textContent = '🔊';
  btnGen.title = t('chat.tts_generate');
  const btnPlay = document.createElement('button');
  btnPlay.textContent = '▶️';
  btnPlay.title = t('chat.tts_listen');
  const audioMap = new WeakMap();
  const info = { blob: null, audio: null };
  audioMap.set(btnPlay, info);
  const messageId = msg.dataset.messageId || '';
  if (audioB64) {
    const blob = base64ToBlob(audioB64);
    info.blob = blob;
    info.audio = new Audio(URL.createObjectURL(blob));
    info.audio.onended = () => { btnPlay.textContent = '▶️'; };
    btnPlay.disabled = false;
    btnGen.textContent = '🔄';
    btnGen.title = t('chat.tts_regenerate');
  } else {
    btnPlay.disabled = true;
  }
  btnGen.addEventListener('click', () => {
    btnGen.disabled = true;
    btnGen.textContent = '⏳';
    const body = { texte };
    if (messageId) body.message_id = messageId;
    fetch('api/tts', {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    })
      .then((r) => { if (!r.ok) throw new Error('TTS'); return r.blob(); })
      .then((blob) => {
        info.blob = blob;
        info.audio = new Audio(URL.createObjectURL(blob));
        info.audio.onended = () => { btnPlay.textContent = '▶️'; };
        btnPlay.disabled = false;
        btnGen.textContent = '🔄';
        btnGen.title = t('chat.tts_regenerate');
        btnGen.disabled = false;
      })
      .catch((e) => {
        btnGen.textContent = '🔊';
        btnGen.disabled = false;
        toast(t('toast.tts_error', { msg: e.message }));
      });
  });
  btnPlay.addEventListener('click', () => {
    if (!info.audio) return;
    if (info.audio.paused) {
      info.audio.play();
      btnPlay.textContent = '⏸️';
    } else {
      info.audio.pause();
      btnPlay.textContent = '▶️';
    }
  });
  zoneTts.appendChild(btnGen);
  zoneTts.appendChild(btnPlay);
}

// ============================ Thinking mode ============================
// Collapsible panel showing the model's reasoning (meta.thinking or
// 'thinking' SSE events). Created on the fly during streaming, collapsed
// as soon as the answer starts, persisted in the database for reloads.

/**
 * Creates the thinking panel (inserted before the footer) and returns it.
 * @param {boolean} streaming true = expanded with spinner (reasoning in progress)
 */
function createThinkingPanel(msg, streaming) {
  const existing = msg.querySelector('.msg-thinking');
  if (existing) existing.remove();
  const panel = document.createElement('div');
  panel.className = 'msg-thinking' + (streaming ? '' : ' collapsed');
  panel.innerHTML =
    '<div class="msg-thinking-title"><span>🧠 ' + esc(t('chat.thinking')) + '</span>'
    + (streaming ? '<span class="spinner"></span>' : '') + '</div>'
    + '<div class="msg-thinking-body"></div>';
  panel.querySelector('.msg-thinking-title').addEventListener('click', () => {
    panel.classList.toggle('collapsed');
  });
  // The footer is nested inside .msg-body: the panel is inserted just
  // before it (after the content and attachments).
  const body = msg.querySelector('.msg-body');
  const footer = body.querySelector('.msg-footer');
  body.insertBefore(panel, footer);
  return panel;
}

/** Fills the body: plain text during streaming, markdown once finished. */
function fillThinkingPanel(panel, text, streaming) {
  const body = panel.querySelector('.msg-thinking-body');
  if (streaming) {
    body.textContent = text;
  } else {
    body.innerHTML = renderMarkdown(text);
  }
}

/** Adds the 🧠 button (footer) that expands/collapses the panel. */
function addThinkingButton(msg) {
  const zone = msg.querySelector('.msg-info-right');
  if (!zone || zone.querySelector('.msg-thinking-btn')) return;
  const btn = document.createElement('button');
  btn.textContent = '🧠';
  btn.className = 'msg-info-btn msg-thinking-btn';
  btn.title = t('chat.thinking');
  btn.addEventListener('click', () => {
    const panel = msg.querySelector('.msg-thinking');
    if (panel) panel.classList.toggle('collapsed');
  });
  zone.insertBefore(btn, zone.firstChild);
}

/** Finalizes the panel being streamed: collapsed, markdown, 🧠 button. */
function finalizeThinkingPanel(asst) {
  if (!asst.thinkingEl) return;
  asst.thinkingEl.classList.add('collapsed');
  const spinner = asst.thinkingEl.querySelector('.msg-thinking-title .spinner');
  if (spinner) spinner.remove();
  fillThinkingPanel(asst.thinkingEl, asst.thinkingText || '', false);
  addThinkingButton(asst.msg);
  asst.thinkingEl = null;
}

function base64ToBlob(b64) {
  const byteChars = atob(b64);
  const byteNumbers = new Array(byteChars.length);
  for (let i = 0; i < byteChars.length; i++) {
    byteNumbers[i] = byteChars.charCodeAt(i);
  }
  return new Blob([new Uint8Array(byteNumbers)], { type: 'audio/mpeg' });
}

function rendrePieces(zone, pieces) {
  if (!zone) return;
  for (const p of pieces) {
    if (p.type === 'image' && p.b64) {
      const dataUri = 'data:' + (p.mime || 'image/png') + ';base64,' + p.b64;
      const img = document.createElement('img');
      img.src = dataUri;
      img.alt = p.nom || 'image';
      zone.appendChild(img);
      const a = document.createElement('a');
      a.className = 'attachment-chip';
      a.href = dataUri;
      a.download = p.nom || 'image.png';
      a.textContent = '⬇ ' + (p.nom || t('chat.download_image'));
      a.title = t('chat.download_image');
      zone.appendChild(a);
    } else if (p.type === 'fichier' && p.b64) {
      const a = document.createElement('a');
      a.className = 'attachment-chip';
      a.href = 'data:' + (p.mime || 'application/octet-stream') + ';base64,' + p.b64;
      a.download = p.nom || 'fichier';
      a.textContent = '⬇ ' + (p.nom || t('chat.download'));
      zone.appendChild(a);
    } else if (p.type && p.nom) {
      // Fichier joint initial (image/audio/texte) : simple chip
      const span = document.createElement('span');
      span.className = 'attachment-chip';
      span.textContent = '📎 ' + p.nom;
      zone.appendChild(span);
    }
  }
}

/**
 * Extrait les liens markdown [texte](url) du texte et les affiche
 * comme des boutons de téléchargement dans la zone .msg-attachments.
 * La zone est vidée avant ajout pour éviter les doublons lors du streaming.
 */
function rendreLiensTelechargement(texte, pjZone) {
  pjZone.innerHTML = '';
  const lienRegex = /\[([^\]]+)\]\((\/api\/fichiers\/[^)]+)\)/g;
  let match;
  while ((match = lienRegex.exec(texte)) !== null) {
    const nomFichier = match[1];
    const urlFichier = match[2];
    const a = document.createElement('a');
    a.className = 'attachment-chip';
    a.href = urlFichier.replace(/^\//, ''); // '/api/fichiers/…' → 'api/fichiers/…' (résolu par <base>)
    a.download = nomFichier;
    a.textContent = '⬇ ' + nomFichier;
    pjZone.appendChild(a);
  }
}

function creerMessageAssistant() {
  const msg = ajouterMessage('assistant', '');
  // On repart sur un contenu vide prêt à recevoir les deltas.
  const contenu = msg.querySelector('.msg-content');
  contenu.innerHTML = '';
  return {
    msg,
    contenu,
    outils: msg.querySelector('.msg-tools'),
    pj: msg.querySelector('.msg-attachments'),
    texte: '',
    etape: null,
    raf: null,
  };
}

function majContenuIa(asst) {
  if (asst.raf) return;
  asst.raf = requestAnimationFrame(() => {
    asst.raf = null;
    asst.contenu.innerHTML = renderMarkdown(asst.texte) + '<span class="cursor"></span>';
    // Extraire les liens de téléchargement en temps réel pendant le streaming
    if (asst.pj && asst.texte) {
      rendreLiensTelechargement(asst.texte, asst.pj);
    }
    defilerBas();
  });
}

function nouveauOutilEl(asst, label, nom) {
  const el = document.createElement('div');
  el.className = 'tool';
  el.innerHTML =
    '<div class="tool-header"><span class="spinner"></span><span class="tool-label">'
    + esc(label) + '</span><span class="tool-step">en cours…</span></div>'
    + '<div class="tool-body"><pre></pre></div>';
  el.querySelector('.tool-header').addEventListener('click', () => el.classList.toggle('open'));
  asst.outils.appendChild(el);
  defilerBas();
  return el;
}

async function envoyer() {
  if (enCours) { arreterRequete(); return; }
  if (envoiEnAttente) return;
  // Envoi pendant dictée : on stoppe la dictée, on attend la
  // transcription, puis on envoie texte saisi + transcription.
  const btnDictee = $('btn-dictation');
  if (btnDictee.classList.contains('recording') || btnDictee.classList.contains('transcribing')) {
    envoiEnAttente = true;
    let dicteeTexte = null;
    try {
      dicteeTexte = await arreterDicteeEnAttente();
    } catch (e) {
      dicteeTexte = ''; // erreur : toast déjà affiché par transcrireDictee
    } finally {
      envoiEnAttente = false;
    }
    if (dicteeTexte === '' && $('composer-input').value.trim() !== '') {
      // La transcription n'a rien produit (erreur ou aucun texte détecté) :
      // pas d'envoi, le texte saisi reste dans la zone (dictée stoppée).
      $('composer-input').focus();
      return;
    }
    // dicteeTexte === null (trop court) ou texte non vide (déjà inséré
    // dans la zone par onstop) : on envoie la zone telle quelle.
  }
  const texte = $('composer-input').value.trim();
  if (!texte) return;
  enCours = true;
  idDemandeCourante = 'h_' + Math.random().toString(36).substring(2, 18) + Date.now().toString(36);
  controleurArret = new AbortController();
  basculerBoutonArret(true);
  viderSaisie();

  const fichier = fichierJoint;
  fichierJoint = null;
  masquerFichier();

  const pieceUser = fichier ? [{ nom: fichier.nom, type: 'fichier' }] : [];
  ajouterMessage('user', texte, pieceUser);

  const asst = creerMessageAssistant();
  asstCourant = asst;
  try {
    await streamChat(conversationId, texte, reasoningNiveau, amphoreId, fichier, controleurArret.signal, idDemandeCourante);
    finaliserAssistant(asst);
  } catch (e) {
    if (e.name === 'AbortError') {
      // Arrêt volontaire : on garde le texte partiel + le marqueur
      // (identique à ce que le serveur a sauvegardé), pas d'erreur affichée.
      asst.texte = (asst.texte ? asst.texte + '\n\n' : '') + MARQUEUR_ARRET;
      finaliserAssistant(asst);
    } else {
      asst.contenu.innerHTML = '<span style="color:var(--erreur)">⚠️ ' + esc(e.message) + '</span>';
    }
  } finally {
    asstCourant = null;
    enCours = false;
    controleurArret = null;
    idDemandeCourante = '';
    basculerBoutonArret(false);
    if (USER) chargerConversations();
  }
}

/** Bascule le bouton d'envoi ➤ en bouton stop ✘ (et inversement). */
function basculerBoutonArret(arret) {
  const btn = $('btn-send');
  btn.classList.toggle('stop', arret);
  btn.textContent = arret ? '✘' : '➤';
  btn.title = arret ? t('chat.stop') : t('chat.send');
}

/** Demande l'arrêt de la requête en cours (bouton ✘ ou touche Échap). */
function arreterRequete() {
  if (!enCours) return;
  if (idDemandeCourante) {
    // Le serveur (un autre worker) voit le fichier data/stop/<id>.lock et
    // tue le transfer vers le LLM. En parallèle, on coupe le flux SSE local
    // pour figer le rendu immédiatement.
    api('api/stop', { method: 'POST', body: { demande_id: idDemandeCourante } }).catch(() => {});
  }
  if (controleurArret) controleurArret.abort();
}

function finaliserAssistant(asst) {
  if (asst.raf) { cancelAnimationFrame(asst.raf); asst.raf = null; }
  asst.contenu.innerHTML = renderMarkdown(asst.texte);
  if (asst.etape) asst.etape.classList.add('hidden');
  // Voluntary stop: the thinking panel is still streaming, freeze it.
  finalizeThinkingPanel(asst);
  defilerBas();
}

async function streamChat(convId, message, reasoning, amphore, fichier, signal, idDemande) {
  const debutRequete = Date.now();
  let body, headers = { credentials: 'include' };
  let uploadId = '';

  if (fichier) {
    if (fichier.file.size > CONFIG.seuil_upload_chunk) {
      const asst = asstCourant;
      if (asst && asst.etape) {
        asst.etape.classList.remove('hidden');
        asst.etape.textContent = '⏳ ' + t('chat.file_preparing');
      }

      uploadId = await uploaderChunks(fichier.file, (actuel, total) => {
        if (asst && asst.etape) {
          asst.etape.textContent = '⏳ ' + t('chat.file_upload', { actuel: actuel, total: total });
        }
      }, signal);

      if (asst && asst.etape) {
        asst.etape.textContent = '⏳ ' + t('chat.file_processing');
      }
    }

    const fd = new FormData();
    fd.append('message', message);
    fd.append('lang', HermesI18n.locale);
    if (convId) fd.append('conversation_id', String(convId));
    if (reasoning) fd.append('reasoning', reasoning);
    if (amphore) fd.append('amphore_id', amphore);
    fd.append('mode', sshMode);
    fd.append('ephemeral', modeEphemere ? '1' : '0');
    fd.append('debut', String(debutRequete));
    if (idDemande) fd.append('demande_id', idDemande);
    if (uploadId) {
      fd.append('upload_id', uploadId);
    } else {
      fd.append('fichier', fichier.file, fichier.nom);
    }
    body = fd;
  } else {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify({
      message,
      lang: HermesI18n.locale,
      conversation_id: convId ? String(convId) : '',
      reasoning: reasoning || '',
      amphore_id: amphore || '',
      mode: sshMode,
      ephemeral: modeEphemere,
      debut: String(debutRequete),
      demande_id: idDemande || '',
    });
  }

  const res = await fetch('api/chat', { method: 'POST', headers, body, signal });
  if (!res.ok || !(res.headers.get('content-type') || '').includes('text/event-stream')) {
    let msg = t('toast.http_error', { code: res.status });
    try { const j = await res.json(); if (j.erreur) msg = j.erreur; } catch (e) { /* ignore */ }
    throw new Error(msg);
  }

  const reader = res.body.getReader();
  const dec = new TextDecoder();
  let buffer = '';
  while (true) {
    const { done, value } = await reader.read();
    if (done) break;
    buffer += dec.decode(value, { stream: true });
    let idx;
    while ((idx = buffer.indexOf('\n\n')) !== -1) {
      const chunk = buffer.slice(0, idx);
      buffer = buffer.slice(idx + 2);
      handleSseChunk(chunk);
    }
  }
}

function handleSseChunk(chunk) {
  let evenement = 'message';
  let data = '';
  for (const ligne of chunk.split('\n')) {
    if (ligne.startsWith('event: ')) evenement = ligne.slice(7).trim();
    else if (ligne.startsWith('data: ')) data += ligne.slice(6);
  }
  let payload = {};
  try { payload = JSON.parse(data || '{}'); } catch (e) { /* ignore */ }
  onSse(evenement, payload);
}

// Le message assistant "en cours" (rempli par envoyer()).
let asstCourant = null;

function onSse(evenement, p) {
  if (!asstCourant) return;
  const asst = asstCourant;
  switch (evenement) {
    case 'conversation':
      conversationId = p.id;
      if (p.mode) {
        sshMode = p.mode === 'write' ? 'write' : 'read';
        updateSshModeButton();
      }
      if (USER) chargerConversations();
      break;
    case 'etape': {
      if (!asst.etape) {
        asst.etape = document.createElement('div');
        asst.etape.className = 'step-status';
        asst.outils.parentNode.insertBefore(asst.etape, asst.outils);
      }
      asst.etape.textContent = '⏳ ' + p.texte;
      defilerBas();
      break;
    }
    case 'outil':
      asst._outilsEnCours = asst._outilsEnCours || [];
      asst._outilsEnCours.push({ nom: p.nom, el: nouveauOutilEl(asst, p.label, p.nom) });
      break;
    case 'ssh_passphrase_required':
      // Le LLM veut utiliser un outil SSH protégé par passphrase :
      // le serveur attend la saisie (modale). Le flux n'est pas fini.
      openSshUnlockModal(p);
      break;
    case 'ssh_password_required':
      // Le LLM veut du SSH par mot de passe (aucune clé, ou clé refusée
      // par le serveur « Permission denied ») : le serveur attend le nom
      // d'utilisateur + mot de passe distants (onglet « mot de passe » de
      // la même modale). Le flux n'est pas fini.
      openSshUnlockModal(p, 'password');
      break;
    case 'outil_resultat': {
      const liste = asst._outilsEnCours || [];
      const i = liste.findIndex((o) => o.nom === p.nom && !o.fait);
      if (i >= 0) {
        const o = liste[i];
        o.fait = true;
        o.el.querySelector('.spinner').remove();
        o.el.querySelector('.tool-step').textContent = t('chat.done');
        // Pour les fichiers générés, afficher le nom du fichier dans l'outil
        try {
          const parsed = JSON.parse(p.resultat);
          if (parsed.__fichier_genere__ && parsed.nom) {
            const zone = o.el.querySelector('.tool-body');
            zone.innerHTML = '';
            zone.textContent = parsed.nom;
            break;
          }
        } catch { /* pas du JSON, affichage texte normal */ }
        o.el.querySelector('.tool-body pre').textContent = p.resultat;
      }
      break;
    }
    case 'thinking':
      // Model reasoning streaming live: expanded panel, plain text.
      if (!asst.thinkingEl) {
        asst.thinkingEl = createThinkingPanel(asst.msg, true);
        asst.thinkingText = '';
      }
      asst.thinkingText += p.texte;
      fillThinkingPanel(asst.thinkingEl, asst.thinkingText, true);
      defilerBas();
      break;
    case 'delta':
      if (asst.etape) asst.etape.classList.add('hidden');
      // The answer arrives: the thinking collapses (toggle via 🧠).
      finalizeThinkingPanel(asst);
      asst.texte += p.texte;
      majContenuIa(asst);
      break;
    case 'pieces_jointes':
      rendrePieces(asst.pj, p.pieces);
      defilerBas();
      break;
    case 'erreur':
      if (asst.etape) asst.etape.classList.add('hidden');
      finalizeThinkingPanel(asst);
      asst.contenu.innerHTML = (asst.texte ? renderMarkdown(asst.texte) + '<br>' : '')
        + '<span style="color:var(--erreur)">⚠️ ' + esc(p.message) + '</span>';
      break;
    case 'fin':
      if (p.conversation_id) conversationId = p.conversation_id;
      if (p.message_id) asst.msg.dataset.messageId = p.message_id;
      if (p.duree_ms) {
        asst.msg.dataset.durationMs = p.duree_ms;
        asst.meta = asst.meta || {};
        asst.meta.duree_ms = p.duree_ms;
      }
      if (p.thinking) {
        asst.meta = asst.meta || {};
        asst.meta.thinking = p.thinking;
        if (asst.thinkingEl) {
          // Panel still streaming: finalize (markdown + button).
          finalizeThinkingPanel(asst);
        } else if (!asst.msg.querySelector('.msg-thinking')) {
          // No delta received (edge case): collapsed panel directly.
          const panel = createThinkingPanel(asst.msg, false);
          fillThinkingPanel(panel, p.thinking, false);
          addThinkingButton(asst.msg);
        }
        // Otherwise: already finalized during streaming, nothing to do.
      }
      if (asst.texte && CONFIG.tts_enabled) ajouterTts(asst.msg, asst.texte, null, asst.meta);
      if (USER) chargerConversations();
      break;
  }
}

function jouerTts(texte) {
  toast(t('toast.tts_in_progress'), 2000);
  fetch('api/tts', {
    method: 'POST',
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ texte }),
  })
    .then((r) => { if (!r.ok) throw new Error('TTS'); return r.blob(); })
    .then((blob) => new Audio(URL.createObjectURL(blob)).play())
    .catch((e) => toast(t('toast.tts_error', { msg: e.message })));
}

// ============================ Dictée vocale ============================
let mediaRecorder = null;   // MediaRecorder courant (null = inactif)
let mediaStream = null;     // flux micro courant
let dicteeChunks = [];      // chunks audio accumulés pendant l'enregistrement
let dicteeDebut = 0;        // timestamp (ms) du début de l'enregistrement
let dicteeTimerId = null;   // intervalle du compteur affiché
let dicteePromesse = null;  // transcription en cours (résout avec le texte,
                            // null = aucune transcription : pas d'audio / trop court)
let envoiEnAttente = false; // anti double-envoi pendant l'attente de la transcription
const DICTEE_MAX_MS = 5 * 60 * 1000; // 5 minutes maximum, arrêt automatique

/** MIME préféré pour MediaRecorder (feature detection par candidat). */
function dicteeMime() {
  const candidats = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/webm'];
  for (const mime of candidats) {
    try { if (MediaRecorder.isTypeSupported(mime)) return mime; } catch (e) { /* ignore */ }
  }
  return '';
}

/** Passe le bouton dictée dans un état : idle / recording / transcribing. */
function etatDictee(etat) {
  const btn = $('btn-dictation');
  btn.classList.remove('recording', 'transcribing');
  $('dictation-timer').classList.add('hidden');
  if (etat === 'recording') {
    btn.classList.add('recording');
    btn.title = t('chat.dictation_stop');
    $('dictation-icon').textContent = '⏺';
    $('dictation-timer').classList.remove('hidden');
  } else if (etat === 'transcribing') {
    btn.classList.add('transcribing');
    btn.title = t('chat.dictation_transcribing');
    $('dictation-icon').textContent = '⏳';
  } else {
    btn.title = t('chat.dictation');
    $('dictation-icon').textContent = '🎤';
  }
}

function majTimerDictee() {
  const secondes = Math.floor((Date.now() - dicteeDebut) / 1000);
  $('dictation-timer').textContent = Math.floor(secondes / 60) + ':' + String(secondes % 60).padStart(2, '0');
  if (Date.now() - dicteeDebut >= DICTEE_MAX_MS) arreterDictee();
}

function libererStreamMicro() {
  if (mediaStream) {
    for (const t of mediaStream.getTracks()) t.stop();
    mediaStream = null;
  }
  if (dicteeTimerId) {
    clearInterval(dicteeTimerId);
    dicteeTimerId = null;
  }
}

async function basculerDictee() {
  const btn = $('btn-dictation');
  if (btn.classList.contains('transcribing')) return;
  if (btn.classList.contains('recording')) { arreterDictee(); return; }
  try {
    const mime = dicteeMime();
    mediaStream = await navigator.mediaDevices.getUserMedia({ audio: true });
    mediaRecorder = new MediaRecorder(mediaStream, mime ? { mimeType: mime } : undefined);
    dicteeChunks = [];
    mediaRecorder.ondataavailable = (e) => {
      if (e.data && e.data.size > 0) dicteeChunks.push(e.data);
    };
    mediaRecorder.onstop = () => {
      libererStreamMicro();
      etatDictee('idle');
      if (dicteeChunks.length === 0) {
        dicteePromesse = Promise.resolve(null);
        return;
      }
      const blob = new Blob(dicteeChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
      dicteeChunks = [];
      if (blob.size < 1000) {
        toast(t('toast.dictation_too_short'));
        dicteePromesse = Promise.resolve(null);
        return;
      }
      dicteePromesse = transcrireDictee(blob);
      // Chemin normal (arrêt au bouton micro) : on insère la transcription
      // dans la zone de saisie. « Envoyer pendant dictée » (envoyer())
      // consomme la même promesse et lit la zone après coup.
      dicteePromesse
        .then((t) => { if (t) ajouterTexteDictee(t); })
        .catch(() => { /* le toast d'erreur est affiché par transcrireDictee */ });
    };
    mediaRecorder.start(250);
    dicteeDebut = Date.now();
    etatDictee('recording');
    $('dictation-timer').textContent = '0:00';
    dicteeTimerId = setInterval(majTimerDictee, 250);
    $('composer-input').focus();
  } catch (e) {
    libererStreamMicro();
    etatDictee('idle');
    toast(t('toast.micro_error', { msg: e.message }));
  }
}

function arreterDictee() {
  if (mediaRecorder && mediaRecorder.state !== 'inactive') {
    mediaRecorder.stop(); // onstop s'occupe de la transcription
  } else {
    libererStreamMicro();
    etatDictee('idle');
  }
}

/**
 * Stoppe la dictée (si elle enregistre) et renvoie une promesse résolue
 * avec le résultat de la transcription :
 *   - chaîne (éventuellement vide) : transcription faite (vide = rien détecté)
 *   - null : aucune transcription (pas d'audio ou enregistrement trop court)
 *   - rejet : erreur de transcription
 * Si une transcription est déjà en cours, attend simplement sa fin.
 */
function arreterDicteeEnAttente() {
  const btn = $('btn-dictation');
  if (btn.classList.contains('transcribing')) {
    return dicteePromesse || Promise.resolve(null);
  }
  if (btn.classList.contains('recording') && mediaRecorder) {
    return new Promise((resolve) => {
      const ancien = mediaRecorder.onstop;
      // onstop (handler synchrone) met à jour dicteePromesse avant le resolve.
      mediaRecorder.onstop = () => {
        ancien();
        resolve(dicteePromesse);
      };
      if (mediaRecorder.state === 'recording') {
        mediaRecorder.stop();
      }
      // Si l'état est déjà « inactive » (stop en cours), onstop se
      // déclenchera de lui-même et la promesse sera résolue.
    });
  }
  return Promise.resolve(null);
}

/**
 * Envoie un enregistrement à /api/dictation.
 * Renvoie une promesse résolue avec le texte transcrit (chaîne vide si
 * rien n'a été détecté) ; elle rejette en cas d'erreur (le toast est
 * affiché ici). L'insertion dans la zone de saisie est faite par
 * l'appelant (onstop).
 */
function transcrireDictee(blob) {
  etatDictee('transcribing');
  const mime = blob.type || '';
  const ext = mime.includes('mp4') || mime.includes('aac') ? 'm4a'
    : mime.includes('ogg') ? 'ogg' : 'webm';
  const fd = new FormData();
  fd.append('fichier', blob, 'diction.' + ext);
  return api('api/dictation', { method: 'POST', body: fd })
    .then((res) => {
      const texte = String(res.texte || '').trim();
      if (!texte) {
        toast(t('toast.no_text'));
      }
      return texte;
    })
    .catch((e) => {
      toast(t('toast.dictation_error', { msg: e.message }));
      throw e;
    })
    .finally(() => etatDictee('idle'));
}

/** Insère le texte dicté dans la zone de saisie (éditable avant envoi). */
function ajouterTexteDictee(texte) {
  const ta = $('composer-input');
  const actuel = ta.value;
  const prefixe = (actuel !== '' && !/\s$/.test(actuel)) ? ' ' : '';
  ta.value = actuel + prefixe + texte;
  autoResize();
  ta.focus();
  ta.selectionStart = ta.selectionEnd = ta.value.length;
}

// ============================ Fichier joint ============================
function choisirFichier() {
  const inp = $('file-input');
  inp.addEventListener('change', () => {
    const f = inp.files[0];
    if (!f) return;
    fichierJoint = { file: f, nom: f.name, mime: f.type };
    $('file-name').textContent = f.name;
    $('file-icon').textContent = iconeTypeFichier(f.type);
    $('file-preview').classList.remove('hidden');
    inp.value = '';
  }, { once: true });
  inp.click();
}

function iconeTypeFichier(mime) {
  if (!mime) return '📄';
  if (mime.startsWith('image/')) return '🖼';
  if (mime.startsWith('audio/')) return '🎵';
  if (mime.startsWith('video/')) return '🎬';
  if (mime.includes('pdf')) return '📕';
  if (mime.includes('sheet') || mime.includes('excel') || mime.includes('csv')) return '📊';
  if (mime.includes('word') || mime.includes('document')) return '📝';
  return '📄';
}

function masquerFichier() {
  $('file-preview').classList.add('hidden');
}

// ============================ Modales ============================
let modalZIndex = 1000;
function ouvrirModale(nom) {
  const el = $('modal-' + nom);
  modalZIndex++;
  el.style.zIndex = modalZIndex;

  // Fermer les menus avant d'afficher la modale
  $('sidebar').classList.remove('open');
  $('sidebar-overlay').classList.remove('active');
  const menuUser = $('user-menu');
  if (menuUser) menuUser.classList.add('hidden');

  // Petit délai pour s'assurer que les menus sont fermés avant l'affichage
  requestAnimationFrame(() => {
    el.classList.remove('hidden');
  });
}
function fermerModale(nom) { $('modal-' + nom).classList.add('hidden'); }

async function changerMotDePasse(ev) {
  ev.preventDefault();
  $('profile-error').classList.add('hidden');
  try {
    const res = await api('api/password', {
      method: 'POST',
      body: { actuel: $('password-current').value, nouveau: $('password-new').value },
    });
    $('form-password').reset();
    fermerModale('profil');
    toast(res.message || t('toast.password_changed'));
  } catch (e) {
    $('profile-error').textContent = e.message;
    $('profile-error').classList.remove('hidden');
  }
}

// ============================ Administration ============================
async function ouvrirAdmin() {
  ouvrirModale('admin');
  chargerUsers();
}

async function chargerUsers() {
  let users;
  try { users = await api('api/users'); } catch (e) { toast(e.message); return; }
  const liste = $('admin-list-users');
  liste.innerHTML = '';
  for (const u of users) {
    const ligne = document.createElement('div');
    ligne.className = 'admin-row';
    ligne.innerHTML =
      '<span class="name">' + esc(u.username) + '</span>'
      + (u.is_admin ? '<span class="badge admin">' + t('admin.badge_admin') + '</span>' : '')
      + (u.is_active ? '' : '<span class="badge inactive">' + t('admin.inactive') + '</span>')
      + (u.auth_provider && u.auth_provider !== 'local' ? '<span class="badge">' + esc(u.auth_provider) + '</span>' : '');
    const selAdmin = document.createElement('select');
    selAdmin.title = t('admin.admin_status');
    selAdmin.innerHTML = '<option value="0">' + t('admin.opt_user') + '</option><option value="1">' + t('admin.opt_admin') + '</option>';
    selAdmin.value = u.is_admin ? '1' : '0';
    selAdmin.addEventListener('change', async () => {
      try { await api('api/users/' + u.id, { method: 'PUT', body: { is_admin: selAdmin.value === '1' } }); chargerUsers(); }
      catch (e) { toast(e.message); }
    });
    const selActif = document.createElement('select');
    selActif.title = t('admin.active');
    selActif.innerHTML = '<option value="1">' + t('admin.active') + '</option><option value="0">' + t('admin.disabled') + '</option>';
    selActif.value = u.is_active ? '1' : '0';
    selActif.addEventListener('change', async () => {
      try { await api('api/users/' + u.id, { method: 'PUT', body: { is_active: selActif.value === '1' } }); chargerUsers(); }
      catch (e) { toast(e.message); }
    });
    const btnMdp = document.createElement('button');
    btnMdp.className = 'btn btn-tiny';
    btnMdp.textContent = t('admin.reset_password');
    btnMdp.addEventListener('click', async () => {
      const mdp = prompt(t('admin.new_password', { user: u.username }));
      if (!mdp) return;
      try { await api('api/users/' + u.id, { method: 'PUT', body: { password: mdp } }); toast(t('toast.password_reset')); }
      catch (e) { toast(e.message); }
    });
    ligne.appendChild(selAdmin);
    ligne.appendChild(selActif);
    ligne.appendChild(btnMdp);
    liste.appendChild(ligne);
  }
}

async function creerUser(ev) {
  ev.preventDefault();
  try {
    await api('api/users', {
      method: 'POST',
      body: { username: $('user-create-name').value, password: $('user-create-password').value },
    });
    $('form-user-create').reset();
    chargerUsers();
  } catch (e) { toast(e.message); }
}

async function chargerAmphoresAdmin() {
  let amp;
  try { amp = await api('api/amphores'); } catch (e) { return; }
  const liste = $('admin-list-amphores');
  liste.innerHTML = '';
  // L'admin gère les amphores GLOBALES (les perso restent chez chaque user).
  const globales = amp.filter((a) => a.niveau === 'global');
  if (!globales.length) {
    liste.innerHTML = '<p class="admin-empty">' + t('admin.no_global_amphores') + '</p>';
    return;
  }
  for (const a of globales) {
    const ligne = document.createElement('div');
    ligne.className = 'admin-row';
    ligne.innerHTML = '<span class="name">' + esc(a.nom) + '</span>';
    const btnEditer = document.createElement('button');
    btnEditer.className = 'btn btn-tiny';
    btnEditer.textContent = t('admin.edit');
    btnEditer.addEventListener('click', () => ouvrirModaleAmphore(a));
    const btnSuppr = document.createElement('button');
    btnSuppr.className = 'btn btn-tiny';
    btnSuppr.textContent = '🗑';
    btnSuppr.addEventListener('click', async () => {
      if (!confirm(t('admin.delete_global_amphore', { nom: a.nom }))) return;
      try { await api('api/amphores/' + a.id, { method: 'DELETE' }); chargerAmphoresAdmin(); chargerAmphores(); }
      catch (e) { toast(e.message); }
    });
    ligne.appendChild(btnEditer);
    ligne.appendChild(btnSuppr);
    liste.appendChild(ligne);
  }
}

// ============================ Bindings ============================
function lierEvenements() {
  // Login
  $('form-login').addEventListener('submit', faireLogin);
  $('form-register').addEventListener('submit', faireRegister);
  document.querySelectorAll('#login-tabs .login-tab').forEach((o) =>
    o.addEventListener('click', () => basculerOngletLogin(o.dataset.tab)));
  $('btn-login-oidc').addEventListener('click', () => { location.href = 'api/oidc/start'; });

  // Sidebar
  $('btn-new-conv').addEventListener('click', nouvelleConversation);
  $('btn-ephemeral').addEventListener('click', basculerModeEphemere);
  $('form-password').addEventListener('submit', changerMotDePasse);

  // Mobile menu
  if ($('btn-mobile-menu')) {
    $('btn-mobile-menu').addEventListener('click', () => {
      $('sidebar').classList.toggle('open');
      $('sidebar-overlay').classList.toggle('active');
    });
  }
  $('sidebar-overlay').addEventListener('click', () => {
    $('sidebar').classList.remove('open');
    $('sidebar-overlay').classList.remove('active');
  });

  // Thème
  $('opt-light').addEventListener('click', () => changerTheme('light'));
  $('opt-dark').addEventListener('click', () => changerTheme('dark'));

  // Amphores
  $('btn-amphore-create').addEventListener('click', () => ouvrirModaleAmphore(null, false));
  $('btn-amphore-edit').addEventListener('click', () => {
    const a = AMPHORES.find((x) => x.id === amphoreId);
    if (a) ouvrirModaleAmphore(a, false);
  });
  $('btn-amphore-delete').addEventListener('click', supprimerAmphore);
  $('select-amphore').addEventListener('change', (e) => {
    amphoreId = e.target.value;
    majBoutonSupprAmphore();
    if (USER && conversationId) {
      api('api/conversations/' + conversationId, { method: 'PUT', body: { amphore_id: amphoreId } }).catch(() => {});
    }
  });
  $('form-amphore').addEventListener('submit', creerAmphore);
  $('btn-reasoning').addEventListener('click', (e) => {
    e.stopPropagation();
    if (reasoningNiveaux.length === 0) return;
    $('reasoning-menu').classList.toggle('hidden');
    majMenuRais();
  });
  $('reasoning-menu').addEventListener('click', (e) => {
    const item = e.target.closest('.menu-item');
    if (!item) return;
    reasoningNiveau = item.dataset.level;
    $('reasoning-menu').classList.add('hidden');
    majMenuRais();
    const labels = labelsRaisonnement();
    $('reasoning-label').textContent = labels[reasoningNiveau] || reasoningNiveau;
  });
  document.addEventListener('click', (e) => {
    const menuRais = $('reasoning-menu');
    if (!menuRais.contains(e.target) && e.target !== $('btn-reasoning')) {
      menuRais.classList.add('hidden');
    }
    const menuUser = $('user-menu');
    if (!menuUser.contains(e.target) && e.target !== $('user-info-menu')) {
      menuUser.classList.add('hidden');
    }
  });

  $('user-info-menu').addEventListener('click', (e) => {
    e.stopPropagation();
    $('user-menu').classList.toggle('hidden');
  });

  // Chat
  $('btn-send').addEventListener('click', envoyer);
  const ta = $('composer-input');
  ta.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); envoyer(); }
  });
  ta.addEventListener('input', autoResize);
  // Échap : stop de la génération en cours (même que le bouton ✘).
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && enCours) arreterRequete();
  });

  // Fichier
  $('btn-clip').addEventListener('click', choisirFichier);
  $('btn-file-remove').addEventListener('click', () => { fichierJoint = null; masquerFichier(); });

  // Dictée vocale
  $('btn-dictation').addEventListener('click', basculerDictee);

  // SSH : bascule de mode du composer + gestion de la clé dans le profil
  $('btn-ssh-mode').addEventListener('click', toggleSshMode);
  $('form-ssh').addEventListener('submit', registerSshKey);
  $('btn-ssh-delete').addEventListener('click', deleteSshKey);
  $('form-ssh-unlock').addEventListener('submit', submitSshUnlock);
  document.querySelectorAll('#ssh-unlock-tabs .login-tab').forEach((o) =>
    o.addEventListener('click', () => basculerOngletSshUnlock(o.dataset.tab)));

  // Modales
  document.querySelectorAll('[data-close]').forEach((b) =>
    b.addEventListener('click', () => fermerModale(b.dataset.close)));

  // Partage (lecture seule)
  $('btn-share-generate').addEventListener('click', partagerConversation);
  $('btn-share-copy').addEventListener('click', copierLienPartage);
  $('btn-share-revoke').addEventListener('click', revoquerPartage);

  // Admin
  $('form-user-create').addEventListener('submit', creerUser);
  $('btn-amphore-global-create').addEventListener('click', () => ouvrirModaleAmphore(null, true));
  document.querySelectorAll('.admin-tab').forEach((o) =>
    o.addEventListener('click', () => {
      document.querySelectorAll('.admin-tab').forEach((x) => x.classList.toggle('active', x === o));
      $('admin-panel-users').classList.toggle('hidden', o.dataset.adminTab !== 'users');
      $('admin-panel-amphores').classList.toggle('hidden', o.dataset.adminTab !== 'amphores');
      if (o.dataset.adminTab === 'users') chargerUsers();
      if (o.dataset.adminTab === 'amphores') chargerAmphoresAdmin();
    }));

  // Langue : valeur initiale + changement → setLocale (mémorise, re-traduit
  // le statique, émet hermes:langchange pour le contenu dynamique).
  const selectLangue = $('select-langue');
  selectLangue.value = HermesI18n.locale;
  selectLangue.addEventListener('change', () => HermesI18n.setLocale(selectLangue.value));

  document.addEventListener('hermes:langchange', () => {
    // Contenu dynamique (re-rendu avec la nouvelle locale).
    rendreUser();
    mettreAJourIndicateurEphemere();
    if (CONFIG.amphores_mode === 'user' || CONFIG.amphores_mode === 'all') {
      rendreSelectAmphore();
      majBoutonSupprAmphore();
    }
    rendreConvListe();
    majMenuRais();
    updateLlmStatus(llmStatusUp); // infobulle "Statut : ●" dans la nouvelle locale
    basculerBoutonArret(enCours);
    const btnDict = $('btn-dictation');
    etatDictee(btnDict.classList.contains('transcribing') ? 'transcribing'
      : btnDict.classList.contains('recording') ? 'recording' : 'idle');
    // État vide du chat (re-rendu dynamiquement, sans data-i18n).
    const vide = $('conv-empty');
    if (vide) vide.querySelector('p').textContent = t('chat.empty');
    // Écran de connexion : sous-titre (le reste est traduit par le runtime).
    if (!$('login-screen').classList.contains('hidden')) {
      $('login-subtitle').textContent = (CONFIG.auth_mode === 'userpass' && CONFIG.register_enabled)
        ? t('login.register_subtitle') : t('login.login_subtitle');
    }
    // Modales ouvertes.
    if (!$('modal-admin').classList.contains('hidden')) {
      chargerUsers();
      chargerAmphoresAdmin();
    }
    if (!$('modal-config').classList.contains('hidden') && configData) {
      rendreConfigUnifiee();
    }
    // Modale amphore ouverte : titre dynamique (nouvelle / édition).
    if (!$('modal-amphore').classList.contains('hidden')) {
      $('modal-amphore-title').textContent = titreModaleAmphore();
    }
  });
}

function autoResize() {
  const ta = $('composer-input');
  ta.style.height = 'auto';
  ta.style.height = Math.min(ta.scrollHeight, 200) + 'px';
}

// ============================ Config système ============================
let configData = null;
let configOngletActif = null;

function ouvrirModaleConfig() {
  configData = null;
  configOngletActif = null;
  $('config-panel').innerHTML = '<em>' + t('config.loading') + '</em>';
  ouvrirModale('config');
  chargerConfig();
}

async function chargerConfig() {
  try {
    configData = await api('api/admin/config');
    rendreConfigUnifiee();
  } catch (e) {
    $('config-panel').innerHTML = '<span style="color:var(--erreur)">' + t('config.load_error') + '</span>';
  }
}

function rendreConfigUnifiee() {
  const cont = $('config-panel');
  cont.innerHTML = '';
  const sections = Object.keys(configData);
  sections.forEach((sec) => {
    const titre = document.createElement('h3');
    titre.className = 'config-section-title';
    titre.textContent = sec;
    cont.appendChild(titre);
    const data = configData[sec];
    if (typeof data !== 'object' || data === null || Array.isArray(data)) {
      const p = document.createElement('p');
      p.className = 'modal-info';
      p.textContent = t('config.unstructured_section');
      cont.appendChild(p);
      return;
    }
    const form = document.createElement('div');
    form.className = 'config-form';
    for (const [cle, valeur] of Object.entries(data)) {
      if (cle.endsWith('_options')) continue;
      const groupe = document.createElement('div');
      groupe.className = 'config-group';
      const label = document.createElement('label');
      label.textContent = cle;
      groupe.appendChild(label);
      if (typeof valeur === 'boolean' || valeur === 'true' || valeur === 'false') {
        const radioGroupe = document.createElement('div');
        radioGroupe.className = 'config-radio';
        const vrai = document.createElement('input');
        vrai.type = 'radio';
        vrai.name = 'config-' + sec + '-' + cle;
        vrai.value = 'true';
        vrai.id = 'config-' + sec + '-' + cle + '-vrai';
        vrai.checked = valeur === true || valeur === 'true';
        const lblVrai = document.createElement('span');
        lblVrai.textContent = t('config.yes');
        const faux = document.createElement('input');
        faux.type = 'radio';
        faux.name = 'config-' + sec + '-' + cle;
        faux.value = 'false';
        faux.id = 'config-' + sec + '-' + cle + '-faux';
        faux.checked = valeur === false || valeur === 'false';
        const lblFaux = document.createElement('span');
        lblFaux.textContent = t('config.no');
        radioGroupe.appendChild(vrai);
        radioGroupe.appendChild(lblVrai);
        radioGroupe.appendChild(faux);
        radioGroupe.appendChild(lblFaux);
        groupe.appendChild(radioGroupe);
      } else if (cle.endsWith('_options')) {
        // Skip options metadata
      } else {
        // Listes déroulantes : métadonnées `*_options` du config si
        // présentes, sinon valeurs intégrées des enums connues.
        const options = (Array.isArray(data[cle + '_options']) && data[cle + '_options'].length > 0)
          ? data[cle + '_options']
          : ENUMS_CONFIG[sec + '.' + cle];
        const specNombre = NUMERIC_CONFIG[sec + '.' + cle];
        if (Array.isArray(options)) {
          const select = document.createElement('select');
          select.id = 'config-' + sec + '-' + cle;
          options.forEach(opt => {
            const optionEl = document.createElement('option');
            optionEl.value = opt;
            optionEl.textContent = opt === '' ? t('config.empty') : opt;
            optionEl.selected = String(opt) === String(valeur);
            select.appendChild(optionEl);
          });
          groupe.appendChild(select);
        } else if (cle === 'motifs_blocage_lecture') {
          // Liste de motifs PCRE (une par ligne) : textarea dédiée.
          const area = document.createElement('textarea');
          area.rows = 5;
          area.id = 'config-' + sec + '-' + cle;
          area.value = (Array.isArray(valeur) ? valeur : []).join('\n');
          groupe.appendChild(area);
        } else if (Array.isArray(valeur)) {
          const select = document.createElement('select');
          select.multiple = true;
          select.size = Math.min(valeur.length, 5);
          select.id = 'config-' + sec + '-' + cle;
          select.dataset.original = JSON.stringify(valeur);
          valeur.forEach(v => {
            const opt = document.createElement('option');
            opt.value = v;
            opt.textContent = v;
            opt.selected = true;
            select.appendChild(opt);
          });
          groupe.appendChild(select);
        } else if (typeof valeur === 'number'
          || (specNombre !== undefined && (valeur === '' || /^\d+(\.\d+)?$/.test(String(valeur))))) {
          const inp = document.createElement('input');
          inp.type = 'number';
          if (specNombre) {
            if (specNombre.step !== undefined) inp.step = String(specNombre.step);
            if (specNombre.min !== undefined) inp.min = String(specNombre.min);
            if (specNombre.max !== undefined) inp.max = String(specNombre.max);
          }
          inp.value = valeur;
          inp.id = 'config-' + sec + '-' + cle;
          groupe.appendChild(inp);
        } else {
          const inp = document.createElement('input');
          inp.type = 'text';
          inp.value = valeur;
          inp.id = 'config-' + sec + '-' + cle;
          if (cle.endsWith('_secret') || cle === 'api_key') inp.type = 'password';
          groupe.appendChild(inp);
        }
      }
      form.appendChild(groupe);
    }
    cont.appendChild(form);
  });
}

$('btn-config-save').addEventListener('click', async () => {
  const btn = $('btn-config-save');
  btn.disabled = true;
  btn.textContent = t('config.saving');
  try {
    const nouvelleConfig = JSON.parse(JSON.stringify(configData));
    for (const section of Object.keys(nouvelleConfig)) {
      const data = nouvelleConfig[section];
      if (typeof data !== 'object' || data === null || Array.isArray(data)) continue;
      for (const cle of Object.keys(data)) {
        if (cle.endsWith('_options')) continue;
        // Gestion Booleens
        const radio = document.querySelector(
          'input[type="radio"][name="config-' + section + '-' + cle + '"]:checked'
        );
        if (radio) {
          nouvelleConfig[section][cle] = radio.value === 'true';
          continue;
        }
        const el = $('config-' + section + '-' + cle);
        if (!el) continue;
        if (el.tagName === 'SELECT') {
          if (el.multiple) {
            nouvelleConfig[section][cle] = Array.from(el.selectedOptions).map(o => o.value);
          } else {
            nouvelleConfig[section][cle] = el.value;
          }
        } else if (el.tagName === 'TEXTAREA') {
          // Motifs PCRE : une entrée par ligne → tableau.
          nouvelleConfig[section][cle] = el.value
            .split('\n')
            .map((l) => l.trim())
            .filter((l) => l !== '');
        } else {
          const val = el.value;
          // Champ nombre vide : on sauvegarde '' (défauts gérés côté PHP
          // par getint/getfloat), pas 0.
          nouvelleConfig[section][cle] = el.type === 'number' ? (val === '' ? '' : parseFloat(val)) : val;
        }
      }
    }
    await api('api/admin/config', { method: 'POST', body: { config: nouvelleConfig } });
    toast(t('toast.config_saved'));
    fermerModale('config');
  } catch (e) {
    toast(t('toast.config_error', { msg: e.message }));
  }
  btn.disabled = false;
  btn.textContent = t('config.save');
});

// ============================ Démarrage ============================
// L'app démarre une fois le dictionnaire de la locale courante chargé
// (fr : statique, immédiat ; en/ru : injecté dynamiquement dans <head>).
// Le DOM est prêt ici (hermes.js est chargé en fin de <body>).
function demarrer() {
  lierEvenements();
  init();
}
HermesI18n.ready(demarrer);
(function attendreDict() {
  if (HermesI18n.dictionnaireCharge()) {
    HermesI18n.marquerPret();
    return;
  }
  setTimeout(attendreDict, 10);
})();
