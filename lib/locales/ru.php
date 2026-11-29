<?php
/**
 * Language dictionary — Russian (ru)
 * ==================================
 * Flat, namespaced keys (api.*, auth.*, chat.*...). Values are the
 * Russian translations of the French reference (lib/locales/fr.php);
 * interpolation variables are written {name}. The key sets must stay
 * in strict parity across locales (checked by tests/test_lang.php).
 */

return [
    // ------------------------------------------------------------------
    // Амфоры
    // ------------------------------------------------------------------
    'amphore.required_fields' => 'Имя и системный промпт обязательны.',
    'amphore.global_admin_only' => 'Только администратор может изменять глобальную амфору.',
    'amphore.global_updated' => 'Глобальная амфора обновлена.',
    'amphore.global_delete_admin_only' => 'Только администратор может удалять глобальную амфору.',
    'amphore.global_deleted' => 'Глобальная амфора удалена.',
    'amphore.not_found' => 'Амфора не найдена.',
    'amphore.updated' => 'Амфора обновлена.',
    'amphore.deleted' => 'Амфора удалена.',

    // ------------------------------------------------------------------
    // API (общие маршруты)
    // ------------------------------------------------------------------
    'api.forbidden' => 'Доступ запрещён.',
    'api.admin_only' => 'Доступно только администраторам.',
    'api.no_data' => 'Нет данных для обновления.',
    'api.auth_required' => 'Требуется аутентификация.',
    'api.invalid_request_id' => 'Некорректный идентификатор запроса.',
    'api.missing_request_id' => 'Отсутствует идентификатор запроса.',
    'api.not_authenticated' => 'Не аутентифицирован.',
    'api.unknown_route' => 'Неизвестный маршрут: {methode} {path}',
    'api.too_many_attempts' => 'Слишком много попыток, попробуйте позже.',

    // ------------------------------------------------------------------
    // Аутентификация
    // ------------------------------------------------------------------
    'auth.admin_updated' => 'Статус администратора обновлён.',
    'auth.account_activated' => 'Учётная запись активирована.',
    'auth.account_created' => 'Учётная запись « {username} » успешно создана.',
    'auth.account_deactivated' => 'Учётная запись деактивирована.',
    'auth.account_exists' => 'Учётная запись « {username} » уже существует.',
    'auth.account_not_found' => 'Учётная запись не найдена.',
    'auth.registration_disabled' => 'Создание учётных записей отключено.',
    'auth.cannot_deactivate_last_admin' => 'Нельзя деактивировать эту учётную запись: должен остаться как минимум один активный администратор.',
    'auth.cannot_deactivate_own_account' => 'Вы не можете деактивировать собственную учётную запись.',
    'auth.invalid_credentials' => 'Неверные учётные данные.',
    'auth.username_password_required' => 'Имя пользователя и пароль обязательны.',
    'auth.wrong_current_password' => 'Текущий пароль неверен.',
    'auth.password_changed' => 'Пароль успешно изменён.',
    'auth.password_changed_corrupt_hash' => 'Пароль успешно изменён. (Старый хеш был повреждён.)',
    'auth.new_password_too_short' => 'Новый пароль должен содержать не менее 6 символов.',
    'auth.password_reset' => 'Пароль успешно сброшен.',
    'auth.password_too_short' => 'Пароль должен содержать не менее 6 символов.',
    'auth.sso_password_change_not_allowed' => 'Эта учётная запись управляется через SSO (OIDC): пароль нельзя изменить здесь.',
    'auth.sso_password_reset_not_allowed' => 'Эта учётная запись управляется через SSO (OIDC): её пароль нельзя сбросить здесь.',

    // ------------------------------------------------------------------
    // Каталог инструментов (описания, отправляемые LLM)
    // ------------------------------------------------------------------
    'cat.generateFile.desc' => 'Создаёт загружаемый файл (txt, md, csv, pdf, docx, odt, xlsx, ods, pptx, odp) из текстового содержимого. Используй этот инструмент, когда пользователь хочет файл, который он сможет скачать (экспорт, сохранение, скачивание, создание файла), в том числе для markdown (md) или простого текста: тогда файл становится доступен для скачивания. Форматы ODF — открытые эквиваленты форматов Office: odt = docx (документ), ods = xlsx (таблица), odp = pptx (презентация) — используй их, когда пользователь явно просит файл ODF / LibreOffice / OpenOffice. Для презентации (pptx или odp) пиши содержимое в markdown: первый заголовок « # » становится титульным слайдом, каждый « ## » или « ### » открывает новый слайд, списки (- или 1.) становятся маркерами, а таблицы через пайпы (| a | b |) становятся таблицами. Никогда не ограничивайся отображением содержимого в ответе или просьбой скопировать-вставить его, когда ожидается файл.',
    'cat.generateFile.param.content' => 'Полное содержимое для файла (сырой текст или markdown).',
    'cat.generateFile.param.fileName' => 'Имя файла без расширения (напр. otchet_pogoda, itog_2024).',
    'cat.generateFile.param.format' => 'Формат создаваемого файла.',
    'cat.generateImage.desc' => 'Генерирует изображение по текстовому описанию (промпту) через локальный сервер stablediffusion.cpp. Используй этот инструмент, когда пользователь просит создать, нарисовать, сгенерировать или проиллюстрировать изображение.',
    'cat.generateImage.param.negativePrompt' => 'Элементы, которых нужно избегать на изображении (необязательно).',
    'cat.generateImage.param.prompt' => 'Подробное описание изображения (лучше на английском для лучшего результата).',
    'cat.generateImage.param.size' => 'Размеры изображения в формате ШИРИНАxВЫСОТА (напр. 512x512). Необязательно, значение по умолчанию задаётся в конфигурации.',
    'cat.toolCurrency.desc' => 'Конвертирует сумму из одной валюты в другую по актуальным курсам.',
    'cat.toolCurrency.param.amount' => 'Значение для конвертации (напр. 100).',
    'cat.toolCurrency.param.fromCurrency' => 'Исходный код ISO 4217 (напр. EUR).',
    'cat.toolCurrency.param.toCurrency' => 'Целевой код ISO 4217 (напр. USD).',
    'cat.toolDateTime.desc' => 'Возвращает текущие дату и время (местное время сервера).',
    'cat.toolDuckDuckGo.desc' => 'Выполняет веб-поиск через DuckDuckGo и возвращает N первых результатов (заголовок, URL, выдержка). Используй этот инструмент для вопросов, требующих свежей или фактической информации.',
    'cat.toolDuckDuckGo.param.numResults' => 'Количество результатов (по умолчанию 5, максимум 10).',
    'cat.toolDuckDuckGo.param.query' => 'Запрос для поиска на естественном языке.',
    'cat.toolFetchPage.desc' => 'Загружает и извлекает основной текст веб-страницы по её URL. Полезно для чтения полного содержимого статьи или страницы.',
    'cat.toolFetchPage.param.maxChars' => 'Максимальное количество символов для возврата (по умолчанию 1024000).',
    'cat.toolFetchPage.param.url' => 'Полный URL страницы для загрузки.',
    'cat.toolWeather.desc' => 'Даёт полную погоду в реальном времени для города (температура, влажность, ветер, состояние неба).',
    'cat.toolWeather.param.city' => 'Название города (напр. Paris, London, Tokyo).',
    'cat.toolWiki.desc' => 'Ищет и возвращает выписку из Википедии по любой теме.',
    'cat.toolWiki.param.topic' => 'Тема для поиска в Википедии (напр. Эйфелева башня, Альберт Эйнштейн).',
    'cat.transcribeAudio.desc' => 'Расшифровывает в текст аудио- или видеофайл, прикреплённый к текущему сообщению (через локальный сервер whisper.cpp). Используй только когда пользователь прикрепил аудио/видеофайл и хочет узнать его продиктованное содержимое (резюме, ответ на вопрос о записи и т.п.). Работает только если файл аудио/видео действительно прикреплён. Если пользователь просит убрать часть в начале или в конце, например « удали первые 5 минут », « пропусти первые 2 минуты », « обрежь последнюю минуту »), переведи запрос в секунды и задай ignore_start_seconds и/или ignore_end_seconds соответственно.',
    'cat.transcribeAudio.param.ignoreEndSeconds' => 'Количество секунд, отрезаемых с конца файла перед расшифровкой (по умолчанию 0). Напр. пользователь говорит « удали последнюю минуту » -> 60.',
    'cat.transcribeAudio.param.ignoreStartSeconds' => 'Количество секунд, отрезаемых с начала файла перед расшифровкой (по умолчанию 0). Напр. пользователь говорит « удали первые 5 минут » -> 300.',
    'cat.transcribeVideoUrl.desc' => 'Получает текстовое содержимое (расшифровку) онлайн-видео по его URL. ВАЖНО: у модели НЕТ способа узнать содержимое видео только по URL, поэтому, как только сообщение содержит ссылку на видео (YouTube, Twitch, Dailymotion, Arte и т.д., независимо от того, вставлена она отдельно или в фразе), этот инструмент ОБЯЗАТЕЛЬНО нужно вызвать первым, чтобы получить содержимое, ПЕРЕД ответом на запрос пользователя (резюмировать, проанализировать, перевести, ответить на вопрос, извлечь информацию...), даже если пользователь явно не упоминает слова « расшифровать » или « извлечь ». Никогда не догадывайся и не выдумывай содержимое видео по его URL. На любом сайте (включая YouTube) инструмент скачивает аудиодорожку и расшифровывает её через whisper.cpp. Если пользователь просит убрать часть в начале или в конце (напр. « удали первые 5 минут »), переведи запрос в секунды и задай ignore_start_seconds и/или ignore_end_seconds соответственно.',
    'cat.transcribeVideoUrl.param.ignoreEndSeconds' => 'Секунды, отрезаемые с конца перед расшифровкой (по умолчанию 0).',
    'cat.transcribeVideoUrl.param.ignoreStartSeconds' => 'Секунды, отрезаемые с начала перед расшифровкой (по умолчанию 0).',
    'cat.transcribeVideoUrl.param.url' => 'URL видео (должен принадлежать домену, разрешённому сервером, напр. YouTube, Twitch, Arte).',

    // ------------------------------------------------------------------
    // Чат (генерация ответа)
    // ------------------------------------------------------------------
    'chat.stopped' => 'Генерация остановлена пользователем.',
    'chat.confirm_task' => 'Подтвердите, что задача выполнена успешно. Ответьте одним коротким предложением на естественном языке.',
    'chat.generation_error' => '*(ошибка генерации)*',
    'chat.llm_error' => 'Ошибка подключения к LLM: {msg}',
    'chat.streaming_error' => 'Ошибка во время стриминга: {msg}',
    'chat.synthesis_error' => 'Ошибка при синтезе: {msg}',
    'chat.step_generation' => 'Генерация...',
    'chat.step_generation_file' => 'Генерация файла...',
    'chat.step_writing' => 'Написание ответа...',
    'chat.file_generated' => '✅ Файл `{nom}` успешно создан в формате {fmt}.',
    'chat.file_generated_link' => '📄 **Созданный файл:** [{nom}]({url})',
    'chat.image_generated' => '✅ Изображение `{nom}` успешно создано и показано пользователю сразу после этого ответа.',
    'chat.empty_message' => 'Пустое сообщение.',
    'chat.model_failed' => '⚠️ Модели не удалось сформулировать ответ на естественном языке. ({msg})',
    'chat.anti_hallucination_reminder' => 'Напоминание: необходимые инструменты уже были запущены, их результаты приведены выше (сообщения с ролью "tool"). Больше не вызывай инструменты и ни при каких условиях не генерируй метку tool_call. Отвечай только на естественном языке, опираясь на уже полученные результаты.',

    // ------------------------------------------------------------------
    // Конфигурация
    // ------------------------------------------------------------------
    'config.write_failed' => 'Не удалось записать файл.',
    'config.save_failed' => 'Ошибка при сохранении.',
    'config.file_not_found' => 'Файл конфигурации не найден.',
    'config.invalid' => 'Некорректная конфигурация.',
    'config.saved' => 'Конфигурация сохранена.',
    'config.invalid_php_syntax' => 'Некорректный синтаксис PHP: {msg}',

    // ------------------------------------------------------------------
    // Беседы
    // ------------------------------------------------------------------
    'conv.context_updated' => 'Системный контекст обновлён.',
    'conv.not_found' => 'Беседа не найдена.',
    'conv.new' => 'Новая беседа',
    'conv.renamed' => 'Беседа переименована.',
    'conv.deleted' => 'Беседа удалена.',

    // ------------------------------------------------------------------
    // Голосовой ввод
    // ------------------------------------------------------------------
    'dictation.disabled' => 'Голосовой ввод отключён в конфигурации.',
    'dictation.temp_file_not_found' => 'Временный файл не найден.',
    'dictation.read_failed' => 'Не удалось прочитать запись.',
    'dictation.missing' => 'Нет аудио-записи.',
    'dictation.too_long' => 'Запись слишком длинная (максимум 10 минут).',
    'dictation.too_large' => 'Запись слишком большая (максимум 25 МБ).',
    'dictation.too_large_upload_limit' => 'Запись слишком большая (превышен лимит загрузки сервера PHP).',
    'dictation.empty' => 'Пустая запись.',

    // ------------------------------------------------------------------
    // Генерация документов
    // ------------------------------------------------------------------
    'docgen.format_unsupported' => 'Неподдерживаемый формат: {format}',
    'docgen.sheet_name' => 'Документ',
    'docgen.presentation_title' => 'Презентация',

    // ------------------------------------------------------------------
    // ffmpeg / процессы
    // ------------------------------------------------------------------
    'ffmpeg.failed' => 'ffmpeg завершился с ошибкой: {err}',
    // Внутренний маркер (никогда не отображается; перехватывается по
    // типу). Намеренно одинаков во всех локалях.
    'ffmpeg.timeout' => 'timeout ffmpeg',
    'process.start_failed' => 'Не удалось запустить процесс.',
    'process.timeout' => 'таймаут после {timeout} с',

    // ------------------------------------------------------------------
    // Скачивание файлов
    // ------------------------------------------------------------------
    'file.forbidden' => 'Доступ запрещён: этот файл вам не принадлежит.',
    'file.conversation_not_found' => 'Связанная беседа не найдена.',
    'file.not_found' => 'Файл не найден.',
    'file.metadata_not_found' => 'Метаданные файла не найдены.',
    'file.invalid_url' => 'Некорректный URL файла.',
    'file.verification_failed' => 'Ошибка при проверке доступа: {msg}',

    // ------------------------------------------------------------------
    // HTTP
    // ------------------------------------------------------------------
    'http.curl_multi_error' => 'Ошибка cURL multi ({mrc}): {err}',
    'http.http_streaming_error' => 'Ошибка HTTP {status} при стриминге LLM.',
    'http.network_error' => 'Сетевая ошибка при обращении к {url}: {err}',
    'http.network_streaming_error' => 'Сетевая ошибка (стриминг) при обращении к {url}: {err}',
    'http.request_stopped' => 'Запрос остановлен пользователем.',

    // ------------------------------------------------------------------
    // Иконки инструментов (короткие подписи)
    // ------------------------------------------------------------------
    'icon.generateFile' => '💾 Создание файла',
    'icon.generateImage' => '🎨 Генерация изображения',
    'icon.toolCurrency' => '💱 Валюта',
    'icon.toolDateTime' => '🕐 Дата и время',
    'icon.toolDuckDuckGo' => '🔍 Веб-поиск',
    'icon.toolFetchPage' => '🌐 Чтение страницы',
    'icon.toolWeather' => '🌤️ Погода',
    'icon.toolWiki' => '📖 Википедия',
    'icon.transcribeAudio' => '🎙️ Расшифровка аудио/видео',
    'icon.transcribeVideoUrl' => '📡 Расшифровка видео (URL)',

    // ------------------------------------------------------------------
    // LLM
    // ------------------------------------------------------------------
    'llm.http_error' => 'Ошибка LLM (HTTP {status}): {detail}',
    'llm.malformed_response' => 'Некорректный ответ LLM (нет сообщения).',

    // ------------------------------------------------------------------
    // OIDC
    // ------------------------------------------------------------------
    'oidc.algorithm_unsupported' => 'Неподдерживаемый алгоритм подписи (ожидался RS256, получен « {alg} »).',
    'oidc.unexpected_audience' => 'Неожиданная аудитория (aud) в id_token.',
    'oidc.missing_sub_claim' => 'В id_token нет claim « sub »: вход невозможен.',
    'oidc.public_key_failed' => 'Не удалось построить публичный ключ JWK: {err}',
    'oidc.discovery_failed' => 'Не удалось прочитать документ обнаружения OIDC ({issuer}).',
    'oidc.disabled' => 'OIDC отключён.',
    'oidc.code_exchange_failed' => 'Не удалось обменять OIDC-код: {msg}',
    'oidc.code_exchange_no_id_token' => 'Не удалось обменять OIDC-код (id_token не возвращён).',
    'oidc.invalid_state' => 'Некорректное или истёкшее OIDC-состояние (ссылка устарела). Повторите вход.',
    'oidc.provider_unreachable' => 'Не удалось связаться с поставщиком идентичности ({issuer}): {msg}',
    'oidc.id_token_expired' => 'id_token истёк.',
    'oidc.id_token_unreadable' => 'id_token не читается.',
    'oidc.id_token_malformed' => 'Некорректный id_token.',
    'oidc.unexpected_issuer' => 'Неожиданный issuer в id_token.',
    'oidc.jwk_unreadable' => 'Нечитаемые параметры JWK (n={n} e={e}).',
    'oidc.jwks_unreadable' => 'Нечитаемый документ JWKS.',
    'oidc.missing_jwks_uri' => 'В документе обнаружения нет jwks_uri.',
    'oidc.kid_not_found' => 'Публичный ключ (kid « {kid} ») не найден в JWKS.',
    'oidc.missing_code' => 'OIDC-колбэк без кода.',
    'oidc.invalid_signature' => 'Некорректная подпись id_token.',
    'oidc.authorization_url_failed' => 'Не удалось построить URL авторизации OIDC.',

    // ------------------------------------------------------------------
    // Инструменты (выполнение)
    // ------------------------------------------------------------------
    'tool.error' => '⚠️ Ошибка инструмента « {nom} »: {msg}',

    // ------------------------------------------------------------------
    // Защита SSRF
    // ------------------------------------------------------------------
    'ssrf.host_not_found' => 'Не удалось разрешить имя хоста « {host} ».',
    'ssrf.invalid_ip' => 'Некорректный адрес IP: {ip}',
    'ssrf.private_ip' => 'Адрес IP не разрешён (частная/внутренняя сеть): {ip}',
    'ssrf.empty_location' => 'Пустой заголовок Location.',
    'ssrf.port' => 'Порт не разрешён: {port} (только 80/443).',
    'ssrf.protocol' => 'Протокол не разрешён « {scheme} » (только http/https).',
    'ssrf.invalid_base_url' => 'Некорректный базовый URL.',
    'ssrf.invalid_url' => 'Некорректный URL: {url}',

    // ------------------------------------------------------------------
    // Инструменты (результаты)
    // ------------------------------------------------------------------
    'tools.audio_file_missing' => '⚠️ Нет прикреплённого аудио/видеофайла: этот инструмент требует файл, прикреплённый из веб-интерфейса.',
    'tools.currency_error' => '⚠️ Ошибка конвертации валюты ({msg}).',
    'tools.currency_result' => "💱 {montant} {de} = {resultat} {vers}\n  Курс: 1 {de} = {taux} {vers}",
    'tools.date_format' => 'Дата: {jour} {jour_num} {mois} {annee} — Время: {heure}',
    'tools.ddg_no_result' => 'Результатов не найдено.',
    'tools.ddg_error' => '⚠️ Ошибка при поиске: {msg}',
    'tools.ddg_results' => '**Результаты для « {query} »**',
    'tools.ddg_no_title' => 'Без заголовка',
    'tools.ddg_url' => 'URL',
    'tools.target_currency_unknown' => '⚠️ Целевая валюта « {devise} » не распознана.',
    'tools.source_currency_unknown' => '⚠️ Исходная валюта « {devise} » не распознана.',
    'tools.fetch_error' => '⚠️ Ошибка при загрузке страницы: {msg}',
    'tools.fetch_empty_page' => 'Пустая страница или неизвлекаемое содержимое.',
    'tools.fetch_redirect_no_location' => 'Редирект без заголовка Location.',
    'tools.fetch_truncated' => '[… содержимое усечено до {limite} символов]',
    'tools.fetch_too_many_redirects' => 'Слишком много редиректов (максимум 3).',
    'tools.file_write_error' => '⚠️ Не удалось записать файл: {chemin}',
    'tools.file_generation_error' => '⚠️ Ошибка при создании файла .{fmt}: {msg}',
    'tools.file_id_error' => '⚠️ Не удалось сгенерировать уникальный идентификатор для файла.',
    'tools.file_metadata_error' => '⚠️ Ошибка при записи метаданных файла.',
    'tools.format_unsupported' => '⚠️ Формат « {format} » не поддерживается. Доступные форматы: txt, md, csv, pdf, docx, odt, xlsx, ods, pptx, odp',
    'tools.image_none_returned' => '⚠️ Сервер генерации изображений не вернул ни одного изображения.',
    'tools.image_error' => '⚠️ Ошибка при генерации изображения: {msg}',
    'tools.image_http_error' => '⚠️ Ошибка HTTP сервера stablediffusion.cpp: HTTP {status}',
    'tools.image_network_error' => '⚠️ Не удалось связаться с сервером stablediffusion.cpp.',
    'tools.weather_bulletin' => "Погода в {ville} ({pays}): {condition}\n  🌡 Температура : {t}°C\n  💧 Влажность   : {h}%\n  💨 Ветер         : {v} км/ч",
    'tools.weather_code_0' => 'Ясно ☀️',
    'tools.weather_code_1' => 'В основном ясно 🌤️',
    'tools.weather_code_2' => 'Переменная облачность ⛅',
    'tools.weather_code_3' => 'Пасмурно ☁️',
    'tools.weather_code_45' => 'Туман 🌫️',
    'tools.weather_code_48' => 'Изморозь 🌫️❄️',
    'tools.weather_code_51' => 'Лёгкая морось 🌦️',
    'tools.weather_code_61' => 'Слабый дождь 🌧️',
    'tools.weather_code_63' => 'Умеренный дождь 🌧️',
    'tools.weather_code_65' => 'Сильный дождь 🌧️💧',
    'tools.weather_code_71' => 'Слабый снегопад 🌨️',
    'tools.weather_code_95' => 'Гроза ⛈️',
    'tools.weather_conditions_variable' => 'Переменная погода',
    'tools.weather_failed' => '⚠️ Не удалось получить погоду.',
    'tools.weather_failed_detail' => '⚠️ Не удалось получить погоду ({msg}).',
    'tools.weather_city_not_found' => 'Извините, город « {ville} » не найден.',
    'tools.unknown_tool' => '⚠️ Неизвестный инструмент: « {nom} ».',
    'tools.wiki_error' => '⚠️ Ошибка при поиске в Википедии ({msg}).',
    'tools.wiki_page_not_found' => 'Страница Википедии по теме « {topic} » не найдена.',
    'tools.wiki_page_empty' => 'Содержимое страницы « {topic} » пусто.',

    // Дни недели (ключи ASCII, значения локализованы)
    'tools.day.monday' => 'понедельник',
    'tools.day.tuesday' => 'вторник',
    'tools.day.wednesday' => 'среда',
    'tools.day.thursday' => 'четверг',
    'tools.day.friday' => 'пятница',
    'tools.day.saturday' => 'суббота',
    'tools.day.sunday' => 'воскресенье',

    // Месяцы (ключи ASCII, значения локализованы)
    'tools.month.january' => 'январь',
    'tools.month.february' => 'февраль',
    'tools.month.march' => 'март',
    'tools.month.april' => 'апрель',
    'tools.month.may' => 'май',
    'tools.month.june' => 'июнь',
    'tools.month.july' => 'июль',
    'tools.month.august' => 'август',
    'tools.month.september' => 'сентябрь',
    'tools.month.october' => 'октябрь',
    'tools.month.november' => 'ноябрь',
    'tools.month.december' => 'декабрь',

    // ------------------------------------------------------------------
    // Расшифровка аудио / видео
    // ------------------------------------------------------------------
    'transcription.no_domains' => '(не настроено)',
    'transcription.temp_dir_failed' => '⚠️ Не удалось создать временную директорию.',
    'transcription.error' => '⚠️ Ошибка при расшифровке аудио: {msg}',
    'transcription.ffmpeg_error' => '⚠️ Ошибка при обработке аудио (ffmpeg): {msg}',
    'transcription.ffmpeg_missing' => '⚠️ ffmpeg не установлен (или не найден в PATH).',
    'transcription.ffmpeg_timeout' => '⚠️ Превышено время ожидания при обработке аудио (ffmpeg).',
    'transcription.site_not_allowed' => '⚠️ Этот сайт не разрешён для расшифровки видео. Разрешённые домены: {domaines}.',
    'transcription.url_missing' => '⚠️ URL не указан.',
    'transcription.empty' => '⚠️ Пустая расшифровка (в аудио не обнаружен текст).',
    'transcription.whisper_http_error' => '⚠️ Ошибка HTTP сервера whisper.cpp: HTTP {status}',
    'transcription.whisper_unreachable' => '⚠️ Не удалось связаться с сервером whisper.cpp',
    'transcription.ytdlp_no_file' => '⚠️ yt-dlp не создал ни одного пригодного аудиофайла.',
    'transcription.ytdlp_failed' => '⚠️ Не удалось скачать видео (yt-dlp): {err}',
    'transcription.ytdlp_missing' => '⚠️ yt-dlp не установлен (или не найден в PATH).',
    'transcription.ytdlp_timeout' => '⚠️ Превышено время ожидания при скачивании видео (yt-dlp).',

    // ------------------------------------------------------------------
    // Синтез речи (TTS)
    // ------------------------------------------------------------------
    'tts.error' => 'Ошибка TTS: {msg}',
    'tts.http_error' => 'Ошибка HTTP TTS: HTTP {status}',
    'tts.network_error' => 'Сетевая ошибка TTS: {err}',
    'tts.empty_text' => 'Пустой текст.',

    // ------------------------------------------------------------------
    // Загрузка (приём частями)
    // ------------------------------------------------------------------
    'upload.assembly_failed' => 'Ошибка сборки файла.',
    'upload.assembly_error' => 'Ошибка при сборке.',
    'upload.chunk_write_error' => 'Ошибка записи чанка {index} (ожидалось {taille} байт).',
    'upload.chunk_not_found' => 'Чанк {index} не найден при сборке.',
    'upload.chunk_read_error' => 'Ошибка чтения чанка {index}.',
    'upload.chunk_read_failed' => 'Не удалось прочитать временный чанк.',
    'upload.chunk_missing' => 'Отсутствует чанк или ошибка загрузки.',
    'upload.chunk_open_error' => 'Не удалось открыть чанк {index}.',
    'upload.chunk_temp_open_failed' => 'Не удалось открыть временный чанк.',
    'upload.chunk_temp_not_found' => 'Временный чанк не найден.',
    'upload.receive_error' => 'Ошибка сервера при приёме файла (код {err}). Попробуйте ещё раз.',
    'upload.final_file_failed' => 'Не удалось создать итоговый файл.',
    'upload.file_too_large' => 'Файл слишком большой (лимит сервера: {max}). Уменьшите размер файла.',
    'upload.incomplete' => 'Неполная загрузка: получено чанков {recus}/{total}.',
    'upload.interrupted' => 'Загрузка прервана: файл передан частично. Попробуйте ещё раз.',
    'upload.not_found' => 'Загрузка не найдена.',
    'upload.metadata_corrupt' => 'Метаданные повреждены.',
    'upload.metadata_missing' => 'Отсутствуют метаданные загрузки.',
    'upload.params_missing' => 'Отсутствуют параметры: нужны upload_id, index, nom, taille.',
    'upload.deleted' => 'Загрузка удалена.',
    'upload.size_mismatch' => 'Несогласованный размер: ожидалось {attendu}, получено {obtenu}.',
    'upload.upload_id_required' => 'Нужен upload_id.',

    // ------------------------------------------------------------------
    // Загрузка (чтение прикреплённых документов)
    // ------------------------------------------------------------------
    'uploaddoc.no_data' => '⚠️ Данные не найдены.',
    'uploaddoc.audio_injection' => "[К этому сообщению прикреплён аудио/видеофайл: `{nom}`. Используй инструмент расшифровки (outil_transcrire_audio), чтобы получить продиктованный текст, если это нужно для ответа на вопрос.]\n\nВопрос: {prompt}",
    'uploaddoc.file_content' => "Вот содержимое файла `{nom}`:\n\n",
    'uploaddoc.csv_error' => '⚠️ Ошибка при чтении CSV: {msg}',
    'uploaddoc.csv_open_failed' => '⚠️ Не удалось открыть файл CSV.',
    'uploaddoc.csv_empty' => '⚠️ Файл CSV пуст.',
    'uploaddoc.slide' => "--- Слайд {num} ---\n",
    'uploaddoc.docx_error' => '⚠️ Ошибка чтения DOCX: {msg}',
    'uploaddoc.docx_empty' => '⚠️ Документ DOCX, похоже, пуст.',
    'uploaddoc.file_not_found' => '⚠️ Файл не найден.',
    'uploaddoc.file_read_error' => '⚠️ Не удалось прочитать файл.',
    'uploaddoc.ods_error' => '⚠️ Ошибка при чтении ODS: {msg}',
    'uploaddoc.ods_empty' => '⚠️ Файл ODS, похоже, пуст.',
    'uploaddoc.odt_error' => '⚠️ Ошибка при чтении ODT: {msg}',
    'uploaddoc.odt_empty' => '⚠️ Документ ODT, похоже, пуст.',
    'uploaddoc.pdf_no_text' => '⚠️ Не удалось извлечь текст из этого PDF (сканированный документ?).',
    'uploaddoc.pdf_no_text_document' => '⚠️ Не удалось извлечь текст из этого документа (сканированный файл?).',
    'uploaddoc.pdftotext_missing' => '⚠️ pdftotext (poppler-utils) не установлен. Не удалось извлечь PDF.',
    'uploaddoc.ppt_legacy' => '⚠️ Формат .ppt (старый бинарный) не поддерживается читателем. Конвертируйте в .pptx.',
    'uploaddoc.presentation_no_slides' => '⚠️ Презентация {libelle} не содержит слайдов.',
    'uploaddoc.presentation_error' => '⚠️ Ошибка чтения {libelle}: {msg}',
    'uploaddoc.presentation_empty' => '⚠️ Презентация {libelle}, похоже, пуста.',
    'uploaddoc.question' => 'Вопрос: {prompt}',
    'uploaddoc.truncated' => "⚠️ Этот документ был усечён: выше приведены только первые {limite} символов из {taille}. Остальная часть документа отсутствует в контексте: не делай выводов о её содержимом и сообщи пользователю об этом ограничении.",
    'uploaddoc.xls_legacy' => '⚠️ Формат .xls (старый бинарный) не поддерживается собственным читателем. Конвертируйте в .xlsx.',
    'uploaddoc.xlsx_no_sheet' => '⚠️ В книге XLSX не найдено ни одного листа.',
    'uploaddoc.xlsx_corrupt' => '⚠️ Файл XLSX повреждён или не читается.',
    'uploaddoc.xlsx_error' => '⚠️ Ошибка при чтении XLSX: {msg}',
    'uploaddoc.xlsx_read_error' => '⚠️ Ошибка чтения XLSX: {msg}',
    'uploaddoc.xlsx_sheet_read_error' => '⚠️ Не удалось прочитать лист XLSX.',
    'uploaddoc.xlsx_sheet_empty' => '⚠️ Лист XLSX, похоже, пуст.',
    'uploaddoc.xlsx_empty' => '⚠️ Файл XLSX, похоже, пуст.',
];
