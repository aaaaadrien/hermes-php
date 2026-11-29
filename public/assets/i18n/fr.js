'use strict';

/* Hermes (PHP) — Dictionnaire français (locale de repli, chargé statiquement).
   Clés plates, namespaces en anglais. Valeurs = textes affichés. */

window.HERMES_I18N.fr = {
  // --- Écran de connexion ---
  'login.tab_login': 'Connexion',
  'login.tab_register': 'Créer un compte',
  'login.identifier': 'Identifiant',
  'login.password': 'Mot de passe',
  'login.signin': 'Se connecter',
  'login.oidc': 'Se connecter avec OIDC',
  'login.username': "Nom d'utilisateur",
  'login.password_min': 'Mot de passe (6 caractères min.)',
  'login.create_account': 'Créer le compte',
  'login.or': 'ou',
  'login.register_subtitle': 'Connectez-vous ou créez un compte pour continuer.',
  'login.login_subtitle': 'Connectez-vous pour continuer.',
  'login.config_error': 'Impossible de charger la configuration : {msg}',

  // --- Barre latérale ---
  'sidebar.new_saved': 'Nouvelle conversation sauvegardée',
  'sidebar.new_btn': 'Nouveau',
  'sidebar.ephemeral': 'Conversation éphémère (non sauvegardée)',
  'sidebar.amphores': 'Amphores',
  'sidebar.amphores_info': "Les amphores sont des contextes personnalisés (prompt système) qui changent le comportement de l'IA. 🌐 = globale (partagée) · 👤 = perso (uniquement visible par vous).",
  'sidebar.amphore_edit': "Éditer l'amphore",
  'sidebar.amphore_delete': 'Supprimer l\'amphore sélectionnée',
  'sidebar.amphore_create': 'Créer une amphore',
  'sidebar.conversations': 'Conversations',
  'sidebar.leave_ephemeral': 'Quitter le mode éphémère',

  // --- En-tête ---
  'header.menu': 'Menu',

  // --- Chat ---
  'chat.ephemeral_banner': "Mode éphémère — cette conversation n'est pas sauvegardée",
  'chat.empty': 'Posez votre question pour commencer.',
  'chat.file_remove': 'Retirer le fichier',
  'chat.clip': 'Joindre un fichier',
  'chat.placeholder': 'Posez votre question...',
  'chat.reasoning': 'Niveau de raisonnement',
  'chat.dictation': 'Dictée vocale',
  'chat.send': 'Envoyer',
  'chat.stop': 'Arrêter la génération (Échap)',
  'chat.file_preparing': 'Préparation du fichier...',
  'chat.file_upload': 'Envoi du fichier : {actuel}/{total} chunks',
  'chat.file_processing': 'Traitement du fichier...',
  'chat.done': 'terminé',
  'chat.tts_generate': 'Générer le TTS',
  'chat.tts_listen': 'Écouter',
  'chat.tts_regenerate': 'Régénérer le TTS',
  'chat.download_image': "Télécharger l'image",
  'chat.download': 'Télécharger',
  'chat.you': 'Vous',
  'chat.dictation_stop': 'Arrêter la dictée',
  'chat.dictation_transcribing': 'Transcription en cours…',

  // --- Liste des conversations ---
  'conv.new': 'Nouvelle conversation',
  'conv.rename': 'Renommer',
  'conv.rename_prompt': 'Nouveau nom pour cette conversation :',
  'conv.delete': 'Supprimer',
  'conv.delete_confirm': 'Supprimer cette conversation ?',

  // --- Menu utilisateur ---
  'menu.profile': 'Profil',
  'menu.config': 'Config système',
  'menu.admin': 'Administration',
  'menu.logout': 'Déconnexion',
  'menu.anonymous': 'Anonyme',

  // --- Niveaux de raisonnement ---
  'reasoning.none': 'Aucun',
  'raisonnement.minimal': 'Minimal',
  'reasoning.low': 'Faible',
  'reasoning.medium': 'Moyen',
  'reasoning.high': 'Élevé',
  'reasoning.very_high': 'Très élevé',
  'reasoning.user': 'Utilisateur',
  'reasoning.default': 'Par défaut',

  // --- Modale amphore ---
  'amphore.new': 'Nouvelle amphore',
  'amphore.name': 'Nom',
  'amphore.description': 'Description',
  'amphore.prompt': 'Prompt système',
  'amphore.cancel': 'Annuler',
  'amphore.save': 'Enregistrer',
  'amphore.none': 'Aucun (prompt par défaut)',
  'amphore.global': '(globale)',
  'amphore.delete_confirm': 'Supprimer cette amphore ?',

  // --- Modale profil ---
  'profile.title': 'Profil',
  'profil.theme': 'Thème',
  'profile.light': 'Clair',
  'profile.dark': 'Sombre',
  'profile.current_password': 'Mot de passe actuel',
  'profile.new_password': 'Nouveau mot de passe',
  'profile.change_password': 'Changer le mot de passe',

  // --- Modale config ---
  'config.title': 'Config système',
  'config.cancel': 'Annuler',
  'config.save': 'Sauvegarder',
  'config.loading': 'Chargement…',
  'config.load_error': 'Erreur chargement config.',
  'config.unstructured_section': 'Section non structurée.',
  'config.yes': 'Oui',
  'config.no': 'Non',
  'config.empty': '— vide —',
  'config.saving': 'Sauvegarde…',

  // --- Modale administration ---
  'admin.title': 'Administration',
  'admin.accounts': 'Comptes',
  'admin.global_amphores': 'Amphores globales',
  'admin.username_ph': "Nom d'utilisateur",
  'admin.password_ph': 'Mot de passe',
  'admin.create': 'Créer',
  'admin.admin_status': 'Statut admin',
  'admin.badge_admin': 'admin',
  'admin.opt_user': 'user',
  'admin.opt_admin': 'admin',
  'admin.active': 'actif',
  'admin.disabled': 'désactivé',
  'admin.inactive': 'inactif',
  'admin.reset_password': 'Réinitialiser MD',
  'admin.new_password': 'Nouveau mot de passe pour {user} :',
  'admin.no_global_amphores': 'Aucune amphore globale.',
  'admin.edit': 'Éditer',
  'admin.delete_global_amphore': 'Supprimer l\'amphore globale « {nom} » ?',
  'admin.manage_amphores': 'Gérez les amphores globales (créer / modifier / supprimer).',
  'admin.new_global_amphore': 'Nouvelle amphore globale',

  // --- Toasts ---
  'toast.theme_error': 'Erreur lors de la sauvegarde du thème',
  'toast.account_created': 'Compte créé, vous pouvez vous connecter.',
  'toast.conv_error': 'Impossible de charger la conversation : {msg}',
  'toast.no_conversation': 'Aucune conversation.',
  'toast.amphore_saved': 'Amphore enregistrée.',
  'toast.amphore_deleted': 'Amphore supprimée.',
  'toast.tts_error': 'Erreur TTS : {msg}',
  'toast.tts_in_progress': 'Synthèse vocale en cours…',
  'toast.dictation_too_short': 'Enregistrement trop court.',
  'toast.micro_error': "Impossible d'accéder au micro : {msg}",
  'toast.no_text': "Aucun texte détecté dans l'enregistrement.",
  'toast.dictation_error': 'Dictée : {msg}',
  'toast.password_changed': 'Mot de passe modifié.',
  'toast.password_reset': 'Mot de passe réinitialisé.',
  'toast.config_saved': 'Config sauvegardée.',
  'toast.config_error': 'Erreur sauvegarde : {msg}',
  'toast.http_error': 'Erreur HTTP {code}',

  // --- Sélecteur de langue ---
  'lang.aria': 'Langue',
};
