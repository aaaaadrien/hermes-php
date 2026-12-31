<?php
/**
 * Language dictionary — English (en)
 * ==================================
 * Flat, namespaced keys (api.*, auth.*, chat.*...). Values are the
 * English translations of the French reference (lib/locales/fr.php);
 * interpolation variables are written {name}. The key sets must stay
 * in strict parity across locales (checked by tests/test_lang.php).
 */

return [
    // ------------------------------------------------------------------
    // Amphoras
    // ------------------------------------------------------------------
    'amphore.required_fields' => 'Name and system prompt are required.',
    'amphore.global_admin_only' => 'Only an administrator can modify a global amphora.',
    'amphore.global_updated' => 'Global amphora updated.',
    'amphore.global_delete_admin_only' => 'Only an administrator can delete a global amphora.',
    'amphore.global_deleted' => 'Global amphora deleted.',
    'amphore.not_found' => 'Amphora not found.',
    'amphore.updated' => 'Amphora updated.',
    'amphore.deleted' => 'Amphora deleted.',

    // ------------------------------------------------------------------
    // API (generic routes)
    // ------------------------------------------------------------------
    'api.forbidden' => 'Access denied.',
    'api.admin_only' => 'Reserved for administrators.',
    'api.no_data' => 'No data to update.',
    'api.auth_required' => 'Authentication required.',
    'api.invalid_request_id' => 'Invalid request identifier.',
    'api.missing_request_id' => 'Missing request identifier.',
    'api.not_authenticated' => 'Not authenticated.',
    'api.unknown_route' => 'Unknown route: {methode} {path}',
    'api.too_many_attempts' => 'Too many attempts, please try again later.',

    // ------------------------------------------------------------------
    // Authentication
    // ------------------------------------------------------------------
    'auth.admin_updated' => 'Administrator status updated.',
    'auth.account_activated' => 'Account activated.',
    'auth.account_created' => 'Account “{username}” created successfully.',
    'auth.account_deactivated' => 'Account deactivated.',
    'auth.account_exists' => 'Account “{username}” already exists.',
    'auth.account_not_found' => 'Account not found.',
    'auth.registration_disabled' => 'Account creation is disabled.',
    'auth.cannot_deactivate_last_admin' => 'Cannot deactivate this account: at least one active administrator must remain.',
    'auth.cannot_deactivate_own_account' => 'You cannot deactivate your own account.',
    'auth.invalid_credentials' => 'Invalid credentials.',
    'auth.username_password_required' => 'Username and password are required.',
    'auth.wrong_current_password' => 'Current password is incorrect.',
    'auth.password_changed' => 'Password changed successfully.',
    'auth.password_changed_corrupt_hash' => 'Password changed successfully. (The old hash was corrupted.)',
    'auth.new_password_too_short' => 'The new password must be at least 6 characters long.',
    'auth.password_reset' => 'Password reset successfully.',
    'auth.password_too_short' => 'The password must be at least 6 characters long.',
    'auth.sso_password_change_not_allowed' => 'This account is managed via SSO (OIDC): the password cannot be changed here.',
    'auth.sso_password_reset_not_allowed' => 'This account is managed via SSO (OIDC): its password cannot be reset here.',

    // ------------------------------------------------------------------
    // Tool catalogue (descriptions sent to the LLM)
    // ------------------------------------------------------------------
    'cat.generateFile.desc' => 'Generates a downloadable file (txt, md, csv, pdf, docx, odt, xlsx, ods, pptx, odp, svg) from textual content. Use this tool whenever the user wants a file they can download (export, save, download, create a file), including for markdown (md) or plain text: the file is then made available for download. ODF formats are the open equivalents of Office formats: odt = docx (document), ods = xlsx (spreadsheet), odp = pptx (presentation) — use them when the user explicitly asks for an ODF / LibreOffice / OpenOffice file. For a presentation (pptx or odp), write the content in markdown: the first “#” title becomes the title slide, each “##” or “###” opens a new slide, lists (- or 1.) become bullets, and pipe tables (| a | b |) become tables. For a vector drawing (svg), write the raw SVG markup (root <svg …>) directly in the content, without markdown: logos, icons, diagrams, illustrations. Never just display the content in the response or ask the user to copy-paste it when a file is expected.',
    'cat.generateFile.param.content' => 'Full content to put in the file (raw text or markdown).',
    'cat.generateFile.param.fileName' => 'File name without extension (e.g. weather_report, summary_2024).',
    'cat.generateFile.param.format' => 'Format of the file to generate.',
    'cat.generateImage.desc' => 'Generates an image from a textual description (prompt) via a local stablediffusion.cpp server. Use this tool when the user asks to create, draw, generate or illustrate an image.',
    'cat.generateImage.param.negativePrompt' => 'Elements to avoid in the generated image (optional).',
    'cat.generateImage.param.prompt' => 'Detailed description of the image to generate (in English preferably for better results).',
    'cat.generateImage.param.size' => 'Image dimensions in the WIDTHxHEIGHT format (e.g. 512x512). Optional, default value set in the config.',
    'cat.ssh_exec.desc' => 'Runs a shell command on a remote server via SSH (using the user\'s personal key). In read-only mode, modification commands are blocked by a guard. Use this tool to inspect or administer a remote server when the user asks.',
    'cat.ssh_exec.param.command' => 'Shell command to run on the remote server (required).',
    'cat.ssh_exec.param.host' => 'Remote server hostname or IP address (required).',
    'cat.ssh_exec.param.port' => 'SSH port of the server (optional, default: 22).',
    'cat.ssh_exec.param.user' => 'SSH user (optional, default: the configured default user).',
    'cat.ssh_read_file.desc' => 'Reads a file on a remote server via SSH and returns the requested lines with numbers (start_line/end_line range, 2000 lines by default, 20000 maximum). Always allowed.',
    'cat.ssh_read_file.param.end_line' => 'Last line to read (default: start_line + 1999).',
    'cat.ssh_read_file.param.host' => 'Remote server hostname or IP address (required).',
    'cat.ssh_read_file.param.path' => 'Absolute path of the file to read on the remote server (required).',
    'cat.ssh_read_file.param.port' => 'SSH port of the server (optional, default: 22).',
    'cat.ssh_read_file.param.start_line' => 'First line to read (default: 1).',
    'cat.ssh_read_file.param.user' => 'SSH user (optional, default: the configured default user).',
    'cat.ssh_write_file.desc' => 'Writes (or appends) content to a file on a remote server via SSH. Only available in read/write mode; in read-only mode it refuses and describes the modification instead of executing it.',
    'cat.ssh_write_file.param.append' => 'true = append at the end of the file; false (default) = replace the whole content.',
    'cat.ssh_write_file.param.content' => 'Content to write to the file (required).',
    'cat.ssh_write_file.param.host' => 'Remote server hostname or IP address (required).',
    'cat.ssh_write_file.param.path' => 'Absolute path of the file to write on the remote server (required).',
    'cat.ssh_write_file.param.port' => 'SSH port of the server (optional, default: 22).',
    'cat.ssh_write_file.param.user' => 'SSH user (optional, default: the configured default user).',
    'cat.toolCurrency.desc' => 'Converts an amount from one currency to another with real-time rates.',
    'cat.toolCurrency.param.amount' => 'Value to convert (e.g. 100).',
    'cat.toolCurrency.param.fromCurrency' => 'Source ISO 4217 code (e.g. EUR).',
    'cat.toolCurrency.param.toCurrency' => 'Target ISO 4217 code (e.g. USD).',
    'cat.toolDateTime.desc' => 'Returns the current date and time (server local clock).',
    'cat.toolDuckDuckGo.desc' => 'Performs a web search via DuckDuckGo and returns the first N results (title, URL, excerpt). Use this tool to answer questions requiring recent or factual information.',
    'cat.toolDuckDuckGo.param.numResults' => 'Number of results to return (default 5, max 10).',
    'cat.toolDuckDuckGo.param.query' => 'The search query in natural language.',
    'cat.toolFetchPage.desc' => 'Downloads and extracts the main text of a web page from its URL. Useful to read the full content of an article or page.',
    'cat.toolFetchPage.param.maxChars' => 'Maximum number of characters to return (default 1024000).',
    'cat.toolFetchPage.param.url' => 'The full URL of the page to fetch.',
    'cat.toolWeather.desc' => 'Gives the complete, real-time weather for a city (temperature, humidity, wind, sky conditions).',
    'cat.toolWeather.param.city' => 'Name of the city (e.g. Paris, London, Tokyo).',
    'cat.toolWiki.desc' => 'Searches and returns a Wikipedia summary on any topic.',
    'cat.toolWiki.param.topic' => 'Topic to search on Wikipedia (e.g. Eiffel Tower, Albert Einstein).',
    'cat.transcribeAudio.desc' => 'Transcribes to text the audio or video file attached to the current message (via a local whisper.cpp server). Use it only when the user attached an audio/video file and wants to know its dictated content (summary, answer to a question about the recording, etc.). It only works if there is actually an attached audio/video file. If the user asks to remove a part of the beginning or the end, for example “remove the first 5 minutes”, “skip the first 2 minutes”, “cut the last minute”), convert the request to seconds and set ignore_start_seconds and/or ignore_end_seconds accordingly.',
    'cat.transcribeAudio.param.ignoreEndSeconds' => 'Number of seconds to cut from the end of the file before transcription (0 by default). E.g. the user says “remove the last minute” -> 60.',
    'cat.transcribeAudio.param.ignoreStartSeconds' => 'Number of seconds to cut from the beginning of the file before transcription (0 by default). E.g. the user says “remove the first 5 minutes” -> 300.',
    'cat.transcribeVideoUrl.desc' => 'Fetches the textual content (transcription) of an online video from its URL. IMPORTANT: the model has NO way of knowing the content of a video from its URL alone, as soon as a message contains a link to a video (YouTube, Twitch, Dailymotion, Arte, etc., whether pasted alone or inside a sentence), this tool MUST be called first to fetch its content, BEFORE answering the user’s request (summarize, analyze, translate, answer a question, extract information...), even if the user does not explicitly mention the words “transcribe” or “extract”. Never guess or hallucinate the content of a video from its URL. Whatever the site (including YouTube), the tool downloads the audio track and transcribes it via whisper.cpp. If the user asks to remove a part of the beginning or the end (e.g. “remove the first 5 minutes”), convert the request to seconds and set ignore_start_seconds and/or ignore_end_seconds accordingly.',
    'cat.transcribeVideoUrl.param.ignoreEndSeconds' => 'Seconds to cut from the end before transcription (0 by default).',
    'cat.transcribeVideoUrl.param.ignoreStartSeconds' => 'Seconds to cut from the beginning before transcription (0 by default).',
    'cat.transcribeVideoUrl.param.url' => 'URL of the video (must belong to a domain allowed by the server, e.g. YouTube, Twitch, Arte).',

    // ------------------------------------------------------------------
    // Chat (response generation)
    // ------------------------------------------------------------------
    'chat.stopped' => 'Generation stopped by the user.',
    'chat.confirm_task' => 'Please confirm that the task was completed successfully. Answer in one short natural-language sentence.',
    'chat.generation_error' => '*(generation error)*',
    'chat.llm_error' => 'Error connecting to the LLM: {msg}',
    'chat.streaming_error' => 'Error during streaming: {msg}',
    'chat.synthesis_error' => 'Error during synthesis: {msg}',
    'chat.step_generation' => 'Generating...',
    'chat.step_writing' => 'Writing the response...',
    'chat.file_generated' => '✅ File `{nom}` successfully generated in {fmt} format.',
    'chat.file_generated_link' => '📄 **Generated file:** [{nom}]({url})',
    'chat.image_generated' => '✅ Image `{nom}` successfully generated and displayed to the user just after this response.',
    'chat.empty_message' => 'Empty message.',
    'chat.model_failed' => '⚠️ The model failed to formulate a natural-language response. ({msg})',
    'chat.anti_hallucination_reminder' => 'Reminder: the required tools have already been executed and their results are available above (messages with role "tool"). Do not call any more tool and absolutely do not generate a tool_call tag. Respond only in natural language, based on the results already obtained.',

    // ------------------------------------------------------------------
    // Configuration
    // ------------------------------------------------------------------
    'config.write_failed' => 'Cannot write the file.',
    'config.save_failed' => 'Error while saving.',
    'config.file_not_found' => 'Configuration file not found.',
    'config.invalid' => 'Invalid config.',
    'config.saved' => 'Config saved.',
    'config.invalid_php_syntax' => 'Invalid PHP syntax: {msg}',

    // ------------------------------------------------------------------
    // Conversations
    // ------------------------------------------------------------------
    'conv.context_updated' => 'System context updated.',
    'conv.not_found' => 'Conversation not found.',
    'conv.new' => 'New conversation',
    'conv.renamed' => 'Conversation renamed.',
    'conv.deleted' => 'Conversation deleted.',
    'conv.mode_updated' => 'Conversation mode updated.',

    // ------------------------------------------------------------------
    // Voice dictation
    // ------------------------------------------------------------------
    'dictation.disabled' => 'Voice dictation is disabled in the configuration.',
    'dictation.temp_file_not_found' => 'Temporary file not found.',
    'dictation.read_failed' => 'Cannot read the recording.',
    'dictation.missing' => 'Missing audio recording.',
    'dictation.too_long' => 'Recording too long (10 minutes maximum).',
    'dictation.too_large' => 'Recording too large (25 MB maximum).',
    'dictation.too_large_upload_limit' => 'Recording too large (PHP server upload limit reached).',
    'dictation.empty' => 'Empty recording.',

    // ------------------------------------------------------------------
    // Document generation
    // ------------------------------------------------------------------
    'docgen.format_unsupported' => 'Unsupported format: {format}',
    'docgen.svg_invalid' => 'Invalid SVG: the content must be a well-formed XML document with an <svg> root.',
    'docgen.sheet_name' => 'Document',
    'docgen.presentation_title' => 'Presentation',

    // ------------------------------------------------------------------
    // ffmpeg / processes
    // ------------------------------------------------------------------
    'ffmpeg.failed' => 'ffmpeg failed: {err}',
    // Internal marker (never displayed; caught by type). Kept identical
    // to the original string in every locale on purpose.
    'ffmpeg.timeout' => 'timeout ffmpeg',
    'process.start_failed' => 'Cannot start the process.',
    'process.timeout' => 'timeout after {timeout} s',

    // ------------------------------------------------------------------
    // File downloads
    // ------------------------------------------------------------------
    'file.forbidden' => 'Access denied: this file does not belong to you.',
    'file.conversation_not_found' => 'Associated conversation not found.',
    'file.not_found' => 'File not found.',
    'file.metadata_not_found' => 'File metadata not found.',
    'file.invalid_url' => 'Invalid file URL.',
    'file.verification_failed' => 'Error while checking access: {msg}',

    // ------------------------------------------------------------------
    // HTTP
    // ------------------------------------------------------------------
    'http.curl_multi_error' => 'cURL multi error ({mrc}): {err}',
    'http.http_streaming_error' => 'HTTP {status} error during LLM streaming.',
    'http.network_error' => 'Network error towards {url}: {err}',
    'http.network_streaming_error' => 'Network error (streaming) towards {url}: {err}',
    'http.request_stopped' => 'Request aborted by the user.',

    // ------------------------------------------------------------------
    // Tool icons (short labels)
    // ------------------------------------------------------------------
    'icon.generateFile' => '💾 File generation',
    'icon.generateImage' => '🎨 Image generation',
    'icon.ssh_exec' => '🖥️ SSH command',
    'icon.ssh_read_file' => '📄 SSH file read',
    'icon.ssh_write_file' => '✍️ SSH file write',
    'icon.toolCurrency' => '💱 Currency',
    'icon.toolDateTime' => '🕐 Date & Time',
    'icon.toolDuckDuckGo' => '🔍 Web search',
    'icon.toolFetchPage' => '🌐 Page reader',
    'icon.toolWeather' => '🌤️ Weather',
    'icon.toolWiki' => '📖 Wikipedia',
    'icon.transcribeAudio' => '🎙️ Audio/video transcription',
    'icon.transcribeVideoUrl' => '📡 Video transcription (URL)',

    // ------------------------------------------------------------------
    // LLM
    // ------------------------------------------------------------------
    'llm.http_error' => 'LLM error (HTTP {status}): {detail}',
    'llm.malformed_response' => 'Malformed LLM response (no message).',

    // ------------------------------------------------------------------
    // OIDC
    // ------------------------------------------------------------------
    'oidc.algorithm_unsupported' => 'Unsupported signature algorithm (expected RS256, received “{alg}”).',
    'oidc.unexpected_audience' => 'Unexpected audience (aud) in the id_token.',
    'oidc.missing_sub_claim' => 'id_token without a “sub” claim: cannot log in.',
    'oidc.public_key_failed' => 'Cannot build the JWK public key: {err}',
    'oidc.discovery_failed' => 'Cannot read the OIDC discovery document ({issuer}).',
    'oidc.disabled' => 'OIDC is disabled.',
    'oidc.code_exchange_failed' => 'OIDC code exchange failed: {msg}',
    'oidc.code_exchange_no_id_token' => 'OIDC code exchange failed (no id_token returned).',
    'oidc.code_exchange_redirect' => 'OIDC code exchange failed (unexpected 3xx redirect from the IdP, refused).',
    'oidc.invalid_state' => 'Invalid or expired OIDC state (link expired). Please restart the login.',
    'oidc.provider_unreachable' => 'Cannot contact the identity provider ({issuer}): {msg}',
    'oidc.id_token_expired' => 'id_token expired.',
    'oidc.id_token_unreadable' => 'id_token unreadable.',
    'oidc.id_token_malformed' => 'Malformed id_token.',
    'oidc.unexpected_issuer' => 'Unexpected issuer in the id_token.',
    'oidc.jwk_unreadable' => 'Unreadable JWK parameters (n={n} e={e}).',
    'oidc.jwks_unreadable' => 'Unreadable JWKS document.',
    'oidc.missing_jwks_uri' => 'No jwks_uri in the discovery document.',
    'oidc.kid_not_found' => 'Public key (kid “{kid}”) not found in the JWKS.',
    'oidc.missing_code' => 'OIDC callback without code.',
    'oidc.invalid_signature' => 'Invalid id_token signature.',
    'oidc.authorization_url_failed' => 'Cannot build the OIDC authorization URL.',

    // ------------------------------------------------------------------
    // Conversation sharing (view-only)
    // ------------------------------------------------------------------
    'share.created' => 'Share link created.',
    'share.revoked' => 'Share revoked.',
    'share.not_found' => 'No active share for this conversation.',
    'share.already_active' => 'This conversation is already shared.',
    'share.invalid' => 'Share not found or revoked.',
    'share.page_title' => 'Shared conversation',
    'share.page_not_found' => 'Share not found or revoked',
    'share.page_not_found_detail' => 'This link is no longer valid or never existed.',
    'share.view_only' => 'Read-only',
    'share.loading' => 'Loading…',

    // ------------------------------------------------------------------
    // SSH (user's personal key + tools)
    // ------------------------------------------------------------------
    'ssh.askpass_failed' => 'Could not create the askpass temporary file.',
    'ssh.invalid_host' => 'Invalid SSH host: {host}.',
    'ssh.invalid_port' => 'Invalid SSH port: {port}.',
    'ssh.invalid_user' => 'Invalid SSH user: {user}.',
    'ssh.key_deleted' => 'SSH key deleted.',
    'ssh.key_invalid' => 'Invalid private key (public key derivation failed).',
    'ssh.fingerprint_failed' => 'Could not compute the key fingerprint (ssh-keygen failed).',
    'ssh.key_invalid_format' => 'Invalid private key format (PEM content "-----BEGIN ... PRIVATE KEY-----" expected).',
    'ssh.key_or_passphrase_invalid' => 'Wrong passphrase or invalid key.',
    'ssh.key_registered' => 'SSH key registered.',
    'ssh.key_required' => 'The SSH private key is required.',
    'ssh.key_unreadable' => 'Personal SSH key unavailable (temporary file unreadable).',
    'ssh.no_key_registered' => 'No personal SSH key registered: register your private key in your profile to use the SSH tools.',
    'ssh.password_delivered' => 'Password delivered to the waiting command.',
    'ssh.password_disabled' => 'SSH password authentication is disabled by the configuration.',
    'ssh.password_prompt' => 'SSH password authentication on {host}: enter the remote account username and password to proceed. By default they are not stored and will be requested again.',
    'ssh.password_required' => 'SSH password required.',
    'ssh.passphrase_delivered' => 'Passphrase delivered to the waiting command.',
    'ssh.passphrase_prompt' => 'This user\'s SSH key is protected by a passphrase: enter it to proceed. By default it is not stored and will be requested again for every SSH command.',
    'ssh.passphrase_required' => 'Passphrase required.',
    'ssh.ssh_keygen_failed' => 'Could not run ssh-keygen (proc_open failed).',
    'ssh.start_failed' => 'Could not start ssh (proc_open failed).',
    'ssh.temp_file_failed' => 'Could not create a temporary file.',
    'ssh.temp_key_failed' => 'Could not create the temporary file for the SSH key.',
    'ssh.tool.auth_failed' => '⚠️ SSH authentication failed on {host} after {tentatives} password attempts: the remote server rejected the credentials (Permission denied). Ask the user to check the username and password, then retry.',
    'ssh.tool.blocked' => 'COMMAND BLOCKED — read-only mode is active: the command matches the forbidden pattern {motif}. Never try to bypass this guard.{suite}',
    'ssh.tool.blocked.suite_disabled' => ' Read/write mode is DISABLED by the configuration: no modification can be executed. Describe the modification precisely without attempting to execute it.',
    'ssh.tool.blocked.suite_suggest' => ' If a modification is needed, explain it to the user and invite them to switch to read/write mode.',
    'ssh.tool.empty_command' => '(empty command)',
    'ssh.tool.empty_file' => '(empty file)',
    'ssh.tool.exec_timeout' => '⏱️ The command exceeded the execution timeout and was stopped.',
    'ssh.tool.exit_code' => 'Exit code: {code}',
    'ssh.tool.no_account' => 'The SSH tools require a user account (current authentication mode: none). A personal key cannot be used.',
    'ssh.tool.no_key' => 'No personal SSH key registered: this command cannot run. Ask the user to register their personal SSH private key in their profile.',
    'ssh.tool.param_missing' => 'Missing required parameter: {nom}.',
    'ssh.tool.passphrase_timeout' => '⏳ Timeout ({delai} s): the user did not enter the passphrase of their SSH key. The command was not executed. Ask them to retry: the passphrase will be requested again in a modal.',
    'ssh.tool.password_timeout' => '⏳ Timeout ({delai} s): the user did not enter the SSH credentials (password). The command was not executed. Ask them to retry: the credentials will be requested again in a modal.',
    'ssh.tool.read_ceiling' => '⚠️ Read ceiling reached (20000 lines): use end_line to read the rest.',
    'ssh.tool.readonly_refusal' => 'Refused: the conversation is in READ-ONLY mode. Describe the requested modification precisely (file, content) without attempting to execute it, and invite the user to switch to read/write mode.',
    'ssh.tool.ssh_error' => '⚠️ SSH error: {msg}',
    'ssh.tool.stderr_header' => '— stderr —',
    'ssh.tool.truncated' => '⚠️ Output truncated (capture ceiling reached).',
    'ssh.tool.truncated_notice' => '… [{octets} bytes omitted] …',
    'ssh.tool.unknown' => 'Unknown SSH tool: {nom}.',
    'ssh.tool.write_appended' => 'Content appended',
    'ssh.tool.write_error' => '⚠️ Write failed ({detail}): {stderr}',
    'ssh.tool.write_mode_disabled' => 'Writing to remote servers is disabled by the configuration.',
    'ssh.tool.write_ok' => '✅ {action}: {path} ({octets} bytes in total).',
    'ssh.tool.write_replaced' => 'File written',

    // ------------------------------------------------------------------
    // Tools (execution)
    // ------------------------------------------------------------------
    'tool.error' => '⚠️ Error in tool “{nom}”: {msg}',

    // ------------------------------------------------------------------
    // SSRF protection
    // ------------------------------------------------------------------
    'ssrf.host_not_found' => 'Cannot resolve the hostname “{host}”.',
    'ssrf.invalid_ip' => 'Invalid IP address: {ip}',
    'ssrf.private_ip' => 'IP address not allowed (private/internal network): {ip}',
    'ssrf.empty_location' => 'Empty Location header.',
    'ssrf.port' => 'Port not allowed: {port} (80/443 only).',
    'ssrf.protocol' => 'Protocol not allowed “{scheme}” (http/https only).',
    'ssrf.invalid_base_url' => 'Invalid base URL.',
    'ssrf.invalid_url' => 'Invalid URL: {url}',

    // ------------------------------------------------------------------
    // Tools (results)
    // ------------------------------------------------------------------
    'tools.audio_file_missing' => '⚠️ No audio/video file attached: this tool requires a file attached from the web interface.',
    'tools.currency_error' => '⚠️ Currency conversion error ({msg}).',
    'tools.currency_result' => "💱 {montant} {de} = {resultat} {vers}\n  Rate: 1 {de} = {taux} {vers}",
    'tools.date_format' => 'Date: {jour} {jour_num} {mois} {annee} — Time: {heure}',
    'tools.ddg_no_result' => 'No results found.',
    'tools.ddg_error' => '⚠️ Error during the search: {msg}',
    'tools.ddg_results' => '**Results for “{query}”**',
    'tools.ddg_no_title' => 'Untitled',
    'tools.ddg_url' => 'URL',
    'tools.target_currency_unknown' => '⚠️ Target currency “{devise}” not recognized.',
    'tools.source_currency_unknown' => '⚠️ Source currency “{devise}” not recognized.',
    'tools.fetch_error' => '⚠️ Error while loading the page: {msg}',
    'tools.fetch_empty_page' => 'Empty page or unextractable content.',
    'tools.fetch_redirect_no_location' => 'Redirection without a Location header.',
    'tools.fetch_truncated' => '[… content truncated to {limite} characters]',
    'tools.fetch_too_many_redirects' => 'Too many redirections (3 maximum).',
    'tools.file_write_error' => '⚠️ Failed to write the file: {chemin}',
    'tools.file_generation_error' => '⚠️ Error while generating the .{fmt} file: {msg}',
    'tools.file_id_error' => '⚠️ Cannot generate a unique identifier for the file.',
    'tools.file_metadata_error' => '⚠️ Error while writing the file metadata.',
    'tools.format_unsupported' => '⚠️ Format “{format}” not supported. Available formats: txt, md, csv, pdf, docx, odt, xlsx, ods, pptx, odp',
    'tools.image_none_returned' => '⚠️ The image generation server returned no image.',
    'tools.image_error' => '⚠️ Error while generating the image: {msg}',
    'tools.image_http_error' => '⚠️ HTTP error from the stablediffusion.cpp server: HTTP {status}',
    'tools.image_network_error' => '⚠️ Cannot reach the stablediffusion.cpp server.',
    'tools.weather_bulletin' => "Weather in {ville} ({pays}): {condition}\n  🌡 Temperature : {t}°C\n  💧 Humidity    : {h}%\n  💨 Wind        : {v} km/h",
    'tools.weather_code_0' => 'Clear sky ☀️',
    'tools.weather_code_1' => 'Mainly clear 🌤️',
    'tools.weather_code_2' => 'Partly cloudy ⛅',
    'tools.weather_code_3' => 'Overcast ☁️',
    'tools.weather_code_45' => 'Fog 🌫️',
    'tools.weather_code_48' => 'Rime fog 🌫️❄️',
    'tools.weather_code_51' => 'Light drizzle 🌦️',
    'tools.weather_code_61' => 'Light rain 🌧️',
    'tools.weather_code_63' => 'Moderate rain 🌧️',
    'tools.weather_code_65' => 'Heavy rain 🌧️💧',
    'tools.weather_code_71' => 'Light snowfall 🌨️',
    'tools.weather_code_95' => 'Thunderstorm ⛈️',
    'tools.weather_conditions_variable' => 'Variable conditions',
    'tools.weather_failed' => '⚠️ Unable to fetch the weather.',
    'tools.weather_failed_detail' => '⚠️ Unable to fetch the weather ({msg}).',
    'tools.weather_city_not_found' => 'Sorry, the city “{ville}” cannot be found.',
    'tools.unknown_tool' => '⚠️ Unknown tool: “{nom}”.',
    'tools.wiki_error' => '⚠️ Error while searching Wikipedia ({msg}).',
    'tools.wiki_page_not_found' => 'No Wikipedia page found for “{topic}”.',
    'tools.wiki_page_empty' => 'The content of the page “{topic}” is empty.',

    // Days of the week (ASCII keys, localized values)
    'tools.day.monday' => 'Monday',
    'tools.day.tuesday' => 'Tuesday',
    'tools.day.wednesday' => 'Wednesday',
    'tools.day.thursday' => 'Thursday',
    'tools.day.friday' => 'Friday',
    'tools.day.saturday' => 'Saturday',
    'tools.day.sunday' => 'Sunday',

    // Months (ASCII keys, localized values)
    'tools.month.january' => 'January',
    'tools.month.february' => 'February',
    'tools.month.march' => 'March',
    'tools.month.april' => 'April',
    'tools.month.may' => 'May',
    'tools.month.june' => 'June',
    'tools.month.july' => 'July',
    'tools.month.august' => 'August',
    'tools.month.september' => 'September',
    'tools.month.october' => 'October',
    'tools.month.november' => 'November',
    'tools.month.december' => 'December',

    // ------------------------------------------------------------------
    // Audio / video transcription
    // ------------------------------------------------------------------
    'transcription.no_domains' => '(none configured)',
    'transcription.temp_dir_failed' => '⚠️ Cannot create a temporary directory.',
    'transcription.error' => '⚠️ Error during audio transcription: {msg}',
    'transcription.ffmpeg_error' => '⚠️ Error during audio processing (ffmpeg): {msg}',
    'transcription.ffmpeg_missing' => '⚠️ ffmpeg is not installed (or not found in the PATH).',
    'transcription.ffmpeg_timeout' => '⚠️ Timeout while processing the audio (ffmpeg).',
    'transcription.site_not_allowed' => '⚠️ This site is not allowed for video transcription. Allowed domains: {domaines}.',
    'transcription.url_missing' => '⚠️ No URL provided.',
    'transcription.empty' => '⚠️ Empty transcription (no text detected in the audio).',
    'transcription.whisper_http_error' => '⚠️ HTTP error from the whisper.cpp server: HTTP {status}',
    'transcription.whisper_unreachable' => '⚠️ Cannot reach the whisper.cpp server',
    'transcription.ytdlp_no_file' => '⚠️ yt-dlp produced no usable audio file.',
    'transcription.ytdlp_failed' => '⚠️ Failed to download the video (yt-dlp): {err}',
    'transcription.ytdlp_missing' => '⚠️ yt-dlp is not installed (or not found in the PATH).',
    'transcription.ytdlp_timeout' => '⚠️ Timeout while downloading the video (yt-dlp).',

    // Transcript persisted in the context (re-injected on the following turns)
    'transcription.context_header' => 'Transcript:',
    'transcription.context_header_source' => 'Transcript of {source}:',
    'transcription.context_end' => '[End of transcript]',
    'transcription.context_truncated' => '(transcript truncated)',

    // ------------------------------------------------------------------
    // Text-to-speech (TTS)
    // ------------------------------------------------------------------
    'tts.error' => 'TTS error: {msg}',
    'tts.http_error' => 'TTS HTTP error: HTTP {status}',
    'tts.network_error' => 'TTS network error: {err}',
    'tts.empty_text' => 'Empty text.',

    // ------------------------------------------------------------------
    // Upload (chunked reception)
    // ------------------------------------------------------------------
    'upload.assembly_failed' => 'File assembly error.',
    'upload.assembly_error' => 'Error during assembly.',
    'upload.chunk_write_error' => 'Error writing chunk {index} (expected {taille} bytes).',
    'upload.chunk_not_found' => 'Chunk {index} not found during assembly.',
    'upload.chunk_read_error' => 'Error reading chunk {index}.',
    'upload.chunk_read_failed' => 'Cannot read the temporary chunk.',
    'upload.chunk_missing' => 'Missing chunk or upload error.',
    'upload.chunk_open_error' => 'Cannot open chunk {index}.',
    'upload.chunk_temp_open_failed' => 'Cannot open the temporary chunk.',
    'upload.chunk_temp_not_found' => 'Temporary chunk not found.',
    'upload.receive_error' => 'Server error while receiving the file (code {err}). Please retry.',
    'upload.final_file_failed' => 'Cannot create the final file.',
    'upload.file_too_large' => 'File too large (server limit: {max}). Reduce the file size.',
    'upload.incomplete' => 'Incomplete upload: {recus}/{total} chunks received.',
    'upload.interrupted' => 'Upload interrupted: the file was only partially transferred. Please retry.',
    'upload.not_found' => 'Upload not found.',
    'upload.metadata_corrupt' => 'Corrupted metadata.',
    'upload.metadata_missing' => 'Missing upload metadata.',
    'upload.params_missing' => 'Missing parameters: upload_id, index, nom, taille required.',
    'upload.deleted' => 'Upload deleted.',
    'upload.size_mismatch' => 'Inconsistent size: expected {attendu}, got {obtenu}.',
    'upload.upload_id_required' => 'upload_id required.',

    // ------------------------------------------------------------------
    // Upload (reading of attached documents)
    // ------------------------------------------------------------------
    'uploaddoc.no_data' => '⚠️ No data found.',
    'uploaddoc.audio_injection' => "[An audio/video file is attached to this message: `{nom}`. Use the transcription tool (outil_transcrire_audio) to get the dictated text if it is needed to answer the question.]\n\nQuestion: {prompt}",
    'uploaddoc.file_content' => "Here is the content of the file `{nom}`:\n\n",
    'uploaddoc.csv_error' => '⚠️ Error while reading the CSV: {msg}',
    'uploaddoc.csv_open_failed' => '⚠️ Cannot open the CSV file.',
    'uploaddoc.csv_empty' => '⚠️ The CSV file is empty.',
    'uploaddoc.slide' => "--- Slide {num} ---\n",
    'uploaddoc.docx_error' => '⚠️ Error reading the DOCX: {msg}',
    'uploaddoc.docx_empty' => '⚠️ The DOCX document appears to be empty.',
    'uploaddoc.file_not_found' => '⚠️ File not found.',
    'uploaddoc.file_read_error' => '⚠️ Cannot read the file.',
    'uploaddoc.ods_error' => '⚠️ Error while reading the ODS: {msg}',
    'uploaddoc.ods_empty' => '⚠️ The ODS file appears to be empty.',
    'uploaddoc.odt_error' => '⚠️ Error while reading the ODT: {msg}',
    'uploaddoc.odt_empty' => '⚠️ The ODT document appears to be empty.',
    'uploaddoc.pdf_no_text' => '⚠️ No text extracted from this PDF (scanned document?).',
    'uploaddoc.pdf_no_text_document' => '⚠️ No text extracted from this document (scanned file?).',
    'uploaddoc.pdftotext_missing' => '⚠️ pdftotext (poppler-utils) not installed. Cannot extract the PDF.',
    'uploaddoc.ppt_legacy' => '⚠️ The .ppt (legacy binary) format is not supported by the reader. Convert to .pptx.',
    'uploaddoc.presentation_no_slides' => '⚠️ The {libelle} presentation contains no slide.',
    'uploaddoc.presentation_error' => '⚠️ Error reading {libelle}: {msg}',
    'uploaddoc.presentation_empty' => '⚠️ The {libelle} presentation appears to be empty.',
    'uploaddoc.question' => 'Question: {prompt}',
    'uploaddoc.truncated' => "⚠️ This document has been truncated: only the first {limite} characters out of {taille} are present above. The rest of the document is not in the context: do not infer anything from its content and mention this limitation to the user.",
    'uploaddoc.xls_legacy' => '⚠️ The .xls (legacy binary) format is not supported by the in-house reader. Convert to .xlsx.',
    'uploaddoc.xlsx_no_sheet' => '⚠️ No sheet found in the XLSX workbook.',
    'uploaddoc.xlsx_corrupt' => '⚠️ XLSX file corrupted or unreadable.',
    'uploaddoc.xlsx_error' => '⚠️ Error while reading the XLSX: {msg}',
    'uploaddoc.xlsx_read_error' => '⚠️ Error reading the XLSX: {msg}',
    'uploaddoc.xlsx_sheet_read_error' => '⚠️ Cannot read the XLSX sheet.',
    'uploaddoc.xlsx_sheet_empty' => '⚠️ The XLSX sheet appears to be empty.',
    'uploaddoc.xlsx_empty' => '⚠️ The XLSX file appears to be empty.',
];
