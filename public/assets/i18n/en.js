'use strict';

/* Hermes (PHP) — English dictionary (loaded dynamically when locale = en).
   Flat keys, English namespaces. Values = displayed strings. */

window.HERMES_I18N.en = {
  // --- Login screen ---
  'login.tab_login': 'Log in',
  'login.tab_register': 'Create an account',
  'login.identifier': 'Username',
  'login.password': 'Password',
  'login.signin': 'Log in',
  'login.oidc': 'Log in with OIDC',
  'login.username': 'Username',
  'login.password_min': 'Password (min. 6 characters)',
  'login.create_account': 'Create account',
  'login.or': 'or',
  'login.register_subtitle': 'Log in or create an account to continue.',
  'login.login_subtitle': 'Log in to continue.',
  'login.config_error': 'Unable to load the configuration: {msg}',

  // --- Sidebar ---
  'sidebar.new_saved': 'New saved conversation',
  'sidebar.new_btn': 'New',
  'sidebar.ephemeral': 'Ephemeral conversation (not saved)',
  'sidebar.amphores': 'Amphoras',
  'sidebar.amphores_info': "Amphoras are custom contexts (system prompt) that change the AI's behavior. 🌐 = global (shared) · 👤 = personal (only visible to you).",
  'sidebar.amphore_edit': 'Edit the amphora',
  'sidebar.amphore_delete': 'Delete the selected amphora',
  'sidebar.amphore_create': 'Create an amphora',
  'sidebar.conversations': 'Conversations',
  'sidebar.leave_ephemeral': 'Leave ephemeral mode',

  // --- Header ---
  'header.menu': 'Menu',

  // --- Chat ---
  'chat.ephemeral_banner': 'Ephemeral mode — this conversation is not saved',
  'chat.empty': 'Ask your question to get started.',
  'chat.file_remove': 'Remove the file',
  'chat.clip': 'Attach a file',
  'chat.placeholder': 'Ask your question...',
  'chat.reasoning': 'Reasoning level',
  'chat.dictation': 'Voice dictation',
  'chat.send': 'Send',
  'chat.stop': 'Stop generation (Esc)',
  'chat.file_preparing': 'Preparing the file...',
  'chat.file_upload': 'Sending the file: {actuel}/{total} chunks',
  'chat.file_processing': 'Processing the file...',
  'chat.done': 'done',
  'chat.tts_generate': 'Generate TTS',
  'chat.tts_listen': 'Listen',
  'chat.tts_regenerate': 'Regenerate TTS',
  'chat.download_image': 'Download the image',
  'chat.download': 'Download',
  'chat.you': 'You',
  'chat.dictation_stop': 'Stop dictation',
  'chat.dictation_transcribing': 'Transcribing…',

  // --- Conversation list ---
  'conv.new': 'New conversation',
  'conv.rename': 'Rename',
  'conv.rename_prompt': 'New name for this conversation:',
  'conv.delete': 'Delete',
  'conv.delete_confirm': 'Delete this conversation?',

  // --- User menu ---
  'menu.profile': 'Profile',
  'menu.config': 'System config',
  'menu.admin': 'Administration',
  'menu.logout': 'Log out',
  'menu.anonymous': 'Anonymous',

  // --- Reasoning levels ---
  'reasoning.none': 'None',
  'raisonnement.minimal': 'Minimal',
  'reasoning.low': 'Low',
  'reasoning.medium': 'Medium',
  'reasoning.high': 'High',
  'reasoning.very_high': 'Very high',
  'reasoning.user': 'User',
  'reasoning.default': 'Default',

  // --- Amphora modal ---
  'amphore.new': 'New amphora',
  'amphore.name': 'Name',
  'amphore.description': 'Description',
  'amphore.prompt': 'System prompt',
  'amphore.cancel': 'Cancel',
  'amphore.save': 'Save',
  'amphore.none': 'None (default prompt)',
  'amphore.global': '(global)',
  'amphore.delete_confirm': 'Delete this amphora?',

  // --- Profile modal ---
  'profile.title': 'Profile',
  'profil.theme': 'Theme',
  'profile.light': 'Light',
  'profile.dark': 'Dark',
  'profile.current_password': 'Current password',
  'profile.new_password': 'New password',
  'profile.change_password': 'Change password',

  // --- Config modal ---
  'config.title': 'System config',
  'config.cancel': 'Cancel',
  'config.save': 'Save',
  'config.loading': 'Loading…',
  'config.load_error': 'Config load error.',
  'config.unstructured_section': 'Unstructured section.',
  'config.yes': 'Yes',
  'config.no': 'No',
  'config.empty': '— empty —',
  'config.saving': 'Saving…',

  // --- Administration modal ---
  'admin.title': 'Administration',
  'admin.accounts': 'Accounts',
  'admin.global_amphores': 'Global amphoras',
  'admin.username_ph': 'Username',
  'admin.password_ph': 'Password',
  'admin.create': 'Create',
  'admin.admin_status': 'Admin status',
  'admin.badge_admin': 'admin',
  'admin.opt_user': 'user',
  'admin.opt_admin': 'admin',
  'admin.active': 'active',
  'admin.disabled': 'disabled',
  'admin.inactive': 'inactive',
  'admin.reset_password': 'Reset pass',
  'admin.new_password': 'New password for {user}:',
  'admin.no_global_amphores': 'No global amphora.',
  'admin.edit': 'Edit',
  'admin.delete_global_amphore': 'Delete the global amphora « {nom} »?',
  'admin.manage_amphores': 'Manage global amphoras (create / edit / delete).',
  'admin.new_global_amphore': 'New global amphora',

  // --- Toasts ---
  'toast.theme_error': 'Error saving the theme',
  'toast.account_created': 'Account created, you can log in.',
  'toast.conv_error': 'Unable to load the conversation: {msg}',
  'toast.no_conversation': 'No conversation.',
  'toast.amphore_saved': 'Amphora saved.',
  'toast.amphore_deleted': 'Amphora deleted.',
  'toast.tts_error': 'TTS error: {msg}',
  'toast.tts_in_progress': 'Speech synthesis in progress…',
  'toast.dictation_too_short': 'Recording too short.',
  'toast.micro_error': 'Unable to access the microphone: {msg}',
  'toast.no_text': 'No text detected in the recording.',
  'toast.dictation_error': 'Dictation: {msg}',
  'toast.password_changed': 'Password changed.',
  'toast.password_reset': 'Password reset.',
  'toast.config_saved': 'Config saved.',
  'toast.config_error': 'Save error: {msg}',
  'toast.http_error': 'HTTP error {code}',

  // --- Language selector ---
  'lang.aria': 'Language',
};
