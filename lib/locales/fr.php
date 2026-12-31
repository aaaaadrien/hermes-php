<?php
/**
 * Dictionnaire de langue — français (fr)
 * ======================================
 * Locale de référence de l'application. Les clés sont plates et
 * namespacées par domaine (api.*, auth.*, chat.*...). Les valeurs sont
 * les chaînes exactes d'origine ; les variables d'interpolation sont
 * notées {nom}.
 */

return [
    // ------------------------------------------------------------------
    // Amphores
    // ------------------------------------------------------------------
    'amphore.required_fields' => 'Le nom et le prompt système sont obligatoires.',
    'amphore.global_admin_only' => 'Seul un administrateur peut modifier une amphore globale.',
    'amphore.global_updated' => 'Amphore globale mise à jour.',
    'amphore.global_delete_admin_only' => 'Seul un administrateur peut supprimer une amphore globale.',
    'amphore.global_deleted' => 'Amphore globale supprimée.',
    'amphore.not_found' => 'Amphore introuvable.',
    'amphore.updated' => 'Amphore mise à jour.',
    'amphore.deleted' => 'Amphore supprimée.',

    // ------------------------------------------------------------------
    // API (routes génériques)
    // ------------------------------------------------------------------
    'api.forbidden' => 'Accès refusé.',
    'api.admin_only' => 'Réservé aux administrateurs.',
    'api.no_data' => 'Aucune donnée à mettre à jour.',
    'api.auth_required' => 'Authentification requise.',
    'api.invalid_request_id' => 'Identifiant de requête invalide.',
    'api.missing_request_id' => 'Identifiant de requête manquant.',
    'api.not_authenticated' => 'Non authentifié.',
    'api.unknown_route' => 'Route inconnue : {methode} {path}',
    'api.too_many_attempts' => 'Trop de tentatives, veuillez réessayer plus tard.',

    // ------------------------------------------------------------------
    // Authentification
    // ------------------------------------------------------------------
    'auth.admin_updated' => 'Statut administrateur mis à jour.',
    'auth.account_activated' => 'Compte activé.',
    'auth.account_created' => 'Compte « {username} » créé avec succès.',
    'auth.account_deactivated' => 'Compte désactivé.',
    'auth.account_exists' => 'Le compte « {username} » existe déjà.',
    'auth.account_not_found' => 'Compte introuvable.',
    'auth.registration_disabled' => 'La création de compte est désactivée.',
    'auth.cannot_deactivate_last_admin' => 'Impossible de désactiver ce compte : il doit rester au moins un administrateur actif.',
    'auth.cannot_deactivate_own_account' => 'Vous ne pouvez pas désactiver votre propre compte.',
    'auth.invalid_credentials' => 'Identifiants invalides.',
    'auth.username_password_required' => "Nom d'utilisateur et mot de passe obligatoires.",
    'auth.wrong_current_password' => 'Mot de passe actuel incorrect.',
    'auth.password_changed' => 'Mot de passe modifié avec succès.',
    'auth.password_changed_corrupt_hash' => "Mot de passe modifié avec succès. (L'ancien hash était corrompu.)",
    'auth.new_password_too_short' => 'Le nouveau mot de passe doit faire au moins 6 caractères.',
    'auth.password_reset' => 'Mot de passe réinitialisé avec succès.',
    'auth.password_too_short' => 'Le mot de passe doit faire au moins 6 caractères.',
    'auth.sso_password_change_not_allowed' => 'Ce compte est géré via SSO (OIDC) : le mot de passe ne peut pas être changé ici.',
    'auth.sso_password_reset_not_allowed' => 'Ce compte est géré via SSO (OIDC) : son mot de passe ne peut pas être réinitialisé ici.',

    // ------------------------------------------------------------------
    // Catalogue des outils (descriptions envoyées au LLM)
    // ------------------------------------------------------------------
    'cat.generateFile.desc' => 'Génère un fichier téléchargeable (txt, md, csv, pdf, docx, odt, xlsx, ods, pptx, odp, svg) à partir d\'un contenu textuel. Utilise cet outil dès que l\'utilisateur veut un fichier qu\'il pourra télécharger (exporter, sauvegarder, télécharger, créer un fichier), y compris pour du markdown (md) ou du texte simple : le fichier est alors mis à disposition au téléchargement. Les formats ODF sont les équivalents ouverts des formats Office : odt = docx (document), ods = xlsx (tableur), odp = pptx (présentation) — utilise-les quand l\'utilisateur demande explicitement un fichier ODF / LibreOffice / OpenOffice. Pour une présentation (pptx ou odp), écris le contenu en markdown : le premier titre « # » devient la diapositive de titre, chaque « ## » ou « ### » ouvre une nouvelle diapositive, les listes (- ou 1.) deviennent des puces, et les tableaux en pipes (| a | b |) deviennent des tableaux. Pour un dessin vectoriel (svg), écris le balisage SVG brut (racine <svg …>) directement dans le contenu, sans markdown : logos, icônes, schémas, illustrations. Ne te contente jamais d\'afficher le contenu dans la réponse ni de demander à l\'utilisateur de le copier-coller quand un fichier est attendu.',
    'cat.generateFile.param.content' => 'Contenu complet à mettre dans le fichier (texte brut ou markdown).',
    'cat.generateFile.param.fileName' => 'Nom du fichier sans extension (ex : rapport_meteo, synthese_2024).',
    'cat.generateFile.param.format' => 'Format du fichier à générer.',
    'cat.generateImage.desc' => 'Génère une image à partir d\'une description textuelle (prompt) via un serveur stablediffusion.cpp local. Utilise cet outil quand l\'utilisateur demande de créer, dessiner, générer ou illustrer une image.',
    'cat.generateImage.param.negativePrompt' => 'Éléments à éviter dans l\'image générée (optionnel).',
    'cat.generateImage.param.prompt' => 'Description détaillée de l\'image à générer (en anglais de préférence pour de meilleurs résultats).',
    'cat.generateImage.param.size' => 'Dimensions de l\'image au format LARGEURxHAUTEUR (ex : 512x512). Optionnel, valeur par défaut définie dans la config.',
    'cat.ssh_exec.desc' => 'Exécute une commande shell sur un serveur distant via SSH (avec la clé personnelle de l\'utilisateur). En mode lecture seule, les commandes de modification sont bloquées par un garde-fou. Utilise cet outil pour inspecter ou administrer un serveur distant quand l\'utilisateur le demande.',
    'cat.ssh_exec.param.command' => 'Commande shell à exécuter sur le serveur distant (obligatoire).',
    'cat.ssh_exec.param.host' => 'Nom d\'hôte ou adresse IP du serveur distant (obligatoire).',
    'cat.ssh_exec.param.port' => 'Port SSH du serveur (optionnel, défaut : 22).',
    'cat.ssh_exec.param.user' => 'Utilisateur SSH (optionnel, défaut : utilisateur par défaut de la configuration).',
    'cat.ssh_read_file.desc' => 'Lit un fichier sur un serveur distant via SSH et retourne les lignes demandées avec numéros (plage start_line/end_line, 2000 lignes par défaut, 20000 maximum). Toujours autorisé.',
    'cat.ssh_read_file.param.end_line' => 'Dernière ligne à lire (défaut : start_line + 1999).',
    'cat.ssh_read_file.param.host' => 'Nom d\'hôte ou adresse IP du serveur distant (obligatoire).',
    'cat.ssh_read_file.param.path' => 'Chemin absolu du fichier à lire sur le serveur distant (obligatoire).',
    'cat.ssh_read_file.param.port' => 'Port SSH du serveur (optionnel, défaut : 22).',
    'cat.ssh_read_file.param.start_line' => 'Première ligne à lire (défaut : 1).',
    'cat.ssh_read_file.param.user' => 'Utilisateur SSH (optionnel, défaut : utilisateur par défaut de la configuration).',
    'cat.ssh_write_file.desc' => 'Écrit (ou ajoute) du contenu dans un fichier sur un serveur distant via SSH. Disponible uniquement en mode lecture/écriture ; en mode lecture seule, il refuse et décrit la modification au lieu de l\'exécuter.',
    'cat.ssh_write_file.param.append' => 'true = ajouter à la fin du fichier ; false (défaut) = remplacer tout le contenu.',
    'cat.ssh_write_file.param.content' => 'Contenu à écrire dans le fichier (obligatoire).',
    'cat.ssh_write_file.param.host' => 'Nom d\'hôte ou adresse IP du serveur distant (obligatoire).',
    'cat.ssh_write_file.param.path' => 'Chemin absolu du fichier à écrire sur le serveur distant (obligatoire).',
    'cat.ssh_write_file.param.port' => 'Port SSH du serveur (optionnel, défaut : 22).',
    'cat.ssh_write_file.param.user' => 'Utilisateur SSH (optionnel, défaut : utilisateur par défaut de la configuration).',
    'cat.toolCurrency.desc' => 'Convertit un montant d\'une devise vers une autre avec les taux en temps réel.',
    'cat.toolCurrency.param.amount' => 'Valeur à convertir (ex : 100).',
    'cat.toolCurrency.param.fromCurrency' => 'Code ISO 4217 source (ex : EUR).',
    'cat.toolCurrency.param.toCurrency' => 'Code ISO 4217 cible  (ex : USD).',
    'cat.toolDateTime.desc' => 'Retourne la date et l\'heure actuelles (horloge locale du serveur).',
    'cat.toolDuckDuckGo.desc' => 'Effectue une recherche web via DuckDuckGo et retourne les N premiers résultats (titre, URL, extrait). Utilise cet outil pour répondre à des questions nécessitant des informations récentes ou factuelles.',
    'cat.toolDuckDuckGo.param.numResults' => 'Nombre de résultats à retourner (défaut 5, max 10).',
    'cat.toolDuckDuckGo.param.query' => 'La requête de recherche en langage naturel.',
    'cat.toolFetchPage.desc' => 'Télécharge et extrait le texte principal d\'une page web à partir de son URL. Utile pour lire le contenu complet d\'un article ou d\'une page.',
    'cat.toolFetchPage.param.maxChars' => 'Nombre maximum de caractères à retourner (défaut 1024000).',
    'cat.toolFetchPage.param.url' => 'L\'URL complète de la page à récupérer.',
    'cat.toolWeather.desc' => 'Donne la météo complète et en temps réel d\'une ville (température, humidité, vent, état du ciel).',
    'cat.toolWeather.param.city' => 'Nom de la ville (ex : Paris, London, Tokyo).',
    'cat.toolWiki.desc' => 'Recherche et retourne un résumé Wikipédia sur n\'importe quel sujet.',
    'cat.toolWiki.param.topic' => 'Sujet à rechercher sur Wikipédia (ex : Tour Eiffel, Albert Einstein).',
    'cat.transcribeAudio.desc' => 'Transcrit en texte le fichier audio ou vidéo joint au message courant (via un serveur whisper.cpp local). À utiliser uniquement lorsque l\'utilisateur a joint un fichier audio/vidéo et souhaite en connaître le contenu dicté (résumé, réponse à une question sur l\'enregistrement, etc.). Ne fonctionne que s\'il y a effectivement un fichier audio/vidéo joint. Si l\'utilisateur demande de retirer une partie du début ou de la fin avec par exemple « enlève les 5 premières minutes », « saute les 2 premières minutes », « coupe la dernière minute »), convertis sa demande en secondes et renseigne ignore_start_seconds et/ou ignore_end_seconds en conséquence.',
    'cat.transcribeAudio.param.ignoreEndSeconds' => 'Nombre de secondes à couper à la fin du fichier avant transcription (0 par défaut). Ex : l\'utilisateur dit « enlève la dernière minute » -> 60.',
    'cat.transcribeAudio.param.ignoreStartSeconds' => 'Nombre de secondes à couper au début du fichier avant transcription (0 par défaut). Ex : l\'utilisateur dit « enlève les 5 premières minutes » -> 300.',
    'cat.transcribeVideoUrl.desc' => 'Récupère le contenu textuel (transcription) d\'une vidéo en ligne à partir de son URL. IMPORTANT : le modèle n\'a AUCUN moyen de connaître le contenu d\'une vidéo à partir de sa seule URL, dès qu\'un message contient un lien vers une vidéo (YouTube, Twitch, Dailymotion, Arte, etc., peu importe qu\'il soit collé seul ou dans une phrase), cet outil DOIT être appelé en premier pour en récupérer le contenu, AVANT de répondre à la demande de l\'utilisateur (résumer, analyser, traduire, répondre à une question, extraire des infos...), même si l\'utilisateur ne mentionne pas explicitement les mots « transcrire » ou « extraire ». Ne jamais deviner ou halluciner le contenu d\'une vidéo à partir de son URL. Quel que soit le site (YouTube compris), l\'outil télécharge la piste audio et la transcrit via whisper.cpp. Si l\'utilisateur demande de retirer une partie du début ou de la fin (par ex. « enlève les 5 premières minutes »), convertis sa demande en secondes et renseigne ignore_start_seconds et/ou ignore_end_seconds en conséquence.',
    'cat.transcribeVideoUrl.param.ignoreEndSeconds' => 'Secondes à couper à la fin avant transcription (0 par défaut).',
    'cat.transcribeVideoUrl.param.ignoreStartSeconds' => 'Secondes à couper au début avant transcription (0 par défaut).',
    'cat.transcribeVideoUrl.param.url' => 'URL de la vidéo (doit appartenir à un domaine autorisé par le serveur, ex : YouTube, Twitch, Arte).',

    // ------------------------------------------------------------------
    // Chat (génération de la réponse)
    // ------------------------------------------------------------------
    'chat.stopped' => 'Génération arrêtée par l\'utilisateur.',
    'chat.confirm_task' => 'Merci de confirmer que la tâche a été effectuée avec succès. Réponds en une phrase courte en langage naturel.',
    'chat.generation_error' => '*(erreur de génération)*',
    'chat.llm_error' => 'Erreur de connexion au LLM : {msg}',
    'chat.streaming_error' => 'Erreur pendant le streaming : {msg}',
    'chat.synthesis_error' => 'Erreur lors de la synthèse : {msg}',
    'chat.step_generation' => 'Génération...',
    'chat.step_writing' => 'Rédaction de la réponse...',
    'chat.file_generated' => '✅ Fichier `{nom}` généré avec succès au format {fmt}.',
    'chat.file_generated_link' => '📄 **Fichier généré :** [{nom}]({url})',
    'chat.image_generated' => '✅ Image `{nom}` générée avec succès et affichée à l\'utilisateur juste après cette réponse.',
    'chat.empty_message' => 'Message vide.',
    'chat.model_failed' => '⚠️ Le modèle n\'a pas réussi à formuler une réponse en langage naturel. ({msg})',
    'chat.anti_hallucination_reminder' => 'Rappel : les outils nécessaires ont déjà été exécutés et leurs résultats sont disponibles ci-dessus (messages de rôle "tool"). N\'appelle plus aucun outil et ne génère surtout pas de balise tool_call. Réponds uniquement en langage naturel, en te basant sur les résultats déjà obtenus.',

    // ------------------------------------------------------------------
    // Configuration
    // ------------------------------------------------------------------
    'config.write_failed' => 'Impossible d\'écrire le fichier.',
    'config.save_failed' => 'Erreur lors de la sauvegarde.',
    'config.file_not_found' => 'Fichier de configuration introuvable.',
    'config.invalid' => 'Config invalide.',
    'config.saved' => 'Config sauvegardée.',
    'config.invalid_php_syntax' => 'Syntaxe PHP invalide : {msg}',

    // ------------------------------------------------------------------
    // Conversations
    // ------------------------------------------------------------------
    'conv.context_updated' => 'Contexte système mis à jour.',
    'conv.not_found' => 'Conversation introuvable.',
    'conv.new' => 'Nouvelle conversation',
    'conv.renamed' => 'Conversation renommée.',
    'conv.deleted' => 'Conversation supprimée.',
    'conv.mode_updated' => 'Mode de la conversation mis à jour.',

    // ------------------------------------------------------------------
    // Dictée vocale
    // ------------------------------------------------------------------
    'dictation.disabled' => 'La dictée vocale est désactivée dans la configuration.',
    'dictation.temp_file_not_found' => 'Fichier temporaire introuvable.',
    'dictation.read_failed' => 'Impossible de lire l\'enregistrement.',
    'dictation.missing' => 'Enregistrement audio manquant.',
    'dictation.too_long' => 'Enregistrement trop long (10 minutes maximum).',
    'dictation.too_large' => 'Enregistrement trop volumineux (25 Mo maximum).',
    'dictation.too_large_upload_limit' => 'Enregistrement trop volumineux (limite d\'upload du serveur PHP atteinte).',
    'dictation.empty' => 'Enregistrement vide.',

    // ------------------------------------------------------------------
    // Génération de documents
    // ------------------------------------------------------------------
    'docgen.format_unsupported' => 'Format non supporté : {format}',
    'docgen.svg_invalid' => 'SVG invalide : le contenu doit être un document XML bien formé avec une racine <svg>.',
    'docgen.sheet_name' => 'Document',
    'docgen.presentation_title' => 'Présentation',

    // ------------------------------------------------------------------
    // ffmpeg / processus
    // ------------------------------------------------------------------
    'ffmpeg.failed' => 'ffmpeg a échoué : {err}',
    // Internal marker (never displayed; caught by type). Kept identical
    // to the original string in every locale on purpose.
    'ffmpeg.timeout' => 'timeout ffmpeg',
    'process.start_failed' => 'Impossible de lancer le processus.',
    'process.timeout' => 'timeout après {timeout} s',

    // ------------------------------------------------------------------
    // Téléchargement de fichiers
    // ------------------------------------------------------------------
    'file.forbidden' => 'Accès refusé : ce fichier ne vous appartient pas.',
    'file.conversation_not_found' => 'Conversation associée introuvable.',
    'file.not_found' => 'Fichier introuvable.',
    'file.metadata_not_found' => 'Métadonnées du fichier introuvables.',
    'file.invalid_url' => 'URL de fichier invalide.',
    'file.verification_failed' => 'Erreur lors de la vérification d\'accès : {msg}',

    // ------------------------------------------------------------------
    // HTTP
    // ------------------------------------------------------------------
    'http.curl_multi_error' => 'Erreur cURL multi ({mrc}) : {err}',
    'http.http_streaming_error' => 'Erreur HTTP {status} lors du streaming LLM.',
    'http.network_error' => 'Erreur réseau vers {url} : {err}',
    'http.network_streaming_error' => 'Erreur réseau (streaming) vers {url} : {err}',
    'http.request_stopped' => 'Requête arrêtée par l\'utilisateur.',

    // ------------------------------------------------------------------
    // Icônes des outils (étiquettes courtes)
    // ------------------------------------------------------------------
    'icon.generateFile' => '💾 Génération fichier',
    'icon.generateImage' => '🎨 Génération d\'image',
    'icon.ssh_exec' => '🖥️ Commande SSH',
    'icon.ssh_read_file' => '📄 Lecture fichier SSH',
    'icon.ssh_write_file' => '✍️ Écriture fichier SSH',
    'icon.toolCurrency' => '💱 Change',
    'icon.toolDateTime' => '🕐 Date & Heure',
    'icon.toolDuckDuckGo' => '🔍 Recherche web',
    'icon.toolFetchPage' => '🌐 Lecture page',
    'icon.toolWeather' => '🌤️ Météo',
    'icon.toolWiki' => '📖 Wikipédia',
    'icon.transcribeAudio' => '🎙️ Transcription audio/vidéo',
    'icon.transcribeVideoUrl' => '📡 Transcription vidéo (URL)',

    // ------------------------------------------------------------------
    // LLM
    // ------------------------------------------------------------------
    'llm.http_error' => 'Erreur LLM (HTTP {status}) : {detail}',
    'llm.malformed_response' => 'Réponse LLM malformée (pas de message).',

    // ------------------------------------------------------------------
    // OIDC
    // ------------------------------------------------------------------
    'oidc.algorithm_unsupported' => 'Algorithme de signature non supporté (attendu RS256, reçu « {alg} »).',
    'oidc.unexpected_audience' => 'Audience (aud) de l\'id_token inattendue.',
    'oidc.missing_sub_claim' => 'id_token sans claim « sub » : connexion impossible.',
    'oidc.public_key_failed' => 'Impossible de construire la clé publique JWK : {err}',
    'oidc.discovery_failed' => 'Impossible de lire le document de découverte OIDC ({issuer}).',
    'oidc.disabled' => 'OIDC désactivé.',
    'oidc.code_exchange_failed' => 'Échec de l\'échange du code OIDC : {msg}',
    'oidc.code_exchange_no_id_token' => 'Échec de l\'échange du code OIDC (pas de id_token retourné).',
    'oidc.code_exchange_redirect' => 'Échec de l\'échange du code OIDC (redirection 3xx inattendue de l\'IdP, refusée).',
    'oidc.invalid_state' => 'État OIDC invalide ou expiré (lien périmé). Merci de relancer la connexion.',
    'oidc.provider_unreachable' => 'Impossible de contacter le fournisseur d\'identité ({issuer}) : {msg}',
    'oidc.id_token_expired' => 'id_token expiré.',
    'oidc.id_token_unreadable' => 'id_token illisible.',
    'oidc.id_token_malformed' => 'id_token malformé.',
    'oidc.unexpected_issuer' => 'Émetteur (issuer) de l\'id_token inattendu.',
    'oidc.jwk_unreadable' => 'Paramètres JWK n/e illisibles (n={n} e={e}).',
    'oidc.jwks_unreadable' => 'Document JWKS illisible.',
    'oidc.missing_jwks_uri' => 'Aucun jwks_uri dans le document de découverte.',
    'oidc.kid_not_found' => 'Clé publique (kid « {kid} ») introuvable dans le JWKS.',
    'oidc.missing_code' => 'Callback OIDC sans code.',
    'oidc.invalid_signature' => 'Signature de l\'id_token invalide.',
    'oidc.authorization_url_failed' => 'Impossible de construire l\'URL d\'autorisation OIDC.',

    // ------------------------------------------------------------------
    // Partage de conversations (lecture seule)
    // ------------------------------------------------------------------
    'share.created' => 'Lien de partage créé.',
    'share.revoked' => 'Partage révoqué.',
    'share.not_found' => 'Aucun partage actif pour cette conversation.',
    'share.already_active' => 'Cette conversation est déjà partagée.',
    'share.invalid' => 'Partage introuvable ou révoqué.',
    'share.page_title' => 'Conversation partagée',
    'share.page_not_found' => 'Partage introuvable ou révoqué',
    'share.page_not_found_detail' => 'Ce lien n\'est plus valide ou n\'a jamais existé.',
    'share.view_only' => 'Lecture seule',
    'share.loading' => 'Chargement…',

    // ------------------------------------------------------------------
    // SSH (clé personnelle de l'utilisateur + outils)
    // ------------------------------------------------------------------
    'ssh.askpass_failed' => 'Impossible de créer le fichier temporaire askpass.',
    'ssh.invalid_host' => 'Hôte SSH invalide : {host}.',
    'ssh.invalid_port' => 'Port SSH invalide : {port}.',
    'ssh.invalid_user' => 'Utilisateur SSH invalide : {user}.',
    'ssh.key_deleted' => 'Clé SSH supprimée.',
    'ssh.key_invalid' => 'Clé privée invalide (dérivation de la clé publique impossible).',
    'ssh.fingerprint_failed' => 'Impossible de calculer l\'empreinte de la clé (ssh-keygen a échoué).',
    'ssh.key_invalid_format' => 'Format de clé privée invalide (contenu PEM « -----BEGIN ... PRIVATE KEY----- » attendu).',
    'ssh.key_or_passphrase_invalid' => 'Passphrase incorrecte ou clé invalide.',
    'ssh.key_registered' => 'Clé SSH enregistrée.',
    'ssh.key_required' => 'La clé privée SSH est obligatoire.',
    'ssh.key_unreadable' => 'Clé SSH personnelle indisponible (fichier temporaire illisible).',
    'ssh.no_key_registered' => 'Aucune clé SSH personnelle enregistrée : enregistrez votre clé privée dans votre profil pour utiliser les outils SSH.',
    'ssh.password_delivered' => 'Mot de passe transmis à la commande en attente.',
    'ssh.password_disabled' => 'L\'authentification par mot de passe SSH est désactivée par la configuration.',
    'ssh.password_prompt' => 'Connexion SSH par mot de passe sur {host} : saisissez le nom d\'utilisateur et le mot de passe du compte distant pour poursuivre. Par défaut ils ne sont pas stockés et seront redemandés.',
    'ssh.password_required' => 'Mot de passe SSH requis.',
    'ssh.passphrase_delivered' => 'Passphrase transmise à la commande en attente.',
    'ssh.passphrase_prompt' => 'La clé SSH de cet utilisateur est protégée par une passphrase : saisissez-la pour poursuivre. Par défaut elle n\'est pas stockée et sera redemandée à chaque commande SSH.',
    'ssh.passphrase_required' => 'Passphrase requise.',
    'ssh.ssh_keygen_failed' => 'Impossible d\'exécuter ssh-keygen (proc_open a échoué).',
    'ssh.start_failed' => 'Impossible de démarrer ssh (proc_open a échoué).',
    'ssh.temp_file_failed' => 'Impossible de créer un fichier temporaire.',
    'ssh.temp_key_failed' => 'Impossible de créer le fichier temporaire pour la clé SSH.',
    'ssh.tool.auth_failed' => '⚠️ Échec de l\'authentification SSH sur {host} après {tentatives} tentatives de mot de passe : le serveur distant a refusé les identifiants (Permission denied). Invite l\'utilisateur à vérifier le nom d\'utilisateur et le mot de passe, puis à relancer la demande.',
    'ssh.tool.blocked' => 'COMMANDE BLOQUÉE — mode lecture seule actif : la commande correspond au motif interdit {motif}. Ne tente jamais de contourner ce garde-fou.{suite}',
    'ssh.tool.blocked.suite_disabled' => ' Le mode lecture/écriture est DÉSACTIVÉ par la configuration : aucune modification ne peut être exécutée. Décris précisément la modification sans tenter de l\'exécuter.',
    'ssh.tool.blocked.suite_suggest' => ' Si une modification est nécessaire, explique-le à l\'utilisateur et invite-le à passer en mode lecture/écriture.',
    'ssh.tool.empty_command' => '(commande vide)',
    'ssh.tool.empty_file' => '(fichier vide)',
    'ssh.tool.exec_timeout' => '⏱️ La commande a dépassé le délai d\'exécution et a été arrêtée.',
    'ssh.tool.exit_code' => 'Code de sortie : {code}',
    'ssh.tool.no_account' => 'Les outils SSH nécessitent un compte utilisateur (mode authentification actuel : aucun compte). Impossible d\'utiliser une clé personnelle.',
    'ssh.tool.no_key' => 'Aucune clé SSH personnelle enregistrée : impossible d\'exécuter cette commande. Invite l\'utilisateur à enregistrer sa clé privée SSH dans son profil.',
    'ssh.tool.param_missing' => 'Paramètre obligatoire manquant : {nom}.',
    'ssh.tool.passphrase_timeout' => '⏳ Délai d\'attente dépassé ({delai} s) : l\'utilisateur n\'a pas saisi la passphrase de sa clé SSH. La commande n\'a pas été exécutée. Invite-le à relancer la demande : la passphrase sera redemandée dans une modale.',
    'ssh.tool.password_timeout' => '⏳ Délai d\'attente dépassé ({delai} s) : l\'utilisateur n\'a pas saisi les identifiants SSH (mot de passe). La commande n\'a pas été exécutée. Invite-le à relancer la demande : les identifiants seront redemandés dans une modale.',
    'ssh.tool.read_ceiling' => '⚠️ Plafond de lecture atteint (20000 lignes) : utilise end_line pour lire la suite.',
    'ssh.tool.readonly_refusal' => 'Refusé : la conversation est en mode LECTURE SEULE. Décris précisément la modification demandée (fichier, contenu) sans tenter de l\'exécuter, et invite l\'utilisateur à passer en mode lecture/écriture.',
    'ssh.tool.ssh_error' => '⚠️ Erreur SSH : {msg}',
    'ssh.tool.stderr_header' => '— stderr —',
    'ssh.tool.truncated' => '⚠️ Sortie tronquée (plafond de capture atteint).',
    'ssh.tool.truncated_notice' => '… [{octets} octets omis] …',
    'ssh.tool.unknown' => 'Outil SSH inconnu : {nom}.',
    'ssh.tool.write_appended' => 'Contenu ajouté',
    'ssh.tool.write_error' => '⚠️ Échec de l\'écriture ({detail}) : {stderr}',
    'ssh.tool.write_mode_disabled' => 'L\'écriture sur les serveurs distants est désactivée par la configuration.',
    'ssh.tool.write_ok' => '✅ {action} : {path} ({octets} octets au total).',
    'ssh.tool.write_replaced' => 'Fichier écrit',

    // ------------------------------------------------------------------
    // Outils (exécution)
    // ------------------------------------------------------------------
    'tool.error' => '⚠️ Erreur de l\'outil « {nom} » : {msg}',

    // ------------------------------------------------------------------
    // Protection SSRF
    // ------------------------------------------------------------------
    'ssrf.host_not_found' => 'Impossible de résoudre le nom d\'hôte « {host} ».',
    'ssrf.invalid_ip' => 'Adresse IP invalide : {ip}',
    'ssrf.private_ip' => 'Adresse IP non autorisée (réseau privé/interne) : {ip}',
    'ssrf.empty_location' => 'En-tête Location vide.',
    'ssrf.port' => 'Port non autorisé : {port} (80/443 uniquement).',
    'ssrf.protocol' => 'Protocole non autorisé « {scheme} » (http/https uniquement).',
    'ssrf.invalid_base_url' => 'URL de base invalide.',
    'ssrf.invalid_url' => 'URL invalide : {url}',

    // ------------------------------------------------------------------
    // Outils (résultats)
    // ------------------------------------------------------------------
    'tools.audio_file_missing' => "⚠️ Aucun fichier audio/vidéo joint : cet outil nécessite un fichier attaché depuis l'interface web.",
    'tools.currency_error' => '⚠️ Erreur de conversion monétaire ({msg}).',
    'tools.currency_result' => "💱 {montant} {de} = {resultat} {vers}\n  Taux : 1 {de} = {taux} {vers}",
    'tools.date_format' => 'Date : {jour} {jour_num} {mois} {annee} — Heure : {heure}',
    'tools.ddg_no_result' => 'Aucun résultat trouvé.',
    'tools.ddg_error' => '⚠️ Erreur lors de la recherche : {msg}',
    'tools.ddg_results' => '**Résultats pour « {query} »**',
    'tools.ddg_no_title' => 'Sans titre',
    'tools.ddg_url' => 'URL',
    'tools.target_currency_unknown' => '⚠️ Devise cible « {devise} » non reconnue.',
    'tools.source_currency_unknown' => '⚠️ Devise source « {devise} » non reconnue.',
    'tools.fetch_error' => '⚠️ Erreur lors du chargement de la page : {msg}',
    'tools.fetch_empty_page' => 'Page vide ou contenu non extractible.',
    'tools.fetch_redirect_no_location' => 'Redirection sans en-tête Location.',
    'tools.fetch_truncated' => '[… contenu tronqué à {limite} caractères]',
    'tools.fetch_too_many_redirects' => 'Trop de redirections (3 maximum).',
    'tools.file_write_error' => '⚠️ Échec de l\'écriture du fichier : {chemin}',
    'tools.file_generation_error' => '⚠️ Erreur lors de la génération du fichier .{fmt} : {msg}',
    'tools.file_id_error' => '⚠️ Impossible de générer un identifiant unique pour le fichier.',
    'tools.file_metadata_error' => '⚠️ Erreur lors de l\'écriture des métadonnées du fichier.',
    'tools.format_unsupported' => '⚠️ Format « {format} » non supporté. Formats disponibles : txt, md, csv, pdf, docx, odt, xlsx, ods, pptx, odp',
    'tools.image_none_returned' => "⚠️ Le serveur de génération d'image n'a retourné aucune image.",
    'tools.image_error' => '⚠️ Erreur lors de la génération d\'image : {msg}',
    'tools.image_http_error' => '⚠️ Erreur HTTP du serveur stablediffusion.cpp : HTTP {status}',
    'tools.image_network_error' => '⚠️ Impossible de contacter le serveur stablediffusion.cpp.',
    'tools.weather_bulletin' => "Météo à {ville} ({pays}) : {condition}\n  🌡 Température : {t}°C\n  💧 Humidité    : {h}%\n  💨 Vent        : {v} km/h",
    'tools.weather_code_0' => 'Ciel dégagé ☀️',
    'tools.weather_code_1' => 'Principalement dégagé 🌤️',
    'tools.weather_code_2' => 'Partiellement nuageux ⛅',
    'tools.weather_code_3' => 'Couvert ☁️',
    'tools.weather_code_45' => 'Brouillard 🌫️',
    'tools.weather_code_48' => 'Brouillard givrant 🌫️❄️',
    'tools.weather_code_51' => 'Bruine légère 🌦️',
    'tools.weather_code_61' => 'Pluie légère 🌧️',
    'tools.weather_code_63' => 'Pluie modérée 🌧️',
    'tools.weather_code_65' => 'Pluie forte 🌧️💧',
    'tools.weather_code_71' => 'Chute de neige légère 🌨️',
    'tools.weather_code_95' => 'Orage ⛈️',
    'tools.weather_conditions_variable' => 'Conditions variables',
    'tools.weather_failed' => '⚠️ Impossible de récupérer la météo.',
    'tools.weather_failed_detail' => '⚠️ Impossible de récupérer la météo ({msg}).',
    'tools.weather_city_not_found' => 'Désolé, la ville « {ville} » est introuvable.',
    'tools.unknown_tool' => '⚠️ Outil inconnu : « {nom} ».',
    'tools.wiki_error' => '⚠️ Erreur lors de la recherche Wikipédia ({msg}).',
    'tools.wiki_page_not_found' => 'Aucune page Wikipédia trouvée pour « {topic} ».',
    'tools.wiki_page_empty' => 'Le contenu de la page « {topic} » est vide.',

    // Jours (clés ASCII, valeur localisée)
    'tools.day.monday' => 'lundi',
    'tools.day.tuesday' => 'mardi',
    'tools.day.wednesday' => 'mercredi',
    'tools.day.thursday' => 'jeudi',
    'tools.day.friday' => 'vendredi',
    'tools.day.saturday' => 'samedi',
    'tools.day.sunday' => 'dimanche',

    // Mois (clés ASCII, valeur localisée)
    'tools.month.january' => 'janvier',
    'tools.month.february' => 'février',
    'tools.month.march' => 'mars',
    'tools.month.april' => 'avril',
    'tools.month.may' => 'mai',
    'tools.month.june' => 'juin',
    'tools.month.july' => 'juillet',
    'tools.month.august' => 'août',
    'tools.month.september' => 'septembre',
    'tools.month.october' => 'octobre',
    'tools.month.november' => 'novembre',
    'tools.month.december' => 'décembre',

    // ------------------------------------------------------------------
    // Transcription audio / vidéo
    // ------------------------------------------------------------------
    'transcription.no_domains' => '(aucun configuré)',
    'transcription.temp_dir_failed' => '⚠️ Impossible de créer un dossier temporaire.',
    'transcription.error' => '⚠️ Erreur lors de la transcription audio : {msg}',
    'transcription.ffmpeg_error' => '⚠️ Erreur lors du traitement audio (ffmpeg) : {msg}',
    'transcription.ffmpeg_missing' => "⚠️ ffmpeg n'est pas installé (ou introuvable dans le PATH).",
    'transcription.ffmpeg_timeout' => "⚠️ Délai d'attente dépassé lors du traitement audio (ffmpeg).",
    'transcription.site_not_allowed' => "⚠️ Ce site n'est pas autorisé pour la transcription vidéo. Domaines autorisés : {domaines}.",
    'transcription.url_missing' => '⚠️ Aucune URL fournie.',
    'transcription.empty' => "⚠️ Transcription vide (aucun texte détecté dans l'audio).",
    'transcription.whisper_http_error' => '⚠️ Erreur HTTP du serveur whisper.cpp : HTTP {status}',
    'transcription.whisper_unreachable' => '⚠️ Impossible de contacter le serveur whisper.cpp ',
    'transcription.ytdlp_no_file' => "⚠️ yt-dlp n'a produit aucun fichier audio exploitable.",
    'transcription.ytdlp_failed' => '⚠️ Échec du téléchargement de la vidéo (yt-dlp) : {err}',
    'transcription.ytdlp_missing' => "⚠️ yt-dlp n'est pas installé (ou introuvable dans le PATH).",
    'transcription.ytdlp_timeout' => "⚠️ Délai d'attente dépassé lors du téléchargement de la vidéo (yt-dlp).",

    // Transcription persistée dans le contexte (réinjectée aux tours suivants)
    'transcription.context_header' => 'Transcription :',
    'transcription.context_header_source' => 'Transcription de {source} :',
    'transcription.context_end' => '[Fin de transcription]',
    'transcription.context_truncated' => '(transcription tronquée)',

    // ------------------------------------------------------------------
    // Synthèse vocale (TTS)
    // ------------------------------------------------------------------
    'tts.error' => 'Erreur TTS : {msg}',
    'tts.http_error' => 'Erreur HTTP TTS : HTTP {status}',
    'tts.network_error' => 'Erreur réseau TTS : {err}',
    'tts.empty_text' => 'Texte vide.',

    // ------------------------------------------------------------------
    // Upload (réception par chunks)
    // ------------------------------------------------------------------
    'upload.assembly_failed' => 'Erreur d\'assemblage du fichier.',
    'upload.assembly_error' => 'Erreur lors de l\'assemblage.',
    'upload.chunk_write_error' => 'Erreur écriture chunk {index} (attendu {taille} octets).',
    'upload.chunk_not_found' => "Chunk {index} introuvable lors de l'assemblage.",
    'upload.chunk_read_error' => 'Erreur de lecture du chunk {index}.',
    'upload.chunk_read_failed' => 'Impossible de lire le chunk temporaire.',
    'upload.chunk_missing' => "Chunk manquant ou erreur d'upload.",
    'upload.chunk_open_error' => "Impossible d'ouvrir le chunk {index}.",
    'upload.chunk_temp_open_failed' => 'Impossible d\'ouvrir le chunk temporaire.',
    'upload.chunk_temp_not_found' => 'Chunk temporaire introuvable.',
    'upload.receive_error' => 'Erreur serveur lors de la réception du fichier (code {err}). Réessayez.',
    'upload.final_file_failed' => 'Impossible de créer le fichier final.',
    'upload.file_too_large' => 'Fichier trop volumineux (limite serveur : {max}). Réduisez la taille du fichier.',
    'upload.incomplete' => 'Upload incomplet : {recus}/{total} chunks reçus.',
    'upload.interrupted' => 'Upload interrompu : le fichier a été transféré partiellement. Réessayez.',
    'upload.not_found' => 'Upload introuvable.',
    'upload.metadata_corrupt' => 'Métadonnées corrompues.',
    'upload.metadata_missing' => 'Métadonnées d\'upload manquantes.',
    'upload.params_missing' => 'Paramètres manquants : upload_id, index, nom, taille requis.',
    'upload.deleted' => 'Upload supprimé.',
    'upload.size_mismatch' => 'Taille incohérente : attendu {attendu}, obtenu {obtenu}.',
    'upload.upload_id_required' => 'upload_id requis.',

    // ------------------------------------------------------------------
    // Upload (lecture des documents joints)
    // ------------------------------------------------------------------
    'uploaddoc.no_data' => '⚠️ Aucune donnée trouvée.',
    'uploaddoc.audio_injection' => "[Un fichier audio/vidéo est joint à ce message : `{nom}`. Utilise l'outil de transcription (outil_transcrire_audio) pour en obtenir le texte dicté si c'est nécessaire pour répondre à la question.]\n\nQuestion : {prompt}",
    'uploaddoc.file_content' => "Voici le contenu du fichier `{nom}` :\n\n",
    'uploaddoc.csv_error' => '⚠️ Erreur lors de la lecture CSV : {msg}',
    'uploaddoc.csv_open_failed' => '⚠️ Impossible d\'ouvrir le fichier CSV.',
    'uploaddoc.csv_empty' => '⚠️ Le fichier CSV est vide.',
    'uploaddoc.slide' => "--- Diapositive {num} ---\n",
    'uploaddoc.docx_error' => '⚠️ Erreur lecture DOCX : {msg}',
    'uploaddoc.docx_empty' => '⚠️ Le document DOCX semble vide.',
    'uploaddoc.file_not_found' => '⚠️ Fichier introuvable.',
    'uploaddoc.file_read_error' => '⚠️ Impossible de lire le fichier.',
    'uploaddoc.ods_error' => '⚠️ Erreur lors de la lecture ODS : {msg}',
    'uploaddoc.ods_empty' => '⚠️ Le fichier ODS semble vide.',
    'uploaddoc.odt_error' => '⚠️ Erreur lors de la lecture ODT : {msg}',
    'uploaddoc.odt_empty' => '⚠️ Le document ODT semble vide.',
    'uploaddoc.pdf_no_text' => '⚠️ Aucune texte extrait de ce PDF (document scanné ?).',
    'uploaddoc.pdf_no_text_document' => '⚠️ Aucun texte extrait de ce document (fichier scanné ?).',
    'uploaddoc.pdftotext_missing' => "⚠️ pdftotext (poppler-utils) non installé. Impossible d'extraire le PDF.",
    'uploaddoc.ppt_legacy' => "⚠️ Le format .ppt (binaire legacy) n'est pas supporté par le lecteur. Convertissez en .pptx.",
    'uploaddoc.presentation_no_slides' => '⚠️ La présentation {libelle} ne contient aucune diapositive.',
    'uploaddoc.presentation_error' => '⚠️ Erreur lecture {libelle} : {msg}',
    'uploaddoc.presentation_empty' => '⚠️ La présentation {libelle} semble vide.',
    'uploaddoc.question' => 'Question : {prompt}',
    'uploaddoc.truncated' => "⚠️ Ce document a été tronqué : seuls les {limite} premiers caractères sur {taille} sont présents ci-dessus. La suite du document n'est pas dans le contexte : ne déduis rien de son contenu et signale cette limitation à l'utilisateur.",
    'uploaddoc.xls_legacy' => "⚠️ Le format .xls (binaire legacy) n'est pas supporté par le lecteur maison. Convertissez en .xlsx.",
    'uploaddoc.xlsx_no_sheet' => '⚠️ Aucune feuille trouvée dans le classeur XLSX.',
    'uploaddoc.xlsx_corrupt' => '⚠️ Fichier XLSX corrompu ou illisible.',
    'uploaddoc.xlsx_error' => '⚠️ Erreur lors de la lecture XLSX : {msg}',
    'uploaddoc.xlsx_read_error' => '⚠️ Erreur lecture XLSX : {msg}',
    'uploaddoc.xlsx_sheet_read_error' => '⚠️ Impossible de lire la feuille XLSX.',
    'uploaddoc.xlsx_sheet_empty' => '⚠️ La feuille XLSX semble vide.',
    'uploaddoc.xlsx_empty' => '⚠️ Le fichier XLSX semble vide.',
];
